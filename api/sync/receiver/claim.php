<?php
// POST /api/sync/receiver/claim (desktop owner on sync v2): { company_uid, receiver_key, receiver_label } makes this company file the one that books what the phones send, answering { success, previous: { label, claimed_at, last_pull_at } or null }, or 409 RECEIVER_BUSY while the file it replaces is still adding items it pulled.
require_once __DIR__ . '/../_bootstrap.php';

if (rate_limit_hit('sync_receiver', get_client_ip())) {
    sync_rate_limited('sync_receiver');
}

$data = sync_read_json_body();
$companyUid = sync_field($data, 'company_uid');
$owner = sync_require_owner($companyUid);

if ($companyUid === '' || strlen($companyUid) > 64) {
    sync_fail(400, 'INVALID_COMPANY', 'company_uid (max 64 chars) is required.');
}
$receiver = sync_receiver_from_request($data);
if ($receiver === null) {
    sync_fail(400, 'RECEIVER_REQUIRED', 'Only a desktop on sync v2 can choose the file that receives.');
}

sync_respond(200, ['success' => true] + sync_claim_receiver($companyUid, $owner, $receiver));
