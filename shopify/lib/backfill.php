<?php
require_once __DIR__ . '/graphql.php';
require_once __DIR__ . '/shops.php';
require_once __DIR__ . '/orders.php';
require_once __DIR__ . '/webhooks.php';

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
            "UPDATE shopify_shops SET bulk_operation_id = ?, bulk_status = 'running', indexed_from = LEAST(COALESCE(indexed_from, ?), ?)
             WHERE id = ? AND environment = ?"
        )->execute([$operationId, $fromDate, $fromDate, $shopId, current_environment()]);
    } finally {
        shopify_backfill_unlock($pdo, $shopId);
    }
}

/**
 * Check the shop's running backfill and, once Shopify has finished it, read its results into the index.
 *
 * A download or read that fails leaves the backfill running, so the next check tries again.
 */
function shopify_backfill_finish(PDO $pdo, int $shopId): void
{
    if (!shopify_backfill_lock($pdo, $shopId)) {
        return;
    }

    try {
        $shop = shopify_shop($pdo, $shopId);
        $operationId = (string) ($shop['bulk_operation_id'] ?? '');
        if ($shop === null || $shop['bulk_status'] !== 'running' || $operationId === '') {
            return;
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
            return;
        }
        if ($status !== 'COMPLETED') {
            error_log('shopify_backfill_finish: ' . $operationId . ' for shop ' . $shopId . ' ended ' . ($status ?: 'missing')
                . ' (' . ($operation['errorCode'] ?? 'no error code') . ')');
            shopify_backfill_set_status($pdo, $shopId, $operationId, 'failed');
            return;
        }

        // Shopify gives no file when the operation found no orders.
        $url = $operation['url'] ?? null;
        if (is_string($url) && $url !== '') {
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

        shopify_backfill_set_status($pdo, $shopId, $operationId, 'done');
    } finally {
        shopify_backfill_unlock($pdo, $shopId);
    }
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
            // The bulk read cannot include each refund's tax, so an order with refunds is read again on its own.
            if ($row['refunds'] !== []) {
                shopify_queue_order($pdo, $shopId, $row['order']['order_gid']);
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
