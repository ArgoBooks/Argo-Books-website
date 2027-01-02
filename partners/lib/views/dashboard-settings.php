<?php
/**
 * The Settings tab: who gets the monthly report, and the offer as it stands.
 *
 * @var array $partner
 * @var array $partners
 * @var ?array $lastSend
 */
$base = site_base_path();
$status = ['draft' => 'Not published yet', 'live' => 'Live', 'ended' => 'Ended'][$partner['status']] ?? $partner['status'];
?>
<div class="pk-grid-main">
    <section class="pk-card">
        <h2 class="pk-card-title">Monthly report</h2>
        <p class="pk-card-sub">On the 1st of each month we email last month's visits, claims, installs and paying members, with the totals to date and a CSV.</p>
        <form method="post" action="<?= pkd_e(partner_dashboard_link('settings.php', $partner, $partners)) ?>" class="pkd-form">
            <input type="hidden" name="csrf_token" value="<?= pkd_e($_SESSION['csrf_token'] ?? '') ?>">
            <input type="hidden" name="action" value="report">
            <div class="pk-field">
                <label class="pk-label" for="pkd-report-name">Name</label>
                <input class="pk-input" id="pkd-report-name" type="text" name="report_name" maxlength="100" value="<?= pkd_e($partner['report_name']) ?>" autocomplete="name">
            </div>
            <div class="pk-field">
                <label class="pk-label" for="pkd-report-email">Email</label>
                <input class="pk-input" id="pkd-report-email" type="email" name="report_email" maxlength="255" value="<?= pkd_e($partner['report_email']) ?>" autocomplete="email">
                <p class="pk-help">One address. A shared inbox works well if more than one person reads it.</p>
            </div>
            <div class="pk-field">
                <label class="pk-check"><input type="checkbox" name="report_enabled" value="1"<?= (int) $partner['report_enabled'] === 1 ? ' checked' : '' ?>> Send the monthly report</label>
            </div>
            <div class="pk-field">
                <button class="pk-btn pk-btn-primary" type="submit">Save</button>
            </div>
        </form>
    </section>

    <div class="pk-stack">
        <section class="pk-card">
            <h2 class="pk-card-title">Your offer</h2>
            <dl class="pk-kv pkd-kv-tight">
                <dt>Members get</dt>
                <dd><?= (int) $partner['offer_months'] ?> months of <?= pkd_e(premium_plan_name((string) $partner['plan_tier'])) ?> free</dd>
                <dt>Page</dt>
                <dd><?= pkd_e($status) ?><?php if ($partner['launched_at']): ?> since <?= pkd_e(date('j F Y', strtotime($partner['launched_at']))) ?><?php endif; ?></dd>
                <dt>Last report</dt>
                <dd><?= pkd_e(partner_report_send_text($lastSend)) ?></dd>
            </dl>
        </section>
        <section class="pk-card">
            <h2 class="pk-card-title">Something else to change?</h2>
            <p class="pk-card-sub pkd-plain">The offer, your page's wording, your badge and who can open this dashboard are set by us. Write to us and we'll change them.</p>
            <a class="pk-btn pk-btn-outline pk-btn-sm pkd-contact" href="<?= $base ?>contact-us/">Contact us</a>
        </section>
    </div>
</div>
