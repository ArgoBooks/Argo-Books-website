<?php
require_once __DIR__ . '/_bootstrap.php';

require_method('POST');

if (rate_limit_hit('pixeltwin_session_ip', get_client_ip())) {
    send_rate_limited_response('pixeltwin_session_ip');
}

$body = pixeltwin_body();
if (isset($body['key'])) {
    $player = is_string($body['key']) ? pixeltwin_web_player($body['key']) : null;
    if ($player === null) {
        send_error_response(401, 'This copy of Pixel Twin could not sign in', 'BAD_KEY');
    }
} else {
    $ticket = $body['ticket'] ?? '';
    $player = is_string($ticket) ? pixeltwin_verify_ticket($ticket) : null;
    if ($player === null) {
        send_error_response(401, 'Steam could not confirm this ticket', 'BAD_TICKET');
    }
}

$response = ['success' => true, 'session' => pixeltwin_issue_session($player)];
if (!pixeltwin_is_web_player($player)) {
    $response['steamId'] = $player;
}
send_json_response(200, $response);
