<?php
session_start();
require_once __DIR__ . '/../../db_connect.php';
require_once __DIR__ . '/../../rate_limit_helper.php';
require_once __DIR__ . '/../../accountant_functions.php';
require_once __DIR__ . '/../../country_names.php';
require_once __DIR__ . '/../../resources/icons.php';
require_once __DIR__ . '/../../partials/fonts.php';
require_once __DIR__ . '/../../resources/includes/i18n.php';

$base = site_base_path();
$db = $pdo instanceof PDO;
$user_id = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
$account = null;
if ($db && $user_id !== null) {
    $stmt = $pdo->prepare('SELECT id, username, email FROM community_users WHERE id = ?');
    $stmt->execute([$user_id]);
    $account = $stmt->fetch() ?: null;
    $existing = $account ? get_affiliate_for_user($user_id, current_environment()) : null;
    if ($existing !== null && ($existing['kind'] ?? '') === 'accountant') {
        header('Location: ' . $base . 'community/affiliate/');
        exit;
    }
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$bodies = accountant_bodies();
$invite = preg_replace('/[^A-Za-z0-9]/', '', (string) ($_GET['invite'] ?? $_POST['invite'] ?? '')) ?? '';
$invite = substr($invite, 0, 16);
$error = '';
$v = fn(string $key, string $default = '') => htmlspecialchars((string) ($_POST[$key] ?? $default));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    $country = strtoupper(substr((string) ($_POST['country'] ?? ''), 0, 2));
    if (!is_string($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Your session expired. Please try again.';
    } elseif (!empty($_POST['company_site'])) {
        $error = 'We could not send your application. Please try again.';
    } elseif (!$db) {
        $error = 'Joining is not available right now. Please try again in a few minutes.';
    } elseif (rate_limit_hit('accountant_apply_ip', get_client_ip())) {
        $error = 'Too many attempts from this network. Please try again in ' . rate_limit_wait_phrase('accountant_apply_ip') . '.';
    } else {
        $result = accountant_apply([
            'full_name' => $_POST['full_name'] ?? '',
            'firm_name' => $_POST['firm_name'] ?? '',
            'email' => $_POST['email'] ?? '',
            'phone' => $_POST['phone'] ?? '',
            'country' => $country,
            'region' => !empty($bodies[$country]['regions']) ? ($_POST['region'] ?? '') : ($_POST['region_text'] ?? ''),
            'city' => $_POST['city'] ?? '',
            'body_code' => $_POST['body_code'] ?? '',
            'body_name' => $_POST['body_name'] ?? '',
            'membership_number' => $_POST['membership_number'] ?? '',
            'website' => $_POST['website'] ?? '',
            'directory_listed' => !empty($_POST['directory_listed']),
            'agree_terms' => !empty($_POST['agree_terms']),
            'reward_mode' => $_POST['reward_mode'] ?? 'payout',
            'code' => $_POST['code'] ?? '',
            'invite_code' => $invite,
        ], $account ? (int) $account['id'] : null);
        if ($result['ok']) {
            $_SESSION['accountant_joined'] = [
                'key' => $result['licence_key'],
                'email' => strtolower(trim((string) $_POST['email'])),
                'created' => $result['created_account'],
                'signed_in' => $account !== null,
            ];
            header('Location: ' . $base . 'accountants/join/?done=1');
            exit;
        }
        $error = $result['message'];
    }
}

$joined = null;
if (isset($_GET['done']) && isset($_SESSION['accountant_joined'])) {
    $joined = $_SESSION['accountant_joined'];
    unset($_SESSION['accountant_joined']);
}

$selected_country = strtoupper((string) ($_POST['country'] ?? 'CA'));
$other_countries = $GLOBALS['__COUNTRY_NAME_MAP'];
foreach (array_keys($bodies) as $code) {
    unset($other_countries[$code]);
}
asort($other_countries);
$rate_pct = affiliate_percent_label(affiliate_commission_rate());
$months = affiliate_months_label(affiliate_commission_months());
$hide_offer_bar = true;

$bodies_json = [];
foreach ($bodies as $code => $entry) {
    $bodies_json[$code] = [
        'region_label' => $entry['region_label'] ?? 'Province or state',
        'regions' => $entry['regions'] ?? [],
        'bodies' => array_map(fn($b) => ['name' => $b['name'], 'number_label' => $b['number_label'] ?? null], $entry['bodies']),
    ];
}
$selected_entry = $bodies_json[$selected_country] ?? null;
$selected_body = (string) ($_POST['body_code'] ?? '');
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Join Argo accountants: a free Argo Books licence for accountants, bookkeepers and tax preparers in practice, with client copies, a directory listing and a reward for clients you refer.">
    <link rel="canonical" href="https://argorobots.com/accountants/join/">
    <link rel="shortcut icon" type="image/x-icon" href="<?= $base ?>resources/images/argo-logo/argo-icon.ico">
    <title>Join Argo accountants - Argo Books</title>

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
                <h1 class="aff-headline"><?= $joined ? 'You are in' : 'Join Argo accountants' ?></h1>
                <p class="aff-lede"><?= $joined ? 'Accountant mode is on. Here is your licence key.' : 'Free for accountants, bookkeepers and tax preparers in practice.' ?></p>
            </div>
        </section>

        <div class="acct-body">
            <?php if ($joined): ?>
            <div class="acct-panel acct-done">
                <h2>Your accountant licence</h2>
                <p>Open Argo Books, click the blue upgrade button at the top right and enter this key. It works on up to three computers.</p>
                <div class="acct-key"><?= htmlspecialchars((string) $joined['key']) ?></div>
                <p>We have emailed the key to <strong><?= htmlspecialchars($joined['email']) ?></strong>.<?= $joined['created'] ? ' We also made a website account for you, where your accountant dashboard lives. The email has a link to set its password.' : '' ?></p>
                <p>We check your membership by hand, usually within 2 working days. Once you are verified, your practice's own books get Premium, your referral link turns on and you can appear in Find an Argo accountant.</p>
                <div class="aff-hero-actions acct-done-actions">
                    <a href="<?= $base ?>downloads/" class="aff-btn aff-btn-primary"><span>Download Argo Books</span><?= svg_icon('arrow-right', 18) ?></a>
                    <?php if ($joined['signed_in']): ?>
                    <a href="<?= $base ?>community/affiliate/" class="aff-btn acct-btn-light">Your accountant dashboard</a>
                    <?php endif; ?>
                </div>
            </div>
            <?php else: ?>
            <form method="POST" class="acct-panel" id="joinForm" novalidate>
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="invite" value="<?= htmlspecialchars($invite) ?>">
                <div class="acct-trap" aria-hidden="true">
                    <label>Leave this empty <input type="text" name="company_site" tabindex="-1" autocomplete="off"></label>
                </div>

                <div class="acct-join-grid">
                    <aside class="acct-join-aside">
                        <h2>What you get</h2>
                        <ul class="acct-tick-list">
                            <li><?= svg_icon('circle-check', 18) ?><span>Premium for your own practice's books, free</span></li>
                            <li><?= svg_icon('circle-check', 18) ?><span>Every client in one list, with what is due next and who has the books</span></li>
                            <li><?= svg_icon('circle-check', 18) ?><span>Work in a copy of a client's books and send your changes back</span></li>
                            <li><?= svg_icon('circle-check', 18) ?><span>A listing in Find an Argo accountant, where businesses look for help</span></li>
                            <li><?= svg_icon('circle-check', 18) ?><span><?= htmlspecialchars($rate_pct) ?>% of what each client you refer pays in their first <?= htmlspecialchars($months) ?>, or half price for them instead</span></li>
                        </ul>
                        <h2>How it works</h2>
                        <ol class="acct-num-list">
                            <li><span>Join here. Client copies open straight away.</span></li>
                            <li><span>We check your membership by hand.</span></li>
                            <li><span>Once verified, share your link and get listed.</span></li>
                        </ol>
                    </aside>

                    <div class="acct-join-form">
                        <?php if ($error !== ''): ?><div class="acct-alert acct-alert-error" role="alert"><?= htmlspecialchars($error) ?></div><?php endif; ?>
                        <?php if ($invite !== ''): ?><div class="acct-alert acct-alert-success">A client invited you. Join with the email they used and they appear in your client list.</div><?php endif; ?>
                        <div class="acct-form-grid">
                            <div class="acct-field">
                                <label for="full_name">Full name</label>
                                <input type="text" id="full_name" name="full_name" required maxlength="150" autocomplete="name" value="<?= $v('full_name') ?>">
                            </div>
                            <div class="acct-field">
                                <label for="firm_name">Firm name</label>
                                <input type="text" id="firm_name" name="firm_name" required maxlength="200" autocomplete="organization" value="<?= $v('firm_name') ?>">
                            </div>
                            <div class="acct-field">
                                <label for="email">Work email</label>
                                <input type="email" id="email" name="email" required maxlength="255" autocomplete="email" value="<?= $v('email', (string) ($account['email'] ?? '')) ?>">
                            </div>
                            <div class="acct-field">
                                <label for="phone">Phone <span class="acct-optional">(optional)</span></label>
                                <input type="tel" id="phone" name="phone" maxlength="40" autocomplete="tel" value="<?= $v('phone') ?>">
                            </div>
                            <div class="acct-field">
                                <label for="country">Country</label>
                                <select id="country" name="country" required>
                                    <?php foreach ($bodies as $code => $entry): ?>
                                    <option value="<?= $code ?>" <?= $code === $selected_country ? 'selected' : '' ?>><?= htmlspecialchars($entry['name']) ?></option>
                                    <?php endforeach; ?>
                                    <optgroup label="Other countries">
                                        <?php foreach ($other_countries as $code => $name): ?>
                                        <option value="<?= htmlspecialchars($code) ?>" <?= $code === $selected_country ? 'selected' : '' ?>><?= htmlspecialchars($name) ?></option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                </select>
                            </div>
                            <div class="acct-field">
                                <label for="region" id="regionLabel"><?= htmlspecialchars($selected_entry['region_label'] ?? 'Province, state or region') ?><?= $selected_entry ? '' : ' <span class="acct-optional">(optional)</span>' ?></label>
                                <select id="region" name="region" <?= $selected_entry ? '' : 'hidden disabled' ?>>
                                    <?php foreach ($selected_entry['regions'] ?? [] as $code => $name): ?>
                                    <option value="<?= htmlspecialchars($code) ?>" <?= ($code === ($_POST['region'] ?? '')) ? 'selected' : '' ?>><?= htmlspecialchars($name) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <input type="text" id="regionText" name="region_text" maxlength="100" value="<?= $v('region_text') ?>" <?= $selected_entry ? 'hidden disabled' : '' ?>>
                            </div>
                            <div class="acct-field">
                                <label for="body_code">Professional body</label>
                                <select id="body_code" name="body_code" required>
                                    <?php foreach ($selected_entry['bodies'] ?? [] as $code => $b): ?>
                                    <option value="<?= htmlspecialchars($code) ?>" <?= $code === $selected_body ? 'selected' : '' ?>><?= htmlspecialchars($b['name']) ?></option>
                                    <?php endforeach; ?>
                                    <option value="other" <?= $selected_body === 'other' ? 'selected' : '' ?>>Another professional body</option>
                                    <option value="bookkeeping-business" <?= $selected_body === 'bookkeeping-business' ? 'selected' : '' ?>>A registered bookkeeping business</option>
                                </select>
                            </div>
                            <div class="acct-field">
                                <label for="membership_number" id="numberLabel">Membership number</label>
                                <input type="text" id="membership_number" name="membership_number" required maxlength="100" value="<?= $v('membership_number') ?>">
                            </div>
                            <div class="acct-field acct-field-wide" id="bodyNameField" <?= $selected_body === 'other' ? '' : 'hidden' ?>>
                                <label for="body_name">Name of your professional body</label>
                                <input type="text" id="body_name" name="body_name" maxlength="150" value="<?= $v('body_name') ?>">
                                <small>Bodies without a public register: we will ask you for a copy of your membership certificate.</small>
                            </div>
                            <div class="acct-field">
                                <label for="city">City <span class="acct-optional">(for your listing)</span></label>
                                <input type="text" id="city" name="city" maxlength="100" autocomplete="address-level2" value="<?= $v('city') ?>">
                            </div>
                            <div class="acct-field">
                                <label for="website">Website or LinkedIn <span class="acct-optional">(optional)</span></label>
                                <input type="text" id="website" name="website" maxlength="500" autocomplete="url" value="<?= $v('website') ?>">
                            </div>

                            <div class="acct-field acct-field-wide">
                                <label>Your reward for clients you refer</label>
                                <div class="acct-reward-pick">
                                    <label class="acct-reward-option">
                                        <input type="radio" name="reward_mode" value="payout" <?= ($_POST['reward_mode'] ?? 'payout') !== 'client_discount' ? 'checked' : '' ?>>
                                        <span><strong>Pay me</strong><?= htmlspecialchars($rate_pct) ?>% of what each client pays in their first <?= htmlspecialchars($months) ?>, sent by PayPal or Wise.</span>
                                    </label>
                                    <label class="acct-reward-option">
                                        <input type="radio" name="reward_mode" value="client_discount" <?= ($_POST['reward_mode'] ?? '') === 'client_discount' ? 'checked' : '' ?>>
                                        <span><strong>Give it to my clients</strong>Your clients get Premium at half price for their first year.</span>
                                    </label>
                                </div>
                                <small>You can change this any time in your accountant dashboard.</small>
                            </div>

                            <div class="acct-field acct-field-wide">
                                <label class="acct-check">
                                    <input type="checkbox" name="directory_listed" value="1" <?= ($_SERVER['REQUEST_METHOD'] !== 'POST' || !empty($_POST['directory_listed'])) ? 'checked' : '' ?>>
                                    <span>List my practice in Find an Argo accountant<small>Businesses near you can find you and send a message. Your email address is never shown.</small></span>
                                </label>
                            </div>
                            <div class="acct-field acct-field-wide">
                                <label class="acct-check">
                                    <input type="checkbox" name="agree_terms" value="1" required <?= !empty($_POST['agree_terms']) ? 'checked' : '' ?>>
                                    <span>I agree to the <a href="<?= $base ?>legal/accountant-terms.php" target="_blank" rel="noopener" class="link">Accountant Programme Terms</a></span>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="acct-form-foot">
                    <span>We check your membership by hand, usually within 2 working days. You can open clients' copies straight away.</span>
                    <button type="submit" class="aff-btn aff-btn-primary">Join free</button>
                </div>
            </form>
            <?php endif; ?>
        </div>
    </main>

    <footer class="footer">
        <?php include __DIR__ . '/../../resources/footer/footer.php'; ?>
    </footer>

    <script>
    (function () {
        const data = <?= json_encode($bodies_json, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
        const country = document.getElementById('country');
        if (!country) return;
        const region = document.getElementById('region');
        const regionText = document.getElementById('regionText');
        const regionLabel = document.getElementById('regionLabel');
        const body = document.getElementById('body_code');
        const bodyNameField = document.getElementById('bodyNameField');
        const numberLabel = document.getElementById('numberLabel');

        function option(value, text) {
            const o = document.createElement('option');
            o.value = value;
            o.textContent = text;
            return o;
        }

        function fillCountry() {
            const entry = data[country.value] || null;
            region.replaceChildren();
            if (entry && Object.keys(entry.regions).length) {
                Object.entries(entry.regions).forEach(([code, name]) => region.appendChild(option(code, name)));
                region.hidden = region.disabled = false;
                regionText.hidden = regionText.disabled = true;
                regionLabel.textContent = entry.region_label;
            } else {
                region.hidden = region.disabled = true;
                regionText.hidden = regionText.disabled = false;
                regionLabel.textContent = 'Province, state or region (optional)';
            }
            body.replaceChildren();
            Object.entries(entry ? entry.bodies : {}).forEach(([code, b]) => body.appendChild(option(code, b.name)));
            body.appendChild(option('other', 'Another professional body'));
            body.appendChild(option('bookkeeping-business', 'A registered bookkeeping business'));
            fillBody();
        }

        function fillBody() {
            const entry = data[country.value] || null;
            const chosen = entry && entry.bodies[body.value] ? entry.bodies[body.value] : null;
            bodyNameField.hidden = body.value !== 'other';
            numberLabel.textContent = body.value === 'bookkeeping-business' ? 'Business registration number'
                : (chosen && chosen.number_label ? chosen.number_label : 'Membership number');
        }

        // A Canadian CPA belongs to their province's body, so choosing the province picks it.
        region.addEventListener('change', function () {
            const match = 'ca-cpa-' + (region.value === 'NU' ? 'nt' : region.value.toLowerCase());
            if (country.value === 'CA' && body.value.startsWith('ca-cpa-') && body.querySelector('option[value="' + match + '"]')) {
                body.value = match;
                fillBody();
            }
        });
        country.addEventListener('change', fillCountry);
        body.addEventListener('change', fillBody);
        fillBody();
    })();
    </script>
</body>

</html>
