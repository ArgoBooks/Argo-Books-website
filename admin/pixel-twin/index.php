<?php
require_once __DIR__ . '/../admin_session.php';
require_once __DIR__ . '/../../db_connect.php';
require_once __DIR__ . '/../../pixeltwin/lib/vision.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: ../login.php');
    exit;
}

$page_title = 'Pixel Twin';
$page_description = 'Photo checks, orders and PixelLab work for the Pixel Twin game.';

$env = current_environment();
$tableMissing = false;
$checksToday = 0;
$passedToday = 0;
$rejections = [];
$paidTotal = 0;
$paidToday = 0;
$delivered = 0;
$failed = 0;
$jobsRunning = 0;
$orders = [];

try {
    $stmt = $pdo->prepare('SELECT reason, COUNT(*) AS n FROM pixeltwin_checks WHERE environment = ? AND created_at >= CURDATE() GROUP BY reason');
    $stmt->execute([$env]);
    foreach ($stmt->fetchAll() as $row) {
        $checksToday += (int) $row['n'];
        if ($row['reason'] === null) {
            $passedToday = (int) $row['n'];
        } else {
            $rejections[(string) $row['reason']] = (int) $row['n'];
        }
    }
    arsort($rejections);

    $stmt = $pdo->prepare(
        "SELECT COUNT(paid_at) AS paid, COALESCE(SUM(paid_at >= CURDATE()), 0) AS paid_today,
                COALESCE(SUM(status = 'delivered'), 0) AS delivered, COALESCE(SUM(status = 'failed'), 0) AS failed
           FROM pixeltwin_orders WHERE environment = ?"
    );
    $stmt->execute([$env]);
    $totals = $stmt->fetch();
    $paidTotal = (int) $totals['paid'];
    $paidToday = (int) $totals['paid_today'];
    $delivered = (int) $totals['delivered'];
    $failed = (int) $totals['failed'];

    // PixelLab is one shared account, so its running jobs are counted across both environments.
    $jobsRunning = (int) $pdo->query("SELECT COUNT(*) FROM pixeltwin_jobs WHERE status = 'running'")->fetchColumn();

    $stmt = $pdo->prepare('SELECT id, status, species, tries_used, steam_id, created_at FROM pixeltwin_orders WHERE environment = ? ORDER BY id DESC LIMIT 50');
    $stmt->execute([$env]);
    $orders = $stmt->fetchAll();
} catch (PDOException $e) {
    $tableMissing = true;
    error_log('admin pixel-twin: ' . $e->getMessage());
}

include __DIR__ . '/../admin_header.php';
?>

<link rel="stylesheet" href="style.css">

<div data-live-region>
<?php if ($tableMissing): ?>
    <div class="empty-state">
        <strong>Pixel Twin tables not found.</strong>
        Run the CREATE TABLE statements in read-me/Pixel-twin.md. The page fills in once players start checking photos.
    </div>
<?php else: ?>

<div class="stats-grid">
    <div class="stat-card">
        <h3>Checks today</h3>
        <div class="value"><?= number_format($checksToday) ?></div>
        <div class="subtext"><?= number_format($passedToday) ?> passed, <?= number_format($checksToday - $passedToday) ?> rejected</div>
    </div>
    <div class="stat-card">
        <h3>Rejections today</h3>
        <?php if (!$rejections): ?>
            <div class="value">0</div>
            <div class="subtext">no photo was turned away</div>
        <?php else: ?>
            <ul class="pt-reasons">
            <?php foreach ($rejections as $reason => $n): ?>
                <li><code class="pt-code"><?= htmlspecialchars($reason) ?></code> <span><?= number_format($n) ?></span></li>
            <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
    <div class="stat-card">
        <h3>Paid orders</h3>
        <div class="value"><?= number_format($paidTotal) ?></div>
        <div class="subtext"><?= number_format($paidToday) ?> today</div>
    </div>
    <div class="stat-card">
        <h3>Pets delivered</h3>
        <div class="value"><?= number_format($delivered) ?></div>
        <div class="subtext">saved into the game</div>
    </div>
    <div class="stat-card">
        <h3>Failures</h3>
        <div class="value"><?= number_format($failed) ?></div>
        <div class="subtext">orders waiting on a retry or a refund</div>
    </div>
    <div class="stat-card">
        <h3>PixelLab jobs running</h3>
        <div class="value"><?= number_format($jobsRunning) ?></div>
        <div class="subtext">across production and sandbox</div>
    </div>
</div>

<div class="table-container">
    <h2>Latest orders</h2>

    <?php if (!$orders): ?>
        <div class="empty-state">
            <strong>No orders yet.</strong>
            An order appears as soon as a photo passes the check.
        </div>
    <?php else: ?>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Order</th>
                    <th>Status</th>
                    <th>Pet</th>
                    <th>Tries used</th>
                    <th>Steam</th>
                    <th>Created</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($orders as $o): ?>
                <tr>
                    <td>#<?= (int) $o['id'] ?></td>
                    <td><span class="pt-status pt-status-<?= htmlspecialchars((string) $o['status']) ?>"><?= htmlspecialchars((string) $o['status']) ?></span></td>
                    <td><?= htmlspecialchars((string) $o['species']) ?></td>
                    <td><?= (int) $o['tries_used'] ?></td>
                    <td><code class="pt-code">&hellip;<?= htmlspecialchars(substr((string) $o['steam_id'], -4)) ?></code></td>
                    <td><time data-epoch="<?= (int) strtotime((string) $o['created_at']) ?>" data-epoch-seconds="1"></time></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<p class="pt-footnote">
    The photo and the description never appear here. The cron at <code>cron/pixeltwin.php</code> deletes every photo a day after its last use.
</p>

<?php endif; ?>
</div>

</div>
</body>
</html>
