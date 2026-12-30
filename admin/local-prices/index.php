<?php
require_once __DIR__ . '/../admin_session.php';
require_once __DIR__ . '/../../db_connect.php';
require_once __DIR__ . '/../../config/pricing.php';
require_once __DIR__ . '/../../country_names.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: ../login.php');
    exit;
}

$page_title = 'Local prices';
$page_description = "Each price group's Premium prices, what they are worth in CAD today, and how far that has moved since the price was set.";

// A group whose CAD value has fallen this far since it was set is due for a new price.
const LOCAL_PRICE_DRIFT_ALERT = -0.10;

$rates = pricing_exchange_rates();
$rows = [];
foreach (premium_price_groups() as $group) {
    $cadToday = pricing_to_cad($group['monthly'], $group['currency'], $rates);
    $rows[] = $group + [
        'cad_today' => $cadToday,
        'drift' => $cadToday === null || $group['cad_at_set'] <= 0 ? null : $cadToday / $group['cad_at_set'] - 1,
    ];
}
// The prices that have lost the most come first, and a currency without today's rate goes last.
usort($rows, fn(array $a, array $b) => [$a['drift'] === null, $a['drift']] <=> [$b['drift'] === null, $b['drift']]);
$drifted = count(array_filter($rows, fn(array $row) => $row['drift'] !== null && $row['drift'] <= LOCAL_PRICE_DRIFT_ALERT));
$countries = array_sum(array_map(fn(array $row) => count($row['countries']), $rows));

include __DIR__ . '/../admin_header.php';
?>

<link rel="stylesheet" href="style.css">

<div class="stats-grid">
    <div class="stat-card">
        <h3>Price groups</h3>
        <div class="stat-value"><?= count($rows) ?></div>
    </div>
    <div class="stat-card">
        <h3>Countries with their own price</h3>
        <div class="stat-value"><?= $countries ?></div>
    </div>
    <div class="stat-card">
        <h3>Down <?= (int) round(-LOCAL_PRICE_DRIFT_ALERT * 100) ?>% or more</h3>
        <div class="stat-value"><?= $drifted ?></div>
    </div>
</div>

<?php if ($rates === []): ?>
    <div class="no-data">No exchange rates are stored yet, so today's CAD values can't be shown.</div>
<?php endif; ?>

<div class="table-container">
    <table class="local-prices-table">
        <thead>
            <tr>
                <th class="col-countries">Countries</th>
                <th>Premium</th>
                <th>Premium with payroll</th>
                <th>Tax</th>
                <th>CAD a month when set</th>
                <th>CAD a month today</th>
                <th>Drift</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($rows as $row):
                $currency = $row['currency'];
                $driftClass = $row['drift'] === null ? '' : ($row['drift'] <= LOCAL_PRICE_DRIFT_ALERT ? 'drift-down' : ($row['drift'] >= -LOCAL_PRICE_DRIFT_ALERT ? 'drift-up' : ''));
            ?>
                <tr>
                    <td class="col-countries">
                        <?= htmlspecialchars(implode(', ', array_map('country_name', $row['countries']))) ?>
                        <div class="price-group-key"><?= htmlspecialchars($row['key']) ?></div>
                    </td>
                    <td><?= htmlspecialchars(premium_money_with_code($row['monthly'], $currency)) ?>/month<br><?= htmlspecialchars(premium_money_with_code($row['yearly'], $currency)) ?>/year</td>
                    <td>
                        <?php if ($row['payroll_monthly'] !== null): ?>
                            <?= htmlspecialchars(premium_money_with_code($row['payroll_monthly'], $currency)) ?>/month<br><?= htmlspecialchars(premium_money_with_code($row['payroll_yearly'], $currency)) ?>/year
                        <?php else: ?>
                            <span class="local-prices-muted">CAD price</span>
                        <?php endif; ?>
                    </td>
                    <td><?= $row['tax_included'] ? 'Included' : 'Added' ?></td>
                    <td><?= premium_cad_amount($row['cad_at_set']) ?><?php if ($row['set_on'] !== null): ?><div class="price-group-key"><?= htmlspecialchars($row['set_on']) ?></div><?php endif; ?></td>
                    <td><?= $row['cad_today'] === null ? '<span class="local-prices-muted">No rate</span>' : premium_cad_amount($row['cad_today']) ?></td>
                    <td class="<?= $driftClass ?>"><?= $row['drift'] === null ? '' : sprintf('%+.1f%%', $row['drift'] * 100) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<p class="local-prices-hint">To change a price, edit its countries in config/local_prices.php, with today's CAD value in cad_at_set and today's date in set_on. The next checkout makes the new Stripe prices, and existing subscribers keep the price they signed up at.</p>
</body>
