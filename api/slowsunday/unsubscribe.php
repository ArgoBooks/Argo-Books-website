<?php
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../slowsunday/lib/creators.php';

slowsunday_rate_limit('slowsunday_unsubscribe_ip', get_client_ip());

$token = $_GET['t'] ?? '';
$done = is_string($token) && slowsunday_unsubscribe(slowsunday_pdo(), $token);
$message = $done ? 'You will not get any more emails from Slow Sunday Games.' : 'This link is not recognised.';

header('Content-Type: text/html; charset=utf-8');
echo slowsunday_mail_html('<p>' . slowsunday_h($message) . '</p>');
