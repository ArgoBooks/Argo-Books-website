<?php
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../pixeltwin/lib/web_txn.php';

require_method('POST');

$steamId = pixeltwin_require_session();

if (rate_limit_hit('pixeltwin_buy_steam', $steamId)) {
    send_rate_limited_response('pixeltwin_buy_steam');
}
if (rate_limit_hit('pixeltwin_buy_ip', get_client_ip())) {
    send_rate_limited_response('pixeltwin_buy_ip');
}

$body = pixeltwin_body();
$orderId = $body['orderId'] ?? null;
if (!is_int($orderId) || $orderId < 1) {
    send_error_response(400, 'An order is required', 'BAD_ORDER');
}
$language = is_string($body['language'] ?? null) ? $body['language'] : 'english';

$result = pixeltwin_is_web_player($steamId)
    ? pixeltwin_buy_web($pdo, $steamId, $orderId, ($body['pack'] ?? false) === true)
    : pixeltwin_buy($pdo, $steamId, $orderId, $language);
send_json_response($result['status'], $result['body']);
