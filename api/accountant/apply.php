<?php
// The in-app sign-up for Argo accountants: makes the website account, the pending application and the licence, already active on this computer.

require_once __DIR__ . '/_accountant_api.php';

accountant_api_require_post();
$body = accountant_api_body();
accountant_api_limit('accountant_apply_ip', get_client_ip());

$deviceId = accountant_api_string($body, 'device_id', 255);
if ($deviceId === '') {
    accountant_api_fail(400, 'DEVICE_REQUIRED', 'The device ID is required.');
}

$result = accountant_apply([
    'full_name' => $body['full_name'] ?? '',
    'firm_name' => $body['firm'] ?? ($body['firm_name'] ?? ''),
    'email' => $body['email'] ?? '',
    'phone' => $body['phone'] ?? '',
    'country' => $body['country'] ?? '',
    'region' => $body['region'] ?? '',
    'city' => $body['city'] ?? '',
    'body' => isset($body['body']) && is_string($body['body']) ? $body['body'] : null,
    'membership_number' => $body['membership_number'] ?? '',
    'website' => $body['website'] ?? '',
    'directory_listed' => !empty($body['list_in_directory']),
    'agree_terms' => !empty($body['agrees_to_terms']),
    'reward_mode' => ($body['reward_mode'] ?? '') === 'give_to_clients' ? 'client_discount' : 'payout',
    'code' => $body['code'] ?? '',
    'invite_code' => accountant_api_string($body, 'invite_code', 16),
], null, $deviceId);

if (!$result['ok'] || $result['licence_key'] === null) {
    accountant_api_fail(422, 'INVALID', $result['message'] ?: 'We could not make your licence. Please try again.');
}

accountant_api_ok([
    'status' => 'pending',
    'license_key' => $result['licence_key'],
    'code' => accountant_code_from_source($result['affiliate']['source_code']),
    'account_created' => $result['created_account'],
    'message' => 'Accountant mode is on. We will email you once we have checked your membership.',
]);
