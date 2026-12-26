<?php
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../slowsunday/lib/mail.php';
require_once __DIR__ . '/../../slowsunday/lib/affiliates.php';

$body = slowsunday_body();
slowsunday_rate_limit('slowsunday_send_link_ip', get_client_ip());
$gameId = $body['game'] ?? null;
if (!slowsunday_downloadable($gameId)) {
    slowsunday_fail(400, 'UNKNOWN_GAME', 'The site has no download of that game.');
}
$email = slowsunday_require_email($body);
slowsunday_rate_limit('slowsunday_send_link_email', $email);

try {
    $ref = slowsunday_active_ref(slowsunday_pdo(), $_COOKIE['ssg_ref'] ?? null, $body['ref'] ?? null);
} catch (Throwable $e) {
    // The link is still worth sending without the creator's code.
    error_log('slowsunday affiliate: send-link: ' . $e->getMessage());
    $ref = '';
}
if (!slowsunday_send_download_link($email, $gameId, $ref)) {
    slowsunday_fail(503, 'NOT_SENT', 'The email could not be sent just now. Please try again in a few minutes.');
}
slowsunday_respond(200, ['sent' => true]);
