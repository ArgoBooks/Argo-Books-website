<?php
session_start();
require_once __DIR__ . '/community/users/user_functions.php';
require_once __DIR__ . '/track_referral.php';
require_once __DIR__ . '/statistics.php';
require_once __DIR__ . '/resources/icons.php';
require_once __DIR__ . '/partials/feature-demo.php';
require_once __DIR__ . '/partials/award-badge.php';
require_once __DIR__ . '/partials/fonts.php';
require_once __DIR__ . '/resources/includes/i18n.php';
require_once __DIR__ . '/shared/home-hero.php';

track_page_view($_SERVER['REQUEST_URI']);

// Check for remember me cookie and auto-login user if valid
if (!isset($_SESSION['user_id']) && isset($_COOKIE['remember_me'])) {
    check_remember_me();
}

// Pull the current app version + release date from the Sparkle update feed so the homepage JSON-LD stays in sync with releases.
$current_version = '2.0.7';
$current_release_date = '2026-01-01';
$update_xml = @simplexml_load_file(__DIR__ . '/avalonia-update.xml');
if ($update_xml !== false && isset($update_xml->channel->item[0])) {
    $item = $update_xml->channel->item[0];
    $sparkle_version = (string) $item->children('sparkle', true)->version;
    if ($sparkle_version !== '') {
        $current_version = $sparkle_version;
    }
    $parsed_pub_date = strtotime((string) $item->pubDate);
    if ($parsed_pub_date !== false) {
        $current_release_date = date('Y-m-d', $parsed_pub_date);
    }
}
// Releases since the move to Velopack are recorded here, and the appcast above stays at the bridge release.
$velopack_release = json_decode((string) @file_get_contents(__DIR__ . '/resources/updates/release.json'), true);
if (is_array($velopack_release) && is_string($velopack_release['version'] ?? null)
    && version_compare($velopack_release['version'], $current_version) > 0) {
    $current_version = $velopack_release['version'];
    if (is_string($velopack_release['date'] ?? null)) {
        $current_release_date = $velopack_release['date'];
    }
}

// The translated home pages in es/, fr/ and the other language folders set their language and then render this page.
$lang = site_lang();
$base = site_base_path();
$hero = home_hero(visitor_country(), $lang);
$hero_lang = $hero['language'] !== $lang ? ' lang="' . htmlspecialchars($hero['language']) . '"' : '';

// The English page offers the browser's own language when it has a page of its own, until the visitor closes the offer.
header('Vary: Accept-Language');
$lang_bar = $lang === 'en' && !isset($_COOKIE['lang_bar_dismissed'])
    ? preferred_site_lang($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '')
    : null;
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
        content="<?= t('meta.description') ?>">
    <meta name="keywords"
        content="<?= t('meta.keywords') ?>">

    <!-- Open Graph Meta Tags -->
    <meta property="og:title" content="<?= t('meta.title') ?>">
    <meta property="og:description"
        content="<?= t('meta.share_description') ?>">
    <meta property="og:url" content="<?= site_home_url($lang) ?>">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Argo Books">
    <meta property="og:locale" content="<?= t('meta.og_locale') ?>">

    <!-- Twitter Meta Tags -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= t('meta.title') ?>">
    <meta name="twitter:description"
        content="<?= t('meta.share_description') ?>">
    <meta property="og:image" content="https://argorobots.com/resources/images/og/og-home.png">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="twitter:image" content="https://argorobots.com/resources/images/og/og-home.png">

    <!-- Additional SEO Meta Tags -->
    <meta name="geo.region" content="CA-SK">
    <meta name="geo.placename" content="Canada">
    <meta name="geo.position" content="52.1579;-106.6702">
    <meta name="ICBM" content="52.1579, -106.6702">

     <!-- Canonical URL -->
    <link rel="canonical" href="<?= site_home_url($lang) ?>">
<?php foreach (array_keys(site_languages()) as $alternate_lang): ?>
    <link rel="alternate" hreflang="<?= $alternate_lang ?>" href="<?= site_home_url($alternate_lang) ?>">
<?php endforeach; ?>
    <link rel="alternate" hreflang="x-default" href="<?= site_home_url('en') ?>">

    <!-- Preconnect hints -->
    <link rel="preconnect" href="https://www.googletagmanager.com">
    <link rel="dns-prefetch" href="https://www.googletagmanager.com">

    <script type="application/ld+json">
        {
            "@context": "https://schema.org",
            "@type": "SoftwareApplication",
            "name": "Argo Books",
            "description": <?= json_encode(t_raw('meta.schema_description'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>,
            "url": "https://argorobots.com/",
            "applicationCategory": "BusinessApplication",
            "operatingSystem": "Windows, macOS, Linux",
            "sameAs": [
                "https://apps.microsoft.com/detail/xpdmdvrxj0xs0m",
                "https://github.com/ArgoBooks/Argo-Books-Avalonia"
            ],
            "offers": {
                "@type": "Offer",
                "price": "0",
                "priceCurrency": "CAD",
                "availability": "https://schema.org/InStock"
            },
            "publisher": {
                "@type": "Organization",
                "name": "Argo Books",
                "url": "https://argorobots.com/",
                "logo": "https://argorobots.com/resources/images/argo-logo/argo-books-icon-transparent.png",
                "sameAs": ["https://github.com/ArgoBooks"],
                "address": {
                    "@type": "PostalAddress",
                    "addressLocality": "Saskatoon",
                    "addressRegion": "SK",
                    "addressCountry": "CA"
                }
            },
            "downloadUrl": "https://argorobots.com/downloads",
            "softwareVersion": <?php echo json_encode($current_version); ?>,
            "datePublished": "2025-05-01",
            "dateModified": <?php echo json_encode($current_release_date); ?>
        }
    </script>
    <script type="application/ld+json">
        {
            "@context": "https://schema.org",
            "@type": "WebSite",
            "name": "Argo Books",
            "alternateName": ["ArgoBooks", "Argo Books Accounting"],
            "url": "https://argorobots.com/"
        }
    </script>

    <link rel="shortcut icon" type="image/x-icon" href="<?= $base ?>resources/images/argo-logo/argo-icon.ico">
    <title><?= t('meta.title') ?></title>

    <script defer src="<?= $base ?>resources/scripts/main.js"></script>
    <script defer src="<?= $base ?>resources/scripts/reveal.js"></script>

    <?= argo_font_links('default', '    ') ?>
    <link rel="stylesheet" href="<?= $base ?>resources/styles/home.css?v=<?= @filemtime(__DIR__ . '/resources/styles/home.css') ?>">
    <link rel="stylesheet" href="<?= $base ?>resources/styles/award-badge.css">
    <link rel="stylesheet" href="<?= $base ?>resources/styles/custom-colors.css">
    <link rel="stylesheet" href="<?= $base ?>resources/styles/button.css">
    <link rel="stylesheet" href="<?= $base ?>resources/styles/pricing-cards.css">
    <link rel="stylesheet" href="<?= $base ?>resources/header/style.css">
    <link rel="stylesheet" href="<?= $base ?>resources/footer/style.css">
</head>

<body>
<?php if ($lang_bar !== null): ?>
    <div class="lang-bar" id="langBar" lang="<?= $lang_bar ?>">
        <span><?= htmlspecialchars(t_in($lang_bar, 'langbar.text')) ?></span>
        <a class="lang-bar-link" href="<?= $base . site_home_path($lang_bar) ?>" hreflang="<?= $lang_bar ?>"><?= htmlspecialchars(t_in($lang_bar, 'langbar.link')) ?></a>
        <button type="button" class="lang-bar-close" aria-label="<?= htmlspecialchars(t_in($lang_bar, 'langbar.close')) ?>">&times;</button>
    </div>
    <script>
    (function () {
        const bar = document.getElementById('langBar');
        function forget() {
            document.cookie = 'lang_bar_dismissed=1; max-age=31536000; path=/; SameSite=Lax';
        }
        bar.querySelector('.lang-bar-link').addEventListener('click', forget);
        bar.querySelector('.lang-bar-close').addEventListener('click', function () {
            forget();
            bar.remove();
        });
    })();
    </script>
<?php endif; ?>
    <header>
        <?php include __DIR__ . '/resources/header/header.php'; ?>
    </header>
    <main>

    <!-- Hero Section -->
    <section class="hero">
        <div class="container">
            <div class="hero-content">
                <h1 class="hero-title animate-fade-in-up"<?= $hero_lang ?>>
                    <span class="hero-app-title hero-title-line">Argo Books</span>
                    <?php foreach ($hero['lines'] as $hero_line): ?>
                    <span class="hero-title-line"><?= htmlspecialchars($hero_line) ?></span>
                    <?php endforeach; ?>
                </h1>
                <p class="hero-subtitle animate-fade-in-up delay-1"<?= $hero_lang ?>><?= htmlspecialchars($hero['subtitle']) ?></p>
                <div class="hero-cta animate-fade-in-up delay-2">
                    <a href="<?= $base . site_page_path('downloads') ?>" class="btn btn-primary btn-lg">
                        <span><?= t('hero.cta') ?></span>
                        <?= svg_icon('arrow-right', 20) ?>
                    </a>
                    <a href="<?= $base . site_page_path('pricing') ?>" class="hero-textlink"><?= t('hero.see_pricing') ?></a>
                </div>
                <p class="hero-facts animate-fade-in-up delay-2"><?= t('hero.facts') ?></p>
                <?= argo_award_badge('animate-fade-in-up delay-2') ?>
            </div>
            <div class="hero-visual animate-fade-in-up delay-2">
                <div class="hero-device">
                    <div class="device-frame">
                        <img src="<?= $base ?>resources/images/dashboard.webp"
                             srcset="<?= $base ?>resources/images/dashboard-800.webp 800w, <?= $base ?>resources/images/dashboard-1200.webp 1200w, <?= $base ?>resources/images/dashboard-1600.webp 1600w, <?= $base ?>resources/images/dashboard.webp 2400w"
                             sizes="(max-width: 768px) 90vw, (max-width: 1200px) 760px, 860px"
                             alt="<?= t('hero.screenshot_alt') ?>" class="device-screen" width="2400" height="1528" fetchpriority="high">
                        <button class="hero-play-btn" id="heroPlayBtn" aria-label="<?= t('hero.play') ?>">
                            <?= svg_icon('play-filled', 28) ?>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Features Tabbed Section -->
    <section id="features" class="features-section">
        <div class="container">
            <div class="section-header animate-on-scroll">
                <h2 class="section-title"><?= t('features.title') ?></h2>
                <p class="section-description"><?= t('features.description') ?></p>
            </div>

            <div class="features-tabs">
                <div class="features-tabs-nav animate-on-scroll">
                    <button class="tab-btn active" data-tab="ai-receipts">
                        <div class="tab-icon">
                            <?= svg_icon('receipt-scan-detail', 24) ?>
                        </div>
                        <div class="tab-text">
                            <span class="tab-title"><?= t('feature.receipt_scanning') ?></span>
                            <span class="tab-subtitle"><?= t('tab.receipts') ?></span>
                        </div>
                    </button>
                    <button class="tab-btn" data-tab="invoices">
                        <div class="tab-icon">
                            <?= svg_icon('document', 24) ?>
                        </div>
                        <div class="tab-text">
                            <span class="tab-title"><?= t('feature.invoicing') ?></span>
                            <span class="tab-subtitle"><?= t('tab.invoices') ?></span>
                        </div>
                    </button>
                    <button class="tab-btn" data-tab="expenses">
                        <div class="tab-icon">
                            <?= svg_icon('dollar', 24) ?>
                        </div>
                        <div class="tab-text">
                            <span class="tab-title"><?= t('feature.expense_revenue') ?></span>
                            <span class="tab-subtitle"><?= t('tab.expenses') ?></span>
                        </div>
                    </button>
                    <button class="tab-btn" data-tab="customers">
                        <div class="tab-icon">
                            <?= svg_icon('users', 24) ?>
                        </div>
                        <div class="tab-text">
                            <span class="tab-title"><?= t('feature.customers') ?></span>
                            <span class="tab-subtitle"><?= t('tab.customers') ?></span>
                        </div>
                    </button>
                    <button class="tab-btn" data-tab="predictive">
                        <div class="tab-icon">
                            <?= svg_icon('analytics', 24) ?>
                        </div>
                        <div class="tab-text">
                            <span class="tab-title"><?= t('feature.predictive') ?></span>
                            <span class="tab-subtitle"><?= t('tab.predictive') ?></span>
                        </div>
                    </button>
                    <button class="tab-btn" data-tab="inventory">
                        <div class="tab-icon">
                            <?= svg_icon('package', 24) ?>
                        </div>
                        <div class="tab-text">
                            <span class="tab-title"><?= t('feature.inventory') ?></span>
                            <span class="tab-subtitle"><?= t('tab.inventory') ?></span>
                        </div>
                    </button>
                    <button class="tab-btn" data-tab="rental">
                        <div class="tab-icon">
                            <?= svg_icon('calendar', 24) ?>
                        </div>
                        <div class="tab-text">
                            <span class="tab-title"><?= t('feature.rental') ?></span>
                            <span class="tab-subtitle"><?= t('tab.rental') ?></span>
                        </div>
                    </button>
                </div>

                <div class="features-tabs-content">
                    <!-- AI Receipt Scanning -->
                    <?php
                    // Panel markup comes from partials/feature-demo.php, the same source the
                    // comparison pages and the feature-page heroes render.
                    foreach (argo_feature_demo_keys() as $ftIndex => $ftKey): ?>
                        <div class="tab-content<?= $ftIndex === 0 ? ' active' : '' ?>" id="tab-<?= $ftKey ?>">
                            <?= argo_feature_demo($ftKey) ?>
                        </div>
                    <?php endforeach; ?>

                </div>
            </div>
        </div>
    </section>

    <!-- Import / Switching Section -->
    <section class="ai-import-section">
        <div class="container">
            <div class="ai-import-header animate-on-scroll">
                <h2 class="section-title"><?= t('import.title') ?></h2>
                <p class="section-description"><?= t('import.description') ?></p>
            </div>

            <div class="imp-demo animate-on-scroll" id="aiImportDemo">
                <div class="imp-sheet">
                    <div class="imp-sheet-head">
                        <span class="imp-file"><?= svg_icon('table', 16) ?> <?= t('import.file') ?></span>
                        <span class="imp-pill" id="impPill"><?= svg_icon('check', 12) ?> <?= t('import.mapped') ?></span>
                    </div>
                    <div class="imp-table">
                        <div class="imp-row imp-row-head">
                            <div class="imp-col" data-c="0"><span class="imp-raw"><?= t('import.raw_supplier') ?></span><span class="imp-clean"><?= t('import.supplier') ?><i class="imp-tag"><?= t('import.tag_text') ?></i></span></div>
                            <div class="imp-col" data-c="1"><span class="imp-raw"><?= t('import.raw_owed') ?></span><span class="imp-clean"><?= t('import.balance_due') ?><i class="imp-tag"><?= t('import.tag_currency') ?></i></span></div>
                            <div class="imp-col" data-c="2"><span class="imp-raw"><?= t('import.raw_pay_by') ?></span><span class="imp-clean"><?= t('import.due_date') ?><i class="imp-tag"><?= t('import.tag_date') ?></i></span></div>
                            <div class="imp-col" data-c="3"><span class="imp-raw"><?= t('import.raw_memo') ?></span><span class="imp-clean"><?= t('import.reference') ?><i class="imp-tag"><?= t('import.tag_id') ?></i></span></div>
                        </div>
                        <div class="imp-row">
                            <span>Acme Supply Co</span>
                            <span class="imp-cell" data-c="1"><span class="imp-raw">4280</span><span class="imp-clean">$4,280.00</span></span>
                            <span class="imp-cell" data-c="2"><span class="imp-raw">12/15/2025</span><span class="imp-clean"><?= t('import.date1') ?></span></span>
                            <span>INV-3847</span>
                        </div>
                        <div class="imp-row">
                            <span>TechFlow LLC</span>
                            <span class="imp-cell" data-c="1"><span class="imp-raw">950.5</span><span class="imp-clean">$950.50</span></span>
                            <span class="imp-cell" data-c="2"><span class="imp-raw">01/02/2026</span><span class="imp-clean"><?= t('import.date2') ?></span></span>
                            <span>PO-9912</span>
                        </div>
                        <div class="imp-row imp-row-faded">
                            <span>NovaCorp Int'l</span>
                            <span class="imp-cell" data-c="1"><span class="imp-raw">12100</span><span class="imp-clean">$12,100.00</span></span>
                            <span class="imp-cell" data-c="2"><span class="imp-raw">11/30/2025</span><span class="imp-clean"><?= t('import.date3') ?></span></span>
                            <span><?= t('import.contract') ?></span>
                        </div>
                    </div>
                    <div class="imp-foot">
                        <span class="imp-rows"><?= t('import.more_rows') ?></span>
                        <span class="imp-done" id="impDone"><?= svg_icon('check', 14) ?> <?= t('import.ready') ?></span>
                    </div>
                </div>
            </div>

            <!-- Capability strip -->
            <div class="ai-import-points animate-on-scroll">
                <div class="ai-point">
                    <strong><?= t('import.point1_title') ?></strong>
                    <span><?= t('import.point1') ?></span>
                </div>
                <div class="ai-point">
                    <strong><?= t('import.point2_title') ?></strong>
                    <span><?= t('import.point2') ?></span>
                </div>
                <div class="ai-point">
                    <strong><?= t('import.point3_title') ?></strong>
                    <span><?= t('import.point3') ?></span>
                </div>
            </div>
        </div>
    </section>

    <!-- Tax-Ready / Reports Section -->
    <section class="tax-ready-section">
        <div class="container">
            <div class="section-header animate-on-scroll">
                <h2 class="section-title"><?= t('tax.title') ?></h2>
                <p class="section-description"><?= t('tax.description') ?></p>
            </div>

            <div class="tax-ready-grid">
                <!-- Card 1: Reports -->
                <div class="tax-ready-card animate-on-scroll">
                    <div class="tax-ready-visual">
                        <svg viewBox="0 0 320 240" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                            <!-- Back doc, tilted left: Cash Flow -->
                            <g transform="translate(28 32) rotate(-8 75 95)">
                                <rect width="150" height="190" rx="10" fill="#ffffff" stroke="#e2e8f0"/>
                                <rect width="150" height="30" rx="10" fill="#eff6ff"/>
                                <rect y="20" width="150" height="10" fill="#eff6ff"/>
                                <text x="12" y="20" font-family="-apple-system,system-ui,sans-serif" font-size="8" font-weight="700" fill="#1d4ed8" letter-spacing="0.3"><?= t('tax.cash_flow') ?></text>
                                <text x="100" y="20" font-family="-apple-system,system-ui,sans-serif" font-size="7" fill="#60a5fa"><?= t('tax.quarter') ?></text>
                                <text x="12" y="48" font-family="-apple-system,system-ui,sans-serif" font-size="6.5" fill="#94a3b8" letter-spacing="0.3"><?= t('tax.inflow') ?></text>
                                <text x="12" y="62" font-family="-apple-system,system-ui,sans-serif" font-size="11" font-weight="700" fill="#15803d">$84.2k</text>
                                <text x="80" y="48" font-family="-apple-system,system-ui,sans-serif" font-size="6.5" fill="#94a3b8" letter-spacing="0.3"><?= t('tax.outflow') ?></text>
                                <text x="80" y="62" font-family="-apple-system,system-ui,sans-serif" font-size="11" font-weight="700" fill="#dc2626">$36.0k</text>
                                <line x1="12" y1="80" x2="138" y2="80" stroke="#f1f5f9"/>
                                <line x1="12" y1="100" x2="138" y2="100" stroke="#f1f5f9"/>
                                <line x1="12" y1="120" x2="138" y2="120" stroke="#f1f5f9"/>
                                <line x1="12" y1="140" x2="138" y2="140" stroke="#f1f5f9"/>
                                <polyline points="14,128 36,118 58,122 80,104 102,108 124,90 138,96" stroke="#22c55e" stroke-width="1.8" fill="none" stroke-linecap="round" stroke-linejoin="round"/>
                                <circle cx="14" cy="128" r="1.5" fill="#22c55e"/>
                                <circle cx="58" cy="122" r="1.5" fill="#22c55e"/>
                                <circle cx="102" cy="108" r="1.5" fill="#22c55e"/>
                                <circle cx="138" cy="96" r="1.5" fill="#22c55e"/>
                                <polyline points="14,140 36,134 58,136 80,130 102,132 124,128 138,130" stroke="#fca5a5" stroke-width="1.4" fill="none" stroke-dasharray="2 2"/>
                                <text x="14" y="154" font-family="-apple-system,system-ui,sans-serif" font-size="6" fill="#94a3b8"><?= t('month.oct') ?></text>
                                <text x="80" y="154" font-family="-apple-system,system-ui,sans-serif" font-size="6" fill="#94a3b8"><?= t('month.nov') ?></text>
                                <text x="124" y="154" font-family="-apple-system,system-ui,sans-serif" font-size="6" fill="#94a3b8"><?= t('month.dec') ?></text>
                                <line x1="12" y1="166" x2="138" y2="166" stroke="#e2e8f0"/>
                                <text x="12" y="178" font-family="-apple-system,system-ui,sans-serif" font-size="7" fill="#64748b"><?= t('tax.net_change') ?></text>
                                <text x="138" y="178" font-family="-apple-system,system-ui,sans-serif" font-size="7" font-weight="700" fill="#15803d" text-anchor="end">+$48.2k</text>
                            </g>
                            <!-- Back doc, tilted right: Balance Sheet -->
                            <g transform="translate(146 32) rotate(8 75 95)">
                                <rect width="150" height="190" rx="10" fill="#ffffff" stroke="#e2e8f0"/>
                                <rect width="150" height="30" rx="10" fill="#faf5ff"/>
                                <rect y="20" width="150" height="10" fill="#faf5ff"/>
                                <text x="12" y="20" font-family="-apple-system,system-ui,sans-serif" font-size="8" font-weight="700" fill="#7c3aed" letter-spacing="0.3"><?= t('tax.balance_sheet') ?></text>
                                <text x="108" y="20" font-family="-apple-system,system-ui,sans-serif" font-size="7" fill="#a78bfa">2025</text>
                                <text x="12" y="46" font-family="-apple-system,system-ui,sans-serif" font-size="6.5" fill="#94a3b8" letter-spacing="0.3"><?= t('tax.assets') ?></text>
                                <text x="138" y="46" font-family="-apple-system,system-ui,sans-serif" font-size="6.5" fill="#94a3b8" letter-spacing="0.3" text-anchor="end"><?= t('tax.liabilities') ?></text>
                                <g font-family="-apple-system,system-ui,sans-serif" font-size="7">
                                    <text x="12" y="62" fill="#334155"><?= t('tax.cash') ?></text>
                                    <text x="76" y="62" text-anchor="end" font-weight="600" fill="#0f172a">$24,800</text>
                                    <text x="82" y="62" fill="#334155"><?= t('tax.loans') ?></text>
                                    <text x="138" y="62" text-anchor="end" font-weight="600" fill="#0f172a">$8,400</text>
                                    <text x="12" y="78" fill="#334155"><?= t('tax.receivable') ?></text>
                                    <text x="76" y="78" text-anchor="end" font-weight="600" fill="#0f172a">$12,300</text>
                                    <text x="82" y="78" fill="#334155"><?= t('tax.cards') ?></text>
                                    <text x="138" y="78" text-anchor="end" font-weight="600" fill="#0f172a">$3,210</text>
                                    <text x="12" y="94" fill="#334155"><?= t('tax.inventory') ?></text>
                                    <text x="76" y="94" text-anchor="end" font-weight="600" fill="#0f172a">$18,500</text>
                                    <text x="82" y="94" fill="#334155"><?= t('tax.tax_owed') ?></text>
                                    <text x="138" y="94" text-anchor="end" font-weight="600" fill="#0f172a">$4,120</text>
                                    <text x="12" y="110" fill="#334155"><?= t('tax.equipment') ?></text>
                                    <text x="76" y="110" text-anchor="end" font-weight="600" fill="#0f172a">$9,200</text>
                                    <text x="82" y="110" fill="#334155"><?= t('tax.vendors') ?></text>
                                    <text x="138" y="110" text-anchor="end" font-weight="600" fill="#0f172a">$2,800</text>
                                </g>
                                <line x1="12" y1="120" x2="138" y2="120" stroke="#e2e8f0"/>
                                <text x="12" y="134" font-family="-apple-system,system-ui,sans-serif" font-size="7.5" font-weight="700" fill="#0f172a"><?= t('tax.total') ?></text>
                                <text x="76" y="134" font-family="-apple-system,system-ui,sans-serif" font-size="7.5" font-weight="700" fill="#7c3aed" text-anchor="end">$64,800</text>
                                <text x="138" y="134" font-family="-apple-system,system-ui,sans-serif" font-size="7.5" font-weight="700" fill="#7c3aed" text-anchor="end">$18,530</text>
                                <text x="12" y="152" font-family="-apple-system,system-ui,sans-serif" font-size="6.5" fill="#94a3b8" letter-spacing="0.3"><?= t('tax.equity_ratio') ?></text>
                                <text x="138" y="152" font-family="-apple-system,system-ui,sans-serif" font-size="7.5" font-weight="700" fill="#7c3aed" text-anchor="end">71%</text>
                                <rect x="12" y="158" width="126" height="7" rx="3.5" fill="#f3e8ff"/>
                                <rect x="12" y="158" width="89" height="7" rx="3.5" fill="#a78bfa"/>
                                <text x="12" y="178" font-family="-apple-system,system-ui,sans-serif" font-size="6.5" fill="#94a3b8"><?= t('tax.healthy') ?></text>
                            </g>
                            <!-- Front doc: Income Statement -->
                            <g transform="translate(85 18)">
                                <rect width="150" height="200" rx="12" fill="#ffffff" stroke="#cbd5e1" stroke-width="1.2"/>
                                <rect width="150" height="32" rx="12" fill="#eff6ff"/>
                                <rect y="22" width="150" height="10" fill="#eff6ff"/>
                                <text x="12" y="20" font-family="-apple-system,system-ui,sans-serif" font-size="8" font-weight="700" fill="#1d4ed8" letter-spacing="0.3"><?= t('tax.income_statement') ?></text>
                                <text x="106" y="20" font-family="-apple-system,system-ui,sans-serif" font-size="7" fill="#60a5fa"><?= t('tax.quarter') ?></text>
                                <text x="14" y="52" font-family="-apple-system,system-ui,sans-serif" font-size="7" fill="#94a3b8"><?= t('tax.net_income') ?></text>
                                <text x="14" y="76" font-family="-apple-system,system-ui,sans-serif" font-size="20" font-weight="700" fill="#0f172a">$48,210</text>
                                <rect x="100" y="62" width="38" height="16" rx="8" fill="#dbeafe"/>
                                <path d="M 106 73 l 3 -4 l 3 4 z" fill="#1d4ed8"/>
                                <text x="115" y="73" font-family="-apple-system,system-ui,sans-serif" font-size="8" font-weight="700" fill="#1d4ed8">+18%</text>
                                <line x1="14" y1="88" x2="136" y2="88" stroke="#e2e8f0"/>
                                <rect x="16" y="118" width="14" height="34" rx="2" fill="#bfdbfe"/>
                                <rect x="36" y="110" width="14" height="42" rx="2" fill="#93c5fd"/>
                                <rect x="56" y="100" width="14" height="52" rx="2" fill="#60a5fa"/>
                                <rect x="76" y="90" width="14" height="62" rx="2" fill="#3b82f6"/>
                                <rect x="96" y="80" width="14" height="72" rx="2" fill="#2563eb"/>
                                <rect x="116" y="86" width="14" height="66" rx="2" fill="#1d4ed8"/>
                                <line x1="14" y1="152" x2="136" y2="152" stroke="#e2e8f0"/>
                                <text x="22" y="160" font-family="-apple-system,system-ui,sans-serif" font-size="6" fill="#94a3b8" text-anchor="middle"><?= t('tax.initial_feb') ?></text>
                                <text x="42" y="160" font-family="-apple-system,system-ui,sans-serif" font-size="6" fill="#94a3b8" text-anchor="middle"><?= t('tax.initial_mar') ?></text>
                                <text x="62" y="160" font-family="-apple-system,system-ui,sans-serif" font-size="6" fill="#94a3b8" text-anchor="middle"><?= t('tax.initial_apr') ?></text>
                                <text x="82" y="160" font-family="-apple-system,system-ui,sans-serif" font-size="6" fill="#94a3b8" text-anchor="middle"><?= t('tax.initial_may') ?></text>
                                <text x="102" y="160" font-family="-apple-system,system-ui,sans-serif" font-size="6" fill="#94a3b8" text-anchor="middle"><?= t('tax.initial_jun') ?></text>
                                <text x="122" y="160" font-family="-apple-system,system-ui,sans-serif" font-size="6" fill="#94a3b8" text-anchor="middle"><?= t('tax.initial_jul') ?></text>
                                <text x="14" y="174" font-family="-apple-system,system-ui,sans-serif" font-size="7" fill="#64748b"><?= t('tax.revenue') ?></text>
                                <text x="136" y="174" font-family="-apple-system,system-ui,sans-serif" font-size="7" font-weight="700" fill="#0f172a" text-anchor="end">$128.4k</text>
                                <text x="14" y="186" font-family="-apple-system,system-ui,sans-serif" font-size="7" fill="#64748b"><?= t('tax.expenses') ?></text>
                                <text x="136" y="186" font-family="-apple-system,system-ui,sans-serif" font-size="7" font-weight="700" fill="#0f172a" text-anchor="end">$80.2k</text>
                            </g>
                        </svg>
                    </div>
                    <h3><?= t('tax.card1_title') ?></h3>
                    <p><?= t('tax.card1') ?></p>
                </div>

                <!-- Card 2: Dashboard -->
                <div class="tax-ready-card animate-on-scroll">
                    <div class="tax-ready-visual">
                        <svg viewBox="0 0 320 240" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                            <defs>
                                <linearGradient id="dashAreaGrad" x1="0" y1="0" x2="0" y2="1">
                                    <stop offset="0%" stop-color="#3b82f6" stop-opacity="0.45"/>
                                    <stop offset="100%" stop-color="#3b82f6" stop-opacity="0"/>
                                </linearGradient>
                                <linearGradient id="dashAreaGrad2" x1="0" y1="0" x2="0" y2="1">
                                    <stop offset="0%" stop-color="#a78bfa" stop-opacity="0.28"/>
                                    <stop offset="100%" stop-color="#a78bfa" stop-opacity="0"/>
                                </linearGradient>
                            </defs>
                            <!-- Window -->
                            <rect x="12" y="14" width="296" height="212" rx="14" fill="#ffffff" stroke="#e2e8f0"/>
                            <!-- Title bar -->
                            <rect x="12" y="14" width="296" height="28" rx="14" fill="#f8fafc"/>
                            <rect x="12" y="30" width="296" height="12" fill="#f8fafc"/>
                            <line x1="12" y1="42" x2="308" y2="42" stroke="#e2e8f0"/>
                            <circle cx="26" cy="28" r="3" fill="#cbd5e1"/>
                            <circle cx="36" cy="28" r="3" fill="#cbd5e1"/>
                            <circle cx="46" cy="28" r="3" fill="#cbd5e1"/>
                            <text x="160" y="32" font-family="-apple-system,system-ui,sans-serif" font-size="8" font-weight="600" fill="#64748b" text-anchor="middle"><?= t('tax.window_title') ?></text>
                            <!-- Sidebar -->
                            <rect x="12" y="42" width="42" height="184" fill="#fbfbfd"/>
                            <line x1="54" y1="42" x2="54" y2="226" stroke="#f1f5f9"/>
                            <!-- Sidebar nav: active -->
                            <rect x="22" y="56" width="22" height="22" rx="6" fill="#eff6ff"/>
                            <rect x="28" y="64" width="10" height="2" rx="1" fill="#1d4ed8"/>
                            <rect x="28" y="68" width="10" height="2" rx="1" fill="#1d4ed8"/>
                            <rect x="28" y="72" width="6" height="2" rx="1" fill="#1d4ed8"/>
                            <!-- Sidebar nav: chart -->
                            <rect x="27" y="98" width="3" height="6" rx="1" fill="#94a3b8"/>
                            <rect x="32" y="94" width="3" height="10" rx="1" fill="#94a3b8"/>
                            <rect x="37" y="90" width="3" height="14" rx="1" fill="#94a3b8"/>
                            <!-- Sidebar nav: clock -->
                            <circle cx="33" cy="123" r="6" stroke="#94a3b8" stroke-width="1.4" fill="none"/>
                            <line x1="33" y1="119" x2="33" y2="123" stroke="#94a3b8" stroke-width="1.4"/>
                            <line x1="33" y1="123" x2="36" y2="125" stroke="#94a3b8" stroke-width="1.4"/>
                            <!-- Sidebar nav: trending -->
                            <path d="M 27 154 l 6 -6 l 4 4 l 5 -6" stroke="#94a3b8" stroke-width="1.4" fill="none" stroke-linecap="round" stroke-linejoin="round"/>
                            <!-- Sidebar nav: profile -->
                            <circle cx="33" cy="178" r="3" fill="#94a3b8"/>
                            <path d="M 27 188 q 6 -7 12 0" stroke="#94a3b8" stroke-width="1.4" fill="none"/>
                            <!-- Header -->
                            <text x="64" y="62" font-family="-apple-system,system-ui,sans-serif" font-size="11" font-weight="700" fill="#0f172a"><?= t('tax.welcome') ?></text>
                            <text x="64" y="74" font-family="-apple-system,system-ui,sans-serif" font-size="7.5" fill="#94a3b8"><?= t('tax.update') ?></text>
                            <rect x="252" y="60" width="46" height="14" rx="7" fill="#f1f5f9"/>
                            <text x="275" y="70" font-family="-apple-system,system-ui,sans-serif" font-size="7" font-weight="600" fill="#475569" text-anchor="middle"><?= t('tax.period') ?></text>
                            <!-- KPI tile: revenue -->
                            <rect x="64" y="90" width="74" height="34" rx="8" fill="#eff6ff" stroke="#dbeafe"/>
                            <text x="71" y="102" font-family="-apple-system,system-ui,sans-serif" font-size="6" fill="#60a5fa" letter-spacing="0.3"><?= t('tax.kpi_revenue') ?></text>
                            <text x="71" y="117" font-family="-apple-system,system-ui,sans-serif" font-size="11" font-weight="700" fill="#1d4ed8">$12,840</text>
                            <!-- KPI tile: expenses -->
                            <rect x="146" y="90" width="74" height="34" rx="8" fill="#fef2f2" stroke="#fee2e2"/>
                            <text x="153" y="102" font-family="-apple-system,system-ui,sans-serif" font-size="6" fill="#fca5a5" letter-spacing="0.3"><?= t('tax.kpi_expenses') ?></text>
                            <text x="153" y="117" font-family="-apple-system,system-ui,sans-serif" font-size="11" font-weight="700" fill="#b91c1c">$4,120</text>
                            <!-- KPI tile: profit -->
                            <rect x="228" y="90" width="74" height="34" rx="8" fill="#f0fdf4" stroke="#dcfce7"/>
                            <text x="235" y="102" font-family="-apple-system,system-ui,sans-serif" font-size="6" fill="#4ade80" letter-spacing="0.3"><?= t('tax.kpi_profit') ?></text>
                            <text x="235" y="117" font-family="-apple-system,system-ui,sans-serif" font-size="11" font-weight="700" fill="#15803d">$8,720</text>
                            <!-- Main chart panel -->
                            <rect x="64" y="130" width="238" height="90" rx="9" fill="#fcfcfd" stroke="#f1f5f9"/>
                            <text x="74" y="144" font-family="-apple-system,system-ui,sans-serif" font-size="7.5" font-weight="700" fill="#0f172a"><?= t('tax.revenue_month') ?></text>
                            <circle cx="252" cy="142" r="2.5" fill="#3b82f6"/>
                            <text x="258" y="144" font-family="-apple-system,system-ui,sans-serif" font-size="6" fill="#64748b">2026</text>
                            <circle cx="278" cy="142" r="2.5" fill="#a78bfa"/>
                            <text x="284" y="144" font-family="-apple-system,system-ui,sans-serif" font-size="6" fill="#64748b">2025</text>
                            <line x1="80" y1="174" x2="296" y2="174" stroke="#f1f5f9"/>
                            <line x1="80" y1="190" x2="296" y2="190" stroke="#f1f5f9"/>
                            <line x1="80" y1="206" x2="296" y2="206" stroke="#f1f5f9"/>
                            <text x="76" y="176" font-family="-apple-system,system-ui,sans-serif" font-size="6" fill="#94a3b8" text-anchor="end">15k</text>
                            <text x="76" y="192" font-family="-apple-system,system-ui,sans-serif" font-size="6" fill="#94a3b8" text-anchor="end">10k</text>
                            <text x="76" y="208" font-family="-apple-system,system-ui,sans-serif" font-size="6" fill="#94a3b8" text-anchor="end">5k</text>
                            <!-- Previous year line -->
                            <path d="M 84 200 L 102 196 L 120 198 L 138 192 L 156 194 L 174 188 L 192 190 L 210 184 L 228 186 L 246 180 L 264 182 L 282 178 L 296 180 L 296 210 L 84 210 Z" fill="url(#dashAreaGrad2)"/>
                            <polyline points="84,200 102,196 120,198 138,192 156,194 174,188 192,190 210,184 228,186 246,180 264,182 282,178 296,180" stroke="#a78bfa" stroke-width="1.4" fill="none" stroke-linecap="round" stroke-linejoin="round"/>
                            <!-- Current year line -->
                            <path d="M 84 198 L 102 192 L 120 194 L 138 184 L 156 186 L 174 174 L 192 178 L 210 164 L 228 168 L 246 156 L 264 160 L 282 152 L 296 156 L 296 210 L 84 210 Z" fill="url(#dashAreaGrad)"/>
                            <polyline points="84,198 102,192 120,194 138,184 156,186 174,174 192,178 210,164 228,168 246,156 264,160 282,152 296,156" stroke="#3b82f6" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"/>
                            <!-- X axis -->
                            <text x="84" y="220" font-family="-apple-system,system-ui,sans-serif" font-size="6" fill="#94a3b8"><?= t('tax.mon') ?></text>
                            <text x="138" y="220" font-family="-apple-system,system-ui,sans-serif" font-size="6" fill="#94a3b8"><?= t('tax.wed') ?></text>
                            <text x="192" y="220" font-family="-apple-system,system-ui,sans-serif" font-size="6" fill="#94a3b8"><?= t('tax.fri') ?></text>
                            <text x="246" y="220" font-family="-apple-system,system-ui,sans-serif" font-size="6" fill="#94a3b8"><?= t('tax.sun') ?></text>
                        </svg>
                    </div>
                    <h3><?= t('tax.card2_title') ?></h3>
                    <p><?= t('tax.card2') ?></p>
                </div>

                <!-- Card 3: Audit-ready -->
                <div class="tax-ready-card animate-on-scroll">
                    <div class="tax-ready-visual">
                        <svg viewBox="0 0 320 240" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                            <!-- Container -->
                            <rect x="14" y="14" width="292" height="212" rx="12" fill="#ffffff" stroke="#e2e8f0"/>
                            <!-- Header -->
                            <text x="28" y="38" font-family="-apple-system,system-ui,sans-serif" font-size="11" font-weight="700" fill="#0f172a"><?= t('tax.transactions') ?></text>
                            <text x="28" y="52" font-family="-apple-system,system-ui,sans-serif" font-size="7" fill="#94a3b8"><?= t('tax.entries') ?></text>
                            <rect x="218" y="26" width="76" height="20" rx="10" fill="#dcfce7"/>
                            <path d="M 224 36 l 3 3 l 6 -6" stroke="#15803d" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" fill="none"/>
                            <text x="242" y="39" font-family="-apple-system,system-ui,sans-serif" font-size="8" font-weight="700" fill="#15803d"><?= t('tax.all_matched') ?></text>
                            <!-- Column headers -->
                            <text x="28" y="74" font-family="-apple-system,system-ui,sans-serif" font-size="6.5" font-weight="700" fill="#94a3b8" letter-spacing="0.3"><?= t('tax.col_date') ?></text>
                            <text x="74" y="74" font-family="-apple-system,system-ui,sans-serif" font-size="6.5" font-weight="700" fill="#94a3b8" letter-spacing="0.3"><?= t('tax.col_description') ?></text>
                            <text x="160" y="74" font-family="-apple-system,system-ui,sans-serif" font-size="6.5" font-weight="700" fill="#94a3b8" letter-spacing="0.3"><?= t('tax.col_category') ?></text>
                            <text x="288" y="74" font-family="-apple-system,system-ui,sans-serif" font-size="6.5" font-weight="700" fill="#94a3b8" letter-spacing="0.3" text-anchor="end"><?= t('tax.col_amount') ?></text>
                            <line x1="28" y1="80" x2="292" y2="80" stroke="#e2e8f0"/>
                            <!-- Row 1: Office -->
                            <g transform="translate(0 92)">
                                <text x="28" y="2" font-family="-apple-system,system-ui,sans-serif" font-size="7" fill="#64748b"><?= t('date.apr_day', ['{day}' => '12']) ?></text>
                                <path d="M 60 -8 L 67 -8 L 70 -5 L 70 4 L 60 4 Z" fill="#ffffff" stroke="#cbd5e1"/>
                                <path d="M 67 -8 L 67 -5 L 70 -5 Z" fill="#cbd5e1"/>
                                <line x1="62" y1="-2" x2="68" y2="-2" stroke="#cbd5e1" stroke-width="0.8"/>
                                <line x1="62" y1="0" x2="68" y2="0" stroke="#cbd5e1" stroke-width="0.8"/>
                                <line x1="62" y1="2" x2="65" y2="2" stroke="#cbd5e1" stroke-width="0.8"/>
                                <text x="74" y="-1" font-family="-apple-system,system-ui,sans-serif" font-size="7.5" font-weight="700" fill="#0f172a">Bright Office Co.</text>
                                <text x="74" y="9" font-family="-apple-system,system-ui,sans-serif" font-size="6.5" fill="#94a3b8"><?= t('tax.card') ?></text>
                                <rect x="160" y="-8" width="40" height="14" rx="7" fill="#eff6ff"/>
                                <circle cx="167" cy="-1" r="2" fill="#3b82f6"/>
                                <text x="172" y="2" font-family="-apple-system,system-ui,sans-serif" font-size="7" font-weight="700" fill="#1d4ed8"><?= t('tax.cat_office') ?></text>
                                <text x="270" y="2" font-family="-apple-system,system-ui,sans-serif" font-size="8" font-weight="700" fill="#0f172a" text-anchor="end">$248.30</text>
                                <circle cx="284" cy="-1" r="6" fill="#f0fdf4"/>
                                <path d="M 281 -1 l 2 2 l 4 -4" stroke="#15803d" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" fill="none"/>
                            </g>
                            <line x1="28" y1="106" x2="292" y2="106" stroke="#f1f5f9"/>
                            <!-- Row 2: Travel -->
                            <g transform="translate(0 122)">
                                <text x="28" y="2" font-family="-apple-system,system-ui,sans-serif" font-size="7" fill="#64748b"><?= t('date.apr_day', ['{day}' => '14']) ?></text>
                                <path d="M 60 -8 L 67 -8 L 70 -5 L 70 4 L 60 4 Z" fill="#ffffff" stroke="#cbd5e1"/>
                                <path d="M 67 -8 L 67 -5 L 70 -5 Z" fill="#cbd5e1"/>
                                <line x1="62" y1="-2" x2="68" y2="-2" stroke="#cbd5e1" stroke-width="0.8"/>
                                <line x1="62" y1="0" x2="68" y2="0" stroke="#cbd5e1" stroke-width="0.8"/>
                                <line x1="62" y1="2" x2="65" y2="2" stroke="#cbd5e1" stroke-width="0.8"/>
                                <text x="74" y="-1" font-family="-apple-system,system-ui,sans-serif" font-size="7.5" font-weight="700" fill="#0f172a">Skyline Airways</text>
                                <text x="74" y="9" font-family="-apple-system,system-ui,sans-serif" font-size="6.5" fill="#94a3b8">YYZ → SFO</text>
                                <rect x="160" y="-8" width="40" height="14" rx="7" fill="#faf5ff"/>
                                <circle cx="167" cy="-1" r="2" fill="#7c3aed"/>
                                <text x="172" y="2" font-family="-apple-system,system-ui,sans-serif" font-size="7" font-weight="700" fill="#7c3aed"><?= t('tax.cat_travel') ?></text>
                                <text x="270" y="2" font-family="-apple-system,system-ui,sans-serif" font-size="8" font-weight="700" fill="#0f172a" text-anchor="end">$1,420.00</text>
                                <circle cx="284" cy="-1" r="6" fill="#f0fdf4"/>
                                <path d="M 281 -1 l 2 2 l 4 -4" stroke="#15803d" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" fill="none"/>
                            </g>
                            <line x1="28" y1="136" x2="292" y2="136" stroke="#f1f5f9"/>
                            <!-- Row 3: Meals -->
                            <g transform="translate(0 152)">
                                <text x="28" y="2" font-family="-apple-system,system-ui,sans-serif" font-size="7" fill="#64748b"><?= t('date.apr_day', ['{day}' => '18']) ?></text>
                                <path d="M 60 -8 L 67 -8 L 70 -5 L 70 4 L 60 4 Z" fill="#ffffff" stroke="#cbd5e1"/>
                                <path d="M 67 -8 L 67 -5 L 70 -5 Z" fill="#cbd5e1"/>
                                <line x1="62" y1="-2" x2="68" y2="-2" stroke="#cbd5e1" stroke-width="0.8"/>
                                <line x1="62" y1="0" x2="68" y2="0" stroke="#cbd5e1" stroke-width="0.8"/>
                                <line x1="62" y1="2" x2="65" y2="2" stroke="#cbd5e1" stroke-width="0.8"/>
                                <text x="74" y="-1" font-family="-apple-system,system-ui,sans-serif" font-size="7.5" font-weight="700" fill="#0f172a">The Corner Café</text>
                                <text x="74" y="9" font-family="-apple-system,system-ui,sans-serif" font-size="6.5" fill="#94a3b8"><?= t('tax.client_meeting') ?></text>
                                <rect x="160" y="-8" width="36" height="14" rx="7" fill="#fffbeb"/>
                                <circle cx="167" cy="-1" r="2" fill="#f59e0b"/>
                                <text x="172" y="2" font-family="-apple-system,system-ui,sans-serif" font-size="7" font-weight="700" fill="#b45309"><?= t('tax.cat_meals') ?></text>
                                <text x="270" y="2" font-family="-apple-system,system-ui,sans-serif" font-size="8" font-weight="700" fill="#0f172a" text-anchor="end">$84.50</text>
                                <circle cx="284" cy="-1" r="6" fill="#f0fdf4"/>
                                <path d="M 281 -1 l 2 2 l 4 -4" stroke="#15803d" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" fill="none"/>
                            </g>
                            <line x1="28" y1="166" x2="292" y2="166" stroke="#f1f5f9"/>
                            <!-- Row 4: Software -->
                            <g transform="translate(0 182)">
                                <text x="28" y="2" font-family="-apple-system,system-ui,sans-serif" font-size="7" fill="#64748b"><?= t('date.apr_day', ['{day}' => '22']) ?></text>
                                <path d="M 60 -8 L 67 -8 L 70 -5 L 70 4 L 60 4 Z" fill="#ffffff" stroke="#cbd5e1"/>
                                <path d="M 67 -8 L 67 -5 L 70 -5 Z" fill="#cbd5e1"/>
                                <line x1="62" y1="-2" x2="68" y2="-2" stroke="#cbd5e1" stroke-width="0.8"/>
                                <line x1="62" y1="0" x2="68" y2="0" stroke="#cbd5e1" stroke-width="0.8"/>
                                <line x1="62" y1="2" x2="65" y2="2" stroke="#cbd5e1" stroke-width="0.8"/>
                                <text x="74" y="-1" font-family="-apple-system,system-ui,sans-serif" font-size="7.5" font-weight="700" fill="#0f172a">PixelSuite Pro</text>
                                <text x="74" y="9" font-family="-apple-system,system-ui,sans-serif" font-size="6.5" fill="#94a3b8"><?= t('tax.monthly_autopay') ?></text>
                                <rect x="160" y="-8" width="50" height="14" rx="7" fill="#ecfeff"/>
                                <circle cx="167" cy="-1" r="2" fill="#06b6d4"/>
                                <text x="172" y="2" font-family="-apple-system,system-ui,sans-serif" font-size="7" font-weight="700" fill="#0369a1"><?= t('tax.cat_software') ?></text>
                                <text x="270" y="2" font-family="-apple-system,system-ui,sans-serif" font-size="8" font-weight="700" fill="#0f172a" text-anchor="end">$54.99</text>
                                <circle cx="284" cy="-1" r="6" fill="#f0fdf4"/>
                                <path d="M 281 -1 l 2 2 l 4 -4" stroke="#15803d" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" fill="none"/>
                            </g>
                            <line x1="28" y1="200" x2="292" y2="200" stroke="#f1f5f9"/>
                            <!-- Footer -->
                            <text x="28" y="216" font-family="-apple-system,system-ui,sans-serif" font-size="7" fill="#94a3b8"><?= t('tax.showing') ?></text>
                            <text x="292" y="216" font-family="-apple-system,system-ui,sans-serif" font-size="7" font-weight="600" fill="#3b82f6" text-anchor="end"><?= t('tax.next') ?></text>
                        </svg>
                    </div>
                    <h3><?= t('tax.card3_title') ?></h3>
                    <p><?= t('tax.card3') ?></p>
                </div>
            </div>
        </div>
    </section>

    <!-- Security Section -->
    <section class="security-section">
        <div class="container">
            <div class="security-layout">
                <div class="security-text animate-on-scroll">
                    <h2 class="section-title text-left"><?= t('security.title') ?></h2>
                    <p class="section-description text-left"><?= t('security.text1') ?></p>
                    <p class="section-description text-left"><?= t('security.text2') ?></p>
                </div>

                <?php
                $terminal_rows = [
                    [t_raw('security.key_supplier'), '"Acme Supply Co"'],
                    [t_raw('security.key_amount'), '"$4,280.00"'],
                    [t_raw('security.key_due_date'), '"2025-12-15"'],
                    [t_raw('security.key_reference'), '"INV-3847"'],
                ];
                // Width rather than length, because a Japanese character takes two columns in the terminal's monospace font.
                $terminal_key_width = max(array_map(fn($row) => mb_strwidth($row[0]), $terminal_rows)) + 1;
                ?>
                <div class="security-terminal-wrap animate-on-scroll">
                    <div class="security-terminal" id="securityTerminal">
                        <div class="terminal-bar">
                            <div class="terminal-dots">
                                <span></span><span></span><span></span>
                            </div>
                            <span class="terminal-title"><?= t('security.file') ?></span>
                        </div>
                        <div class="terminal-body">
                            <div class="terminal-section">
                                <div class="terminal-label"><?= t('security.your_data') ?></div>
                                <div class="terminal-plain" id="termPlain">
                                    <?php foreach ($terminal_rows as [$terminal_key, $terminal_value]): ?>
                                    <div class="terminal-row"><span class="t-key"><?= htmlspecialchars($terminal_key) ?></span> <span class="t-val"><?= htmlspecialchars($terminal_value) ?></span></div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <div class="terminal-encrypt-bar" id="termEncryptBar">
                                <div class="terminal-encrypt-icon"><?= svg_icon('lock', 14) ?></div>
                                <span id="termEncryptLabel"><?= t('security.encrypting') ?></span>
                                <div class="terminal-encrypt-progress"><div class="terminal-encrypt-fill" id="termEncryptFill"></div></div>
                            </div>
                            <div class="terminal-section">
                                <div class="terminal-label"><?= t('security.on_disk') ?></div>
                                <div class="terminal-cipher" id="termCipher">
                                    <?php foreach ($terminal_rows as [$terminal_key, $terminal_value]): ?>
                                    <div class="terminal-row cipher-row"><span class="t-cipher" data-plain="<?= htmlspecialchars($terminal_key . str_repeat(' ', $terminal_key_width - mb_strwidth($terminal_key)) . $terminal_value) ?>"></span></div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Pricing Section -->
    <section class="pricing-section">
        <div class="container">
            <div class="section-header animate-on-scroll">
                <h2 class="section-title"><?= t('pricing.title') ?></h2>
            </div>

            <?php
            $pricingCardsOptions = [
                'free_cta_url'     => $base . site_page_path('downloads'),
                'premium_cta_url'  => $base . 'pricing/premium/',
            ];
            include __DIR__ . '/partials/pricing-cards.php';
            ?>
        </div>
    </section>

    <!-- Contact Section -->
    <section class="contact-section">
        <div class="container">
            <div class="contact-block animate-on-scroll">
                <h2><?= t('contact.title') ?></h2>
                <p><?= t('contact.text', ['{link}' => '<a href="' . $base . 'contact-us/?subject=support#contact">', '{/link}' => '</a>']) ?></p>
                <p><?= t('contact.docs', ['{link}' => '<a href="' . $base . 'documentation/">', '{/link}' => '</a>']) ?></p>
            </div>
        </div>
    </section>

    </main>

    <!-- Video Modal -->
    <div class="video-modal" id="videoModal">
        <div class="video-modal-backdrop"></div>
        <div class="video-modal-content">
            <button class="video-modal-close" aria-label="<?= t('video.close') ?>">&times;</button>
            <div class="video-modal-player">
                <iframe id="videoIframe" allowfullscreen allow="autoplay; encrypted-media"></iframe>
            </div>
        </div>
    </div>

    <!-- CTA + Footer Wrapper -->
    <div class="dark-section-wrapper">
        <!-- CTA Section -->
        <section class="cta-section">
            <div class="container">
                <div class="cta-content animate-on-scroll">
                    <h2><?= t('cta.title') ?></h2>
                    <p><?= t('hero.facts') ?></p>
                    <div class="cta-buttons">
                        <a href="<?= $base . site_page_path('downloads') ?>" class="btn btn-white btn-lg">
                            <span><?= t('hero.cta') ?></span>
                            <?= svg_icon('arrow-right', 20) ?>
                        </a>
                        <a href="<?= $base . site_page_path('pricing/') ?>" class="btn btn-outline-white btn-lg">
                            <span><?= t('cta.pricing') ?></span>
                        </a>
                    </div>
                </div>
            </div>
        </section>

        <footer class="footer">
            <?php include __DIR__ . '/resources/footer/footer.php'; ?>
        </footer>
    </div>

    <script>
    const homeText = <?= json_encode(['encrypting' => t_raw('security.encrypting'), 'encrypted' => t_raw('security.encrypted')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
    document.addEventListener('DOMContentLoaded', function() {
        // Video modal
        const videoModal = document.getElementById('videoModal');
        const videoIframe = document.getElementById('videoIframe');
        const videoUrl = 'https://www.youtube.com/embed/Dsn38p5g3Zg';

        document.getElementById('heroPlayBtn').addEventListener('click', function() {
            videoIframe.src = videoUrl + '?autoplay=1&rel=0&modestbranding=1';
            videoModal.classList.add('active');
            document.body.style.overflow = 'hidden';
        });

        function closeVideoModal() {
            videoModal.classList.remove('active');
            videoIframe.src = '';
            document.body.style.overflow = '';
        }

        videoModal.querySelector('.video-modal-close').addEventListener('click', closeVideoModal);
        videoModal.querySelector('.video-modal-backdrop').addEventListener('click', closeVideoModal);
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && videoModal.classList.contains('active')) {
                closeVideoModal();
            }
        });

        // Feature tabs
        const tabBtns = document.querySelectorAll('.tab-btn');
        const tabContents = document.querySelectorAll('.tab-content');
        const tabsContent = document.querySelector('.features-tabs-content');
        const TAB_FADE_MS = 400;
        let activeTabAnimation = null;
        let tabFadeTimer = null;

        function clearTabAnimation() {
            if (activeTabAnimation) {
                activeTabAnimation.forEach(id => clearTimeout(id));
                activeTabAnimation = null;
            }
        }

        function swapTabContent(tabId) {
            tabContents.forEach(c => c.classList.remove('active'));
            document.getElementById('tab-' + tabId).classList.add('active');

            // Reset animation classes on all mockups
            document.querySelectorAll('.animating').forEach(el => el.classList.remove('animating'));

            startTabAnimation(tabId);
        }

        tabBtns.forEach(btn => {
            btn.addEventListener('click', () => {
                const tabId = btn.dataset.tab;
                if (btn.classList.contains('active')) return;

                clearTabAnimation();
                if (tabFadeTimer) clearTimeout(tabFadeTimer);

                // The button highlight moves right away; only the graphic waits
                // for the fade so the click still feels instant.
                tabBtns.forEach(b => b.classList.remove('active'));
                btn.classList.add('active');

                if (!tabsContent) {
                    swapTabContent(tabId);
                    return;
                }

                tabsContent.classList.add('tab-fading');
                tabFadeTimer = setTimeout(() => {
                    tabFadeTimer = null;
                    swapTabContent(tabId);
                    tabsContent.classList.remove('tab-fading');
                }, TAB_FADE_MS);
            });
        });

        // Smooth scroll for anchor links
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function(e) {
                e.preventDefault();
                const target = document.querySelector(this.getAttribute('href'));
                if (target) {
                    target.scrollIntoView({
                        behavior: 'smooth',
                        block: 'start'
                    });
                }
            });
        });

        // Download conversion tracking
        const downloadLinks = document.querySelectorAll('a[href="<?= $base . site_page_path('downloads') ?>"]');
        downloadLinks.forEach(function(link) {
            link.addEventListener('click', function(e) {
                gtag('event', 'conversion', {
                    'send_to': 'AW-17210317271/niGZCJv2vbkbENezwo5A'
                });
            });
        });

        // Receipt scan & extract animation (loops)
        (function initReceiptScan() {
            const stage = document.getElementById('receiptScan');
            if (!stage) return;
            const status = document.getElementById('efStatus');
            const totalVal = stage.querySelector('.ef-total-val');
            let timers = [];
            function t(fn, d) { timers.push(setTimeout(fn, d)); }
            function clearTimers() { timers.forEach(clearTimeout); timers = []; }

            function countUp(el, target, duration) {
                const start = performance.now();
                function step(now) {
                    // Clamp low as well as high: the first rAF timestamp can
                    // precede the performance.now() captured just above, and a
                    // negative p sends the cubic ease to a large negative number.
                    const p = Math.max(0, Math.min((now - start) / duration, 1));
                    const eased = 1 - Math.pow(1 - p, 3);
                    el.textContent = '$' + (target * eased).toLocaleString('en-US', {
                        minimumFractionDigits: 2, maximumFractionDigits: 2
                    });
                    if (p < 1) requestAnimationFrame(step);
                }
                requestAnimationFrame(step);
            }

            const seq = [
                { at: 380,  f: 'merchant' },
                { at: 720,  f: 'date' },
                { at: 1020, f: 'category', formOnly: true },
                { at: 1320, f: 'item-0' },
                { at: 1560, f: 'item-1' },
                { at: 1800, f: 'item-2' },
                { at: 2040, f: 'item-3' },
                { at: 2380, f: 'tax' },
                { at: 2680, f: 'total' }
            ];

            function run() {
                clearTimers();
                stage.classList.remove('done');
                stage.querySelectorAll('.scan-row').forEach(el => el.classList.remove('detected'));
                stage.querySelectorAll('.ef-field, .ef-line, .ef-trow').forEach(el => el.classList.remove('in'));
                if (status) status.classList.remove('in');
                if (totalVal) totalVal.textContent = '$0.00';

                // restart the beam sweep
                stage.classList.remove('scanning');
                void stage.offsetWidth;
                stage.classList.add('scanning');

                seq.forEach(s => {
                    t(() => {
                        if (!s.formOnly) {
                            const row = stage.querySelector('.scan-row[data-field="' + s.f + '"]');
                            if (row) row.classList.add('detected');
                        }
                        stage.querySelectorAll(
                            '.ef-field[data-field="' + s.f + '"], .ef-line[data-field="' + s.f + '"], .ef-trow[data-field="' + s.f + '"]'
                        ).forEach(el => el.classList.add('in'));
                        if (s.f === 'total' && totalVal) countUp(totalVal, 120.35, 800);
                    }, s.at);
                });

                // completion + loop
                t(() => {
                    stage.classList.remove('scanning');
                    stage.classList.add('done');
                    if (status) status.classList.add('in');
                }, 3150);
                t(run, 6400);
            }
            run();
        })();

        // Feature tab animation controller
        function startTabAnimation(tabId) {
            const timeouts = [];
            function t(fn, delay) {
                timeouts.push(setTimeout(fn, delay));
            }

            switch (tabId) {
                case 'expenses': animateExpenses(t); break;
                case 'predictive': animatePredictive(t); break;
                case 'inventory': animateInventory(t); break;
                case 'rental': animateRental(t); break;
                case 'customers': animateCustomers(t); break;
                case 'invoices': animateInvoices(t); break;
            }

            activeTabAnimation = timeouts;
        }

        // Expense & Revenue Tracking animation
        // Expense & Revenue overview: table streams in, charts pop up and animate
        function animateExpenses(t) {
            const stage = document.getElementById('expenseStage');
            if (!stage) return;
            const rows = stage.querySelectorAll('.txn-row');
            const chartLine = document.getElementById('expChartLine');
            const chartBars = document.getElementById('expChartBars');
            const netVal = stage.querySelector('.exp-net-val');

            function countUp(el, target, duration) {
                const start = performance.now();
                function step(now) {
                    // Clamp low as well as high: the first rAF timestamp can
                    // precede the performance.now() captured just above, and a
                    // negative p sends the cubic ease to a large negative number.
                    const p = Math.max(0, Math.min((now - start) / duration, 1));
                    const eased = 1 - Math.pow(1 - p, 3);
                    el.textContent = Math.round(target * eased).toLocaleString('en-US');
                    if (p < 1) requestAnimationFrame(step);
                }
                requestAnimationFrame(step);
            }

            function run() {
                rows.forEach(r => r.classList.remove('in'));
                if (chartLine) chartLine.classList.remove('in');
                if (chartBars) chartBars.classList.remove('in');
                if (netVal) netVal.textContent = '0';

                rows.forEach((r, i) => t(() => r.classList.add('in'), 250 + i * 170));
                const afterRows = 250 + rows.length * 170;

                t(() => { if (chartLine) chartLine.classList.add('in'); }, afterRows + 200);
                t(() => {
                    if (chartBars) chartBars.classList.add('in');
                    if (netVal) countUp(netVal, 12089, 1000);
                }, afterRows + 1000);

                t(run, afterRows + 4600);
            }
            run();
        }

        // Predictive Analytics animation
        // Predictive Analytics: KPIs count up, history draws, forecast extends into the cone
        function animatePredictive(t) {
            const stage = document.getElementById('forecastStage');
            if (!stage) return;
            const chart = stage.querySelector('.fc-chart');
            const kpis = stage.querySelectorAll('.fc-kpi');
            const next = stage.querySelector('.fc-next');
            const conf = stage.querySelector('.fc-conf');

            function countUp(el, target, duration) {
                const start = performance.now();
                function step(now) {
                    // Clamp low as well as high: the first rAF timestamp can
                    // precede the performance.now() captured just above, and a
                    // negative p sends the cubic ease to a large negative number.
                    const p = Math.max(0, Math.min((now - start) / duration, 1));
                    const eased = 1 - Math.pow(1 - p, 3);
                    el.textContent = Math.round(target * eased).toLocaleString('en-US');
                    if (p < 1) requestAnimationFrame(step);
                }
                requestAnimationFrame(step);
            }

            function run() {
                kpis.forEach(k => k.classList.remove('in'));
                if (chart) chart.classList.remove('in');
                if (next) next.textContent = '0';
                if (conf) conf.textContent = '0';

                kpis.forEach((k, i) => t(() => k.classList.add('in'), 250 + i * 160));
                t(() => {
                    if (next) countUp(next, 48200, 1200);
                    if (conf) countUp(conf, 94, 1200);
                }, 650);
                t(() => { if (chart) chart.classList.add('in'); }, 750);

                t(run, 6400);
            }
            run();
        }

        // Inventory Management animation
        // Inventory: stock cards stream in, counts count up, stock bars fill
        function animateInventory(t) {
            const stage = document.getElementById('inventoryStage');
            if (!stage) return;
            const cards = stage.querySelectorAll('.inv-card');

            function countUp(el, target, duration) {
                const start = performance.now();
                function step(now) {
                    // Clamp low as well as high: the first rAF timestamp can
                    // precede the performance.now() captured just above, and a
                    // negative p sends the cubic ease to a large negative number.
                    const p = Math.max(0, Math.min((now - start) / duration, 1));
                    const eased = 1 - Math.pow(1 - p, 3);
                    el.textContent = Math.round(target * eased).toLocaleString('en-US');
                    if (p < 1) requestAnimationFrame(step);
                }
                requestAnimationFrame(step);
            }

            function run() {
                cards.forEach(c => {
                    c.classList.remove('in');
                    const num = c.querySelector('.inv-num');
                    if (num) num.textContent = '0';
                });

                cards.forEach((c, i) => {
                    t(() => {
                        c.classList.add('in');
                        const num = c.querySelector('.inv-num');
                        if (num) countUp(num, parseInt(num.dataset.target, 10), 800);
                    }, 200 + i * 150);
                });

                t(run, 200 + cards.length * 150 + 4200);
            }
            run();
        }

        // Rental Management: calendar fades in, booked range fills, booking card pops up
        function animateRental(t) {
            const stage = document.getElementById('rentalStage');
            if (!stage) return;
            const seqDays = stage.querySelectorAll('.rent-seq');
            const booking = document.getElementById('rentBooking');

            function run() {
                stage.classList.remove('shown');
                seqDays.forEach(d => d.classList.remove('booked'));
                if (booking) booking.classList.remove('in');

                t(() => stage.classList.add('shown'), 100);
                seqDays.forEach((d, i) => t(() => d.classList.add('booked'), 800 + i * 200));
                t(() => { if (booking) booking.classList.add('in'); }, 800 + seqDays.length * 200 + 350);

                t(run, 6200);
            }
            run();
        }

        // Customer Management animation
        // Customer Management: directory streams in, profile card pops up
        function animateCustomers(t) {
            const stage = document.getElementById('customerStage');
            if (!stage) return;
            const rows = stage.querySelectorAll('.cust-row');
            const profile = document.getElementById('custProfile');
            const ltv = stage.querySelector('.cps-ltv');

            function countUp(el, target, duration) {
                const start = performance.now();
                function step(now) {
                    // Clamp low as well as high: the first rAF timestamp can
                    // precede the performance.now() captured just above, and a
                    // negative p sends the cubic ease to a large negative number.
                    const p = Math.max(0, Math.min((now - start) / duration, 1));
                    const eased = 1 - Math.pow(1 - p, 3);
                    el.textContent = Math.round(target * eased).toLocaleString('en-US');
                    if (p < 1) requestAnimationFrame(step);
                }
                requestAnimationFrame(step);
            }

            function run() {
                rows.forEach(r => r.classList.remove('in'));
                if (profile) profile.classList.remove('in');
                if (ltv) ltv.textContent = '0';

                rows.forEach((r, i) => t(() => r.classList.add('in'), 250 + i * 150));
                const afterRows = 250 + rows.length * 150;

                t(() => {
                    if (profile) profile.classList.add('in');
                    if (ltv) countUp(ltv, 4230, 1100);
                }, afterRows + 300);

                t(run, afterRows + 4600);
            }
            run();
        }

        // Invoicing animation
        // Invoice Studio: one-shot intro build, then reveal interactive controls
        function animateInvoices(t) {
            const studio = document.getElementById('invoiceStudio');
            const doc = document.getElementById('invoiceDoc');
            if (!studio || !doc) return;

            const colorPanel = document.getElementById('colorPanel');
            const templatePanel = document.getElementById('templatePanel');
            const status = document.getElementById('invStatus');
            const totalVal = doc.querySelector('.inv-total-value');

            function animateCounter(el, target, duration) {
                const startTime = performance.now();
                function update(now) {
                    // Same low clamp as countUp: the first rAF timestamp can
                    // precede startTime, and a negative progress sends the cubic
                    // ease to a large negative total.
                    const progress = Math.max(0, Math.min((now - startTime) / duration, 1));
                    const eased = 1 - Math.pow(1 - progress, 3);
                    el.textContent = '$' + (target * eased).toLocaleString('en-US', {
                        minimumFractionDigits: 2,
                        maximumFractionDigits: 2
                    });
                    if (progress < 1) requestAnimationFrame(update);
                }
                requestAnimationFrame(update);
            }

            // Reset to the intro state
            doc.classList.add('intro');
            doc.querySelectorAll('.inv-anim, .inv-item').forEach(el => el.classList.remove('in'));
            if (status) status.classList.remove('in');
            if (colorPanel) colorPanel.classList.add('panel-hidden');
            if (templatePanel) templatePanel.classList.add('panel-hidden');

            // Staggered build of each section
            const steps = doc.querySelectorAll('.inv-top, .inv-billto, .inv-row-head, .inv-item, .inv-totals');
            steps.forEach((el, i) => t(() => el.classList.add('in'), 300 + i * 280));

            const lastAt = 300 + (steps.length - 1) * 280; // when the totals row lands

            // Count the total up as it appears
            if (totalVal) {
                totalVal.textContent = '$0.00';
                t(() => animateCounter(totalVal, 1234, 900), lastAt);
            }

            // Stamp "Paid"
            t(() => { if (status) status.classList.add('in'); }, lastAt + 600);

            // Reveal the interactive controls, then drop the intro state
            t(() => {
                if (colorPanel) colorPanel.classList.remove('panel-hidden');
                if (templatePanel) templatePanel.classList.remove('panel-hidden');
            }, lastAt + 1000);
            t(() => doc.classList.remove('intro'), lastAt + 1700);
        }

        // Invoice Studio: live color wheel + template switching (set up once)
        function initInvoiceStudio() {
            const studio = document.getElementById('invoiceStudio');
            const doc = document.getElementById('invoiceDoc');
            if (!studio || !doc) return;

            const wheel = document.getElementById('colorWheel');
            const thumb = document.getElementById('colorThumb');
            const lightSlider = document.getElementById('lightSlider');
            const lightThumb = document.getElementById('lightThumb');

            let hue = 227, sat = 79, light = 58;

            function apply() {
                studio.style.setProperty('--inv-accent', hue + ' ' + sat + '% ' + light + '%');
                if (lightSlider) {
                    lightSlider.style.background =
                        'linear-gradient(to right, hsl(' + hue + ' ' + sat + '% 72%), hsl(' + hue + ' ' + sat + '% 20%))';
                }
            }

            function pickColor(clientX, clientY) {
                const rect = wheel.getBoundingClientRect();
                const r = rect.width / 2;
                let x = clientX - rect.left - r;
                let y = clientY - rect.top - r;
                let dist = Math.sqrt(x * x + y * y);
                if (dist > r) { x = x / dist * r; y = y / dist * r; dist = r; }
                let ang = Math.atan2(y, x) * 180 / Math.PI;
                if (ang < 0) ang += 360;
                hue = Math.round(ang);
                sat = Math.round(48 + (dist / r) * 37); // 48–85, kept tasteful
                thumb.style.left = (r + x) + 'px';
                thumb.style.top = (r + y) + 'px';
                apply();
            }

            function pickLight(clientX) {
                const rect = lightSlider.getBoundingClientRect();
                let p = (clientX - rect.left) / rect.width;
                p = Math.max(0, Math.min(1, p));
                light = Math.round(64 - p * 30); // 64 (light) → 34 (dark)
                lightThumb.style.left = (p * 100) + '%';
                apply();
            }

            function makeDrag(pickFn) {
                return function (e) {
                    e.preventDefault();
                    const move = ev => {
                        const pt = ev.touches ? ev.touches[0] : ev;
                        pickFn(pt.clientX, pt.clientY);
                    };
                    move(e);
                    const up = () => {
                        document.removeEventListener('mousemove', move);
                        document.removeEventListener('mouseup', up);
                        document.removeEventListener('touchmove', move);
                        document.removeEventListener('touchend', up);
                    };
                    document.addEventListener('mousemove', move);
                    document.addEventListener('mouseup', up);
                    document.addEventListener('touchmove', move, { passive: false });
                    document.addEventListener('touchend', up);
                };
            }

            if (wheel) {
                const drag = makeDrag((x, y) => pickColor(x, y));
                wheel.addEventListener('mousedown', drag);
                wheel.addEventListener('touchstart', drag, { passive: false });
            }
            if (lightSlider) {
                const drag = makeDrag(x => pickLight(x));
                lightSlider.addEventListener('mousedown', drag);
                lightSlider.addEventListener('touchstart', drag, { passive: false });
            }

            const tmplBtns = studio.querySelectorAll('.tmpl-btn');
            tmplBtns.forEach(btn => {
                btn.addEventListener('click', () => {
                    doc.classList.remove('theme-modern', 'theme-contemporary', 'theme-classic');
                    doc.classList.add(btn.dataset.theme);
                    tmplBtns.forEach(b => b.classList.remove('active'));
                    btn.classList.add('active');
                });
            });

            // Place the wheel thumb at the starting accent
            if (thumb && wheel) {
                const r = 80; // half of the 160px wheel
                const rad = hue * Math.PI / 180;
                const d = ((sat - 48) / 37) * r;
                thumb.style.left = (r + Math.cos(rad) * d) + 'px';
                thumb.style.top = (r + Math.sin(rad) * d) + 'px';
            }
            apply();
        }
        initInvoiceStudio();

        // AI Import flow animation
        const aiImportDemo = document.getElementById('aiImportDemo');
        if (aiImportDemo) {
            let aiImportTimers = [];
            const impPill = document.getElementById('impPill');
            const impDone = document.getElementById('impDone');

            function runAiImportAnimation() {
                aiImportTimers.forEach(clearTimeout);
                aiImportTimers = [];

                // Reset to the messy state
                aiImportDemo.querySelectorAll('[data-c]').forEach(el => el.classList.remove('mapped'));
                if (impPill) impPill.classList.remove('in');
                if (impDone) impDone.classList.remove('in');

                // Map each column left to right (header renames + data reformats)
                [0, 1, 2, 3].forEach((c, i) => {
                    aiImportTimers.push(setTimeout(() => {
                        aiImportDemo.querySelectorAll('[data-c="' + c + '"]').forEach(el => el.classList.add('mapped'));
                    }, 800 + i * 480));
                });

                // Confirmations, then loop
                aiImportTimers.push(setTimeout(() => {
                    if (impPill) impPill.classList.add('in');
                    if (impDone) impDone.classList.add('in');
                }, 800 + 4 * 480 + 250));
                aiImportTimers.push(setTimeout(runAiImportAnimation, 800 + 4 * 480 + 3400));
            }

            let aiAnimationStarted = false;
            const aiObserver = new IntersectionObserver((entries) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting && !aiAnimationStarted) {
                        aiAnimationStarted = true;
                        runAiImportAnimation();
                    }
                });
            }, { threshold: 0.2 });

            aiObserver.observe(aiImportDemo);
        }

        // Security encryption terminal animation
        const secTerminal = document.getElementById('securityTerminal');
        if (secTerminal) {
            let secAnimStarted = false;
            const cipherChars = '0123456789abcdef';

            function randomHex(len) {
                let s = '';
                for (let i = 0; i < len; i++) s += cipherChars[Math.floor(Math.random() * cipherChars.length)];
                return s;
            }

            function scrambleText(el, duration) {
                const plain = el.dataset.plain;
                const len = plain.length;
                const startTime = Date.now();
                const interval = setInterval(() => {
                    const elapsed = Date.now() - startTime;
                    const progress = Math.min(elapsed / duration, 1);
                    const locked = Math.floor(progress * len);
                    let result = '';
                    for (let i = 0; i < len; i++) {
                        if (i < locked) {
                            result += randomHex(1);
                        } else {
                            result += plain[i];
                        }
                    }
                    el.textContent = result;
                    if (progress >= 1) {
                        clearInterval(interval);
                        // Keep cycling the cipher text
                        const cycleInterval = setInterval(() => {
                            el.textContent = randomHex(len);
                        }, 200);
                        el._cycleInterval = cycleInterval;
                    }
                }, 100);
                return interval;
            }

            function runEncryptionAnimation() {
                const bar = document.getElementById('termEncryptBar');
                const fill = document.getElementById('termEncryptFill');
                const label = document.getElementById('termEncryptLabel');
                const ciphers = secTerminal.querySelectorAll('.t-cipher');

                // Reset
                bar.classList.remove('active', 'done');
                fill.style.transition = 'none';
                fill.style.width = '0%';
                label.textContent = homeText.encrypting;
                ciphers.forEach(el => {
                    if (el._cycleInterval) clearInterval(el._cycleInterval);
                    el.textContent = el.dataset.plain;
                });

                // Step 1: Show plain text for 2s, then start encrypt bar
                setTimeout(() => {
                    bar.classList.add('active');
                    requestAnimationFrame(() => {
                        fill.style.transition = 'width 5.1s ease-in-out';
                        requestAnimationFrame(() => { fill.style.width = '100%'; });
                    });
                }, 2500);

                // Step 2: Scramble each row staggered (after 2s plain text delay)
                ciphers.forEach((el, i) => {
                    setTimeout(() => scrambleText(el, 1800), 2800 + i * 1000);
                });

                // Step 3: Mark complete (7.6s, when last row finishes scrambling)
                setTimeout(() => {
                    bar.classList.add('done');
                    label.textContent = homeText.encrypted;
                }, 7600);

                // Step 4: Hold, then restart (12s)
                setTimeout(() => runEncryptionAnimation(), 12000);
            }

            const secObserver = new IntersectionObserver((entries) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting && !secAnimStarted) {
                        secAnimStarted = true;
                        runEncryptionAnimation();
                    }
                });
            }, { threshold: 0.3 });

            secObserver.observe(secTerminal);
        }
    });
    </script>
</body>

</html>
