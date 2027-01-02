<?php
require_once __DIR__ . '/pairing.php';
require_once __DIR__ . '/orders.php';
require_once __DIR__ . '/backfill.php';
require_once __DIR__ . '/graphql.php';
require_once __DIR__ . '/billing.php';
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/../../api/portal/portal-helper.php';

const SHOPIFY_DETAIL_CHUNK = 10;
// Ten orders with more lines each than this would pass Shopify's 1,000-point limit for one query, so longer orders read the rest separately.
const SHOPIFY_DETAIL_LINES = 5;
const SHOPIFY_DETAIL_MORE_LINES = 50;
const SHOPIFY_DETAIL_MAX_LINE_PAGES = 40;
const SHOPIFY_DETAIL_SHIPPING_LINES = 3;
// Without read_all_orders Shopify answers only for orders from the last 60 days.
const SHOPIFY_RECENT_ORDER_DAYS = 60;
// An order missing from Shopify's answer this close to the 60-day edge may just have passed it, so it is not marked unreadable.
const SHOPIFY_RECENT_ORDER_MARGIN_DAYS = 59;
const SHOPIFY_FREE_ORDERS_PER_MONTH = 50;
const SHOPIFY_PENDING_PAGE_MAX = 50;
const SHOPIFY_PENDING_EXTRA_MAX = 500;
const SHOPIFY_CLAIM_MAX_IDS = 10000;
const SHOPIFY_CLAIM_MAX_BYTES = 1048576;
const SHOPIFY_DESKTOP_BODY_MAX_BYTES = 65536;
// A summary may list 5,000 matched payout ids, as the desktop allows, which take about 250 KB.
const SHOPIFY_SUMMARY_MAX_BYTES = 524288;
const SHOPIFY_CLAIM_TABLES = [
    'order_ids' => ['table' => 'shopify_orders', 'gid' => 'order_gid', 'count' => 'orders'],
    'refund_ids' => ['table' => 'shopify_refunds', 'gid' => 'refund_gid', 'count' => 'refunds'],
    'payout_ids' => ['table' => 'shopify_payouts', 'gid' => 'payout_gid', 'count' => 'payouts'],
];

/**
 * Some of the objects in a claim are already in the merchant's books.
 */
class ShopifyAlreadyClaimed extends RuntimeException
{
}

/**
 * A claim repeats the idempotency key of a batch the desktop has since released.
 */
class ShopifyBatchReleased extends RuntimeException
{
}

/**
 * The database handle for a desktop endpoint, or the request ends with a 500.
 */
function shopify_desktop_pdo(): PDO
{
    $pdo = $GLOBALS['pdo'] ?? null;
    if (!$pdo instanceof PDO) {
        error_log('shopify desktop: no database connection');
        send_error_response(500, 'Service temporarily unavailable. Please try again later.', 'DB_UNAVAILABLE');
    }
    return $pdo;
}

/**
 * The request's JSON body as an array, or the request ends with 413 when it is over $maxBytes and 400 when it is not a JSON object.
 */
function shopify_desktop_body(int $maxBytes): array
{
    $raw = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > $maxBytes ? false : file_get_contents('php://input', false, null, 0, $maxBytes + 1);
    if ($raw === false || strlen($raw) > $maxBytes) {
        send_error_response(413, 'The request is too large.', 'PAYLOAD_TOO_LARGE');
    }
    if (trim($raw) === '') {
        return [];
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        send_error_response(400, 'The request body must be a JSON object.', 'INVALID_JSON');
    }
    return $data;
}

/**
 * The connection and shop behind this request's bearer token, or the request ends with the error the desktop shows.
 *
 * @return array{connection: array, shop: array}
 */
function shopify_desktop_auth(PDO $pdo): array
{
    $invalid = "This computer isn't connected to a Shopify store. Connect it again in Settings.";
    $token = shopify_bearer_token();
    if (preg_match('/^sc_[0-9a-f]{48}$/D', $token) !== 1) {
        send_error_response(401, $invalid, 'INVALID_CONNECTION');
    }

    $stmt = $pdo->prepare(
        'SELECT c.*, s.uninstalled_at AS shop_uninstalled_at
         FROM shopify_connections c JOIN shopify_shops s ON s.id = c.shop_id AND s.environment = c.environment
         WHERE c.token_hash = ? AND c.environment = ?'
    );
    $stmt->execute([hash('sha256', $token), current_environment()]);
    $connection = $stmt->fetch();
    if ($connection === false) {
        send_error_response(401, $invalid, 'INVALID_CONNECTION');
    }
    if ($connection['ended_reason'] === 'uninstalled' || $connection['shop_uninstalled_at'] !== null) {
        send_error_response(410, 'Your store uninstalled Argo Books.', 'SHOP_UNINSTALLED');
    }
    if ($connection['ended_reason'] === 'replaced') {
        send_error_response(409, 'Another computer is now connected to this store.', 'CONNECTION_REPLACED');
    }
    if ($connection['ended_at'] !== null) {
        send_error_response(409, 'This store was disconnected from Argo Books.', 'DISCONNECTED');
    }

    $connectionId = (int) $connection['id'];
    if (rate_limit_hit('shopify_desktop', 'connection:' . $connectionId)) {
        send_rate_limited_response('shopify_desktop');
    }
    $pdo->prepare(
        'UPDATE shopify_connections SET last_seen_at = NOW()
         WHERE id = ? AND environment = ? AND (last_seen_at IS NULL OR last_seen_at < DATE_SUB(NOW(), INTERVAL 1 MINUTE))'
    )->execute([$connectionId, current_environment()]);

    $shop = shopify_shop($pdo, (int) $connection['shop_id']);
    if ($shop === null) {
        send_error_response(401, $invalid, 'INVALID_CONNECTION');
    }
    unset($connection['shop_uninstalled_at']);
    return ['connection' => $connection, 'shop' => $shop];
}

/**
 * The plan handle the desktop is told and the shop's licence key, which it gets only while the plan is paid.
 *
 * @return array{plan: string, license_key: ?string}
 */
function shopify_desktop_plan(array $shop): array
{
    $handle = (string) ($shop['plan_handle'] ?? 'free');
    if (!isset(SHOPIFY_PLAN_TIERS[$handle])) {
        return ['plan' => 'free', 'license_key' => null];
    }
    $key = (string) ($shop['subscription_id'] ?? '');
    return ['plan' => $handle, 'license_key' => $key === '' ? null : $key];
}

/**
 * The first day offered to the desktop: the merchant's choice, else the start of the index, else null while neither is known.
 */
function shopify_desktop_import_from(array $shop): ?string
{
    foreach (['import_from', 'indexed_from'] as $column) {
        $value = $shop[$column] ?? null;
        if ($value !== null && $value !== '') {
            return (string) $value;
        }
    }
    return null;
}

/**
 * Whether the store's orders are still being read from Shopify, so the desktop says so instead of that nothing is waiting.
 */
function shopify_desktop_reading(array $shop): bool
{
    return ($shop['indexed_from'] ?? null) === null || in_array($shop['bulk_status'] ?? null, SHOPIFY_BACKFILL_ACTIVE, true);
}

/**
 * How many counting orders a month the shop's plan offers.
 */
function shopify_desktop_month_cap(array $shop): int
{
    return isset(SHOPIFY_PLAN_TIERS[(string) ($shop['plan_handle'] ?? '')]) ? PHP_INT_MAX : SHOPIFY_FREE_ORDERS_PER_MONTH;
}

/**
 * The earliest processed_at, in UTC, of the orders Shopify lets the app read for this shop.
 */
function shopify_desktop_readable_since(array $shop, int $days = SHOPIFY_RECENT_ORDER_DAYS): string
{
    $scopes = array_map('trim', explode(',', (string) ($shop['scopes'] ?? '')));
    if (in_array('read_all_orders', $scopes, true)) {
        return '1000-01-01 00:00:00';
    }
    return gmdate('Y-m-d H:i:s', time() - $days * 86400);
}

/**
 * The shop's counting orders with their place in their shop-local month; binds shop id and environment.
 */
function shopify_ranked_orders_sql(): string
{
    // Imported orders keep their place, so bringing some in never changes which orders the free plan holds back.
    return "(SELECT id, order_gid, name, processed_at, processed_on, import_status,
                    ROW_NUMBER() OVER (PARTITION BY DATE_FORMAT(processed_on, '%Y-%m') ORDER BY processed_at, id) AS month_rank
             FROM shopify_orders WHERE shop_id = ? AND environment = ? AND counts = 1)";
}

/**
 * What the desktop would bring in now, and how many orders wait for a paid plan.
 *
 * @return array{orders: int, refunds: int, payouts: int, held_for_plan: int}
 */
function shopify_pending_counts(PDO $pdo, array $shop): array
{
    $from = shopify_desktop_import_from($shop);
    if ($from === null) {
        return ['orders' => 0, 'refunds' => 0, 'payouts' => 0, 'held_for_plan' => 0];
    }
    $shopId = (int) $shop['id'];
    $env = current_environment();
    $cap = shopify_desktop_month_cap($shop);
    $readableSince = shopify_desktop_readable_since($shop);

    $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(month_rank <= ?), 0) AS offered, COALESCE(SUM(month_rank > ?), 0) AS held
         FROM " . shopify_ranked_orders_sql() . " o
         WHERE import_status = 'pending' AND processed_on >= ? AND processed_at >= ?"
    );
    $stmt->execute([$cap, $cap, $shopId, $env, $from, $readableSince]);
    $orders = $stmt->fetch();

    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM shopify_refunds r
         JOIN shopify_orders o ON o.id = r.order_id AND o.shop_id = r.shop_id AND o.environment = r.environment
         LEFT JOIN " . shopify_ranked_orders_sql() . " q ON q.id = r.order_id
         WHERE r.shop_id = ? AND r.environment = ? AND r.import_status = 'pending' AND r.tax IS NOT NULL
           AND (o.import_status = 'imported'
                OR (q.import_status = 'pending' AND q.processed_on >= ? AND q.processed_at >= ? AND q.month_rank <= ?))"
    );
    $stmt->execute([$shopId, $env, $shopId, $env, $from, $readableSince, $cap]);
    $refunds = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM shopify_payouts
         WHERE shop_id = ? AND environment = ? AND import_status = 'pending' AND status IN ('scheduled', 'paid') AND issued_on >= ?"
    );
    $stmt->execute([$shopId, $env, $from]);

    return [
        'orders' => (int) $orders['offered'],
        'refunds' => $refunds,
        'payouts' => (int) $stmt->fetchColumn(),
        'held_for_plan' => (int) $orders['held'],
    ];
}

/**
 * The opaque next_cursor for the page that ends with this order.
 */
function shopify_pending_cursor_encode(string $processedAt, int $id): string
{
    return rtrim(strtr(base64_encode($processedAt . '|' . $id), '+/', '-_'), '=');
}

/**
 * The order a cursor points after, or null for the first page.
 *
 * @return ?array{processed_at: string, id: int}
 * @throws InvalidArgumentException when the cursor is not one this server gave out
 */
function shopify_pending_cursor_decode(string $cursor): ?array
{
    if ($cursor === '') {
        return null;
    }
    $decoded = preg_match('/^[A-Za-z0-9_-]{1,80}$/D', $cursor) === 1 ? base64_decode(strtr($cursor, '-_', '+/'), true) : false;
    if ($decoded === false || preg_match('/^(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\|([1-9]\d{0,17})$/D', $decoded, $m) !== 1) {
        throw new InvalidArgumentException('Not a pending cursor: ' . $cursor);
    }
    return ['processed_at' => $m[1], 'id' => (int) $m[2]];
}

/**
 * One page of what the desktop can bring in, each order read from Shopify now; refunds of orders already in the books, and payouts, come on the first page only.
 *
 * @return array{orders: list<array>, refunds: list<array>, payouts: list<array>, has_more: bool, next_cursor: ?string}
 */
function shopify_pending_page(PDO $pdo, array $shop, string $cursor, int $limit = SHOPIFY_PENDING_PAGE_MAX): array
{
    $after = shopify_pending_cursor_decode($cursor);
    $limit = max(1, min(SHOPIFY_PENDING_PAGE_MAX, $limit));
    $from = shopify_desktop_import_from($shop);
    if ($from === null) {
        return ['orders' => [], 'refunds' => [], 'payouts' => [], 'has_more' => false, 'next_cursor' => null];
    }
    $shopId = (int) $shop['id'];
    $env = current_environment();

    $params = [$shopId, $env, $from, shopify_desktop_readable_since($shop), shopify_desktop_month_cap($shop)];
    $afterSql = '';
    if ($after !== null) {
        $afterSql = ' AND (processed_at > ? OR (processed_at = ? AND id > ?))';
        array_push($params, $after['processed_at'], $after['processed_at'], $after['id']);
    }
    $stmt = $pdo->prepare(
        'SELECT id, order_gid, processed_at FROM ' . shopify_ranked_orders_sql() . " o
         WHERE import_status = 'pending' AND processed_on >= ? AND processed_at >= ? AND month_rank <= ?" . $afterSql . '
         ORDER BY processed_at, id LIMIT ' . ($limit + 1)
    );
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $hasMore = count($rows) > $limit;
    $rows = array_slice($rows, 0, $limit);
    $last = $rows === [] ? null : $rows[count($rows) - 1];

    $details = $rows === [] ? ['orders' => [], 'missing' => []] : shopify_desktop_order_details($pdo, $shop, array_column($rows, 'order_gid'));
    $markSince = shopify_desktop_readable_since($shop, SHOPIFY_RECENT_ORDER_MARGIN_DAYS);
    $orders = [];
    $orderIds = [];
    $unreadable = [];
    foreach ($rows as $row) {
        $gid = (string) $row['order_gid'];
        $detail = $details['orders'][$gid] ?? null;
        if ($detail !== null) {
            $orders[] = $detail;
            $orderIds[] = (int) $row['id'];
        } elseif (in_array($gid, $details['missing'], true) && (string) $row['processed_at'] >= $markSince) {
            $unreadable[] = (int) $row['id'];
        } else {
            error_log('shopify desktop: no detail for ' . $gid . ' of shop ' . $shopId . ', left pending');
        }
    }
    if ($unreadable !== []) {
        error_log('shopify desktop: Shopify returned nothing for ' . count($unreadable) . ' orders of shop ' . $shopId . ', marked unreadable');
        $pdo->prepare(
            "UPDATE shopify_orders SET import_status = 'unreadable'
             WHERE shop_id = ? AND environment = ? AND import_status = 'pending' AND id IN (" . implode(', ', array_fill(0, count($unreadable), '?')) . ')'
        )->execute(array_merge([$shopId, $env], $unreadable));
    }

    $refunds = [];
    if ($after === null) {
        $refunds = shopify_pending_refunds($pdo, $shopId, "o.import_status = 'imported'", []);
    }
    if ($orderIds !== []) {
        $refunds = array_merge($refunds, shopify_pending_refunds(
            $pdo,
            $shopId,
            'r.order_id IN (' . implode(', ', array_fill(0, count($orderIds), '?')) . ')',
            $orderIds
        ));
    }

    $payouts = [];
    if ($after === null) {
        $stmt = $pdo->prepare(
            "SELECT payout_gid, issued_on, status, net, currency, order_count FROM shopify_payouts
             WHERE shop_id = ? AND environment = ? AND import_status = 'pending' AND status IN ('scheduled', 'paid') AND issued_on >= ?
             ORDER BY issued_on, id LIMIT " . SHOPIFY_PENDING_EXTRA_MAX
        );
        $stmt->execute([$shopId, $env, $from]);
        foreach ($stmt->fetchAll() as $payout) {
            $payouts[] = [
                'id' => (string) $payout['payout_gid'],
                'issued_on' => (string) $payout['issued_on'],
                'status' => (string) $payout['status'],
                'net' => (int) $payout['net'],
                'currency' => (string) $payout['currency'],
                'order_count' => (int) $payout['order_count'],
            ];
        }
    }

    return [
        'orders' => $orders,
        'refunds' => $refunds,
        'payouts' => $payouts,
        'has_more' => $hasMore,
        'next_cursor' => $hasMore && $last !== null ? shopify_pending_cursor_encode((string) $last['processed_at'], (int) $last['id']) : null,
    ];
}

/**
 * Pending refunds whose tax is known, matching $where on the refund r and its order o, in the desktop's shape.
 *
 * @return list<array{id: string, order_id: string, order_name: string, created_on: string, amount: int, tax: int, currency: string}>
 */
function shopify_pending_refunds(PDO $pdo, int $shopId, string $where, array $params): array
{
    $stmt = $pdo->prepare(
        "SELECT r.refund_gid, r.created_on, r.amount, r.tax, r.currency, o.order_gid, o.name AS order_name
         FROM shopify_refunds r
         JOIN shopify_orders o ON o.id = r.order_id AND o.shop_id = r.shop_id AND o.environment = r.environment
         WHERE r.shop_id = ? AND r.environment = ? AND r.import_status = 'pending' AND r.tax IS NOT NULL AND " . $where . '
         ORDER BY r.created_on, r.id LIMIT ' . SHOPIFY_PENDING_EXTRA_MAX
    );
    $stmt->execute(array_merge([$shopId, current_environment()], $params));

    $refunds = [];
    foreach ($stmt->fetchAll() as $row) {
        $refunds[] = [
            'id' => (string) $row['refund_gid'],
            'order_id' => (string) $row['order_gid'],
            'order_name' => (string) $row['order_name'],
            'created_on' => (string) $row['created_on'],
            'amount' => (int) $row['amount'],
            'tax' => (int) $row['tax'],
            'currency' => (string) $row['currency'],
        ];
    }
    return $refunds;
}

/**
 * The GraphQL selection for one line item of an order the desktop brings in.
 */
function shopify_desktop_line_fields(): string
{
    return 'title variantTitle sku quantity isGiftCard originalUnitPriceSet { shopMoney { amount } }'
        . ' discountAllocations { allocatedAmountSet { shopMoney { amount } } }'
        . ' taxLines { title ratePercentage priceSet { shopMoney { amount } } }';
}

/**
 * The GraphQL selection for one shipping line of an order the desktop brings in.
 */
function shopify_desktop_shipping_fields(): string
{
    return 'taxLines { title ratePercentage priceSet { shopMoney { amount } } }';
}

/**
 * The GraphQL selection for an order the desktop brings in, with its first $lines line items.
 */
function shopify_desktop_order_fields(int $lines): string
{
    $money = '{ shopMoney { amount currencyCode } }';
    return 'id name processedAt currencyCode taxesIncluded'
        . ' subtotalPriceSet ' . $money
        . ' totalDiscountsSet ' . $money
        . ' totalShippingPriceSet ' . $money
        . ' totalTaxSet ' . $money
        . ' totalPriceSet ' . $money
        . ' shippingAddress { name countryCodeV2 provinceCode }'
        . ' billingAddress { name countryCodeV2 provinceCode }'
        . ' lineItems(first: ' . $lines . ') { pageInfo { hasNextPage endCursor } nodes { ' . shopify_desktop_line_fields() . ' } }'
        . ' shippingLines(first: ' . SHOPIFY_DETAIL_SHIPPING_LINES . ') { pageInfo { hasNextPage endCursor } nodes { ' . shopify_desktop_shipping_fields() . ' } }'
        . ' transactions { status fees { amount { amount currencyCode } taxAmount { amount currencyCode } } }';
}

/**
 * Each order's detail read from Shopify, SHOPIFY_DETAIL_CHUNK orders a query, keyed by gid, and the gids Shopify returned nothing for.
 *
 * @param list<string> $gids
 * @return array{orders: array<string, array>, missing: list<string>}
 */
function shopify_desktop_order_details(PDO $pdo, array $shop, array $gids): array
{
    $shopId = (int) $shop['id'];
    $timezone = shopify_shop_timezone($pdo, $shopId);

    // An order named by customers/redact reaches the books without its customer's name or address.
    $placeholders = implode(', ', array_fill(0, count($gids), '?'));
    $stmt = $pdo->prepare('SELECT order_gid FROM shopify_redacted_orders WHERE shop_id = ? AND environment = ? AND order_gid IN (' . $placeholders . ')');
    $stmt->execute(array_merge([$shopId, current_environment()], $gids));
    $redacted = array_fill_keys($stmt->fetchAll(PDO::FETCH_COLUMN), true);

    $details = [];
    $missing = [];
    foreach (array_chunk($gids, SHOPIFY_DETAIL_CHUNK) as $chunk) {
        $data = shopify_graphql(
            $pdo,
            $shopId,
            'query ($ids: [ID!]!) { nodes(ids: $ids) { ... on Order { ' . shopify_desktop_order_fields(SHOPIFY_DETAIL_LINES) . ' } } }',
            ['ids' => $chunk]
        );
        $returned = [];
        foreach (is_array($data['nodes'] ?? null) ? $data['nodes'] : [] as $node) {
            $gid = is_array($node) ? (string) ($node['id'] ?? '') : '';
            if (!in_array($gid, $chunk, true)) {
                continue;
            }
            $returned[] = $gid;
            $node = shopify_desktop_read_rest($pdo, $shopId, $node, 'lineItems', shopify_desktop_line_fields());
            $node = $node === null ? null : shopify_desktop_read_rest($pdo, $shopId, $node, 'shippingLines', shopify_desktop_shipping_fields());
            if ($node === null) {
                error_log('shopify desktop: ' . $gid . ' has more lines than can be read, left pending');
                continue;
            }
            try {
                $order = shopify_desktop_order($node, $timezone);
            } catch (InvalidArgumentException $e) {
                error_log('shopify desktop: cannot shape ' . $gid . ': ' . $e->getMessage());
                continue;
            }
            $lineTax = 0;
            foreach (array_merge(array_merge([], ...array_column($order['lines'], 'tax_lines')), $order['shipping_tax_lines']) as $taxLine) {
                $lineTax += $taxLine['amount'];
            }
            if ($lineTax !== $order['tax']) {
                error_log('shopify desktop: ' . $gid . ' has tax ' . $order['tax'] . ' but its tax lines add up to ' . $lineTax);
                $order = shopify_desktop_balance_tax($order);
            }
            if (isset($redacted[$gid])) {
                $order['customer_name'] = null;
                $order['country'] = null;
                $order['region'] = null;
            }
            $details[$gid] = $order;
        }
        array_push($missing, ...array_values(array_diff($chunk, $returned)));
    }
    if ($details !== []) {
        shopify_log_data_access($pdo, $shopId, 'desktop_import', count($details));
    }
    return ['orders' => $details, 'missing' => $missing];
}

/**
 * The order with its line and shipping tax lines made to add up to its total tax, so the sale's tax and its tax parts agree.
 */
function shopify_desktop_balance_tax(array $order): array
{
    $target = (int) $order['tax'];
    $refs = [];
    $sum = 0;
    foreach ($order['lines'] as $i => $line) {
        foreach ($line['tax_lines'] as $j => $taxLine) {
            $refs[] = [$i, $j, (int) $taxLine['amount']];
            $sum += (int) $taxLine['amount'];
        }
    }
    foreach ($order['shipping_tax_lines'] as $j => $taxLine) {
        $refs[] = [null, $j, (int) $taxLine['amount']];
        $sum += (int) $taxLine['amount'];
    }
    if ($sum === $target) {
        return $order;
    }

    if ($sum === 0) {
        $unknown = ['title' => 'Tax', 'rate_percent' => 0.0, 'amount' => $target];
        // The largest line takes it, so a price that includes tax still holds the tax it is reduced by.
        $largest = null;
        foreach ($order['lines'] as $i => $line) {
            $charge = (int) $line['unit_price'] * (int) $line['quantity'] - (int) $line['discount'];
            if ($largest === null || $charge > $largest[1]) {
                $largest = [$i, $charge];
            }
        }
        if ($largest === null) {
            $order['shipping_tax_lines'][] = $unknown;
        } else {
            $order['lines'][$largest[0]]['tax_lines'][] = $unknown;
        }
        return $order;
    }

    $assigned = 0;
    $largest = null;
    foreach ($refs as $k => [$i, $j, $amount]) {
        $scaled = intdiv($amount * $target, $sum);
        $refs[$k][3] = $scaled;
        $assigned += $scaled;
        if ($largest === null || abs($amount) > abs($refs[$largest][2])) {
            $largest = $k;
        }
    }
    $refs[$largest][3] += $target - $assigned;

    foreach ($refs as [$i, $j, , $scaled]) {
        if ($i === null) {
            $order['shipping_tax_lines'][$j]['amount'] = $scaled;
        } else {
            $order['lines'][$i]['tax_lines'][$j]['amount'] = $scaled;
        }
    }
    return $order;
}

/**
 * The order with every node of its $field connection (lineItems or shippingLines), reading the pages past the first; null when there are too many to read.
 */
function shopify_desktop_read_rest(PDO $pdo, int $shopId, array $order, string $field, string $nodeFields): ?array
{
    $pageInfo = $order[$field]['pageInfo'] ?? [];
    for ($page = 0; !empty($pageInfo['hasNextPage']) && $page < SHOPIFY_DETAIL_MAX_LINE_PAGES; $page++) {
        $data = shopify_graphql(
            $pdo,
            $shopId,
            'query ($id: ID!, $after: String) { order(id: $id) { ' . $field . '(first: ' . SHOPIFY_DETAIL_MORE_LINES . ', after: $after) {'
                . ' pageInfo { hasNextPage endCursor } nodes { ' . $nodeFields . ' } } } }',
            ['id' => (string) $order['id'], 'after' => (string) ($pageInfo['endCursor'] ?? '')]
        );
        $more = $data['order'][$field] ?? [];
        foreach ($more['nodes'] ?? [] as $node) {
            $order[$field]['nodes'][] = $node;
        }
        $pageInfo = $more['pageInfo'] ?? [];
    }
    return empty($pageInfo['hasNextPage']) ? $order : null;
}

/**
 * One order from Shopify in the shape the desktop imports, in minor units of the shop's currency; a fee in another currency is left out and sets fees_unknown, and gift card lines stay in the totals, marked for the desktop to take out.
 */
function shopify_desktop_order(array $gqlOrder, string $timezone): array
{
    $currency = strtoupper((string) ($gqlOrder['currencyCode'] ?? ($gqlOrder['totalPriceSet']['shopMoney']['currencyCode'] ?? '')));
    if (preg_match('/^[A-Z]{3}$/D', $currency) !== 1) {
        throw new InvalidArgumentException('Order ' . ($gqlOrder['id'] ?? '?') . ' has no currency');
    }
    $money = static fn (mixed $set): int => shopify_minor((string) ($set['shopMoney']['amount'] ?? '0'), $currency);
    $taxLines = static function (mixed $lines) use ($money): array {
        $shaped = [];
        foreach (is_array($lines) ? $lines : [] as $line) {
            $shaped[] = [
                'title' => (string) ($line['title'] ?? ''),
                'rate_percent' => (float) ($line['ratePercentage'] ?? 0),
                'amount' => $money($line['priceSet'] ?? null),
            ];
        }
        return $shaped;
    };

    $lines = [];
    foreach ($gqlOrder['lineItems']['nodes'] ?? [] as $item) {
        $discount = 0;
        foreach (is_array($item['discountAllocations'] ?? null) ? $item['discountAllocations'] : [] as $allocation) {
            $discount += $money($allocation['allocatedAmountSet'] ?? null);
        }
        $sku = trim((string) ($item['sku'] ?? ''));
        $lines[] = [
            'title' => (string) ($item['title'] ?? ''),
            'variant_title' => isset($item['variantTitle']) && $item['variantTitle'] !== '' ? (string) $item['variantTitle'] : null,
            'sku' => $sku === '' ? null : $sku,
            'quantity' => (int) ($item['quantity'] ?? 0),
            'unit_price' => $money($item['originalUnitPriceSet'] ?? null),
            'discount' => $discount,
            'tax_lines' => $taxLines($item['taxLines'] ?? null),
            'is_gift_card' => !empty($item['isGiftCard']),
        ];
    }

    $shippingTaxLines = [];
    foreach ($gqlOrder['shippingLines']['nodes'] ?? [] as $shippingLine) {
        array_push($shippingTaxLines, ...$taxLines($shippingLine['taxLines'] ?? null));
    }

    $fees = [];
    $feesUnknown = false;
    foreach (shopify_order_successful_fees($gqlOrder) as $fee) {
        $feeCurrency = shopify_order_fee_currency($fee, $currency);
        if ($feeCurrency !== $currency) {
            error_log('shopify desktop: ' . ($gqlOrder['id'] ?? '?') . ' has a fee in ' . $feeCurrency . ', not the shop\'s ' . $currency . ', so it is left out');
            $feesUnknown = true;
            continue;
        }
        $fees[] = [
            'amount' => shopify_minor((string) ($fee['amount']['amount'] ?? '0'), $currency),
            'tax' => shopify_minor((string) ($fee['taxAmount']['amount'] ?? '0'), $currency),
        ];
    }

    $shipping = is_array($gqlOrder['shippingAddress'] ?? null) ? $gqlOrder['shippingAddress'] : null;
    $billing = is_array($gqlOrder['billingAddress'] ?? null) ? $gqlOrder['billingAddress'] : null;
    $place = shopify_order_place($shipping, $billing);
    $customer = trim((string) ($billing['name'] ?? ''));
    if ($customer === '') {
        $customer = trim((string) ($shipping['name'] ?? ''));
    }

    return [
        'id' => (string) ($gqlOrder['id'] ?? ''),
        'name' => (string) ($gqlOrder['name'] ?? ''),
        'processed_on' => shopify_shop_date((string) ($gqlOrder['processedAt'] ?? ''), $timezone),
        'currency' => $currency,
        'taxes_included' => !empty($gqlOrder['taxesIncluded']),
        'customer_name' => $customer === '' ? null : mb_substr($customer, 0, 255),
        'country' => $place['country'],
        'region' => $place['region'],
        'subtotal' => $money($gqlOrder['subtotalPriceSet'] ?? null),
        'discount' => $money($gqlOrder['totalDiscountsSet'] ?? null),
        'shipping' => $money($gqlOrder['totalShippingPriceSet'] ?? null),
        'tax' => $money($gqlOrder['totalTaxSet'] ?? null),
        'total' => $money($gqlOrder['totalPriceSet'] ?? null),
        'lines' => $lines,
        'shipping_tax_lines' => $shippingTaxLines,
        'fees' => $fees,
        'fees_unknown' => $feesUnknown,
    ];
}

/**
 * Run $work in one transaction, joining the caller's when one is already open, and return what it returns.
 */
function shopify_desktop_atomically(PDO $pdo, callable $work): mixed
{
    if ($pdo->inTransaction()) {
        return $work();
    }
    $pdo->beginTransaction();
    try {
        $result = $work();
        $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/**
 * Mark what the desktop brought in as imported, as one batch it can release, and return the batch's sib_ id; a key the connection already used returns its batch again.
 *
 * @param array{order_ids?: list<string>, refund_ids?: list<string>, payout_ids?: list<string>} $ids the gids the desktop was given
 * @throws ShopifyAlreadyClaimed when any of them is already imported, in which case none is claimed
 * @throws ShopifyBatchReleased when the key's batch has been released, since replaying it would claim nothing
 * @throws InvalidArgumentException for a bad key, an empty claim or an id the shop does not have
 */
function shopify_claim(PDO $pdo, array $shop, array $connection, array $ids, string $idempotencyKey): string
{
    if (preg_match('/^[A-Za-z0-9_.:-]{1,64}$/D', $idempotencyKey) !== 1) {
        throw new InvalidArgumentException('idempotency_key must be 1 to 64 letters, digits, dots, colons, dashes or underscores.');
    }
    $wanted = [];
    $total = 0;
    foreach (array_keys(SHOPIFY_CLAIM_TABLES) as $field) {
        $list = $ids[$field] ?? [];
        if (!is_array($list)) {
            throw new InvalidArgumentException($field . ' must be a list of ids.');
        }
        foreach ($list as $id) {
            if (!is_string($id) || $id === '' || strlen($id) > 100) {
                throw new InvalidArgumentException($field . ' must hold only id strings.');
            }
        }
        $wanted[$field] = array_values(array_unique($list));
        $total += count($wanted[$field]);
    }
    if ($total === 0) {
        throw new InvalidArgumentException('There is nothing to claim.');
    }
    if ($total > SHOPIFY_CLAIM_MAX_IDS) {
        throw new InvalidArgumentException('A claim holds at most ' . SHOPIFY_CLAIM_MAX_IDS . ' ids.');
    }

    $shopId = (int) $shop['id'];
    $connectionId = (int) $connection['id'];
    $env = current_environment();

    return shopify_desktop_atomically($pdo, static function () use ($pdo, $shopId, $connectionId, $env, $wanted, $idempotencyKey): string {
        // Two requests with one key wait for each other here, so the second sees the first's batch and replays it.
        $pdo->prepare('SELECT id FROM shopify_connections WHERE id = ? AND shop_id = ? AND environment = ? FOR UPDATE')
            ->execute([$connectionId, $shopId, $env]);

        $stmt = $pdo->prepare('SELECT public_id, status FROM shopify_import_batches WHERE connection_id = ? AND idempotency_key = ? AND environment = ?');
        $stmt->execute([$connectionId, $idempotencyKey, $env]);
        $existing = $stmt->fetch();
        if ($existing !== false) {
            if ($existing['status'] === 'reverted') {
                throw new ShopifyBatchReleased('The batch for this idempotency key was released; claim again with a new key.');
            }
            return (string) $existing['public_id'];
        }

        $rowIds = [];
        $counts = [];
        foreach (SHOPIFY_CLAIM_TABLES as $field => $spec) {
            $counts[$spec['count']] = count($wanted[$field]);
            if ($wanted[$field] === []) {
                continue;
            }
            $stmt = $pdo->prepare(
                'SELECT id, import_status FROM ' . $spec['table'] . '
                 WHERE shop_id = ? AND environment = ? AND ' . $spec['gid'] . ' IN (' . implode(', ', array_fill(0, count($wanted[$field]), '?')) . ')
                 FOR UPDATE'
            );
            $stmt->execute(array_merge([$shopId, $env], $wanted[$field]));
            $rows = $stmt->fetchAll();
            if (count($rows) !== count($wanted[$field])) {
                throw new InvalidArgumentException($field . ' holds ids this store does not have.');
            }
            foreach ($rows as $row) {
                if ($row['import_status'] === 'imported') {
                    throw new ShopifyAlreadyClaimed('Some of these are already in the books.');
                }
            }
            $rowIds[$field] = array_map('intval', array_column($rows, 'id'));
        }

        $publicId = 'sib_' . bin2hex(random_bytes(12));
        $pdo->prepare(
            "INSERT INTO shopify_import_batches (environment, shop_id, connection_id, public_id, idempotency_key, status, object_counts, created_at)
             VALUES (?, ?, ?, ?, ?, 'completed', ?, NOW())"
        )->execute([$env, $shopId, $connectionId, $publicId, $idempotencyKey, json_encode($counts)]);
        $batchId = (int) $pdo->lastInsertId();

        foreach ($rowIds as $field => $idsToMark) {
            $pdo->prepare(
                "UPDATE " . SHOPIFY_CLAIM_TABLES[$field]['table'] . " SET import_status = 'imported', import_batch_id = ?
                 WHERE shop_id = ? AND environment = ? AND id IN (" . implode(', ', array_fill(0, count($idsToMark), '?')) . ')'
            )->execute(array_merge([$batchId, $shopId, $env], $idsToMark));
        }
        return $publicId;
    });
}

/**
 * Return a batch's objects to pending, as when the merchant undoes the import; false when the shop has no such batch.
 */
function shopify_release(PDO $pdo, array $shop, string $batchPublicId): bool
{
    if (preg_match('/^sib_[0-9a-f]{24}$/D', $batchPublicId) !== 1) {
        return false;
    }
    $shopId = (int) $shop['id'];
    $env = current_environment();

    return shopify_desktop_atomically($pdo, static function () use ($pdo, $shopId, $env, $batchPublicId): bool {
        $stmt = $pdo->prepare('SELECT id, status FROM shopify_import_batches WHERE public_id = ? AND shop_id = ? AND environment = ? FOR UPDATE');
        $stmt->execute([$batchPublicId, $shopId, $env]);
        $batch = $stmt->fetch();
        if ($batch === false) {
            return false;
        }
        if ($batch['status'] === 'reverted') {
            return true;
        }
        foreach (SHOPIFY_CLAIM_TABLES as $spec) {
            $pdo->prepare(
                "UPDATE " . $spec['table'] . " SET import_status = 'pending', import_batch_id = NULL
                 WHERE shop_id = ? AND environment = ? AND import_batch_id = ?"
            )->execute([$shopId, $env, (int) $batch['id']]);
        }
        $pdo->prepare("UPDATE shopify_import_batches SET status = 'reverted' WHERE id = ? AND environment = ?")
            ->execute([(int) $batch['id'], $env]);
        return true;
    });
}

/**
 * When this connection last brought something in, in ISO 8601 UTC, or null when it never has.
 */
function shopify_last_import_at(PDO $pdo, int $connectionId): ?string
{
    $stmt = $pdo->prepare(
        "SELECT UNIX_TIMESTAMP(MAX(created_at)) FROM shopify_import_batches WHERE connection_id = ? AND environment = ? AND status = 'completed'"
    );
    $stmt->execute([$connectionId, current_environment()]);
    $time = $stmt->fetchColumn();
    return $time === false || $time === null ? null : gmdate('Y-m-d\TH:i:s\Z', (int) $time);
}

/**
 * Whether a value is an ISO 8601 date and time such as 2026-12-21T10:00:00Z, with optional fractional seconds and offset.
 */
function shopify_iso_datetime(string $value): bool
{
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})T([01]\d|2[0-3]):([0-5]\d):([0-5]\d)(\.\d{1,7})?(Z|[+-](?:[01]\d|2[0-3]):[0-5]\d)?$/D', $value, $m) !== 1) {
        return false;
    }
    return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
}

/**
 * The summary with only the fields the Overview reads, after checking each one.
 *
 * @throws InvalidArgumentException naming the first field that is wrong
 */
function shopify_summary_clean(array $summary): array
{
    $isDate = static fn (mixed $v): bool => is_string($v) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $v, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    $isCurrency = static fn (mixed $v): bool => is_string($v) && preg_match('/^[A-Z]{3}$/D', $v) === 1;
    $isText = static fn (mixed $v, int $max): bool => is_string($v) && trim($v) !== '' && mb_strlen($v) <= $max;
    $isList = static fn (mixed $v, int $max): bool => is_array($v) && array_is_list($v) && count($v) <= $max;
    $require = static function (bool $ok, string $field): void {
        if (!$ok) {
            throw new InvalidArgumentException('The summary\'s ' . $field . ' is missing or not valid.');
        }
    };

    $generatedAt = $summary['generated_at'] ?? null;
    $require(is_string($generatedAt) && shopify_iso_datetime($generatedAt), 'generated_at');
    $require($isCurrency($summary['currency'] ?? null), 'currency');
    $require($isList($summary['registrations'] ?? null, 100), 'registrations');
    $require($isList($summary['unregistered'] ?? null, 300), 'unregistered');
    $require($isList($summary['matched_payout_ids'] ?? null, 5000), 'matched_payout_ids');

    $registrations = [];
    foreach ($summary['registrations'] as $i => $row) {
        $field = 'registrations[' . $i . ']';
        $require(is_array($row), $field);
        $require($isText($row['agency_id'] ?? null, 64), $field . '.agency_id');
        $require($isText($row['agency_name'] ?? null, 255), $field . '.agency_name');
        $require($isCurrency($row['currency'] ?? null), $field . '.currency');
        $require($isDate($row['period_start'] ?? null), $field . '.period_start');
        $require($isDate($row['period_end'] ?? null), $field . '.period_end');
        $require(($row['due_date'] ?? null) === null || $isDate($row['due_date']), $field . '.due_date');
        $require(is_int($row['collected'] ?? null), $field . '.collected');
        $require(is_int($row['claim_back'] ?? null), $field . '.claim_back');
        $registrations[] = [
            'agency_id' => $row['agency_id'],
            'agency_name' => $row['agency_name'],
            'currency' => $row['currency'],
            'period_start' => $row['period_start'],
            'period_end' => $row['period_end'],
            'due_date' => $row['due_date'] ?? null,
            'collected' => $row['collected'],
            'claim_back' => $row['claim_back'],
        ];
    }

    $unregistered = [];
    foreach ($summary['unregistered'] as $i => $row) {
        $field = 'unregistered[' . $i . ']';
        $require(is_array($row), $field);
        $require($isText($row['name'] ?? null, 255), $field . '.name');
        $require(is_int($row['total'] ?? null), $field . '.total');
        $require($isCurrency($row['currency'] ?? null), $field . '.currency');
        $require(($row['threshold'] ?? null) === null || is_int($row['threshold']), $field . '.threshold');
        $require(($row['threshold_text'] ?? null) === null || $isText($row['threshold_text'], 255), $field . '.threshold_text');
        $unregistered[] = [
            'name' => $row['name'],
            'total' => $row['total'],
            'currency' => $row['currency'],
            'threshold' => $row['threshold'] ?? null,
            'threshold_text' => $row['threshold_text'] ?? null,
        ];
    }

    foreach ($summary['matched_payout_ids'] as $i => $id) {
        $require($isText($id, 100), 'matched_payout_ids[' . $i . ']');
    }

    return [
        'generated_at' => $generatedAt,
        'currency' => $summary['currency'],
        'registrations' => $registrations,
        'unregistered' => $unregistered,
        'matched_payout_ids' => array_values(array_unique($summary['matched_payout_ids'])),
    ];
}

/**
 * Keep the desktop's latest books summary and mark exactly the payouts it says the books matched.
 *
 * @throws InvalidArgumentException when the summary is not the shape the desktop sends
 */
function shopify_store_summary(PDO $pdo, int $shopId, array $summary): void
{
    $clean = shopify_summary_clean($summary);
    $env = current_environment();
    $json = json_encode($clean, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $matched = $clean['matched_payout_ids'];

    shopify_desktop_atomically($pdo, static function () use ($pdo, $shopId, $env, $json, $matched): void {
        $pdo->prepare(
            'INSERT INTO shopify_books_summaries (shop_id, environment, summary, received_at) VALUES (?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE summary = VALUES(summary), received_at = VALUES(received_at)'
        )->execute([$shopId, $env, $json]);

        if ($matched === []) {
            $pdo->prepare('UPDATE shopify_payouts SET matched_in_books = 0 WHERE shop_id = ? AND environment = ? AND matched_in_books = 1')
                ->execute([$shopId, $env]);
            return;
        }
        $pdo->prepare(
            'UPDATE shopify_payouts SET matched_in_books = (payout_gid IN (' . implode(', ', array_fill(0, count($matched), '?')) . '))
             WHERE shop_id = ? AND environment = ?'
        )->execute(array_merge($matched, [$shopId, $env]));
    });
}
