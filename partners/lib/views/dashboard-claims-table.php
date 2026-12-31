<?php
/**
 * A table of claims as the partner sees them, shared by Overview and Reports.
 *
 * @var array $recentClaims partner_claim_display() rows
 */
?>
<?php if ($recentClaims === []): ?>
<p class="pk-empty">No claims yet. They show here as members claim the offer.</p>
<?php else: ?>
<div class="pk-table-wrap">
    <table class="pk-table">
        <thead>
            <tr>
                <th>Claimed on</th>
                <th>Membership number</th>
                <th>Key</th>
                <th>Free year ends</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($recentClaims as $claim): ?>
            <tr>
                <td><?= pkd_e(date('j F Y', strtotime($claim['claimed_on']))) ?></td>
                <td class="pk-mono pkd-number"><?= $claim['number'] !== '' ? pkd_e($claim['number']) : '<span class="pk-muted">None given</span>' ?></td>
                <td><span class="pk-pill<?= $claim['pill'] !== '' ? ' pk-pill-' . pkd_e($claim['pill']) : '' ?>"><?= pkd_e($claim['label']) ?></span></td>
                <td class="<?= $claim['ends'] ? '' : 'pk-muted' ?>"><?= pkd_e($claim['ends_text']) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>
