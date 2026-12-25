<?php
// Starts a job and returns the secret token that every later request, and the visitor's link, carries.

require_once __DIR__ . '/_common.php';
require_once __DIR__ . '/../lib/ai.php';
require_once __DIR__ . '/../../partials/bot-trap.php';

$ip = cu_api_begin();

if (bot_trap_caught()) {
    cu_json(200, ['ok' => true, 'job' => cu_new_token()]);
}
if (!cu_ai_ready()) {
    cu_fail(503, 'unavailable', 'This is not available right now. Please try again in a few minutes.');
}
if (!cu_is_local($ip) && rate_limit_hit('catchup_jobs', $ip)) {
    cu_fail(429, 'too_many', 'You have started several sets of books today. Please come back tomorrow, or email contact@argorobots.com if you need more.');
}

// The referral code a visitor arrived with lives in their session, which is read and released at once so uploads never wait on it.
$source = '';
if (isset($_COOKIE[session_name()])) {
    session_start(['read_and_close' => true]);
    $source = (string) ($_SESSION['referral_source'] ?? '');
}

$job = cu_create_job($pdo, (string) ($_POST['audience'] ?? 'owner'), '', $ip, mb_substr($source, 0, 64));

cu_json(200, ['ok' => true, 'job' => $job['token']]);
