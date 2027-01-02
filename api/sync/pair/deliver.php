<?php
// POST /api/sync/pair/deliver (desktop owner): { pairing_token, encrypted_sync_key } answers { success } once the phone has claimed the pairing.
require_once __DIR__ . '/../_bootstrap.php';

$data = sync_read_json_body();
$owner = sync_require_owner();

$token = sync_field($data, 'pairing_token');
if ($token === '') {
    sync_fail(400, 'INVALID_TOKEN', 'pairing_token is required.');
}

$encryptedSyncKey = sync_field($data, 'encrypted_sync_key');
if ($encryptedSyncKey === '' || strlen($encryptedSyncKey) > 4000 || !preg_match('/^[A-Za-z0-9+\/=]+$/', $encryptedSyncKey)) {
    sync_fail(400, 'INVALID_KEY', 'encrypted_sync_key must be a non-empty base64 string.');
}

if (!deliver_pairing_key($token, $owner, $encryptedSyncKey)) {
    sync_fail(400, 'INVALID_PAIRING', 'That pairing is not ready to receive a key.');
}

sync_respond(200, ['success' => true]);
