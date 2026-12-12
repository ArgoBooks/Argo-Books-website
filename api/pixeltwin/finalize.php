<?php
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../pixeltwin/lib/web_txn.php';

require_method('POST');

$steamId = pixeltwin_require_session();
$body = pixeltwin_body();

$limit = pixeltwin_finalize_limit_hit($steamId, $body['authorized'] ?? null, get_client_ip());
if ($limit !== null) {
    send_rate_limited_response($limit);
}

$orderId = $body['orderId'] ?? null;
if (!is_int($orderId) || $orderId < 1) {
    send_error_response(400, 'An order is required', 'BAD_ORDER');
}
if (!is_bool($body['authorized'] ?? null)) {
    send_error_response(400, 'authorized must be true or false', 'BAD_REQUEST');
}

$result = pixeltwin_is_web_player($steamId)
    ? pixeltwin_finalize_web($pdo, $steamId, $orderId, $body['authorized'])
    : pixeltwin_finalize($pdo, $steamId, $orderId, $body['authorized']);
send_json_response($result['status'], $result['body']);
