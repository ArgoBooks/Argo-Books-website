<?php
require_once __DIR__ . '/_bootstrap.php';

require_method('POST');

if (rate_limit_hit('pixeltwin_session_ip', get_client_ip())) {
    send_rate_limited_response('pixeltwin_session_ip');
}

$ticket = pixeltwin_body()['ticket'] ?? '';
$steamId = is_string($ticket) ? pixeltwin_verify_ticket($ticket) : null;
if ($steamId === null) {
    send_error_response(401, 'Steam could not confirm this ticket', 'BAD_TICKET');
}

send_json_response(200, [
    'success' => true,
    'session' => pixeltwin_issue_session($steamId),
    'steamId' => $steamId,
]);
