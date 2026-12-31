<?php
// The buy button lands here, and a logged-in user without Premium goes on to Stripe's checkout page for the plan and billing cycle they picked on the pricing page.

session_start();
require_once __DIR__ . '/../../../premium_stripe.php';
require_once __DIR__ . '/../../../community/users/user_functions.php';
require_once __DIR__ . '/../../../community/affiliate/affiliate_functions.php';
require_once __DIR__ . '/../../../accountant_functions.php';
require_once __DIR__ . '/../../../resources/icons.php';

$plan = premium_checkout_plan($_GET['plan'] ?? null);

// Stripe's page sells one plan per visit, so a link without a cycle goes to the plan cards where the toggle is.
$cycle = $_GET['billing'] ?? '';
if (!in_array($cycle, ['monthly', 'yearly'], true)) {
    header('Location: ../../' . ($plan === 'premium_payroll' ? '?plan=premium_payroll#premium-payroll' : '#plans'));
    exit;
}

$unsold = !premium_sold_in(visitor_country());
if ($unsold) {
    http_response_code(403);
} else {
    // The click is counted before the sign-in step so the funnel shows how many buyers that step loses.
    try {
        track_referral_event('premium_buy_click', ['event_data' => ['billing_cycle' => $cycle, 'plan' => $plan]]);
    } catch (Throwable $e) {
        error_log('premium checkout: could not track the buy click: ' . $e->getMessage());
    }

    // require_login() falls back to REQUEST_URI, so ?billing= and ?plan= survive the login round-trip.
    require_login();

    $userId = (int) $_SESSION['user_id'];

    // A subscription whose renewal Stripe is still retrying is fixed on the billing page, since a second checkout would bill them twice.
    $stmt = $pdo->prepare("SELECT 1 FROM premium_subscriptions WHERE user_id = ? AND environment = ? AND (status = 'past_due' OR " . premium_entitled_sql() . ') LIMIT 1');
    $stmt->execute([$userId, current_environment()]);
    $replaces = null;
    if ($stmt->fetchColumn()) {
        // A subscription billed in rupees changes plan or billing cycle through a new checkout, which ends the old subscription once it is paid.
        $current = get_user_premium_subscription($userId);
        $currentPlan = ($current['plan_tier'] ?? '') === 'premium_payroll' ? 'premium_payroll' : 'premium';
        if (($_GET['change'] ?? '') !== '1' || $current === null || !premium_changes_by_checkout($current, visitor_country())
            || ($currentPlan === $plan && ($current['billing_cycle'] ?? '') === $cycle)) {
            header('Location: ../../../community/users/subscription.php');
            exit;
        }
        $replaces = $current;
    }

    $stmt = $pdo->prepare('SELECT email FROM community_users WHERE id = ?');
    $stmt->execute([$userId]);
    $email = (string) $stmt->fetchColumn();

    // A code that no longer applies goes back to the review page, which says why, so the buyer never pays a price they didn't see.
    $code = checkout_discount_normalise_code($_GET['code'] ?? '');
    if ($code !== '' && $replaces === null) {
        $discount = checkout_discount_find($pdo, $code);
        if ($discount === null || checkout_discount_refusal($pdo, $discount, $userId, $plan) !== null) {
            header('Location: ../review/?' . http_build_query(['plan' => $plan, 'billing' => $cycle, 'code' => $code]));
            exit;
        }
    }

    $visitorId = $_COOKIE[ARGO_VISITOR_COOKIE] ?? null;
    $sourceCode = $_SESSION['referral_source'] ?? null;
    // Creating an account or logging in resets the session, so the visitor cookie's first-touch source is the fallback.
    if (empty($sourceCode) && !empty($visitorId)) {
        $sourceCode = get_referral_source_for_visitor($visitorId);
    }
    // An accountant's code typed in the app is the buyer's own choice of accountant, so it wins over an older first visit.
    $sourceCode = accountant_checkout_source($sourceCode);
    // An affiliate is credited only when their click is recent enough to have driven this sale.
    if (!empty($sourceCode) && !affiliate_source_within_window($visitorId, $sourceCode, current_environment())) {
        $sourceCode = null;
    }

    try {
        $url = premium_start_checkout($pdo, $userId, $email, $cycle, [
            'visitor_id' => $visitorId,
            'source_code' => $sourceCode,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? null,
            'country' => visitor_country(),
            'discount_code' => $code,
        ], $plan, $replaces);
        try {
            track_referral_event('premium_checkout', [
                'source_code' => $sourceCode,
                'user_id' => $userId,
                'event_data' => array_filter(['billing_cycle' => $cycle, 'plan' => $plan, 'discount_code' => $code]),
            ]);
        } catch (Throwable $e) {
            error_log('premium checkout: could not track the trip to Stripe: ' . $e->getMessage());
        }
        header('Location: ' . $url, true, 303);
        exit;
    } catch (PremiumNotSoldThere $e) {
        $unsold = true;
        http_response_code(403);
    } catch (PremiumStripeUnavailable $e) {
        http_response_code(503);
    }
}

$hide_offer_bar = true;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex,follow">
    <link rel="shortcut icon" type="image/x-icon" href="../../../resources/images/argo-logo/argo-icon.ico">
    <title>Checkout - Argo Books</title>

    <script src="../../../resources/scripts/main.js"></script>

    <link rel="stylesheet" href="../../../resources/styles/custom-colors.css">
    <link rel="stylesheet" href="../../../resources/styles/button.css">
    <link rel="stylesheet" href="../../../resources/header/style.css">
    <link rel="stylesheet" href="../../../resources/header/dark.css">
    <link rel="stylesheet" href="../../../resources/footer/style.css">
    <link rel="stylesheet" href="../thank-you/style.css">
</head>

<body>
    <header>
        <?php include __DIR__ . '/../../../resources/header/header.php'; ?>
    </header>

    <div class="thank-you-container">
        <?php if ($unsold): ?>
        <h1>Premium can't be bought from your country</h1>
        <p class="subtitle">The Free plan is yours to use for as long as you like.</p>
        <div class="cta-buttons">
            <a href="../../../downloads/" class="btn btn-premium">Get Argo Books free</a>
            <a href="../../../contact-us/" class="btn btn-outline-premium">Contact support</a>
        </div>
        <?php else: ?>
        <h1>Checkout isn't available right now</h1>
        <p class="subtitle">You haven't been charged. Please try again in a few minutes.</p>
        <div class="cta-buttons">
            <a href="?<?= htmlspecialchars(http_build_query(['billing' => $cycle, 'plan' => $plan] + ($replaces !== null ? ['change' => '1'] : []) + (($code ?? '') !== '' ? ['code' => $code] : []))) ?>" class="btn btn-premium">Try again</a>
            <a href="../../../contact-us/" class="btn btn-outline-premium">Contact support</a>
        </div>
        <?php endif; ?>
    </div>

    <footer class="footer">
        <?php include __DIR__ . '/../../../resources/footer/footer.php'; ?>
    </footer>
</body>

</html>
