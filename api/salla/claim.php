<?php
// Marks the Salla orders and refunds the desktop brought into its books as imported, as one batch it can release on an undo.

require_once __DIR__ . '/../portal/portal-helper.php';
require_once __DIR__ . '/../../salla/lib/desktop_api.php';

set_portal_headers();
require_method(['POST']);
header('Cache-Control: no-store');

$pdo = salla_desktop_pdo();
['connection' => $connection, 'store' => $store] = salla_desktop_auth($pdo);
$body = salla_desktop_body(SALLA_CLAIM_MAX_BYTES);

try {
    $batchId = salla_claim($pdo, $store, $connection, [
        'order_ids' => $body['order_ids'] ?? [],
        'refund_ids' => $body['refund_ids'] ?? [],
    ], is_string($body['idempotency_key'] ?? null) ? $body['idempotency_key'] : '');
} catch (SallaBatchReleased $e) {
    send_error_response(409, 'That import was undone. Sync again to bring it back in.', 'BATCH_RELEASED');
} catch (SallaAlreadyClaimed $e) {
    send_error_response(409, 'Some of these are already in your books. Sync again to see what is left.', 'ALREADY_CLAIMED');
} catch (InvalidArgumentException $e) {
    send_error_response(400, $e->getMessage(), 'INVALID_REQUEST');
}

send_json_response(200, ['success' => true, 'batch_id' => $batchId]);
