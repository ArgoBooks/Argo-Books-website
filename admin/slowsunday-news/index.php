<?php
require_once __DIR__ . '/../admin_session.php';
require_once __DIR__ . '/../../db_connect.php';
require_once __DIR__ . '/../../slowsunday/lib/news.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: ../login.php');
    exit;
}

$page_title = 'Slow Sunday news list';
$page_description = 'People who confirmed they want an email when a new game comes out.';

$subscribers = [];
$tableMissing = false;
try {
    $subscribers = slowsunday_news_subscribers($pdo);
} catch (PDOException $e) {
    $tableMissing = true;
    error_log('admin slowsunday-news: ' . $e->getMessage());
}

if (isset($_GET['download']) && !$tableMissing) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="slowsunday-news-' . current_environment() . '-' . date('Y-m-d') . '.csv"');
    // A spreadsheet runs a cell that starts with one of these as a formula, and an address may legally start with one.
    $cell = fn (string $v): string => preg_match('/^[=+\-@]/', $v) === 1 ? "'" . $v : $v;
    $out = fopen('php://output', 'w');
    fputcsv($out, ['email', 'source', 'confirmed_at'], ',', '"', '');
    foreach ($subscribers as $s) {
        fputcsv($out, [$cell($s['email']), $cell($s['source']), $s['confirmed_at']], ',', '"', '');
    }
    fclose($out);
    exit;
}

include __DIR__ . '/../admin_header.php';
?>

<link rel="stylesheet" href="../slowsunday-stats/style.css?v=<?= filemtime(__DIR__ . '/../slowsunday-stats/style.css') ?>">

<?php if ($tableMissing): ?>
    <div class="empty-state">
        <strong>The news list table was not found.</strong>
        Run the CREATE TABLE for slowsunday_subscribers in the HeidiSQL block of read-me/Slow-sunday-store.md.
    </div>
<?php else: ?>

<?php if ($subscribers): ?>
<div class="control-bar">
    <div class="control-group control-spacer">
        <a href="?download=1" class="control-pill" download>Download CSV</a>
    </div>
</div>
<?php endif; ?>

<div class="stats-grid">
    <div class="stat-card">
        <h3>Confirmed subscribers</h3>
        <div class="value"><?= number_format(count($subscribers)) ?></div>
        <div class="subtext">signed up and confirmed by email</div>
    </div>
</div>

<div class="table-container">
    <h2>Subscribers</h2>
    <div class="table-responsive">
        <table class="ss-table">
            <thead>
                <tr><th>Email</th><th>Source</th><th>Confirmed</th></tr>
            </thead>
            <tbody>
            <?php if (!$subscribers): ?>
                <tr><td colspan="3">No confirmed subscribers yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($subscribers as $s): ?>
                <tr>
                    <td><?= htmlspecialchars($s['email']) ?></td>
                    <td><?= $s['source'] !== '' ? htmlspecialchars($s['source']) : '<span class="ss-note">none</span>' ?></td>
                    <td><?= htmlspecialchars(substr((string) $s['confirmed_at'], 0, 10)) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php endif; ?>
</body>
</html>
