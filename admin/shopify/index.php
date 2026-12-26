<?php
require_once __DIR__ . '/../admin_session.php';
require_once __DIR__ . '/../../db_connect.php';
require_once __DIR__ . '/../../shopify/lib/admin_stats.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: ../login.php');
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$page_title = 'Shopify';
$page_description = 'Stores using the Argo Books Shopify app.';

$range = $_GET['range'] ?? '30d';
$rangeMap = ['7d' => 'Last 7 days', '30d' => 'Last 30 days', 'all' => 'All time'];
if (!isset($rangeMap[$range])) $range = '30d';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($postedToken) || !hash_equals($_SESSION['csrf_token'], $postedToken)) {
        http_response_code(403);
        die('Invalid CSRF token. Reload the page and try again.');
    }

    if (($_POST['action'] ?? '') === 'read_orders_again') {
        $outcomeText = [
            'started'  => 'Reading the orders again. They appear once Shopify has sent them, usually within a few minutes.',
            'running'  => 'A read is already running for this store.',
            'covered'  => 'This store\'s orders are already read back to its start date.',
            'waiting'  => 'Shopify would not start the read just now. The next cron run tries again.',
            'failed'   => 'The read is still at its retry limit.',
            'reauth'   => 'Shopify needs the store owner to open the app again before orders can be read.',
            'missing'  => 'That store is not waiting on a failed read.',
        ];
        try {
            $outcome = shopify_admin_read_orders_again($pdo, (int) ($_POST['shop_id'] ?? 0), new DateTimeImmutable('now'));
        } catch (Throwable $e) {
            error_log('admin shopify: reading orders again failed: ' . $e->getMessage());
            $outcome = 'waiting';
        }
        $_SESSION['shopify_admin_flash'] = $outcomeText[$outcome] ?? $outcome;
    }
    header('Location: ?range=' . urlencode($range));
    exit;
}

$flash = $_SESSION['shopify_admin_flash'] ?? null;
unset($_SESSION['shopify_admin_flash']);

$stats = shopify_admin_stats($pdo, $range);
$cappedShops = shopify_admin_capped_shops($pdo);
$csrf = htmlspecialchars($_SESSION['csrf_token']);
$planLabels = ['free' => 'Free', 'premium' => 'Premium', 'premium-payroll' => 'Premium with payroll'];

include __DIR__ . '/../admin_header.php';
?>

<link rel="stylesheet" href="style.css">

<div data-live-region>
<div class="control-bar">
    <div class="control-group">
        <span class="control-label">Period:</span>
        <div class="control-pills" data-live-filter>
            <?php foreach ($rangeMap as $key => $label): ?>
                <a href="?range=<?= $key ?>" class="control-pill <?= $range === $key ? 'active' : '' ?>"><?= htmlspecialchars($label) ?></a>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<?php if ($flash !== null): ?>
    <div class="success-message shopify-flash"><?= htmlspecialchars($flash) ?></div>
<?php endif; ?>

<div class="stats-grid">
    <div class="stat-card">
        <h3>Stores installed</h3>
        <div class="stat-value"><?= $stats['installed'] ?></div>
        <div class="subtext"><?= $stats['paired'] ?> connected to Argo Books</div>
    </div>
    <div class="stat-card">
        <h3>Installs</h3>
        <div class="stat-value"><?= $stats['installs_in_range'] ?></div>
        <div class="subtext"><?= htmlspecialchars($rangeMap[$range]) ?></div>
    </div>
    <div class="stat-card">
        <h3>Uninstalls</h3>
        <div class="stat-value"><?= $stats['uninstalls_in_range'] ?></div>
        <div class="subtext"><?= htmlspecialchars($rangeMap[$range]) ?></div>
    </div>
    <div class="stat-card">
        <h3>Monthly revenue</h3>
        <div class="stat-value">$<?= number_format($stats['monthly_usd'], 2) ?></div>
        <div class="subtext">USD, trials not counted</div>
    </div>
    <div class="stat-card">
        <h3>In trial</h3>
        <div class="stat-value"><?= $stats['in_trial'] ?></div>
        <div class="subtext">Paid plans not yet billed</div>
    </div>
    <?php foreach ($stats['by_plan'] as $handle => $count): ?>
        <div class="stat-card">
            <h3><?= htmlspecialchars($planLabels[$handle] ?? $handle) ?></h3>
            <div class="stat-value"><?= $count ?></div>
            <div class="subtext">Stores on this plan</div>
        </div>
    <?php endforeach; ?>
</div>

<?php if ($cappedShops !== []): ?>
    <div class="table-container">
        <div class="table-header">
            <h2>Order reads that gave up</h2>
            <span class="result-count"><?= count($cappedShops) ?> stores</span>
        </div>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr><th>Store</th><th>Domain</th><th>Status</th><th>Tries</th><th>Reading from</th><th>Last tried</th><th></th></tr>
                </thead>
                <tbody>
                    <?php foreach ($cappedShops as $shop): ?>
                        <tr>
                            <td><?= htmlspecialchars((string) ($shop['shop_name'] ?? '')) ?></td>
                            <td><?= htmlspecialchars($shop['shop_domain']) ?></td>
                            <td><?= htmlspecialchars((string) $shop['bulk_status']) ?></td>
                            <td><?= (int) $shop['bulk_retries'] ?></td>
                            <td><?= htmlspecialchars((string) ($shop['bulk_from'] ?? '')) ?></td>
                            <td><?= htmlspecialchars((string) ($shop['bulk_started_at'] ?? '')) ?></td>
                            <td>
                                <form method="post" action="?range=<?= htmlspecialchars($range) ?>">
                                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                                    <input type="hidden" name="action" value="read_orders_again">
                                    <input type="hidden" name="shop_id" value="<?= (int) $shop['id'] ?>">
                                    <button type="submit" class="btn btn-blue">Read orders again</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<div class="table-container">
    <div class="table-header">
        <h2>Recent installs</h2>
        <span class="result-count"><?= htmlspecialchars($rangeMap[$range]) ?></span>
    </div>
    <?php if ($stats['recent'] === []): ?>
        <p class="shopify-empty">No installs in this period.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr><th>Store</th><th>Domain</th><th>Plan</th><th>Connected</th><th>Installed</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($stats['recent'] as $shop): ?>
                        <tr>
                            <td><?= htmlspecialchars((string) ($shop['shop_name'] ?? '')) ?></td>
                            <td><?= htmlspecialchars($shop['shop_domain']) ?></td>
                            <td><?= htmlspecialchars($planLabels[$shop['plan_handle']] ?? $shop['plan_handle']) ?></td>
                            <td><?= $shop['uninstalled_at'] !== null ? 'Uninstalled' : ((int) $shop['paired'] === 1 ? 'Yes' : 'No') ?></td>
                            <td><?= htmlspecialchars($shop['installed_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
</div>
</body>
</html>
