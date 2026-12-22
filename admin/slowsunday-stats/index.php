<?php
require_once __DIR__ . '/../admin_session.php';
require_once __DIR__ . '/../../db_connect.php';
require_once __DIR__ . '/../../slowsunday/lib/games.php';
require_once __DIR__ . '/../../slowsunday/lib/stats.php';
require_once __DIR__ . '/../../slowsunday/lib/mail.php';
require_once __DIR__ . '/../../slowsunday/lib/free_weekend.php';
require_once __DIR__ . '/../../country_names.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: ../login.php');
    exit;
}

$page_title = 'Slow Sunday stats';
$page_description = 'Visits, downloads, players and sales on slowsundaygames.com.';

$rangeMap = [
    'today' => ['label' => 'Today', 'days' => 0],
    '7d' => ['label' => '7 days', 'days' => 6],
    '30d' => ['label' => '30 days', 'days' => 29],
    '90d' => ['label' => '90 days', 'days' => 89],
    'all' => ['label' => 'All time', 'days' => null],
];
$range = isset($rangeMap[$_GET['range'] ?? '']) ? $_GET['range'] : '30d';

function ss_rows(PDO $pdo, string $sql, array $params): array
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function ss_rate(int $part, int $whole): string
{
    if ($whole === 0) {
        return '–';
    }
    $rate = 100 * $part / $whole;
    return ($rate < 10 ? number_format($rate, 1) : number_format($rate)) . '%';
}

/**
 * Visitors and downloads for each value of one column, busiest first. Only a visitor's landing carries their source and country.
 */
function ss_breakdown(PDO $pdo, string $column, array $params): array
{
    $rows = [];
    foreach (ss_rows($pdo, "SELECT COALESCE($column, '') AS k, COUNT(*) AS n FROM slowsunday_visits WHERE environment = ? AND created_at >= ? AND landing = 1 GROUP BY k", $params) as $r) {
        $rows[$r['k']] = ['visitors' => (int) $r['n'], 'downloads' => 0];
    }
    foreach (ss_rows($pdo, "SELECT COALESCE($column, '') AS k, COUNT(DISTINCT visitor, game) AS n FROM slowsunday_downloads WHERE environment = ? AND created_at >= ? GROUP BY k", $params) as $r) {
        $rows[$r['k']] = ['visitors' => $rows[$r['k']]['visitors'] ?? 0, 'downloads' => (int) $r['n']];
    }
    uasort($rows, fn ($a, $b) => [$b['visitors'], $b['downloads']] <=> [$a['visitors'], $a['downloads']]);
    return $rows;
}

function ss_breakdown_card(string $title, array $rows, callable $name, string $class = ''): void
{
    ?>
    <div class="table-container <?= $class ?>">
        <h2><?= $title ?></h2>
        <?php if (!$rows): ?>
            <p class="ss-empty">No visits in this period.</p>
        <?php else: ?>
        <div class="table-responsive"><table class="ss-table">
            <thead><tr><th></th><th>Visitors</th><th>Downloads</th><th>Rate</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $k => $r): ?>
                <tr>
                    <td><?= htmlspecialchars($name((string) $k)) ?></td>
                    <td><?= number_format($r['visitors']) ?></td>
                    <td><?= number_format($r['downloads']) ?></td>
                    <td><?= ss_rate($r['downloads'], $r['visitors']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </div>
    <?php
}

function ss_money(array $byCurrency): string
{
    $parts = [];
    foreach ($byCurrency as $currency => $minor) {
        $parts[] = slowsunday_format_amount((int) $minor, (string) $currency);
    }
    return $parts ? implode(', ', $parts) : '–';
}

$env = current_environment();
$tableMissing = false;
$games = [];
foreach (SLOWSUNDAY_STATS_GAMES as $id => $g) {
    $games[$id] = $g + ['visitors' => 0, 'downloads' => 0, 'new' => 0, 'played' => 0, 'checkouts' => 0, 'sales' => 0, 'gifts' => 0, 'bundled' => 0, 'weekend' => 0, 'refunds' => 0, 'revenue' => []];
}
$bundleId = SLOWSUNDAY_BUNDLE['id'];
$games[$bundleId] = ['name' => SLOWSUNDAY_BUNDLE['name'], 'page' => null] + $games['farmus'];
$bundleNote = slowsunday_bundle_note();
$visitors = $views = $downloads = $newPlayers = $played = $checkouts = $sales = $refunds = 0;
$revenue = [];
$sources = $devices = $countries = $systems = $pages = [];
$chartLabels = $chartVisitors = $chartDownloads = $daily = [];
$today = $from = '';

try {
    $today = (string) $pdo->query('SELECT CURDATE()')->fetchColumn();
    $days = $rangeMap[$range]['days'];
    if ($days === null) {
        $stmt = $pdo->prepare('SELECT LEAST(COALESCE((SELECT MIN(created_at) FROM slowsunday_visits WHERE environment = ?), NOW()), COALESCE((SELECT MIN(created_at) FROM slowsunday_downloads WHERE environment = ?), NOW()))');
        $stmt->execute([$env, $env]);
        $from = substr((string) $stmt->fetchColumn(), 0, 10);
    } else {
        $from = date('Y-m-d', strtotime("$today -$days days"));
    }
    $p = [$env, $from];

    $row = ss_rows($pdo, 'SELECT COALESCE(SUM(landing), 0) AS visitors, COUNT(*) AS views FROM slowsunday_visits WHERE environment = ? AND created_at >= ?', $p)[0];
    $visitors = (int) $row['visitors'];
    $views = (int) $row['views'];

    foreach (ss_rows($pdo, 'SELECT page, COUNT(DISTINCT visitor) AS n FROM slowsunday_visits WHERE environment = ? AND created_at >= ? GROUP BY page', $p) as $r) {
        foreach (SLOWSUNDAY_STATS_GAMES as $id => $g) {
            if ($g['page'] === $r['page']) {
                $games[$id]['visitors'] = (int) $r['n'];
            }
        }
    }

    foreach (ss_rows($pdo, 'SELECT game, COUNT(DISTINCT visitor) AS n FROM slowsunday_downloads WHERE environment = ? AND created_at >= ? GROUP BY game', $p) as $r) {
        $downloads += (int) $r['n'];
        if (isset($games[$r['game']])) {
            $games[$r['game']]['downloads'] = (int) $r['n'];
        }
    }

    foreach (ss_rows($pdo, 'SELECT game, SUM(first_seen >= ?) AS new_players, SUM(last_seen >= ?) AS played FROM slowsunday_players WHERE environment = ? GROUP BY game', [$from, $from, $env]) as $r) {
        if (isset($games[$r['game']])) {
            $games[$r['game']]['new'] = (int) $r['new_players'];
            $games[$r['game']]['played'] = (int) $r['played'];
            $newPlayers += (int) $r['new_players'];
            $played += (int) $r['played'];
        }
    }

    foreach (ss_rows($pdo, 'SELECT game, COUNT(*) AS n FROM slowsunday_checkouts WHERE environment = ? AND created_at >= ? GROUP BY game', $p) as $r) {
        $checkouts += (int) $r['n'];
        if (isset($games[$r['game']])) {
            $games[$r['game']]['checkouts'] = (int) $r['n'];
        }
    }

    // A refunded sale still counts as a sale in its period, and its money leaves the revenue.
    $saleRows = ss_rows($pdo, "SELECT game, currency, COUNT(*) AS n, SUM(IF(status = 'paid', amount_minor, 0)) AS kept FROM slowsunday_purchases WHERE environment = ? AND kind = 'sale' AND created_at >= ? AND NOT (note <=> ?) GROUP BY game, currency", [...$p, $bundleNote]);
    // A bundle is stored as one purchase of each of its games, so it is counted once by its Checkout Session and its money stays with it.
    $bundleRows = ss_rows($pdo, "SELECT ? AS game, currency, COUNT(DISTINCT session_id) AS n, SUM(IF(status = 'paid', amount_minor, 0)) AS kept FROM slowsunday_purchases WHERE environment = ? AND kind = 'sale' AND created_at >= ? AND note = ? GROUP BY currency", [$bundleId, ...$p, $bundleNote]);
    foreach (ss_rows($pdo, "SELECT game, COUNT(*) AS n FROM slowsunday_purchases WHERE environment = ? AND kind = 'sale' AND created_at >= ? AND note = ? GROUP BY game", [...$p, $bundleNote]) as $r) {
        if (isset($games[$r['game']])) {
            $games[$r['game']]['bundled'] = (int) $r['n'];
        }
    }
    foreach (ss_rows($pdo, "SELECT game, COUNT(*) AS n FROM slowsunday_purchases WHERE environment = ? AND kind = 'free' AND created_at >= ? AND note = ? GROUP BY game", [...$p, slowsunday_free_weekend_note()]) as $r) {
        if (isset($games[$r['game']])) {
            $games[$r['game']]['weekend'] = (int) $r['n'];
        }
    }
    $petRows = ss_rows($pdo, "SELECT 'pixeltwin' AS game, currency, COUNT(*) AS n, SUM(IF(refunded_at IS NULL, amount_cents, 0)) AS kept FROM pixeltwin_orders WHERE environment = ? AND stripe_session_id IS NOT NULL AND paid_at >= ? GROUP BY currency", $p);
    // A gift is one sale however many pets it gives, as a pack is, and the pets made from it carry no payment of their own.
    $giftRows = ss_rows($pdo, "SELECT 'pixeltwin' AS game, currency, COUNT(*) AS n, SUM(IF(refunded_at IS NULL, amount_cents, 0)) AS kept FROM pixeltwin_gifts WHERE environment = ? AND status = 'paid' AND paid_at >= ? GROUP BY currency", $p);
    foreach ($giftRows as $r) {
        $games['pixeltwin']['gifts'] += (int) $r['n'];
    }
    foreach (array_merge($saleRows, $bundleRows, $petRows, $giftRows) as $r) {
        $currency = strtoupper((string) $r['currency']);
        $sales += (int) $r['n'];
        $revenue[$currency] = ($revenue[$currency] ?? 0) + (int) $r['kept'];
        if (isset($games[$r['game']])) {
            $games[$r['game']]['sales'] += (int) $r['n'];
            $games[$r['game']]['revenue'][$currency] = ($games[$r['game']]['revenue'][$currency] ?? 0) + (int) $r['kept'];
        }
    }
    $refundRows = ss_rows($pdo, "SELECT IF(note <=> ?, ?, game) AS g, COUNT(DISTINCT IF(note <=> ?, session_id, id)) AS n FROM slowsunday_purchases WHERE environment = ? AND kind = 'sale' AND refunded_at >= ? GROUP BY g", [$bundleNote, $bundleId, $bundleNote, ...$p]);
    $petRefundRows = ss_rows($pdo, "SELECT 'pixeltwin' AS game, COUNT(*) AS n FROM pixeltwin_orders WHERE environment = ? AND stripe_session_id IS NOT NULL AND refunded_at >= ?", $p);
    $giftRefundRows = ss_rows($pdo, "SELECT 'pixeltwin' AS game, COUNT(*) AS n FROM pixeltwin_gifts WHERE environment = ? AND refunded_at >= ?", $p);
    foreach (array_merge($refundRows, $petRefundRows, $giftRefundRows) as $r) {
        $refunds += (int) $r['n'];
        $game = $r['g'] ?? $r['game'];
        if (isset($games[$game])) {
            $games[$game]['refunds'] += (int) $r['n'];
        }
    }

    $sources = ss_breakdown($pdo, 'source', $p);
    $devices = ss_breakdown($pdo, 'device', $p);
    $countries = ss_breakdown($pdo, 'country', $p);

    foreach (ss_rows($pdo, 'SELECT os, COUNT(DISTINCT visitor, game) AS n FROM slowsunday_downloads WHERE environment = ? AND created_at >= ? GROUP BY os ORDER BY n DESC', $p) as $r) {
        $systems[$r['os']] = (int) $r['n'];
    }

    $pages = ss_rows($pdo, 'SELECT page, COUNT(DISTINCT visitor) AS visitors, COUNT(*) AS views FROM slowsunday_visits WHERE environment = ? AND created_at >= ? GROUP BY page ORDER BY visitors DESC, views DESC', $p);

    $dailyVisitors = array_column(ss_rows($pdo, 'SELECT DATE(created_at) AS d, SUM(landing) AS n FROM slowsunday_visits WHERE environment = ? AND created_at >= ? GROUP BY d', $p), 'n', 'd');
    $dailyDownloads = array_column(ss_rows($pdo, 'SELECT DATE(created_at) AS d, COUNT(DISTINCT visitor, game) AS n FROM slowsunday_downloads WHERE environment = ? AND created_at >= ? GROUP BY d', $p), 'n', 'd');
    for ($d = $from; $d <= $today; $d = date('Y-m-d', strtotime("$d +1 day"))) {
        $daily[] = ['date' => $d, 'visitors' => (int) ($dailyVisitors[$d] ?? 0), 'downloads' => (int) ($dailyDownloads[$d] ?? 0)];
        if ($range !== 'today') {
            $chartLabels[] = date('M j', strtotime($d));
            $chartVisitors[] = (int) ($dailyVisitors[$d] ?? 0);
            $chartDownloads[] = (int) ($dailyDownloads[$d] ?? 0);
        }
    }
} catch (PDOException $e) {
    $tableMissing = true;
    error_log('admin slowsunday-stats: ' . $e->getMessage());
}

$deviceNames = ['phone' => 'Phone', 'tablet' => 'Tablet', 'computer' => 'Computer'];
$osNames = ['windows' => 'Windows', 'mac' => 'Mac', 'linux' => 'Linux'];

if (isset($_GET['download'])) {
    $list = function (array $rows, string $key, callable $name): array {
        $out = [];
        foreach ($rows as $k => $r) {
            $out[] = [$key => $name((string) $k), 'visitors' => $r['visitors'], 'downloads' => $r['downloads']];
        }
        return $out;
    };
    $export = [
        'site' => 'slowsundaygames.com',
        'period' => $rangeMap[$range]['label'],
        'from' => $from,
        'to' => $today,
        'environment' => $env,
        'tables_missing' => $tableMissing,
        'notes' => [
            'A visitor counts once a day. Sources, devices and countries count only a visitor\'s first page of the day.',
            'Downloads count each visitor once per game.',
            'A player is a copy from this site that has started at least once. Played counts the copies that ran in the period.',
            'A refunded sale still counts as a sale in its period, and its money is left out of the revenue.',
            'A bundle counts as one sale in its own row, with all of its money. bundled_copies counts the copies of each game it gave.',
        ],
        'totals' => [
            'visitors' => $visitors, 'page_views' => $views, 'downloads' => $downloads, 'new_players' => $newPlayers, 'played' => $played,
            'checkouts' => $checkouts, 'sales' => $sales, 'refunds' => $refunds, 'revenue' => ss_money($revenue),
        ],
        'games' => array_values(array_map(fn ($g) => [
            'game' => $g['name'], 'page_visitors' => $g['visitors'], 'downloads' => $g['downloads'], 'new_players' => $g['new'], 'played' => $g['played'],
            'checkouts' => $g['checkouts'], 'sales' => $g['sales'], 'gifts' => $g['gifts'], 'bundled_copies' => $g['bundled'], 'free_weekend_claims' => $g['weekend'], 'refunds' => $g['refunds'], 'revenue' => ss_money($g['revenue']),
        ], $games)),
        'sources' => $list($sources, 'source', fn ($k) => $k === '' ? 'direct' : $k),
        'devices' => $list($devices, 'device', fn ($k) => $deviceNames[$k] ?? $k),
        'countries' => $list($countries, 'country', fn ($k) => $k === '' ? 'Unknown' : country_name($k)),
        'downloads_by_system' => array_map(fn ($os, $n) => ['system' => $osNames[$os] ?? $os, 'downloads' => $n], array_keys($systems), $systems),
        'pages' => array_map(fn ($r) => ['page' => $r['page'], 'visitors' => (int) $r['visitors'], 'views' => (int) $r['views']], $pages),
        'daily' => $daily,
    ];
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="slowsunday-stats-' . $range . '-' . date('Y-m-d') . '.json"');
    echo json_encode($export, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

include __DIR__ . '/../admin_header.php';
?>

<link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">

<div data-live-region>
<div class="control-bar">
    <div class="control-group">
        <span class="control-label">Period:</span>
        <div class="control-pills" data-live-filter>
            <?php foreach ($rangeMap as $key => $r): ?>
                <a href="?range=<?= $key ?>" class="control-pill <?= $range === $key ? 'active' : '' ?>"><?= htmlspecialchars($r['label']) ?></a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php if (!$tableMissing): ?>
    <div class="control-group control-spacer">
        <a href="?range=<?= $range ?>&amp;download=1" class="control-pill" download>Download all</a>
    </div>
    <?php endif; ?>
</div>

<?php if ($tableMissing): ?>
    <div class="empty-state">
        <strong>Slow Sunday stats tables not found.</strong>
        Run the CREATE TABLE statements in read-me/Slow-sunday-store.md. The page fills in with the first visit to slowsundaygames.com.
    </div>
<?php else: ?>

<div class="stats-grid">
    <div class="stat-card">
        <h3>Visitors</h3>
        <div class="value"><?= number_format($visitors) ?></div>
        <div class="subtext"><?= number_format($views) ?> page views</div>
    </div>
    <div class="stat-card">
        <h3>Downloads</h3>
        <div class="value"><?= number_format($downloads) ?></div>
        <div class="subtext"><?= ss_rate($downloads, $visitors) ?> of visitors</div>
    </div>
    <div class="stat-card">
        <h3>New players</h3>
        <div class="value"><?= number_format($newPlayers) ?></div>
        <div class="subtext"><?= number_format($played) ?> played in this period</div>
    </div>
    <div class="stat-card">
        <h3>Sales</h3>
        <div class="value"><?= number_format($sales) ?></div>
        <div class="subtext"><?= $refunds ? number_format($refunds) . ' refunded' : 'none refunded' ?></div>
    </div>
    <div class="stat-card">
        <h3>Revenue</h3>
        <div class="value"><?= htmlspecialchars(ss_money($revenue)) ?></div>
        <div class="subtext">after refunds</div>
    </div>
</div>

<?php if ($chartLabels): ?>
<div class="chart-row">
    <div class="chart-container">
        <h3>Visitors per day</h3>
        <div class="chart-canvas-box"><canvas id="ssVisitorsChart" role="img" aria-label="Visitors per day"></canvas></div>
    </div>
    <div class="chart-container">
        <h3>Downloads per day</h3>
        <div class="chart-canvas-box"><canvas id="ssDownloadsChart" role="img" aria-label="Downloads per day"></canvas></div>
    </div>
</div>
<?php endif; ?>

<div class="table-container">
    <h2>Games</h2>
    <div class="table-responsive">
        <table class="ss-table">
            <thead>
                <tr>
                    <th>Game</th>
                    <th>Page visitors</th>
                    <th>Downloads</th>
                    <th title="Downloads divided by page visitors">Download rate</th>
                    <th>New players</th>
                    <th>Played</th>
                    <th>Checkouts</th>
                    <th>Sales</th>
                    <th title="Sales, bundles included, divided by new players">Buy rate</th>
                    <th>Refunds</th>
                    <th>Revenue</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($games as $id => $g): ?>
                <?php $free = $id === 'pixeltwin'; ?>
                <?php $bundle = $id === $bundleId; ?>
                <tr>
                    <td><?= htmlspecialchars($g['name']) ?><?= $free ? ' <span class="ss-note">photo pets</span>' : '' ?><?= $g['weekend'] > 0 ? ' <span class="ss-note">' . number_format($g['weekend']) . ' free weekend ' . ($g['weekend'] === 1 ? 'claim' : 'claims') . '</span>' : '' ?></td>
                    <?php if ($bundle): ?>
                    <td>–</td><td>–</td><td>–</td><td>–</td><td>–</td>
                    <?php else: ?>
                    <td><?= number_format($g['visitors']) ?></td>
                    <td><?= number_format($g['downloads']) ?></td>
                    <td><?= ss_rate($g['downloads'], $g['visitors']) ?></td>
                    <td><?= number_format($g['new']) ?></td>
                    <td><?= number_format($g['played']) ?></td>
                    <?php endif; ?>
                    <td><?= $free ? '–' : number_format($g['checkouts']) ?></td>
                    <td><?= number_format($g['sales']) ?><?= $g['gifts'] > 0 ? ' <span class="ss-note">' . number_format($g['gifts']) . ' ' . ($g['gifts'] === 1 ? 'gift' : 'gifts') . '</span>' : '' ?><?= $g['bundled'] > 0 ? ' <span class="ss-note">+' . number_format($g['bundled']) . ' in bundles</span>' : '' ?></td>
                    <td><?= $free || $bundle ? '–' : ss_rate($g['sales'] + $g['bundled'], $g['new']) ?></td>
                    <td><?= number_format($g['refunds']) ?></td>
                    <td><?= htmlspecialchars(ss_money($g['revenue'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="ss-breakdowns">
    <?php
    ss_breakdown_card('Sources', $sources, fn ($k) => $k === '' ? 'direct' : $k);
    ss_breakdown_card('Devices', $devices, fn ($k) => $deviceNames[$k] ?? $k);
    ?>

    <div class="table-container">
        <h2>Downloads by system</h2>
        <?php if (!$systems): ?>
            <p class="ss-empty">No downloads in this period.</p>
        <?php else: ?>
        <div class="table-responsive"><table class="ss-table">
            <thead><tr><th></th><th>Downloads</th><th>Share</th></tr></thead>
            <tbody>
            <?php foreach ($systems as $os => $n): ?>
                <tr><td><?= htmlspecialchars($osNames[$os] ?? $os) ?></td><td><?= number_format($n) ?></td><td><?= ss_rate($n, $downloads) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </div>

    <?php ss_breakdown_card('Countries', array_slice($countries, 0, 12, true), fn ($k) => $k === '' ? 'Unknown' : country_name($k), 'ss-wide'); ?>

    <div class="table-container ss-wide">
        <h2>Pages</h2>
        <?php if (!$pages): ?>
            <p class="ss-empty">No visits in this period.</p>
        <?php else: ?>
        <div class="table-responsive"><table class="ss-table">
            <thead><tr><th></th><th>Visitors</th><th>Views</th></tr></thead>
            <tbody>
            <?php foreach (array_slice($pages, 0, 12) as $r): ?>
                <tr><td><code class="ss-code"><?= htmlspecialchars((string) $r['page']) ?></code></td><td><?= number_format((int) $r['visitors']) ?></td><td><?= number_format((int) $r['views']) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </div>
</div>

<p class="ss-footnote">
    A visitor counts once a day. A link ending in <code class="ss-code">?from=tiktok</code> or any other short tag shows under that name in Sources.
    A player is a copy from this site that has started at least once. Played counts the copies that ran in the period.
</p>

<?php if ($chartLabels): ?>
<script>
(function () {
    const labels = <?= json_encode($chartLabels) ?>;
    const series = {ssVisitorsChart: ['Visitors', <?= json_encode($chartVisitors) ?>], ssDownloadsChart: ['Downloads', <?= json_encode($chartDownloads) ?>]};

    function colors() {
        const css = getComputedStyle(document.documentElement);
        const dark = document.documentElement.getAttribute('data-theme') === 'dark';
        return {
            line: css.getPropertyValue(dark ? '--blue-400' : '--blue-600').trim(),
            fill: css.getPropertyValue(dark ? '--blue-400-alpha-20' : '--blue-600-alpha-10').trim(),
            grid: css.getPropertyValue(dark ? '--gray-700' : '--gray-200').trim(),
        };
    }

    const charts = Object.entries(series).map(([id, [label, data]]) => {
        const c = colors();
        return new Chart(document.getElementById(id), {
            type: 'line',
            data: {labels, datasets: [{label, data, borderColor: c.line, backgroundColor: c.fill, borderWidth: 2, cubicInterpolationMode: 'monotone', fill: true, pointRadius: 0, pointHoverRadius: 4, pointHitRadius: 12}]},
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
    });

    // The header's theme switch only recolours text, so the lines follow the theme here.
    if (window.ssThemeWatch) window.ssThemeWatch.disconnect();
    window.ssThemeWatch = new MutationObserver(() => charts.forEach((chart) => {
        const c = colors();
        Object.assign(chart.data.datasets[0], {borderColor: c.line, backgroundColor: c.fill});
        chart.options.scales.y.grid.color = c.grid;
        chart.update();
    }));
    window.ssThemeWatch.observe(document.documentElement, {attributes: true, attributeFilter: ['data-theme']});
})();
</script>
<?php endif; ?>

<?php endif; ?>
</div>

</div>
</body>
</html>
