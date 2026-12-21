<?php
require_once __DIR__ . '/../../resources/icons.php';
require_once __DIR__ . '/../../track_referral.php';
require_once __DIR__ . '/../../config/pricing.php';
require_once __DIR__ . '/../../community/affiliate/affiliate_functions.php';
require_once __DIR__ . '/../../partials/fonts.php';

$pricing         = get_pricing_config();
$premium_monthly = (float) $pricing['premium_monthly_price'];
$premium_yearly  = (float) $pricing['premium_yearly_price'];
$rate            = affiliate_commission_rate();
$rate_pct        = affiliate_percent_label($rate);
$window_label    = affiliate_months_label(affiliate_commission_months());
$hold_days       = affiliate_hold_days();
$trial_days      = affiliate_customer_trial_days();
$client_offer    = affiliate_customer_offer_label($trial_days);
$free_premium_months = affiliate_free_premium_months();

$fmt = function (float $n): string {
    return '$' . number_format($n, ($n == floor($n)) ? 0 : 2);
};
$c_month = $premium_monthly * $rate;
$c_year  = $premium_yearly * $rate;

$meta_description = 'For bookkeepers, accountants and tax preparers: recommend Argo Books to clients who keep their own books, get the year handed over in one go, and earn '
    . $rate_pct . '% of every payment for ' . $window_label . '.';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="author" content="Argo">

    <meta name="description" content="<?php echo htmlspecialchars($meta_description); ?>">
    <meta name="keywords" content="bookkeeper affiliate program, accountant referral program, accounting software for clients, tax preparer referral, Argo Books affiliate">

    <meta property="og:title" content="Affiliate Program for Bookkeepers and Accountants | Argo Books">
    <meta property="og:description" content="<?php echo htmlspecialchars($meta_description); ?>">
    <meta property="og:url" content="https://argorobots.com/affiliates/accountants/">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Argo Books">
    <meta property="og:locale" content="en_CA">

    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="Affiliate Program for Bookkeepers and Accountants | Argo Books">
    <meta name="twitter:description" content="<?php echo htmlspecialchars($meta_description); ?>">

    <link rel="canonical" href="https://argorobots.com/affiliates/accountants/">

    <link rel="shortcut icon" type="image/x-icon" href="../../resources/images/argo-logo/argo-icon.ico">
    <title>Affiliate Program for Bookkeepers and Accountants | Argo Books</title>

    <?= argo_font_links('dashboard', '    ') ?>

    <script src="../../resources/scripts/main.js"></script>

    <link rel="stylesheet" href="../style.css">
    <link rel="stylesheet" href="../../resources/styles/custom-colors.css">
    <link rel="stylesheet" href="../../resources/styles/link.css">
    <link rel="stylesheet" href="../../resources/styles/button.css">
    <link rel="stylesheet" href="../../resources/header/style.css">
    <link rel="stylesheet" href="../../resources/footer/style.css">
</head>

<body class="aff-page">
    <header>
        <?php include __DIR__ . '/../../resources/header/header.php'; ?>
    </header>

    <main>
        <section class="aff-hero">
            <div class="aff-hero-grid" aria-hidden="true"></div>
            <div class="aff-hero-inner">
                <div class="aff-hero-copy">
                    <h1 class="aff-headline">Clean books at year end, from clients who keep their own</h1>
                    <p class="aff-lede">
                        Recommend Argo Books to the small business clients who do their own bookkeeping. At year end
                        they send you the statements, every transaction and the receipts in one go. You earn
                        <strong><?php echo $rate_pct; ?>% of every payment</strong> they make in their first <?php echo $window_label; ?>.
                    </p>
                    <div class="aff-hero-actions">
                        <a href="../../community/affiliate/" class="aff-btn aff-btn-primary">
                            <span>Apply as an affiliate</span>
                            <?php echo svg_icon('arrow-right', 18); ?>
                        </a>
                        <a href="#fit" class="aff-btn aff-btn-ghost">Is it a fit for your clients?</a>
                    </div>
                    <ul class="aff-trust">
                        <li><?php echo svg_icon('circle-check', 16); ?> Free to join</li>
                        <?php if ($free_premium_months > 0): ?>
                        <li><?php echo svg_icon('circle-check', 16); ?> Free Premium for you</li>
                        <?php endif; ?>
                        <?php if ($trial_days > 0): ?>
                        <li><?php echo svg_icon('circle-check', 16); ?> First month free for your clients</li>
                        <?php endif; ?>
                    </ul>
                </div>

                <div class="aff-calc">
                    <div class="aff-calc-head">
                        <span class="aff-calc-title">What your client sends you</span>
                    </div>
                    <ul class="aff-handover-list">
                        <li><?php echo svg_icon('document', 20); ?><span><strong>The statements as PDFs:</strong> Income Statement, Balance Sheet, Cash Flow Statement, General Ledger and Tax Summary.</span></li>
                        <li><?php echo svg_icon('table', 20); ?><span><strong>Every transaction in one spreadsheet:</strong> revenue, expenses, invoices and payments, one sheet each.</span></li>
                        <li><?php echo svg_icon('receipt', 20); ?><span><strong>The receipts:</strong> each file named by its date and the transaction it belongs to.</span></li>
                        <li><?php echo svg_icon('document-lines', 20); ?><span><strong>A short readme</strong> listing what is in the pack.</span></li>
                    </ul>
                    <p class="aff-calc-fine">
                        For any year or date range, saved as one zip file or emailed straight to you. You don't need
                        Argo Books to open any of it. <a href="../../documentation/pages/features/send-to-accountant.php" class="link">How it works</a>
                    </p>
                </div>
            </div>
        </section>

        <section class="aff-why">
            <div class="aff-container">
                <div class="aff-section-head">
                    <h2>Why the books arrive in better shape</h2>
                </div>
                <div class="aff-why-grid">
                    <div class="aff-card">
                        <span class="aff-card-icon"><?php echo svg_icon('receipt-scan', 26); ?></span>
                        <h3>Receipts read by AI</h3>
                        <p>A phone photo, a scan or a PDF of a receipt is read for the vendor, date, line items, tax and total. Your client checks it before saving, and the original image stays attached to the expense.</p>
                    </div>
                    <div class="aff-card">
                        <span class="aff-card-icon"><?php echo svg_icon('bank', 26); ?></span>
                        <h3>Bank statements without a bank login</h3>
                        <p>Statements import from CSV, Excel, PDF or the OFX, QFX and QBO files most banks offer. Lines are matched against entries already in the books, so nothing goes in twice.</p>
                    </div>
                    <div class="aff-card">
                        <span class="aff-card-icon"><?php echo svg_icon('document-upload', 26); ?></span>
                        <h3>Coming from QuickBooks or a spreadsheet</h3>
                        <p>Customers, suppliers, products, invoices and transactions come over from QuickBooks Online or Desktop, or from Excel and CSV files, with a preview before anything is saved.</p>
                    </div>
                    <div class="aff-card">
                        <span class="aff-card-icon"><?php echo svg_icon('user-focused', 26); ?></span>
                        <h3>Made for owners, not bookkeepers</h3>
                        <p>There are no debits and credits to learn. Expenses and sales go through a guided form that checks them before saving, and the statements are worked out from the transactions.</p>
                    </div>
                    <div class="aff-card">
                        <span class="aff-card-icon"><?php echo svg_icon('monitor', 26); ?></span>
                        <h3>On your client's own computer</h3>
                        <p>Argo Books is a desktop app for Windows, macOS and Linux. The company file stays on your client's computer and can be backed up or moved like any other file.</p>
                    </div>
                    <div class="aff-card">
                        <span class="aff-card-icon"><?php echo svg_icon('circle-check', 26); ?></span>
                        <h3>Free to start</h3>
                        <p>The free plan has no cap on transactions and includes every statement in the report builder. Premium is <?php echo $fmt($premium_monthly); ?> CAD a month for clients who need higher limits on receipt scans and imports.</p>
                    </div>
                </div>
            </div>
        </section>

        <section class="aff-audience" id="fit">
            <div class="aff-container">
                <div class="aff-section-head">
                    <h2>Is it a fit for your clients?</h2>
                </div>
                <div class="aff-fit-grid">
                    <div class="aff-card">
                        <h3>A good fit</h3>
                        <ul class="aff-fit-list">
                            <li>Sole proprietors and small businesses who keep their own books through the year and hand them over at year end.</li>
                            <li>Clients who arrive with a shoebox of receipts or a spreadsheet and need a simple way to keep records.</li>
                            <li>Clients moving off QuickBooks who want to keep doing their own entry.</li>
                        </ul>
                    </div>
                    <div class="aff-card">
                        <h3>Not a fit</h3>
                        <ul class="aff-fit-list">
                            <li>Clients whose books you work in alongside them. There is no shared cloud access to a client's books, so you work from the files they send you.</li>
                            <li>Work that needs a chart of accounts or journal entries. Argo Books works from transactions.</li>
                        </ul>
                    </div>
                </div>
            </div>
        </section>

        <section class="aff-why">
            <div class="aff-container">
                <div class="aff-section-head">
                    <h2>What you get</h2>
                </div>
                <div class="aff-why-grid">
                    <div class="aff-card">
                        <span class="aff-card-figure"><?php echo $rate_pct; ?>%</span>
                        <h3>Of every payment for <?php echo $window_label; ?></h3>
                        <p>For each client who subscribes to Premium through your link. That's <?php echo $fmt($c_month); ?> a month per client on monthly Premium, or <?php echo $fmt($c_year); ?> per client on yearly. Figures in CAD, before sales tax.</p>
                    </div>
                    <?php if ($trial_days > 0): ?>
                    <div class="aff-card">
                        <span class="aff-card-icon"><?php echo svg_icon('tag', 26); ?></span>
                        <h3>A free first month for your clients</h3>
                        <p>Clients who subscribe through your link get <?php echo $client_offer; ?>. Your commission starts with their first payment, so the free time takes nothing from it.</p>
                    </div>
                    <?php endif; ?>
                    <?php if ($free_premium_months > 0): ?>
                    <div class="aff-card">
                        <span class="aff-card-icon"><?php echo svg_icon('key', 26); ?></span>
                        <h3>Free Premium for you</h3>
                        <p><?php echo ucfirst(affiliate_months_label($free_premium_months)); ?> of Premium once you're approved, so you can learn the app and walk clients through it.</p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <section class="aff-steps">
            <div class="aff-container">
                <div class="aff-section-head">
                    <h2>How it works</h2>
                </div>
                <ol class="aff-step-list">
                    <li class="aff-step">
                        <h3>Apply</h3>
                        <p>Create a free Argo account and tell us about your practice. Applications are reviewed by hand, usually within a day or two.</p>
                    </li>
                    <li class="aff-step">
                        <h3>Share it with clients</h3>
                        <p>Put your link in a client email, your onboarding checklist or your website. Every client who subscribes through it is credited to you.</p>
                    </li>
                    <li class="aff-step">
                        <h3>Get paid</h3>
                        <p>Commission is paid to your PayPal in CAD after a <?php echo (int) $hold_days; ?>-day hold that covers the refund window. Your dashboard shows clicks, signups and what you're owed.</p>
                    </li>
                </ol>
            </div>
        </section>

        <section class="aff-faq">
            <div class="aff-container aff-faq-inner">
                <div class="aff-section-head">
                    <h2>Questions</h2>
                </div>
                <div class="aff-faq-list">
                    <details class="aff-faq-item">
                        <summary>Can I log in to a client's books?<?php echo svg_icon('chevron-down', 20); ?></summary>
                        <p>No. Argo Books is a desktop app and the company file stays on your client's computer, so there is no shared online access. Your client sends you the year from the app, and you work from those files.</p>
                    </details>
                    <details class="aff-faq-item">
                        <summary>Do I need Argo Books to open what my client sends?<?php echo svg_icon('chevron-down', 20); ?></summary>
                        <p>No. The statements are PDFs, the transactions are a spreadsheet, and the receipts are the original files. The company file itself is never included.</p>
                    </details>
                    <details class="aff-faq-item">
                        <summary>What do my clients pay?<?php echo svg_icon('chevron-down', 20); ?></summary>
                        <p>Argo Books is free to download and use. Premium is <?php echo $fmt($premium_monthly); ?> a month or <?php echo $fmt($premium_yearly); ?> a year in CAD, plus any sales tax that applies, and can be cancelled at any time.<?php if ($trial_days > 0): ?> Clients who subscribe through your link and haven't had Premium before get <?php echo $client_offer; ?>.<?php endif; ?></p>
                    </details>
                    <details class="aff-faq-item">
                        <summary>Do I earn on clients who stay on the free plan?<?php echo svg_icon('chevron-down', 20); ?></summary>
                        <p>Commission is paid on Premium payments only. A client who starts free and later subscribes through your link is credited to you, as long as they subscribe within <?php echo (int) affiliate_attribution_days(); ?> days of clicking it.</p>
                    </details>
                    <details class="aff-faq-item">
                        <summary>Do I have to disclose that I earn a commission?<?php echo svg_icon('chevron-down', 20); ?></summary>
                        <p>Yes. Tell clients you may earn a commission when you recommend Argo Books. The <a href="../../legal/affiliate-terms.php" class="link">Affiliate Program Terms</a> cover this and the rest of the program rules.</p>
                    </details>
                </div>
            </div>
        </section>

        <section class="aff-final">
            <div class="aff-container aff-final-inner">
                <h2>Apply to the affiliate program</h2>
                <p>Applications are reviewed by hand, usually within a day or two.</p>
                <a href="../../community/affiliate/" class="aff-btn aff-btn-primary aff-btn-lg">
                    <span>Apply as an affiliate</span>
                    <?php echo svg_icon('arrow-right', 18); ?>
                </a>
                <p class="aff-final-note">Free to join. Sign in or create a free Argo account to apply. Not an accountant? See the <a href="../" class="link">main affiliate program page</a>.</p>
            </div>
        </section>
    </main>

    <footer class="footer">
        <?php include __DIR__ . '/../../resources/footer/footer.php'; ?>
    </footer>
</body>

</html>
