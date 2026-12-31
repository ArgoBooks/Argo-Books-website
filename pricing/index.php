<?php
require_once __DIR__ . '/../partials/faq.php';
require_once __DIR__ . '/../db_connect.php';
require_once __DIR__ . '/../config/pricing.php';
require_once __DIR__ . '/../resources/icons.php';
require_once __DIR__ . '/../track_referral.php';
require_once __DIR__ . '/../partials/fonts.php';
require_once __DIR__ . '/../premium_referral_offer.php';

$pricing = get_pricing_config();
$plans = get_plan_features();
$monthlyPrice = $pricing['premium_monthly_price'];
$yearlyPrice = $pricing['premium_yearly_price'];
$yearlySavings = ($monthlyPrice * 12) - $yearlyPrice;
$payrollMonthlyPrice = premium_plan_price('premium_payroll', 'monthly');
$payrollYearlyPrice = premium_plan_price('premium_payroll', 'yearly');
// The visible prices follow the visitor's country, while the meta description and FAQ schema stay in CAD for search engines.
$localPrices = premium_display_prices(visitor_country());
$localPremium = $localPrices['plans']['premium'];
$localAmount = fn(float $amount) => htmlspecialchars(premium_display_amount($localPrices, $amount));
$localPlanPrices = function (string $plan) use ($localPrices): string {
    $plan = $localPrices['plans'][$plan];
    $withCode = fn(float $amount) => htmlspecialchars(premium_money_with_code($amount, $plan['currency']));
    $note = $plan['tax_note'] === null ? '' : ', ' . htmlspecialchars(premium_tax_note_in_sentence($plan['tax_note']));
    if ($plan['exact']) {
        return '<strong>' . $withCode($plan['monthly']) . '/month</strong> or <strong>' . $withCode($plan['yearly']) . '/year</strong>' . $note;
    }
    return '<strong>' . premium_cad_amount($plan['cad_monthly']) . '/month</strong> or <strong>'
        . premium_cad_amount($plan['cad_yearly']) . '/year</strong> (about ' . htmlspecialchars(premium_money($plan['monthly'], $plan['currency']))
        . ' and ' . $withCode($plan['yearly']) . "), charged in your currency at Stripe's rate" . ($note !== '' ? $note : ', plus any sales tax');
};
$localUnsold = "Premium can't be bought from your country. The Free plan is yours to use for as long as you like.";
$localShowPayroll = $localPrices['payroll_offered'] || ($_GET['plan'] ?? '') === 'premium_payroll';
$localPremiumSavings = $localPremium['exact']
    ? $localAmount($localPremium['savings'])
    : premium_cad_amount($localPremium['cad_monthly'] * 12 - $localPremium['cad_yearly']);
$metaDescription = 'Argo Books Pricing. Premium is $' . number_format($monthlyPrice, 0) . ' CAD/month for unlimited invoices, forecasts and biometric login. Premium with payroll is $' . number_format($payrollMonthlyPrice, 0) . ' CAD/month and adds payroll for Canada, the US, India, Singapore and South Africa with no per-employee fees.';

// The Premium card carries the free-month offer, so the header bar would repeat it.
$hide_offer_bar = true;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="author" content="Argo">

    <!-- SEO Meta Tags -->
    <meta name="description"
        content="<?= htmlspecialchars($metaDescription) ?>">
    <meta name="keywords"
        content="argo books pricing, buy full version, unlimited invoices, business software pricing, finance tracker, premium subscription">

    <!-- Open Graph Meta Tags -->
    <meta property="og:title" content="Argo Books Pricing: Free Plan and Affordable Premium">
    <meta property="og:description"
        content="<?= htmlspecialchars($metaDescription) ?>">
    <meta property="og:url" content="https://argorobots.com/pricing/">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Argo Books">
    <meta property="og:locale" content="en_CA">

    <!-- Twitter Meta Tags -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="Argo Books Pricing: Free Plan and Affordable Premium">
    <meta name="twitter:description"
        content="<?= htmlspecialchars($metaDescription) ?>">
    <meta property="og:image" content="https://argorobots.com/resources/images/og/og-home.png">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="twitter:image" content="https://argorobots.com/resources/images/og/og-home.png">

    <!-- Canonical URL -->
    <link rel="canonical" href="https://argorobots.com/pricing/">

    <!-- FAQ Schema -->
    <script type="application/ld+json">
        {
            "@context": "https://schema.org",
            "@type": "FAQPage",
            "mainEntity": [
                {
                    "@type": "Question",
                    "name": "How does the Free plan work?",
                    "acceptedAnswer": {
                        "@type": "Answer",
                        "text": "Argo Books is free to download and use. No credit card, no trial period, no strings attached. The Free plan includes all core features: products, customers and transactions with no cap, real-time analytics, receipt management, <?= (int) $pricing['free_invoice_monthly_limit'] ?> invoices per month, <?= (int) $pricing['free_receipt_scan_monthly_limit'] ?> AI receipt scans per month, and <?= (int) $pricing['ai_import_monthly_limit'] ?> AI spreadsheet imports per month. You can use it for as long as you like."
                    }
                },
                {
                    "@type": "Question",
                    "name": "What does Premium include?",
                    "acceptedAnswer": {
                        "@type": "Answer",
                        "text": "Premium includes unlimited invoicing, <?= (int) $pricing['receipt_scan_monthly_limit'] ?> AI receipt scans per month, predictive analytics that forecast trends in your data, biometric login (Windows Hello, Touch ID or your Linux login), and priority customer support. Premium is available at $<?php echo number_format($monthlyPrice, 0); ?> CAD/month or $<?php echo number_format($yearlyPrice, 0); ?> CAD/year. The annual plan saves you $<?php echo number_format($yearlySavings, 0); ?> per year."
                    }
                },
                {
                    "@type": "Question",
                    "name": "What is the difference between Premium and Premium with payroll?",
                    "acceptedAnswer": {
                        "@type": "Answer",
                        "text": "Premium with payroll is everything in Premium, plus payroll for Canada, the US, India, Singapore and South Africa. Run payroll yourself, right in your books, for one price with no per-employee fees. Argo Books prepares the figures and forms; you pay your employees and file. Premium is $<?= number_format($monthlyPrice, 0) ?> CAD/month or $<?= number_format($yearlyPrice, 0) ?> CAD/year, and Premium with payroll is $<?= number_format($payrollMonthlyPrice, 0) ?> CAD/month or $<?= number_format($payrollYearlyPrice, 0) ?> CAD/year."
                    }
                },
                {
                    "@type": "Question",
                    "name": "I have multiple companies. Do I need to pay extra?",
                    "acceptedAnswer": {
                        "@type": "Answer",
                        "text": "No. Argo Books supports an unlimited number of companies, even on the Free plan. Each business gets its own separate transactions, invoices, and reports, so you can keep everything cleanly organized. There's no per-company fee, no upgrade required, and no cap on how many businesses you can run."
                    }
                },
                {
                    "@type": "Question",
                    "name": "Can I cancel or change my plan anytime?",
                    "acceptedAnswer": {
                        "@type": "Answer",
                        "text": "Yes. You can cancel your Premium subscription at any time from your account. No phone calls, no hoops to jump through. Your Premium features stay active until the end of your current billing period. You can also switch plans, or between monthly and yearly billing, whenever it suits you."
                    }
                },
                {
                    "@type": "Question",
                    "name": "Do I need to install anything?",
                    "acceptedAnswer": {
                        "@type": "Answer",
                        "text": "Yes. Argo Books is a desktop application, which is what makes it fast and private. Download the installer for Windows, macOS, or Linux, and you're up and running in under a minute. Because your data lives on your computer, Argo Books works offline too. You only need an internet connection for AI-powered features like receipt scanning and spreadsheet import."
                    }
                },
                {
                    "@type": "Question",
                    "name": "Is my payment information secure?",
                    "acceptedAnswer": {
                        "@type": "Answer",
                        "text": "Absolutely. Premium payments are processed by Stripe. We never see or store your card details. Stripe is a PCI-compliant payment processor trusted by millions of businesses worldwide. Your Argo Books business data is also encrypted locally with AES-256-GCM, the same standard used by banks."
                    }
                },
                {
                    "@type": "Question",
                    "name": "Do I still need an accountant?",
                    "acceptedAnswer": {
                        "@type": "Answer",
                        "text": "For day-to-day bookkeeping, probably not. Argo Books is designed to be simple enough that any small business owner can manage their own books. It keeps your transactions organized and produces the financial reports you'd otherwise pay someone to prepare. If you do work with an accountant at tax time, you can simply hand them your Argo Books file. The built-in report generator can produce income statements, balance sheets, cash flow statements, general ledgers, accounts receivable aging, and tax summaries: everything an accountant typically asks for."
                    }
                },
                {
                    "@type": "Question",
                    "name": "What if I need help getting started?",
                    "acceptedAnswer": {
                        "@type": "Answer",
                        "text": "All users have access to our documentation and community forum. Premium subscribers get priority support with faster response times. You can also reach us through our contact page. Evan, who builds Argo Books, reads every message personally."
                    }
                }
            ]
        }
    </script>

    <link rel="shortcut icon" type="image/x-icon" href="../resources/images/argo-logo/argo-icon.ico">
    <title>Argo Books Pricing: Free Plan and Affordable Premium</title>

    <script src="../resources/scripts/main.js"></script>
    <script defer src="../resources/scripts/reveal.js"></script>

    <link rel="stylesheet" href="../resources/styles/marketing-sections.css">
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="../resources/styles/custom-colors.css">
    <link rel="stylesheet" href="../resources/styles/link.css">
    <link rel="stylesheet" href="../resources/styles/faq.css">
    <link rel="stylesheet" href="../resources/styles/pricing-cards.css">
    <link rel="stylesheet" href="../resources/header/style.css">
    <link rel="stylesheet" href="../resources/footer/style.css">
    <!-- Brand typefaces (Fraunces display + IBM Plex Sans body), matched to the rest of the site -->
    <?= argo_font_links('default', '    ') ?>
    <link rel="stylesheet" href="../resources/styles/typography.css">
</head>

<body>
    <header>
        <?php include __DIR__ . '/../resources/header/header.php'; ?>
    </header>
    <main>

    <section class="hero">
        <div class="container">
            <h1>Find a plan that's right for you</h1>
            <p class="hero-subtitle">Premium adds unlimited invoices, more AI receipt scans, predictive analytics and biometric login. Premium with payroll adds payroll for Canada, the US, India, Singapore and South Africa.</p>
        </div>
    </section>

    <section class="pricing-section" id="plans">
        <div class="container">
            <?php
            $pricingCardsOptions = [
                'free_cta_url'     => '../downloads/',
                'premium_cta_url'  => 'premium/',
                'trial_days'       => premium_referral_trial_days(),
            ];
            include __DIR__ . '/../partials/pricing-cards.php';
            ?>

            <?php
            // true is a tick, false a dash, and a string is shown as written, for the monthly limits; a row without a payroll column matches Premium.
            $perMonth = fn(string $key) => number_format((int) $pricing[$key]) . ' a month';
            $planComparison = [
                'Everyday bookkeeping' => [
                    ['Products, customers and sales', 'Unlimited', 'Unlimited'],
                    ['Expenses and revenue, with full history and undo', true, true],
                    ['Quotes', 'Unlimited', 'Unlimited'],
                    ['Inventory across locations, with purchase orders', true, true],
                    ['Rentals and security deposits', true, true],
                    ['Companies', 'Unlimited', 'Unlimited'],
                    ['Automatic backups', true, true],
                    ['54 languages and 59 currencies', true, true],
                ],
                'Invoicing' => [
                    ['Invoices sent', $perMonth('free_invoice_monthly_limit'), 'Unlimited'],
                    ['Recurring invoices', true, true],
                    ['Card payments through Stripe or Square', true, true],
                ],
                'AI that does the typing' => [
                    ['Receipt scans', $perMonth('free_receipt_scan_monthly_limit'), $perMonth('receipt_scan_monthly_limit')],
                    ['Spreadsheet imports', $perMonth('ai_import_monthly_limit'), $perMonth('premium_ai_import_monthly_limit')],
                    ['Bank statement imports', $perMonth('bank_import_monthly_limit'), $perMonth('premium_bank_import_monthly_limit')],
                ],
                'Reports' => [
                    ['Every accounting statement and the report designer', true, true],
                    ['Revenue forecasting', false, true],
                ],
                'Premium' => [
                    ['API for your store and apps', false, true],
                    ['Sign in with your fingerprint or face', false, true],
                    ['Priority support', false, true],
                ],
                'Payroll' => [
                    ['Payroll for Canada, the US, India, Singapore and South Africa, with year-end forms', false, false, true],
                    ['Employees', false, false, 'Unlimited'],
                ],
            ];
            $planCell = fn($value) => match (true) {
                $value === true => '<span class="plan-compare-yes" aria-label="Included">' . svg_icon('check', 18) . '</span>',
                $value === false => '<span class="plan-compare-no" aria-label="Not included">&ndash;</span>',
                default => htmlspecialchars($value),
            };
            ?>
            <details class="plan-compare">
                <summary>Compare plans in full</summary>
                <div class="plan-compare-wrap">
                    <table class="plan-compare-table">
                        <thead>
                            <tr>
                                <th scope="col"><span class="visually-hidden">Feature</span></th>
                                <th scope="col">Free</th>
                                <th scope="col">Premium</th>
                                <th scope="col">Premium with payroll</th>
                            </tr>
                        </thead>
                        <?php foreach ($planComparison as $group => $rows): ?>
                            <tbody>
                                <tr class="plan-compare-group">
                                    <th scope="colgroup" colspan="4"><?= htmlspecialchars($group) ?></th>
                                </tr>
                                <?php foreach ($rows as $row): ?>
                                    <?php [$feature, $free, $premium] = $row; ?>
                                    <tr>
                                        <th scope="row"><?= htmlspecialchars($feature) ?></th>
                                        <td><?= $planCell($free) ?></td>
                                        <td><?= $planCell($premium) ?></td>
                                        <td><?= $planCell($row[3] ?? $premium) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        <?php endforeach; ?>
                    </table>
                </div>
            </details>
        </div>
    </section>

    <!-- =============================================
         PREMIUM FEATURES INTRO
         ============================================= -->
    <section class="premium-intro">
        <div class="container">
            <div class="premium-intro-inner animate-on-scroll">
                <h2>What the paid plans add</h2>
                <p>Premium adds more receipt scanning and unlimited invoicing with online payments. Premium with payroll adds payroll for Canada, the US, India, Singapore and South Africa on top of everything in Premium.</p>
            </div>
        </div>
    </section>

    <!-- =============================================
         DETAIL: Payroll
         Text left, image right
         ============================================= -->
    <section class="feature-detail-section">
        <div class="container">
            <div class="feature-detail animate-on-scroll">
                <div class="feature-detail-text">
                    <span class="section-label">Included in Premium with payroll</span>
                    <h2>Run payroll in the same app as your books</h2>
                    <p>In Canada, Argo Books works out CPP, EI and income tax for every province and territory, with Quebec handled through QPP, QPIP and Quebec income tax. In the US, it works out federal, state and local taxes for every state. In India, Singapore and South Africa, it works out each country's own deductions, such as PF and ESI, CPF, or PAYE and UIF. Pay your staff, then print pay stubs and get your year-end forms ready to file.</p>
                    <ul class="feature-checklist">
                        <li><?= svg_icon('check', 20) ?><span>Rates from the CRA's published payroll formulas, and from the IRS and each state</span></li>
                        <li><?= svg_icon('check', 20) ?><span>Pay stubs, T4 slips and the T4 summary file, or W-2s and the SSA file</span></li>
                        <li><?= svg_icon('check', 20) ?><span>No charge per employee or per pay run</span></li>
                    </ul>
                </div>
                <div class="feature-detail-visual">
                    <img src="../resources/images/features/payroll-deductions.svg" alt="Pay stub showing gross pay with CPP, EI, federal and Ontario income tax deducted" loading="lazy">
                </div>
            </div>
        </div>
    </section>

    <!-- =============================================
         DETAIL: AI Receipt Scanning
         Image left, text right (reversed)
         ============================================= -->
    <section class="feature-detail-section" style="background: var(--gray-50);">
        <div class="container">
            <div class="feature-detail reversed animate-on-scroll">
                <div class="feature-detail-text">
                    <h2>Scan up to <?= (int) $pricing['receipt_scan_monthly_limit'] ?> receipts a month</h2>
                    <p>Point your camera at any receipt and Argo Books reads the supplier, date, and total for you, with no typing required. The free plan includes <?= (int) $pricing['free_receipt_scan_monthly_limit'] ?> scans per month, and Premium raises that to <?= (int) $pricing['receipt_scan_monthly_limit'] ?>.</p>
                    <ul class="feature-checklist">
                        <li><?= svg_icon('check', 20) ?><span>Photos, scans or PDFs, printed or handwritten</span></li>
                        <li><?= svg_icon('check', 20) ?><span>Auto-categorized by expense type</span></li>
                        <li><?= svg_icon('check', 20) ?><span>Attached directly to your transaction records</span></li>
                    </ul>
                </div>
                <div class="feature-detail-visual">
                    <img src="../resources/images/features/receipt-archive.svg" alt="AI receipt scanning archive showing scanned receipts organized by category" loading="lazy">
                </div>
            </div>
        </div>
    </section>

    <!-- =============================================
         DETAIL: Invoices & Payments
         Text left, image right
         ============================================= -->
    <section class="feature-detail-section">
        <div class="container">
            <div class="feature-detail animate-on-scroll">
                <div class="feature-detail-text">
                    <h2>Send unlimited invoices and accept online payments</h2>
                    <p>The free plan caps invoices at <?= (int) $pricing['free_invoice_monthly_limit'] ?> per month, and Premium removes that limit entirely. Online payment links come with either plan: connect Stripe or Square and customers can pay directly from the invoice by credit card.</p>
                    <ul class="feature-checklist">
                        <li><?= svg_icon('check', 20) ?><span>Unlimited invoices with no monthly cap</span></li>
                        <li><?= svg_icon('check', 20) ?><span>Online payment links via Stripe &amp; Square</span></li>
                        <li><?= svg_icon('check', 20) ?><span>Real-time status tracking from draft to paid</span></li>
                    </ul>
                </div>
                <div class="feature-detail-visual">
                    <img src="../resources/images/features/invoice-payment.svg" alt="Invoice payment page showing a secure online payment form with invoice details" loading="lazy">
                </div>
            </div>
        </div>
    </section>

    <!-- =============================================
         ALSO IN PREMIUM
         The Premium features the blocks above don't cover.
         ============================================= -->
    <section class="benefits-section" style="background: var(--gray-50);">
        <div class="container">
            <div class="section-header animate-on-scroll">
                <h2 class="section-title">Also in Premium</h2>
            </div>
            <div class="benefits-grid">
                <a class="benefit-card animate-on-scroll" href="../features/predictive-analytics/">
                    <div class="benefit-card-icon">
                        <?= svg_icon('trending-up', 22) ?>
                    </div>
                    <h3>Revenue Forecasting</h3>
                    <p>See where your revenue, expenses and cash flow are heading, projected from the history already in your books. Each forecast shows a range for how sure it is, and allows for your busy and quiet seasons.</p>
                </a>
                <a class="benefit-card animate-on-scroll" href="../integrations/argo-books-api/">
                    <div class="benefit-card-icon">
                        <?= svg_icon('code-window', 22) ?>
                    </div>
                    <h3>Connect Your Store and Apps</h3>
                    <p>Send sales, expenses, customers and suppliers in from your online store, booking system or your own tools through the API. Everything waits for you to review it before it is imported.</p>
                </a>
                <a class="benefit-card animate-on-scroll" href="../documentation/pages/security/password.php#biometric-login">
                    <div class="benefit-card-icon">
                        <?= svg_icon('shield', 22) ?>
                    </div>
                    <h3>Biometric Login</h3>
                    <p>Open your books with your fingerprint or face instead of typing your password each time. Works with Windows Hello, Touch ID on a Mac, and your Linux login.</p>
                </a>
                <a class="benefit-card animate-on-scroll" href="../contact-us/">
                    <div class="benefit-card-icon">
                        <?= svg_icon('message-circle', 22) ?>
                    </div>
                    <h3>Priority Support</h3>
                    <p>Support messages from Premium subscribers are answered first.</p>
                </a>
            </div>
        </div>
    </section>

    <section class="faq">
        <div class="container">
            <h2>Frequently Asked Questions</h2>
            <?php $faqs = [];
            ob_start(); ?>How does the Free plan work?<?php $q = ob_get_clean();
            ob_start(); ?>

                            <p>Argo Books is free to download and use. No credit card, no trial period, no strings attached. The Free plan includes all core features: products, customers and transactions with no cap, real-time analytics, receipt management, <?= (int) $pricing['free_invoice_monthly_limit'] ?> invoices per month, <?= (int) $pricing['free_receipt_scan_monthly_limit'] ?> AI receipt scans per month, and <?= (int) $pricing['ai_import_monthly_limit'] ?> AI spreadsheet imports per month.</p>
                            <p>You can use it for as long as you like. When your business needs more, upgrading to Premium takes just a few clicks.</p>
                        
            <?php $faqs[] = ['q_html' => $q, 'a_html' => ob_get_clean()];
            ob_start(); ?>What does Premium include?<?php $q = ob_get_clean();
            ob_start(); ?>

                            <p>Premium includes unlimited invoicing, <?= (int) $pricing['receipt_scan_monthly_limit'] ?> AI receipt scans per month, predictive analytics that forecast trends in your data, biometric login (Windows Hello, Touch ID or your Linux login), and priority customer support.</p>
                            <?php if (!$localPrices['sellable']): ?>
                            <p><?= htmlspecialchars($localUnsold) ?></p>
                            <?php else: ?>
                            <p>Premium is available at <?= $localPlanPrices('premium') ?>. The annual plan saves you <?= $localPremiumSavings ?> per year.</p>
                            <?php endif; ?>
                        
            <?php $faqs[] = ['q_html' => $q, 'a_html' => ob_get_clean()];
            ob_start(); ?>What is the difference between Premium and Premium with payroll?<?php $q = ob_get_clean();
            ob_start(); ?>

                            <p>Premium with payroll is everything in Premium, plus payroll for Canada, the US, India, Singapore and South Africa. Run payroll yourself, right in your books, for one price with no per-employee fees. Argo Books prepares the figures and forms; you pay your employees and file.</p>
                            <?php if (!$localPrices['sellable']): ?>
                            <p><?= htmlspecialchars($localUnsold) ?></p>
                            <?php elseif (!$localShowPayroll): ?>
                            <p>Premium is <?= $localPlanPrices('premium') ?>. <a href="#plans">See the plans</a></p>
                            <?php else: ?>
                            <p>Premium is <?= $localPlanPrices('premium') ?>. Premium with payroll is <?= $localPlanPrices('premium_payroll') ?>. <a href="#premium-payroll">See the plans</a></p>
                            <?php endif; ?>

            <?php $faqs[] = ['q_html' => $q, 'a_html' => ob_get_clean()];
            ob_start(); ?>I have multiple companies. Do I need to pay extra?<?php $q = ob_get_clean();
            ob_start(); ?>

                            <p>No. Argo Books supports an unlimited number of companies, even on the Free plan. Each business gets its own separate transactions, invoices, and reports, so you can keep everything cleanly organized.</p>
                            <p>There's no per-company fee, no upgrade required, and no cap on how many businesses you can run.</p>
                        
            <?php $faqs[] = ['q_html' => $q, 'a_html' => ob_get_clean()];
            ob_start(); ?>Can I cancel or change my plan anytime?<?php $q = ob_get_clean();
            ob_start(); ?>

                            <p>Yes. You can cancel your Premium subscription at any time from your <a href="../community/users/subscription.php">account</a>. No phone calls, no hoops to jump through. Your Premium features stay active until the end of your current billing period.</p>
                            <p>You can also switch plans, or between monthly and yearly billing, whenever it suits you. If you believe you're entitled to a refund, <a href="../contact-us/">get in touch</a> and we'll review your request. <a href="../legal/refund.php">View full refund policy</a></p>
                        
            <?php $faqs[] = ['q_html' => $q, 'a_html' => ob_get_clean()];
            ob_start(); ?>Do I need to install anything?<?php $q = ob_get_clean();
            ob_start(); ?>

                            <p>Yes. Argo Books is a desktop application, which is what makes it fast and private. Download the installer for Windows, macOS, or Linux, and you're up and running in under a minute. Because your data lives on your computer, Argo Books works offline too.</p>
                            <p>You only need an internet connection for AI-powered features like receipt scanning and spreadsheet import. <a href="../downloads/">Download Argo Books</a></p>
                        
            <?php $faqs[] = ['q_html' => $q, 'a_html' => ob_get_clean()];
            ob_start(); ?>Is my payment information secure?<?php $q = ob_get_clean();
            ob_start(); ?>

                            <p>Absolutely. Premium payments are processed by Stripe. We never see or store your card details. Stripe is a PCI-compliant payment processor trusted by millions of businesses worldwide.</p>
                            <p>Your Argo Books business data is also encrypted locally with AES-256-GCM, the same standard used by banks.</p>
                        
            <?php $faqs[] = ['q_html' => $q, 'a_html' => ob_get_clean()];
            ob_start(); ?>Do I still need an accountant?<?php $q = ob_get_clean();
            ob_start(); ?>

                            <p>For day-to-day bookkeeping, probably not. Argo Books is designed to be simple enough that any small business owner can manage their own books. It keeps your transactions organized and produces the financial reports you'd otherwise pay someone to prepare.</p>
                            <p>If you do work with an accountant at tax time, you can simply hand them your Argo Books file. The built-in <a href="../documentation/pages/features/report-generator.php">report generator</a> can produce income statements, balance sheets, cash flow statements, general ledgers, accounts receivable aging, and tax summaries: everything an accountant typically asks for.</p>
                        
            <?php $faqs[] = ['q_html' => $q, 'a_html' => ob_get_clean()];
            ob_start(); ?>What if I need help getting started?<?php $q = ob_get_clean();
            ob_start(); ?>

                            <p>All users have access to our <a href="../documentation/">documentation</a>. Premium subscribers get priority support with faster response times.</p>
                            <p>You can also reach us through our <a href="../contact-us/">contact page</a>. Evan, who builds Argo Books, reads every message personally.</p>
                        
            <?php $faqs[] = ['q_html' => $q, 'a_html' => ob_get_clean()];
            echo argo_faq_grid($faqs); ?>
        </div>
    </section>

    </main>

    <div class="dark-section-wrapper">
        <section class="cta-section">
            <div class="container">
                <div class="cta-card animate-on-scroll">
                    <?php if (!$localPrices['sellable']): ?>
                    <h2>Argo Books is free to use</h2>
                    <p>Premium can't be bought from your country. The Free plan is yours to use for as long as you like.</p>
                    <div class="cta-buttons">
                        <a href="../downloads/" class="btn-cta btn-cta-primary">
                            <span>Download Free</span>
                            <?= svg_icon('arrow-right', 18) ?>
                        </a>
                    </div>
                    <?php else: ?>
                    <h2>Premium for <?= $localPremium['exact'] ? $localAmount($localPremium['monthly']) : 'about ' . htmlspecialchars(premium_money_with_code($localPremium['monthly'], $localPremium['currency'])) ?>/month</h2>
                    <p>Everything in Free, plus AI receipt scanning, predictive analytics, unlimited invoices, and biometric login.</p>
                    <div class="cta-buttons">
                        <a href="premium/?billing=monthly" class="btn-cta btn-cta-primary" data-premium-cta data-base-url="premium/">
                            <span>Get Premium</span>
                            <?= svg_icon('arrow-right', 18) ?>
                        </a>
                        <a href="../downloads/" class="btn-cta btn-cta-ghost">
                            <span>Download Free</span>
                        </a>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <footer class="footer">
            <?php include __DIR__ . '/../resources/footer/footer.php'; ?>
        </footer>
    </div>
</body>

</html>
