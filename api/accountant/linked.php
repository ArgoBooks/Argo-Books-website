<?php
// The accountant a company is linked with, for Settings > Accountant in the client's app.

require_once __DIR__ . '/_accountant_api.php';

accountant_api_require_post();
$body = accountant_api_body();
accountant_api_limit('accountant_lookup_ip', get_client_ip());

$hash = strtolower(accountant_api_string($body, 'company_hash', 64));
if (!accountant_company_hash_valid($hash)) {
    accountant_api_fail(400, 'INVALID', 'The company is missing.');
}

$stmt = $pdo->prepare("SELECT a.* FROM accountant_clients c JOIN affiliates a ON a.id = c.affiliate_id AND a.environment = c.environment
    WHERE c.company_hash = ? AND c.environment = ? AND a.kind = 'accountant' AND a.status IN ('pending', 'approved')
    ORDER BY c.linked_at DESC LIMIT 1");
$stmt->execute([$hash, current_environment()]);
$affiliate = $stmt->fetch();
if (!$affiliate) {
    accountant_api_ok(['linked' => false]);
}

$verified = $affiliate['status'] === 'approved';
accountant_api_ok([
    'linked' => true,
    'name' => $affiliate['full_name'],
    'firm' => $affiliate['firm_name'],
    'email' => accountant_account_email($affiliate),
    'verified' => $verified,
    'code' => $verified ? accountant_code_from_source($affiliate['source_code']) : null,
    'offer' => !$verified ? null : ($affiliate['reward_mode'] === 'client_discount' ? 'half_price_first_year' : 'free_month'),
    'listing' => accountant_is_listed($affiliate) ? accountant_profile_url($affiliate) : null,
]);
