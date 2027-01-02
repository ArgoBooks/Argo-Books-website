<?php
// The Manage Billing and Add payroll buttons post here, and the subscriber goes on to Stripe's billing page to change their card, switch plans, see invoices or cancel.

session_start();
require_once __DIR__ . '/../../premium_stripe.php';
require_once __DIR__ . '/user_functions.php';
require_once __DIR__ . '/../../statistics.php';

require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST'
    || !hash_equals((string) ($_SESSION['csrf_token'] ?? ''), (string) ($_POST['csrf_token'] ?? ''))) {
    header('Location: subscription.php');
    exit;
}

$subscription = get_user_premium_subscription($_SESSION['user_id']);
if (!$subscription || ($subscription['payment_method'] ?? '') !== 'stripe' || empty($subscription['stripe_customer_id'])) {
    header('Location: subscription.php');
    exit;
}

$switchTo = ($_POST['switch'] ?? '') === 'premium_payroll' && premium_can_add_payroll($subscription, visitor_country()) ? 'premium_payroll' : null;

try {
    header('Location: ' . premium_billing_portal_url($subscription, $switchTo, visitor_country()), true, 303);
} catch (PremiumStripeUnavailable $e) {
    $_SESSION['subscription_error'] = "Your billing page isn't available right now. Please try again in a few minutes.";
    header('Location: subscription.php');
}
exit;
