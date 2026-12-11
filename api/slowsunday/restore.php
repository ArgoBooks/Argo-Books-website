<?php
require_once __DIR__ . '/_bootstrap.php';

$body = slowsunday_body();
slowsunday_rate_limit('slowsunday_restore_ip', get_client_ip());
$email = slowsunday_require_email($body);
slowsunday_rate_limit('slowsunday_restore_email', $email);
$code = $body['code'] ?? null;
if (!is_string($code) && !is_int($code)) {
    slowsunday_fail(400, 'BAD_REQUEST', 'A code is required.');
}
$game = slowsunday_require_game($body);
$install = slowsunday_require_install($body);

$result = slowsunday_restore(slowsunday_pdo(), $email, trim((string) $code), $game, $install);
if ($result === 'wrong_code') {
    slowsunday_fail(400, 'WRONG_CODE', 'That code is not right, or it has expired. Please ask for a new one.');
}
if ($result === 'not_owned') {
    slowsunday_fail(404, 'NOT_OWNED', 'This email has not bought ' . $game['name'] . '.');
}
slowsunday_respond(200, ['owned' => true]);
