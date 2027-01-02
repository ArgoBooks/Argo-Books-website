<?php
// An accountant's short link, /a/{code}: records the visit under the accountant's source and goes on to the downloads page, pricing or checkout.

session_start();
require_once __DIR__ . '/../accountant_functions.php';

$code = accountant_normalize_code((string) ($_GET['code'] ?? ''));
$to = (string) ($_GET['to'] ?? '');
$billing = in_array($_GET['billing'] ?? '', ['monthly', 'yearly'], true) ? $_GET['billing'] : null;
$plan = ($_GET['plan'] ?? '') === 'premium_payroll' ? 'premium_payroll' : 'premium';

$destination = match (true) {
    $to === 'checkout' && $billing !== null => site_url('/pricing/premium/checkout/?' . http_build_query(['billing' => $billing, 'plan' => $plan])),
    $to === 'checkout', $to === 'pricing' => site_url('/pricing/'),
    default => site_url('/downloads/'),
};

$accountant = accountant_code_valid($code) && $pdo !== null ? accountant_by_code($code) : null;
if ($accountant === null) {
    header('Location: ' . ($code === '' ? site_url('/accountants/') : $destination), true, 302);
    exit;
}

// The link only credits a verified accountant, and a pending one's link still takes the visitor where they meant to go.
if ($accountant['status'] === 'approved') {
    $_GET['source'] = $accountant['source_code'];
    require __DIR__ . '/../track_referral.php';
    // A code typed into the app is the buyer's own choice of accountant, so it wins over an older first visit at checkout.
    if (($_GET['via'] ?? '') === 'code') {
        $_SESSION['referral_source'] = $accountant['source_code'];
        setcookie(ACCOUNTANT_CODE_COOKIE, $accountant['source_code'], [
            'expires' => time() + 30 * 86400, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true, 'samesite' => 'Lax',
        ]);
    }
}

header('Location: ' . $destination, true, 302);
exit;
