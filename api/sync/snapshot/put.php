<?php
// POST /api/sync/snapshot/put (desktop owner): { company_uid, ciphertext } answers { success, updated_at } with updated_at in UTC ISO-8601 with Z.
require_once __DIR__ . '/../_bootstrap.php';

$data = sync_read_json_body();
$companyUid = sync_field($data, 'company_uid');
$owner = sync_require_owner($companyUid);

$ciphertext = is_string($data['ciphertext'] ?? null) ? $data['ciphertext'] : '';
if ($companyUid === '' || strlen($companyUid) > 64 || $ciphertext === '') {
    sync_fail(400, 'INVALID_INPUT', 'company_uid (max 64 chars) and ciphertext are required.');
}

$updatedAt = sync_store_snapshot($companyUid, $owner, $ciphertext);
sync_respond(200, ['success' => true, 'updated_at' => sync_utc($updatedAt)]);
