<?php
// Shared start for the Argo accountants endpoints the app calls: JSON in, JSON out, and the licence the request carries.

require_once __DIR__ . '/../portal/portal-helper.php';
require_once __DIR__ . '/../../accountant_functions.php';

header('Content-Type: application/json; charset=utf-8');
set_portal_headers();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function accountant_api_fail(int $status, string $code, string $message, array $extra = []): never
{
    http_response_code($status);
    echo json_encode(['success' => false, 'status' => strtolower($code), 'message' => $message, 'errorCode' => $code] + $extra);
    exit;
}

function accountant_api_ok(array $data = []): never
{
    echo json_encode(['success' => true] + $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function accountant_api_require_post(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        accountant_api_fail(405, 'METHOD_NOT_ALLOWED', 'Only POST requests are accepted.');
    }
    global $pdo;
    if ($pdo === null) {
        accountant_api_fail(503, 'UNAVAILABLE', 'Service temporarily unavailable.');
    }
}

/** The request's JSON body as an array, empty when there is none. */
function accountant_api_body(): array
{
    static $body = null;
    if ($body === null) {
        $decoded = json_decode((string) file_get_contents('php://input'), true);
        $body = is_array($decoded) ? $decoded : [];
    }
    return $body;
}

function accountant_api_string(array $body, string $key, int $max = 255): string
{
    $value = $body[$key] ?? '';
    return is_scalar($value) ? mb_substr(trim(preg_replace('/[[:cntrl:]]+/', ' ', (string) $value) ?? ''), 0, $max) : '';
}

/** Stops the request with a 429 once the caller passes the named limit. */
function accountant_api_limit(string $name, string $key): void
{
    if (rate_limit_hit($name, $key)) {
        header('Retry-After: ' . rate_limit_window($name));
        accountant_api_fail(429, 'RATE_LIMITED', 'Too many requests. Please try again in ' . rate_limit_wait_phrase($name) . '.');
    }
}

/** The licence key and device from the JSON body, or the X-License-Key and X-Device-Id headers the transfer uploads use. */
function accountant_api_credentials(array $body): array
{
    $key = accountant_api_string($body, 'license_key', 50) ?: trim((string) ($_SERVER['HTTP_X_LICENSE_KEY'] ?? ''));
    $device = accountant_api_string($body, 'device_id', 255) ?: trim((string) ($_SERVER['HTTP_X_DEVICE_ID'] ?? ''));
    return [$key, $device];
}

/**
 * The accountant behind the request, or a 401. The device is checked when the app sends one,
 * and the key alone is accepted where the app does not, since it is the secret either way.
 * @return array{key: string, affiliate: array}
 */
function accountant_api_accountant(array $body, bool $deviceRequired = false): array
{
    [$key, $device] = accountant_api_credentials($body);
    $ip = get_client_ip();
    if ($key === '' || ($deviceRequired && $device === '')) {
        accountant_api_fail(401, 'UNAUTHORIZED', 'Your accountant licence key is required.');
    }
    if (rate_limit_exceeded('accountant_api_auth', $ip)) {
        header('Retry-After: ' . rate_limit_window('accountant_api_auth'));
        accountant_api_fail(429, 'RATE_LIMITED', 'Too many requests. Please try again in ' . rate_limit_wait_phrase('accountant_api_auth') . '.');
    }

    $affiliate = accountant_by_licence_key($key);
    $licence = $device !== '' ? accountant_api_licence($key, $device) : ($affiliate !== null && accountant_state_for($affiliate)['state'] !== 'ended' ? ['key' => $key] : null);
    if ($affiliate === null || $licence === null) {
        rate_limit_record('accountant_api_auth', $ip);
        accountant_api_fail(401, 'UNAUTHORIZED', 'This accountant licence is not active on this computer.');
    }
    return ['key' => $key, 'affiliate' => $affiliate];
}
