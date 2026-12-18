<?php
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../slowsunday/lib/giveaway_codes.php';

$body = slowsunday_body();
slowsunday_rate_limit('slowsunday_redeem_ip', get_client_ip());
$game = slowsunday_game($body['game'] ?? null);
if ($game === null) {
    slowsunday_fail(400, 'BAD_REQUEST', 'The store does not sell that game.');
}
$install = slowsunday_require_install($body);
slowsunday_rate_limit('slowsunday_redeem_install', slowsunday_install_hash($install));
$code = $body['code'] ?? null;
if (!is_string($code)) {
    slowsunday_fail(400, 'BAD_REQUEST', 'A code is required.');
}

$result = slowsunday_redeem_giveaway_code(slowsunday_pdo(), $code, $game, $install);
if ($result['result'] === 'other_game') {
    slowsunday_fail(400, 'OTHER_GAME', 'That code is for ' . (slowsunday_game($result['game'])['name'] ?? 'another game') . '.');
}
if ($result['result'] !== 'owned') {
    slowsunday_fail(400, 'WRONG_CODE', 'That code is not right, or it has already been used on ' . SLOWSUNDAY_GIVEAWAY_CODE_INSTALLS . ' computers.');
}
slowsunday_respond(200, ['owned' => true]);
