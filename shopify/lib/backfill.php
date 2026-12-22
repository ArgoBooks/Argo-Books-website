<?php
require_once __DIR__ . '/graphql.php';
require_once __DIR__ . '/shops.php';
require_once __DIR__ . '/orders.php';
require_once __DIR__ . '/webhooks.php';

const SHOPIFY_BACKFILL_MAX_FAILURES = 5;
// Shopify's result link lasts a week, so a backfill still failing near then is given up.
const SHOPIFY_BACKFILL_MAX_AGE_DAYS = 6;

/**
 * Ask Shopify to read every order processed on or after $fromDate (YYYY-MM-DD) in one bulk operation; nothing happens while one runs.
 */
function shopify_backfill_start(PDO $pdo, int $shopId, string $fromDate): void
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
        if ($shop === null || $shop['bulk_status'] === 'running') {
            return;
        }

        $query = '{ orders(query: "processed_at:>=' . $fromDate . '", sortKey: PROCESSED_AT) { edges { node { '
            . shopify_order_index_fields(false) . ' } } } }';
        $data = shopify_graphql(
            $pdo,
            $shopId,
            'mutation ($query: String!) { bulkOperationRunQuery(query: $query) { bulkOperation { id status } userErrors { field message } } }',
            ['query' => $query]
        );
        $result = $data['bulkOperationRunQuery'] ?? [];
        $errors = is_array($result['userErrors'] ?? null) ? $result['userErrors'] : [];
        $operationId = $result['bulkOperation']['id'] ?? null;
        if ($errors !== [] || !is_string($operationId) || $operationId === '') {
            throw new ShopifyApiError('Shopify refused the order backfill for shop ' . $shopId . ': ' . shopify_graphql_error_text($errors), $errors);
        }

        $pdo->prepare(
            "UPDATE shopify_shops
             SET bulk_operation_id = ?, bulk_status = 'running', bulk_from = ?, bulk_started_at = NOW(), bulk_failures = 0
             WHERE id = ? AND environment = ?"
        )->execute([$operationId, $fromDate, $shopId, current_environment()]);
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
 * Store every order in a bulk result file, one JSON object a line, and return how many were stored.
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

    try {
        $lineNumber = 0;
        while (($line = fgets($handle)) !== false) {
            $lineNumber++;
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $order = json_decode($line, true);
            if (!is_array($order) || isset($order['__parentId']) || !str_starts_with((string) ($order['id'] ?? ''), SHOPIFY_ORDER_GID_PREFIX)) {
                error_log('shopify_backfill_ingest: skipped line ' . $lineNumber . ' for shop ' . $shopId);
                continue;
            }
            try {
                $row = shopify_order_row($order, $timezone, $sandbox);
            } catch (InvalidArgumentException $e) {
                error_log('shopify_backfill_ingest: ' . $order['id'] . ' for shop ' . $shopId . ' skipped: ' . $e->getMessage());
                continue;
            }

            shopify_order_store($pdo, $shopId, $row);
            $stored++;
            // The bulk read has no tax detail per refund, so an order with refunds is read again on its own, behind webhook changes.
            if ($row['refunds'] !== []) {
                shopify_queue_order($pdo, $shopId, $row['order']['order_gid'], true);
            }
        }
    } finally {
        fclose($handle);
    }

    return $stored;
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
