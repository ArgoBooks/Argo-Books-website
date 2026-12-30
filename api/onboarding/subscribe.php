<?php
declare(strict_types=1);

// The desktop app's Create Company Email field posts here, and a repeat address also gets 200 so the app has nothing to show for it.

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../rate_limit_helper.php';
require_once __DIR__ . '/../../email_marketing.php';

function onboarding_respond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    onboarding_respond(405, ['ok' => false, 'error' => 'method_not_allowed']);
}

foreach (['onboarding_subscribe_ip', 'onboarding_subscribe_ip_daily'] as $limit) {
    if (rate_limit_hit($limit, get_client_ip())) {
        header('Retry-After: ' . rate_limit_window($limit));
        onboarding_respond(429, ['ok' => false, 'error' => 'rate_limited']);
    }
}

$raw = file_get_contents('php://input');
$body = $raw !== false && $raw !== '' ? json_decode($raw, true) : null;
if (!is_array($body)) {
    $body = [];
}
$email = is_string($body['email'] ?? null) ? $body['email'] : '';

try {
    $result = subscribe_onboarding($email, onboarding_subscriber_details($body));
} catch (Throwable $e) {
    error_log('onboarding subscribe failed: ' . $e->getMessage());
    onboarding_respond(500, ['ok' => false, 'error' => 'server_error']);
}

if ($result === 'invalid') {
    onboarding_respond(400, ['ok' => false, 'error' => 'invalid_email']);
}

onboarding_respond(200, ['ok' => true]);
