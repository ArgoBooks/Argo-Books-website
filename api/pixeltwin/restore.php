<?php
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../pixeltwin/lib/recovery.php';

require_method('POST');

$player = pixeltwin_require_session();

if (rate_limit_hit('pixeltwin_restore_ip', get_client_ip())) {
    send_rate_limited_response('pixeltwin_restore_ip');
}

$body = pixeltwin_body();
$email = slowsunday_normalize_email($body['email'] ?? null);
if ($email === null) {
    send_error_response(400, 'Please enter a valid email address', 'BAD_EMAIL');
}
if (rate_limit_hit('pixeltwin_restore_email', $email)) {
    send_rate_limited_response('pixeltwin_restore_email');
}
$code = $body['code'] ?? null;
if (!is_string($code) && !is_int($code)) {
    send_error_response(400, 'A code is required', 'BAD_REQUEST');
}

$recovered = pixeltwin_is_web_player($player) ? pixeltwin_recover($pdo, $email, trim((string) $code), $player) : null;
if ($recovered === null) {
    send_error_response(400, 'That code is not right, or it has expired. Please ask for a new one.', 'WRONG_CODE');
}
send_json_response(200, ['success' => true, 'pets' => $recovered['pets'], 'moved' => $recovered['moved']]);
