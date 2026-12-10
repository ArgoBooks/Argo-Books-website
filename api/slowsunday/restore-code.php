<?php
require_once __DIR__ . '/_bootstrap.php';

$body = slowsunday_body();
slowsunday_rate_limit('slowsunday_restore_code_ip', get_client_ip());
$email = slowsunday_require_email($body);
slowsunday_rate_limit('slowsunday_restore_code_email', $email);

slowsunday_issue_restore_code(slowsunday_pdo(), $email);
slowsunday_respond(200, ['sent' => true]);
