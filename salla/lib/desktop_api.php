<?php
require_once __DIR__ . '/stores.php';
require_once __DIR__ . '/../../api/portal/portal-helper.php';
require_once __DIR__ . '/../../shopify/lib/session.php';

// The desktop asks for ten orders a page; each one takes four Salla calls, which keeps a page inside Salla's 120 calls a minute.
const SALLA_PENDING_PAGE_MAX = 10;
const SALLA_CLAIM_MAX_IDS = 5000;
const SALLA_CLAIM_MAX_BYTES = 524288;
const SALLA_DESKTOP_BODY_MAX_BYTES = 65536;
// Salla caches a run of order pages for 15 minutes, so a backfill that pauses longer starts again from its first page.
const SALLA_BACKFILL_WINDOW_MINUTES = 14;
const SALLA_BACKFILL_PAGES_PER_CALL = 10;
const SALLA_CLAIM_TABLES = [
    'order_ids' => ['table' => 'salla_orders', 'key' => 'order_id', 'count' => 'orders'],
    'refund_ids' => ['table' => 'salla_refunds', 'key' => 'refund_key', 'count' => 'refunds'],
];

class SallaAlreadyClaimed extends RuntimeException
{
}

class SallaBatchReleased extends RuntimeException
{
}

/**
 * The database handle for a desktop endpoint; the request ends with 404 while Salla is switched off and 500 without a database.
 */
function salla_desktop_pdo(): PDO
{
    if (!salla_enabled()) {
        send_error_response(404, 'Not found.', 'NOT_FOUND');
    }
    $pdo = $GLOBALS['pdo'] ?? null;
    if (!$pdo instanceof PDO) {
        error_log('salla desktop: no database connection');
        send_error_response(500, 'Service temporarily unavailable. Please try again later.', 'DB_UNAVAILABLE');
    }
    return $pdo;
}

/**
 * The request's JSON body as an array, or the request ends with 413 when it is too large and 400 when it is not a JSON object.
 */
function salla_desktop_body(int $maxBytes): array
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
 * The connection and store behind this request's bearer token, or the request ends with the error the desktop shows.
 *
 * @return array{connection: array, store: array}
 */
function salla_desktop_auth(PDO $pdo): array
{
    $invalid = "This computer isn't connected to a Salla store. Connect it again in Settings.";
    $token = shopify_bearer_token();
    if (preg_match('/^slc_[0-9a-f]{48}$/D', $token) !== 1) {
        send_error_response(401, $invalid, 'INVALID_CONNECTION');
    }
    $stmt = $pdo->prepare(
        'SELECT c.*, s.uninstalled_at AS store_uninstalled_at
         FROM salla_connections c JOIN salla_stores s ON s.id = c.store_id AND s.environment = c.environment
         WHERE c.token_hash = ? AND c.environment = ?'
    );
    $stmt->execute([hash('sha256', $token), current_environment()]);
    $connection = $stmt->fetch();
    if ($connection === false) {
        send_error_response(401, $invalid, 'INVALID_CONNECTION');
    }
    if ($connection['ended_reason'] === 'uninstalled' || $connection['store_uninstalled_at'] !== null) {
        send_error_response(410, 'Argo Books was removed from your Salla store.', 'STORE_UNINSTALLED');
    }
    if ($connection['ended_reason'] === 'replaced') {
        send_error_response(409, 'Another company is now connected to this store.', 'CONNECTION_REPLACED');
    }
    if ($connection['ended_at'] !== null) {
        send_error_response(409, 'This store was disconnected from Argo Books.', 'DISCONNECTED');
    }
    $connectionId = (int) $connection['id'];
    if (rate_limit_hit('salla_desktop', 'connection:' . $connectionId)) {
        send_rate_limited_response('salla_desktop');
    }
    $pdo->prepare(
        'UPDATE salla_connections SET last_seen_at = UTC_TIMESTAMP()
         WHERE id = ? AND environment = ? AND (last_seen_at IS NULL OR last_seen_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 MINUTE))'
    )->execute([$connectionId, current_environment()]);
    $store = salla_store($pdo, (int) $connection['store_id']);
    if ($store === null) {
        send_error_response(401, $invalid, 'INVALID_CONNECTION');
    }
    unset($connection['store_uninstalled_at']);
    return ['connection' => $connection, 'store' => $store];
}

/**
 * Index the orders the store had before the app was installed, a run of pages at a time; webhooks keep the index up to date after that.
 */
function salla_backfill(PDO $pdo, array $store): void
{
    if ((int) $store['backfill_done'] === 1) {
        return;
    }
    $storeId = (int) $store['id'];
    $env = current_environment();
    $page = (int) $store['backfill_page'];
    $started = $store['backfill_started_at'] !== null ? strtotime($store['backfill_started_at'] . ' UTC') : 0;
    if ($page < 1 || time() - $started > SALLA_BACKFILL_WINDOW_MINUTES * 60) {
        $page = 1;
        $pdo->prepare('UPDATE salla_stores SET backfill_page = 1, backfill_started_at = UTC_TIMESTAMP() WHERE id = ? AND environment = ?')->execute([$storeId, $env]);
    }
    for ($read = 0; $read < SALLA_BACKFILL_PAGES_PER_CALL; $read++, $page++) {
        $answer = salla_get($pdo, $storeId, '/orders', [
            'from_date' => (string) $store['import_from'], 'per_page' => 30, 'page' => $page, 'sort_by' => 'id-asc',
        ]);
        foreach ($answer['data'] ?? [] as $order) {
            if (is_array($order)) {
                salla_order_index($pdo, $storeId, $order);
            }
        }
        $pagination = $answer['pagination'] ?? [];
        $last = (int) ($pagination['totalPages'] ?? 0) <= $page || empty($pagination['links']['next']) || ($answer['data'] ?? []) === [];
        if ($last) {
            $pdo->prepare('UPDATE salla_stores SET backfill_done = 1, backfill_page = ? WHERE id = ? AND environment = ?')->execute([$page, $storeId, $env]);
            return;
        }
    }
    $pdo->prepare('UPDATE salla_stores SET backfill_page = ? WHERE id = ? AND environment = ?')->execute([$page, $storeId, $env]);
}

/**
 * How many sold orders and refunds wait for the books.
 *
 * @return array{orders: int, refunds: int}
 */
function salla_pending_counts(PDO $pdo, array $store): array
{
    $env = current_environment();
    $storeId = (int) $store['id'];
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM salla_orders WHERE store_id = ? AND environment = ? AND counts = 1 AND import_status = 'pending' AND order_date >= ?");
    $stmt->execute([$storeId, $env, (string) $store['import_from']]);
    $orders = (int) $stmt->fetchColumn();
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM salla_refunds WHERE store_id = ? AND environment = ? AND import_status = 'pending'");
    $stmt->execute([$storeId, $env]);
    return ['orders' => $orders, 'refunds' => (int) $stmt->fetchColumn()];
}

/**
 * One page of waiting orders, each read from Salla now, then the waiting refunds once the orders run out.
 *
 * @return array{orders: list<array>, refunds: list<array>, has_more: bool, next_cursor: ?string}
 */
function salla_pending_page(PDO $pdo, array $store, string $cursor, int $limit): array
{
    $env = current_environment();
    $storeId = (int) $store['id'];
    $limit = max(1, min(SALLA_PENDING_PAGE_MAX, $limit));
    $after = ctype_digit($cursor) ? (int) $cursor : 0;

    $stmt = $pdo->prepare(
        "SELECT id, order_id FROM salla_orders
         WHERE store_id = ? AND environment = ? AND counts = 1 AND import_status = 'pending' AND order_date >= ? AND id > ?
         ORDER BY id LIMIT " . ($limit + 1)
    );
    $stmt->execute([$storeId, $env, (string) $store['import_from'], $after]);
    $rows = $stmt->fetchAll();
    $more = count($rows) > $limit;
    $rows = array_slice($rows, 0, $limit);

    $orders = [];
    foreach ($rows as $row) {
        if (($order = salla_desktop_order($pdo, $storeId, (string) $row['order_id'])) !== null) {
            $orders[] = $order;
        }
    }
    $refunds = $more ? [] : salla_pending_refunds($pdo, $storeId);
    return [
        'orders' => $orders,
        'refunds' => $refunds,
        'has_more' => $more,
        'next_cursor' => $more && $rows !== [] ? (string) $rows[count($rows) - 1]['id'] : null,
    ];
}

/**
 * An order as the desktop reads it, in halalas, with the ZATCA invoice Salla issued for it; null when Salla no longer has it.
 */
function salla_desktop_order(PDO $pdo, int $storeId, string $orderId): ?array
{
    $order = salla_get($pdo, $storeId, '/orders/' . rawurlencode($orderId))['data'] ?? null;
    if (!is_array($order)) {
        return null;
    }
    $items = salla_get($pdo, $storeId, '/orders/items', ['order_id' => $orderId])['data'] ?? [];
    $invoices = salla_get($pdo, $storeId, '/orders/invoices', ['order_id' => $orderId])['data'] ?? [];
    $invoice = null;
    foreach (is_array($invoices) ? $invoices : [] as $candidate) {
        if (is_array($candidate) && stripos((string) ($candidate['type'] ?? ''), 'credit') === false) {
            $invoice = $candidate;
            break;
        }
    }

    $method = (string) ($order['payment_method'] ?? '');
    $scheme = null;
    if ($method === 'apple_pay' || $method === 'google_pay') {
        $transactions = salla_get($pdo, $storeId, '/transactions', ['order_id' => $orderId])['data'] ?? [];
        $brand = is_array($transactions) && is_array($transactions[0] ?? null) ? (string) ($transactions[0]['card']['brand'] ?? '') : '';
        $scheme = $brand === 'mada' ? 'mada' : ($brand !== '' ? 'credit' : null);
    }

    $amounts = is_array($order['amounts'] ?? null) ? $order['amounts'] : [];
    $subTotal = salla_minor($amounts['sub_total'] ?? 0);
    $discount = 0;
    foreach (is_array($amounts['discounts'] ?? null) ? $amounts['discounts'] : [] as $line) {
        $discount += salla_minor($line['discount'] ?? 0);
    }
    $lines = [];
    $withoutTax = 0;
    foreach (is_array($items) ? $items : [] as $item) {
        if (!is_array($item)) {
            continue;
        }
        $quantity = max(1, (int) ($item['quantity'] ?? 1));
        $net = salla_minor($item['amounts']['price_without_tax'] ?? 0);
        $tax = salla_minor($item['amounts']['tax']['amount'] ?? 0);
        $withoutTax += $net * $quantity;
        $lines[] = ['name' => (string) ($item['name'] ?? ''), 'sku' => is_string($item['sku'] ?? null) && $item['sku'] !== '' ? $item['sku'] : null,
            'quantity' => $quantity, 'net' => $net, 'tax' => (int) round($tax / $quantity)];
    }
    // The lines carry the same prices as the order's subtotal, with VAT or without it as the store shows them.
    $withTax = abs($withoutTax - $subTotal) > count($lines);
    $customer = is_array($order['customer'] ?? null) ? $order['customer'] : [];

    return [
        'id' => $orderId,
        'reference_id' => (string) ($order['reference_id'] ?? $orderId),
        'date' => salla_local_time($order['date'] ?? null) ?? gmdate('Y-m-d\TH:i:s'),
        'currency' => (string) ($amounts['total']['currency'] ?? $order['currency'] ?? 'SAR'),
        'customer_name' => trim(((string) ($customer['first_name'] ?? '')) . ' ' . ((string) ($customer['last_name'] ?? ''))) ?: null,
        'city' => is_string($customer['city'] ?? null) ? $customer['city'] : null,
        'payment_method' => $method,
        'card_scheme' => $scheme,
        'sub_total' => $subTotal,
        'shipping' => salla_minor($amounts['shipping_cost'] ?? 0),
        'discount' => $discount,
        'tax' => salla_minor($amounts['tax']['amount'] ?? 0),
        'total' => salla_minor($amounts['total'] ?? 0),
        'invoice_number' => is_array($invoice) && is_scalar($invoice['invoice_number'] ?? null) ? (string) $invoice['invoice_number'] : null,
        'invoice_uuid' => is_array($invoice) && is_string($invoice['uuid'] ?? null) ? $invoice['uuid'] : null,
        'lines' => array_map(static fn (array $l): array => [
            'name' => $l['name'], 'sku' => $l['sku'], 'quantity' => $l['quantity'], 'unit_price' => $withTax ? $l['net'] + $l['tax'] : $l['net'],
        ], $lines),
    ];
}

/**
 * The store's waiting refunds, each with the credit note Salla issued, whose VAT is used when Salla gives one.
 *
 * @return list<array>
 */
function salla_pending_refunds(PDO $pdo, int $storeId): array
{
    $stmt = $pdo->prepare("SELECT refund_key, order_id, reference_id, amount, refunded_at FROM salla_refunds WHERE store_id = ? AND environment = ? AND import_status = 'pending' ORDER BY id LIMIT 100");
    $stmt->execute([$storeId, current_environment()]);
    $refunds = [];
    foreach ($stmt->fetchAll() as $row) {
        $notes = salla_get($pdo, $storeId, '/orders/invoices', ['order_id' => (string) $row['order_id']])['data'] ?? [];
        $note = null;
        foreach (is_array($notes) ? $notes : [] as $candidate) {
            if (is_array($candidate) && stripos((string) ($candidate['type'] ?? ''), 'credit') !== false) {
                $note = $candidate;
            }
        }
        $amount = (int) $row['amount'];
        $refunds[] = [
            'id' => (string) $row['refund_key'],
            'order_id' => (string) $row['order_id'],
            'order_reference' => (string) $row['reference_id'],
            'date' => str_replace(' ', 'T', (string) $row['refunded_at']),
            'amount' => $amount,
            // Saudi prices hold 15% VAT, which is 3/23 of the price, when the credit note doesn't give the figure.
            'tax' => is_array($note) && isset($note['tax']['amount']) ? salla_minor($note['tax']['amount']) : (int) round($amount * 3 / 23),
            'credit_note_number' => is_array($note) && is_scalar($note['invoice_number'] ?? null) ? (string) $note['invoice_number'] : null,
        ];
    }
    return $refunds;
}

/**
 * Mark what the desktop brought in as imported, as one batch it can release, and return the batch's slb_ id; a key the connection already used returns its batch again.
 *
 * @throws SallaAlreadyClaimed when any of them is already imported, in which case none is claimed
 * @throws SallaBatchReleased when the key's batch has been released
 * @throws InvalidArgumentException for a bad key, an empty claim or an id the store does not have
 */
function salla_claim(PDO $pdo, array $store, array $connection, array $ids, string $idempotencyKey): string
{
    if (preg_match('/^[A-Za-z0-9_.:-]{1,64}$/D', $idempotencyKey) !== 1) {
        throw new InvalidArgumentException('idempotency_key must be 1 to 64 letters, digits, dots, colons, dashes or underscores.');
    }
    $wanted = [];
    $total = 0;
    foreach (array_keys(SALLA_CLAIM_TABLES) as $field) {
        $list = $ids[$field] ?? [];
        if (!is_array($list)) {
            throw new InvalidArgumentException($field . ' must be a list of ids.');
        }
        foreach ($list as $id) {
            if (!is_string($id) || $id === '' || strlen($id) > 64) {
                throw new InvalidArgumentException($field . ' must hold only id strings.');
            }
        }
        $wanted[$field] = array_values(array_unique($list));
        $total += count($wanted[$field]);
    }
    if ($total === 0) {
        throw new InvalidArgumentException('There is nothing to claim.');
    }
    if ($total > SALLA_CLAIM_MAX_IDS) {
        throw new InvalidArgumentException('A claim holds at most ' . SALLA_CLAIM_MAX_IDS . ' ids.');
    }
    $storeId = (int) $store['id'];
    $connectionId = (int) $connection['id'];
    $env = current_environment();

    $pdo->beginTransaction();
    try {
        // Two requests with one key wait for each other here, so the second sees the first's batch and replays it.
        $pdo->prepare('SELECT id FROM salla_connections WHERE id = ? AND store_id = ? AND environment = ? FOR UPDATE')->execute([$connectionId, $storeId, $env]);
        $stmt = $pdo->prepare('SELECT public_id, status FROM salla_import_batches WHERE connection_id = ? AND idempotency_key = ? AND environment = ?');
        $stmt->execute([$connectionId, $idempotencyKey, $env]);
        $existing = $stmt->fetch();
        if ($existing !== false) {
            $pdo->commit();
            if ($existing['status'] === 'reverted') {
                throw new SallaBatchReleased('The batch for this idempotency key was released.');
            }
            return (string) $existing['public_id'];
        }

        $rowIds = [];
        $counts = [];
        foreach (SALLA_CLAIM_TABLES as $field => $spec) {
            $counts[$spec['count']] = count($wanted[$field]);
            if ($wanted[$field] === []) {
                continue;
            }
            $stmt = $pdo->prepare(
                'SELECT id, import_status FROM ' . $spec['table'] . ' WHERE store_id = ? AND environment = ? AND ' . $spec['key']
                . ' IN (' . implode(', ', array_fill(0, count($wanted[$field]), '?')) . ') FOR UPDATE'
            );
            $stmt->execute(array_merge([$storeId, $env], $wanted[$field]));
            $rows = $stmt->fetchAll();
            if (count($rows) !== count($wanted[$field])) {
                throw new InvalidArgumentException($field . ' holds ids this store does not have.');
            }
            foreach ($rows as $row) {
                if ($row['import_status'] === 'imported') {
                    throw new SallaAlreadyClaimed('Some of these are already in the books.');
                }
            }
            $rowIds[$field] = array_map('intval', array_column($rows, 'id'));
        }

        $publicId = 'slb_' . bin2hex(random_bytes(12));
        $pdo->prepare(
            "INSERT INTO salla_import_batches (environment, store_id, connection_id, public_id, idempotency_key, status, object_counts, created_at)
             VALUES (?, ?, ?, ?, ?, 'completed', ?, UTC_TIMESTAMP())"
        )->execute([$env, $storeId, $connectionId, $publicId, $idempotencyKey, json_encode($counts)]);
        $batchId = (int) $pdo->lastInsertId();
        foreach ($rowIds as $field => $idsToMark) {
            $pdo->prepare(
                'UPDATE ' . SALLA_CLAIM_TABLES[$field]['table'] . " SET import_status = 'imported', import_batch_id = ?
                 WHERE store_id = ? AND environment = ? AND id IN (" . implode(', ', array_fill(0, count($idsToMark), '?')) . ')'
            )->execute(array_merge([$batchId, $storeId, $env], $idsToMark));
        }
        $pdo->commit();
        return $publicId;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Return a batch's orders and refunds to pending, found by its id or by the key it was claimed under; false when the store has no such batch.
 */
function salla_release(PDO $pdo, array $store, array $connection, string $batchPublicId, string $idempotencyKey): bool
{
    $storeId = (int) $store['id'];
    $env = current_environment();
    if (preg_match('/^slb_[0-9a-f]{24}$/D', $batchPublicId) === 1) {
        $stmt = $pdo->prepare('SELECT id, status FROM salla_import_batches WHERE public_id = ? AND store_id = ? AND environment = ?');
        $stmt->execute([$batchPublicId, $storeId, $env]);
    } elseif (preg_match('/^[A-Za-z0-9_.:-]{1,64}$/D', $idempotencyKey) === 1) {
        $stmt = $pdo->prepare('SELECT id, status FROM salla_import_batches WHERE idempotency_key = ? AND connection_id = ? AND environment = ?');
        $stmt->execute([$idempotencyKey, (int) $connection['id'], $env]);
    } else {
        return false;
    }
    $batch = $stmt->fetch();
    if ($batch === false) {
        return false;
    }
    if ($batch['status'] === 'reverted') {
        return true;
    }
    $pdo->beginTransaction();
    try {
        foreach (SALLA_CLAIM_TABLES as $spec) {
            $pdo->prepare('UPDATE ' . $spec['table'] . " SET import_status = 'pending', import_batch_id = NULL WHERE store_id = ? AND environment = ? AND import_batch_id = ?")
                ->execute([$storeId, $env, (int) $batch['id']]);
        }
        $pdo->prepare("UPDATE salla_import_batches SET status = 'reverted' WHERE id = ? AND environment = ?")->execute([(int) $batch['id'], $env]);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}
