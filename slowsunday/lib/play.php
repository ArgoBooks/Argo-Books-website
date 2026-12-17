<?php
// A player is only a one-way code of a random key their copy keeps, so nothing here leads back to a person.

require_once __DIR__ . '/stats.php';

const SLOWSUNDAY_PLAY_CHANNELS = ['website' => 'Website', 'itch' => 'itch', 'steam' => 'Steam', 'steam_demo' => 'Steam demo'];
const SLOWSUNDAY_PLAY_MAX_SECONDS = 3600;
const SLOWSUNDAY_PLAY_MAX_MILESTONES = 50;

/**
 * The value as a whole number, or null when it is not one; Godot writes whole floats such as 300.0, so those count too.
 */
function slowsunday_play_whole(mixed $value): ?int
{
    if (is_int($value)) {
        return $value;
    }
    return is_float($value) && is_finite($value) && floor($value) === $value && abs($value) <= 86400 ? (int) $value : null;
}

/**
 * What is wrong with a report, or null when it keeps every rule of the request the games send.
 */
function slowsunday_play_problem(array $body): ?string
{
    $game = $body['game'] ?? null;
    if (!is_string($game) || !isset(SLOWSUNDAY_STATS_GAMES[$game])) {
        return 'game must be farmus, fishus, mosaicus, legionus or pixeltwin.';
    }
    $channel = $body['channel'] ?? null;
    if (!is_string($channel) || !isset(SLOWSUNDAY_PLAY_CHANNELS[$channel])) {
        return 'channel must be website, itch, steam or steam_demo.';
    }
    $player = $body['player'] ?? null;
    if (!is_string($player) || preg_match('/^[0-9a-f]{64}\z/', $player) !== 1) {
        return 'player must be 64 lowercase hex characters.';
    }
    $version = $body['version'] ?? null;
    if (!is_string($version) || preg_match('/^[0-9A-Za-z.+-]{0,20}\z/', $version) !== 1) {
        return 'version must be at most 20 letters, digits, dots, plus or minus signs.';
    }
    if (!is_bool($body['start'] ?? null)) {
        return 'start must be true or false.';
    }
    $seconds = slowsunday_play_whole($body['seconds'] ?? null);
    if ($seconds === null || $seconds < 0 || $seconds > SLOWSUNDAY_PLAY_MAX_SECONDS) {
        return 'seconds must be a whole number from 0 to 3600.';
    }
    $focused = slowsunday_play_whole($body['focused'] ?? null);
    if ($focused === null || $focused < 0 || $focused > $seconds) {
        return 'focused must be a whole number from 0 to seconds.';
    }
    $milestones = $body['milestones'] ?? null;
    if (!is_array($milestones) || !array_is_list($milestones) || count($milestones) > SLOWSUNDAY_PLAY_MAX_MILESTONES) {
        return 'milestones must be a list of at most 50.';
    }
    foreach ($milestones as $milestone) {
        if (!is_string($milestone) || preg_match('/^[a-z0-9][a-z0-9:_-]{0,59}\z/', $milestone) !== 1) {
            return 'Each milestone must be 1 to 60 lowercase letters, digits, colons, underscores or hyphens, starting with a letter or digit.';
        }
    }
    return null;
}

/**
 * Adds a report that keeps the rules to today's row for its player, and notes each milestone the first time it comes.
 */
function slowsunday_record_play(PDO $pdo, array $report): void
{
    $env = current_environment();
    $sessions = $report['start'] ? 1 : 0;
    $seconds = (int) $report['seconds'];
    $focused = (int) $report['focused'];
    $own = !$pdo->inTransaction();
    if ($own) {
        $pdo->beginTransaction();
    }
    try {
        // A day holds at most a day of play, so one faulty copy cannot swamp the averages.
        $pdo->prepare(
            'INSERT INTO slowsunday_play_days (environment, game, channel, player, day, seconds, focused, sessions, version)
             VALUES (?, ?, ?, ?, CURDATE(), ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE channel = ?, version = ?, seconds = LEAST(seconds + ?, 86400), focused = LEAST(focused + ?, 86400), sessions = sessions + ?'
        )->execute([
            $env, $report['game'], $report['channel'], $report['player'], $seconds, $focused, $sessions, $report['version'],
            $report['channel'], $report['version'], $seconds, $focused, $sessions,
        ]);

        $milestones = array_values(array_unique($report['milestones']));
        if ($milestones) {
            $params = [];
            foreach ($milestones as $milestone) {
                array_push($params, $env, $report['game'], $report['channel'], $report['player'], $milestone);
            }
            $rows = implode(', ', array_fill(0, count($milestones), '(?, ?, ?, ?, ?, NOW())'));
            $pdo->prepare("INSERT IGNORE INTO slowsunday_play_milestones (environment, game, channel, player, milestone, reached_at) VALUES $rows")->execute($params);
        }
        if ($own) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($own) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * The condition that keeps play rows to this environment and, when they are chosen, one game and one channel.
 *
 * @return array{0:string, 1:array}
 */
function slowsunday_play_filter(?string $game, ?string $channel): array
{
    $sql = 'environment = ?';
    $params = [current_environment()];
    if ($game !== null) {
        $sql .= ' AND game = ?';
        $params[] = $game;
    }
    if ($channel !== null) {
        $sql .= ' AND channel = ?';
        $params[] = $channel;
    }
    return [$sql, $params];
}

/**
 * The first day any copy reported, or null before the first report.
 */
function slowsunday_play_first_day(PDO $pdo): ?string
{
    $stmt = $pdo->prepare('SELECT MIN(day) FROM slowsunday_play_days WHERE environment = ?');
    $stmt->execute([current_environment()]);
    $day = $stmt->fetchColumn();
    return is_string($day) ? $day : null;
}

/**
 * Players, play time, returns and the end of the free part for the days from $from to $today, for all games together and for each game.
 *
 * @return array{all:array, games:array<string, array>}
 */
function slowsunday_play_overview(PDO $pdo, string $from, string $today, ?string $game = null, ?string $channel = null): array
{
    [$where, $params] = slowsunday_play_filter($game, $channel);
    $counts = [];
    foreach (array_keys(SLOWSUNDAY_STATS_GAMES) as $id) {
        if ($game === null || $game === $id) {
            $counts[$id] = ['times' => [], 'seconds' => 0, 'focused' => 0, 'days' => 0, 'new' => 0, 'returned' => 0, 'week_new' => 0, 'week_returned' => 0, 'free_end' => 0, 'bought' => 0];
        }
    }

    $stmt = $pdo->prepare("SELECT game, SUM(seconds) AS seconds, SUM(focused) AS focused, COUNT(*) AS days FROM slowsunday_play_days WHERE $where AND day >= ? GROUP BY game, player");
    $stmt->execute([...$params, $from]);
    foreach ($stmt->fetchAll() as $r) {
        if (isset($counts[$r['game']])) {
            $counts[$r['game']]['times'][] = (int) $r['seconds'];
            $counts[$r['game']]['seconds'] += (int) $r['seconds'];
            $counts[$r['game']]['focused'] += (int) $r['focused'];
            $counts[$r['game']]['days'] += (int) $r['days'];
        }
    }

    // A player's first day is their earliest row under the same filters, so a copy new to a channel is new there.
    $weekAgo = date('Y-m-d', strtotime("$today -7 days"));
    $stmt = $pdo->prepare(
        "SELECT game, COUNT(*) AS new_players, SUM(days > 1) AS returned, SUM(first_day <= ?) AS week_new,
                SUM(first_day <= ? AND last_day >= first_day + INTERVAL 7 DAY) AS week_returned
         FROM (SELECT game, MIN(day) AS first_day, MAX(day) AS last_day, COUNT(*) AS days FROM slowsunday_play_days WHERE $where GROUP BY game, player) AS p
         WHERE first_day >= ?
         GROUP BY game"
    );
    $stmt->execute([$weekAgo, $weekAgo, ...$params, $from]);
    foreach ($stmt->fetchAll() as $r) {
        if (isset($counts[$r['game']])) {
            $counts[$r['game']]['new'] = (int) $r['new_players'];
            $counts[$r['game']]['returned'] = (int) $r['returned'];
            $counts[$r['game']]['week_new'] = (int) $r['week_new'];
            $counts[$r['game']]['week_returned'] = (int) $r['week_returned'];
        }
    }

    $stmt = $pdo->prepare(
        "SELECT m.game,
                COUNT(DISTINCT CASE WHEN m.milestone IN ('trial_end', 'demo_end') THEN m.player END) AS free_end,
                COUNT(DISTINCT CASE WHEN m.milestone = 'bought' THEN m.player END) AS bought
         FROM slowsunday_play_milestones m
         JOIN (SELECT DISTINCT game, player FROM slowsunday_play_days WHERE $where AND day >= ?) AS a ON a.game = m.game AND a.player = m.player
         WHERE m.environment = ? AND m.milestone IN ('trial_end', 'demo_end', 'bought')
         GROUP BY m.game"
    );
    $stmt->execute([...$params, $from, current_environment()]);
    foreach ($stmt->fetchAll() as $r) {
        if (isset($counts[$r['game']])) {
            $counts[$r['game']]['free_end'] = (int) $r['free_end'];
            $counts[$r['game']]['bought'] = (int) $r['bought'];
        }
    }

    return [
        'all' => slowsunday_play_figures(array_values($counts)),
        'games' => array_map(fn (array $c) => slowsunday_play_figures([$c]), $counts),
    ];
}

/**
 * The page's figures from one or more games' counts added together.
 */
function slowsunday_play_figures(array $counts): array
{
    $sum = ['times' => [], 'seconds' => 0, 'focused' => 0, 'days' => 0, 'new' => 0, 'returned' => 0, 'week_new' => 0, 'week_returned' => 0, 'free_end' => 0, 'bought' => 0];
    foreach ($counts as $c) {
        foreach ($sum as $key => $value) {
            $sum[$key] = $key === 'times' ? array_merge($value, $c['times']) : $value + $c[$key];
        }
    }
    $players = count($sum['times']);
    return [
        'players' => $players,
        'new_players' => $sum['new'],
        'median_seconds' => slowsunday_play_median($sum['times']),
        'average_seconds' => $players ? (int) round($sum['seconds'] / $players) : 0,
        'seconds' => $sum['seconds'],
        'focused_seconds' => $sum['focused'],
        'average_days' => $players ? round($sum['days'] / $players, 1) : 0.0,
        'came_back' => $sum['returned'],
        'week_new_players' => $sum['week_new'],
        'came_back_after_a_week' => $sum['week_returned'],
        'reached_free_end' => $sum['free_end'],
        'bought' => $sum['bought'],
    ];
}

/**
 * Players on each day from $from to $today, with a zero for a day nobody played.
 *
 * @return array<string, int>
 */
function slowsunday_play_daily(PDO $pdo, string $from, string $today, ?string $game = null, ?string $channel = null): array
{
    [$where, $params] = slowsunday_play_filter($game, $channel);
    $stmt = $pdo->prepare("SELECT day, COUNT(*) AS n FROM slowsunday_play_days WHERE $where AND day >= ? GROUP BY day");
    $stmt->execute([...$params, $from]);
    $counts = array_column($stmt->fetchAll(), 'n', 'day');
    $daily = [];
    for ($d = $from; $d <= $today; $d = date('Y-m-d', strtotime("$d +1 day"))) {
        $daily[$d] = (int) ($counts[$d] ?? 0);
    }
    return $daily;
}

/**
 * How many of the game's players in the period have reached each milestone, at any time, most reached first.
 *
 * @return array<string, int>
 */
function slowsunday_play_milestones(PDO $pdo, string $from, string $game, ?string $channel = null): array
{
    [$where, $params] = slowsunday_play_filter($game, $channel);
    $stmt = $pdo->prepare(
        "SELECT m.milestone, COUNT(*) AS n
         FROM slowsunday_play_milestones m
         JOIN (SELECT DISTINCT player FROM slowsunday_play_days WHERE $where AND day >= ?) AS a ON a.player = m.player
         WHERE m.environment = ? AND m.game = ?
         GROUP BY m.milestone
         ORDER BY n DESC, m.milestone"
    );
    $stmt->execute([...$params, $from, current_environment(), $game]);
    $milestones = [];
    foreach ($stmt->fetchAll() as $r) {
        $milestones[(string) $r['milestone']] = (int) $r['n'];
    }
    return $milestones;
}

/**
 * A milestone as the admin page names it, such as "Stage 3: First vineyard" for stage:03-first-vineyard.
 */
function slowsunday_play_milestone_name(string $milestone, string $game = ''): string
{
    if ($milestone === 'trial_end') {
        return 'Reached the end of the free part';
    }
    if ($milestone === 'demo_end') {
        return 'Reached the end of the demo';
    }
    if ($milestone === 'bought') {
        return $game === 'pixeltwin' ? 'Bought a photo pet' : 'Bought';
    }
    if (preg_match('/^stage:(\d+)-(.+)$/', $milestone, $m)) {
        return 'Stage ' . (int) $m[1] . ': ' . slowsunday_play_words($m[2]);
    }
    if (str_starts_with($milestone, 'ach:')) {
        return 'Achievement: ' . slowsunday_play_words(substr($milestone, 4));
    }
    return slowsunday_play_words($milestone);
}

function slowsunday_play_words(string $slug): string
{
    return ucfirst(trim((string) preg_replace('/[_:-]+/', ' ', $slug)));
}

/**
 * @param int[] $values
 */
function slowsunday_play_median(array $values): int
{
    if (!$values) {
        return 0;
    }
    sort($values);
    $middle = intdiv(count($values), 2);
    return count($values) % 2 === 1 ? $values[$middle] : (int) round(($values[$middle - 1] + $values[$middle]) / 2);
}

/**
 * A length of time as "45s", "12m" or "2h 5m".
 */
function slowsunday_play_duration(int $seconds): string
{
    if ($seconds < 60) {
        return $seconds . 's';
    }
    $minutes = intdiv($seconds, 60);
    return $minutes < 60 ? $minutes . 'm' : intdiv($minutes, 60) . 'h ' . ($minutes % 60) . 'm';
}
