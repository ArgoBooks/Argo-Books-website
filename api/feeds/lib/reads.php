<?php
// The reads the desktop may ask for through read.php, each turned into one provider request after its params are checked.

const FEEDS_SQUARE_ORDERS_LIMIT = 500;
const FEEDS_SQUARE_PAGE_LIMIT = 100;
const FEEDS_QONTO_PER_PAGE = 100;
// Qonto refuses a page past 10,000 results, which is page 100 at 100 a page.
const FEEDS_QONTO_MAX_PAGE = 100;

/**
 * The provider request for one op, or FeedsBadRequest naming what is wrong.
 *
 * @return array{method: string, path: string, json: ?array}
 */
function feeds_read_request(string $provider, string $op, array $params): array
{
    return $provider === 'square' ? feeds_square_read_request($op, $params) : feeds_qonto_read_request($op, $params);
}

function feeds_square_read_request(string $op, array $params): array
{
    switch ($op) {
        case 'merchant':
            return ['method' => 'GET', 'path' => '/v2/merchants/me', 'json' => null];

        case 'locations':
            return ['method' => 'GET', 'path' => '/v2/locations', 'json' => null];

        case 'orders':
            $locationIds = $params['location_ids'] ?? null;
            if (!is_array($locationIds) || !array_is_list($locationIds) || count($locationIds) < 1 || count($locationIds) > 10) {
                throw new FeedsBadRequest('location_ids must list 1 to 10 location ids.');
            }
            foreach ($locationIds as $locationId) {
                feeds_param_id($locationId, 'location_ids');
            }
            $body = [
                'location_ids' => $locationIds,
                'query' => [
                    'filter' => [
                        'state_filter' => ['states' => ['COMPLETED']],
                        'date_time_filter' => ['closed_at' => [
                            'start_at' => feeds_param_time($params, 'closed_from'),
                            'end_at' => feeds_param_time($params, 'closed_to'),
                        ]],
                    ],
                    'sort' => ['sort_field' => 'CLOSED_AT', 'sort_order' => 'ASC'],
                ],
                'limit' => FEEDS_SQUARE_ORDERS_LIMIT,
                'return_entries' => false,
            ];
            $cursor = feeds_param_cursor($params);
            if ($cursor !== null) {
                $body['cursor'] = $cursor;
            }
            return ['method' => 'POST', 'path' => '/v2/orders/search', 'json' => $body];

        case 'payments':
        case 'refunds':
        case 'payouts':
            $query = [
                'location_id' => feeds_param_id($params['location_id'] ?? null, 'location_id'),
                'begin_time' => feeds_param_time($params, 'begin_time'),
                'end_time' => feeds_param_time($params, 'end_time'),
            ];
            if ($op !== 'payouts') {
                $query['sort_order'] = 'ASC';
            }
            $query['limit'] = FEEDS_SQUARE_PAGE_LIMIT;
            $cursor = feeds_param_cursor($params);
            if ($cursor !== null) {
                $query['cursor'] = $cursor;
            }
            return ['method' => 'GET', 'path' => '/v2/' . $op . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986), 'json' => null];
    }
    throw new FeedsBadRequest('Square has no op named ' . substr($op, 0, 40) . '.');
}

function feeds_qonto_read_request(string $op, array $params): array
{
    switch ($op) {
        case 'organization':
            return ['method' => 'GET', 'path' => '/v2/organization', 'json' => null];

        case 'transactions':
            $pairs = [
                ['bank_account_id', feeds_param_id($params['bank_account_id'] ?? null, 'bank_account_id')],
                ['updated_at_from', feeds_param_time($params, 'updated_at_from')],
            ];
            if (array_key_exists('updated_at_to', $params) && $params['updated_at_to'] !== null) {
                $pairs[] = ['updated_at_to', feeds_param_time($params, 'updated_at_to')];
            }
            $includePending = $params['include_pending'] ?? false;
            if (!is_bool($includePending)) {
                throw new FeedsBadRequest('include_pending must be true or false.');
            }
            $page = $params['page'] ?? 1;
            if (!is_int($page) || $page < 1 || $page > FEEDS_QONTO_MAX_PAGE) {
                throw new FeedsBadRequest('page must be a whole number from 1 to ' . FEEDS_QONTO_MAX_PAGE . '.');
            }
            $pairs[] = ['status[]', 'completed'];
            // A pending line the app shows can later be declined or reversed, so those are read too and the app removes the line.
            if ($includePending) {
                $pairs[] = ['status[]', 'pending'];
                $pairs[] = ['status[]', 'declined'];
                $pairs[] = ['status[]', 'reversed'];
            }
            $pairs[] = ['includes[]', 'attachments'];
            $pairs[] = ['includes[]', 'vat_details'];
            $pairs[] = ['sort_by', 'updated_at:asc'];
            $pairs[] = ['per_page', (string) FEEDS_QONTO_PER_PAGE];
            $pairs[] = ['page', (string) $page];
            $query = implode('&', array_map(static fn (array $pair): string => $pair[0] . '=' . rawurlencode($pair[1]), $pairs));
            return ['method' => 'GET', 'path' => '/v2/transactions?' . $query, 'json' => null];

        case 'attachment':
            return ['method' => 'GET', 'path' => '/v2/attachments/' . rawurlencode(feeds_param_id($params['id'] ?? null, 'id')), 'json' => null];
    }
    throw new FeedsBadRequest('Qonto has no op named ' . substr($op, 0, 40) . '.');
}

/** A provider id such as a Square location id or a Qonto UUID. */
function feeds_param_id(mixed $value, string $name): string
{
    if (!is_string($value) || preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $value) !== 1) {
        throw new FeedsBadRequest("$name must be an id of letters, digits, dashes and underscores.");
    }
    return $value;
}

/** A required RFC 3339 date and time, such as 2026-12-28T00:00:00-08:00. */
function feeds_param_time(array $params, string $name): string
{
    $value = $params[$name] ?? null;
    if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d{1,9})?(Z|[+-]\d{2}:\d{2})$/D', $value) !== 1) {
        throw new FeedsBadRequest("$name must be an RFC 3339 date and time, such as 2026-12-28T00:00:00Z.");
    }
    return $value;
}

/** The paging cursor from the last answer, or null on the first page. */
function feeds_param_cursor(array $params): ?string
{
    $cursor = $params['cursor'] ?? null;
    if ($cursor === null || $cursor === '') {
        return null;
    }
    if (!is_string($cursor) || preg_match('/^[\x21-\x7E]{1,4096}$/D', $cursor) !== 1) {
        throw new FeedsBadRequest('cursor must be the cursor from the last answer.');
    }
    return $cursor;
}
