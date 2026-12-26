<?php
// POST /api/sync/pair/claim (phone, no auth; the short code is the credential): { code, phone_public_key, device_label } answers { success, company_uid, company_label, device_token, device_id }.
require_once __DIR__ . '/../_bootstrap.php';

if (rate_limit_hit('sync_claim', get_client_ip())) {
    sync_rate_limited('sync_claim');
}

$data = sync_read_json_body();
$code = sync_field($data, 'code');
$phonePublicKey = sync_field($data, 'phone_public_key');
$deviceLabel = substr(sync_field($data, 'device_label'), 0, 255);

// One answer for a wrong, expired or used code, so a caller cannot learn which codes exist.
$invalidCode = static function (): never {
    sync_fail(400, 'INVALID_CODE', 'That code is not valid or has expired.');
};

if ($code === '' || strlen($code) > 64) {
    $invalidCode();
}
if ($phonePublicKey === '' || strlen($phonePublicKey) > 2000 || !preg_match('/^[A-Za-z0-9+\/=]+$/', $phonePublicKey)) {
    sync_fail(400, 'INVALID_KEY', 'phone_public_key must be a non-empty base64 string.');
}

$result = claim_pairing_code($code, $phonePublicKey, $deviceLabel);
if (!$result) {
    $invalidCode();
}

sync_respond(200, [
    'success' => true,
    'company_uid' => $result['company_uid'],
    'company_label' => $result['company_label'],
    'device_token' => $result['device_token'],
    'device_id' => $result['device_id'],
]);
