<?php
/**
 * The page an account with no partner sees instead of the dashboard.
 */
$base = site_base_path();
$hide_offer_bar = true;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex,nofollow">
    <title>Partner dashboard - Argo Books</title>
    <link rel="shortcut icon" type="image/x-icon" href="<?= $base ?>resources/images/argo-logo/argo-icon.ico">

    <script src="<?= $base ?>resources/scripts/main.js"></script>

    <?= argo_font_links('dashboard', '    ') ?>
    <link rel="stylesheet" href="<?= $base ?>resources/styles/custom-colors.css">
    <link rel="stylesheet" href="<?= $base ?>resources/styles/button.css">
    <link rel="stylesheet" href="<?= $base ?>resources/header/style.css">
    <link rel="stylesheet" href="<?= $base ?>resources/footer/style.css">
    <link rel="stylesheet" href="<?= $base ?>partners/style.css">
    <link rel="stylesheet" href="<?= $base ?>partners/dashboard/style.css">
</head>

<body class="pk-page">
    <header>
        <?php include __DIR__ . '/../../../resources/header/header.php'; ?>
    </header>

    <main>
        <section class="pk-hero pk-hero-plain">
            <div class="pk-hero-grid"></div>
            <div class="pk-container-narrow">
                <span class="pk-eyebrow">Partner dashboard</span>
                <h1 class="pk-hero-title pkd-title">This account isn't linked to a partner</h1>
                <p class="pk-hero-sub">The dashboard opens for the Argo Books accounts a partner organisation asks us to link. If your organisation runs an offer with us, write to us from this account's email and we'll link it.</p>
                <div class="pkd-none-actions">
                    <a class="pk-btn pk-btn-primary" href="<?= $base ?>contact-us/">Contact us</a>
                    <a class="pk-btn pk-btn-ghost" href="<?= $base ?>community/users/profile.php">Your account</a>
                </div>
            </div>
        </section>
    </main>

    <footer class="footer">
        <?php include __DIR__ . '/../../../resources/footer/footer.php'; ?>
    </footer>
</body>

</html>
