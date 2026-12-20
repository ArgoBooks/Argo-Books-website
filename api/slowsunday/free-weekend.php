<?php
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../slowsunday/lib/free_weekend.php';

$body = slowsunday_body();
slowsunday_rate_limit('slowsunday_free_weekend_ip', get_client_ip());
$email = slowsunday_require_email($body);
slowsunday_rate_limit('slowsunday_free_weekend_email', $email);

$claim = slowsunday_claim_free_weekend(slowsunday_pdo(), $email, ($body['newsletter'] ?? false) === true);
$game = slowsunday_game(SLOWSUNDAY_FREE_WEEKEND['game']);
$steps = slowsunday_free_weekend_steps($game);

switch ($claim['result']) {
    case 'given':
        slowsunday_respond(200, [
            'result' => 'given',
            'message' => $game['name'] . ' is yours to keep. ' . $steps . ($claim['emailed'] ? ' We have emailed you these steps too.' : ''),
        ]);
    case 'owned':
        slowsunday_respond(200, [
            'result' => 'owned',
            'message' => 'You already have ' . $game['name'] . ' with this email. ' . $steps,
        ]);
    case 'before':
        slowsunday_fail(403, 'NOT_STARTED', 'The free weekend has not started yet. Come back on ' . date('l, F j', strtotime(SLOWSUNDAY_FREE_WEEKEND['starts'])) . '.');
    case 'over':
        slowsunday_fail(403, 'ENDED', 'The free weekend is over. ' . $game['name'] . ' is still free to try, and one purchase unlocks the whole game.');
    default:
        slowsunday_fail(400, 'BAD_REQUEST', 'Please enter a valid email address.');
}
