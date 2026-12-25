<?php
require_once __DIR__ . '/../admin_session.php';
require_once __DIR__ . '/../../db_connect.php';
require_once __DIR__ . '/../../slowsunday/lib/scores.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: ../login.php');
    exit;
}
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$page_title = 'Slow Sunday leaderboards';
$page_description = 'The best scores on each Legionus Maximus board, with a way to hide a name.';

$game = 'legionus';
$gameName = SLOWSUNDAY_STATS_GAMES[$game]['name'];
$board = is_string($_GET['board'] ?? null) && slowsunday_scores_board_ok($_GET['board']) ? $_GET['board'] : null;
$tableMissing = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    $postBoard = $_POST['board'] ?? null;
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
    $action = $_POST['action'] ?? null;
    if (is_string($token) && hash_equals($_SESSION['csrf_token'], $token) && is_int($id) && in_array($action, ['hide', 'unhide'], true)) {
        try {
            slowsunday_scores_set_hidden($pdo, $id, $action === 'hide');
        } catch (PDOException $e) {
            error_log('admin slowsunday-boards: ' . $e->getMessage());
        }
    }
    header('Location: ?' . http_build_query(is_string($postBoard) && slowsunday_scores_board_ok($postBoard) ? ['board' => $postBoard] : []));
    exit;
}

$boards = $rows = [];
try {
    $boards = slowsunday_scores_boards($pdo, $game);
    $known = array_column($boards, 'board');
    if ($board === null || !in_array($board, $known, true)) {
        $board = $known[0] ?? null;
    }
    if ($board !== null) {
        $rows = slowsunday_scores_admin_rows($pdo, $game, $board);
    }
} catch (PDOException $e) {
    $tableMissing = true;
    error_log('admin slowsunday-boards: ' . $e->getMessage());
}
$current = $board === null ? null : array_values(array_filter($boards, fn ($b) => $b['board'] === $board))[0];

include __DIR__ . '/../admin_header.php';
?>

<link rel="stylesheet" href="../slowsunday-stats/style.css?v=<?= filemtime(__DIR__ . '/../slowsunday-stats/style.css') ?>">

<div data-live-region>
<?php if ($tableMissing): ?>
    <div class="empty-state">
        <strong>The leaderboard table was not found.</strong>
        Run the CREATE TABLE for slowsunday_scores in the HeidiSQL block of read-me/Slow-sunday-store.md.
    </div>
<?php elseif (!$boards): ?>
    <div class="empty-state">
        <strong>No scores yet.</strong>
        Boards appear here when the first <?= htmlspecialchars($gameName) ?> score is posted.
    </div>
<?php else: ?>

<div class="control-bar">
    <form method="get" class="control-group" data-live-filter>
        <label class="control-label" for="ssBoard">Board:</label>
        <select id="ssBoard" name="board" onchange="this.form.requestSubmit()">
            <?php foreach ($boards as $b): ?>
                <option value="<?= htmlspecialchars($b['board']) ?>" <?= $b['board'] === $board ? 'selected' : '' ?>><?= htmlspecialchars($b['board']) ?> (<?= number_format($b['rows']) ?>)</option>
            <?php endforeach; ?>
        </select>
    </form>
</div>

<div class="stats-grid">
    <div class="stat-card">
        <h3>Players on this board</h3>
        <div class="value"><?= number_format($current['rows'] - $current['hidden']) ?></div>
        <div class="subtext"><?= number_format($current['hidden']) ?> hidden</div>
    </div>
    <div class="stat-card">
        <h3>Boards</h3>
        <div class="value"><?= number_format(count($boards)) ?></div>
        <div class="subtext">with at least one score</div>
    </div>
</div>

<div class="table-container">
    <h2><?= htmlspecialchars($board) ?>: best <?= SLOWSUNDAY_SCORES_ADMIN_TOP ?></h2>
    <div class="table-responsive">
        <table class="ss-table">
            <thead>
                <tr><th>Place</th><th>Name</th><th>Score</th><th>Kills</th><th>Time</th><th>Vows</th><th>Version</th><th>Last best</th><th></th></tr>
            </thead>
            <tbody>
            <?php $place = 0; $previous = null; $shown = 0; ?>
            <?php foreach ($rows as $r): ?>
                <?php
                $hidden = (int) $r['hidden'] === 1;
                if (!$hidden) {
                    $shown++;
                    if ($previous === null || (int) $r['score'] !== $previous) {
                        $place = $shown;
                    }
                    $previous = (int) $r['score'];
                }
                ?>
                <tr<?= $hidden ? ' style="opacity:.55"' : '' ?>>
                    <td><?= $hidden ? '<span class="ss-note">hidden</span>' : number_format($place) ?></td>
                    <td><?= htmlspecialchars($r['name']) ?></td>
                    <td><?= number_format((int) $r['score']) ?></td>
                    <td><?= number_format((int) $r['kills']) ?></td>
                    <td><?= gmdate((int) $r['seconds'] >= 3600 ? 'G:i:s' : 'i:s', (int) $r['seconds']) ?></td>
                    <td><?= $r['vows'] !== '' ? htmlspecialchars(str_replace(',', ', ', $r['vows'])) : '<span class="ss-note">none</span>' ?></td>
                    <td><?= htmlspecialchars($r['version']) ?> <span class="ss-note"><?= htmlspecialchars($r['channel']) ?></span></td>
                    <td><?= htmlspecialchars(substr((string) $r['updated_at'], 0, 10)) ?></td>
                    <td>
                        <form method="post">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="board" value="<?= htmlspecialchars($board) ?>">
                            <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                            <button type="submit" name="action" value="<?= $hidden ? 'unhide' : 'hide' ?>" class="control-pill"><?= $hidden ? 'Unhide' : 'Hide' ?></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<p class="ss-footnote">
    A player is one copy of the game, known only by a code made from a random key the copy keeps. Hiding a row takes it off the board and out of every place at once, and it stays hidden if that player posts again.
</p>

<?php endif; ?>
</div>

</div>
</body>
</html>
