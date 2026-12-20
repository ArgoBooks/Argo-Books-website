<?php
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../slowsunday/lib/itch_bundle.php';

$body = slowsunday_body();
slowsunday_rate_limit('slowsunday_itch_redeem_ip', get_client_ip());
$email = slowsunday_require_email($body);
slowsunday_rate_limit('slowsunday_itch_redeem_email', $email);

$redeem = slowsunday_redeem_itch_key(slowsunday_pdo(), $body['download_url_or_key'] ?? null, $email);
$game = $redeem['game'] !== null ? slowsunday_game($redeem['game']) : null;

switch ($redeem['result']) {
    case 'given':
        slowsunday_respond(200, [
            'result' => 'given',
            'game' => $game['id'],
            'message' => 'The full ' . $game['name'] . ' is yours. ' . slowsunday_itch_steps($game) . ($redeem['emailed'] ? ' We have emailed you these steps too.' : ''),
        ]);
    case 'owned':
        slowsunday_respond(200, [
            'result' => 'owned',
            'game' => $game['id'],
            'message' => 'You already have ' . $game['name'] . ' with this email. ' . slowsunday_itch_steps($game),
        ]);
    case 'bad_key':
        slowsunday_fail(400, 'BAD_KEY', 'That download link was not recognised. Copy the whole link from your itch.io library, the one that ends in /download/ and a long code.');
    case 'wrong_game':
        slowsunday_fail(400, 'WRONG_GAME', 'That link is for a game by someone else. Use the download link for Farmus, Fishus, Mosaicus or Legionus Maximus.');
    case 'redeemed':
        slowsunday_fail(409, 'ALREADY_REDEEMED', 'This download key has already been used with another email. If that was you, choose Restore purchase in the game with that email.');
    case 'unconfigured':
        slowsunday_fail(503, 'NOT_CONFIGURED', 'Unlocking itch.io keys is not switched on yet. Please email us your download link and we will unlock the game for you.');
    case 'unavailable':
        slowsunday_fail(503, 'ITCH_UNAVAILABLE', 'itch.io cannot be reached right now. Please try again in a few minutes.');
    default:
        slowsunday_fail(400, 'BAD_REQUEST', 'Please enter a valid email address.');
}
