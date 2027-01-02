<?php
// Emails a visitor the link to their books, so a preview is not lost when the tab is closed.

require_once __DIR__ . '/_common.php';
require_once __DIR__ . '/../lib/pay.php';
require_once __DIR__ . '/../../partials/bot-trap.php';

$ip = cu_api_begin();
$job = cu_api_job($pdo, $_POST['job'] ?? null);

if (bot_trap_caught()) {
    cu_json(200, ['ok' => true]);
}
$email = strtolower(trim((string) ($_POST['email'] ?? '')));
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255) {
    cu_fail(400, 'bad_email', 'That email address does not look right.');
}
if (!cu_is_local($ip) && rate_limit_hit('catchup_email', $ip)) {
    cu_fail(429, 'too_many', 'Too many emails sent. Please wait an hour and try again.');
}

$sent = premium_mail(cu_is_paid($job) ? 'cu_send_books_email' : 'cu_send_preview_email', $email, $_POST['job']);
if (!$sent) {
    cu_fail(502, 'not_sent', 'The email could not be sent. Please copy the link from your address bar and keep it somewhere safe.');
}
// Before payment the latest address wins, so a mistyped one can be corrected; after it, the address the buyer gave Stripe stays.
$pdo->prepare('UPDATE catchup_jobs SET email = IF(paid_at IS NULL, ?, COALESCE(email, ?)) WHERE id = ? AND environment = ?')->execute([$email, $email, $job['id'], current_environment()]);
cu_json(200, ['ok' => true]);
