<?php
require_once __DIR__ . '/../partials/schema.php';
require_once __DIR__ . '/../partials/fonts.php';
require_once __DIR__ . '/../resources/icons.php';

$sections = [
    'computer' => 'Books stay on the computer',
    'server' => 'What our server keeps',
    'protection' => "How it's protected",
    'companies' => 'Companies we use',
    'deleting' => 'Deleting data',
    'reporting' => 'Reporting a problem',
    'partners' => 'For partners',
];

$companies = [
    ['Stripe', 'Premium payments, sales tax and receipts', 'Name, email, card and billing address'],
    ['Square', 'Invoice payments, for businesses that connect it', "The invoice and the payer's details"],
    ['Resend', 'Sending email, such as keys and receipts', 'The email address and the message'],
    ['Google Gemini', 'Reading receipts, statements and spreadsheets', 'Only the file being read'],
    ['Shopify', 'Billing for the Argo Books Shopify app, for stores that install it', 'Which plan the store is on'],
    ['Cloudflare Turnstile', 'Checking that forms and the free web tools are used by a person', 'Browser signals, no account details'],
    ['ipinfo', "Finding a visitor's country from their IP address", 'The IP address'],
    ['Our web host', 'Running the website and its database', 'What our server keeps, listed above'],
];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="description" content="How Argo Books looks after data: the books stay on the owner's computer, what our server keeps, how it is protected, the companies that handle data, and how to delete it.">

    <meta property="og:title" content="Security - Argo Books">
    <meta property="og:description" content="What Argo Books keeps, where it is kept and how it is protected.">
    <meta property="og:url" content="https://argorobots.com/security/">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Argo Books">
    <meta property="og:locale" content="en_CA">
    <meta property="og:image" content="https://argorobots.com/resources/images/og/og-home.png">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="Security - Argo Books">
    <meta name="twitter:description" content="What Argo Books keeps, where it is kept and how it is protected.">
    <meta name="twitter:image" content="https://argorobots.com/resources/images/og/og-home.png">

    <link rel="canonical" href="https://argorobots.com/security/">

    <script type="application/ld+json"><?= argo_breadcrumb_schema(["Home" => "/", "Security" => "/security/"]) ?></script>

    <link rel="shortcut icon" type="image/x-icon" href="../resources/images/argo-logo/argo-icon.ico">
    <title>Security - Argo Books</title>

    <script src="../resources/scripts/main.js"></script>

    <?= argo_font_links('dashboard') ?>

    <link rel="stylesheet" href="../resources/styles/custom-colors.css">
    <link rel="stylesheet" href="../resources/styles/button.css">
    <link rel="stylesheet" href="../resources/styles/link.css">
    <link rel="stylesheet" href="../partners/style.css">
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="../resources/header/style.css">
    <link rel="stylesheet" href="../resources/footer/style.css">
</head>

<body class="pk-page sec-page">
    <header>
        <?php include __DIR__ . '/../resources/header/header.php'; ?>
    </header>

    <main>
        <section class="pk-hero sec-hero">
            <div class="pk-hero-grid" aria-hidden="true"></div>
            <div class="sec-hero-inner">
                <span class="pk-eyebrow">Security</span>
                <h1 class="pk-hero-title">How Argo Books looks after data</h1>
                <p class="pk-hero-sub">What we keep, where it's kept and how it's protected. Written for partner organisations, accountants and anyone who wants to check before recommending us.</p>
            </div>
        </section>

        <div class="sec-layout">
            <nav class="sec-toc" aria-label="On this page">
                <p class="sec-toc-title">On this page</p>
                <ul>
                    <?php foreach ($sections as $id => $label): ?>
                    <li><a href="#<?= $id ?>"<?= $id === 'computer' ? ' class="is-active"' : '' ?>><?= htmlspecialchars($label) ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </nav>

            <div class="sec-main">
                <section class="sec-card" id="computer">
                    <h2 class="sec-card-title"><span class="sec-icon"><?= svg_icon('monitor', 18) ?></span>Books stay on the owner's computer</h2>
                    <p>Argo Books is a desktop app for Windows, macOS and Linux. A company's books are a file on the owner's own computer, not on our server, so we can't see them. Backups are files the owner keeps, in a folder they choose, and a company file with a password is encrypted with AES-256.</p>
                    <p>Three features send something from the books to our server, and each one is optional:</p>
                    <ul>
                        <li><strong>Phone sync.</strong> The books travel between the computer and the phone through our server, end-to-end encrypted. We store them but can't read them.</li>
                        <li><strong>Reading receipts and imports.</strong> A receipt, bank statement or spreadsheet the owner chooses to have read goes through our server to Google Gemini. Our server doesn't keep the file, and Google's paid service doesn't use it to improve its products.</li>
                        <li><strong>Online invoice payments.</strong> An invoice the owner publishes for online payment is kept on our server so their customer can pay it.</li>
                    </ul>
                    <p>The app also sends usage data, such as which features are used and how long it takes to open, with the company's name, type and country. It never includes the records in the books, and the owner can turn it off in Settings.</p>
                </section>

                <section class="sec-card" id="server">
                    <h2 class="sec-card-title"><span class="sec-icon"><?= svg_icon('database', 18) ?></span>What our server keeps</h2>
                    <ul>
                        <li>Each account's username and email. Passwords are stored only as a one-way hash.</li>
                        <li>Premium subscription status and Stripe's reference numbers. Never card numbers.</li>
                        <li>License keys and the email each one belongs to.</li>
                        <li>Published invoices, and the sign-in tokens for each business's payment provider, which are encrypted.</li>
                        <li>The phone sync copy of the books, which we can't read.</li>
                        <li>Usage data from the app, unless the owner turns it off.</li>
                        <li>Partner member lists: membership numbers and emails only, encrypted.</li>
                    </ul>
                </section>

                <section class="sec-card" id="protection">
                    <h2 class="sec-card-title"><span class="sec-icon"><?= svg_icon('shield-check', 18) ?></span>How it's protected</h2>
                    <ul>
                        <li>Every connection to argorobots.com and the app's server uses HTTPS.</li>
                        <li>Sensitive data, such as payment provider tokens and member lists, is encrypted with AES-256-GCM before it's stored.</li>
                        <li>Admin sign-in needs a password and a code from an authenticator app.</li>
                        <li>Card details are typed into Stripe's or Square's own payment forms and never reach our server.</li>
                        <li>Windows installers are code-signed, so Windows can confirm they come from us.</li>
                    </ul>
                </section>

                <section class="sec-card" id="companies">
                    <h2 class="sec-card-title"><span class="sec-icon"><?= svg_icon('users', 18) ?></span>Companies that handle data for us</h2>
                    <div class="pk-table-wrap sec-table">
                        <table class="pk-table">
                            <thead>
                                <tr><th scope="col">Company</th><th scope="col">What for</th><th scope="col">What they receive</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($companies as [$company, $for, $receives]): ?>
                                <tr>
                                    <th scope="row"><?= htmlspecialchars($company) ?></th>
                                    <td><?= htmlspecialchars($for) ?></td>
                                    <td><?= htmlspecialchars($receives) ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <p class="sec-note">Export to Google Sheets writes to the owner's own Google Drive, and exchange rates come from Open Exchange Rates, which receives nothing that describes anyone. None of these companies receives a company file. The <a class="link" href="../legal/privacy.php">privacy policy</a> has the full list.</p>
                </section>

                <section class="sec-card" id="deleting">
                    <h2 class="sec-card-title"><span class="sec-icon"><?= svg_icon('trash', 18) ?></span>Deleting data</h2>
                    <ul>
                        <li>A deleted account is removed for good after 30 days. Signing in during that time keeps it.</li>
                        <li>A partner's member list is deleted when the partner deletes it, or within 30 days of the partnership ending.</li>
                        <li>To ask what we hold about you, or to have it deleted, write to us through the <a class="link" href="../contact-us/">contact page</a> or at <a class="link" href="mailto:contact@argorobots.com">contact@argorobots.com</a>.</li>
                    </ul>
                </section>

                <section class="sec-card" id="reporting">
                    <h2 class="sec-card-title"><span class="sec-icon"><?= svg_icon('alert-circle', 18) ?></span>Reporting a problem</h2>
                    <p>If you find a security problem in Argo Books or on argorobots.com, tell us through the <a class="link" href="../contact-us/">contact page</a>, or email <a class="link" href="mailto:contact@argorobots.com?subject=Security">contact@argorobots.com</a> with "Security" in the subject. We read every report and reply to each one.</p>
                </section>

                <section class="sec-partners" id="partners">
                    <h2>For partner organisations</h2>
                    <p>Read and sign our data processing agreement online, or send us your security questionnaire.</p>
                    <div class="sec-partners-actions">
                        <a class="pk-btn pk-btn-primary" href="../legal/dpa.php">Read the agreement</a>
                        <a class="pk-btn pk-btn-ghost" href="mailto:contact@argorobots.com?subject=Security%20questionnaire">Send a questionnaire</a>
                    </div>
                </section>
            </div>
        </div>
    </main>

    <footer class="footer">
        <?php include __DIR__ . '/../resources/footer/footer.php'; ?>
    </footer>

    <script>
        (function () {
            const links = Array.from(document.querySelectorAll('.sec-toc a'));
            if (!('IntersectionObserver' in window) || links.length === 0) {
                return;
            }
            const byId = new Map(links.map(link => [link.getAttribute('href').slice(1), link]));
            const observer = new IntersectionObserver(entries => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        links.forEach(link => link.classList.toggle('is-active', link === byId.get(entry.target.id)));
                    }
                });
            }, { rootMargin: '-20% 0px -70% 0px' });
            byId.forEach((link, id) => {
                const section = document.getElementById(id);
                if (section) {
                    observer.observe(section);
                }
            });
        })();
    </script>
</body>

</html>
