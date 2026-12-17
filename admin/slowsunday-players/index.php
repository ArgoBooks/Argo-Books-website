<?php
require_once __DIR__ . '/../admin_session.php';
require_once __DIR__ . '/../../db_connect.php';
require_once __DIR__ . '/../../slowsunday/lib/play.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: ../login.php');
    exit;
}

$page_title = 'Slow Sunday players';
$page_description = 'How long people play each game and how far they get, from the games\' anonymous play stats.';

$rangeMap = [
    '7d' => ['label' => '7 days', 'days' => 6],
    '30d' => ['label' => '30 days', 'days' => 29],
    '90d' => ['label' => '90 days', 'days' => 89],
    'all' => ['label' => 'All time', 'days' => null],
];
$gameNames = array_map(fn ($g) => $g['name'], SLOWSUNDAY_STATS_GAMES);
$pick = fn (string $key, array $options): ?string => is_string($_GET[$key] ?? null) && isset($options[$_GET[$key]]) ? $_GET[$key] : null;
$range = $pick('range', $rangeMap) ?? '30d';
$game = $pick('game', $gameNames);
$channel = $pick('channel', SLOWSUNDAY_PLAY_CHANNELS);
$link = fn (array $change): string => htmlspecialchars('?' . http_build_query(array_merge(['range' => $range, 'game' => $game, 'channel' => $channel], $change)));

function sp_rate(int $part, int $whole): string
{
    if ($whole === 0) {
        return '–';
    }
    $rate = 100 * $part / $whole;
    return ($rate < 10 ? number_format($rate, 1) : number_format($rate)) . '%';
}

$env = current_environment();
$tableMissing = false;
$overview = ['all' => slowsunday_play_figures([]), 'games' => []];
$daily = $milestones = [];
$today = $from = '';

try {
    $today = (string) $pdo->query('SELECT CURDATE()')->fetchColumn();
    $days = $rangeMap[$range]['days'];
    $from = $days === null ? (slowsunday_play_first_day($pdo) ?? $today) : date('Y-m-d', strtotime("$today -$days days"));
    $overview = slowsunday_play_overview($pdo, $from, $today, $game, $channel);
    $daily = slowsunday_play_daily($pdo, $from, $today, $game, $channel);
    if ($game !== null) {
        $milestones = slowsunday_play_milestones($pdo, $from, $game, $channel);
    }
} catch (PDOException $e) {
    $tableMissing = true;
    error_log('admin slowsunday-players: ' . $e->getMessage());
}
$all = $overview['all'];

if (isset($_GET['download'])) {
    $figures = fn (array $f): array => $f + [
        'median_play_time' => slowsunday_play_duration($f['median_seconds']),
        'average_play_time' => slowsunday_play_duration($f['average_seconds']),
    ];
    $export = [
        'site' => 'slowsundaygames.com',
        'page' => 'players',
        'period' => $rangeMap[$range]['label'],
        'from' => $from,
        'to' => $today,
        'game' => $game === null ? 'All games' : $gameNames[$game],
        'channel' => $channel === null ? 'All channels' : SLOWSUNDAY_PLAY_CHANNELS[$channel],
        'environment' => $env,
        'tables_missing' => $tableMissing,
        'notes' => [
            'A player is one copy of a game, known only by a code made from a random key the copy keeps. Phones never report, nor do copies with play stats turned off.',
            'Players counts the copies that played in the period. A new player\'s first day of play is in the period.',
            'Play time is the seconds a game ran in the period, focused_seconds the part of it with the game\'s window in front.',
            'came_back counts new players who played on a later day. came_back_after_a_week counts, of the new players who started at least 7 days before the end, those who played 7 or more days after their first day.',
            'reached_free_end and bought count the period\'s players who have ever reached that milestone. For Pixel Twin, bought means a photo pet.',
        ],
        'totals' => $figures($all),
    ];
    if ($game === null) {
        $export['games'] = array_values(array_map(fn ($id, $f) => ['game' => $gameNames[$id]] + $figures($f), array_keys($overview['games']), $overview['games']));
    } else {
        $export['milestones'] = array_map(fn ($m, $n) => ['milestone' => $m, 'name' => slowsunday_play_milestone_name($m, $game), 'players' => $n], array_keys($milestones), $milestones);
    }
    $export['daily'] = array_map(fn ($d, $n) => ['date' => $d, 'players' => $n], array_keys($daily), $daily);
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="slowsunday-players-' . $range . '-' . ($game ?? 'all') . '-' . ($channel ?? 'all') . '-' . date('Y-m-d') . '.json"');
    echo json_encode($export, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

include __DIR__ . '/../admin_header.php';
?>

<link rel="stylesheet" href="../slowsunday-stats/style.css?v=<?= filemtime(__DIR__ . '/../slowsunday-stats/style.css') ?>">

<div data-live-region>
<div class="control-bar">
    <div class="control-group">
        <span class="control-label">Period:</span>
        <div class="control-pills" data-live-filter>
            <?php foreach ($rangeMap as $key => $r): ?>
                <a href="<?= $link(['range' => $key]) ?>" class="control-pill <?= $range === $key ? 'active' : '' ?>"><?= htmlspecialchars($r['label']) ?></a>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="control-group">
        <span class="control-label">Game:</span>
        <div class="control-pills" data-live-filter>
            <a href="<?= $link(['game' => null]) ?>" class="control-pill <?= $game === null ? 'active' : '' ?>">All</a>
            <?php foreach ($gameNames as $id => $name): ?>
                <a href="<?= $link(['game' => $id]) ?>" class="control-pill <?= $game === $id ? 'active' : '' ?>"><?= htmlspecialchars(str_replace(' Maximus', '', $name)) ?></a>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="control-group">
        <span class="control-label">Channel:</span>
        <div class="control-pills" data-live-filter>
            <a href="<?= $link(['channel' => null]) ?>" class="control-pill <?= $channel === null ? 'active' : '' ?>">All</a>
            <?php foreach (SLOWSUNDAY_PLAY_CHANNELS as $id => $name): ?>
                <a href="<?= $link(['channel' => $id]) ?>" class="control-pill <?= $channel === $id ? 'active' : '' ?>"><?= htmlspecialchars($name) ?></a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php if (!$tableMissing): ?>
    <div class="control-group control-spacer">
        <a href="<?= $link(['download' => 1]) ?>" class="control-pill" download>Download all</a>
    </div>
    <?php endif; ?>
</div>

<?php if ($tableMissing): ?>
    <div class="empty-state">
        <strong>Play stats tables not found.</strong>
        Run the CREATE TABLE statements in read-me/Slow-sunday-store.md. The page fills in when the first game reports.
    </div>
<?php else: ?>

<div class="stats-grid">
    <div class="stat-card">
        <h3>Players</h3>
        <div class="value"><?= number_format($all['players']) ?></div>
        <div class="subtext">played in this period</div>
    </div>
    <div class="stat-card">
        <h3>New players</h3>
        <div class="value"><?= number_format($all['new_players']) ?></div>
        <div class="subtext">first played in this period</div>
    </div>
    <div class="stat-card">
        <h3>Median play time</h3>
        <div class="value"><?= slowsunday_play_duration($all['median_seconds']) ?></div>
        <div class="subtext"><?= slowsunday_play_duration($all['average_seconds']) ?> average<?= $all['seconds'] > 0 ? ', ' . sp_rate($all['focused_seconds'], $all['seconds']) . ' in focus' : '' ?></div>
    </div>
    <div class="stat-card">
        <h3>Days played</h3>
        <div class="value"><?= number_format($all['average_days'], 1) ?></div>
        <div class="subtext">average per player</div>
    </div>
    <div class="stat-card">
        <h3>Came back another day</h3>
        <div class="value"><?= sp_rate($all['came_back'], $all['new_players']) ?></div>
        <div class="subtext">of <?= number_format($all['new_players']) ?> new players</div>
    </div>
    <div class="stat-card">
        <h3>Came back after a week</h3>
        <div class="value"><?= sp_rate($all['came_back_after_a_week'], $all['week_new_players']) ?></div>
        <div class="subtext">of <?= number_format($all['week_new_players']) ?> new players who started 7+ days ago</div>
    </div>
</div>

<?php if (count($daily) > 1): ?>
<div class="chart-container">
    <h3>Players per day</h3>
    <div class="chart-canvas-box"><canvas id="spPlayersChart" role="img" aria-label="Players per day"></canvas></div>
</div>
<?php endif; ?>

<?php if ($game === null): ?>
<div class="table-container">
    <h2>Games</h2>
    <div class="table-responsive">
        <table class="ss-table">
            <thead>
                <tr>
                    <th>Game</th>
                    <th>Players</th>
                    <th>New players</th>
                    <th title="Half the players in the period played longer than this">Median time</th>
                    <th title="New players who played on a later day">Came back another day</th>
                    <th title="Players in the period who have reached the end of the free website, itch or demo copy">Reached the end of the free part</th>
                    <th title="Players in the period who have bought the full game, or a photo pet in Pixel Twin">Bought</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($overview['games'] as $id => $f): ?>
                <?php $free = $id === 'pixeltwin'; ?>
                <tr>
                    <td><a href="<?= $link(['game' => $id]) ?>" data-live-filter><?= htmlspecialchars($gameNames[$id]) ?></a><?= $free ? ' <span class="ss-note">photo pets</span>' : '' ?></td>
                    <td><?= number_format($f['players']) ?></td>
                    <td><?= number_format($f['new_players']) ?></td>
                    <td><?= $f['players'] ? slowsunday_play_duration($f['median_seconds']) : '–' ?></td>
                    <td title="<?= $f['came_back'] ?> of <?= $f['new_players'] ?>"><?= sp_rate($f['came_back'], $f['new_players']) ?></td>
                    <td title="<?= $f['reached_free_end'] ?> of <?= $f['players'] ?>"><?= $free ? '–' : sp_rate($f['reached_free_end'], $f['players']) ?></td>
                    <td title="<?= $f['bought'] ?> of <?= $f['players'] ?>"><?= sp_rate($f['bought'], $f['players']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php else: ?>
<div class="table-container">
    <h2><?= htmlspecialchars($gameNames[$game]) ?> milestones</h2>
    <?php if (!$milestones): ?>
        <p class="ss-empty">None of this period's players has reached a milestone yet.</p>
    <?php else: ?>
    <div class="table-responsive"><table class="ss-table">
        <thead><tr><th>Milestone</th><th>Players</th><th title="Of the <?= number_format($all['players']) ?> players in this period">Share</th></tr></thead>
        <tbody>
        <?php foreach ($milestones as $milestone => $n): ?>
            <tr>
                <td title="<?= htmlspecialchars($milestone) ?>"><?= htmlspecialchars(slowsunday_play_milestone_name($milestone, $game)) ?></td>
                <td><?= number_format($n) ?></td>
                <td><?= sp_rate($n, $all['players']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</div>
<?php endif; ?>

<p class="ss-footnote">
    A player is one copy of a game, known only by a code made from a random key the copy keeps. Phones never report, nor do copies with play stats turned off.
    Play time is how long the game ran; in focus is the part of it with the game's window in front. A milestone counts when a player in this period has ever reached it.
</p>

<?php if (count($daily) > 1): ?>
<script>
(function () {
    const labels = <?= json_encode(array_map(fn ($d) => date('M j', strtotime($d)), array_keys($daily))) ?>;
    const data = <?= json_encode(array_values($daily)) ?>;

    function colors() {
        const css = getComputedStyle(document.documentElement);
        const dark = document.documentElement.getAttribute('data-theme') === 'dark';
        return {
            line: css.getPropertyValue(dark ? '--blue-400' : '--blue-600').trim(),
            fill: css.getPropertyValue(dark ? '--blue-400-alpha-20' : '--blue-600-alpha-10').trim(),
            grid: css.getPropertyValue(dark ? '--gray-700' : '--gray-200').trim(),
        };
    }

    const c = colors();
    const chart = new Chart(document.getElementById('spPlayersChart'), {
        type: 'line',
        data: {labels, datasets: [{label: 'Players', data, borderColor: c.line, backgroundColor: c.fill, borderWidth: 2, cubicInterpolationMode: 'monotone', fill: true, pointRadius: 0, pointHoverRadius: 4, pointHitRadius: 12}]},
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: {mode: 'index', intersect: false},
            plugins: {legend: {display: false}},
            scales: {
                y: {beginAtZero: true, ticks: {precision: 0}, grid: {color: c.grid}, border: {display: false}},
                x: {ticks: {maxTicksLimit: 10, autoSkip: true}, grid: {display: false}},
            },
        },
    });

    // The header's theme switch only recolours text, so the line follows the theme here.
    if (window.spThemeWatch) window.spThemeWatch.disconnect();
    window.spThemeWatch = new MutationObserver(() => {
        const c = colors();
        Object.assign(chart.data.datasets[0], {borderColor: c.line, backgroundColor: c.fill});
        chart.options.scales.y.grid.color = c.grid;
        chart.update();
    });
    window.spThemeWatch.observe(document.documentElement, {attributes: true, attributeFilter: ['data-theme']});
})();
</script>
<?php endif; ?>

<?php endif; ?>
</div>

</div>
</body>
</html>
