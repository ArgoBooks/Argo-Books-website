<?php
require_once __DIR__ . '/graphql.php';
require_once __DIR__ . '/shops.php';
require_once __DIR__ . '/orders.php';
require_once __DIR__ . '/webhooks.php';

const SHOPIFY_BACKFILL_MAX_FAILURES = 5;
// Shopify's result link lasts a week, so a backfill still failing near then is given up.
const SHOPIFY_BACKFILL_MAX_AGE_DAYS = 6;
// Without read_all_orders Shopify returns the last 60 days; the first whole day a read can be sure of is 59 days back.
const SHOPIFY_READABLE_INDEX_DAYS = 59;
// A backfill that failed is started again only after this long, so a store Shopify keeps refusing is not asked every 15 minutes.
const SHOPIFY_BACKFILL_RETRY_HOURS = 6;
// A read that keeps failing is started again this many times, then waits for an earlier date or for support.
const SHOPIFY_BACKFILL_MAX_RETRIES = 3;
// A page read keeps each query under Shopify's limit on what one query may cost.
const SHOPIFY_PAGED_ORDERS = 10;
const SHOPIFY_PAGED_LINES = 25;
// A backfill counts as under way both while Shopify runs a bulk read and while the cron reads the orders a page at a time.
const SHOPIFY_BACKFILL_ACTIVE = ['running', 'paging'];

/**
 * Ask Shopify to read every order processed on or after $fromDate (YYYY-MM-DD), or the first day it lets the app read if later, in one bulk operation; nothing happens while one runs.
 */
function shopify_backfill_start(PDO $pdo, int $shopId, string $fromDate, ?DateTimeImmutable $now = null): void
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $fromDate);
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $fromDate) !== 1 || $date === false || $date->format('Y-m-d') !== $fromDate) {
        throw new InvalidArgumentException('Not a YYYY-MM-DD date: ' . $fromDate);
    }
    if (!shopify_backfill_lock($pdo, $shopId)) {
        return;
    }

    try {
        $shop = shopify_shop($pdo, $shopId);
        if ($shop === null || in_array($shop['bulk_status'], SHOPIFY_BACKFILL_ACTIVE, true)) {
            return;
        }
        // The floor is a day in the shop's own calendar, the same one catch-up measures against, so a finished read always covers its target.
        $readable = shopify_readable_from($shop, $now ?? new DateTimeImmutable('now'));
        if ($readable !== null && $readable > $fromDate) {
            $fromDate = $readable;
        }

        $query = '{ orders(query: "processed_at:>=' . $fromDate . '", sortKey: PROCESSED_AT) { edges { node { '
            . shopify_order_index_fields(false)
            . ' lineItems { edges { node { ' . shopify_order_line_fields() . ' } } } } } } }';
        try {
            $data = shopify_graphql(
                $pdo,
                $shopId,
                'mutation ($query: String!) { bulkOperationRunQuery(query: $query) { bulkOperation { id status } userErrors { field message } } }',
                ['query' => $query]
            );
        } catch (ShopifyApiError $e) {
            if (!shopify_graphql_access_denied($e->errors)) {
                throw $e;
            }
            error_log('shopify_backfill_start: Shopify denied a bulk read for shop ' . $shopId . ', so the orders are read a page at a time');
            shopify_backfill_start_paging($pdo, $shopId, $fromDate);
            return;
        }
        $result = $data['bulkOperationRunQuery'] ?? [];
        $errors = is_array($result['userErrors'] ?? null) ? $result['userErrors'] : [];
        $operationId = $result['bulkOperation']['id'] ?? null;
        if ($errors !== [] || !is_string($operationId) || $operationId === '') {
            throw new ShopifyApiError('Shopify refused the order backfill for shop ' . $shopId . ': ' . shopify_graphql_error_text($errors), $errors);
        }

        // MySQL applies the assignments in order, so the retry count is read against the failed read's status and first day.
        $pdo->prepare(
            "UPDATE shopify_shops
             SET bulk_retries = IF(bulk_status = 'failed' AND bulk_from <= ?, bulk_retries + 1, 0),
                 bulk_operation_id = ?, bulk_status = 'running', bulk_from = ?, bulk_started_at = NOW(), bulk_failures = 0
             WHERE id = ? AND environment = ?"
        )->execute([$fromDate, $operationId, $fromDate, $shopId, current_environment()]);
    } finally {
        shopify_backfill_unlock($pdo, $shopId);
    }
}

/**
 * Check the shop's backfill and read finished results into the index; returns idle, running, done, retry or failed for the cron to count.
 */
function shopify_backfill_finish(PDO $pdo, int $shopId): string
{
    if (!shopify_backfill_lock($pdo, $shopId)) {
        return 'idle';
    }

    try {
        $shop = shopify_shop($pdo, $shopId);
        $operationId = (string) ($shop['bulk_operation_id'] ?? '');
        if ($shop === null || $shop['bulk_status'] !== 'running' || $operationId === '') {
            return 'idle';
        }

        $data = shopify_graphql(
            $pdo,
            $shopId,
            'query ($id: ID!) { bulkOperation(id: $id) { id status errorCode objectCount url } }',
            ['id' => $operationId]
        );
        $operation = $data['bulkOperation'] ?? null;
        $status = is_array($operation) ? (string) ($operation['status'] ?? '') : '';
        if (in_array($status, ['CREATED', 'RUNNING', 'CANCELING'], true)) {
            return 'running';
        }
        if ($status === 'FAILED' && ($operation['errorCode'] ?? null) === 'ACCESS_DENIED') {
            error_log('shopify_backfill_finish: ' . $operationId . ' for shop ' . $shopId . ' was denied, so the orders are read a page at a time');
            $pdo->prepare(
                "UPDATE shopify_shops SET bulk_status = 'paging', bulk_operation_id = NULL, bulk_cursor = NULL
                 WHERE id = ? AND environment = ? AND bulk_operation_id = ? AND bulk_status = 'running'"
            )->execute([$shopId, current_environment(), $operationId]);
            return 'running';
        }
        if ($status !== 'COMPLETED') {
            error_log('shopify_backfill_finish: ' . $operationId . ' for shop ' . $shopId . ' ended ' . ($status ?: 'missing')
                . ' (' . ($operation['errorCode'] ?? 'no error code') . ')');
            shopify_backfill_set_status($pdo, $shopId, $operationId, 'failed');
            return 'failed';
        }

        // Shopify gives no file when the operation found no orders.
        $url = $operation['url'] ?? null;
        if (is_string($url) && $url !== '') {
            try {
                shopify_backfill_read_results($pdo, $shopId, $url);
            } catch (Throwable $e) {
                return shopify_backfill_failed_attempt($pdo, $shopId, $operationId, $e);
            }
        }

        $pdo->prepare(
            "UPDATE shopify_shops
             SET bulk_status = 'done', payouts_checked_at = NULL,
                 indexed_from = CASE WHEN bulk_from IS NULL THEN indexed_from WHEN indexed_from IS NULL THEN bulk_from ELSE LEAST(indexed_from, bulk_from) END
             WHERE id = ? AND environment = ? AND bulk_operation_id = ? AND bulk_status = 'running'"
        )->execute([$shopId, current_environment(), $operationId]);
        return 'done';
    } finally {
        shopify_backfill_unlock($pdo, $shopId);
    }
}

function shopify_backfill_read_results(PDO $pdo, int $shopId, string $url): void
{
    $path = tempnam(sys_get_temp_dir(), 'shopify-bulk-');
    if ($path === false) {
        throw new RuntimeException('No temporary file for the Shopify backfill of shop ' . $shopId);
    }
    try {
        $httpStatus = shopify_http_download($url, $path);
        if ($httpStatus !== 200) {
            throw new RuntimeException('Downloading the Shopify backfill of shop ' . $shopId . ' failed with HTTP ' . $httpStatus);
        }
        shopify_backfill_ingest($pdo, $shopId, $path);
    } finally {
        @unlink($path);
    }
}

/**
 * Count a failed download or read, giving the backfill up once it has failed too often or its results are about to expire.
 */
function shopify_backfill_failed_attempt(PDO $pdo, int $shopId, string $operationId, Throwable $error): string
{
    $env = current_environment();
    // MySQL applies the assignments in order, so the status test sees the count that includes this failure.
    $pdo->prepare(
        "UPDATE shopify_shops
         SET bulk_failures = bulk_failures + 1,
             bulk_status = IF(bulk_failures >= ? OR bulk_started_at < DATE_SUB(NOW(), INTERVAL ? DAY), 'failed', bulk_status)
         WHERE id = ? AND environment = ? AND bulk_operation_id = ? AND bulk_status = 'running'"
    )->execute([SHOPIFY_BACKFILL_MAX_FAILURES, SHOPIFY_BACKFILL_MAX_AGE_DAYS, $shopId, $env, $operationId]);

    $stmt = $pdo->prepare('SELECT bulk_status, bulk_failures FROM shopify_shops WHERE id = ? AND environment = ?');
    $stmt->execute([$shopId, $env]);
    $shop = $stmt->fetch();
    $gaveUp = $shop !== false && $shop['bulk_status'] === 'failed';

    error_log('shopify_backfill_finish: ' . $operationId . ' for shop ' . $shopId . ' failed (attempt ' . ($shop['bulk_failures'] ?? '?') . ')'
        . ($gaveUp ? ', giving up: ' : ', will retry: ') . $error->getMessage());
    return $gaveUp ? 'failed' : 'retry';
}

/**
 * Store every order in a bulk result file, one JSON object a line with each order's line items on the lines after it, and return how many were stored.
 */
function shopify_backfill_ingest(PDO $pdo, int $shopId, string $jsonlPath): int
{
    $handle = fopen($jsonlPath, 'rb');
    if ($handle === false) {
        throw new RuntimeException('Cannot read the Shopify backfill file ' . $jsonlPath);
    }
    $timezone = shopify_shop_timezone($pdo, $shopId);
    $sandbox = current_environment() === 'sandbox';
    $stored = 0;
    $order = null;
    $strayParent = null;

    try {
        $lineNumber = 0;
        while (($line = fgets($handle)) !== false) {
            $lineNumber++;
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $object = json_decode($line, true);
            if (is_array($object) && isset($object['__parentId'])) {
                $parent = (string) $object['__parentId'];
                if ($order !== null && $parent === $order['id']) {
                    $order['lineItems']['nodes'][] = $object;
                } elseif ($parent !== $strayParent && str_starts_with($parent, SHOPIFY_ORDER_GID_PREFIX)) {
                    // A line item away from its order means the order was stored without all its lines, so it is read again on its own.
                    error_log('shopify_backfill_ingest: line ' . $lineNumber . ' for shop ' . $shopId . ' is apart from its order ' . $parent);
                    shopify_queue_order($pdo, $shopId, $parent, true);
                    $strayParent = $parent;
                }
                continue;
            }

            if ($order !== null && shopify_backfill_store_order($pdo, $shopId, $order, $timezone, $sandbox)) {
                $stored++;
            }
            $order = null;
            if (!is_array($object) || !str_starts_with((string) ($object['id'] ?? ''), SHOPIFY_ORDER_GID_PREFIX)) {
                error_log('shopify_backfill_ingest: skipped line ' . $lineNumber . ' for shop ' . $shopId);
                continue;
            }
            $object['lineItems'] = ['pageInfo' => ['hasNextPage' => false], 'nodes' => []];
            $order = $object;
        }
        if ($order !== null && shopify_backfill_store_order($pdo, $shopId, $order, $timezone, $sandbox)) {
            $stored++;
        }
    } finally {
        fclose($handle);
    }

    return $stored;
}

/**
 * Store one order from a bulk result file with the line items that followed it, returning false when the order cannot be read.
 */
function shopify_backfill_store_order(PDO $pdo, int $shopId, array $order, string $timezone, bool $sandbox): bool
{
    try {
        $row = shopify_order_row($order, $timezone, $sandbox);
    } catch (InvalidArgumentException $e) {
        error_log('shopify_backfill_ingest: ' . $order['id'] . ' for shop ' . $shopId . ' skipped: ' . $e->getMessage());
        return false;
    }

    shopify_order_store($pdo, $shopId, $row);
    // The bulk read has no tax detail per refund, so an order with refunds is read again on its own, behind webhook changes.
    if ($row['refunds'] !== []) {
        shopify_queue_order($pdo, $shopId, $row['order']['order_gid'], true);
    }
    return true;
}

/**
 * The first day the index covers, or will once the running backfill finishes, or null when neither is known.
 */
function shopify_index_reaches(array $shop): ?string
{
    $dates = [];
    if (is_string($shop['indexed_from'] ?? null)) {
        $dates[] = $shop['indexed_from'];
    }
    if (in_array($shop['bulk_status'] ?? null, SHOPIFY_BACKFILL_ACTIVE, true) && is_string($shop['bulk_from'] ?? null)) {
        $dates[] = $shop['bulk_from'];
    }
    return $dates === [] ? null : min($dates);
}

/**
 * The first whole day Shopify lets the app read without read_all_orders, 59 days back, or null when the shop has that scope.
 */
function shopify_readable_from(array $shop, DateTimeImmutable $now): ?string
{
    if (shopify_reads_all_orders($shop)) {
        return null;
    }
    return shopify_shop_today($shop, $now)->modify('-' . SHOPIFY_READABLE_INDEX_DAYS . ' days')->format('Y-m-d');
}

/**
 * The first day the index should cover: the earlier of 1 January and the merchant's start date, within what Shopify lets the app read.
 */
function shopify_backfill_target(array $shop, DateTimeImmutable $now): string
{
    $target = shopify_shop_today($shop, $now)->format('Y-01-01');
    if (is_string($shop['import_from'] ?? null) && $shop['import_from'] < $target) {
        $target = $shop['import_from'];
    }
    $readable = shopify_readable_from($shop, $now);
    return $readable !== null && $readable > $target ? $readable : $target;
}

/**
 * Start a backfill when the index does not reach back to its target; returns started, running, covered, waiting while another backfill runs or a failed one rests, or failed once the same read has failed too often.
 */
function shopify_backfill_catch_up(PDO $pdo, array $shop, DateTimeImmutable $now): string
{
    $target = shopify_backfill_target($shop, $now);
    $reaches = shopify_index_reaches($shop);
    $running = in_array($shop['bulk_status'] ?? null, SHOPIFY_BACKFILL_ACTIVE, true);

    if ($reaches !== null && $target >= $reaches) {
        return $running ? 'running' : 'covered';
    }
    if ($running) {
        return 'waiting';
    }
    if (($shop['bulk_status'] ?? null) === 'failed') {
        if (shopify_backfill_capped($shop, $now)) {
            return 'failed';
        }
        $stmt = $pdo->prepare('SELECT bulk_started_at > DATE_SUB(NOW(), INTERVAL ' . SHOPIFY_BACKFILL_RETRY_HOURS . ' HOUR) FROM shopify_shops WHERE id = ? AND environment = ?');
        $stmt->execute([(int) $shop['id'], current_environment()]);
        if ((int) $stmt->fetchColumn() === 1) {
            return 'waiting';
        }
    }

    try {
        shopify_backfill_start($pdo, (int) $shop['id'], $target, $now);
    } catch (ShopifyReauthNeeded $e) {
        throw $e;
    } catch (Throwable $e) {
        error_log('shopify backfill: catching up from ' . $target . ' for shop ' . $shop['id'] . ' did not start: ' . $e->getMessage());
        // Only Shopify's own refusal counts toward the cap; a token or network trouble is tried again on the next run.
        if (shopify_backfill_start_is_refusal($e)) {
            shopify_backfill_start_failed($pdo, (int) $shop['id'], $target);
        }
        return 'waiting';
    }
    $after = shopify_shop($pdo, (int) $shop['id']);
    return in_array($after['bulk_status'] ?? null, SHOPIFY_BACKFILL_ACTIVE, true) && ($after['bulk_from'] ?? null) === $target ? 'started' : 'waiting';
}

/**
 * Whether a failed start was Shopify refusing the read, rather than a token that could not be renewed or a call that did not get through for now.
 */
function shopify_backfill_start_is_refusal(Throwable $e): bool
{
    if ($e instanceof ShopifyTokenUnavailable) {
        return false;
    }
    if (!($e instanceof ShopifyApiError) || $e->errors !== []) {
        return true;
    }
    // The HTTP status is the exception's code; no status, a network failure, throttling, a server error or an unreadable 200 pass, while 402, 403, 404 and 423 will not.
    $status = $e->getCode();
    return !($status === 0 || $status === 200 || $status === 429 || $status >= 500);
}

/**
 * Whether the shop's failed read has been started again as often as it may be, so catch-up leaves it for support.
 */
function shopify_backfill_capped(array $shop, DateTimeImmutable $now): bool
{
    if (($shop['bulk_status'] ?? null) !== 'failed') {
        return false;
    }
    $sameRead = is_string($shop['bulk_from'] ?? null) && $shop['bulk_from'] <= shopify_backfill_target($shop, $now);
    return $sameRead && (int) ($shop['bulk_retries'] ?? 0) >= SHOPIFY_BACKFILL_MAX_RETRIES;
}

/**
 * Record a read Shopify would not start as a failed one, so it rests and counts toward the retry limit like a read that failed later.
 */
function shopify_backfill_start_failed(PDO $pdo, int $shopId, string $fromDate): void
{
    $pdo->prepare(
        "UPDATE shopify_shops
         SET bulk_retries = IF(bulk_status = 'failed' AND bulk_from <= ?, bulk_retries + 1, 0),
             bulk_status = 'failed', bulk_from = ?, bulk_started_at = NOW()
         WHERE id = ? AND environment = ? AND (bulk_status IS NULL OR bulk_status NOT IN ('running', 'paging'))"
    )->execute([$fromDate, $fromDate, $shopId, current_environment()]);
}

/**
 * Whether Shopify answered that the app may not run the call, as it does for bulk reads until they are enabled for the app.
 */
function shopify_graphql_access_denied(array $errors): bool
{
    foreach ($errors as $error) {
        if (is_array($error) && ($error['extensions']['code'] ?? null) === 'ACCESS_DENIED') {
            return true;
        }
    }
    return false;
}

/**
 * Mark the shop's backfill to be read a page at a time from $fromDate, counting toward the retry limit like a bulk read that was started.
 */
function shopify_backfill_start_paging(PDO $pdo, int $shopId, string $fromDate): void
{
    $pdo->prepare(
        "UPDATE shopify_shops
         SET bulk_retries = IF(bulk_status = 'failed' AND bulk_from <= ?, bulk_retries + 1, 0),
             bulk_operation_id = NULL, bulk_cursor = NULL, bulk_status = 'paging', bulk_from = ?, bulk_started_at = NOW(), bulk_failures = 0
         WHERE id = ? AND environment = ?"
    )->execute([$fromDate, $fromDate, $shopId, current_environment()]);
}

/**
 * Read the orders of a backfill Shopify would not run in bulk a page at a time, saving the place after each page, until done or the deadline; returns idle, running, done, retry or failed.
 */
function shopify_backfill_page_through(PDO $pdo, int $shopId, float $deadline): string
{
    if (!shopify_backfill_lock($pdo, $shopId)) {
        return 'idle';
    }

    try {
        $shop = shopify_shop($pdo, $shopId);
        if ($shop === null || ($shop['bulk_status'] ?? null) !== 'paging' || !is_string($shop['bulk_from'] ?? null)) {
            return 'idle';
        }
        $env = current_environment();
        $timezone = shopify_shop_timezone($pdo, $shopId);
        $sandbox = $env === 'sandbox';
        $cursor = is_string($shop['bulk_cursor'] ?? null) && $shop['bulk_cursor'] !== '' ? $shop['bulk_cursor'] : null;
        $query = 'query ($search: String!, $after: String) { orders(first: ' . SHOPIFY_PAGED_ORDERS . ', after: $after, query: $search, sortKey: PROCESSED_AT) {'
            . ' pageInfo { hasNextPage endCursor } nodes { ' . shopify_order_index_fields(false)
            . ' lineItems(first: ' . SHOPIFY_PAGED_LINES . ') { pageInfo { hasNextPage } nodes { ' . shopify_order_line_fields() . ' } } } } }';

        do {
            try {
                $data = shopify_graphql($pdo, $shopId, $query, ['search' => 'processed_at:>=' . $shop['bulk_from'], 'after' => $cursor]);
                $connection = $data['orders'] ?? null;
                if (!is_array($connection)) {
                    throw new ShopifyApiError('Shopify sent no orders for the paged backfill of shop ' . $shopId);
                }
            } catch (ShopifyReauthNeeded $e) {
                throw $e;
            } catch (Throwable $e) {
                return shopify_backfill_page_failed($pdo, $shopId, $e);
            }

            foreach (is_array($connection['nodes'] ?? null) ? $connection['nodes'] : [] as $order) {
                if (!is_array($order) || !str_starts_with((string) ($order['id'] ?? ''), SHOPIFY_ORDER_GID_PREFIX)) {
                    continue;
                }
                shopify_backfill_store_order($pdo, $shopId, $order, $timezone, $sandbox);
                // An order with more lines than one page holds is read again on its own for the rest.
                if (!empty($order['lineItems']['pageInfo']['hasNextPage'])) {
                    shopify_queue_order($pdo, $shopId, $order['id'], true);
                }
            }

            $cursor = (string) ($connection['pageInfo']['endCursor'] ?? '');
            $more = !empty($connection['pageInfo']['hasNextPage']) && $cursor !== '';
            if ($more) {
                $pdo->prepare("UPDATE shopify_shops SET bulk_cursor = ?, bulk_failures = 0 WHERE id = ? AND environment = ? AND bulk_status = 'paging'")
                    ->execute([$cursor, $shopId, $env]);
            }
        } while ($more && microtime(true) < $deadline);

        if ($more) {
            return 'running';
        }
        $pdo->prepare(
            "UPDATE shopify_shops
             SET bulk_status = 'done', bulk_cursor = NULL, payouts_checked_at = NULL,
                 indexed_from = CASE WHEN indexed_from IS NULL THEN bulk_from ELSE LEAST(indexed_from, bulk_from) END
             WHERE id = ? AND environment = ? AND bulk_status = 'paging'"
        )->execute([$shopId, $env]);
        return 'done';
    } finally {
        shopify_backfill_unlock($pdo, $shopId);
    }
}

/**
 * Count a page Shopify refused, giving the paged read up after too many; a call that did not get through is tried again on the next run without counting.
 */
function shopify_backfill_page_failed(PDO $pdo, int $shopId, Throwable $error): string
{
    error_log('shopify_backfill_page_through: a page for shop ' . $shopId . ' failed: ' . $error->getMessage());
    if (!shopify_backfill_start_is_refusal($error)) {
        return 'retry';
    }
    $env = current_environment();
    $pdo->prepare(
        "UPDATE shopify_shops
         SET bulk_failures = bulk_failures + 1, bulk_status = IF(bulk_failures >= ?, 'failed', bulk_status)
         WHERE id = ? AND environment = ? AND bulk_status = 'paging'"
    )->execute([SHOPIFY_BACKFILL_MAX_FAILURES, $shopId, $env]);
    $stmt = $pdo->prepare('SELECT bulk_status FROM shopify_shops WHERE id = ? AND environment = ?');
    $stmt->execute([$shopId, $env]);
    return $stmt->fetchColumn() === 'failed' ? 'failed' : 'retry';
}

function shopify_backfill_set_status(PDO $pdo, int $shopId, string $operationId, string $status): void
{
    $pdo->prepare(
        "UPDATE shopify_shops SET bulk_status = ? WHERE id = ? AND environment = ? AND bulk_operation_id = ? AND bulk_status = 'running'"
    )->execute([$status, $shopId, current_environment(), $operationId]);
}

/**
 * Take the shop's backfill lock without waiting, so a webhook and the cron never start or read the same backfill at once.
 */
function shopify_backfill_lock(PDO $pdo, int $shopId): bool
{
    $stmt = $pdo->prepare('SELECT GET_LOCK(?, 0)');
    $stmt->execute([shopify_backfill_lock_name($shopId)]);
    return (int) $stmt->fetchColumn() === 1;
}

function shopify_backfill_unlock(PDO $pdo, int $shopId): void
{
    $stmt = $pdo->prepare('SELECT RELEASE_LOCK(?)');
    $stmt->execute([shopify_backfill_lock_name($shopId)]);
    $stmt->fetchColumn();
}

function shopify_backfill_lock_name(int $shopId): string
{
    return 'shopify_backfill_' . current_environment() . '_' . $shopId;
}
