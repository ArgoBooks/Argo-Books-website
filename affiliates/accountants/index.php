<?php
require_once __DIR__ . '/../../resources/icons.php';
require_once __DIR__ . '/../../track_referral.php';
require_once __DIR__ . '/../../config/pricing.php';
require_once __DIR__ . '/../../community/affiliate/affiliate_functions.php';
require_once __DIR__ . '/../../partials/fonts.php';
require_once __DIR__ . '/../../resources/includes/i18n.php';

// The translated accountant pages in fr/ and es/ set their language and then render this page.
set_site_page('affiliates/accountants/');
$lang = site_lang();
$base = site_base_path();

$months = function (int $n): string {
    return t_raw($n === 1 ? 'accountants.month' : 'accountants.months', ['{n}' => $n]);
};
$offer = function (int $days): string {
    return t_raw($days === 30 ? 'accountants.offer_month' : ($days === 1 ? 'accountants.offer_day' : 'accountants.offer_days'), ['{days}' => $days]);
};

$pricing         = get_pricing_config();
$premium_monthly = (float) $pricing['premium_monthly_price'];
$premium_yearly  = (float) $pricing['premium_yearly_price'];
$rate            = affiliate_commission_rate();
$rate_pct        = t_raw('accountants.percent', ['{n}' => str_replace('.', t_raw('accountants.decimal_point'), affiliate_percent_label($rate))]);
$window_label    = $months(affiliate_commission_months());
$hold_days       = affiliate_hold_days();
$trial_days      = affiliate_customer_trial_days();
$client_offer    = $offer($trial_days);
$free_premium_months = affiliate_free_premium_months();

$fmt = function (float $n): string {
    return '$' . number_format($n, ($n == floor($n)) ? 0 : 2);
};
$c_month = $premium_monthly * $rate;
$c_year  = $premium_yearly * $rate;

$page_url = site_page_url('affiliates/accountants/', $lang);
$title    = t('accountants.title');
$meta_description = t_raw('accountants.description', ['{percent}' => $rate_pct, '{window}' => $window_label]);
$bold = ['{b}' => '<strong>', '{/b}' => '</strong>'];
$link = function (string $href): array {
    return ['{link}' => '<a href="' . htmlspecialchars($href) . '" class="link">', '{/link}' => '</a>'];
};
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="author" content="Argo">

    <meta name="description" content="<?php echo htmlspecialchars($meta_description); ?>">
    <meta name="keywords" content="<?= t('accountants.keywords') ?>">

    <meta property="og:title" content="<?= $title ?>">
    <meta property="og:description" content="<?php echo htmlspecialchars($meta_description); ?>">
    <meta property="og:url" content="<?= $page_url ?>">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Argo Books">
    <meta property="og:locale" content="<?= t('meta.og_locale') ?>">

    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= $title ?>">
    <meta name="twitter:description" content="<?php echo htmlspecialchars($meta_description); ?>">

    <link rel="canonical" href="<?= $page_url ?>">
<?= site_alternate_links('affiliates/accountants/') ?>

    <link rel="shortcut icon" type="image/x-icon" href="<?= $base ?>resources/images/argo-logo/argo-icon.ico">
    <title><?= $title ?></title>

    <?= argo_font_links('dashboard', '    ') ?>

    <script src="<?= $base ?>resources/scripts/main.js"></script>

    <link rel="stylesheet" href="<?= $base ?>affiliates/style.css">
    <link rel="stylesheet" href="<?= $base ?>resources/styles/custom-colors.css">
    <link rel="stylesheet" href="<?= $base ?>resources/styles/link.css">
    <link rel="stylesheet" href="<?= $base ?>resources/styles/button.css">
    <link rel="stylesheet" href="<?= $base ?>resources/header/style.css">
    <link rel="stylesheet" href="<?= $base ?>resources/footer/style.css">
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
                    <h1 class="aff-headline"><?= t('accountants.hero_title') ?></h1>
                    <p class="aff-lede">
                        <?= t('accountants.hero_lede', $bold + ['{percent}' => htmlspecialchars($rate_pct), '{window}' => htmlspecialchars($window_label)]) ?>
                    </p>
                    <div class="aff-hero-actions">
                        <a href="<?= $base ?>community/affiliate/" class="aff-btn aff-btn-primary">
                            <span><?= t('accountants.apply') ?></span>
                            <?php echo svg_icon('arrow-right', 18); ?>
                        </a>
                        <a href="#fit" class="aff-btn aff-btn-ghost"><?= t('accountants.fit_title') ?></a>
                    </div>
                    <ul class="aff-trust">
                        <li><?php echo svg_icon('circle-check', 16); ?> <?= t('accountants.trust_free') ?></li>
                        <?php if ($free_premium_months > 0): ?>
                        <li><?php echo svg_icon('circle-check', 16); ?> <?= t('accountants.trust_premium') ?></li>
                        <?php endif; ?>
                        <?php if ($trial_days > 0): ?>
                        <li><?php echo svg_icon('circle-check', 16); ?> <?= t('accountants.trust_trial') ?></li>
                        <?php endif; ?>
                    </ul>
                </div>

                <div class="aff-calc">
                    <div class="aff-calc-head">
                        <span class="aff-calc-title"><?= t('accountants.pack_title') ?></span>
                    </div>
                    <ul class="aff-handover-list">
                        <li><?php echo svg_icon('document', 20); ?><span><?= t('accountants.pack_statements', $bold) ?></span></li>
                        <li><?php echo svg_icon('table', 20); ?><span><?= t('accountants.pack_transactions', $bold) ?></span></li>
                        <li><?php echo svg_icon('receipt', 20); ?><span><?= t('accountants.pack_receipts', $bold) ?></span></li>
                        <li><?php echo svg_icon('document-lines', 20); ?><span><?= t('accountants.pack_readme', $bold) ?></span></li>
                    </ul>
                    <p class="aff-calc-fine">
                        <?= t('accountants.pack_note') ?> <a href="<?= $base ?>documentation/pages/features/send-to-accountant.php" class="link"><?= t('accountants.pack_link') ?></a>
                    </p>
                </div>
            </div>
        </section>

        <section class="aff-why">
            <div class="aff-container">
                <div class="aff-section-head">
                    <h2><?= t('accountants.why_title') ?></h2>
                </div>
                <div class="aff-why-grid">
                    <div class="aff-card">
                        <span class="aff-card-icon"><?php echo svg_icon('receipt-scan', 26); ?></span>
                        <h3><?= t('accountants.why1_title') ?></h3>
                        <p><?= t('accountants.why1_text') ?></p>
                    </div>
                    <div class="aff-card">
                        <span class="aff-card-icon"><?php echo svg_icon('bank', 26); ?></span>
                        <h3><?= t('accountants.why2_title') ?></h3>
                        <p><?= t('accountants.why2_text') ?></p>
                    </div>
                    <div class="aff-card">
                        <span class="aff-card-icon"><?php echo svg_icon('document-upload', 26); ?></span>
                        <h3><?= t('accountants.why3_title') ?></h3>
                        <p><?= t('accountants.why3_text') ?></p>
                    </div>
                    <div class="aff-card">
                        <span class="aff-card-icon"><?php echo svg_icon('user-focused', 26); ?></span>
                        <h3><?= t('accountants.why4_title') ?></h3>
                        <p><?= t('accountants.why4_text') ?></p>
                    </div>
                    <div class="aff-card">
                        <span class="aff-card-icon"><?php echo svg_icon('monitor', 26); ?></span>
                        <h3><?= t('accountants.why5_title') ?></h3>
                        <p><?= t('accountants.why5_text') ?></p>
                    </div>
                    <div class="aff-card">
                        <span class="aff-card-icon"><?php echo svg_icon('circle-check', 26); ?></span>
                        <h3><?= t('accountants.why6_title') ?></h3>
                        <p><?= t('accountants.why6_text', ['{price}' => $fmt($premium_monthly)]) ?></p>
                    </div>
                </div>
            </div>
        </section>

        <section class="aff-audience" id="fit">
            <div class="aff-container">
                <div class="aff-section-head">
                    <h2><?= t('accountants.fit_title') ?></h2>
                </div>
                <div class="aff-fit-grid">
                    <div class="aff-card">
                        <h3><?= t('accountants.fit_good') ?></h3>
                        <ul class="aff-fit-list">
                            <li><?= t('accountants.fit_good1') ?></li>
                            <li><?= t('accountants.fit_good2') ?></li>
                            <li><?= t('accountants.fit_good3') ?></li>
                        </ul>
                    </div>
                    <div class="aff-card">
                        <h3><?= t('accountants.fit_bad') ?></h3>
                        <ul class="aff-fit-list">
                            <li><?= t('accountants.fit_bad1') ?></li>
                            <li><?= t('accountants.fit_bad2') ?></li>
                        </ul>
                    </div>
                </div>
            </div>
        </section>

        <section class="aff-why">
            <div class="aff-container">
                <div class="aff-section-head">
                    <h2><?= t('accountants.get_title') ?></h2>
                </div>
                <div class="aff-why-grid">
                    <div class="aff-card">
                        <span class="aff-card-figure"><?= htmlspecialchars($rate_pct) ?></span>
                        <h3><?= t('accountants.get_rate_title', ['{window}' => htmlspecialchars($window_label)]) ?></h3>
                        <p><?= t('accountants.get_rate_text', ['{month}' => $fmt($c_month), '{year}' => $fmt($c_year)]) ?></p>
                    </div>
                    <?php if ($trial_days > 0): ?>
                    <div class="aff-card">
                        <span class="aff-card-icon"><?php echo svg_icon('tag', 26); ?></span>
                        <h3><?= t('accountants.get_trial_title') ?></h3>
                        <p><?= t('accountants.get_trial_text', ['{offer}' => htmlspecialchars($client_offer)]) ?></p>
                    </div>
                    <?php endif; ?>
                    <?php if ($free_premium_months > 0): ?>
                    <div class="aff-card">
                        <span class="aff-card-icon"><?php echo svg_icon('key', 26); ?></span>
                        <h3><?= t('accountants.trust_premium') ?></h3>
                        <p><?= t('accountants.get_premium_text', ['{months}' => htmlspecialchars(ucfirst($months($free_premium_months)))]) ?></p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <section class="aff-steps">
            <div class="aff-container">
                <div class="aff-section-head">
                    <h2><?= t('accountants.steps_title') ?></h2>
                </div>
                <ol class="aff-step-list">
                    <li class="aff-step">
                        <h3><?= t('accountants.step1_title') ?></h3>
                        <p><?= t('accountants.step1_text') ?></p>
                    </li>
                    <li class="aff-step">
                        <h3><?= t('accountants.step2_title') ?></h3>
                        <p><?= t('accountants.step2_text') ?></p>
                    </li>
                    <li class="aff-step">
                        <h3><?= t('accountants.step3_title') ?></h3>
                        <p><?= t('accountants.step3_text', ['{days}' => (int) $hold_days]) ?></p>
                    </li>
                </ol>
            </div>
        </section>

        <section class="aff-faq">
            <div class="aff-container aff-faq-inner">
                <div class="aff-section-head">
                    <h2><?= t('accountants.faq_title') ?></h2>
                </div>
                <div class="aff-faq-list">
                    <details class="aff-faq-item">
                        <summary><?= t('accountants.faq1_q') ?><?php echo svg_icon('chevron-down', 20); ?></summary>
                        <p><?= t('accountants.faq1_a') ?></p>
                    </details>
                    <details class="aff-faq-item">
                        <summary><?= t('accountants.faq2_q') ?><?php echo svg_icon('chevron-down', 20); ?></summary>
                        <p><?= t('accountants.faq2_a') ?></p>
                    </details>
                    <details class="aff-faq-item">
                        <summary><?= t('accountants.faq3_q') ?><?php echo svg_icon('chevron-down', 20); ?></summary>
                        <p><?= t('accountants.faq3_a', ['{monthly}' => $fmt($premium_monthly), '{yearly}' => $fmt($premium_yearly)]) ?><?php if ($trial_days > 0): ?> <?= t('accountants.faq3_trial', ['{offer}' => htmlspecialchars($client_offer)]) ?><?php endif; ?></p>
                    </details>
                    <details class="aff-faq-item">
                        <summary><?= t('accountants.faq4_q') ?><?php echo svg_icon('chevron-down', 20); ?></summary>
                        <p><?= t('accountants.faq4_a', ['{days}' => (int) affiliate_attribution_days()]) ?></p>
                    </details>
                    <details class="aff-faq-item">
                        <summary><?= t('accountants.faq5_q') ?><?php echo svg_icon('chevron-down', 20); ?></summary>
                        <p><?= t('accountants.faq5_a', $link($base . 'legal/affiliate-terms.php')) ?></p>
                    </details>
                </div>
            </div>
        </section>

        <section class="aff-final">
            <div class="aff-container aff-final-inner">
                <h2><?= t('accountants.final_title') ?></h2>
                <p><?= t('accountants.final_text') ?></p>
                <a href="<?= $base ?>community/affiliate/" class="aff-btn aff-btn-primary aff-btn-lg">
                    <span><?= t('accountants.apply') ?></span>
                    <?php echo svg_icon('arrow-right', 18); ?>
                </a>
                <p class="aff-final-note"><?= t('accountants.final_note', $link($base . 'affiliates/')) ?></p>
            </div>
        </section>
    </main>

    <footer class="footer">
        <?php include __DIR__ . '/../../resources/footer/footer.php'; ?>
    </footer>
</body>

</html>
