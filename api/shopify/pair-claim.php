<?php
// Pairs this computer's Argo Books company with the Shopify store whose code it was given, and answers with the connection token.

require_once __DIR__ . '/../portal/portal-helper.php';
require_once __DIR__ . '/../../shopify/lib/desktop_api.php';

set_portal_headers();
require_method(['POST']);
header('Cache-Control: no-store');

$pdo = shopify_desktop_pdo();
$ip = get_client_ip();
if (rate_limit_exceeded('shopify_pair_claim', $ip)) {
    send_rate_limited_response('shopify_pair_claim');
}

// The key is bound to the raw device id, the value validate_license() compares.
$deviceId = (string) ($_SERVER['HTTP_X_DEVICE_ID'] ?? '');
$ownerIdentityHash = authenticate_device_request();
if ($ownerIdentityHash === null || strlen($deviceId) > 255) {
    send_error_response(400, 'Missing X-Device-Id header.', 'MISSING_DEVICE_ID');
}

$body = shopify_desktop_body(SHOPIFY_SUMMARY_MAX_BYTES);
$companyUid = is_string($body['company_uid'] ?? null) ? trim($body['company_uid']) : '';
if ($companyUid === '' || strlen($companyUid) > 64) {
    send_error_response(400, 'Missing required field: company_uid', 'MISSING_FIELDS');
}

$claim = shopify_pairing_claim($pdo, is_string($body['code'] ?? null) ? $body['code'] : '', [
    'owner_identity_hash' => $ownerIdentityHash,
    'company_uid' => $companyUid,
    'company_label' => is_string($body['company_label'] ?? null) ? $body['company_label'] : '',
    'device_id' => $deviceId,
    'app_version' => is_string($body['app_version'] ?? null) ? $body['app_version'] : null,
]);
if ($claim === null) {
    rate_limit_record('shopify_pair_claim', $ip);
    send_error_response(400, "That code didn't work. Check it in Shopify or get a new one.", 'INVALID_CODE');
}

$shop = $claim['shop'];
$plan = shopify_desktop_plan($shop);
send_json_response(200, [
    'success' => true,
    'connection_token' => $claim['token'],
    'shop' => [
        'domain' => (string) $shop['shop_domain'],
        'name' => (string) ($shop['shop_name'] ?? $shop['shop_domain']),
        'currency' => $shop['currency'],
        'timezone' => $shop['iana_timezone'],
    ],
    'import_from' => shopify_desktop_import_from($shop),
    'plan' => $plan['plan'],
    'license_key' => $plan['license_key'],
]);
