<?php
require_once __DIR__ . '/_bootstrap.php';

$body = slowsunday_body();
slowsunday_rate_limit('slowsunday_checkout_ip', get_client_ip());
$game = slowsunday_require_game($body);
$install = slowsunday_require_install($body);

slowsunday_respond(200, ['url' => slowsunday_create_checkout(slowsunday_pdo(), $game, $install)]);
