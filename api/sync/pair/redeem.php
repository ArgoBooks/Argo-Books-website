<?php
// POST /api/sync/pair/redeem (phone, no auth; the QR's pairing token is the credential): { pairing_token, device_label } answers { success, device_token, device_id, company_uid, company_label }.
require_once __DIR__ . '/../_bootstrap.php';

if (rate_limit_hit('sync_redeem', get_client_ip())) {
    sync_rate_limited('sync_redeem');
}

$data = sync_read_json_body();
$token = sync_field($data, 'pairing_token');
$deviceLabel = substr(sync_field($data, 'device_label'), 0, 255);
if ($token === '') {
    sync_fail(400, 'INVALID_TOKEN', 'pairing_token is required.');
}

$device = redeem_pairing_token($token, $deviceLabel);
if ($device === null) {
    sync_fail(410, 'PAIRING_EXPIRED', 'This pairing code has expired or was already used.');
}

sync_respond(200, [
    'success' => true,
    'device_token' => $device['device_token'],
    'device_id' => $device['device_id'],
    'company_uid' => $device['company_uid'],
    'company_label' => $device['company_label'],
]);
