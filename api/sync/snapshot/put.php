<?php
// POST /api/sync/snapshot/put (desktop owner): { company_uid, ciphertext, receiver_key, receiver_label } answers { success, updated_at } with updated_at in UTC ISO-8601 with Z; a body over snapshot_limit_bytes answers 413 PAYLOAD_TOO_LARGE with limit_bytes, and any file but the company's receiver gets 409 NOT_RECEIVER.
require_once __DIR__ . '/../_bootstrap.php';

$data = sync_read_json_body(sync_snapshot_limit_bytes());
$companyUid = sync_field($data, 'company_uid');
$owner = sync_require_owner($companyUid);

$ciphertext = is_string($data['ciphertext'] ?? null) ? $data['ciphertext'] : '';
if ($companyUid === '' || strlen($companyUid) > 64 || $ciphertext === '') {
    sync_fail(400, 'INVALID_INPUT', 'company_uid (max 64 chars) and ciphertext are required.');
}
$receiver = sync_receiver_from_request($data);

$updatedAt = sync_as_receiver($companyUid, $owner, $receiver, static fn (): int => sync_store_snapshot($companyUid, $owner, $ciphertext));
sync_respond(200, ['success' => true, 'updated_at' => sync_utc($updatedAt)]);
