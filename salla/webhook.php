<?php
// Receives Salla's events for the Argo Books app: the install with its tokens, removal, saved settings, orders and refunds.

require_once __DIR__ . '/lib/stores.php';

const SALLA_WEBHOOK_MAX_BYTES = 1048576;

if (!salla_enabled()) {
    http_response_code(404);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    exit;
}

$raw = file_get_contents('php://input', false, null, 0, SALLA_WEBHOOK_MAX_BYTES + 1);
if ($raw === false || strlen($raw) > SALLA_WEBHOOK_MAX_BYTES) {
    http_response_code(413);
    exit;
}
$secret = salla_config()['webhook_secret'];
$signature = strtolower(trim((string) ($_SERVER['HTTP_X_SALLA_SIGNATURE'] ?? '')));
if ($secret === '' || !hash_equals(hash_hmac('sha256', $raw, $secret), $signature)) {
    error_log('salla webhook: a request with a missing or wrong signature was refused');
    http_response_code(401);
    exit;
}

$event = json_decode($raw, true);
$name = is_array($event) && is_string($event['event'] ?? null) ? $event['event'] : '';
$merchantId = is_array($event) && is_numeric($event['merchant'] ?? null) ? (int) $event['merchant'] : 0;
$data = is_array($event['data'] ?? null) ? $event['data'] : [];
if ($name === '' || $merchantId <= 0) {
    http_response_code(400);
    exit;
}

$pdo = $GLOBALS['pdo'];
$env = current_environment();
$hash = hash('sha256', $raw);

// Salla sends an event up to three more times until it is answered, so each body is handled once.
$seen = $pdo->prepare('INSERT IGNORE INTO salla_webhook_events (environment, event_hash, event, merchant_id, received_at) VALUES (?, ?, ?, ?, UTC_TIMESTAMP())');
$seen->execute([$env, $hash, substr($name, 0, 60), $merchantId]);
if ($seen->rowCount() === 0) {
    http_response_code(200);
    exit;
}
$pdo->prepare('DELETE FROM salla_webhook_events WHERE environment = ? AND received_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 7 DAY) LIMIT 200')->execute([$env]);

try {
    if ($name === 'app.store.authorize') {
        if (!is_string($data['access_token'] ?? null) || $data['access_token'] === '') {
            throw new RuntimeException('app.store.authorize came without an access token');
        }
        $storeId = salla_store_authorize($pdo, $merchantId, $data);
        try {
            salla_store_read_facts($pdo, $storeId);
        } catch (SallaUnavailable | SallaReauthNeeded $e) {
            error_log('salla webhook: reading store ' . $storeId . ' failed: ' . $e->getMessage());
        }
        salla_pairing_code_send($pdo, $storeId);
    } elseif (($store = salla_store_by_merchant($pdo, $merchantId)) !== null) {
        $storeId = (int) $store['id'];
        switch ($name) {
            case 'app.uninstalled':
                salla_store_uninstall($pdo, $storeId);
                break;
            case 'app.settings.updated':
                // Saving the app's settings in the Salla dashboard is how a merchant asks for a new code.
                salla_pairing_code_send($pdo, $storeId);
                break;
            case 'order.refunded':
                salla_order_index($pdo, $storeId, $data);
                salla_refund_index($pdo, $storeId, $data);
                break;
            case 'order.deleted':
                $pdo->prepare("UPDATE salla_orders SET counts = 0 WHERE store_id = ? AND environment = ? AND order_id = ? AND import_status = 'pending'")
                    ->execute([$storeId, $env, substr((string) ($data['id'] ?? ''), 0, 32)]);
                break;
            case 'order.status.updated':
                $order = is_array($data['order'] ?? null) ? $data['order'] : $data;
                if (!isset($order['status']['slug']) && is_array($data['status'] ?? null)) {
                    $order['status'] = $data['status'];
                }
                salla_order_index($pdo, $storeId, $order);
                break;
            default:
                if (str_starts_with($name, 'order.')) {
                    salla_order_index($pdo, $storeId, $data);
                }
        }
    }
} catch (Throwable $e) {
    // Forgetting the event lets Salla's next attempt handle it.
    $pdo->prepare('DELETE FROM salla_webhook_events WHERE environment = ? AND event_hash = ?')->execute([$env, $hash]);
    error_log('salla webhook: ' . $name . ' for merchant ' . $merchantId . ' failed: ' . $e->getMessage());
    http_response_code(500);
    exit;
}

http_response_code(200);
