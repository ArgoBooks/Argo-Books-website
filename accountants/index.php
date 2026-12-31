<?php
require_once __DIR__ . '/../resources/icons.php';
require_once __DIR__ . '/../track_referral.php';
require_once __DIR__ . '/../config/pricing.php';
require_once __DIR__ . '/../community/affiliate/affiliate_functions.php';
require_once __DIR__ . '/../accountant_functions.php';
require_once __DIR__ . '/../partials/fonts.php';
require_once __DIR__ . '/../resources/includes/i18n.php';

// bookkeepers/ and tax-preparers/ render this page in English with their own hero, and fr/ and es/ set their language first.
$audience = $accountant_audience ?? 'accountants';
$path = $audience === 'accountants' ? 'accountants/' : $audience . '/';
if ($audience === 'accountants') {
    set_site_page('accountants/');
}
$lang = site_lang();
$base = site_base_path();
$key = $audience === 'tax-preparers' ? 'tax_preparers' : $audience;

$months = fn(int $n): string => t_raw($n === 1 ? 'accountants.month' : 'accountants.months', ['{n}' => $n]);
$offer = fn(int $days): string => t_raw($days === 30 ? 'accountants.offer_month' : ($days === 1 ? 'accountants.offer_day' : 'accountants.offer_days'), ['{days}' => $days]);

$pricing         = get_pricing_config();
$premium_monthly = (float) $pricing['premium_monthly_price'];
$premium_yearly  = (float) $pricing['premium_yearly_price'];
$rate            = affiliate_commission_rate();
$rate_pct        = t_raw('accountants.percent', ['{n}' => str_replace('.', t_raw('accountants.decimal_point'), affiliate_percent_label($rate))]);
$window_label    = $months(affiliate_commission_months());
$trial_days      = affiliate_customer_trial_days();
$client_offer    = $offer($trial_days);

$fmt = fn(float $n): string => '$' . number_format($n, ($n == floor($n)) ? 0 : 2);

$page_url = $audience === 'accountants' ? site_page_url('accountants/', $lang) : 'https://argorobots.com/' . $path;
$title    = t($key . '.title');
$meta_description = t_raw($key . '.description', ['{percent}' => $rate_pct, '{window}' => $window_label]);
$bold = ['{b}' => '<strong>', '{/b}' => '</strong>'];
$link = fn(string $href, string $name = 'link'): array => ['{' . $name . '}' => '<a href="' . htmlspecialchars($href) . '" class="link">', '{/' . $name . '}' => '</a>'];
$join_url = $base . 'accountants/join/';
$find_url = $base . 'accountants/find/';
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="author" content="Argo">

    <meta name="description" content="<?= htmlspecialchars($meta_description) ?>">
    <meta name="keywords" content="<?= t('accountants.keywords') ?>">

    <meta property="og:title" content="<?= $title ?>">
    <meta property="og:description" content="<?= htmlspecialchars($meta_description) ?>">
    <meta property="og:url" content="<?= $page_url ?>">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Argo Books">
    <meta property="og:locale" content="<?= t('meta.og_locale') ?>">

    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= $title ?>">
    <meta name="twitter:description" content="<?= htmlspecialchars($meta_description) ?>">

    <link rel="canonical" href="<?= $page_url ?>">
<?php if ($audience === 'accountants'): ?>
<?= site_alternate_links('accountants/') ?>
<?php endif; ?>

    <link rel="shortcut icon" type="image/x-icon" href="<?= $base ?>resources/images/argo-logo/argo-icon.ico">
    <title><?= $title ?></title>

    <?= argo_font_links('dashboard', '    ') ?>

    <script src="<?= $base ?>resources/scripts/main.js"></script>

    <link rel="stylesheet" href="<?= $base ?>affiliates/style.css">
    <link rel="stylesheet" href="<?= $base ?>accountants/style.css">
    <link rel="stylesheet" href="<?= $base ?>resources/styles/custom-colors.css">
    <link rel="stylesheet" href="<?= $base ?>resources/styles/link.css">
    <link rel="stylesheet" href="<?= $base ?>resources/styles/button.css">
    <link rel="stylesheet" href="<?= $base ?>resources/header/style.css">
    <link rel="stylesheet" href="<?= $base ?>resources/footer/style.css">
</head>

<body class="aff-page">
    <header>
        <?php include __DIR__ . '/../resources/header/header.php'; ?>
    </header>

    <main>
        <section class="aff-hero">
            <div class="aff-hero-grid" aria-hidden="true"></div>
            <div class="aff-hero-inner">
                <div class="aff-hero-copy">
                    <p class="acct-eyebrow"><?= t($audience === 'accountants' ? 'accountants.eyebrow' : $key . '.eyebrow') ?></p>
                    <h1 class="aff-headline"><?= t($key . '.hero_title') ?></h1>
                    <p class="aff-lede">
                        <?= t($key . '.hero_lede', $bold + ['{percent}' => htmlspecialchars($rate_pct), '{window}' => htmlspecialchars($window_label)]) ?>
                    </p>
                    <div class="aff-hero-actions">
                        <a href="<?= $join_url ?>" class="aff-btn aff-btn-primary">
                            <span><?= t('accountants.join') ?></span>
                            <?= svg_icon('arrow-right', 18) ?>
                        </a>
                        <a href="<?= $find_url ?>" class="aff-btn aff-btn-ghost"><?= t('accountants.find') ?></a>
                    </div>
                    <ul class="aff-trust">
                        <li><?= svg_icon('circle-check', 16) ?> <?= t('accountants.trust_free') ?></li>
                        <li><?= svg_icon('circle-check', 16) ?> <?= t('accountants.trust_computers') ?></li>
                        <li><?= svg_icon('circle-check', 16) ?> <?= t('accountants.trust_checked') ?></li>
                    </ul>
                </div>

                <div class="aff-calc">
                    <div class="aff-calc-head">
                        <span class="aff-calc-title"><?= t('accountants.licence_title') ?></span>
                    </div>
                    <ul class="aff-handover-list">
                        <li><?= svg_icon('users', 20) ?><span><?= t('accountants.licence_mode', $bold) ?></span></li>
                        <li><?= svg_icon('document', 20) ?><span><?= t('accountants.licence_copy', $bold) ?></span></li>
                        <li><?= svg_icon('key', 20) ?><span><?= t('accountants.licence_premium', $bold) ?></span></li>
                        <li><?= svg_icon('monitor', 20) ?><span><?= t('accountants.licence_computers', $bold) ?></span></li>
                    </ul>
                    <p class="aff-calc-fine">
                        <?= t('accountants.licence_note') ?> <a href="<?= $base ?>documentation/pages/features/send-to-accountant.php" class="link"><?= t('accountants.licence_link') ?></a>
                    </p>
                </div>
            </div>
        </section>

        <section class="aff-steps">
            <div class="aff-container">
                <div class="aff-section-head">
                    <h2><?= t('accountants.copy_title') ?></h2>
                </div>
                <ol class="aff-step-list">
                    <li class="aff-step">
                        <h3><?= t('accountants.copy1_title') ?></h3>
                        <p><?= t('accountants.copy1_text') ?></p>
                    </li>
                    <li class="aff-step">
                        <h3><?= t('accountants.copy2_title') ?></h3>
                        <p><?= t('accountants.copy2_text') ?></p>
                    </li>
                    <li class="aff-step">
                        <h3><?= t('accountants.copy3_title') ?></h3>
                        <p><?= t('accountants.copy3_text') ?></p>
                    </li>
                </ol>
            </div>
        </section>

        <section class="aff-why">
            <div class="aff-container">
                <div class="aff-section-head">
                    <h2><?= t('accountants.reward_title') ?></h2>
                    <p class="acct-section-lede"><?= t('accountants.reward_lede') ?></p>
                </div>
                <div class="acct-reward-grid">
                    <div class="aff-card acct-reward-card">
                        <span class="acct-card-label"><?= t('accountants.reward_pay_label') ?></span>
                        <span class="aff-card-figure"><?= htmlspecialchars($rate_pct) ?></span>
                        <h3><?= t('accountants.reward_pay_title', ['{percent}' => htmlspecialchars($rate_pct), '{window}' => htmlspecialchars($window_label)]) ?></h3>
                        <p><?= t('accountants.reward_pay_text', ['{month}' => $fmt($premium_monthly * $rate), '{year}' => $fmt($premium_yearly * $rate), '{days}' => (int) affiliate_hold_days()]) ?><?php if ($trial_days > 0): ?> <?= t('accountants.reward_pay_trial', ['{offer}' => htmlspecialchars($client_offer)]) ?><?php endif; ?></p>
                    </div>
                    <div class="aff-card acct-reward-card">
                        <span class="acct-card-label"><?= t('accountants.reward_give_label') ?></span>
                        <span class="aff-card-figure">&frac12;</span>
                        <h3><?= t('accountants.reward_give_title') ?></h3>
                        <p><?= t('accountants.reward_give_text') ?></p>
                    </div>
                </div>
            </div>
        </section>

        <section class="aff-audience">
            <div class="aff-container">
                <div class="aff-section-head">
                    <h2><?= t('accountants.levels_title') ?></h2>
                    <p class="acct-section-lede"><?= t('accountants.levels_lede') ?></p>
                </div>
                <div class="acct-level-grid">
                    <div class="aff-card acct-level-card">
                        <span class="acct-level-badge acct-level-verified"><?= svg_icon('circle-check', 16) ?> <?= t('accountants.level_verified_title') ?></span>
                        <p><?= t('accountants.level_verified_text') ?></p>
                    </div>
                    <div class="aff-card acct-level-card">
                        <span class="acct-level-badge acct-level-silver"><?= t('accountants.level_silver_title') ?></span>
                        <p><?= t('accountants.level_silver_text', ['{n}' => ACCOUNTANT_SILVER_CLIENTS]) ?></p>
                    </div>
                    <div class="aff-card acct-level-card">
                        <span class="acct-level-badge acct-level-gold"><?= t('accountants.level_gold_title') ?></span>
                        <p><?= t('accountants.level_gold_text', ['{n}' => ACCOUNTANT_GOLD_CLIENTS]) ?></p>
                    </div>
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
                        <span class="aff-card-icon"><?= svg_icon('receipt-scan', 26) ?></span>
                        <h3><?= t('accountants.why1_title') ?></h3>
                        <p><?= t('accountants.why1_text') ?></p>
                    </div>
                    <div class="aff-card">
                        <span class="aff-card-icon"><?= svg_icon('bank', 26) ?></span>
                        <h3><?= t('accountants.why2_title') ?></h3>
                        <p><?= t('accountants.why2_text') ?></p>
                    </div>
                    <div class="aff-card">
                        <span class="aff-card-icon"><?= svg_icon('document-upload', 26) ?></span>
                        <h3><?= t('accountants.why3_title') ?></h3>
                        <p><?= t('accountants.why3_text') ?></p>
                    </div>
                    <div class="aff-card">
                        <span class="aff-card-icon"><?= svg_icon('user-focused', 26) ?></span>
                        <h3><?= t('accountants.why4_title') ?></h3>
                        <p><?= t('accountants.why4_text') ?></p>
                    </div>
                    <div class="aff-card">
                        <span class="aff-card-icon"><?= svg_icon('monitor', 26) ?></span>
                        <h3><?= t('accountants.why5_title') ?></h3>
                        <p><?= t('accountants.why5_text') ?></p>
                    </div>
                    <div class="aff-card">
                        <span class="aff-card-icon"><?= svg_icon('circle-check', 26) ?></span>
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
                        <p><?= t('accountants.step3_text') ?></p>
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
                    <?php foreach ([1, 2, 3, 4, 5, 6] as $n): ?>
                    <details class="aff-faq-item">
                        <summary><?= t("accountants.faq{$n}_q") ?><?= svg_icon('chevron-down', 20) ?></summary>
                        <?php if ($n === 3): ?>
                        <p><?= t('accountants.faq3_a', ['{monthly}' => $fmt($premium_monthly), '{yearly}' => $fmt($premium_yearly)]) ?><?php if ($trial_days > 0): ?> <?= t('accountants.faq3_trial', ['{offer}' => htmlspecialchars($client_offer)]) ?><?php endif; ?></p>
                        <?php elseif ($n === 5): ?>
                        <p><?= t('accountants.faq5_a', $link($base . 'legal/accountant-terms.php')) ?></p>
                        <?php else: ?>
                        <p><?= t("accountants.faq{$n}_a") ?></p>
                        <?php endif; ?>
                    </details>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <section class="aff-final">
            <div class="aff-container aff-final-inner">
                <h2><?= t('accountants.final_title') ?></h2>
                <p><?= t('accountants.final_text') ?></p>
                <a href="<?= $join_url ?>" class="aff-btn aff-btn-primary aff-btn-lg">
                    <span><?= t('accountants.join') ?></span>
                    <?= svg_icon('arrow-right', 18) ?>
                </a>
                <p class="aff-final-note"><?= $audience === 'accountants'
                    ? t('accountants.final_note', $link($base . 'bookkeepers/', 'bookkeepers') + $link($base . 'tax-preparers/', 'tax') + $link($base . 'affiliates/'))
                    : t($key . '.final_note', $link($base . 'accountants/', 'accountants') + $link($base . 'bookkeepers/', 'bookkeepers') + $link($base . 'tax-preparers/', 'tax')) ?></p>
            </div>
        </section>
    </main>

    <footer class="footer">
        <?php include __DIR__ . '/../resources/footer/footer.php'; ?>
    </footer>
</body>

</html>
