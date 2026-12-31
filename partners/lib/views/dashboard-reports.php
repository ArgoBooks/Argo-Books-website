<?php
/**
 * The Reports tab: every month's report and every claim.
 *
 * @var array $partner
 * @var array $partners
 * @var array $monthRows
 * @var array $totals
 * @var array $recentClaims this page of partner_claim_display() rows
 * @var int $claimCount
 * @var int $page
 * @var int $pages
 */
$link = fn(array $query = []) => pkd_e(partner_dashboard_link('reports.php', $partner, $partners, $query));
?>
<section class="pk-card">
    <div class="pk-card-head">
        <div>
            <h2 class="pk-card-title">Monthly reports</h2>
            <p class="pk-card-sub">Each finished month as a PDF or a CSV, with that month's claims by membership number.</p>
        </div>
        <div class="pkd-head-actions">
            <a class="pk-btn pk-btn-outline pk-btn-sm" href="<?= pkd_e(partner_dashboard_link('report.php', $partner, $partners, ['month' => 'all', 'format' => 'pdf'])) ?>"><?= svg_icon('download', 16) ?>All months as PDF</a>
            <a class="pk-btn pk-btn-outline pk-btn-sm" href="<?= pkd_e(partner_dashboard_link('report.php', $partner, $partners, ['month' => 'all', 'format' => 'csv'])) ?>"><?= svg_icon('download', 16) ?>All months as CSV</a>
        </div>
    </div>
    <?php include __DIR__ . '/dashboard-months-table.php'; ?>
</section>

<section class="pk-card" id="claims">
    <div class="pk-card-head">
        <div>
            <h2 class="pk-card-title">Every claim</h2>
            <p class="pk-card-sub"><?= number_format($claimCount) ?> <?= $claimCount === 1 ? 'claim' : 'claims' ?>, newest first. Membership numbers only. You never see a member's books or whether they pay.</p>
        </div>
    </div>
    <?php include __DIR__ . '/dashboard-claims-table.php'; ?>
    <?php if ($pages > 1): ?>
    <nav class="pkd-pager" aria-label="Claims pages">
        <?php if ($page > 1): ?><a class="pk-btn pk-btn-outline pk-btn-sm" href="<?= $link(['page' => $page - 1]) ?>#claims">Newer</a><?php endif; ?>
        <span>Page <?= $page ?> of <?= $pages ?></span>
        <?php if ($page < $pages): ?><a class="pk-btn pk-btn-outline pk-btn-sm" href="<?= $link(['page' => $page + 1]) ?>#claims">Older</a><?php endif; ?>
    </nav>
    <?php endif; ?>
</section>
