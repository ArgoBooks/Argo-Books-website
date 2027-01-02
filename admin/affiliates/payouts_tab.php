<?php
// The Payouts tab of the affiliates admin: everyone owed money now, with Wise payees apart from PayPal payees because each group is paid by hand in its own app.
require_once __DIR__ . '/../../community/affiliate/affiliate_functions.php';

/** Approved or suspended affiliates and accountants with cleared, unpaid money, each with its owed amount in CAD. */
function payouts_tab_rows(): array
{
    global $pdo;
    $env = current_environment();
    $stmt = $pdo->prepare("SELECT a.*, cu.username, cu.email FROM affiliates a JOIN community_users cu ON cu.id = a.user_id
        WHERE a.environment = ? AND a.status IN ('approved', 'suspended') ORDER BY a.kind, a.id");
    $stmt->execute([$env]);
    $rows = [];
    foreach ($stmt->fetchAll() as $affiliate) {
        $owed = affiliate_money_summary($affiliate, $env)['owed'];
        if ($owed > 0) {
            $rows[] = $affiliate + ['owed' => $owed];
        }
    }
    return $rows;
}

function payouts_tab_name(array $affiliate): string
{
    return ($affiliate['kind'] ?? 'creator') === 'accountant'
        ? trim((string) $affiliate['full_name']) . ', ' . trim((string) $affiliate['firm_name'])
        : (string) $affiliate['username'];
}

function payouts_tab_render(): void
{
    $rows = payouts_tab_rows();
    $wise = array_values(array_filter($rows, 'payout_is_wise'));
    $paypal = array_values(array_filter($rows, fn($a) => !payout_is_wise($a)));
    $sum = fn(array $list) => array_sum(array_column($list, 'owed'));
    $h = fn($text) => htmlspecialchars((string) $text);
    $money = fn($amount) => '$' . number_format((float) $amount, 2);
    ?>
    <div class="stats-grid">
        <div class="stat-card"><h3>Owed by Wise</h3><div class="value money-owed"><?= $money($sum($wise)) ?></div><div class="subtext">CAD, <?= count($wise) === 1 ? '1 payee' : count($wise) . ' payees' ?></div></div>
        <div class="stat-card"><h3>Owed by PayPal</h3><div class="value money-owed"><?= $money($sum($paypal)) ?></div><div class="subtext">CAD, <?= count($paypal) === 1 ? '1 payee' : count($paypal) . ' payees' ?></div></div>
    </div>

    <div class="table-container">
        <div class="table-header-actions"><h2>Pay by Wise</h2></div>
        <p class="subtext">Start a transfer in Wise from CAD to the payee's currency and enter the amount owed as what you send, so Wise's fee comes out of it. For an email payee, choose Pay by email on wise.com, and Wise asks them for their bank details. For a bank or wallet payee, open them to see the details in full. Then record the payout with the Wise transfer number.</p>
        <?php if (!$wise): ?>
            <p class="subtext">Nobody paid by Wise is owed money now.</p>
        <?php else: ?>
        <table class="table">
            <thead><tr><th>Payee</th><th>Currency</th><th>Send to</th><th>Owed (CAD)</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($wise as $a): ?>
                <tr>
                    <td><a href="index.php?id=<?= (int) $a['id'] ?>" class="link"><?= $h(payouts_tab_name($a)) ?></a><div class="subtext"><?= $a['kind'] === 'accountant' ? 'Accountant' : 'Affiliate' ?></div></td>
                    <td><strong><?= $h($a['payout_currency']) ?></strong><div class="subtext"><?= $h(wise_payout_currencies()[$a['payout_currency']]['name'] ?? '') ?></div></td>
                    <td>
                        <?php if (payout_uses_details($a)): ?>
                            <?= $h(ucfirst(payout_destination($a))) ?>
                            <div class="subtext"><a href="index.php?id=<?= (int) $a['id'] ?>&amp;show_payout=1#payout" class="link">Show the details</a></div>
                        <?php else: ?>
                            <code><?= $h($a['payout_email']) ?></code>
                            <div class="subtext">Pay by email</div>
                        <?php endif; ?>
                    </td>
                    <td class="money-owed"><?= $money($a['owed']) ?></td>
                    <td><a href="index.php?id=<?= (int) $a['id'] ?>#record" class="btn btn-small btn-blue">Record payout</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>

    <div class="table-container">
        <div class="table-header-actions"><h2>Pay by PayPal</h2></div>
        <?php if (!$paypal): ?>
            <p class="subtext">Nobody paid by PayPal is owed money now.</p>
        <?php else: ?>
        <table class="table">
            <thead><tr><th>Payee</th><th>PayPal email</th><th>Owed (CAD)</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($paypal as $a): ?>
                <tr>
                    <td><a href="index.php?id=<?= (int) $a['id'] ?>" class="link"><?= $h(payouts_tab_name($a)) ?></a><div class="subtext"><?= $a['kind'] === 'accountant' ? 'Accountant' : 'Affiliate' ?></div></td>
                    <td><?= $a['payout_email'] ? '<code>' . $h($a['payout_email']) . '</code>' : '<em>No PayPal email on file</em>' ?></td>
                    <td class="money-owed"><?= $money($a['owed']) ?></td>
                    <td><a href="index.php?id=<?= (int) $a['id'] ?>#record" class="btn btn-small btn-blue">Record payout</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
    <?php
}

/** The payout part of one affiliate's detail page: where the money goes, and the saved details in full when asked for. */
function payouts_tab_render_destination(array $affiliate, bool $show): void
{
    $h = fn($text) => htmlspecialchars((string) $text);
    $id = (int) $affiliate['id'];
    ?>
    <p id="payout">Payout:
        <?php if (payout_is_wise($affiliate)): ?>
            <span class="badge badge-admin">Wise</span> <?= $h(payout_summary($affiliate)) ?>
            <?php if (payout_uses_details($affiliate) && !$show): ?>· <a href="index.php?id=<?= $id ?>&amp;show_payout=1#payout" class="link">Show the details</a><?php endif; ?>
        <?php elseif (!empty($affiliate['payout_email'])): ?>
            <span class="badge badge-user">PayPal</span> <?= $h($affiliate['payout_email']) ?>
        <?php else: ?>
            <span class="badge badge-user">PayPal</span> <em>(no payout email on file)</em>
        <?php endif; ?>
    </p>
    <?php if (payout_is_wise($affiliate) && !payout_uses_details($affiliate)): ?>
        <p class="subtext">In Wise, choose Pay by email on wise.com and send to this address in <?= $h($affiliate['payout_currency']) ?>.</p>
    <?php endif; ?>
    <?php if ($show && payout_uses_details($affiliate)):
        $details = payout_reveal_details($affiliate); ?>
        <?php if ($details === null): ?>
            <p class="error-message">The saved details could not be read. Check PORTAL_ENCRYPTION_KEY in .env.</p>
        <?php else: ?>
            <table class="table payout-details">
                <tbody>
                <tr><th>Currency</th><td><?= $h($affiliate['payout_currency']) ?></td></tr>
                <?php foreach ($details as $label => $value): ?>
                    <tr><th><?= $h($label) ?></th><td><code><?= $h($value) ?></code></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p class="subtext">Add these as a recipient in Wise. <a href="index.php?id=<?= $id ?>" class="link">Hide the details</a></p>
        <?php endif; ?>
    <?php endif; ?>
    <?php
}
