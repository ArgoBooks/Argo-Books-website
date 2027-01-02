<?php
// Pairs this computer's Argo Books company with the Salla store whose code it was given, and answers with the connection token.

require_once __DIR__ . '/../portal/portal-helper.php';
require_once __DIR__ . '/../../salla/lib/desktop_api.php';

set_portal_headers();
require_method(['POST']);
header('Cache-Control: no-store');

$pdo = salla_desktop_pdo();
$ip = get_client_ip();

$deviceId = (string) ($_SERVER['HTTP_X_DEVICE_ID'] ?? '');
$ownerIdentityHash = authenticate_device_request();
if ($ownerIdentityHash === null || strlen($deviceId) > 255) {
    send_error_response(400, 'Missing X-Device-Id header.', 'MISSING_DEVICE_ID');
}

$body = salla_desktop_body(SALLA_DESKTOP_BODY_MAX_BYTES);
$companyUid = is_string($body['company_uid'] ?? null) ? trim($body['company_uid']) : '';
if ($companyUid === '' || strlen($companyUid) > 64) {
    send_error_response(400, 'Missing required field: company_uid', 'MISSING_FIELDS');
}

// Counted before the claim runs, so a burst of parallel guesses cannot all pass the check first.
if (rate_limit_hit('salla_pair_claim', $ip)) {
    send_rate_limited_response('salla_pair_claim');
}
$claim = salla_pairing_claim($pdo, is_string($body['code'] ?? null) ? $body['code'] : '', [
    'owner_identity_hash' => $ownerIdentityHash,
    'company_uid' => $companyUid,
    'company_label' => is_string($body['company_label'] ?? null) ? $body['company_label'] : '',
    'device_id' => $deviceId,
    'app_version' => is_string($body['app_version'] ?? null) ? $body['app_version'] : null,
]);
if ($claim === null) {
    send_error_response(400, "That code didn't work. Open the Argo Books app in Salla for a new one.", 'INVALID_CODE');
}
rate_limit_uncount('salla_pair_claim', $ip);

$store = $claim['store'];
send_json_response(200, [
    'success' => true,
    'connection_token' => $claim['token'],
    'store_id' => (string) $store['merchant_id'],
    'store_name' => $store['store_name'],
    'store_domain' => $store['store_domain'],
    'import_from' => $store['import_from'],
]);
