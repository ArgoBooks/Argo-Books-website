<?php
// /payroll/ - dedicated landing page for the Canadian payroll buyer.
//
// Not the same page as /features/payroll/, which explains the feature to
// somebody already on the site. This is the destination for payroll search and
// payroll video, and it argues one point: every Canadian payroll provider bills
// a base fee plus a fee per employee, and Argo Books does not.
//
// Provider prices come from config/competitors.json via get_payroll_competitors().
// Those entries carry VERIFY notes naming the vendor page to check.

require_once __DIR__ . '/../partials/faq.php';
require_once __DIR__ . '/../partials/schema.php';
require_once __DIR__ . '/../config/pricing.php';
require_once __DIR__ . '/../resources/icons.php';
require_once __DIR__ . '/../track_referral.php';
require_once __DIR__ . '/../partials/fonts.php';
require_once __DIR__ . '/../resources/includes/i18n.php';

// The translated payroll pages in fr/ and es/ set their language and then render this page.
set_site_page('payroll/');
$lang = site_lang();
$base = site_base_path();

if (PHP_SAPI !== 'cli') {
    require_once __DIR__ . '/../statistics.php';
    track_page_view($lang === 'en' ? 'payroll_landing' : 'payroll_landing_' . $lang);
}

$pricing      = get_pricing_config();
$argo_monthly = (int) $pricing['premium_monthly_price'];
$argo_yearly  = (int) $pricing['premium_yearly_price'];
$argo_payroll_monthly = (int) $pricing['premium_payroll_monthly_price'];
$argo_payroll_yearly  = (int) $pricing['premium_payroll_yearly_price'];

$providers = get_payroll_competitors();

// Wagepoint's one-run-a-month tier undercuts the flat price for the smallest teams, and the note under the table says up to what size.
$lite = get_competitors()['wagepoint']['plans']['solo'] ?? null;
$lite_cheaper_to = $lite ? (int) payroll_cheaper_up_to((float) $lite['monthly'], (float) ($lite['per_employee'] ?? 0), $argo_payroll_monthly) : 0;

// The headcount on first paint, chosen because the per-employee fee has clearly overtaken the base fee at that size.
$default_headcount = 5;

// Each provider's cheapest plan that allows unlimited pay runs, since a tier capped at one run a month is no comparison.
$rows = [];
foreach ($providers as $slug => $brand) {
    $pick = null;
    foreach ($brand['plans'] as $plan_key => $plan) {
        $cost = payroll_monthly_cost($slug, $plan_key, $default_headcount);
        if ($cost === null) {
            continue;
        }
        $candidate = [
            'key'   => $plan_key,
            'label' => $plan['label'],
            'base'  => (float) ($plan['monthly'] ?? 0),
            'per'   => (float) ($plan['per_employee'] ?? 0),
            'limit' => isset($plan['_limit']) ? t_text($plan['_limit']) : '',
            'run'   => $plan['per_run'] ?? null,
            'run_per' => $plan['per_employee_per_run'] ?? null,
            'runs'  => $plan['runs_per_year'] ?? null,
            'cost'  => $cost,
        ];
        if ($pick === null) {
            $pick = $candidate;
            continue;
        }
        // An uncapped plan always beats a capped one; between two of the same
        // kind, the cheaper wins.
        $capped_now  = $candidate['limit'] !== '';
        $capped_pick = $pick['limit'] !== '';
        if ($capped_pick && !$capped_now) {
            $pick = $candidate;
        } elseif ($capped_pick === $capped_now && $candidate['cost'] < $pick['cost']) {
            $pick = $candidate;
        }
    }
    if ($pick !== null) {
        $rows[] = ['name' => $brand['name'], 'slug' => $slug] + $pick;
    }
}
usort($rows, fn($a, $b) => $a['cost'] <=> $b['cost']);

// Handed to the calculator script so the arithmetic in the browser and the
// arithmetic in PHP read the same figures.
$calc_data = [
    'argo'      => $argo_payroll_monthly,
    'providers' => array_map(fn($r) => [
        'name'  => $r['name'],
        'plan'  => $r['label'],
        'base'  => $r['base'],
        'per'   => $r['per'],
        'limit' => $r['limit'],
    ], $rows),
];

$page_url = site_page_url('payroll/', $lang);
$title    = t_raw('payroll.title');
$meta_description = t_raw('payroll.description', ['{price}' => '$' . $argo_payroll_monthly]);
$prices = ['{monthly}' => '$' . $argo_payroll_monthly, '{yearly}' => '$' . $argo_payroll_yearly];
$bold = ['{b}' => '<strong>', '{/b}' => '</strong>'];

// Purchase questions only: /features/payroll/ covers how it works and emits its own FAQPage, and duplicate markup hurts.
$faqs = [];
foreach (range(1, 7) as $n) {
    $faqs[] = ['q' => t_raw("payroll.faq{$n}_q"), 'a' => t_raw("payroll.faq{$n}_a", $prices)];
}
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="author" content="Argo">

    <meta name="description" content="<?= htmlspecialchars($meta_description) ?>">
    <meta name="keywords" content="<?= t('payroll.keywords') ?>">

    <meta property="og:title" content="<?= t('payroll.share_title') ?>">
    <meta property="og:description" content="<?= t('payroll.share_description') ?>">
    <meta property="og:url" content="<?= $page_url ?>">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Argo Books">
    <meta property="og:locale" content="<?= t('meta.og_locale') ?>">

    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= t('payroll.share_title') ?>">
    <meta name="twitter:description" content="<?= t('payroll.share_description') ?>">
    <meta property="og:image" content="https://argorobots.com/resources/images/og/og-home.png">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="twitter:image" content="https://argorobots.com/resources/images/og/og-home.png">

    <meta name="geo.region" content="CA-SK">
    <meta name="geo.placename" content="Canada">

    <link rel="canonical" href="<?= $page_url ?>">
<?= site_alternate_links('payroll/') ?>

    <script type="application/ld+json"><?= argo_breadcrumb_schema([t_raw('payroll.crumb_home') => '/' . site_home_path(), t_raw('payroll.crumb_payroll') => '/' . site_page_path('payroll/')]) ?></script>
    <script type="application/ld+json"><?= argo_faq_schema($faqs) ?></script>

    <link rel="shortcut icon" type="image/x-icon" href="<?= $base ?>resources/images/argo-logo/argo-icon.ico">
    <title><?= htmlspecialchars($title) ?></title>

    <script src="<?= $base ?>resources/scripts/main.js"></script>

    <?= argo_font_links('default', '    ') ?>

    <link rel="stylesheet" href="<?= $base ?>resources/styles/marketing-sections.css">
    <link rel="stylesheet" href="<?= $base ?>resources/styles/custom-colors.css">
    <link rel="stylesheet" href="<?= $base ?>resources/styles/button.css">
    <link rel="stylesheet" href="<?= $base ?>resources/styles/link.css">
    <link rel="stylesheet" href="<?= $base ?>resources/styles/faq.css">
    <link rel="stylesheet" href="<?= $base ?>resources/header/style.css">
    <link rel="stylesheet" href="<?= $base ?>resources/footer/style.css">
    <link rel="stylesheet" href="<?= $base ?>resources/styles/typography.css">
    <link rel="stylesheet" href="<?= $base ?>payroll/style.css">
</head>

<body class="payroll-page">
    <header>
        <?php include __DIR__ . '/../resources/header/header.php'; ?>
    </header>

    <main>

        <!-- Shared .hero. The site header is position:absolute with white nav
             text until it goes sticky, so a light hero hides the navigation. -->
        <section class="hero">
            <div class="container pr-hero-grid">
                <div class="pr-hero-copy animate-fade-in">
                    <h1><?= t('payroll.hero_title', ['{br}' => '<br>']) ?></h1>
                    <p class="hero-subtitle">
                        <?= t('payroll.hero_subtitle') ?>

                    </p>
                    <p class="pr-price-line">
                        <?= t('payroll.price_line', $bold + ['{price}' => '$' . $argo_payroll_monthly]) ?>

                    </p>
                    <div class="hero-ctas">
                        <a href="<?= $base . site_page_path('downloads/') ?>?source=payroll" class="btn-cta btn-cta-primary">
                            <span><?= t('payroll.download_free') ?></span><?= svg_icon('arrow-right', 18) ?>
                        </a>
                        <a href="#cost" class="btn-cta btn-cta-outline"><span><?= t('payroll.what_you_pay') ?></span></a>
                    </div>
                    <p class="pr-hero-note"><?= t('payroll.hero_note') ?></p>
                </div>

                <!-- Real markup rather than a screenshot: the numbers are the argument. -->
                <div class="pr-stub-frame animate-fade-in">
                <aside class="pr-stub" aria-label="<?= t('payroll.stub_label') ?>">
                    <div class="pr-stub-head">
                        <span class="pr-stub-title"><?= t('payroll.stub_title') ?></span>
                        <span class="pr-stub-tag"><?= t('payroll.stub_tag') ?></span>
                    </div>
                    <div class="pr-stub-row pr-stub-gross">
                        <span><?= t('payroll.stub_gross') ?></span><span>$2,400.00</span>
                    </div>
                    <div class="pr-stub-deductions">
                        <div class="pr-stub-row"><span><?= t('payroll.stub_cpp') ?></span><span>&minus;$132.14</span></div>
                        <div class="pr-stub-row"><span><?= t('payroll.stub_ei') ?></span><span>&minus;$39.36</span></div>
                        <div class="pr-stub-row"><span><?= t('payroll.stub_federal') ?></span><span>&minus;$258.90</span></div>
                        <div class="pr-stub-row"><span><?= t('payroll.stub_provincial') ?></span><span>&minus;$121.45</span></div>
                    </div>
                    <div class="pr-stub-row pr-stub-net">
                        <span><?= t('payroll.stub_net') ?></span><span>$1,848.15</span>
                    </div>
                    <div class="pr-stub-foot">
                        <?= svg_icon('shield-check', 15) ?>
                        <span><?= t('payroll.stub_foot') ?></span>
                    </div>
                </aside>
                </div>
            </div>
        </section>

        <!-- The calculator. This is the page. -->
        <section class="pr-cost" id="cost">
            <div class="container">
                <div class="section-header animate-on-scroll">
                    <span class="section-label"><?= t('payroll.calc_label') ?></span>
                    <h2><?= t('payroll.calc_title') ?></h2>
                    <p class="section-desc">
                        <?= t('payroll.calc_desc') ?>

                    </p>
                </div>

                <div class="pr-calc" data-calc='<?= htmlspecialchars(json_encode($calc_data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES) ?>' data-noun-one="<?= t('payroll.person') ?>" data-noun-many="<?= t('payroll.people') ?>">
                    <div class="pr-calc-control">
                        <label for="pr-headcount"><?= t('payroll.headcount') ?></label>
                        <div class="pr-calc-input">
                            <button type="button" class="pr-step" data-step="-1" aria-label="<?= t('payroll.fewer') ?>">&minus;</button>
                            <input type="number" id="pr-headcount" name="headcount" min="1" max="50" step="1"
                                   value="<?= $default_headcount ?>" inputmode="numeric">
                            <button type="button" class="pr-step" data-step="1" aria-label="<?= t('payroll.more') ?>">+</button>
                        </div>
                        <input type="range" id="pr-headcount-range" min="1" max="50" step="1"
                               value="<?= $default_headcount ?>" aria-label="<?= t('payroll.headcount') ?>">
                    </div>

                    <div class="pr-table-scroll">
                    <table class="pr-calc-table">
                        <caption class="pr-visually-hidden"><?= t('payroll.caption') ?></caption>
                        <thead>
                            <tr>
                                <th scope="col"><?= t('payroll.col_provider') ?></th>
                                <th scope="col"><?= t('payroll.col_priced') ?></th>
                                <th scope="col" class="pr-num"><?= t('payroll.col_month') ?></th>
                                <th scope="col" class="pr-num"><?= t('payroll.col_year') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr class="pr-calc-argo" data-argo>
                                <th scope="row">
                                    Argo Books <span class="pr-plan"><?= t('payroll.argo_plan') ?></span>
                                </th>
                                <td><?= t('payroll.argo_priced', ['{price}' => '$' . $argo_payroll_monthly]) ?></td>
                                <td class="pr-num" data-cell="monthly">$<?= $argo_payroll_monthly ?></td>
                                <td class="pr-num" data-cell="yearly">$<?= number_format($argo_payroll_monthly * 12) ?></td>
                            </tr>
<?php foreach ($rows as $r): ?>
                            <tr data-provider="<?= htmlspecialchars($r['name']) ?>">
                                <th scope="row">
                                    <?= htmlspecialchars($r['name']) ?> <span class="pr-plan"><?= htmlspecialchars($r['label']) ?></span>
                                </th>
                                <td>
                                    <?= t('payroll.provider_priced', ['{base}' => '$' . rtrim(rtrim(number_format($r['base'], 2), '0'), '.'), '{per}' => '$' . rtrim(rtrim(number_format($r['per'], 2), '0'), '.')]) ?>
<?php if ($r['limit'] !== ''): ?>
                                    <span class="pr-limit"><?= htmlspecialchars($r['limit']) ?></span>
<?php endif; ?>
<?php if ($r['run'] !== null): ?>
                                    <span class="pr-limit"><?= t('payroll.per_run', ['{run}' => '$' . number_format($r['run'], 2), '{per}' => '$' . number_format($r['run_per'], 2), '{runs}' => (int) $r['runs']]) ?></span>
<?php endif; ?>
                                </td>
                                <td class="pr-num" data-cell="monthly">$<?= number_format($r['cost']) ?></td>
                                <td class="pr-num" data-cell="yearly">$<?= number_format($r['cost'] * 12) ?></td>
                            </tr>
<?php endforeach; ?>
                        </tbody>
                    </table>
                    </div>

                    <p class="pr-calc-saving" data-saving>
                        <?= t('payroll.saving', [
                            '{count}' => '<span data-saving-count>' . $default_headcount . '</span>',
                            '{noun}' => '<span data-saving-noun>' . t($default_headcount === 1 ? 'payroll.person' : 'payroll.people') . '</span>',
                            '{amount}' => '<strong data-saving-amount>$' . number_format(($rows[0]['cost'] - $argo_payroll_monthly) * 12) . '</strong>',
                        ]) ?>

                    </p>

                    <p class="pr-calc-note">
                        <?= t('payroll.calc_note1') ?>

<?php if ($lite_cheaper_to > 0): ?>
                        <?= $lite_cheaper_to === 1 ? t('payroll.lite_one') : t('payroll.lite_many', ['{count}' => $lite_cheaper_to]) ?>

<?php endif; ?>
                        <?= t('payroll.calc_note2') ?>

                    </p>
                </div>
            </div>
        </section>

        <!-- Compliance. The reason payroll gets bought at all. -->
        <section class="pr-deadline">
            <div class="container pr-deadline-grid">
                <div class="pr-deadline-copy">
                    <span class="section-label pr-label-light"><?= t('payroll.deadline_label') ?></span>
                    <h2><?= t('payroll.deadline_title') ?></h2>
                    <p>
                        <?= t('payroll.deadline_p1') ?>

                    </p>
                    <p>
                        <?= t('payroll.deadline_p2') ?>

                    </p>
                    <ul class="pr-check-list">
                        <li><?= svg_icon('check', 15) ?> <?= t('payroll.deadline_point1') ?></li>
                        <li><?= svg_icon('check', 15) ?> <?= t('payroll.deadline_point2') ?></li>
                        <li><?= svg_icon('check', 15) ?> <?= t('payroll.deadline_point3') ?></li>
                        <li><?= svg_icon('check', 15) ?> <?= t('payroll.deadline_point4') ?></li>
                    </ul>
                </div>
                <div class="pr-t4">
                    <div class="pr-t4-head">
                        <span>T4</span>
                        <span class="pr-t4-year"><?= t('payroll.t4_name') ?></span>
                    </div>
                    <div class="pr-t4-grid">
                        <div class="pr-t4-box"><span class="pr-t4-num">14</span><span class="pr-t4-label"><?= t('payroll.t4_box14') ?></span><span class="pr-t4-val">57,600.00</span></div>
                        <div class="pr-t4-box"><span class="pr-t4-num">16</span><span class="pr-t4-label"><?= t('payroll.t4_box16') ?></span><span class="pr-t4-val">3,171.36</span></div>
                        <div class="pr-t4-box"><span class="pr-t4-num">18</span><span class="pr-t4-label"><?= t('payroll.t4_box18') ?></span><span class="pr-t4-val">944.64</span></div>
                        <div class="pr-t4-box"><span class="pr-t4-num">22</span><span class="pr-t4-label"><?= t('payroll.t4_box22') ?></span><span class="pr-t4-val">9,128.40</span></div>
                        <div class="pr-t4-box"><span class="pr-t4-num">24</span><span class="pr-t4-label"><?= t('payroll.t4_box24') ?></span><span class="pr-t4-val">57,600.00</span></div>
                        <div class="pr-t4-box"><span class="pr-t4-num">26</span><span class="pr-t4-label"><?= t('payroll.t4_box26') ?></span><span class="pr-t4-val">57,600.00</span></div>
                    </div>
                    <div class="pr-t4-foot"><?= svg_icon('document-download', 15) ?> <?= t('payroll.t4_foot') ?></div>
                </div>
            </div>
        </section>

        <!-- Payroll buyers are buying correctness, so this names the parts that
             are usually wrong. -->
        <section class="pr-detail">
            <div class="container">
                <div class="section-header animate-on-scroll">
                    <span class="section-label"><?= t('payroll.detail_label') ?></span>
                    <h2><?= t('payroll.detail_title') ?></h2>
                    <p class="section-desc">
                        <?= t('payroll.detail_desc') ?>

                    </p>
                </div>
                <div class="pr-cards">
                    <article class="pr-card">
                        <span class="pr-card-icon"><?= svg_icon('map-pin', 20) ?></span>
                        <h3><?= t('payroll.card1_title') ?></h3>
                        <p>
                            <?= t('payroll.card1_text') ?>

                        </p>
                    </article>
                    <article class="pr-card">
                        <span class="pr-card-icon"><?= svg_icon('refresh', 20) ?></span>
                        <h3><?= t('payroll.card2_title') ?></h3>
                        <p>
                            <?= t('payroll.card2_text') ?>

                        </p>
                    </article>
                    <article class="pr-card">
                        <span class="pr-card-icon"><?= svg_icon('alert-triangle', 20) ?></span>
                        <h3><?= t('payroll.card3_title') ?></h3>
                        <p>
                            <?= t('payroll.card3_text') ?>

                        </p>
                    </article>
                    <article class="pr-card">
                        <span class="pr-card-icon"><?= svg_icon('calendar-dots', 20) ?></span>
                        <h3><?= t('payroll.card4_title') ?></h3>
                        <p>
                            <?= t('payroll.card4_text') ?>

                        </p>
                    </article>
                    <article class="pr-card">
                        <span class="pr-card-icon"><?= svg_icon('lock', 20) ?></span>
                        <h3><?= t('payroll.card5_title') ?></h3>
                        <p>
                            <?= t('payroll.card5_text') ?>

                        </p>
                    </article>
                    <article class="pr-card">
                        <span class="pr-card-icon"><?= svg_icon('dollar', 20) ?></span>
                        <h3><?= t('payroll.card6_title') ?></h3>
                        <p>
                            <?= t('payroll.card6_text') ?>

                        </p>
                    </article>
                </div>
            </div>
        </section>

        <!-- Losing an unsuitable buyer here is cheaper than a refund in February. -->
        <section class="pr-honest">
            <div class="container">
                <div class="pr-honest-box">
                    <h2><?= t('payroll.honest_title') ?></h2>
                    <ul>
                        <li><?= t('payroll.honest1', $bold) ?></li>
                        <li><?= t('payroll.honest2', $bold) ?></li>
                        <li><?= t('payroll.honest3', $bold) ?></li>
                        <li><?= t('payroll.honest4', $bold) ?></li>
                    </ul>
                    <p class="pr-honest-close">
                        <?= t('payroll.honest_close') ?>

                    </p>
                </div>
            </div>
        </section>

        <!-- Comparisons -->
        <section class="pr-compare">
            <div class="container">
                <div class="section-header animate-on-scroll">
                    <span class="section-label"><?= t('payroll.compare_label') ?></span>
                    <h2><?= t('payroll.compare_title') ?></h2>
                </div>
                <div class="pr-compare-grid">
                    <a class="pr-compare-card" href="<?= $base ?>compare/argo-books-vs-wagepoint/">
                        <h3><?= t('payroll.cmp_wagepoint') ?> <?= svg_icon('arrow-top-right', 15) ?></h3>
                        <p><?= t('payroll.cmp_wagepoint_text') ?></p>
                    </a>
                    <a class="pr-compare-card" href="<?= $base ?>compare/quickbooks-payroll-alternatives/">
                        <h3><?= t('payroll.cmp_qbo') ?> <?= svg_icon('arrow-top-right', 15) ?></h3>
                        <p><?= t('payroll.cmp_qbo_text') ?></p>
                    </a>
                    <a class="pr-compare-card" href="<?= $base ?>compare/payworks-alternatives/">
                        <h3><?= t('payroll.cmp_payworks') ?> <?= svg_icon('arrow-top-right', 15) ?></h3>
                        <p><?= t('payroll.cmp_payworks_text') ?></p>
                    </a>
                    <a class="pr-compare-card" href="<?= $base ?>compare/gusto-alternatives/">
                        <h3><?= t('payroll.cmp_gusto') ?> <?= svg_icon('arrow-top-right', 15) ?></h3>
                        <p><?= t('payroll.cmp_gusto_text') ?></p>
                    </a>
                    <a class="pr-compare-card" href="<?= $base ?>compare/adp-alternatives/">
                        <h3><?= t('payroll.cmp_adp') ?> <?= svg_icon('arrow-top-right', 15) ?></h3>
                        <p><?= t('payroll.cmp_adp_text') ?></p>
                    </a>
                    <a class="pr-compare-card" href="<?= $base ?>compare/quickbooks-payroll-alternatives-us/">
                        <h3><?= t('payroll.cmp_qbo_us') ?> <?= svg_icon('arrow-top-right', 15) ?></h3>
                        <p><?= t('payroll.cmp_qbo_us_text') ?></p>
                    </a>
                    <a class="pr-compare-card" href="<?= $base ?>compare/quickbooks-desktop-payroll-alternatives/">
                        <h3><?= t('payroll.cmp_qbd') ?> <?= svg_icon('arrow-top-right', 15) ?></h3>
                        <p><?= t('payroll.cmp_qbd_text') ?></p>
                    </a>
                    <a class="pr-compare-card" href="<?= $base ?>features/payroll/">
                        <h3><?= t('payroll.cmp_feature') ?> <?= svg_icon('arrow-right-sm', 15) ?></h3>
                        <p><?= t('payroll.cmp_feature_text') ?></p>
                    </a>
                </div>
            </div>
        </section>

        <!-- FAQ -->
        <section class="pr-faq">
            <div class="container">
                <div class="section-header animate-on-scroll">
                    <span class="section-label"><?= t('payroll.faq_label') ?></span>
                    <h2><?= t('payroll.faq_title') ?></h2>
                </div>
                <?= argo_faq_grid($faqs) ?>
            </div>
        </section>

    </main>

    <!-- The footer's styles are all scoped under .footer, and every page pairs
         it with the closing CTA in this dark wrapper. Both are load-bearing. -->
    <div class="dark-section-wrapper">
        <section class="cta-section">
            <div class="container">
                <div class="cta-card animate-on-scroll">
                    <h2><?= t('payroll.cta_title') ?></h2>
                    <p>
                        <?= t('payroll.cta_text') ?>

                    </p>
                    <div class="cta-buttons">
                        <a href="<?= $base . site_page_path('downloads/') ?>?source=payroll-footer" class="btn-cta btn-cta-primary">
                            <span><?= t('payroll.cta_download') ?></span><?= svg_icon('arrow-right', 18) ?>
                        </a>
                        <a href="<?= $base . site_page_path('pricing/') ?>" class="btn-cta btn-cta-ghost"><span><?= t('payroll.cta_pricing') ?></span></a>
                    </div>
                    <p class="pr-cta-note"><?= t('payroll.cta_note', $prices) ?></p>
                </div>
            </div>
        </section>

        <footer class="footer">
            <?php include __DIR__ . '/../resources/footer/footer.php'; ?>
        </footer>
    </div>

    <!-- .animate-on-scroll sits at opacity 0 until this adds .animate-visible. -->
    <script defer src="<?= $base ?>resources/scripts/reveal.js"></script>
    <script src="<?= $base ?>payroll/calculator.js" defer></script>
</body>

</html>
