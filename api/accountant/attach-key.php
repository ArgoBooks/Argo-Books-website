<?php
// Ties a client's Premium key to a company file the accountant keeps, in place of a computer, and answers with the plan that file gets.

require_once __DIR__ . '/_accountant_api.php';
require_once __DIR__ . '/../../license_functions.php';
require_once __DIR__ . '/../../plan_pass.php';

accountant_api_require_post();
$body = accountant_api_body();
$auth = accountant_api_accountant($body);
$affiliate = $auth['affiliate'];

$clientKey = strtoupper(accountant_api_string($body, 'client_key', 50));
$hash = strtolower(accountant_api_string($body, 'company_hash', 64));
$companyId = accountant_api_string($body, 'company_id', 100);
if ($companyId !== '') {
    $hash = accountant_company_hash($companyId);
}
$companyName = accountant_api_string($body, 'company_name', 200);
if ($clientKey === '' || !accountant_company_hash_valid($hash)) {
    accountant_api_fail(400, 'INVALID', 'Enter your client\'s Premium key.');
}
if (rate_limit_exceeded('accountant_api_auth', get_client_ip())) {
    accountant_api_fail(429, 'RATE_LIMITED', 'Too many tries. Please try again in ' . rate_limit_wait_phrase('accountant_api_auth') . '.');
}

$stmt = $pdo->prepare('SELECT plan_tier FROM premium_subscription_keys WHERE subscription_key = ?');
$stmt->execute([$clientKey]);
$tier = $stmt->fetchColumn();
if ($tier === false || $tier === PREMIUM_ACCOUNTANT_TIER) {
    rate_limit_record('accountant_api_auth', get_client_ip());
    accountant_api_fail(404, 'INVALID_KEY', 'That is not a client\'s Premium key.');
}

$redeemed = redeem_premium_key($clientKey, ACCOUNTANT_KEPT_DEVICE_PREFIX . $hash);
if (empty($redeemed['success'])) {
    rate_limit_record('accountant_api_auth', get_client_ip());
    accountant_api_fail(422, (string) ($redeemed['status'] ?? 'invalid_key') === 'expired' ? 'EXPIRED' : 'INVALID_KEY',
        ($redeemed['status'] ?? '') === 'expired' ? 'Your client\'s Premium has ended. Ask them to renew it.' : 'That key is not valid.');
}

$subscriptionId = (string) $redeemed['subscription_id'];
accountant_link_client((int) $affiliate['id'], $hash, $companyName ?: null, null, 'kept', $subscriptionId);
accountant_note_company_plan($hash, $subscriptionId, $companyName ?: null);

$plan = premium_plan_tier((string) ($redeemed['plan'] ?? 'premium'));
$validUntil = plan_pass_valid_until((string) $redeemed['end_date'], ACCOUNTANT_PLAN_PASS_GRACE_DAYS);
accountant_api_ok([
    'plan' => $plan,
    'plan_valid_until' => $validUntil,
    'plan_pass' => $companyId !== '' ? plan_pass_sign($companyId, $plan, $validUntil) : null,
    'message' => 'Your client\'s ' . premium_plan_name($plan) . ' now covers this file.',
]);
