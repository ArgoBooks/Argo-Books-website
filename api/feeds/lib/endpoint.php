<?php
// What every /api/feeds/ endpoint the desktop calls shares: the switch, headers, body, bearer tokens and the errors it shows.
// Callers load api/portal/portal-helper.php first.

require_once __DIR__ . '/feeds.php';

const FEEDS_BODY_MAX_BYTES = 16384;

/**
 * Answer 404 while the switch is off, otherwise send the headers every feed endpoint sends and return the database handle.
 *
 * @param list<string> $methods
 */
function feeds_endpoint(array $methods): PDO
{
    if (!feeds_enabled()) {
        send_error_response(404, 'Not found.', 'NOT_FOUND');
    }
    set_portal_headers();
    header('Cache-Control: no-store');
    require_method($methods);

    $pdo = $GLOBALS['pdo'] ?? null;
    if (!$pdo instanceof PDO) {
        error_log('feeds: no database connection');
        send_error_response(500, 'Service temporarily unavailable. Please try again later.', 'DB_UNAVAILABLE');
    }
    return $pdo;
}

/** The request's JSON object, or the request ends with 413 or 400. */
function feeds_body(): array
{
    $raw = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > FEEDS_BODY_MAX_BYTES
        ? false
        : file_get_contents('php://input', false, null, 0, FEEDS_BODY_MAX_BYTES + 1);
    if ($raw === false || strlen($raw) > FEEDS_BODY_MAX_BYTES) {
        send_error_response(413, 'The request is too large.', 'PAYLOAD_TOO_LARGE');
    }
    $data = trim($raw) === '' ? [] : json_decode($raw, true);
    if (!is_array($data)) {
        send_error_response(400, 'The request body must be a JSON object.', 'INVALID_REQUEST');
    }
    return $data;
}

function feeds_bearer_token(): string
{
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if ($header === '' && function_exists('getallheaders')) {
        foreach (getallheaders() as $name => $value) {
            if (strcasecmp($name, 'Authorization') === 0) {
                $header = (string) $value;
                break;
            }
        }
    }
    return preg_match('/^Bearer\s+(\S+)$/i', trim($header), $m) === 1 ? $m[1] : '';
}

/** The pending sign-in behind this request's fp_ token, or the request ends with 401 INVALID_POLL or 429. */
function feeds_poll_request(PDO $pdo): array
{
    $row = feeds_row_by_poll_token($pdo, feeds_bearer_token());
    if ($row === null) {
        send_error_response(401, 'This sign-in has ended. Start connecting again in Settings.', 'INVALID_POLL');
    }
    if (rate_limit_hit('feeds_poll', 'poll:' . $row['id'])) {
        send_rate_limited_response('feeds_poll');
    }
    return $row;
}

/** The connection behind this request's fc_ token, or the request ends with 401 INVALID_CONNECTION or 429. */
function feeds_connection_request(PDO $pdo): array
{
    $row = feeds_row_by_connection_token($pdo, feeds_bearer_token());
    if ($row === null) {
        send_error_response(401, "This company isn't connected. Connect it again in Settings.", 'INVALID_CONNECTION');
    }
    if (rate_limit_hit('feeds_read', 'connection:' . $row['id'])) {
        send_rate_limited_response('feeds_read');
    }
    return $row;
}

/** 410 CONNECTION_ENDED with the reason the desktop uses to pick its panel. */
function feeds_send_ended(string $provider, string $reason): void
{
    $name = feeds_provider_name($provider);
    $message = match ($reason) {
        'revoked' => "Argo Books was removed from your $name account. Connect again in Settings.",
        'expired' => "Your $name connection has run out. Connect again in Settings.",
        default => "This $name connection was disconnected. Connect again in Settings.",
    };
    send_json_response(410, [
        'success' => false,
        'message' => $message,
        'errorCode' => 'CONNECTION_ENDED',
        'reason' => $reason,
        'timestamp' => date('c'),
    ]);
}

/** The error for a provider call that failed: 429 passes on the wait, 5xx and no answer are 502 PROVIDER_UNAVAILABLE, the rest 502 PROVIDER_ERROR. */
function feeds_send_provider_error(string $provider, FeedsProviderError $e): void
{
    $name = feeds_provider_name($provider);
    if ($e->httpStatus === 429) {
        if ($e->retryAfter !== null && preg_match('/^[A-Za-z0-9 ,:]{1,64}$/D', $e->retryAfter) === 1) {
            header('Retry-After: ' . $e->retryAfter);
        }
        send_error_response(429, "$name is busy right now. Try again in a moment.", 'PROVIDER_RATE_LIMITED');
    }
    if ($e->httpStatus === 0 || $e->httpStatus >= 500) {
        error_log("feeds: $name unavailable: " . $e->getMessage());
        send_error_response(502, "Couldn't reach $name. Try again in a few minutes.", 'PROVIDER_UNAVAILABLE');
    }
    error_log("feeds: $name refused a read: " . $e->getMessage());
    send_error_response(502, mb_substr($e->detail, 0, 500), 'PROVIDER_ERROR');
}

/** 200 with the provider's body as data, passed on byte for byte because decoding it would turn an empty {} into []. */
function feeds_send_data(string $raw): void
{
    if (!json_validate($raw)) {
        send_error_response(502, 'The provider sent an answer that could not be read.', 'PROVIDER_ERROR');
    }
    http_response_code(200);
    header('Content-Type: application/json; charset=utf-8');
    echo '{"success":true,"data":' . $raw . '}';
    exit;
}
