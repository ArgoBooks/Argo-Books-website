<?php
// Returns an import batch's orders and refunds to pending when the merchant undoes the import, found by batch id or by the key it was claimed under.

require_once __DIR__ . '/../portal/portal-helper.php';
require_once __DIR__ . '/../../salla/lib/desktop_api.php';

set_portal_headers();
require_method(['POST']);
header('Cache-Control: no-store');

$pdo = salla_desktop_pdo();
['connection' => $connection, 'store' => $store] = salla_desktop_auth($pdo);
$body = salla_desktop_body(SALLA_DESKTOP_BODY_MAX_BYTES);

$batchId = is_string($body['batch_id'] ?? null) ? $body['batch_id'] : '';
$key = is_string($body['idempotency_key'] ?? null) ? $body['idempotency_key'] : '';
if (!salla_release($pdo, $store, $connection, $batchId, $key)) {
    send_error_response(404, "That import wasn't found.", 'NOT_FOUND');
}

send_json_response(200, ['success' => true]);
