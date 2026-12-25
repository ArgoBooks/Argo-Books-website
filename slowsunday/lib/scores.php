<?php
// A leaderboard row is one player's best run on one board, known by a one-way player code and a name the player chose.

require_once __DIR__ . '/play.php';

const SLOWSUNDAY_SCORES_GAMES = ['legionus'];
const SLOWSUNDAY_SCORES_MAX_SECONDS = 21600;
const SLOWSUNDAY_SCORES_MAX_KILLS_PER_SECOND = 40;
const SLOWSUNDAY_SCORES_MAX_SCORE_PER_KILL = 4;
const SLOWSUNDAY_SCORES_MAX_VOWS = 20;
const SLOWSUNDAY_SCORES_TOP = 10;
const SLOWSUNDAY_SCORES_ADMIN_TOP = 50;

// A name is refused when, after lower-casing and turning look-alike digits into letters, it contains any of these.
const SLOWSUNDAY_SCORES_BANNED_WORDS = [
    'fuck', 'shit', 'cunt', 'bitch', 'whore', 'slut', 'nigg', 'fagg', 'retard', 'rapist', 'nazi', 'hitler',
];

/**
 * The value as a whole number from 0 to 2,000,000,000, or null when it is not one; Godot writes whole floats such as 300.0, so those count too.
 */
function slowsunday_scores_whole(mixed $value): ?int
{
    if (is_float($value) && is_finite($value) && floor($value) === $value) {
        $value = abs($value) <= 2000000000 ? (int) $value : null;
    }
    return is_int($value) && $value >= 0 && $value <= 2000000000 ? $value : null;
}

/**
 * Whether the name is 3 to 16 letters, digits or underscores and holds none of the banned words.
 */
function slowsunday_scores_name_ok(mixed $name): bool
{
    if (!is_string($name) || preg_match('/^[A-Za-z0-9_]{3,16}\z/', $name) !== 1) {
        return false;
    }
    $plain = strtr(strtolower($name), ['0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '7' => 't', '_' => '']);
    foreach (SLOWSUNDAY_SCORES_BANNED_WORDS as $word) {
        if (str_contains($plain, $word)) {
            return false;
        }
    }
    return true;
}

/**
 * Whether the board id is a province's endless or decimatio board at a difficulty, or a daily board for a real date.
 */
function slowsunday_scores_board_ok(mixed $board): bool
{
    if (!is_string($board) || strlen($board) > 64) {
        return false;
    }
    if (preg_match('/^daily:(\d{4})-(\d{2})-(\d{2})\z/', $board, $m) === 1) {
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }
    return preg_match('/^[a-z]+:(endless|decimatio):(easy|medium|hard)\z/', $board) === 1;
}

/**
 * What is wrong with a score post as ['code' => ..., 'message' => ...], or null when it keeps every rule.
 *
 * @return array{code:string, message:string}|null
 */
function slowsunday_scores_problem(array $body): ?array
{
    $bad = fn (string $message): array => ['code' => 'BAD_REQUEST', 'message' => $message];

    $game = $body['game'] ?? null;
    if (!is_string($game) || !in_array($game, SLOWSUNDAY_SCORES_GAMES, true)) {
        return $bad('game must be legionus.');
    }
    $player = $body['player'] ?? null;
    if (!is_string($player) || preg_match('/^[0-9a-f]{64}\z/', $player) !== 1) {
        return $bad('player must be 64 lowercase hex characters.');
    }
    if (!slowsunday_scores_board_ok($body['board'] ?? null)) {
        return $bad('board must be <province>:<endless|decimatio>:<easy|medium|hard> or daily:<YYYY-MM-DD>.');
    }
    $version = $body['version'] ?? null;
    if (!is_string($version) || preg_match('/^[0-9A-Za-z.+-]{0,20}\z/', $version) !== 1) {
        return $bad('version must be at most 20 letters, digits, dots, plus or minus signs.');
    }
    $channel = $body['channel'] ?? null;
    if (!is_string($channel) || !isset(SLOWSUNDAY_PLAY_CHANNELS[$channel])) {
        return $bad('channel must be website, itch, steam or steam_demo.');
    }
    $score = slowsunday_scores_whole($body['score'] ?? null);
    $kills = slowsunday_scores_whole($body['kills'] ?? null);
    $seconds = slowsunday_scores_whole($body['seconds'] ?? null);
    if ($score === null || $kills === null || $seconds === null) {
        return $bad('score, kills and seconds must be whole numbers of 0 or more.');
    }
    if ($seconds > SLOWSUNDAY_SCORES_MAX_SECONDS) {
        return $bad('seconds must be at most 21600.');
    }
    if ($kills > SLOWSUNDAY_SCORES_MAX_KILLS_PER_SECOND * $seconds) {
        return $bad('kills must be at most 40 for each second.');
    }
    if ($score > SLOWSUNDAY_SCORES_MAX_SCORE_PER_KILL * $kills) {
        return $bad('score must be at most 4 for each kill.');
    }
    $vows = $body['vows'] ?? null;
    if (!is_array($vows) || !array_is_list($vows) || count($vows) > SLOWSUNDAY_SCORES_MAX_VOWS) {
        return $bad('vows must be a list of at most 20.');
    }
    foreach ($vows as $vow) {
        if (!is_string($vow) || preg_match('/^[a-z0-9_-]{1,32}\z/', $vow) !== 1) {
            return $bad('Each vow must be 1 to 32 lowercase letters, digits, underscores or hyphens.');
        }
    }
    if (strlen(implode(',', $vows)) > 255) {
        return $bad('vows are too long.');
    }
    if (!slowsunday_scores_name_ok($body['name'] ?? null)) {
        return ['code' => 'NAME_REFUSED', 'message' => 'Choose a name of 3 to 16 letters, digits or underscores that is not rude.'];
    }
    return null;
}

/**
 * Records a post that keeps the rules: a player's row keeps the higher score, with the details of that run, and takes the latest name.
 *
 * @return array{rank:int, of:int, best:int}
 */
function slowsunday_scores_record(PDO $pdo, array $post): array
{
    $env = current_environment();
    $vows = implode(',', $post['vows']);
    $score = (int) $post['score'];
    $kills = (int) $post['kills'];
    $seconds = (int) $post['seconds'];

    // MySQL applies the assignments in order, so score goes last: the others still compare against the old score.
    $pdo->prepare(
        'INSERT INTO slowsunday_scores (environment, game, board, player, name, score, kills, seconds, vows, channel, version)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE name = ?,
            kills = IF(? > score, ?, kills), seconds = IF(? > score, ?, seconds), vows = IF(? > score, ?, vows),
            channel = IF(? > score, ?, channel), version = IF(? > score, ?, version), score = GREATEST(score, ?)'
    )->execute([
        $env, $post['game'], $post['board'], $post['player'], $post['name'], $score, $kills, $seconds, $vows, $post['channel'], $post['version'],
        $post['name'],
        $score, $kills, $score, $seconds, $score, $vows,
        $score, $post['channel'], $score, $post['version'], $score,
    ]);

    $stmt = $pdo->prepare('SELECT score FROM slowsunday_scores WHERE environment = ? AND game = ? AND board = ? AND player = ?');
    $stmt->execute([$env, $post['game'], $post['board'], $post['player']]);
    $best = (int) $stmt->fetchColumn();

    return ['rank' => slowsunday_scores_rank($pdo, $post['game'], $post['board'], $best), 'of' => slowsunday_scores_count($pdo, $post['game'], $post['board']), 'best' => $best];
}

/**
 * The place a score takes on a board: 1 more than the visible rows with a higher score, so equal scores share a place.
 */
function slowsunday_scores_rank(PDO $pdo, string $game, string $board, int $score): int
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM slowsunday_scores WHERE environment = ? AND game = ? AND board = ? AND hidden = 0 AND score > ?');
    $stmt->execute([current_environment(), $game, $board, $score]);
    return (int) $stmt->fetchColumn() + 1;
}

/**
 * How many visible rows a board holds.
 */
function slowsunday_scores_count(PDO $pdo, string $game, string $board): int
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM slowsunday_scores WHERE environment = ? AND game = ? AND board = ? AND hidden = 0');
    $stmt->execute([current_environment(), $game, $board]);
    return (int) $stmt->fetchColumn();
}

/**
 * The best visible rows of a board, best first, each with its place. Among equal scores the row that last changed earlier comes first.
 *
 * @return list<array{rank:int, name:string, score:int, kills:int, seconds:int}>
 */
function slowsunday_scores_top(PDO $pdo, string $game, string $board, int $limit = SLOWSUNDAY_SCORES_TOP): array
{
    $stmt = $pdo->prepare(
        'SELECT name, score, kills, seconds FROM slowsunday_scores
         WHERE environment = ? AND game = ? AND board = ? AND hidden = 0
         ORDER BY score DESC, updated_at ASC, id ASC LIMIT ' . max(1, $limit)
    );
    $stmt->execute([current_environment(), $game, $board]);
    $top = [];
    foreach ($stmt->fetchAll() as $i => $r) {
        $score = (int) $r['score'];
        $top[] = [
            'rank' => $i > 0 && $score === $top[$i - 1]['score'] ? $top[$i - 1]['rank'] : $i + 1,
            'name' => $r['name'], 'score' => $score, 'kills' => (int) $r['kills'], 'seconds' => (int) $r['seconds'],
        ];
    }
    return $top;
}

/**
 * What a board shows: its top 10, the asking player's place and score, or null when they have no visible row, and how many rows it holds.
 *
 * @return array{top:list<array>, you:array{rank:int, score:int}|null, of:int}
 */
function slowsunday_scores_board(PDO $pdo, string $game, string $board, ?string $player): array
{
    $you = null;
    if ($player !== null) {
        $stmt = $pdo->prepare('SELECT score FROM slowsunday_scores WHERE environment = ? AND game = ? AND board = ? AND player = ? AND hidden = 0');
        $stmt->execute([current_environment(), $game, $board, $player]);
        $score = $stmt->fetchColumn();
        if ($score !== false) {
            $you = ['rank' => slowsunday_scores_rank($pdo, $game, $board, (int) $score), 'score' => (int) $score];
        }
    }
    return ['top' => slowsunday_scores_top($pdo, $game, $board), 'you' => $you, 'of' => slowsunday_scores_count($pdo, $game, $board)];
}

/**
 * Shows or hides one row from the admin page; hiding takes it off the board and out of every place.
 */
function slowsunday_scores_set_hidden(PDO $pdo, int $id, bool $hidden): bool
{
    $stmt = $pdo->prepare('UPDATE slowsunday_scores SET hidden = ? WHERE environment = ? AND id = ?');
    $stmt->execute([$hidden ? 1 : 0, current_environment(), $id]);
    return $stmt->rowCount() > 0;
}

/**
 * Every board of a game that has a row, with its row count and when it last changed, the busiest first.
 *
 * @return list<array{board:string, rows:int, hidden:int}>
 */
function slowsunday_scores_boards(PDO $pdo, string $game): array
{
    $stmt = $pdo->prepare(
        'SELECT board, COUNT(*) AS total, SUM(hidden) AS hidden FROM slowsunday_scores
         WHERE environment = ? AND game = ? GROUP BY board ORDER BY MAX(updated_at) DESC, board'
    );
    $stmt->execute([current_environment(), $game]);
    return array_map(fn ($r) => ['board' => $r['board'], 'rows' => (int) $r['total'], 'hidden' => (int) $r['hidden']], $stmt->fetchAll());
}

/**
 * The best rows of a board for the admin page, hidden ones included and marked.
 *
 * @return list<array>
 */
function slowsunday_scores_admin_rows(PDO $pdo, string $game, string $board): array
{
    $stmt = $pdo->prepare(
        'SELECT id, name, score, kills, seconds, vows, channel, version, hidden, updated_at FROM slowsunday_scores
         WHERE environment = ? AND game = ? AND board = ?
         ORDER BY score DESC, updated_at ASC, id ASC LIMIT ' . SLOWSUNDAY_SCORES_ADMIN_TOP
    );
    $stmt->execute([current_environment(), $game, $board]);
    return $stmt->fetchAll();
}
