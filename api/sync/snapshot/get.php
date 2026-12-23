<?php
// POST /api/sync/snapshot/get (phone device token): { known_updated_at? } answers { success, unchanged, ciphertext (left out when unchanged), updated_at, server_now, queue_count }, or 404 NO_SNAPSHOT with server_now and queue_count.
require_once __DIR__ . '/../_bootstrap.php';

$device = sync_require_device();
$data = sync_read_json_body(null, true);

$snapshot = sync_read_snapshot($device['company_uid'], $device['owner_identity_hash'], sync_parse_utc($data['known_updated_at'] ?? null));
$times = [
    'updated_at' => sync_utc($snapshot['updated_at']),
    'server_now' => sync_utc($snapshot['server_now']),
    'queue_count' => $snapshot['queue_count'],
];

if (!$snapshot['found']) {
    sync_fail(404, 'NO_SNAPSHOT', 'No snapshot yet. Open Argo Books on your computer to sync.', $times);
}
if ($snapshot['unchanged']) {
    sync_respond(200, ['success' => true, 'unchanged' => true] + $times);
}

sync_respond(200, ['success' => true, 'unchanged' => false, 'ciphertext' => $snapshot['ciphertext']] + $times);
