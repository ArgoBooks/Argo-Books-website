<?php
// Looks up an accountant's code for the upgrade window: who it belongs to and what it gives the client at checkout.

require_once __DIR__ . '/_accountant_api.php';

accountant_api_require_post();
$body = accountant_api_body();
accountant_api_limit('accountant_lookup_ip', get_client_ip());

$affiliate = accountant_by_code(accountant_api_string($body, 'code', 40));
if ($affiliate === null || $affiliate['status'] !== 'approved') {
    accountant_api_fail(404, 'NOT_FOUND', 'We do not know that code. Check it with your accountant.');
}

$code = (string) accountant_code_from_source($affiliate['source_code']);
accountant_api_ok([
    'code' => $code,
    'name' => $affiliate['full_name'],
    'firm' => $affiliate['firm_name'],
    'verified' => true,
    'offer' => $affiliate['reward_mode'] === 'client_discount' ? 'half_price_first_year' : 'free_month',
    'checkout_url' => site_url('/a/' . $code . '?to=checkout&via=code'),
]);
