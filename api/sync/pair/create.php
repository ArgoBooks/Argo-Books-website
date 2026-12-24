<?php
// POST /api/sync/pair/create (desktop owner): { company_uid, company_label, receiver_key?, receiver_label? } answers { success, pairing_token, short_code, expires_in_seconds }; a v2 desktop's file becomes the receiver when the company has none.
require_once __DIR__ . '/../_bootstrap.php';

$data = sync_read_json_body();
$companyUid = sync_field($data, 'company_uid');
$owner = sync_require_owner($companyUid);

if (rate_limit_hit('sync_pair', get_client_ip())) {
    sync_rate_limited('sync_pair');
}

$companyLabel = sync_field($data, 'company_label');
if ($companyUid === '' || strlen($companyUid) > 64) {
    sync_fail(400, 'INVALID_COMPANY', 'company_uid is required.');
}
if (strlen($companyLabel) > 255) {
    $companyLabel = substr($companyLabel, 0, 255);
}

if (isset($data['receiver_key']) && ($receiver = sync_receiver_from_request($data)) !== null) {
    sync_receiver_if_none($companyUid, $owner, $receiver);
}

$pairing = create_pairing_token($owner, $companyUid, $companyLabel);
sync_respond(200, [
    'success' => true,
    'pairing_token' => $pairing['token'],
    'short_code' => $pairing['short_code'],
    'expires_in_seconds' => 600,
]);
