<?php require_once __DIR__ . '/../partials/schema.php'; ?>
<?php require_once __DIR__ . '/../community/affiliate/affiliate_functions.php'; ?>
<?php require_once __DIR__ . '/../config/pricing.php'; ?>
<?php
$friend_days = affiliate_customer_trial_days();
$friend_offer = $friend_days === 30 ? 'first month of Premium free' : 'first ' . $friend_days . ($friend_days === 1 ? ' day' : ' days') . ' of Premium free';
$free_time = $friend_days === 30 ? 'free month' : 'free ' . $friend_days . ($friend_days === 1 ? ' day' : ' days');
$cad = fn(float $amount): string => 'CA$' . (floor($amount) == $amount ? number_format($amount) : number_format($amount, 2));
$monthly = $cad(premium_plan_price('premium', 'monthly'));
$yearly = $cad(premium_plan_price('premium', 'yearly'));
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <!-- SEO Meta Tags -->
    <meta name="description" content="Read the Argo Books Referral Terms. Share your link, your friend gets their first month of Premium free, and you get a free month for each friend who pays.">
    <meta name="keywords" content="argo books referral terms, refer a friend, free month of premium">

    <!-- Open Graph Meta Tags -->
    <meta property="og:title" content="Referral Terms - Argo Books">
    <meta property="og:description" content="Share your link, your friend gets their first month of Premium free, and you get a free month for each friend who pays.">
    <meta property="og:url" content="https://argorobots.com/legal/referral-terms.php">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Argo Books">
    <meta property="og:locale" content="en_CA">

    <!-- Twitter Meta Tags -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="Referral Terms - Argo Books">
    <meta name="twitter:description" content="Share your link, your friend gets their first month of Premium free, and you get a free month for each friend who pays.">
    <meta property="og:image" content="https://argorobots.com/resources/images/og/og-home.png">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="twitter:image" content="https://argorobots.com/resources/images/og/og-home.png">

    <!-- Canonical URL -->
    <link rel="canonical" href="https://argorobots.com/legal/referral-terms.php">

    <!-- Breadcrumb Schema -->
    <script type="application/ld+json"><?= argo_breadcrumb_schema(["Home" => "/", "Referral Terms" => "/legal/referral-terms.php"]) ?></script>

    <link rel="shortcut icon" type="image/x-icon" href="../resources/images/argo-logo/argo-icon.ico">
    <title>Referral Terms - Argo Books</title>

    <script src="../resources/scripts/main.js"></script>

    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="../resources/styles/button.css">
    <link rel="stylesheet" href="../resources/styles/custom-colors.css">
    <link rel="stylesheet" href="../resources/styles/link.css">
    <link rel="stylesheet" href="../resources/header/style.css">
    <link rel="stylesheet" href="../resources/header/dark.css">
    <link rel="stylesheet" href="../resources/footer/style.css">
</head>

<body>
    <header>
        <?php include __DIR__ . '/../resources/header/header.php'; ?>
    </header>
    <main>

    <div class="legal-container">
        <div class="legal-content">
            <h1>Referral Terms</h1>

            <h2>Introduction</h2>
            <p>These terms cover Refer a friend in Argo Books. You share your link, your friend gets their
                <?php echo $friend_offer; ?>, and you get a free month of Premium for each friend who pays. By sharing
                your link, you agree to these terms.</p>

            <h2>Your Link</h2>
            <ul>
                <li>Your link is argorobots.com/f/ followed by six letters and numbers. It carries no name, company
                    or email address.</li>
                <li>You find it in Argo Books by clicking the gift button at the top of the window. It works
                    straight away, with no sign up.</li>
                <li>The link belongs to your copy of Argo Books. Once you have Premium, it belongs to your Argo
                    account instead, and My Account on our website shows it too. The link stays the same.</li>
                <li>You share the link yourself. Argo Books never emails your friends.</li>
                <li>We show your friends to you only by the day they joined and how they are getting on, never by
                    name or email.</li>
            </ul>

            <h2>What Your Friend Gets</h2>
            <ul>
                <li>Your friend gets their <?php echo $friend_offer; ?> when they start Premium through your link.
                    They need to open your link and start Premium in the same browser within
                    <?php echo (int) affiliate_attribution_days(); ?> days.</li>
                <li>After the <?php echo $free_time; ?>, they pay the price shown at checkout. In Canada that is
                    <?php echo $monthly; ?> a month or <?php echo $yearly; ?> a year. If they cancel before the
                    <?php echo $free_time; ?> ends, they pay nothing.</li>
                <li>The <?php echo $free_time; ?> is for people who have never had Premium. A friend who has had
                    Premium before doesn't get it and doesn't earn you a month.</li>
            </ul>

            <h2>What You Get</h2>
            <ul>
                <li>You get one free month of Premium for each friend who has paid for a full month. That is
                    <?php echo (int) affiliate_hold_days(); ?> days after their first payment, as long as that
                    payment wasn't refunded.</li>
                <li>A friend who is still on their <?php echo $free_time; ?>, or who cancels before paying, doesn't
                    earn a month yet.</li>
                <li>There is no limit. Every friend who pays earns you another month.</li>
                <li>Free months have no cash value and can't be exchanged or moved to someone else.</li>
            </ul>

            <h2>How Your Free Months Work</h2>
            <ul>
                <li><strong>If you pay for Premium</strong>, monthly or yearly, your next payment moves back one
                    month for each free month. Your plan and card stay the same, and nothing is charged for the
                    extra time.</li>
                <li><strong>If you are on the Free plan</strong>, Premium turns on in Argo Books straight away, with
                    no card needed. Several months run one after the other. When they end, you go back to the
                    Free plan, with nothing to cancel.</li>
                <li>If your plan is set to end or a payment hasn't gone through, your months wait until your plan is
                    running normally again or has ended. If your Premium came another way, such as a licence key,
                    they start when it ends.</li>
                <li>Argo Books needs to be connected to the internet to switch on your months.</li>
            </ul>

            <h2>Fair Use</h2>
            <ul>
                <li>You can't refer yourself. Signing up through your own link, from your own account or on your
                    own computer, doesn't earn a free month.</li>
                <li>Don't send your link as spam or post it where it isn't allowed.</li>
                <li>Don't offer money or anything else in return for using your link, and don't make false claims
                    about Argo Books.</li>
                <li>We may hold back or remove free months that come from breaking these terms, and we may change
                    or end Refer a friend at any time. Free months you have already received stay yours.</li>
            </ul>

            <h2>Changes to These Terms</h2>
            <p>We may update these terms. The version on this page is always the current one, and the date below
                shows when it last changed. If you keep sharing your link after an update, you accept the new
                terms.</p>

            <h2>Contact Us</h2>
            <p>If you have any questions about these Referral Terms, please contact us:</p>
            <ul>
                <li>By email: <a class="link" href="mailto:contact@argorobots.com">contact@argorobots.com</a>.</li>
                <li>Through the <a class="link" href="../contact-us/">Contact Us Page</a> on our website.</li>
            </ul>
            <p>Please don't send unsolicited sales or marketing emails to this address.</p>

            <p class="last-updated">Last updated: December 30, 2026</p>
        </div>
    </div>

    </main>

    <footer class="footer">
        <?php include __DIR__ . '/../resources/footer/footer.php'; ?>
    </footer>
</body>

</html>
