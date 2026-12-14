<?php
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../pixeltwin/lib/gifts.php';

require_method('POST');

$player = pixeltwin_require_session();

if (rate_limit_hit('pixeltwin_gift_redeem_ip', get_client_ip())) {
    send_rate_limited_response('pixeltwin_gift_redeem_ip');
}
if (rate_limit_hit('pixeltwin_gift_redeem_player', $player)) {
    send_rate_limited_response('pixeltwin_gift_redeem_player');
}
if (!pixeltwin_is_web_player($player)) {
    send_error_response(403, 'Gift codes work in the copy of Pixel Twin from slowsundaygames.com.', 'WEB_ONLY');
}

$code = pixeltwin_normalize_gift_code(pixeltwin_body()['code'] ?? null);
$redeemed = $code === null ? ['result' => 'wrong'] : pixeltwin_redeem_gift($pdo, $player, $code);
if ($redeemed['result'] === 'wrong') {
    send_error_response(400, "That gift code isn't right. Check it and try again.", 'WRONG_CODE');
}
if ($redeemed['result'] === 'cancelled') {
    send_error_response(409, 'That gift code was cancelled and can no longer be used.', 'GIFT_CANCELLED');
}
send_json_response(200, [
    'success' => true,
    'result' => $redeemed['result'],
    'credits' => pixeltwin_web_credits($pdo, $player),
    'pets' => $redeemed['pets'],
    'moved' => $redeemed['moved'],
]);
