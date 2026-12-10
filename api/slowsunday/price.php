<?php
require_once __DIR__ . '/_bootstrap.php';

$body = slowsunday_body();
slowsunday_rate_limit('slowsunday_price_ip', get_client_ip());
$game = slowsunday_require_game($body);

slowsunday_respond(200, ['price' => slowsunday_price_label($game)]);
