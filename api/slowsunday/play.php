<?php
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../slowsunday/lib/play.php';

// A failed save answers 503 through the bootstrap, so the game keeps the time and milestones and sends them with its next report.
$body = slowsunday_body();
slowsunday_rate_limit('slowsunday_play_ip', get_client_ip());
$problem = slowsunday_play_problem($body);
if ($problem !== null) {
    slowsunday_fail(400, 'BAD_REQUEST', $problem);
}
slowsunday_rate_limit('slowsunday_play_player', $body['player']);

if (!is_nontracked_ip(get_client_ip())) {
    slowsunday_record_play(slowsunday_pdo(), $body);
}
slowsunday_respond(200, ['ok' => true]);
