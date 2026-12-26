<?php
require_once __DIR__ . '/../resources/icons.php';
require_once __DIR__ . '/../track_referral.php';
require_once __DIR__ . '/../statistics.php';
require_once __DIR__ . '/../partials/fonts.php';

if (PHP_SAPI !== 'cli') {
    track_page_view('demo');
}

$download_url = '../downloads/?source=demo-page';
$video_id = 'Dsn38p5g3Zg';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="author" content="Argo">
    <meta name="robots" content="noindex,follow">

    <meta name="description" content="See how Argo Books works: bookkeeping for small businesses that stays on your own computer.">

    <meta property="og:title" content="See how Argo Books works">
    <meta property="og:description" content="Bookkeeping for small businesses that stays on your own computer.">
    <meta property="og:url" content="https://argorobots.com/demo/">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Argo Books">
    <meta property="og:image" content="https://argorobots.com/resources/images/og/og-home.png">

    <link rel="canonical" href="https://argorobots.com/demo/">
    <link rel="shortcut icon" type="image/x-icon" href="../resources/images/argo-logo/argo-icon.ico">
    <title>See how Argo Books works</title>

    <script src="../resources/scripts/main.js"></script>

    <link rel="stylesheet" href="../compare/style.css">
    <link rel="stylesheet" href="../resources/styles/for-pages.css">
    <link rel="stylesheet" href="../resources/styles/custom-colors.css">
    <link rel="stylesheet" href="../resources/styles/button.css">
    <link rel="stylesheet" href="../resources/styles/link.css">
    <link rel="stylesheet" href="../resources/header/style.css">
    <link rel="stylesheet" href="../resources/footer/style.css">
    <?= argo_font_links('default', '    ') ?>
    <link rel="stylesheet" href="../resources/styles/typography.css">
    <link rel="stylesheet" href="style.css">
</head>

<body>
    <header>
        <?php include __DIR__ . '/../resources/header/header.php'; ?>
    </header>
    <main>
        <section class="hero demo-hero">
            <div class="container">
                <h1>See how Argo Books works</h1>
                <p class="hero-subtitle">Bookkeeping for small businesses that stays on your own computer.</p>

                <div class="demo-video">
                    <iframe src="https://www.youtube-nocookie.com/embed/<?= $video_id ?>?rel=0&amp;modestbranding=1"
                            title="Argo Books demo" loading="lazy" allowfullscreen
                            allow="accelerometer; encrypted-media; gyroscope; picture-in-picture"></iframe>
                </div>

                <div class="hero-ctas demo-ctas">
                    <a href="<?= htmlspecialchars($download_url) ?>" class="btn-cta btn-cta-primary">
                        <span>Download Free</span>
                        <?= svg_icon('arrow-right', 18) ?>
                    </a>
                </div>
                <p class="hero-reassurance">Windows, macOS and Linux. Free plan, no credit card, and 14 days of Premium included.</p>

                <ul class="demo-points">
                    <li><?= svg_icon('check', 18) ?> Scan receipts instead of typing them</li>
                    <li><?= svg_icon('check', 18) ?> Send invoices and take card payments</li>
                    <li><?= svg_icon('check', 18) ?> Your books stay on your own computer</li>
                </ul>
            </div>
        </section>
    </main>

    <footer class="footer">
        <?php include __DIR__ . '/../resources/footer/footer.php'; ?>
    </footer>
</body>

</html>
