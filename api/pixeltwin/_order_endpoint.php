<?php
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../pixeltwin/lib/orders.php';
require_once __DIR__ . '/../../pixeltwin/lib/pipeline.php';

require_method('POST');

$steamId = pixeltwin_require_session();

if (rate_limit_hit('pixeltwin_poll_steam', $steamId)) {
    send_rate_limited_response('pixeltwin_poll_steam');
}

$body = pixeltwin_body();
$orderId = $body['orderId'] ?? null;
if (!is_int($orderId) || $orderId < 1) {
    send_error_response(400, 'An order is required', 'BAD_ORDER');
}
$order = pixeltwin_order_for($pdo, $orderId, $steamId);
if ($order === null) {
    send_error_response(404, 'That order was not found', 'ORDER_NOT_FOUND');
}
