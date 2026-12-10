<?php
require_once __DIR__ . '/_bootstrap.php';

$body = slowsunday_body();
slowsunday_rate_limit('slowsunday_status_ip', get_client_ip());
$game = slowsunday_require_game($body);
$install = slowsunday_require_install($body);
slowsunday_rate_limit('slowsunday_status_install', slowsunday_install_hash($install));

slowsunday_respond(200, ['owned' => slowsunday_status(slowsunday_pdo(), $game, $install)]);
