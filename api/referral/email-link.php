<?php
// Emails a phone visitor the download link for their computer; the address is used for this one email and never stored.
require_once __DIR__ . '/../../track_referral_event.php';
require_once __DIR__ . '/../../email_sender.php';
require_once __DIR__ . '/../../rate_limit_helper.php';

header('Content-Type: application/json');

function email_link_respond(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    email_link_respond(405, ['ok' => false, 'error' => 'POST required']);
}

// Another site could otherwise post this form from a visitor's browser and use us to send mail.
$origin_host = parse_url($_SERVER['HTTP_ORIGIN'] ?? '', PHP_URL_HOST);
$own_host = explode(':', $_SERVER['HTTP_HOST'] ?? '')[0];
if (is_string($origin_host) && $origin_host !== '' && strcasecmp($origin_host, $own_host) !== 0) {
    email_link_respond(403, ['ok' => false, 'error' => 'Not allowed.']);
}

$input = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($input)) {
    email_link_respond(400, ['ok' => false, 'error' => 'Please enter your email address.']);
}

$email = trim((string) ($input['email'] ?? ''));
$honeypot = trim((string) ($input['website'] ?? ''));

// A filled hidden field or a crawler user agent gets a normal-looking answer, so a bot learns nothing from it.
if ($honeypot !== '' || is_likely_bot($_SERVER['HTTP_USER_AGENT'] ?? '')) {
    email_link_respond(200, ['ok' => true]);
}

if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    email_link_respond(422, ['ok' => false, 'error' => 'Please enter a valid email address.']);
}

if (rate_limit_hit('download_link_email_ip', $_SERVER['REMOTE_ADDR'] ?? 'unknown')) {
    email_link_respond(429, [
        'ok'    => false,
        'error' => 'Too many tries from this connection. Please try again in ' . rate_limit_wait_phrase('download_link_email_ip') . '.',
    ]);
}

if (rate_limit_hit('download_link_email_to', hash('sha256', strtolower($email)))) {
    email_link_respond(429, [
        'ok'    => false,
        'error' => 'We have already sent the link to this address today. Check your inbox and your spam folder.',
    ]);
}

// The link carries the visitor's source code so the install on their computer is still credited to where they first came from.
$source = $_SESSION['referral_source'] ?? null;
$visitor = $_COOKIE[ARGO_VISITOR_COOKIE] ?? '';
if ($source === null && preg_match('/^[0-9a-f-]{36}$/i', $visitor)) {
    $source = get_referral_source_for_visitor($visitor);
}
$query = ['via' => 'email-link'];
if (is_string($source) && preg_match('/^[a-zA-Z0-9_-]{1,100}$/', $source)) {
    $query = ['source' => $source] + $query;
}
$link = site_url('downloads/') . '?' . http_build_query($query);

$sent = send_download_link_email($email, $link);

$referer_path = parse_url($_SERVER['HTTP_REFERER'] ?? '', PHP_URL_PATH);
track_referral_event('download_link_email', [
    'event_data' => ['sent' => $sent],
    'page_url'   => is_string($referer_path) ? substr($referer_path, 0, 500) : null,
]);

if (!$sent) {
    email_link_respond(500, ['ok' => false, 'error' => "We couldn't send the email just now. Please try again in a few minutes."]);
}

email_link_respond(200, ['ok' => true]);
