<?php
/**
 * The month by month table, shared by Overview and Reports.
 *
 * @var array $partner
 * @var array $partners
 * @var array $monthRows
 * @var array $totals
 */
?>
<div class="pk-table-wrap">
    <table class="pk-table">
        <thead>
            <tr>
                <th>Month</th>
                <th class="pk-num">Visits</th>
                <th class="pk-num">Claimed</th>
                <th class="pk-num">Installed</th>
                <th class="pk-num">Paying</th>
                <th>Report</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($monthRows as $row): ?>
            <tr>
                <td><?= pkd_e($row['label']) ?></td>
                <td class="pk-num"><?= number_format($row['visits']) ?></td>
                <td class="pk-num"><?= number_format($row['claimed']) ?></td>
                <td class="pk-num"><?= number_format($row['installed']) ?></td>
                <td class="pk-num"><?= number_format($row['paying']) ?></td>
                <td class="pkd-report-links">
                    <?php if ($row['finished']): ?>
                    <a class="pk-table-link" href="<?= pkd_e(partner_dashboard_link('report.php', $partner, $partners, ['month' => $row['month'], 'format' => 'pdf'])) ?>">PDF</a>
                    <a class="pk-table-link" href="<?= pkd_e(partner_dashboard_link('report.php', $partner, $partners, ['month' => $row['month'], 'format' => 'csv'])) ?>">CSV</a>
                    <?php else: ?>
                    <span class="pk-muted">So far</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr>
                <td><?= pkd_e(partner_since_label($partner, false)) ?></td>
                <td class="pk-num"><?= number_format($totals['visits']) ?></td>
                <td class="pk-num"><?= number_format($totals['claimed']) ?></td>
                <td class="pk-num"><?= number_format($totals['installed']) ?></td>
                <td class="pk-num"><?= number_format($totals['paying']) ?></td>
                <td></td>
            </tr>
        </tfoot>
    </table>
</div>
