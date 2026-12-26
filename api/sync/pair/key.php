<?php
// POST /api/sync/pair/key (phone device token): answers { success, pending: true } until the desktop delivers, then { success, encrypted_sync_key } once, after which the pairing row is gone.
require_once __DIR__ . '/../_bootstrap.php';

sync_require_device();

$result = fetch_and_consume_pairing_key((string) $_SERVER['HTTP_X_SYNC_DEVICE_TOKEN']);
if ($result === null) {
    sync_fail(404, 'NOT_FOUND', 'Pairing not found.');
}

if (isset($result['pending'])) {
    sync_respond(200, ['success' => true, 'pending' => true]);
}

sync_respond(200, [
    'success' => true,
    'encrypted_sync_key' => $result['encrypted_sync_key'],
]);
