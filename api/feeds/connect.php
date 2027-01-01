<?php
// Starts connecting a company to its own Square or Qonto account: a pending sign-in, and the provider page the desktop opens in the browser.

require_once __DIR__ . '/../portal/portal-helper.php';
require_once __DIR__ . '/lib/endpoint.php';

$pdo = feeds_endpoint(['POST']);
if (rate_limit_hit('feeds_connect_ip', get_client_ip())) {
    send_rate_limited_response('feeds_connect_ip');
}

$body = feeds_body();
$provider = is_string($body['provider'] ?? null) ? $body['provider'] : '';
if ($provider === 'wise') {
    send_error_response(503, "Wise connections aren't available yet. Import a statement file from Wise instead.", 'PROVIDER_NOT_AVAILABLE');
}
if (!in_array($provider, FEEDS_PROVIDERS, true)) {
    send_error_response(400, 'provider must be square, qonto or wise.', 'INVALID_REQUEST');
}
if (!feeds_configured($provider)) {
    $name = feeds_provider_name($provider);
    send_error_response(503, "Connecting to $name isn't available yet. Import a file from $name instead, or try again after the next update.", 'PROVIDER_NOT_CONFIGURED');
}

send_json_response(200, ['success' => true] + feeds_start($pdo, $provider, authenticate_device_request()));
