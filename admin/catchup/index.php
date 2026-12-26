<?php
require_once __DIR__ . '/../admin_session.php';
require_once __DIR__ . '/../../db_connect.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: ../login.php');
    exit;
}

$page_title = 'Catch-Up Bookkeeping';
$page_description = 'Who started a set of books, how far they got, and who paid.';

$env = current_environment();
$tableMissing = false;
$totals = ['started' => 0, 'with_files' => 0, 'built' => 0, 'paid' => 0, 'refunded' => 0];
$files = ['files' => 0, 'failed' => 0];
$takings = [];
$jobs = [];

try {
    // Unpaid jobs are deleted after a week, so "started" only ever covers the last seven days of them.
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) AS started,
                SUM(EXISTS (SELECT 1 FROM catchup_files f WHERE f.job_id = j.id)) AS with_files,
                SUM(status = 'ready') AS built,
                SUM(paid_at IS NOT NULL) AS paid,
                SUM(refunded_at IS NOT NULL) AS refunded
         FROM catchup_jobs j WHERE environment = ?"
    );
    $stmt->execute([$env]);
    $totals = array_map('intval', $stmt->fetch() ?: $totals);

    // Stripe charges each buyer in their own currency, so the takings are kept apart by currency and never added together.
    $stmt = $pdo->prepare(
        "SELECT COALESCE(paid_currency, '') AS currency, SUM(amount_cents) AS cents
         FROM catchup_jobs WHERE environment = ? AND paid_at IS NOT NULL AND refunded_at IS NULL AND amount_cents IS NOT NULL
         GROUP BY paid_currency ORDER BY cents DESC"
    );
    $stmt->execute([$env]);
    foreach ($stmt->fetchAll() as $row) {
        $takings[] = trim(number_format((int) $row['cents'] / 100, 2) . ' ' . $row['currency']);
    }

    $stmt = $pdo->prepare(
        "SELECT COUNT(*) AS files, COALESCE(SUM(f.status <> 'done'), 0) AS failed
         FROM catchup_files f JOIN catchup_jobs j ON j.id = f.job_id WHERE j.environment = ?"
    );
    $stmt->execute([$env]);
    $files = array_map('intval', $stmt->fetch() ?: $files);

    $stmt = $pdo->prepare(
        "SELECT j.id, j.audience, j.status, j.line_count, j.currency, j.email, j.source_code, j.amount_cents, j.paid_currency,
                j.paid_at, j.refunded_at, j.created_at, j.expires_at,
                (SELECT COUNT(*) FROM catchup_files f WHERE f.job_id = j.id) AS file_count,
                (SELECT COUNT(*) FROM catchup_files f WHERE f.job_id = j.id AND f.status <> 'done') AS failed_count
         FROM catchup_jobs j WHERE j.environment = ? ORDER BY j.id DESC LIMIT 100"
    );
    $stmt->execute([$env]);
    $jobs = $stmt->fetchAll();
} catch (PDOException $e) {
    $tableMissing = true;
    error_log('admin catchup: ' . $e->getMessage());
}

$share = fn(int $part, int $whole): string => $whole > 0 ? round($part / $whole * 100) . '%' : 'none yet';

include __DIR__ . '/../admin_header.php';
?>

<div data-live-region>
<?php if ($tableMissing): ?>
    <div class="empty-state">
        <strong>Catch-up bookkeeping tables not found.</strong>
        Run the CREATE TABLE statements for catchup_jobs and catchup_files in mysql_schema.sql.
    </div>
<?php else: ?>

<div class="stats-grid">
    <div class="stat-card">
        <h3>Started</h3>
        <div class="value"><?= number_format($totals['started']) ?></div>
        <div class="subtext"><?= number_format($totals['with_files']) ?> added at least one file</div>
    </div>
    <div class="stat-card">
        <h3>Reached the preview</h3>
        <div class="value"><?= number_format($totals['built']) ?></div>
        <div class="subtext"><?= $share($totals['built'], $totals['started']) ?> of those started</div>
    </div>
    <div class="stat-card">
        <h3>Paid</h3>
        <div class="value"><?= number_format($totals['paid']) ?></div>
        <div class="subtext"><?= $share($totals['paid'], $totals['built']) ?> of previews, <?= number_format($totals['refunded']) ?> refunded</div>
    </div>
    <div class="stat-card">
        <h3>Taken in</h3>
        <div class="value"><?= htmlspecialchars($takings[0] ?? '0.00') ?></div>
        <div class="subtext"><?= count($takings) > 1 ? 'plus ' . htmlspecialchars(implode(', ', array_slice($takings, 1))) : 'with tax, after refunds' ?></div>
    </div>
    <div class="stat-card">
        <h3>Files read</h3>
        <div class="value"><?= number_format($files['files']) ?></div>
        <div class="subtext"><?= number_format($files['failed']) ?> could not be read</div>
    </div>
</div>

<div class="table-container">
    <h2>Latest sets of books</h2>

    <?php if (!$jobs): ?>
        <div class="empty-state">
            <strong>Nobody has started yet.</strong>
            A row appears as soon as a visitor adds their first file at /catch-up-bookkeeping/.
        </div>
    <?php else: ?>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Job</th>
                    <th>Started</th>
                    <th>Page</th>
                    <th>Stage</th>
                    <th>Files</th>
                    <th>Transactions</th>
                    <th>Paid</th>
                    <th>Email</th>
                    <th>Came from</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($jobs as $job):
                $stage = $job['refunded_at'] !== null ? 'Refunded' : ($job['paid_at'] !== null ? 'Paid' : ['uploading' => 'Adding files', 'building' => 'Building', 'ready' => 'Preview'][$job['status']]); ?>
                <tr>
                    <td>#<?= (int) $job['id'] ?></td>
                    <td><time data-epoch="<?= (int) strtotime((string) $job['created_at']) ?>" data-epoch-seconds="1"></time></td>
                    <td><?= $job['audience'] === 'accountant' ? 'Accountants' : 'Owners' ?></td>
                    <td><?= htmlspecialchars($stage) ?></td>
                    <td><?= (int) $job['file_count'] ?><?= (int) $job['failed_count'] > 0 ? ' (' . (int) $job['failed_count'] . ' unread)' : '' ?></td>
                    <td><?= number_format((int) $job['line_count']) ?></td>
                    <td><?= $job['paid_at'] !== null ? htmlspecialchars(number_format((int) $job['amount_cents'] / 100, 2) . ' ' . (string) $job['paid_currency']) : '' ?></td>
                    <td><?= htmlspecialchars((string) ($job['email'] ?? '')) ?></td>
                    <td><?= htmlspecialchars((string) ($job['source_code'] ?? '')) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<p class="subtext">
    The transactions themselves never appear here. They are stored encrypted, and a set of books is deleted 7 days after it was started, or 60 days after it was paid for.
</p>

<?php endif; ?>
</div>

</div>
</body>
</html>
