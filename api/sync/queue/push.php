<?php
// POST /api/sync/queue/push (phone device token): { ciphertext, op_id? } answers { success, op_id } with op_id echoed (null when not sent); the same op_id pushed again while its first copy waits stores nothing new; a body over the limit answers 413 PAYLOAD_TOO_LARGE with limit_bytes, and a company with SYNC_QUEUE_MAX_ITEMS waiting answers 429 QUEUE_FULL.
require_once __DIR__ . '/../_bootstrap.php';

$device = sync_require_device();

// Each phone has its own allowance, so phones sharing an office connection do not use up each other's.
if (rate_limit_hit('sync_push_device', 'device:' . $device['device_id'])) {
    sync_rate_limited('sync_push_device');
}
if (rate_limit_hit('sync_push', get_client_ip())) {
    sync_rate_limited('sync_push');
}
if (rate_limit_hit('sync_push_daily', get_client_ip())) {
    sync_rate_limited('sync_push_daily');
}

$data = sync_read_json_body(sync_push_limit_bytes());

$ciphertext = is_string($data['ciphertext'] ?? null) ? $data['ciphertext'] : '';
if ($ciphertext === '') {
    sync_fail(400, 'INVALID_INPUT', 'ciphertext is required.');
}

$opId = $data['op_id'] ?? null;
if ($opId !== null && (!is_string($opId) || !preg_match('/^[A-Za-z0-9-]{1,64}$/D', $opId))) {
    sync_fail(400, 'INVALID_OP_ID', 'op_id must be 1 to 64 letters, digits or hyphens.');
}

if (sync_queue_full($device['device_id'], $opId)) {
    // The phone keeps the item and sends it again later, by when the computer may have added what is waiting.
    header('Retry-After: 3600');
    sync_fail(429, 'QUEUE_FULL', 'Too many items are waiting for your computer. Open Argo Books on your computer so it can add them.');
}

if (sync_queue_push($device['device_id'], $ciphertext, $opId) === null) {
    sync_fail(401, 'DEVICE_REVOKED', 'This phone is no longer connected to the company. Connect it again from Argo Books on your computer.');
}

sync_respond(200, ['success' => true, 'op_id' => $opId]);
