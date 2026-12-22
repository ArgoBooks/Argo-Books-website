<?php
// Referral tracking: capture ?source so article/ad clicks landing here attribute.
require_once __DIR__ . '/../../partials/schema.php';
require_once __DIR__ . '/../../partials/faq.php';
require_once __DIR__ . '/../../track_referral.php';
require_once __DIR__ . '/../../resources/icons.php';
require_once __DIR__ . '/../../partials/fonts.php';

// One array drives both the visible accordion and the FAQPage schema.
$faqs = [
    [
        'q' => 'How does the Argo Books Steam integration work?',
        'a' => 'Create a Financial API group in Steamworks and copy its key. Under Settings > Integrations > Steam, choose the first day to bring in, paste the key, and click Connect. Then click Sync now. Argo Books shows a summary of the sales, refunds, and Steam\'s share, and imports them once you confirm.',
    ],
    [
        'q' => 'Can Argo Books change anything in Steamworks?',
        'a' => 'No. The key from a Financial API group can only read your sales reports, so Argo Books can never change a price, a game, or any other setting in Steamworks.',
    ],
    [
        'q' => 'What happens when Steam updates a day I have already imported?',
        'a' => 'The next sync brings that day in again and Steam\'s latest figures replace the whole day. A late refund is never counted twice, and you see how many days will be updated before you confirm.',
    ],
    [
        'q' => 'What do I do with Valve\'s monthly deposit?',
        'a' => 'Steam pays you once a month, and the sales behind that payment are already in your books. When you import your bank statement, mark the deposit as a transfer so it is not counted as income a second time.',
    ],
];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="author" content="Argo">

    <!-- SEO Meta Tags -->
    <meta name="description" content="Connect Steam to Argo Books with a key that only reads your sales reports. Each game's sales, in-game purchases, refunds, and Steam's share are imported one day at a time, with the tax Steam collects left out.">
    <meta name="keywords" content="Steam integration, Steam sales accounting, Steamworks financial API, Steam revenue share bookkeeping, game studio accounting software, import Steam sales">

    <!-- Open Graph Meta Tags -->
    <meta property="og:title" content="Steam Integration | Argo Books">
    <meta property="og:description" content="Your Steam sales, in your books. Connect with a key that only reads sales reports and each game's day of sales, refunds, and Steam's share is recorded for you.">
    <meta property="og:url" content="https://argorobots.com/integrations/steam/">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Argo Books">
    <meta property="og:locale" content="en_CA">
    <meta property="og:image" content="https://argorobots.com/resources/images/og/og-home.png">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">

    <!-- Twitter Meta Tags -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="Steam Integration | Argo Books">
    <meta name="twitter:description" content="Your Steam sales, in your books. Connect with a key that only reads sales reports and each game's day of sales, refunds, and Steam's share is recorded for you.">
    <meta name="twitter:image" content="https://argorobots.com/resources/images/og/og-home.png">

    <!-- Additional SEO Meta Tags -->
    <meta name="geo.region" content="CA-SK">
    <meta name="geo.placename" content="Canada">

    <!-- Canonical URL -->
    <link rel="canonical" href="https://argorobots.com/integrations/steam/">

    <!-- Breadcrumb Schema -->
    <script type="application/ld+json"><?= argo_breadcrumb_schema(["Home" => "/", "Integrations" => "/integrations/", "Steam Integration" => "/integrations/steam/"]) ?></script>

    <!-- FAQ Schema, built from the same array as the accordion further down -->
    <script type="application/ld+json"><?= argo_faq_schema($faqs) ?></script>

    <!-- SoftwareApplication Schema -->
    <script type="application/ld+json">
        {
            "@context": "https://schema.org",
            "@type": "SoftwareApplication",
            "name": "Argo Books",
            "applicationCategory": "BusinessApplication",
            "operatingSystem": "Windows, macOS, Linux",
            "offers": {
                "@type": "Offer",
                "price": "0",
                "priceCurrency": "CAD",
                "description": "Free plan available. The Steam integration is included on every plan."
            },
            "description": "Connect Steam to Argo Books with a key that only reads your sales reports. Each game's sales, in-game purchases, refunds, and Steam's share are imported one day at a time, with the tax Steam collects left out.",
            "featureList": "Steam sales import, In-game purchase import, Steam revenue share tracking, Refund tracking, Read-only Financial API key"
        }
    </script>

    <link rel="shortcut icon" type="image/x-icon" href="../../resources/images/argo-logo/argo-icon.ico">
    <title>Steam Integration | Argo Books</title>

    <script src="../../resources/scripts/main.js"></script>

    <link rel="stylesheet" href="../../resources/styles/custom-colors.css">
    <link rel="stylesheet" href="../../resources/styles/button.css">
    <link rel="stylesheet" href="../../resources/styles/faq.css">
    <link rel="stylesheet" href="../../resources/header/style.css">
    <link rel="stylesheet" href="../../resources/footer/style.css">
    <?= argo_font_links('editorial', '    ') ?>
    <link rel="stylesheet" href="../../resources/styles/typography.css">
    <link rel="stylesheet" href="../../features/feature-page.css">
</head>

<body>
    <header>
        <?php include __DIR__ . '/../../resources/header/header.php'; ?>
    </header>
    <main>

    <!-- =============================================
         HERO
         ============================================= -->
    <section class="fp-hero hero">
        <div class="hero-bg" aria-hidden="true"></div>
        <div class="fp-wrap">
            <div class="fp-hero-grid">
                <div>
                    <h1>Your Steam sales.<br>In your books.</h1>
                    <p class="fp-hero-sub">Connect your Steam account with a key that only reads your sales reports. Each game's sales, in-game purchases, refunds, and Steam's share are recorded one day at a time, ready for you to confirm.</p>
                    <div class="fp-hero-act">
                        <a href="../../downloads/" class="fp-btn fp-btn-primary">
                            <span>Download free</span>
                            <?= svg_icon('arrow-right', 17) ?>
                        </a>
                        <a href="../../documentation/pages/integrations/steam-integration.php" class="fp-textlink">Read the guide</a>
                    </div>
                    <p class="fp-hero-facts">Included on every plan, no credit card, and nothing is imported until you confirm.</p>
                </div>

                <div class="fp-hero-demo">
                    <img src="../../resources/images/features/steam-sync-confirm.svg"
                         alt="The Argo Books Import from Steam confirmation, showing $292.20 in revenue, $83.61 in fees, $13.50 in refunds to record, and the sales tax Steam collects left out of your sales"
                         width="600" height="500">
                </div>
            </div>
        </div>
    </section>

    <!-- =============================================
         HOW IT WORKS
         ============================================= -->
    <section class="fp-section">
        <div class="fp-wrap">
            <div class="fp-head-c fp-reveal">
                <div class="fp-eyebrow fp-eyebrow-c">How it works</div>
                <h2 class="fp-h2">Three steps, and your sales are in</h2>
                <p class="fp-lede">Steam pays you once a month, with hundreds of small sales behind it. Argo Books turns each day of them into proper entries.</p>
            </div>
            <div class="fp-steps fp-reveal">
                <div class="fp-step">
                    <div class="fp-step-n">Step 1</div>
                    <h3>Create a Financial API key</h3>
                    <p>In Steamworks, open Users &amp; Permissions, then Manage Groups, and create a Financial API Group. The key is on the group's page.</p>
                </div>
                <div class="fp-step">
                    <div class="fp-step-n">Step 2</div>
                    <h3>Connect it in Argo Books</h3>
                    <p>Under Settings, Integrations, Steam, choose the first day to bring in, paste the key, and click Connect.</p>
                </div>
                <div class="fp-step">
                    <div class="fp-step-n">Step 3</div>
                    <h3>Sync and confirm</h3>
                    <p>Click Sync now, read the summary of sales, refunds, and Steam's share, and confirm. Nothing is imported until you do.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- =============================================
         PRODUCT BLOCK
         ============================================= -->
    <section class="fp-section" style="background: var(--gray-50)">
        <div class="fp-wrap">
            <div class="fp-split fp-reveal">
                <div class="fp-split-text">
                    <div class="fp-eyebrow">When Steam updates a day</div>
                    <h2 class="fp-h2">A day is always brought in whole</h2>
                    <p class="fp-lede">Steam sometimes adds a late refund or adjusts a day after it has been imported. The next sync brings that day in again, and Steam's latest figures replace the whole day, so your books match what Steam reports.</p>
                    <ul class="fp-list">
                        <li><?= svg_icon('check', 17) ?><span>A late refund is never counted twice</span></li>
                        <li><?= svg_icon('check', 17) ?><span>Refunds go against the day's sale, or to an expense when they are more than its sales</span></li>
                        <li><?= svg_icon('check', 17) ?><span>You see how many days will be updated before you confirm</span></li>
                    </ul>
                </div>
                <div class="fp-split-media">
                    <img src="../../resources/images/features/steam-sync-confirm.svg"
                         alt="The Argo Books Import from Steam confirmation listing the revenue, fees, and refunds about to be recorded"
                         loading="lazy" width="600" height="500">
                </div>
            </div>
        </div>
    </section>

    <!-- =============================================
         The page's one mid-page CTA.
         ============================================= -->
    <section class="fp-midcta">
        <div class="fp-wrap fp-midcta-in">
            <div>
                <h2>Bring your Steam sales into your books</h2>
                <p>No account, no credit card, and the key can only read your sales reports.</p>
            </div>
            <a href="../../downloads/" class="fp-btn fp-btn-primary">
                <span>Download free</span>
                <?= svg_icon('arrow-right', 17) ?>
            </a>
        </div>
    </section>

    <!-- =============================================
         BENEFITS
         ============================================= -->
    <section class="fp-section">
        <div class="fp-wrap">
            <div class="fp-head-c fp-reveal">
                <div class="fp-eyebrow fp-eyebrow-c">Why it matters</div>
                <h2 class="fp-h2">What changes when Steam reports itself</h2>
            </div>
            <div class="fp-benefits fp-reveal">
                <div class="fp-benefit">
                    <div class="fp-benefit-ic"><?= svg_icon('gamepad', 20) ?></div>
                    <h3>One sale per game per day</h3>
                    <p>Each game's day comes in as a single sale with a line for each package and its units sold. In-game purchases get their own sale.</p>
                </div>
                <div class="fp-benefit">
                    <div class="fp-benefit-ic"><?= svg_icon('dollar', 20) ?></div>
                    <h3>Steam's share is recorded</h3>
                    <p>Steam's share becomes an expense at the rate Steam marks on each sale, so your margins reflect what you actually kept.</p>
                </div>
                <div class="fp-benefit">
                    <div class="fp-benefit-ic"><?= svg_icon('shield-check', 20) ?></div>
                    <h3>Tax is left out of your sales</h3>
                    <p>Steam pays the sales tax and VAT it collects to the tax offices itself, so it is not added to your sales.</p>
                </div>
                <div class="fp-benefit">
                    <div class="fp-benefit-ic"><?= svg_icon('refresh', 20) ?></div>
                    <h3>Undo in one step</h3>
                    <p>A sync can be undone in one step, and days in a sales tax return you have filed are left alone.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- =============================================
         PRIVACY
         ============================================= -->
    <section class="fp-section" style="background: var(--gray-50)">
        <div class="fp-wrap">
            <div class="fp-split fp-split-flip fp-reveal">
                <div class="fp-split-text">
                    <div class="fp-eyebrow">Privacy</div>
                    <h2 class="fp-h2">Your books stay on your computer</h2>
                    <p class="fp-lede">Argo Books is a desktop application, not a cloud service holding your finances on someone else's server. Your records are written to your own machine, and you can back them up or move them like any other file.</p>
                    <ul class="fp-list">
                        <li><?= svg_icon('check', 17) ?><span>Records and documents stored locally</span></li>
                        <li><?= svg_icon('check', 17) ?><span>No third-party cloud storage of your financial data</span></li>
                        <li><?= svg_icon('check', 17) ?><span>Your data moves and backs up like any other file</span></li>
                    </ul>
                </div>
                <div class="fp-split-media">
                    <img src="../../resources/images/privacy-local-storage.svg"
                         alt="The Argo Books folder open on a local disk, showing receipts, invoices and the database file stored on this computer"
                         loading="lazy" width="600" height="500">
                </div>
            </div>
        </div>
    </section>

    <!-- =============================================
         WHO IT'S FOR
         ============================================= -->
    <section class="fp-section-tight">
        <div class="fp-wrap">
            <div class="fp-head-c fp-reveal">
                <div class="fp-eyebrow fp-eyebrow-c">Who it's for</div>
                <h2 class="fp-h2">Built for the way you actually work</h2>
            </div>
            <div class="fp-who fp-reveal">
                <div class="fp-who-item">
                    <h3><?= svg_icon('user', 19) ?> Solo developers</h3>
                    <p>Skip the spreadsheet of sales reports and keep your books current without a bookkeeper.</p>
                </div>
                <div class="fp-who-item">
                    <h3><?= svg_icon('users', 19) ?> Small studios</h3>
                    <p>One place for the team's Steam income, Steam's share, and the costs of making the game.</p>
                </div>
                <div class="fp-who-item">
                    <h3><?= svg_icon('package', 19) ?> Publishers of a few games</h3>
                    <p>Each game's sales kept apart, day by day, so you can see what each one earns.</p>
                </div>
                <div class="fp-who-item">
                    <h3><?= svg_icon('gamepad', 19) ?> Studios with in-game items</h3>
                    <p>In-game purchases recorded as their own sale for each game, with a line for each item.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- =============================================
         FAQ. Accordion and schema both come from $faqs.
         ============================================= -->
    <section class="fp-faq">
        <div class="fp-wrap">
            <div class="fp-head-c fp-reveal">
                <div class="fp-eyebrow fp-eyebrow-c">Questions</div>
                <h2 class="fp-h2">Before you download</h2>
            </div>
            <?= argo_faq_grid($faqs) ?>
        </div>
    </section>

    <!-- =============================================
         RELATED
         ============================================= -->
    <section class="fp-section">
        <div class="fp-wrap">
            <div class="fp-head-c fp-reveal">
                <div class="fp-eyebrow fp-eyebrow-c">Works with</div>
                <h2 class="fp-h2">What Steam connects to</h2>
            </div>
            <div class="fp-related fp-reveal">
                <a href="../../documentation/pages/integrations/steam-integration.php" class="fp-rel-card">
                    <div class="fp-rel-ic"><?= svg_icon('book-open', 20) ?></div>
                    <h3>Steam Integration guide</h3>
                    <p>Every step from creating the key to syncing your first day.</p>
                </a>
                <a href="../../features/expense-revenue-tracking/" class="fp-rel-card">
                    <div class="fp-rel-ic"><?= svg_icon('dollar', 20) ?></div>
                    <h3>Expense & revenue tracking</h3>
                    <p>Steam sales and Steam's share land in your revenue and expense records.</p>
                </a>
                <a href="../../features/report-builder/" class="fp-rel-card">
                    <div class="fp-rel-ic"><?= svg_icon('report', 20) ?></div>
                    <h3>Report builder</h3>
                    <p>Turn each game's sales into statements and summaries.</p>
                </a>
                <a href="../../for-game-studios/" class="fp-rel-card">
                    <div class="fp-rel-ic"><?= svg_icon('gamepad', 20) ?></div>
                    <h3>For game studios</h3>
                    <p>How Argo Books fits an indie studio, from Steam sales to the cost of making the game.</p>
                </a>
            </div>
        </div>
    </section>

    </main>

    <!-- Final CTA and footer share one dark block. dark-section-wrapper is what
         lets the footer's orbs bleed up past the footer's own box. -->
    <div class="dark-section-wrapper fp-outro">
        <section class="fp-outro-cta cta-section">
            <div class="fp-wrap">
                <h2>Spend your time on the game, not the sales reports</h2>
                <p>Download Argo Books and connect Steam today. Included on every plan, and your data stays on your own machine.</p>
                <div class="fp-btns">
                    <a href="../../downloads/" class="fp-btn fp-btn-primary">
                        <span>Download free</span>
                        <?= svg_icon('arrow-right', 17) ?>
                    </a>
                    <a href="../../documentation/pages/integrations/steam-integration.php" class="fp-btn fp-btn-onnavy">
                        <span>Read the guide</span>
                    </a>
                </div>
            </div>
        </section>

        <footer class="footer">
            <?php include __DIR__ . '/../../resources/footer/footer.php'; ?>
        </footer>
    </div>

    <script defer src="../../resources/scripts/reveal.js"></script>
</body>

</html>
