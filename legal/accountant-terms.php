<?php require_once __DIR__ . '/../partials/schema.php'; ?>
<?php require_once __DIR__ . '/../community/affiliate/affiliate_functions.php'; ?>
<?php
$acct_pct = affiliate_percent_label(affiliate_commission_rate());
$acct_months = affiliate_months_label(affiliate_commission_months());
$acct_hold = (int) affiliate_hold_days();
$acct_trial = affiliate_customer_trial_days();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="description" content="Read the Argo Books Accountant Programme Terms: the free accountant licence, client copies, the reward for referred customers, levels and the directory.">
    <meta name="keywords" content="argo accountants terms, accountant programme terms, argo books accountant licence">

    <meta property="og:title" content="Accountant Programme Terms - Argo Books">
    <meta property="og:description" content="The free accountant licence, client copies, the reward for referred customers, levels and the directory.">
    <meta property="og:url" content="https://argorobots.com/legal/accountant-terms.php">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Argo Books">
    <meta property="og:locale" content="en_CA">

    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="Accountant Programme Terms - Argo Books">
    <meta name="twitter:description" content="The free accountant licence, client copies, the reward for referred customers, levels and the directory.">
    <meta property="og:image" content="https://argorobots.com/resources/images/og/og-home.png">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="twitter:image" content="https://argorobots.com/resources/images/og/og-home.png">

    <link rel="canonical" href="https://argorobots.com/legal/accountant-terms.php">

    <script type="application/ld+json"><?= argo_breadcrumb_schema(["Home" => "/", "Accountant Programme Terms" => "/legal/accountant-terms.php"]) ?></script>

    <link rel="shortcut icon" type="image/x-icon" href="../resources/images/argo-logo/argo-icon.ico">
    <title>Accountant Programme Terms - Argo Books</title>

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
            <h1>Accountant Programme Terms</h1>

            <h2>Introduction</h2>
            <p>These terms cover Argo accountants, the programme for accountants, bookkeepers and tax preparers
                who work with Argo Books clients. By joining, in Argo Books or on our website, you agree to these
                terms. They sit alongside the <a class="link" href="terms.php">Terms of Service</a> and the
                <a class="link" href="privacy.php">Privacy Policy</a>. If you do not agree, please do not join.</p>

            <h2>Who Can Join</h2>
            <ul>
                <li>The programme is for people who keep books, prepare returns or advise on accounts for other
                    businesses, as a member of a professional body or as a registered bookkeeping business.</li>
                <li>When you join, you give your professional body and membership number, or your business
                    registration number. We check them by hand against the body's public register, usually within
                    2 working days. Where a body has no public register, we ask for a copy of your membership
                    certificate.</li>
                <li>We may decline an application, for example when we cannot find you on the register. We email
                    you either way.</li>
                <li>You must keep your membership in good standing. Tell us if it lapses or is suspended.</li>
            </ul>

            <h2>Your Accountant Licence</h2>
            <ul>
                <li>The accountant licence is free. It turns on accountant mode in Argo Books, where you see your
                    clients in one list and open the copies of their books they send you.</li>
                <li>The licence works on up to three computers at a time. Signing in on a fourth computer
                    replaces the one used longest ago.</li>
                <li>Accountant mode and client copies work straight away, while we check your membership.</li>
                <li>Once you are verified, your practice's own books also get Premium, free, for as long as you
                    stay verified.</li>
                <li>The licence is for you and the people in your practice. It may not be sold, shared outside
                    your practice or used to run Premium for a client's own books.</li>
                <li>If we decline your application, the licence keeps working for 30 days so you can finish any
                    work in progress, and then stops.</li>
            </ul>

            <h2>Client Copies</h2>
            <ul>
                <li>A client can send you a copy of their books from Argo Books. You work in the copy and send your
                    changes back, and the client reviews and accepts them in their own books.</li>
                <li>Copies and changes sent through Argo pass through our servers so they can reach you. They are
                    locked with a password on the sender's computer before they are sent, so Argo Books cannot open
                    them.</li>
                <li>A copy or a set of changes waiting to be downloaded is deleted from our servers 14 days after
                    it was sent, or sooner when the sender withdraws it.</li>
                <li>You are responsible for keeping your clients' information confidential, as your professional
                    rules and the law require, including on the computers where you use the licence.</li>
            </ul>

            <h2>Your Link and Code</h2>
            <ul>
                <li>Once you are verified, you get a referral link and a short code. Clients can open the link, or
                    type the code into Argo Books when they upgrade.</li>
                <li>A client counts as a referred customer when they subscribe to Premium through your link or
                    code, or when they link you in Argo Books, by inviting you or sending you their books, and
                    subscribe within 30 days of doing so. A client who was already on Premium before linking you
                    does not count as referred.</li>
                <li>You may not refer yourself, your own practice or purchases you control.</li>
                <li>Referrals are tracked with a cookie, the code the client types and the link between their
                    books and your licence. We cannot guarantee that every referral is tracked.</li>
            </ul>

            <h2>Your Reward</h2>
            <p>You choose who gets the reward, and you can change your choice in your accountant dashboard at any
                time. A change applies to customers who subscribe after it.</p>
            <ul>
                <li><strong>Pay me:</strong> you earn <strong><?php echo $acct_pct; ?>% of each payment</strong> a
                    referred customer makes in the first <?php echo $acct_months; ?> of their subscription, counted
                    from their first payment, before sales tax, in Canadian dollars (CAD).<?php if ($acct_trial > 0): ?>
                    Customers you refer who have not had Premium before get <?php echo affiliate_customer_offer_label($acct_trial); ?>.<?php endif; ?></li>
                <li><strong>Give it to my clients:</strong> customers you refer who have not had Premium before
                    pay half price for their first 12 months. You are not paid for these customers.</li>
                <li>Only genuine, completed payments earn a reward. If a payment is refunded, charged back or
                    reversed, the reward on it is cancelled, and an amount already paid may be taken from your
                    future payouts.</li>
            </ul>

            <h2>Payouts</h2>
            <ul>
                <li>Each payment's reward is held for <?php echo $acct_hold; ?> days, which covers the refund and
                    chargeback window. Your dashboard shows held amounts as pending until they clear.</li>
                <li>Payouts are worked out in Canadian dollars (CAD) and sent at the start of each month by PayPal,
                    or by Wise in the currency you choose, to the details in your accountant dashboard. We may set
                    a minimum balance before a payout is sent.</li>
                <li>PayPal's or Wise's fees, including currency conversion and cross-border fees, come out of the
                    amount you receive. Receiving in CAD by PayPal avoids PayPal's conversion fees.</li>
                <li>You are responsible for any taxes on what you earn. We may ask for tax information before a
                    payout where the law requires it.</li>
            </ul>

            <h2>Levels and the Directory</h2>
            <ul>
                <li>Verified accountants start at the Verified level. With 5 clients on Premium you reach Silver,
                    and with 20 you reach Gold. Your level can go down as well as up as clients join and leave
                    Premium.</li>
                <li>If you choose to be listed, your practice appears in Find an Argo accountant with your firm
                    name, your name, your place, your body, your level and the services, languages and description
                    you give. Gold accountants are listed first, then Silver, then Verified.</li>
                <li>Businesses contact you through a form on your profile. Your email address is never shown; their
                    message is sent to you and you reply to them directly.</li>
                <li>A listing says that we have checked your membership. It is not a recommendation of your work,
                    and the engagement between you and a business is between the two of you.</li>
                <li>Keep your listing accurate. We may edit or remove a listing that is misleading.</li>
            </ul>

            <h2>Professional Rules and Disclosure</h2>
            <ul>
                <li>You must follow the rules of your professional body and the law where you practise, including
                    any rule about receiving referral fees or commissions and telling clients about them.</li>
                <li>If you choose Pay me, tell clients that you may be paid when they subscribe through your link
                    or code. If your rules do not allow you to accept the reward, choose Give it to my clients.</li>
                <li>Do not make false or misleading claims about Argo Books, send spam, or run paid search ads on
                    "Argo Books" or similar terms.</li>
            </ul>

            <h2>Leaving or Ending the Programme</h2>
            <ul>
                <li>You may leave at any time by contacting us.</li>
                <li>We may suspend or remove an accountant, withhold or reverse a reward, or change or end the
                    programme, particularly for fraud, abuse, a lapsed membership or a breach of these terms.</li>
                <li>A reward you have genuinely earned that is not affected by a refund, chargeback or breach stays
                    payable.</li>
            </ul>

            <h2>Independent Relationship</h2>
            <p>You take part as an independent professional. Nothing in these terms creates an employment, agency,
                partnership, joint venture or franchise relationship between you and Argo Books, and you may not
                make commitments on our behalf. Argo Books does not supervise your work for clients and is not
                responsible for it.</p>

            <h2>No Guarantee</h2>
            <p>The programme is provided on an "as is" and "as available" basis. We do not guarantee any level of
                earnings, any number of enquiries from the directory, that every referral is tracked, or that the
                licence, the transfer service or the dashboard will be available without interruption.</p>

            <h2>Indemnification</h2>
            <p>You agree to defend, indemnify and hold harmless Argo Books and its directors, employees and agents
                from any claims, damages, losses, liabilities, costs and expenses (including reasonable legal fees)
                arising from your work for clients, your listing, your use of your link and code, your breach of
                these terms, or your breach of any law or professional rule.</p>

            <h2>Limitation of Liability</h2>
            <p>To the fullest extent the law allows, Argo Books and its directors, employees and agents are not
                liable for any indirect, incidental, special, consequential or punitive damages, or for any loss of
                profits, revenue, data or goodwill, arising from the programme. Our total liability to you relating
                to the programme will not exceed the total rewards paid or payable to you in the twelve months
                before the event giving rise to the claim.</p>

            <h2>Governing Law</h2>
            <p>These terms are governed by the laws of Canada, excluding its conflict of law rules, and any dispute
                about them is subject to the exclusive jurisdiction of the courts located in Canada. If any part of
                these terms is held to be unenforceable, the rest stays in effect.</p>

            <h2>Changes to These Terms</h2>
            <p>We may update these terms. The version on this page is always the current one, and the date below
                shows when it last changed. If you stay in the programme after an update, you accept the new
                terms.</p>

            <h2>Contact Us</h2>
            <p>If you have any questions about these terms, please contact us:</p>
            <ul>
                <li>By email: <a class="link" href="mailto:contact@argorobots.com">contact@argorobots.com</a>.</li>
                <li>Through the <a class="link" href="../contact-us/">Contact Us Page</a> on our website.</li>
            </ul>

            <p class="last-updated">Last updated: December 31, 2026</p>
        </div>
    </div>

    </main>

    <footer class="footer">
        <?php include __DIR__ . '/../resources/footer/footer.php'; ?>
    </footer>
</body>

</html>
