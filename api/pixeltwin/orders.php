<?php
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../pixeltwin/lib/pipeline.php';

require_method('POST');

$steamId = pixeltwin_require_session();

if (rate_limit_hit('pixeltwin_poll_steam', $steamId)) {
    send_rate_limited_response('pixeltwin_poll_steam');
}

send_json_response(200, ['success' => true, 'orders' => pixeltwin_orders_for($pdo, $steamId)]);
