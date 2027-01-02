<?php
// The plan review before Stripe, for a buyer with a checkout code: what each billing cycle costs under the offer, date by date, so nothing new appears on Stripe's page.

session_start();
require_once __DIR__ . '/../../../premium_stripe.php';
require_once __DIR__ . '/../../../checkout_discounts.php';
require_once __DIR__ . '/../../../partners/lib/partner_page.php';
require_once __DIR__ . '/../../../community/users/user_functions.php';
require_once __DIR__ . '/../../../rate_limit_helper.php';
require_once __DIR__ . '/../../../statistics.php';
require_once __DIR__ . '/../../../resources/icons.php';
require_once __DIR__ . '/../../../resources/includes/site-base-path.php';
require_once __DIR__ . '/../../../partials/fonts.php';

$plan = premium_checkout_plan($_GET['plan'] ?? null);
$cycle = ($_GET['billing'] ?? '') === 'yearly' ? 'yearly' : 'monthly';
$code = checkout_discount_normalise_code($_GET['code'] ?? '');
$typedCode = trim((string) ($_GET['code'] ?? ''));

require_login();
$userId = (int) $_SESSION['user_id'];

$stmt = $pdo->prepare("SELECT 1 FROM premium_subscriptions WHERE user_id = ? AND environment = ? AND (status = 'past_due' OR " . premium_entitled_sql() . ') LIMIT 1');
$stmt->execute([$userId, current_environment()]);
if ($stmt->fetchColumn()) {
    header('Location: ' . site_base_path() . 'community/users/subscription.php');
    exit;
}

$country = visitor_country();
if (!premium_sold_in($country)) {
    header('Location: ' . site_base_path() . 'pricing/premium/checkout/?' . http_build_query(['plan' => $plan, 'billing' => $cycle]));
    exit;
}

$stmt = $pdo->prepare('SELECT email FROM community_users WHERE id = ?');
$stmt->execute([$userId]);
$email = (string) $stmt->fetchColumn();

$discount = null;
$codeError = null;
if ($typedCode !== '') {
    if (rate_limit_exceeded('checkout_code_ip', get_client_ip())) {
        $codeError = 'Too many codes tried from here. Please wait ' . rate_limit_wait_phrase('checkout_code_ip') . ' and try again.';
    } else {
        $discount = $code !== '' ? checkout_discount_find($pdo, $code) : null;
        if ($discount === null) {
            rate_limit_record('checkout_code_ip', get_client_ip());
            $codeError = "We don't recognise that code. Check it and try again.";
        } else {
            $codeError = checkout_discount_refusal($pdo, $discount, $userId, $plan);
            if ($codeError !== null) {
                $discount = null;
            }
        }
    }
}

['group' => $group] = premium_checkout_price($country, $plan);
$currency = $group['currency'];
$start = time();
$planName = premium_plan_name($plan);
$cycles = [];
foreach (['monthly', 'yearly'] as $option) {
    $price = premium_group_price($group, $plan, $option);
    $schedule = $discount !== null ? checkout_discount_schedule($discount, $price, $option, $currency, $start) : null;
    $cycles[$option] = [
        'price' => $price,
        'schedule' => $schedule,
        'summary' => $schedule !== null ? checkout_discount_summary($schedule) : checkout_discount_money($price, $currency, false) . ($option === 'yearly' ? ' a year.' : ' a month.'),
        'lines' => checkout_review_lines($schedule, $price, $option, $currency, $planName, $start),
        'url' => '?' . http_build_query(array_filter(['plan' => $plan, 'billing' => $option, 'code' => $discount['code'] ?? ''])),
    ];
}

partner_review_render([
    'email' => $email,
    'plan' => $plan,
    'planName' => $planName,
    'cycle' => $cycle,
    'cycles' => $cycles,
    'discount' => $discount,
    'typedCode' => $discount === null ? $typedCode : '',
    'codeError' => $codeError,
    'currency' => $currency,
    'taxIncluded' => !empty($group['tax_included']),
    'features' => get_plan_features()[$plan]['features'] ?? [],
    'continueUrl' => site_base_path() . 'pricing/premium/checkout/?' . http_build_query(array_filter(['plan' => $plan, 'billing' => $cycle, 'code' => $discount['code'] ?? ''])),
]);
