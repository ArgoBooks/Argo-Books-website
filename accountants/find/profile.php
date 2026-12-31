<?php
session_start();
require_once __DIR__ . '/../../db_connect.php';
require_once __DIR__ . '/../../rate_limit_helper.php';
require_once __DIR__ . '/../../accountant_functions.php';
require_once __DIR__ . '/../../resources/icons.php';
require_once __DIR__ . '/../../partials/fonts.php';
require_once __DIR__ . '/../../resources/includes/i18n.php';

$base = site_base_path();
$slug = preg_replace('/[^a-z0-9-]/', '', strtolower((string) ($_GET['slug'] ?? ''))) ?? '';
$acct = $slug !== '' && $pdo instanceof PDO ? accountant_by_slug($slug) : null;
if ($acct === null || !accountant_is_listed($acct)) {
    http_response_code(404);
    $acct = null;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$clean = fn(string $key, int $max) => mb_substr(trim(preg_replace('/[[:cntrl:]]+/', ' ', (string) ($_POST[$key] ?? '')) ?? ''), 0, $max);
$error = '';
$sent = !empty($_SESSION['accountant_contact_sent']) && $_SESSION['accountant_contact_sent'] === $slug;
unset($_SESSION['accountant_contact_sent']);

if ($acct !== null && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    $name = $clean('name', 150);
    $email = strtolower($clean('email', 255));
    $business = $clean('business', 200);
    $message = mb_substr(trim(str_replace("\r", '', (string) ($_POST['message'] ?? ''))), 0, 4000);
    if (!is_string($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Your session expired. Please try again.';
    } elseif (!empty($_POST['company_site'])) {
        $error = 'We could not send your message. Please try again.';
    } elseif ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($message) < 10) {
        $error = 'Enter your name, your email and a short message.';
    } elseif (rate_limit_hit('accountant_contact_ip', get_client_ip()) || rate_limit_hit('accountant_contact_to', (string) $acct['id'])) {
        $error = 'Too many messages have been sent from here. Please try again later.';
    } else {
        require_once __DIR__ . '/../../accountant_emails.php';
        if (send_accountant_contact_email($acct, accountant_account_email($acct), $name, $email, $business, $message)) {
            $_SESSION['accountant_contact_sent'] = $slug;
            header('Location: ' . $base . 'accountants/find/' . rawurlencode($slug) . '/#contact');
            exit;
        }
        $error = 'We could not send your message just now. Please try again in a few minutes.';
    }
}

$hide_offer_bar = true;
if ($acct !== null) {
    $level = $acct['level'] ?: 'verified';
    $place = accountant_place_label($acct);
    $services = accountant_list($acct['services']);
    $languages = accountant_list($acct['languages']);
    $body_label = accountant_body_label($acct);
    $title = $acct['firm_name'] . ($place !== '' ? ', ' . $place : '') . ' - Find an Argo accountant';
    $description = $acct['firm_name'] . ': ' . $acct['full_name'] . ', ' . $body_label . ($place !== '' ? ', in ' . $place : '') . '. Works with Argo Books, membership checked by Argo.';
    $url = accountant_profile_url($acct);
    $schema = [
        '@context' => 'https://schema.org',
        '@type' => 'AccountingService',
        'name' => $acct['firm_name'],
        'url' => $url,
        'address' => array_filter([
            '@type' => 'PostalAddress',
            'addressLocality' => $acct['city'] ?: null,
            'addressRegion' => $acct['region'] ?: null,
            'addressCountry' => $acct['country'] ?: null,
        ]),
        'knowsLanguage' => $languages ?: null,
    ];
    $first = trim(explode(' ', (string) $acct['full_name'])[0]) ?: 'The accountant';
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php if ($acct !== null): ?>
    <meta name="description" content="<?= htmlspecialchars($description) ?>">
    <meta property="og:title" content="<?= htmlspecialchars($acct['firm_name']) ?>">
    <meta property="og:description" content="<?= htmlspecialchars($description) ?>">
    <meta property="og:url" content="<?= htmlspecialchars($url) ?>">
    <meta property="og:type" content="profile">
    <meta property="og:site_name" content="Argo Books">
    <link rel="canonical" href="<?= htmlspecialchars($url) ?>">
    <script type="application/ld+json"><?= json_encode(array_filter($schema), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) ?></script>
    <title><?= htmlspecialchars($title) ?></title>
    <?php else: ?>
    <meta name="robots" content="noindex">
    <title>Practice not found - Find an Argo accountant</title>
    <?php endif; ?>
    <link rel="shortcut icon" type="image/x-icon" href="<?= $base ?>resources/images/argo-logo/argo-icon.ico">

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
                <?php if ($acct !== null): ?>
                <p class="acct-hero-badge"><span class="acct-level-badge acct-level-<?= $level ?>"><?= svg_icon('circle-check', 14) ?> <?= htmlspecialchars(accountant_level_label($level)) ?> Argo accountant</span></p>
                <h1 class="aff-headline"><?= htmlspecialchars((string) $acct['firm_name']) ?></h1>
                <p class="aff-lede"><?= htmlspecialchars($acct['full_name'] . ', ' . $body_label . ($place !== '' ? ' · ' . $place : '')) ?></p>
                <?php else: ?>
                <h1 class="aff-headline">This practice is not listed</h1>
                <p class="aff-lede">It may have left the directory. Find another practice near you.</p>
                <?php endif; ?>
            </div>
        </section>

        <div class="acct-body">
            <?php if ($acct === null): ?>
            <div class="acct-panel acct-empty">
                <p><a href="<?= $base ?>accountants/find/" class="aff-btn aff-btn-primary"><span>Find an Argo accountant</span><?= svg_icon('arrow-right', 18) ?></a></p>
            </div>
            <?php else: ?>
            <div class="acct-profile-grid">
                <div class="acct-panel acct-profile-main">
                    <?php if (trim((string) $acct['bio']) !== ''): ?>
                    <h2>About the practice</h2>
                    <p><?= htmlspecialchars((string) $acct['bio']) ?></p>
                    <?php endif; ?>
                    <?php if ($services): ?>
                    <h2>Services</h2>
                    <div class="acct-tags"><?php foreach ($services as $item): ?><span class="acct-tag"><?= htmlspecialchars($item) ?></span><?php endforeach; ?></div>
                    <?php endif; ?>
                    <?php if ($languages): ?>
                    <h2>Languages</h2>
                    <div class="acct-tags"><?php foreach ($languages as $item): ?><span class="acct-tag"><?= htmlspecialchars($item) ?></span><?php endforeach; ?></div>
                    <?php endif; ?>
                    <dl class="acct-facts">
                        <dt>Professional body</dt>
                        <dd><?= htmlspecialchars($body_label) ?></dd>
                        <?php if (!empty($acct['verified_at'])): ?>
                        <dt>Membership checked</dt>
                        <dd><?= date('j M Y', strtotime((string) $acct['verified_at'])) ?></dd>
                        <?php endif; ?>
                        <?php if ($place !== ''): ?>
                        <dt>Location</dt>
                        <dd><?= htmlspecialchars($place) ?></dd>
                        <?php endif; ?>
                        <?php if (!empty($acct['website'])): ?>
                        <dt>Website</dt>
                        <dd><a href="<?= htmlspecialchars((string) $acct['website']) ?>" class="link" target="_blank" rel="nofollow noopener"><?= htmlspecialchars(preg_replace('#^https?://(www\.)?#i', '', rtrim((string) $acct['website'], '/'))) ?></a></dd>
                        <?php endif; ?>
                        <dt>Level</dt>
                        <dd><?= htmlspecialchars(accountant_level_label($level)) ?></dd>
                    </dl>
                </div>

                <form method="POST" action="#contact" class="acct-panel acct-contact" id="contact">
                    <h2>Contact <?= htmlspecialchars($first) ?></h2>
                    <p>Your message goes to <?= htmlspecialchars($first) ?> by email, and they reply to you directly.</p>
                    <?php if ($sent): ?>
                    <div class="acct-alert acct-alert-success" role="status">Your message is on its way. <?= htmlspecialchars($first) ?> will reply to you by email.</div>
                    <?php else: ?>
                    <?php if ($error !== ''): ?><div class="acct-alert acct-alert-error" role="alert"><?= htmlspecialchars($error) ?></div><?php endif; ?>
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                    <div class="acct-trap" aria-hidden="true">
                        <label>Leave this empty <input type="text" name="company_site" tabindex="-1" autocomplete="off"></label>
                    </div>
                    <div class="acct-field">
                        <label for="name">Your name</label>
                        <input type="text" id="name" name="name" required maxlength="150" autocomplete="name" value="<?= htmlspecialchars($clean('name', 150)) ?>">
                    </div>
                    <div class="acct-field">
                        <label for="email">Your email</label>
                        <input type="email" id="email" name="email" required maxlength="255" autocomplete="email" value="<?= htmlspecialchars($clean('email', 255)) ?>">
                    </div>
                    <div class="acct-field">
                        <label for="business">Business name <span class="acct-optional">(optional)</span></label>
                        <input type="text" id="business" name="business" maxlength="200" autocomplete="organization" value="<?= htmlspecialchars($clean('business', 200)) ?>">
                    </div>
                    <div class="acct-field">
                        <label for="message">How can they help?</label>
                        <textarea id="message" name="message" rows="5" required maxlength="4000"><?= htmlspecialchars((string) ($_POST['message'] ?? '')) ?></textarea>
                    </div>
                    <button type="submit" class="aff-btn aff-btn-primary"><?= svg_icon('send', 18) ?><span>Send message</span></button>
                    <?php endif; ?>
                </form>
            </div>
            <p class="acct-directory-note"><a href="<?= $base ?>accountants/find/" class="link">Back to Find an Argo accountant</a></p>
            <?php endif; ?>
        </div>
    </main>

    <footer class="footer">
        <?php include __DIR__ . '/../../resources/footer/footer.php'; ?>
    </footer>
</body>

</html>
