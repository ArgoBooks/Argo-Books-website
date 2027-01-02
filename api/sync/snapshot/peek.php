<?php
// POST /api/sync/snapshot/peek (desktop owner): { company_uid, known_updated_at?, receiver_key? } answers { success, found, unchanged, ciphertext (left out when unchanged, null when not found), updated_at, server_now, queue_count, snapshot_limit_bytes, receiver: { label, claimed_at, last_pull_at, you } or null }.
require_once __DIR__ . '/../_bootstrap.php';

$data = sync_read_json_body();
$companyUid = sync_field($data, 'company_uid');
$owner = sync_require_owner($companyUid);

if ($companyUid === '' || strlen($companyUid) > 64) {
    sync_fail(400, 'INVALID_COMPANY', 'company_uid (max 64 chars) is required.');
}
$receiverKey = sync_field($data, 'receiver_key');

$snapshot = sync_read_snapshot($companyUid, $owner, sync_parse_utc($data['known_updated_at'] ?? null));
$answer = [
    'success' => true,
    'found' => $snapshot['found'],
    'unchanged' => $snapshot['unchanged'],
    'updated_at' => sync_utc($snapshot['updated_at']),
    'server_now' => sync_utc($snapshot['server_now']),
    'queue_count' => $snapshot['queue_count'],
    'snapshot_limit_bytes' => sync_snapshot_limit_bytes(),
    'receiver' => sync_receiver_answer(sync_read_receiver($companyUid, $owner), $receiverKey !== '' ? $receiverKey : null),
];
if (!$snapshot['unchanged']) {
    $answer['ciphertext'] = $snapshot['ciphertext'];
}

sync_respond(200, $answer);
