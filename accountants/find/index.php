<?php
session_start();
require_once __DIR__ . '/../../db_connect.php';
require_once __DIR__ . '/../../accountant_functions.php';
require_once __DIR__ . '/../../resources/icons.php';
require_once __DIR__ . '/../../partials/fonts.php';
require_once __DIR__ . '/../../resources/includes/i18n.php';

$base = site_base_path();
$bodies = accountant_bodies();
$text = fn(string $key, int $max) => mb_substr(trim((string) ($_GET[$key] ?? '')), 0, $max);
$filters = [
    'country' => isset($bodies[strtoupper((string) ($_GET['country'] ?? ''))]) ? strtoupper((string) $_GET['country']) : '',
    'region' => $text('region', 100),
    'city' => $text('city', 100),
    'service' => $text('service', 60),
    'language' => $text('language', 60),
];
if ($filters['country'] === '' || !isset($bodies[$filters['country']]['regions'][$filters['region']])) {
    $filters['region'] = '';
}
$searched = implode('', $filters) !== '';
$results = $pdo instanceof PDO ? accountant_directory($filters) : [];

$regions_json = array_map(fn($entry) => $entry['regions'] ?? [], $bodies);
$hide_offer_bar = true;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Find an accountant, bookkeeper or tax preparer who works with Argo Books. Every listed practice has had its professional membership checked.">
    <meta property="og:title" content="Find an Argo accountant">
    <meta property="og:description" content="Accountants, bookkeepers and tax preparers who work with Argo Books, with their membership checked.">
    <meta property="og:url" content="https://argorobots.com/accountants/find/">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Argo Books">
    <link rel="canonical" href="https://argorobots.com/accountants/find/">
    <?php if ($searched): ?><meta name="robots" content="noindex, follow"><?php endif; ?>
    <link rel="shortcut icon" type="image/x-icon" href="<?= $base ?>resources/images/argo-logo/argo-icon.ico">
    <title>Find an Argo accountant - Argo Books</title>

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
        <?php include __DIR__ . '/../../resources/header/header.php'; ?>
    </header>

    <main>
        <section class="aff-hero acct-hero-compact">
            <div class="aff-hero-grid" aria-hidden="true"></div>
            <div class="aff-hero-inner">
                <p class="acct-eyebrow">Argo accountants</p>
                <h1 class="aff-headline">Find an Argo accountant</h1>
                <p class="aff-lede">Accountants, bookkeepers and tax preparers who work with Argo Books. We check every practice's membership by hand before it is listed.</p>
            </div>
        </section>

        <div class="acct-body">
            <form method="GET" action="<?= $base ?>accountants/find/" class="acct-panel acct-filter">
                <div class="acct-field">
                    <label for="country">Country</label>
                    <select id="country" name="country">
                        <option value="">Any country</option>
                        <?php foreach ($bodies as $code => $entry): ?>
                        <option value="<?= $code ?>" <?= $filters['country'] === $code ? 'selected' : '' ?>><?= htmlspecialchars($entry['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="acct-field">
                    <label for="region">Province or state</label>
                    <select id="region" name="region">
                        <option value="">Anywhere</option>
                        <?php foreach ($bodies[$filters['country']]['regions'] ?? [] as $code => $name): ?>
                        <option value="<?= htmlspecialchars($code) ?>" <?= $filters['region'] === $code ? 'selected' : '' ?>><?= htmlspecialchars($name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="acct-field">
                    <label for="city">City</label>
                    <input type="text" id="city" name="city" maxlength="100" value="<?= htmlspecialchars($filters['city']) ?>">
                </div>
                <div class="acct-field">
                    <label for="service">Service</label>
                    <input type="text" id="service" name="service" maxlength="60" placeholder="Payroll, year end" value="<?= htmlspecialchars($filters['service']) ?>">
                </div>
                <div class="acct-field">
                    <label for="language">Language</label>
                    <input type="text" id="language" name="language" maxlength="60" placeholder="English" value="<?= htmlspecialchars($filters['language']) ?>">
                </div>
                <button type="submit" class="aff-btn aff-btn-primary"><?= svg_icon('search', 18) ?><span>Search</span></button>
            </form>

            <?php if ($results): ?>
            <p class="acct-results-head"><?= count($results) === 1 ? '1 practice' : count($results) . ' practices' ?><?= $searched ? ' match your search' : '' ?>. Gold accountants are listed first.</p>
            <div class="acct-results">
                <?php foreach ($results as $acct): ?>
                <?php $level = $acct['level'] ?: 'verified'; $services = accountant_list($acct['services'], 4); $languages = accountant_list($acct['languages'], 4); ?>
                <a class="acct-result<?= $level === 'gold' ? ' acct-result-gold' : '' ?>" href="<?= $base ?>accountants/find/<?= rawurlencode((string) $acct['directory_slug']) ?>/">
                    <span><span class="acct-level-badge acct-level-<?= $level ?>"><?= svg_icon('circle-check', 14) ?> <?= htmlspecialchars(accountant_level_label($level)) ?></span></span>
                    <h3><?= htmlspecialchars((string) $acct['firm_name']) ?></h3>
                    <p class="acct-result-name"><?= htmlspecialchars((string) $acct['full_name']) ?>, <?= htmlspecialchars(accountant_body_label($acct)) ?></p>
                    <span class="acct-result-meta">
                        <?php if (accountant_place_label($acct) !== ''): ?><span><?= svg_icon('map-pin', 14) ?><?= htmlspecialchars(accountant_place_label($acct)) ?></span><?php endif; ?>
                        <?php if ($services): ?><span><?= svg_icon('clipboard-check', 14) ?><?= htmlspecialchars(implode(', ', $services)) ?></span><?php endif; ?>
                        <?php if ($languages): ?><span><?= svg_icon('globe', 14) ?><?= htmlspecialchars(implode(', ', $languages)) ?></span><?php endif; ?>
                    </span>
                    <span class="acct-result-more">View profile <?= svg_icon('arrow-right', 16) ?></span>
                </a>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
            <div class="acct-panel acct-empty">
                <h2><?= $searched ? 'No practices match your search yet' : 'No practices are listed yet' ?></h2>
                <p><?= $searched ? 'Try a wider search, such as the whole province or state.' : 'Practices appear here once we have checked their membership.' ?> If you already have an accountant, ask them to join Argo accountants. It is free.</p>
            </div>
            <?php endif; ?>

            <p class="acct-directory-note">Are you an accountant, bookkeeper or tax preparer? <a href="<?= $base ?>accountants/" class="link">Join Argo accountants</a> to be listed here, free.</p>
        </div>
    </main>

    <footer class="footer">
        <?php include __DIR__ . '/../../resources/footer/footer.php'; ?>
    </footer>

    <script>
    (function () {
        const regions = <?= json_encode($regions_json, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
        const country = document.getElementById('country');
        const region = document.getElementById('region');
        country.addEventListener('change', function () {
            region.replaceChildren(new Option('Anywhere', ''));
            Object.entries(regions[country.value] || {}).forEach(([code, name]) => region.appendChild(new Option(name, code)));
        });
    })();
    </script>
</body>

</html>
