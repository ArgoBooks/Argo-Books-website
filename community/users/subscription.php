<?php
session_start();
require_once __DIR__ . '/../../db_connect.php';
require_once __DIR__ . '/../community_functions.php';
require_once __DIR__ . '/user_functions.php';
require_once __DIR__ . '/../../config/pricing.php';
require_once __DIR__ . '/../../premium_stripe.php';
require_once __DIR__ . '/../../shared/currencies.php';
require_once __DIR__ . '/../../resources/icons.php';

$localPrices = premium_display_prices(visitor_country());
$localPayroll = $localPrices['plans']['premium_payroll'];
$localAmount = fn(float $amount) => htmlspecialchars(($localPayroll['exact'] ? '' : '≈ ') . premium_display_amount($localPayroll, $amount));

require_login();

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$user_id = $_SESSION['user_id'];

$error_message = $_SESSION['subscription_error'] ?? '';
unset($_SESSION['subscription_error']);

$premium_subscription = get_user_premium_subscription($user_id);

$payment_history = [];
if ($premium_subscription) {
    $stmt = $pdo->prepare("
        SELECT * FROM premium_subscription_payments
        WHERE subscription_id = ? AND environment = ?
        ORDER BY created_at DESC
    ");
    $stmt->execute([$premium_subscription['subscription_id'], current_environment()]);
    $payment_history = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$status = $premium_subscription['status'] ?? '';
$statusLabels = [
    'active' => 'Active',
    'cancelled' => 'Cancelled',
    'past_due' => 'Payment due',
    'expired' => 'Expired',
];
// Only a subscription Stripe bills has a billing page; promo and reseller keys do not.
$hasBillingPage = $premium_subscription
    && ($premium_subscription['payment_method'] ?? '') === 'stripe'
    && !empty($premium_subscription['stripe_customer_id'])
    && $status !== 'expired';
$canAddPayroll = $premium_subscription && premium_can_add_payroll($premium_subscription, visitor_country());
$planTier = premium_plan_tier($premium_subscription['plan_tier'] ?? null);
$planFeatures = get_plan_features()['premium']['features'];
if ($planTier === 'premium_payroll') {
    $planFeatures = array_merge($planFeatures, get_plan_features()['premium_payroll']['features']);
} elseif ($planTier === 'premium_payroll_ca') {
    $planFeatures[] = ['label' => 'Canadian payroll: pay runs, remittances, T4s and ROEs'];
}
// A Canadian payroll holder already runs payroll, so what the switch adds for them is the US.
$addPayrollLabel = $planTier === 'premium_payroll_ca' ? 'Add US payroll' : 'Add payroll';
$isYearly = ($premium_subscription['billing_cycle'] ?? '') === 'yearly';
$payrollCycle = $isYearly ? 'yearly' : 'monthly';
$billedCurrency = $premium_subscription ? premium_billed_currency($premium_subscription) : 'CAD';
$payrollGroup = premium_payroll_price_group($billedCurrency);
$ownGroup = $premium_subscription ? premium_subscription_price_group($billedCurrency, ($premium_subscription['price_group'] ?? null) ?: null) : null;
$payrollAmount = $payrollGroup === null ? null : premium_group_price($payrollGroup, 'premium_payroll', $payrollCycle);
$premiumAmount = $ownGroup === null ? null : premium_group_price($ownGroup, 'premium', $payrollCycle);
$showMoney = fn(float $amount) => $billedCurrency === 'CAD' ? premium_cad_amount($amount) : premium_money_with_code($amount, $billedCurrency);
$payrollDifference = $payrollAmount !== null && $premiumAmount !== null && $payrollAmount > $premiumAmount ? $showMoney($payrollAmount - $premiumAmount) : null;
$payrollPrice = $payrollAmount === null ? null : $showMoney($payrollAmount);
// A subscription that changes plan through a new checkout is offered every other plan and billing cycle at its own group's price.
$planChanges = [];
$planChangeTaxNote = null;
if ($premium_subscription && $ownGroup !== null && premium_changes_by_checkout($premium_subscription, visitor_country())) {
    $currentPlan = $planTier === 'premium_payroll' ? 'premium_payroll' : 'premium';
    $planChangeTaxNote = premium_tax_note($ownGroup['countries'][0] ?? null, $ownGroup['tax_included']);
    foreach (['premium', 'premium_payroll'] as $plan) {
        foreach (['monthly', 'yearly'] as $cycle) {
            $amount = premium_group_price($ownGroup, $plan, $cycle) ?? premium_group_price($payrollGroup ?? $ownGroup, $plan, $cycle);
            if (($plan === $currentPlan && $cycle === $payrollCycle) || $amount === null) {
                continue;
            }
            $planChanges[] = [
                'url' => '../../pricing/premium/checkout/?' . http_build_query(['billing' => $cycle, 'plan' => $plan, 'change' => '1']),
                'label' => premium_plan_name($plan) . ', ' . $cycle . ': ' . premium_money($amount, $billedCurrency, 0) . ($cycle === 'yearly' ? ' a year' : ' a month'),
            ];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex,follow">
    <meta name="description" content="Manage your Premium Subscription - Argo Community">
    <meta name="author" content="Argo">
    <link rel="shortcut icon" type="image/x-icon" href="../../resources/images/argo-logo/argo-icon.ico">
    <title>Premium Subscription - Argo Community</title>

    <script src="../../resources/scripts/main.js"></script>

    <link rel="stylesheet" href="subscription.css">
    <link rel="stylesheet" href="../../resources/styles/button.css">
    <link rel="stylesheet" href="../../resources/styles/custom-colors.css">
    <link rel="stylesheet" href="../../resources/styles/link.css">
    <link rel="stylesheet" href="../../resources/header/style.css">
    <link rel="stylesheet" href="../../resources/header/dark.css">
    <link rel="stylesheet" href="../../resources/footer/style.css">
</head>

<body>
    <header>
        <?php include __DIR__ . '/../../resources/header/header.php'; ?>
    </header>

    <div class="subscription-page-container">
        <div class="page-header">
            <div class="title-container">
                <h1>Premium Subscription</h1>
            </div>

            <div class="button-container">
                <a href="profile.php" class="link-no-underline back-link">
                    <?= svg_icon('arrow-back', 16) ?>
                    Back to My Account
                </a>
            </div>
        </div>

        <?php if ($error_message): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error_message); ?></div>
        <?php endif; ?>

        <div class="subscription-section">
            <h2>Subscription Status</h2>

            <?php if ($premium_subscription): ?>
                <?php $endDate = date('F j, Y', strtotime($premium_subscription['end_date'])); ?>
                <div class="subscription-card">
                    <div class="subscription-header">
                        <div class="subscription-plan">
                            <span class="plan-name"><?= htmlspecialchars(premium_plan_name($planTier)) ?></span>
                            <span class="billing-cycle"><?= $isYearly ? 'Yearly' : 'Monthly' ?></span>
                        </div>
                        <div class="subscription-status <?php echo htmlspecialchars($status); ?>">
                            <span class="status-badge"><?php echo htmlspecialchars($statusLabels[$status] ?? ucfirst($status)); ?></span>
                        </div>
                    </div>

                    <div class="subscription-details">
                        <div class="detail-grid">
                            <div class="detail-item">
                                <span class="detail-label">License Key</span>
                                <span class="detail-value">
                                    <a href="resend_subscription_id.php" class="send-id-link" title="Send license key to your email">
                                        <?= svg_icon('mail-alt', 16) ?>
                                        Send to Email
                                    </a>
                                </span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">Price</span>
                                <span class="detail-value"><?= htmlspecialchars(premium_subscription_price_text($premium_subscription)) ?>/<?php echo $premium_subscription['billing_cycle'] === 'yearly' ? 'year' : 'month'; ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">Started</span>
                                <span class="detail-value"><?php echo date('F j, Y', strtotime($premium_subscription['start_date'])); ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label"><?php echo $status === 'active' ? 'Next Billing Date' : 'Access Until'; ?></span>
                                <span class="detail-value"><?php echo $endDate; ?></span>
                            </div>
                        </div>
                    </div>

                    <?php if ($status === 'cancelled'): ?>
                        <div class="subscription-notice cancelled">
                            <?= svg_icon('alert-circle', 20) ?>
                            <div>
                                <p>Your subscription is cancelled.</p>
                                <p class="notice-detail">Premium features stay on until <strong><?php echo $endDate; ?></strong>. Changed your mind? You can renew it from your billing page.</p>
                            </div>
                        </div>
                    <?php elseif ($status === 'past_due'): ?>
                        <div class="subscription-notice payment-failed">
                            <?= svg_icon('alert-triangle', 20) ?>
                            <div>
                                <p><strong>Your last payment didn't go through</strong></p>
                                <p class="notice-detail">Update your card on your billing page to keep Premium. We'll try the payment again automatically.</p>
                            </div>
                        </div>
                    <?php elseif ($status === 'expired'): ?>
                        <div class="subscription-notice expired">
                            <?= svg_icon('x-circle', 20) ?>
                            <div>
                                <p>Your subscription has ended.</p>
                                <p class="notice-detail">Subscribe again to turn Premium features back on.</p>
                            </div>
                        </div>
                        <div class="subscription-actions">
                            <a href="../../pricing/#plans" class="btn btn-premium">Subscribe Again</a>
                        </div>
                    <?php endif; ?>

                    <?php if ($hasBillingPage): ?>
                        <div class="subscription-actions">
                            <form method="post" action="billing-portal.php">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                <button type="submit" class="btn btn-premium">Manage Billing</button>
                            </form>
                            <?php if ($canAddPayroll): ?>
                                <form method="post" action="billing-portal.php">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                    <input type="hidden" name="switch" value="premium_payroll">
                                    <button type="submit" class="btn btn-outline-premium"><?= $addPayrollLabel ?></button>
                                </form>
                            <?php endif; ?>
                        </div>
                        <?php if ($planChanges !== []): ?>
                            <p class="billing-hint">Update your card, download invoices or cancel.</p>
                            <div class="subscription-actions">
                                <?php foreach ($planChanges as $change): ?>
                                    <a href="<?= htmlspecialchars($change['url']) ?>" class="btn btn-outline-premium"><?= htmlspecialchars($change['label']) ?></a>
                                <?php endforeach; ?>
                            </div>
                            <p class="billing-hint">A new plan or billing cycle starts a new subscription at its price<?= $planChangeTaxNote !== null ? ', ' . htmlspecialchars(premium_tax_note_in_sentence($planChangeTaxNote)) : '' ?>, and the unused part of this one is refunded.</p>
                        <?php else: ?>
                            <p class="billing-hint">Update your card, switch plans or between monthly and yearly, download invoices or cancel.</p>
                        <?php endif; ?>
                        <?php if ($canAddPayroll && $payrollDifference !== null): ?>
                            <p class="billing-hint"><?= $addPayrollLabel ?> for <?= htmlspecialchars($payrollDifference) ?> more a <?= $isYearly ? 'year' : 'month' ?>. You pay the difference for the rest of this period today.</p>
                        <?php elseif ($canAddPayroll && $payrollPrice !== null): ?>
                            <p class="billing-hint">Premium with payroll is <?= htmlspecialchars($payrollPrice) ?> a <?= $isYearly ? 'year' : 'month' ?>. When you <?= lcfirst($addPayrollLabel) ?>, you pay the difference for the rest of this period today.</p>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>

                <div class="features-section">
                    <h3>Features Included</h3>
                    <div class="features-grid">
                        <?php foreach ($planFeatures as $feature): ?>
                            <div class="feature-item">
                                <?= svg_icon('check-rounded') ?>
                                <span><?= render_feature_label($feature) ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

            <?php else: ?>
                <?php // The app's Add payroll button brings Premium holders here, and a license key, lifetime deal or Shopify plan has no subscription on this account to change. ?>
                <div class="no-subscription-card">
                    <div class="no-subscription-icon">
                        <?= svg_icon('subscription', 48, '', 1.5) ?>
                    </div>
                    <h3>No Subscription on This Account</h3>
                    <p>Premium with payroll includes everything in Premium and adds payroll for Canada and the US. It is a separate subscription from a license key or lifetime deal.</p>
                    <p>If you pay for Argo Books through the Shopify app, change your plan in your Shopify admin.</p>
                    <?php if (!$localPrices['sellable']): ?>
                        <p>Premium can't be bought from your country. The Free plan is yours to use for as long as you like.</p>
                    <?php elseif (!$localPrices['payroll_offered']): ?>
                        <p>Premium with payroll can't be bought from your country.</p>
                        <a href="../../pricing/" class="btn btn-premium btn-subscribe">See Premium</a>
                    <?php else: ?>
                    <div class="pricing-preview">
                        <span class="price"><?= $localAmount($localPayroll['monthly']) ?></span>
                        <span class="period"><?= htmlspecialchars($localPayroll['code_label']) ?>/month</span>
                        <span class="divider">or</span>
                        <span class="price"><?= $localAmount($localPayroll['yearly']) ?></span>
                        <span class="period"><?= htmlspecialchars($localPayroll['code_label']) ?>/year (save <?= $localAmount($localPayroll['savings']) ?>)</span>
                    </div>
                    <?php if (!$localPayroll['exact']): ?>
                        <p><?= premium_cad_amount($localPayroll['cad_monthly']) ?> a month or <?= premium_cad_amount($localPayroll['cad_yearly']) ?> a year, charged in your currency at Stripe's rate, plus any sales tax.</p>
                    <?php elseif ($localPayroll['tax_note'] !== null): ?>
                        <p><?= htmlspecialchars($localPayroll['tax_note']) ?>.</p>
                    <?php endif; ?>
                    <a href="../../pricing/?plan=premium_payroll#premium-payroll" class="btn btn-premium btn-subscribe">Get the payroll plan</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="subscription-section">
            <h2>Payment History</h2>

            <?php if (!empty($payment_history)): ?>
                <div class="payment-history-table">
                    <table>
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Type</th>
                                <th>Amount</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $paymentTypeLabels = [
                                'initial' => 'First payment',
                                'renewal' => 'Renewal',
                                'cycle_change' => 'Plan change',
                            ];
                            ?>
                            <?php foreach ($payment_history as $payment): ?>
                                <?php $paymentType = $payment['payment_type'] ?? 'initial'; ?>
                                <tr>
                                    <td><?php echo date('M j, Y', strtotime($payment['created_at'])); ?></td>
                                    <td>
                                        <span class="payment-type <?php echo htmlspecialchars($paymentType); ?>">
                                            <?php echo htmlspecialchars($paymentTypeLabels[$paymentType] ?? ucfirst($paymentType)); ?>
                                        </span>
                                    </td>
                                    <td><?= htmlspecialchars(premium_amount_text($payment)) ?></td>
                                    <td>
                                        <span class="payment-status <?php echo htmlspecialchars($payment['status']); ?>">
                                            <?php echo htmlspecialchars(ucfirst($payment['status'])); ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($hasBillingPage): ?>
                    <p class="billing-hint">Amounts are before tax. Your receipts with tax are on your billing page.</p>
                <?php endif; ?>
            <?php else: ?>
                <div class="no-payment-history">
                    <p>No payment history available.</p>
                </div>
            <?php endif; ?>
        </div>

        <div class="subscription-section help-section">
            <h2>Need Help?</h2>
            <p>If you have questions about your subscription or need assistance, please contact our support team.</p>
            <a href="../../contact-us/" class="btn btn-outline">Contact Support</a>
        </div>
    </div>

    <footer class="footer">
        <?php include __DIR__ . '/../../resources/footer/footer.php'; ?>
    </footer>
</body>

</html>
