<?php
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../pixeltwin/lib/recovery.php';

require_method('POST');

if (rate_limit_hit('pixeltwin_restore_code_ip', get_client_ip())) {
    send_rate_limited_response('pixeltwin_restore_code_ip');
}

$body = pixeltwin_body();
$email = slowsunday_normalize_email($body['email'] ?? null);
if ($email === null) {
    send_error_response(400, 'Please enter a valid email address', 'BAD_EMAIL');
}
if (rate_limit_hit('pixeltwin_restore_code_email', $email)) {
    send_rate_limited_response('pixeltwin_restore_code_email');
}

pixeltwin_issue_recovery_code($pdo, $email);
send_json_response(200, ['success' => true, 'sent' => true]);
