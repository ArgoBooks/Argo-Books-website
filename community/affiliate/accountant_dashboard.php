<?php
// The accountant dashboard, which index.php shows instead of the creator dashboard to members of Argo accountants.
require_once __DIR__ . '/../../accountant_functions.php';
require_once __DIR__ . '/../../resources/icons.php';
require_once __DIR__ . '/../../config/pricing.php';

$flash = $_SESSION['accountant_flash'] ?? '';
unset($_SESSION['accountant_flash']);
$error_message = '';

$activity = function (array $affiliate) use ($pdo, $env): bool {
    $stmt = $pdo->prepare('SELECT (SELECT COUNT(*) FROM referral_events WHERE source_code = ? AND environment = ?) + (SELECT COUNT(*) FROM accountant_clients WHERE affiliate_id = ? AND environment = ?)');
    $stmt->execute([$affiliate['source_code'], $env, $affiliate['id'], $env]);
    return (int) $stmt->fetchColumn() > 0;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $posted_token = $_POST['csrf_token'] ?? '';
    $action = (string) ($_POST['action'] ?? '');
    $done = null;
    if (!is_string($posted_token) || !hash_equals($_SESSION['csrf_token'] ?? '', $posted_token)) {
        $error_message = 'Your session expired. Please try again.';
    } elseif ($action === 'reward') {
        $mode = ($_POST['reward_mode'] ?? '') === 'client_discount' ? 'client_discount' : 'payout';
        [$payout_choice, $payout_error] = $mode === 'payout' ? payout_validate($_POST, $affiliate) : [null, null];
        if ($payout_error !== null) {
            $error_message = $payout_error;
        } else {
            if ($payout_choice !== null) {
                payout_save($affiliate, $payout_choice);
            }
            accountant_set_reward_mode($affiliate, $mode);
            $done = 'Saved. Your choice applies to clients who subscribe from now on.';
        }
    } elseif ($action === 'listing') {
        $listed = !empty($_POST['directory_listed']) ? 1 : 0;
        $city = mb_substr(trim(preg_replace('/[[:cntrl:]]+/', ' ', (string) ($_POST['city'] ?? '')) ?? ''), 0, 100);
        $services = mb_substr(implode(', ', accountant_list((string) ($_POST['services'] ?? ''))), 0, 500);
        $languages = mb_substr(implode(', ', accountant_list((string) ($_POST['languages'] ?? ''), 8)), 0, 255);
        $bio = mb_substr(trim(str_replace("\r", '', (string) ($_POST['bio'] ?? ''))), 0, 1500);
        $pdo->prepare('UPDATE affiliates SET directory_listed = ?, city = ?, services = ?, languages = ?, bio = ? WHERE id = ? AND environment = ?')
            ->execute([$listed, $city, $services ?: null, $languages ?: null, $bio ?: null, $affiliate['id'], $env]);
        $done = 'Your listing is saved.';
    } elseif ($action === 'code') {
        if ($activity($affiliate)) {
            $error_message = 'Your code can no longer change, because clients already use it.';
        } else {
            $error_message = accountant_change_code($affiliate, (string) ($_POST['code'] ?? '')) ?? '';
            $done = $error_message === '' ? 'Your code is changed. Your link uses it too.' : null;
        }
    } elseif ($action === 'remove_computer' && !empty($affiliate['licence_key'])) {
        $device = (string) ($_POST['device_id'] ?? '');
        $key = (string) $affiliate['licence_key'];
        $pdo->prepare('DELETE FROM accountant_licence_devices WHERE subscription_key = ? AND device_id = ?')->execute([$key, $device]);
        // The computer the key was last activated on always passes the licence check, so that mark moves to a computer still on the list.
        $next = $pdo->prepare('SELECT device_id FROM accountant_licence_devices WHERE subscription_key = ? ORDER BY last_seen_at DESC LIMIT 1');
        $next->execute([$key]);
        $pdo->prepare('UPDATE premium_subscription_keys SET device_id = ? WHERE subscription_key = ? AND device_id = ?')
            ->execute([(string) ($next->fetchColumn() ?: 'removed'), $key, $device]);
        $done = 'That computer is removed. It needs your licence key again to use accountant mode.';
    }
    if ($done !== null && $error_message === '') {
        $_SESSION['accountant_flash'] = $done;
        header('Location: index.php');
        exit;
    }
    $affiliate = get_affiliate_by_id((int) $affiliate['id'], $env);
}

$state = accountant_state_for($affiliate);
$verified = $state['state'] === 'verified';
$pending = ($affiliate['status'] ?? '') === 'pending';
$key = (string) ($affiliate['licence_key'] ?? '');
$code = accountant_code_from_source($affiliate['source_code']);
$body_label = accountant_body_label($affiliate);
$mode = $affiliate['reward_mode'] === 'client_discount' ? 'client_discount' : 'payout';
$rate_pct = affiliate_percent_label((float) $affiliate['commission_rate']);
$window = affiliate_months_label((int) $affiliate['commission_window_months']);
$hold_days = affiliate_hold_days();
$trial_days = affiliate_customer_trial_days();

if ($verified || $pending) {
    $clients = accountant_clients($affiliate);
    $counts = accountant_counts($affiliate, $clients);
    $level = accountant_refresh_level($affiliate, $counts['clients_on_premium']);
    $money = accountant_money($affiliate, $clients);
    $devices = $key !== '' ? accountant_devices($key) : [];
    $can_change_code = !$activity($affiliate);
    $stmt = $pdo->prepare('SELECT paid_at, amount, method FROM affiliate_payouts WHERE affiliate_id = ? AND environment = ? ORDER BY paid_at DESC, id DESC LIMIT 24');
    $stmt->execute([$affiliate['id'], $env]);
    $payouts = $stmt->fetchAll();
    accountant_touch($affiliate);
}

$monthly = (float) get_pricing_config()['premium_monthly_price'];
$cad = fn(float $n): string => 'CA$' . number_format($n, 2);
$day = fn(?string $date): string => $date ? date('j M Y', strtotime($date)) : '';
$via_label = ['link' => 'Your link', 'invite' => 'Invited you', 'copy' => 'Sent you books', 'kept' => 'You keep the books'];
$payout_state = payout_form_state($affiliate, $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : [], (string) $affiliate['payout_email']);
$paid_by = payout_method_label($affiliate);
$hide_offer_bar = true;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Your accountant dashboard - Argo Books</title>
    <link rel="shortcut icon" type="image/x-icon" href="../../resources/images/argo-logo/argo-icon.ico">

    <script src="../../resources/scripts/main.js"></script>

    <link rel="stylesheet" href="affiliate.css">
    <link rel="stylesheet" href="accountant.css">
    <link rel="stylesheet" href="../../resources/styles/button.css">
    <link rel="stylesheet" href="../../resources/styles/custom-colors.css">
    <link rel="stylesheet" href="../../resources/styles/link.css">
    <link rel="stylesheet" href="../../resources/header/style.css">
    <link rel="stylesheet" href="../../resources/footer/style.css">
    <?= argo_font_links('default', '    ') ?>
    <link rel="stylesheet" href="../../resources/styles/typography.css">
</head>

<body>
    <header>
        <?php include __DIR__ . '/../../resources/header/header.php'; ?>
    </header>

    <main>
        <div class="aff-hero">
            <div class="aff-hero-content">
                <h1>Your accountant dashboard</h1>
                <p><?= htmlspecialchars($affiliate['full_name'] . ', ' . $body_label . ' · ' . $affiliate['firm_name']) ?></p>
            </div>
        </div>

        <div class="aff-wrap">
            <?php if ($flash !== ''): ?><div class="aff-alert aff-alert-success"><?= htmlspecialchars($flash) ?></div><?php endif; ?>
            <?php if ($error_message !== ''): ?><div class="aff-alert aff-alert-error"><?= htmlspecialchars($error_message) ?></div><?php endif; ?>

            <?php if (!$verified && !$pending): ?>
            <section class="aff-card aff-status">
                <div class="aff-status-icon muted"><?= svg_icon('alert-circle', 26) ?></div>
                <?php if (($affiliate['status'] ?? '') === 'suspended'): ?>
                <p>Your link and code are paused. Anything you have already earned is safe. <a href="../../contact-us/" class="link">Contact us</a> if you think this is a mistake.</p>
                <?php elseif ($state['state'] === 'declined'): ?>
                <p>We could not verify your membership. Accountant mode keeps working until <strong><?= $day($state['declined_until']) ?></strong>, so you can finish the work you have open.</p>
                <?php if (!empty($affiliate['review_notes'])): ?><p class="aff-status-note"><?= htmlspecialchars((string) $affiliate['review_notes']) ?></p><?php endif; ?>
                <p class="acd-status-more">If your membership details have changed, <a href="../../contact-us/" class="link">contact us</a> and we will check again.</p>
                <?php else: ?>
                <p>We could not verify your membership, and accountant mode has ended. <a href="../../contact-us/" class="link">Contact us</a> if your details have changed and we will check again.</p>
                <?php endif; ?>
            </section>
            <?php else: ?>

            <div class="aff-linkbox acd-linkbox">
                <span class="aff-linkbox-label">Your link and code. Send the link, or tell clients the code to type in Argo Books.</span>
                <div class="aff-linkbox-row">
                    <input type="text" id="refLink" readonly value="<?= htmlspecialchars($code !== null ? accountant_referral_display($code) : '') ?>" data-copy="<?= htmlspecialchars($code !== null ? accountant_referral_url($code) : '') ?>">
                    <button type="button" class="btn btn-blue aff-copy" data-copy-from="refLink" data-label="Copy link">Copy link</button>
                    <span class="acd-code"><span>Code</span> <strong id="refCode" data-copy="<?= htmlspecialchars(strtoupper((string) $code)) ?>"><?= htmlspecialchars(strtoupper((string) $code)) ?></strong></span>
                    <button type="button" class="btn acd-btn-outline aff-copy" data-copy-from="refCode" data-label="Copy code">Copy code</button>
                </div>
                <div class="acd-verified<?= $verified ? '' : ' acd-verified-pending' ?>">
                    <?php if ($verified): ?>
                    <span class="acd-verified-mark"><?= svg_icon('shield-check', 16) ?></span>
                    <span>Verified accountant · <?= htmlspecialchars($body_label) ?>, member <?= htmlspecialchars((string) $affiliate['membership_number']) ?></span>
                    <span class="acd-level acd-level-<?= htmlspecialchars((string) $level) ?>"><?= htmlspecialchars(accountant_level_label($level)) ?></span>
                    <?php else: ?>
                    <span class="acd-verified-mark acd-waiting"><?= svg_icon('clock', 16) ?></span>
                    <span>We are checking your membership · <?= htmlspecialchars($body_label) ?>, member <?= htmlspecialchars((string) $affiliate['membership_number']) ?>. Your link and code turn on once you are verified, usually within 2 working days.</span>
                    <?php endif; ?>
                </div>
                <?php if ($can_change_code): ?>
                <details class="acd-code-change">
                    <summary>Change your code</summary>
                    <form method="POST" class="acd-inline-form">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="action" value="code">
                        <input type="text" name="code" maxlength="20" pattern="[A-Za-z0-9]{4,20}" value="<?= htmlspecialchars((string) $code) ?>" aria-label="New code">
                        <button type="submit" class="btn btn-blue">Save code</button>
                    </form>
                    <small>4 to 20 letters and digits. You can change it until the first client uses it.</small>
                </details>
                <?php endif; ?>
            </div>

            <div class="aff-stats acd-stats">
                <div class="aff-stat"><div class="aff-stat-num"><?= number_format($counts['clients_linked']) ?></div><div class="aff-stat-label">Clients linked</div></div>
                <div class="aff-stat"><div class="aff-stat-num"><?= number_format($counts['clients_on_premium']) ?></div><div class="aff-stat-label">On Premium</div></div>
                <div class="aff-stat"><div class="aff-stat-num"><?= number_format($counts['installs']) ?></div><div class="aff-stat-label">Installs through your link</div></div>
                <div class="aff-stat"><div class="aff-stat-num"><?= number_format($counts['joined_through_link']) ?></div><div class="aff-stat-label">Joined through your link</div></div>
            </div>

            <section class="aff-card acd-section">
                <h2 class="acd-title">Your reward</h2>
                <p class="aff-card-note">Choose who gets the reward for clients who join through your link or code.</p>
                <form method="POST" id="rewardForm">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="action" value="reward">
                    <div class="acd-reward">
                        <label class="acd-reward-option">
                            <input type="radio" name="reward_mode" value="payout" <?= $mode === 'payout' ? 'checked' : '' ?>>
                            <span><strong>Pay me</strong><?= htmlspecialchars($rate_pct) ?>% of what each client pays in their first <?= htmlspecialchars($window) ?>, sent by PayPal or Wise.<?= $trial_days > 0 ? ' Your clients get ' . htmlspecialchars(affiliate_customer_offer_label($trial_days)) . '.' : '' ?></span>
                        </label>
                        <label class="acd-reward-option">
                            <input type="radio" name="reward_mode" value="client_discount" <?= $mode === 'client_discount' ? 'checked' : '' ?>>
                            <span><strong>Give it to my clients instead</strong>Your clients get Premium at half price for their first 12 months, <?= $cad($monthly / 2) ?> a month instead of <?= $cad($monthly) ?>. You are not paid for them.</span>
                        </label>
                    </div>
                    <div class="acd-payout" data-mode="payout" <?= $mode === 'payout' ? '' : 'hidden' ?>>
                        <?php include __DIR__ . '/payout_form.php'; ?>
                    </div>
                    <div class="acd-reward-foot">
                        <span class="acd-payout-line" data-mode="client_discount" <?= $mode === 'client_discount' ? '' : 'hidden' ?>>Payouts are off while your clients get the reward.</span>
                        <button type="submit" class="btn btn-blue">Save</button>
                    </div>
                </form>
            </section>

            <?php if ($verified): ?>
            <?php if ($mode === 'payout' || $money['earned'] > 0): ?>
            <div class="aff-earn acd-earn">
                <div class="aff-earn-card featured">
                    <div class="aff-earn-label">Available now</div>
                    <div class="aff-earn-num"><?= $cad(max(0.0, (float) $money['owed'])) ?></div>
                    <div class="aff-earn-foot"><?= (float) $money['owed'] > 0 ? 'Paid on ' . $day($money['next_payout_date']) : 'Nothing to pay yet' ?></div>
                </div>
                <div class="aff-earn-card">
                    <div class="aff-earn-label">Pending <span class="aff-info" tabindex="0" role="button" aria-label="Why is this pending?" title="Each payment's reward is held for <?= (int) $hold_days ?> days in case the client gets a refund. After that it moves to Available.">i</span></div>
                    <div class="aff-earn-num"><?= $cad((float) $money['pending']) ?></div>
                    <div class="aff-earn-foot">Clears after <?= (int) $hold_days ?> days</div>
                </div>
                <div class="aff-earn-card">
                    <div class="aff-earn-label">Paid out</div>
                    <div class="aff-earn-num"><?= $cad((float) $money['paid']) ?></div>
                    <div class="aff-earn-foot">Of <?= $cad((float) $money['earned']) ?> earned</div>
                </div>
            </div>
            <?php endif; ?>
            <?php if ($mode === 'client_discount' || $money['saved_by_clients'] > 0): ?>
            <div class="aff-earn-card emerald acd-saved">
                <div class="aff-earn-label">Saved by your clients</div>
                <div class="aff-earn-num"><?= $cad((float) $money['saved_by_clients']) ?></div>
                <div class="aff-earn-foot">Half price in their first year, so far</div>
            </div>
            <?php endif; ?>

            <section class="aff-card acd-section">
                <div class="acd-head">
                    <h2 class="acd-title">Your level</h2>
                    <span class="acd-level acd-level-<?= htmlspecialchars((string) $level) ?>"><?= htmlspecialchars(accountant_level_label($level)) ?></span>
                </div>
                <div class="acd-progress" role="progressbar" aria-valuemin="0" aria-valuemax="<?= ACCOUNTANT_GOLD_CLIENTS ?>" aria-valuenow="<?= min(ACCOUNTANT_GOLD_CLIENTS, $counts['clients_on_premium']) ?>">
                    <span style="width: <?= round(min(1, $counts['clients_on_premium'] / ACCOUNTANT_GOLD_CLIENTS) * 100, 1) ?>%"></span>
                </div>
                <div class="acd-steps">
                    <div class="<?= $level === 'verified' ? 'is-current' : '' ?>"><strong>Verified</strong>When verified</div>
                    <div class="<?= $level === 'silver' ? 'is-current' : '' ?>"><strong>Silver</strong><?= ACCOUNTANT_SILVER_CLIENTS ?> clients on Premium</div>
                    <div class="<?= $level === 'gold' ? 'is-current' : '' ?>"><strong>Gold</strong><?= ACCOUNTANT_GOLD_CLIENTS ?> clients on Premium</div>
                </div>
                <p class="acd-level-note"><?= $counts['clients_on_premium'] === 1 ? '1 client' : $counts['clients_on_premium'] . ' clients' ?> on Premium.
                    <?php if ($level === 'gold'): ?>You are Gold: listed first in Find an Argo accountant, with the Gold badge.
                    <?php elseif ($level === 'silver'): ?>At <?= ACCOUNTANT_GOLD_CLIENTS ?> you reach Gold: listed first in Find an Argo accountant, with the Gold badge.
                    <?php else: ?>At <?= ACCOUNTANT_SILVER_CLIENTS ?> you reach Silver, listed above Verified accountants in Find an Argo accountant.<?php endif; ?></p>
            </section>
            <?php endif; ?>

            <section class="aff-card acd-section">
                <h2 class="acd-title">Your clients</h2>
                <?php if (!$clients): ?>
                <p class="aff-card-note">No clients yet. A client appears here when they join through your link or code, invite you from Argo Books, or send you a copy of their books.</p>
                <?php else: ?>
                <div class="acd-table-wrap">
                    <table class="acd-table">
                        <thead><tr><th>Client</th><th>Linked</th><th>Plan</th><th class="acd-right"><?= $mode === 'payout' ? 'Earned for you' : 'Saved by the client' ?></th></tr></thead>
                        <tbody>
                        <?php foreach ($clients as $client): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars((string) ($client['company_name'] ?: 'A client')) ?></strong><?php if (!empty($client['owner_name'])): ?><small><?= htmlspecialchars((string) $client['owner_name']) ?></small><?php endif; ?></td>
                                <td><?= htmlspecialchars($via_label[$client['linked_via']] ?? 'Linked') ?>, <?= $day($client['linked_at']) ?></td>
                                <td><?php if ($client['on_premium']): ?><span class="acd-pill acd-pill-premium"><?= htmlspecialchars(premium_plan_name((string) $client['plan_tier']) . ', ' . ($client['billing_cycle'] === 'yearly' ? 'yearly' : 'monthly')) ?></span><?php else: ?><span class="acd-pill">Free</span><?php endif; ?></td>
                                <td class="acd-right">
                                    <?php if ($client['money'] !== null): ?>
                                    <strong><?= $cad((float) $client['money']) ?></strong>
                                    <small><?= $client['reward_mode_at_start'] !== $mode ? ($client['reward_mode_at_start'] === 'payout' ? 'Earned for you, ' : 'Saved by the client, ') : '' ?>until <?= $day($client['money_until']) ?></small>
                                    <?php elseif ((int) $client['paying_before_link'] === 1): ?>
                                    <span class="acd-muted">On Premium before linking</span>
                                    <?php elseif ($client['on_premium'] && (int) $client['credited'] === 1): ?>
                                    <span class="acd-muted">Waiting for the first payment</span>
                                    <?php elseif ($client['on_premium']): ?>
                                    <span class="acd-muted">Subscribed more than <?= ACCOUNTANT_CREDIT_DAYS ?> days after linking</span>
                                    <?php else: ?>
                                    <span class="acd-muted">Not on Premium yet</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
                <p class="acd-small">Clients count toward your level once they are on Premium. The reward applies to clients who join through your link or code, or who subscribe within <?= ACCOUNTANT_CREDIT_DAYS ?> days of linking you.</p>
            </section>

            <?php if ($verified && ($mode === 'payout' || $payouts)): ?>
            <section class="aff-card acd-section">
                <div class="acd-head">
                    <h2 class="acd-title">Payouts</h2>
                    <?php if ($mode === 'payout' && (float) $money['owed'] > 0): ?><span class="acd-next">Next: <strong><?= $cad((float) $money['owed']) ?></strong> on <?= $day($money['next_payout_date']) ?></span><?php endif; ?>
                </div>
                <?php if (!$payouts): ?>
                <p class="aff-card-note">No payouts yet. Payouts go out by <?= htmlspecialchars($paid_by) ?> on the 1st of each month once a reward has cleared.</p>
                <?php else: ?>
                <div class="acd-table-wrap">
                    <table class="acd-table">
                        <thead><tr><th>Date</th><th>Sent to</th><th>Status</th><th class="acd-right">Amount</th></tr></thead>
                        <tbody>
                        <?php foreach ($payouts as $payout): ?>
                            <tr>
                                <td><?= $day($payout['paid_at']) ?></td>
                                <td><?= htmlspecialchars($payout['method'] === 'paypal' ? 'PayPal' . (payout_is_wise($affiliate) ? '' : ', ' . $affiliate['payout_email']) : ucfirst((string) $payout['method'])) ?></td>
                                <td><span class="acd-pill acd-pill-paid">Paid</span></td>
                                <td class="acd-right"><strong><?= $cad((float) $payout['amount']) ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </section>
            <?php endif; ?>

            <section class="aff-card acd-section">
                <div class="acd-head">
                    <h2 class="acd-title">Your listing in Find an Argo accountant</h2>
                    <?php if (accountant_is_listed($affiliate)): ?><a href="<?= htmlspecialchars(accountant_profile_url($affiliate)) ?>" class="link" target="_blank" rel="noopener">View your listing</a><?php endif; ?>
                </div>
                <p class="acd-listing-name"><strong><?= htmlspecialchars((string) $affiliate['firm_name']) ?></strong><?= accountant_place_label($affiliate) !== '' ? ' · ' . htmlspecialchars(accountant_place_label($affiliate)) : '' ?></p>
                <p class="acd-small"><?= htmlspecialchars(implode(' · ', array_filter([implode(', ', accountant_list($affiliate['services'])), implode(', ', accountant_list($affiliate['languages']))]))) ?: 'Add your services and languages so businesses can find you.' ?></p>
                <?php if (!$verified): ?><p class="acd-small">Your listing appears once you are verified.</p><?php elseif (!(int) $affiliate['directory_listed']): ?><p class="acd-small">Your practice is not listed at the moment.</p><?php endif; ?>
                <details class="acd-edit">
                    <summary class="btn acd-btn-outline">Edit listing</summary>
                    <form method="POST" class="acd-form">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="action" value="listing">
                        <label class="aff-terms-agree"><input type="checkbox" name="directory_listed" value="1" <?= (int) $affiliate['directory_listed'] === 1 ? 'checked' : '' ?>><span>List my practice in Find an Argo accountant. Your email address is never shown.</span></label>
                        <div class="aff-field"><label for="city">City</label><input type="text" id="city" name="city" maxlength="100" value="<?= htmlspecialchars((string) $affiliate['city']) ?>"></div>
                        <div class="aff-field"><label for="services">Services</label><input type="text" id="services" name="services" maxlength="500" placeholder="Bookkeeping, HST returns, year-end accounts, payroll" value="<?= htmlspecialchars((string) $affiliate['services']) ?>"><small>Separate them with commas.</small></div>
                        <div class="aff-field"><label for="languages">Languages</label><input type="text" id="languages" name="languages" maxlength="255" placeholder="English, French" value="<?= htmlspecialchars((string) $affiliate['languages']) ?>"></div>
                        <div class="aff-field"><label for="bio">About your practice</label><textarea id="bio" name="bio" rows="5" maxlength="1500"><?= htmlspecialchars((string) $affiliate['bio']) ?></textarea></div>
                        <button type="submit" class="btn btn-blue">Save listing</button>
                    </form>
                </details>
            </section>

            <section class="aff-card acd-section">
                <h2 class="acd-title">Your accountant licence</h2>
                <?php if ($key !== ''): ?>
                <p class="aff-card-note">Enter this key in Argo Books with the blue upgrade button at the top right. It works on up to <?= ACCOUNTANT_MAX_COMPUTERS ?> computers, and a fourth takes the place of the one used longest ago.</p>
                <div class="acd-key"><?= htmlspecialchars($key) ?></div>
                <?php if ($devices): ?>
                <ul class="acd-devices">
                    <?php foreach ($devices as $i => $device): ?>
                    <li>
                        <span><?= svg_icon('monitor', 18) ?><strong><?= htmlspecialchars((string) ($device['device_name'] ?: 'Computer ' . ($i + 1))) ?></strong><small>Last used <?= $day($device['last_seen_at']) ?></small></span>
                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="action" value="remove_computer">
                            <input type="hidden" name="device_id" value="<?= htmlspecialchars((string) $device['device_id']) ?>">
                            <button type="submit" class="acd-link-button">Remove</button>
                        </form>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
                <?php else: ?>
                <p class="aff-card-note">Your licence key is on its way. <a href="../../contact-us/" class="link">Contact us</a> if it has not arrived.</p>
                <?php endif; ?>
            </section>

            <p class="aff-fineprint">
                <?php if ($mode === 'payout'): ?>
                Figures are in CAD, before sales tax. The reward is <?= htmlspecialchars($rate_pct) ?>% of each payment in a client's first <?= htmlspecialchars($window) ?>. It is held for <?= (int) $hold_days ?> days in case of a refund, then paid on the 1st of the month by <?= htmlspecialchars(payout_summary($affiliate)) ?>.
                <?php if (payout_is_wise($affiliate)): ?>Wise converts it from CAD, and its conversion and transfer fees come out of what you receive.<?php else: ?>PayPal's currency conversion and cross-border fees come out of what you receive.<?php endif; ?>
                <?php else: ?>
                Figures are in CAD, before sales tax. Half price applies to each client's first 12 months of Premium.
                <?php endif; ?>
                See the <a href="../../legal/accountant-terms.php" target="_blank" rel="noopener" class="link">Accountant Programme Terms</a>. Questions? <a href="../../contact-us/" class="link">Contact us</a>.
            </p>
            <?php endif; ?>
        </div>
    </main>

    <footer class="footer">
        <?php include __DIR__ . '/../../resources/footer/footer.php'; ?>
    </footer>

    <script>
    (function () {
        document.querySelectorAll('[data-copy-from]').forEach(function (button) {
            button.addEventListener('click', function () {
                const source = document.getElementById(button.dataset.copyFrom);
                const text = source.dataset.copy || source.value || source.textContent;
                function copied() {
                    button.textContent = 'Copied';
                    button.classList.add('copied');
                    setTimeout(function () { button.textContent = button.dataset.label; button.classList.remove('copied'); }, 1600);
                }
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(text).then(copied);
                }
            });
        });
        const reward = document.getElementById('rewardForm');
        if (reward) {
            reward.addEventListener('change', function () {
                const mode = reward.querySelector('input[name="reward_mode"]:checked').value;
                reward.querySelectorAll('[data-mode]').forEach(function (line) { line.hidden = line.dataset.mode !== mode; });
            });
        }
    })();
    </script>
</body>

</html>
