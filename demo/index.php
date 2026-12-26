<?php
require_once __DIR__ . '/../resources/icons.php';
require_once __DIR__ . '/../track_referral.php';
require_once __DIR__ . '/../statistics.php';
require_once __DIR__ . '/../partials/fonts.php';
require_once __DIR__ . '/../partials/award-badge.php';

if (PHP_SAPI !== 'cli') {
    track_page_view('demo');
}

$video_id = 'Dsn38p5g3Zg';
$store_url = 'https://apps.microsoft.com/detail/xpdmdvrxj0xs0m?referrer=appbadge&cid=argorobots-demo';
$downloads_url = '../downloads/?source=demo-page';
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
    <link rel="stylesheet" href="../resources/styles/award-badge.css">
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

                <?= argo_award_badge() ?>
            </div>
        </section>

        <section class="demo-maker">
            <div class="container demo-maker-grid">
                <img class="demo-maker-photo" src="../resources/images/founder.jpg" alt="Evan, who makes Argo Books" width="675" height="900" loading="lazy">
                <div>
                    <h2>Hi, I'm Evan</h2>
                    <p>I make Argo Books in Saskatoon, Canada, and I'm the one who emailed you. It's a desktop app, so your books are saved on your own computer instead of someone else's server.</p>
                    <p>If you have a question before trying it, reply to my email and I'll answer it myself.</p>
                    <p class="demo-maker-links">
                        <a class="link" href="../about-us/">More about me</a>
                        <a class="link" href="../">The Argo Books website</a>
                    </p>
                </div>
            </div>
        </section>

        <section class="demo-get">
            <div class="container">
                <h2>Trying it</h2>
                <p class="demo-get-lead">The free plan has no time limit and needs no credit card, and the first 14 days include Premium.</p>
                <div class="demo-get-options">
                    <div class="demo-get-option">
                        <h3>On Windows</h3>
                        <p>Install it from the Microsoft Store, like any other app.</p>
                        <a href="<?= htmlspecialchars($store_url) ?>" target="_blank" rel="noopener">
                            <img src="../resources/images/badges/microsoft-store-badge-dark.svg" width="200" height="55" alt="Get Argo Books from the Microsoft Store">
                        </a>
                    </div>
                    <div class="demo-get-option">
                        <h3>On Mac or Linux</h3>
                        <p>Get it from the downloads page on our website.</p>
                        <a class="link" href="<?= htmlspecialchars($downloads_url) ?>">Go to the downloads page</a>
                    </div>
                </div>
            </div>
        </section>
    </main>

    <footer class="footer">
        <?php include __DIR__ . '/../resources/footer/footer.php'; ?>
    </footer>
</body>

</html>
