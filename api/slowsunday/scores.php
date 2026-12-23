<?php
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../slowsunday/lib/scores.php';

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if ($method !== 'GET' && $method !== 'POST') {
    header('Allow: GET, POST');
    slowsunday_fail(405, 'BAD_REQUEST', 'Send this as a GET or a POST.');
}

if ($method === 'GET') {
    // Reading has its own count per address so a menu that loads several boards never uses up the posts.
    slowsunday_rate_limit('slowsunday_scores_ip', 'read:' . get_client_ip());
    $game = $_GET['game'] ?? null;
    $board = $_GET['board'] ?? null;
    $player = $_GET['player'] ?? null;
    if (!is_string($game) || !in_array($game, SLOWSUNDAY_SCORES_GAMES, true)) {
        slowsunday_fail(400, 'BAD_REQUEST', 'game must be legionus.');
    }
    if (!slowsunday_scores_board_ok($board)) {
        slowsunday_fail(400, 'BAD_REQUEST', 'board must be <province>:<endless|decimatio>:<easy|medium|hard> or daily:<YYYY-MM-DD>.');
    }
    if ($player !== null && (!is_string($player) || preg_match('/^[0-9a-f]{64}\z/', $player) !== 1)) {
        slowsunday_fail(400, 'BAD_REQUEST', 'player must be 64 lowercase hex characters.');
    }
    slowsunday_respond(200, slowsunday_scores_board(slowsunday_pdo(), $game, $board, $player));
}

$body = slowsunday_body();
slowsunday_rate_limit('slowsunday_scores_ip', get_client_ip());
$problem = slowsunday_scores_problem($body);
if ($problem !== null) {
    slowsunday_fail(400, $problem['code'], $problem['message']);
}
slowsunday_rate_limit('slowsunday_scores_player', $body['player']);

slowsunday_respond(200, ['ok' => true] + slowsunday_scores_record(slowsunday_pdo(), $body));
