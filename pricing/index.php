<?php
require_once __DIR__ . '/../partials/faq.php';
require_once __DIR__ . '/../db_connect.php';
require_once __DIR__ . '/../config/pricing.php';
require_once __DIR__ . '/../resources/icons.php';
require_once __DIR__ . '/../track_referral.php';
require_once __DIR__ . '/../partials/fonts.php';
require_once __DIR__ . '/../premium_referral_offer.php';
require_once __DIR__ . '/../resources/includes/i18n.php';

// The translated pricing pages in fr/ and es/ set their language and then render this page.
set_site_page('pricing/');
$lang = site_lang();
$base = site_base_path();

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
$bold = ['{b}' => '<strong>', '{/b}' => '</strong>'];
$localPlanPrices = function (string $plan) use ($localPrices, $bold): string {
    $plan = $localPrices['plans'][$plan];
    $withCode = fn(float $amount) => htmlspecialchars(premium_money_with_code($amount, $plan['currency']));
    $note = $plan['tax_note'] === null ? '' : ', ' . htmlspecialchars(premium_tax_note_in_sentence(t_text($plan['tax_note'])));
    if ($plan['exact']) {
        return t('pricing_page.price_exact', $bold + ['{monthly}' => $withCode($plan['monthly']), '{yearly}' => $withCode($plan['yearly'])]) . $note;
    }
    return t('pricing_page.price_converted', $bold + [
        '{cad_monthly}' => premium_cad_amount($plan['cad_monthly']),
        '{cad_yearly}' => premium_cad_amount($plan['cad_yearly']),
        '{monthly}' => htmlspecialchars(premium_money($plan['monthly'], $plan['currency'])),
        '{yearly}' => $withCode($plan['yearly']),
    ]) . ($note !== '' ? $note : ', ' . t('pricing_page.plus_sales_tax'));
};
$localShowPayroll = $localPrices['payroll_offered'] || ($_GET['plan'] ?? '') === 'premium_payroll';
$localPremiumSavings = $localPremium['exact']
    ? $localAmount($localPremium['savings'])
    : premium_cad_amount($localPremium['cad_monthly'] * 12 - $localPremium['cad_yearly']);
$metaDescription = t_raw('pricing_page.description', ['{premium}' => '$' . number_format($monthlyPrice, 0), '{payroll}' => '$' . number_format($payrollMonthlyPrice, 0)]);

// The schema's answers are plain text with the CAD prices, built from the same sentences as the visible answers.
$plain = ['{link}' => '', '{/link}' => ''];
$cadPrices = fn(float $monthly, float $yearly) => t_raw('pricing_page.price_exact', ['{b}' => '', '{/b}' => '', '{monthly}' => '$' . number_format($monthly, 0) . ' CAD', '{yearly}' => '$' . number_format($yearly, 0) . ' CAD']);
$freeLimits = [
    '{invoices}' => (int) $pricing['free_invoice_monthly_limit'],
    '{scans}' => (int) $pricing['free_receipt_scan_monthly_limit'],
    '{imports}' => (int) $pricing['ai_import_monthly_limit'],
];
$schemaFaqs = [
    ['faq1_q', t_raw('pricing_page.faq1_p1', $freeLimits) . ' ' . t_raw('pricing_page.faq1_p2a')],
    ['faq2_q', t_raw('pricing_page.faq2_p1', ['{scans}' => (int) $pricing['receipt_scan_monthly_limit']]) . ' '
        . t_raw('pricing_page.faq2_price', ['{prices}' => $cadPrices($monthlyPrice, $yearlyPrice), '{savings}' => '$' . number_format($yearlySavings, 0)])],
    ['faq3_q', t_raw('pricing_page.faq3_p1') . ' '
        . t_raw('pricing_page.faq3_schema_prices', ['{premium}' => $cadPrices($monthlyPrice, $yearlyPrice), '{payroll}' => $cadPrices($payrollMonthlyPrice, $payrollYearlyPrice)])],
    ['faq4_q', t_raw('pricing_page.faq4_p1') . ' ' . t_raw('pricing_page.faq4_p2')],
    ['faq5_q', t_raw('pricing_page.faq5_p1', $plain) . ' ' . t_raw('pricing_page.faq5_p2a')],
    ['faq6_q', t_raw('pricing_page.faq6_p1') . ' ' . t_raw('pricing_page.faq6_p2')],
    ['faq7_q', t_raw('pricing_page.faq7_p1') . ' ' . t_raw('pricing_page.faq7_p2')],
    ['faq8_q', t_raw('pricing_page.faq8_p1') . ' ' . t_raw('pricing_page.faq8_p2', $plain)],
    ['faq9_q', t_raw('pricing_page.faq9_schema_p1a') . ' ' . t_raw('pricing_page.faq9_p1b') . ' ' . t_raw('pricing_page.faq9_p2', $plain)],
];
$json = fn(string $text) => json_encode($text, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);

// The Premium card carries the free-month offer, so the header bar would repeat it.
$hide_offer_bar = true;
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="author" content="Argo">

    <!-- SEO Meta Tags -->
    <meta name="description"
        content="<?= htmlspecialchars($metaDescription) ?>">
    <meta name="keywords"
        content="<?= t('pricing_page.keywords') ?>">

    <!-- Open Graph Meta Tags -->
    <meta property="og:title" content="<?= t('pricing_page.title') ?>">
    <meta property="og:description"
        content="<?= htmlspecialchars($metaDescription) ?>">
    <meta property="og:url" content="<?= site_page_url('pricing/', $lang) ?>">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Argo Books">
    <meta property="og:locale" content="<?= t('meta.og_locale') ?>">

    <!-- Twitter Meta Tags -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= t('pricing_page.title') ?>">
    <meta name="twitter:description"
        content="<?= htmlspecialchars($metaDescription) ?>">
    <meta property="og:image" content="https://argorobots.com/resources/images/og/og-home.png">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="twitter:image" content="https://argorobots.com/resources/images/og/og-home.png">

    <!-- Canonical URL -->
    <link rel="canonical" href="<?= site_page_url('pricing/', $lang) ?>">
<?= site_alternate_links('pricing/') ?>

    <!-- FAQ Schema -->
    <script type="application/ld+json">
        {
            "@context": "https://schema.org",
            "@type": "FAQPage",
            "mainEntity": [
<?php foreach ($schemaFaqs as $i => [$question, $answer]): ?>
                {
                    "@type": "Question",
                    "name": <?= $json(t_raw('pricing_page.' . $question)) ?>,
                    "acceptedAnswer": {
                        "@type": "Answer",
                        "text": <?= $json($answer) ?>

                    }
                }<?= $i < count($schemaFaqs) - 1 ? ',' : '' ?>

<?php endforeach; ?>
            ]
        }
    </script>

    <link rel="shortcut icon" type="image/x-icon" href="<?= $base ?>resources/images/argo-logo/argo-icon.ico">
    <title><?= t('pricing_page.title') ?></title>

    <script src="<?= $base ?>resources/scripts/main.js"></script>
    <script defer src="<?= $base ?>resources/scripts/reveal.js"></script>

    <link rel="stylesheet" href="<?= $base ?>resources/styles/marketing-sections.css">
    <link rel="stylesheet" href="<?= $base ?>pricing/style.css">
    <link rel="stylesheet" href="<?= $base ?>resources/styles/custom-colors.css">
    <link rel="stylesheet" href="<?= $base ?>resources/styles/link.css">
    <link rel="stylesheet" href="<?= $base ?>resources/styles/faq.css">
    <link rel="stylesheet" href="<?= $base ?>resources/styles/pricing-cards.css">
    <link rel="stylesheet" href="<?= $base ?>resources/header/style.css">
    <link rel="stylesheet" href="<?= $base ?>resources/footer/style.css">
    <!-- Brand typefaces (Fraunces display + IBM Plex Sans body), matched to the rest of the site -->
    <?= argo_font_links('default', '    ') ?>
    <link rel="stylesheet" href="<?= $base ?>resources/styles/typography.css">
</head>

<body>
    <header>
        <?php include __DIR__ . '/../resources/header/header.php'; ?>
    </header>
    <main>

    <section class="hero">
        <div class="container">
            <h1><?= t('pricing_page.hero_title') ?></h1>
            <p class="hero-subtitle"><?= t('pricing_page.hero_subtitle') ?></p>
        </div>
    </section>

    <section class="pricing-section" id="plans">
        <div class="container">
            <?php
            $pricingCardsOptions = [
                'free_cta_url'     => $base . site_page_path('downloads/'),
                'premium_cta_url'  => $base . 'pricing/premium/',
                'trial_days'       => premium_referral_trial_days(),
                'half_price'       => premium_referral_half_price(),
            ];
            include __DIR__ . '/../partials/pricing-cards.php';
            ?>

            <?php
            // true is a tick, false a dash, and a string is shown as written, for the monthly limits; a row without a payroll column matches Premium.
            $perMonth = fn(string $key) => t_raw('pricing_page.count_a_month', ['{count}' => number_format((int) $pricing[$key])]);
            $unlimited = t_raw('pricing_page.unlimited');
            $planComparison = [
                t_raw('pricing_page.group_everyday') => [
                    [t_raw('pricing_page.row_products'), $unlimited, $unlimited],
                    [t_raw('pricing_page.row_history'), true, true],
                    [t_raw('pricing_page.row_quotes'), $unlimited, $unlimited],
                    [t_raw('pricing_page.row_inventory'), true, true],
                    [t_raw('pricing_page.row_rentals'), true, true],
                    [t_raw('pricing_page.row_companies'), $unlimited, $unlimited],
                    [t_raw('pricing_page.row_backups'), true, true],
                    [t_raw('pricing_page.row_languages'), true, true],
                ],
                t_raw('pricing_page.group_invoicing') => [
                    [t_raw('pricing_page.row_invoices'), $perMonth('free_invoice_monthly_limit'), $unlimited],
                    [t_raw('pricing_page.row_recurring'), true, true],
                    [t_raw('pricing_page.row_card'), true, true],
                ],
                t_raw('pricing_page.group_ai') => [
                    [t_raw('pricing_page.row_receipts'), $perMonth('free_receipt_scan_monthly_limit'), $perMonth('receipt_scan_monthly_limit')],
                    [t_raw('pricing_page.row_spreadsheets'), $perMonth('ai_import_monthly_limit'), $perMonth('premium_ai_import_monthly_limit')],
                    [t_raw('pricing_page.row_bank'), $perMonth('bank_import_monthly_limit'), $perMonth('premium_bank_import_monthly_limit')],
                ],
                t_raw('pricing_page.group_reports') => [
                    [t_raw('pricing_page.row_statements'), true, true],
                    [t_raw('pricing_page.row_forecasting'), false, true],
                ],
                t_raw('pricing_page.group_premium') => [
                    [t_raw('pricing_page.row_api'), false, true],
                    [t_raw('pricing_page.row_biometric'), false, true],
                    [t_raw('pricing_page.row_support'), false, true],
                ],
                t_raw('pricing_page.group_payroll') => [
                    [t_raw('pricing_page.row_payroll'), false, false, true],
                    [t_raw('pricing_page.row_employees'), false, false, $unlimited],
                ],
            ];
            $planCell = fn($value) => match (true) {
                $value === true => '<span class="plan-compare-yes" aria-label="' . t('pricing_page.included') . '">' . svg_icon('check', 18) . '</span>',
                $value === false => '<span class="plan-compare-no" aria-label="' . t('pricing_page.not_included') . '">&ndash;</span>',
                default => htmlspecialchars($value),
            };
            ?>
            <details class="plan-compare">
                <summary><?= t('pricing_page.compare_summary') ?></summary>
                <div class="plan-compare-wrap">
                    <table class="plan-compare-table">
                        <thead>
                            <tr>
                                <th scope="col"><span class="visually-hidden"><?= t('pricing_page.col_feature') ?></span></th>
                                <th scope="col"><?= t('pricing_page.col_free') ?></th>
                                <th scope="col"><?= t('pricing_page.col_premium') ?></th>
                                <th scope="col"><?= t('pricing_page.col_payroll') ?></th>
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
                <h2><?= t('pricing_page.intro_title') ?></h2>
                <p><?= t('pricing_page.intro_text') ?></p>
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
                    <span class="section-label"><?= t('pricing_page.payroll_label') ?></span>
                    <h2><?= t('pricing_page.payroll_title') ?></h2>
                    <p><?= t('pricing_page.payroll_text') ?></p>
                    <ul class="feature-checklist">
                        <li><?= svg_icon('check', 20) ?><span><?= t('pricing_page.payroll_point1') ?></span></li>
                        <li><?= svg_icon('check', 20) ?><span><?= t('pricing_page.payroll_point2') ?></span></li>
                        <li><?= svg_icon('check', 20) ?><span><?= t('pricing_page.payroll_point3') ?></span></li>
                    </ul>
                </div>
                <div class="feature-detail-visual">
                    <img src="<?= $base ?>resources/images/features/payroll-deductions.svg" alt="<?= t('pricing_page.payroll_alt') ?>" loading="lazy">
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
                    <h2><?= t('pricing_page.receipts_title', ['{count}' => (int) $pricing['receipt_scan_monthly_limit']]) ?></h2>
                    <p><?= t('pricing_page.receipts_text', ['{free}' => (int) $pricing['free_receipt_scan_monthly_limit'], '{premium}' => (int) $pricing['receipt_scan_monthly_limit']]) ?></p>
                    <ul class="feature-checklist">
                        <li><?= svg_icon('check', 20) ?><span><?= t('pricing_page.receipts_point1') ?></span></li>
                        <li><?= svg_icon('check', 20) ?><span><?= t('pricing_page.receipts_point2') ?></span></li>
                        <li><?= svg_icon('check', 20) ?><span><?= t('pricing_page.receipts_point3') ?></span></li>
                    </ul>
                </div>
                <div class="feature-detail-visual">
                    <img src="<?= $base ?>resources/images/features/receipt-archive.svg" alt="<?= t('pricing_page.receipts_alt') ?>" loading="lazy">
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
                    <h2><?= t('pricing_page.invoices_title') ?></h2>
                    <p><?= t('pricing_page.invoices_text', ['{free}' => (int) $pricing['free_invoice_monthly_limit']]) ?></p>
                    <ul class="feature-checklist">
                        <li><?= svg_icon('check', 20) ?><span><?= t('pricing_page.invoices_point1') ?></span></li>
                        <li><?= svg_icon('check', 20) ?><span><?= t('pricing_page.invoices_point2') ?></span></li>
                        <li><?= svg_icon('check', 20) ?><span><?= t('pricing_page.invoices_point3') ?></span></li>
                    </ul>
                </div>
                <div class="feature-detail-visual">
                    <img src="<?= $base ?>resources/images/features/invoice-payment.svg" alt="<?= t('pricing_page.invoices_alt') ?>" loading="lazy">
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
                <h2 class="section-title"><?= t('pricing_page.also_title') ?></h2>
            </div>
            <div class="benefits-grid">
                <a class="benefit-card animate-on-scroll" href="<?= $base ?>features/predictive-analytics/">
                    <div class="benefit-card-icon">
                        <?= svg_icon('trending-up', 22) ?>
                    </div>
                    <h3><?= t('pricing_page.forecast_title') ?></h3>
                    <p><?= t('pricing_page.forecast_text') ?></p>
                </a>
                <a class="benefit-card animate-on-scroll" href="<?= $base ?>integrations/argo-books-api/">
                    <div class="benefit-card-icon">
                        <?= svg_icon('code-window', 22) ?>
                    </div>
                    <h3><?= t('pricing_page.api_title') ?></h3>
                    <p><?= t('pricing_page.api_text') ?></p>
                </a>
                <a class="benefit-card animate-on-scroll" href="<?= $base ?>documentation/pages/security/password.php#biometric-login">
                    <div class="benefit-card-icon">
                        <?= svg_icon('shield', 22) ?>
                    </div>
                    <h3><?= t('pricing_page.biometric_title') ?></h3>
                    <p><?= t('pricing_page.biometric_text') ?></p>
                </a>
                <a class="benefit-card animate-on-scroll" href="<?= $base ?>contact-us/">
                    <div class="benefit-card-icon">
                        <?= svg_icon('message-circle', 22) ?>
                    </div>
                    <h3><?= t('pricing_page.support_title') ?></h3>
                    <p><?= t('pricing_page.support_text') ?></p>
                </a>
            </div>
        </div>
    </section>

    <section class="faq">
        <div class="container">
            <h2><?= t('pricing_page.faq_title') ?></h2>
            <?php
            $link = fn(string $href) => ['{link}' => '<a href="' . $href . '">', '{/link}' => '</a>'];
            $answer = fn(string ...$paragraphs) => '<p>' . implode("</p>\n                            <p>", $paragraphs) . '</p>';
            $unsold = t('pricing.unavailable_pitch');
            if (!$localPrices['sellable']) {
                [$premiumPrice, $payrollPrice] = [$unsold, $unsold];
            } else {
                $premiumPrice = t('pricing_page.faq2_price', ['{prices}' => $localPlanPrices('premium'), '{savings}' => $localPremiumSavings]);
                $payrollPrice = $localShowPayroll
                    ? t('pricing_page.faq3_both', ['{premium}' => $localPlanPrices('premium'), '{payroll}' => $localPlanPrices('premium_payroll')]) . ' <a href="#premium-payroll">' . t('pricing_page.see_plans') . '</a>'
                    : t('pricing_page.faq3_premium', ['{premium}' => $localPlanPrices('premium')]) . ' <a href="#plans">' . t('pricing_page.see_plans') . '</a>';
            }
            $faqs = [
                ['q_html' => t('pricing_page.faq1_q'), 'a_html' => $answer(
                    t('pricing_page.faq1_p1', $freeLimits),
                    t('pricing_page.faq1_p2a') . ' ' . t('pricing_page.faq1_p2b'),
                )],
                ['q_html' => t('pricing_page.faq2_q'), 'a_html' => $answer(
                    t('pricing_page.faq2_p1', ['{scans}' => (int) $pricing['receipt_scan_monthly_limit']]),
                    $premiumPrice,
                )],
                ['q_html' => t('pricing_page.faq3_q'), 'a_html' => $answer(t('pricing_page.faq3_p1'), $payrollPrice)],
                ['q_html' => t('pricing_page.faq4_q'), 'a_html' => $answer(t('pricing_page.faq4_p1'), t('pricing_page.faq4_p2'))],
                ['q_html' => t('pricing_page.faq5_q'), 'a_html' => $answer(
                    t('pricing_page.faq5_p1', $link($base . 'community/users/subscription.php')),
                    t('pricing_page.faq5_p2a') . ' ' . t('pricing_page.faq5_p2b', $link($base . 'contact-us/'))
                        . ' <a href="' . $base . 'legal/refund.php">' . t('pricing_page.faq5_refund') . '</a>',
                )],
                ['q_html' => t('pricing_page.faq6_q'), 'a_html' => $answer(
                    t('pricing_page.faq6_p1'),
                    t('pricing_page.faq6_p2') . ' <a href="' . $base . site_page_path('downloads/') . '">' . t('pricing_page.faq6_download') . '</a>',
                )],
                ['q_html' => t('pricing_page.faq7_q'), 'a_html' => $answer(t('pricing_page.faq7_p1'), t('pricing_page.faq7_p2'))],
                ['q_html' => t('pricing_page.faq8_q'), 'a_html' => $answer(
                    t('pricing_page.faq8_p1'),
                    t('pricing_page.faq8_p2', $link($base . 'documentation/pages/features/report-generator.php')),
                )],
                ['q_html' => t('pricing_page.faq9_q'), 'a_html' => $answer(
                    t('pricing_page.faq9_p1a', $link($base . 'documentation/')) . ' ' . t('pricing_page.faq9_p1b'),
                    t('pricing_page.faq9_p2', $link($base . 'contact-us/')),
                )],
            ];
            echo argo_faq_grid($faqs); ?>
        </div>
    </section>

    </main>

    <div class="dark-section-wrapper">
        <section class="cta-section">
            <div class="container">
                <div class="cta-card animate-on-scroll">
                    <?php if (!$localPrices['sellable']): ?>
                    <h2><?= t('pricing_page.cta_free_title') ?></h2>
                    <p><?= t('pricing.unavailable_pitch') ?></p>
                    <div class="cta-buttons">
                        <a href="<?= $base . site_page_path('downloads/') ?>" class="btn-cta btn-cta-primary">
                            <span><?= t('pricing_page.cta_download') ?></span>
                            <?= svg_icon('arrow-right', 18) ?>
                        </a>
                    </div>
                    <?php else: ?>
                    <h2><?= t('pricing_page.cta_title', ['{amount}' => $localPremium['exact'] ? $localAmount($localPremium['monthly']) : t('pricing.about_amount', ['{amount}' => htmlspecialchars(premium_money_with_code($localPremium['monthly'], $localPremium['currency']))])]) ?></h2>
                    <p><?= t('pricing_page.cta_text') ?></p>
                    <div class="cta-buttons">
                        <a href="<?= $base ?>pricing/premium/?billing=monthly" class="btn-cta btn-cta-primary" data-premium-cta data-base-url="<?= $base ?>pricing/premium/">
                            <span><?= t('pricing_page.cta_get') ?></span>
                            <?= svg_icon('arrow-right', 18) ?>
                        </a>
                        <a href="<?= $base . site_page_path('downloads/') ?>" class="btn-cta btn-cta-ghost">
                            <span><?= t('pricing_page.cta_download') ?></span>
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
