<?php
// The accountant's reward choice from the licence screen: pay_me for the commission, give_to_clients for half price for referred customers' first year.

require_once __DIR__ . '/_accountant_api.php';

accountant_api_require_post();
$body = accountant_api_body();
$auth = accountant_api_accountant($body);

$mode = match ($body['reward_mode'] ?? '') {
    'give_to_clients', 'client_discount' => 'client_discount',
    'pay_me', 'payout' => 'payout',
    default => null,
};
if ($mode === null) {
    accountant_api_fail(400, 'INVALID', 'The reward must be pay_me or give_to_clients.');
}

accountant_set_reward_mode($auth['affiliate'], $mode);
accountant_api_ok(['reward_mode' => $mode === 'client_discount' ? 'give_to_clients' : 'pay_me']);
