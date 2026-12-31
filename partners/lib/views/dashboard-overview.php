<?php
/**
 * The Overview tab.
 *
 * @var array $partner
 * @var array $partners
 * @var array $stats from partner_stats()
 * @var array $monthRows from partner_monthly_rows()
 * @var array $totals from partner_month_totals()
 * @var ?array $lastSend from partner_last_report_send()
 * @var ?array $latestUpload from member_list_latest_upload()
 * @var array $recentClaims partner_claim_display() rows
 */
$link = fn(string $page, array $query = []) => pkd_e(partner_dashboard_link($page, $partner, $partners, $query));
$pageUrl = partner_page_url($partner);
$trackingUrl = partner_tracking_url($partner);
?>
<section class="pk-card">
    <div class="pk-grid-2">
        <div>
            <label class="pk-label" for="pkd-page-link">Your members' page</label>
            <div class="pk-copy">
                <input id="pkd-page-link" type="text" readonly value="<?= pkd_e(partner_display_url($pageUrl)) ?>" data-full="<?= pkd_e($pageUrl) ?>">
                <button type="button" class="pk-btn pk-btn-outline" data-pkd-copy="pkd-page-link">Copy</button>
            </div>
            <p class="pk-help">Put this on your member benefits page. It has the offer and the claim form.</p>
        </div>
        <div>
            <label class="pk-label" for="pkd-tracking-link">Tracking link</label>
            <div class="pk-copy">
                <input id="pkd-tracking-link" type="text" readonly value="<?= pkd_e(partner_display_url($trackingUrl)) ?>" data-full="<?= pkd_e($trackingUrl) ?>">
                <button type="button" class="pk-btn pk-btn-outline" data-pkd-copy="pkd-tracking-link">Copy</button>
            </div>
            <p class="pk-help">For newsletters and posts. Visits through either link count below.</p>
        </div>
    </div>
</section>

<div class="pk-grid-4 pkd-stats">
    <div class="pk-stat">
        <div class="pk-stat-label">Members who claimed</div>
        <div class="pk-stat-value"><?= number_format($stats['claimed']) ?></div>
        <p class="pk-stat-note">
            <?php if ($stats['members'] > 0): ?>
            <strong><?= number_format($stats['share'], 1) ?>%</strong> of the <?= number_format($stats['members']) ?> members on your list
            <?php else: ?>
            Claims since your page went live
            <?php endif; ?>
        </p>
    </div>
    <div class="pk-stat">
        <div class="pk-stat-label">Installed</div>
        <div class="pk-stat-value"><?= number_format($stats['installed']) ?></div>
        <p class="pk-stat-note">Members who entered their key in Argo Books</p>
    </div>
    <div class="pk-stat">
        <div class="pk-stat-label">Paying members</div>
        <div class="pk-stat-value"><?= number_format($stats['paying']) ?></div>
        <p class="pk-stat-note">On paid Premium now.<?php if ($stats['free_years_end_from']): ?> Free years end from <?= pkd_e(date('F Y', strtotime($stats['free_years_end_from']))) ?>.<?php endif; ?></p>
    </div>
    <div class="pk-stat">
        <div class="pk-stat-label">Visits</div>
        <div class="pk-stat-value"><?= number_format($stats['visits']) ?></div>
        <p class="pk-stat-note">To your page and tracking link since <?= pkd_e(date('j F Y', strtotime($stats['since']))) ?></p>
    </div>
</div>

<div class="pk-grid-main pkd-row">
    <section class="pk-card">
        <div class="pk-card-head">
            <div>
                <h2 class="pk-card-title">By month</h2>
                <p class="pk-card-sub">Each finished month has a report you can download.</p>
            </div>
            <a class="pk-btn pk-btn-outline pk-btn-sm" href="<?= $link('report.php', ['month' => 'all', 'format' => 'csv']) ?>"><?= svg_icon('download', 16) ?>All months as CSV</a>
        </div>
        <?php include __DIR__ . '/dashboard-months-table.php'; ?>
    </section>

    <div class="pk-stack">
        <section class="pk-card">
            <div class="pk-card-head">
                <h2 class="pk-card-title">Monthly report</h2>
                <a class="pk-text-btn" href="<?= $link('settings.php') ?>">Change</a>
            </div>
            <dl class="pk-kv">
                <dt>Sent to</dt>
                <dd>
                    <?php if ((int) $partner['report_enabled'] === 1 && trim((string) $partner['report_email']) !== ''): ?>
                    <?= pkd_e($partner['report_name']) ?><br><?= pkd_e($partner['report_email']) ?>
                    <?php else: ?>
                    Nobody, the report is off
                    <?php endif; ?>
                </dd>
                <dt>When</dt>
                <dd>The 1st of each month</dd>
                <dt>Last sent</dt>
                <dd><?= pkd_e(partner_report_send_text($lastSend)) ?></dd>
                <dt>Shows</dt>
                <dd>Visits, claims, installs and paying members, for the month and to date</dd>
            </dl>
        </section>

        <section class="pk-card">
            <div class="pk-card-head">
                <h2 class="pk-card-title">How members are checked</h2>
                <a class="pk-text-btn" href="<?= $link('members.php') ?>">Change</a>
            </div>
            <dl class="pk-kv">
                <dt>Member list</dt>
                <dd>
                    <?php if ((int) $partner['check_list'] !== 1): ?>
                    Not used
                    <?php elseif ($stats['members'] > 0): ?>
                    <?= number_format($stats['members']) ?> members<?php if ($latestUpload): ?>, updated <?= pkd_e(date('j F Y', strtotime($latestUpload['created_at']))) ?><?php endif; ?>
                    <?php else: ?>
                    On, with no list uploaded yet
                    <?php endif; ?>
                </dd>
                <dt>Membership number</dt>
                <dd><?= (int) $partner['check_number'] === 1 ? 'Asked on the claim form' : 'Not used' ?></dd>
                <dt>Email domain</dt>
                <dd><?= (int) $partner['check_domain'] === 1 ? pkd_e(implode(', ', array_map(fn($d) => '@' . $d, partner_email_domains($partner)))) : 'Not used' ?></dd>
            </dl>
        </section>
    </div>
</div>

<section class="pk-card pkd-row">
    <div class="pk-card-head">
        <div>
            <h2 class="pk-card-title">Recent claims</h2>
            <p class="pk-card-sub">Membership numbers only. You never see a member's books or whether they pay.</p>
        </div>
        <?php if ($stats['claimed'] > 0): ?>
        <a class="pk-text-btn pkd-see-all" href="<?= $link('reports.php') ?>">See all <?= number_format($stats['claimed']) ?></a>
        <?php endif; ?>
    </div>
    <?php include __DIR__ . '/dashboard-claims-table.php'; ?>
</section>
