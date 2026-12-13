<?php
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../pixeltwin/lib/pipeline.php';
require_once __DIR__ . '/../../pixeltwin/lib/web_txn.php';

require_method('POST');

$steamId = pixeltwin_require_session();

if (rate_limit_hit('pixeltwin_poll_steam', $steamId)) {
    send_rate_limited_response('pixeltwin_poll_steam');
}

$body = ['success' => true, 'orders' => pixeltwin_orders_for($pdo, $steamId)];
if (pixeltwin_is_web_player($steamId)) {
    $body['credits'] = pixeltwin_web_credits($pdo, $steamId);
}
send_json_response(200, $body);
