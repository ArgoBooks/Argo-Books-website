<?php
// POST /api/sync/pair/status (desktop owner): { pairing_token } answers { success, status, phone_public_key?, device_label? }, the last two once the phone has claimed it.
require_once __DIR__ . '/../_bootstrap.php';

$data = sync_read_json_body();
$owner = sync_require_owner();

$token = sync_field($data, 'pairing_token');
if ($token === '') {
    sync_fail(400, 'INVALID_TOKEN', 'pairing_token is required.');
}

$status = get_pairing_status($token, $owner);
if (!$status) {
    sync_fail(404, 'NOT_FOUND', 'Pairing not found.');
}

sync_respond(200, array_merge(['success' => true], $status));
