<?php
session_start();
require_once __DIR__ . '/../../db_connect.php';
require_once __DIR__ . '/../community_functions.php';
require_once __DIR__ . '/user_functions.php';
require_once __DIR__ . '/../affiliate/affiliate_functions.php';
require_once __DIR__ . '/../../premium_entitlement.php';
require_once __DIR__ . '/../../refer_friend.php';

require_once __DIR__ . '/../../resources/icons.php';

// Check for remember me cookie and auto-login user if valid
if (!isset($_SESSION['user_id']) && isset($_COOKIE['remember_me'])) {
    check_remember_me();
}

require_login();

$user_id = (int) $_SESSION['user_id'];
$user = get_user($user_id);
if (!$user) {
    header('Location: logout.php');
    exit;
}

$just_verified = !empty($_SESSION['just_verified']);
unset($_SESSION['just_verified']);

// The affiliate link shows only after someone applies; newcomers find the program through /affiliates/.
$has_applied_affiliate = get_affiliate_for_user($user_id, current_environment()) !== null;

$subscription = get_user_premium_subscription($user_id);
$status = $subscription['status'] ?? '';
$has_premium = in_array($status, ['active', 'cancelled', 'past_due', 'payment_failed'], true);
$end_date = $subscription ? date('F j, Y', strtotime($subscription['end_date'])) : '';
$billed_by_stripe = $subscription && ($subscription['payment_method'] ?? '') === 'stripe';

if ($status === 'active') {
    $plan_note = $billed_by_stripe ? "Renews on $end_date" : "Premium until $end_date";
} elseif ($status === 'cancelled') {
    $plan_note = "Cancelled. Premium stays on until $end_date";
} elseif ($status === 'past_due' || $status === 'payment_failed') {
    $plan_note = 'Your last payment did not go through. Update your card to keep Premium.';
} elseif ($status === 'expired') {
    $plan_note = "Your Premium plan ended on $end_date.";
} else {
    $plan_note = 'Unlimited invoices, receipt scanning, bank imports and more with Premium.';
}

$status_labels = [
    'active' => 'Active',
    'cancelled' => 'Cancelled',
    'past_due' => 'Payment due',
    'payment_failed' => 'Payment due',
];

$settings = [
    [
        'href' => 'edit_profile.php',
        'icon' => 'user',
        'title' => 'Username and picture',
        'detail' => $user['username'],
    ],
    [
        'href' => 'change_email.php',
        'icon' => 'mail',
        'title' => 'Email address',
        'detail' => $user['email'],
    ],
    [
        'href' => 'change_password.php',
        'icon' => 'lock',
        'title' => 'Password',
        'detail' => 'Change the password you sign in with',
    ],
    [
        'href' => 'email_preferences.php',
        'icon' => 'bell',
        'title' => 'Email preferences',
        'detail' => 'Choose which emails you get from us',
    ],
];
if ($has_applied_affiliate) {
    $settings[] = [
        'href' => '../affiliate/',
        'icon' => 'dollar',
        'title' => 'Affiliate program',
        'detail' => 'Your referral link, earnings and payouts',
    ];
}

// The card shows once the app has tied a friend's link to this account, which happens when the person has Premium.
try {
    $refer_link = refer_link_for_user($pdo, $user_id);
    $refer = $refer_link !== null ? refer_summary($pdo, $refer_link) : null;
} catch (PDOException $e) {
    error_log('My Account: could not load Refer a friend: ' . $e->getMessage());
    $refer = null;
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex,follow">
    <link rel="shortcut icon" type="image/x-icon" href="../../resources/images/argo-logo/argo-icon.ico">
    <title>My Account - Argo Books</title>

    <script src="../../resources/scripts/main.js"></script>

    <link rel="stylesheet" href="profile.css">
    <link rel="stylesheet" href="../../resources/styles/button.css">
    <link rel="stylesheet" href="../../resources/styles/custom-colors.css">
    <link rel="stylesheet" href="../../resources/header/style.css">
    <link rel="stylesheet" href="../../resources/header/dark.css">
    <link rel="stylesheet" href="../../resources/footer/style.css">
</head>

<body>
    <header>
        <?php include __DIR__ . '/../../resources/header/header.php'; ?>
    </header>

    <main class="account-page">
        <h1>My Account</h1>

        <?php if ($just_verified): ?>
            <div class="account-notice">Your email is verified and your account is ready.</div>
        <?php endif; ?>

        <section class="account-identity">
            <?php if (!empty($user['avatar'])): ?>
                <img class="account-photo" src="../<?php echo htmlspecialchars($user['avatar']); ?>" alt="">
            <?php else: ?>
                <div class="account-photo account-photo-letter"><?php echo htmlspecialchars(strtoupper(substr($user['username'], 0, 1))); ?></div>
            <?php endif; ?>
            <div class="account-identity-text">
                <h2><?php echo htmlspecialchars($user['username']); ?></h2>
                <p><?php echo htmlspecialchars($user['email']); ?></p>
                <p class="account-since">Member since <?php echo date('F Y', strtotime($user['created_at'])); ?></p>
            </div>
        </section>

        <section class="account-card account-plan <?php echo $has_premium ? 'is-premium' : 'is-free'; ?>">
            <div class="account-plan-text">
                <div class="account-plan-name">
                    <h2><?php echo $has_premium ? htmlspecialchars(premium_plan_name($subscription['plan_tier'] ?? 'premium')) : 'Free plan'; ?></h2>
                    <?php if ($has_premium): ?>
                        <span class="account-badge status-<?php echo htmlspecialchars($status); ?>"><?php echo htmlspecialchars($status_labels[$status]); ?></span>
                    <?php endif; ?>
                </div>
                <?php if ($has_premium): ?>
                    <p class="account-plan-cycle"><?php echo $subscription['billing_cycle'] === 'yearly' ? 'Yearly' : 'Monthly'; ?>, <?= htmlspecialchars(premium_subscription_price_text($subscription)) ?></p>
                <?php endif; ?>
                <p class="account-plan-note"><?php echo htmlspecialchars($plan_note); ?></p>
            </div>
            <?php if ($has_premium): ?>
                <a href="subscription.php" class="btn btn-blue">Manage subscription</a>
            <?php else: ?>
                <a href="../../pricing/" class="btn btn-blue">Get Premium</a>
            <?php endif; ?>
        </section>

        <?php if ($refer !== null) { include __DIR__ . '/refer_card.php'; } ?>

        <section class="account-card account-settings">
            <h2>Settings</h2>
            <ul>
                <?php foreach ($settings as $row): ?>
                    <li>
                        <a href="<?php echo htmlspecialchars($row['href']); ?>">
                            <span class="account-settings-icon"><?= svg_icon($row['icon'], 20, '', null, 'stroke-linecap="round" stroke-linejoin="round"') ?></span>
                            <span class="account-settings-text">
                                <span class="account-settings-title"><?php echo htmlspecialchars($row['title']); ?></span>
                                <span class="account-settings-detail"><?php echo htmlspecialchars($row['detail']); ?></span>
                            </span>
                            <span class="account-settings-arrow"><?= svg_icon('chevron-right', 18) ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>

        <a href="logout.php" class="btn btn-gray account-logout">Log out</a>
    </main>

    <footer class="footer">
        <?php include __DIR__ . '/../../resources/footer/footer.php'; ?>
    </footer>
</body>

</html>
