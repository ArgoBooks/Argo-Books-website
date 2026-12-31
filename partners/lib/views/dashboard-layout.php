<?php
/**
 * The partner dashboard's page frame: header, dark band with the partner's name, tabs and footer around one tab's view.
 *
 * @var array $partner
 * @var array $partners
 * @var string $tab the page file of the open tab, such as members.php
 * @var string $contentView
 * @var array $flash ['success' => ?string, 'error' => ?string]
 */
$base = site_base_path();
$hide_offer_bar = true;
$flash ??= ['success' => null, 'error' => null];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex,nofollow">
    <title><?= pkd_e(PARTNER_DASHBOARD_TABS[$tab] . ' - ' . $partner['name']) ?> - Argo Books</title>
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
        <section class="pk-hero pkd-hero">
            <div class="pk-hero-grid"></div>
            <div class="pk-container">
                <div class="pk-hero-head">
                    <?= partner_badge_html($partner) ?>
                    <div>
                        <span class="pk-eyebrow">Partner dashboard</span>
                        <h1 class="pk-hero-title pkd-title"><?= pkd_e($partner['name']) ?></h1>
                    </div>
                    <?php if (count($partners) > 1): ?>
                    <form class="pkd-switch" method="get" action="">
                        <label class="pkd-visually-hidden" for="pkd-partner">Partner</label>
                        <select id="pkd-partner" name="partner" class="pk-select" onchange="this.form.requestSubmit()">
                            <?php foreach ($partners as $p): ?>
                            <option value="<?= (int) $p['id'] ?>"<?= (int) $p['id'] === (int) $partner['id'] ? ' selected' : '' ?>><?= pkd_e($p['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <noscript><button class="pk-btn pk-btn-ghost pk-btn-sm" type="submit">Show</button></noscript>
                    </form>
                    <?php endif; ?>
                </div>
                <nav class="pk-tabs" aria-label="Dashboard">
                    <?php foreach (PARTNER_DASHBOARD_TABS as $tabPage => $tabLabel): ?>
                    <a class="pk-tab<?= $tabPage === $tab ? ' is-active' : '' ?>" href="<?= pkd_e(partner_dashboard_link($tabPage, $partner, $partners)) ?>"<?= $tabPage === $tab ? ' aria-current="page"' : '' ?>><?= pkd_e($tabLabel) ?></a>
                    <?php endforeach; ?>
                </nav>
            </div>
        </section>

        <div class="pk-body">
            <div class="pk-container">
                <?php if ($flash['success']): ?>
                <div class="pk-note pk-note-green pkd-flash" role="status"><?= svg_icon('circle-check', 18) ?><span><?= pkd_e($flash['success']) ?></span></div>
                <?php endif; ?>
                <?php if ($flash['error']): ?>
                <div class="pk-note pk-note-red pkd-flash" role="alert"><?= svg_icon('alert-circle', 18) ?><span><?= pkd_e($flash['error']) ?></span></div>
                <?php endif; ?>

                <?php include __DIR__ . '/' . $contentView; ?>
            </div>
        </div>
    </main>

    <footer class="footer">
        <?php include __DIR__ . '/../../../resources/footer/footer.php'; ?>
    </footer>

    <script>
        document.querySelectorAll('[data-pkd-copy]').forEach(function (button) {
            button.addEventListener('click', function () {
                var input = document.getElementById(button.getAttribute('data-pkd-copy'));
                var text = input.getAttribute('data-full') || input.value;
                navigator.clipboard.writeText(text).then(function () {
                    button.textContent = 'Copied';
                    setTimeout(function () { button.textContent = 'Copy'; }, 1600);
                });
            });
        });
    </script>
</body>

</html>
