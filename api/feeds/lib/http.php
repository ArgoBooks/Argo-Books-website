<?php
// The HTTP calls to Square and Qonto, and the errors they raise.

// Qonto refuses the default User-Agent of HTTP libraries, so every call names Argo Books.
const FEEDS_USER_AGENT = 'ArgoBooks/1.0 (+https://argorobots.com)';
const FEEDS_HTTP_CONNECT_TIMEOUT = 10;
const FEEDS_HTTP_TIMEOUT = 25;

/**
 * A provider call that did not succeed: $httpStatus is the provider's status, or 0 when it could not be reached.
 */
class FeedsProviderError extends RuntimeException
{
    public function __construct(
        public readonly int $httpStatus,
        public readonly string $detail,
        public readonly ?string $retryAfter = null,
        public readonly ?string $providerCode = null,
    ) {
        parent::__construct("provider answered $httpStatus: $detail");
    }
}

/**
 * The connection has ended, with $reason one of revoked, expired or disconnected.
 */
class FeedsConnectionEnded extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct("connection ended: $reason");
    }
}

/**
 * A read whose op or params the desktop sent wrong.
 */
class FeedsBadRequest extends InvalidArgumentException
{
}

/**
 * Send one request and return the status, the raw body, the body decoded when it is JSON, and any Retry-After.
 *
 * @param list<string> $headers full header lines, such as "Authorization: Bearer x"
 * @return array{status: int, raw: string, body: ?array, retry_after: ?string}
 */
function feeds_http(string $method, string $url, array $headers = [], ?string $body = null): array
{
    $headers[] = 'User-Agent: ' . FEEDS_USER_AGENT;
    $headers[] = 'Accept: application/json';

    $transport = $GLOBALS['feeds_transport'] ?? null;
    if (is_callable($transport)) {
        $response = $transport($method, $url, $headers, $body);
        $raw = (string) ($response['raw'] ?? (isset($response['body']) ? json_encode($response['body']) : ''));
        $decoded = json_decode($raw, true);
        return [
            'status' => (int) ($response['status'] ?? 0),
            'raw' => $raw,
            'body' => is_array($decoded) ? $decoded : null,
            'retry_after' => isset($response['retry_after']) ? (string) $response['retry_after'] : null,
        ];
    }

    $retryAfter = null;
    $ch = curl_init($url);
    $options = [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => FEEDS_HTTP_CONNECT_TIMEOUT,
        CURLOPT_TIMEOUT => FEEDS_HTTP_TIMEOUT,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$retryAfter): int {
            if (stripos($line, 'Retry-After:') === 0) {
                $retryAfter = trim(substr($line, 12));
            }
            return strlen($line);
        },
    ];
    if ($body !== null) {
        $options[CURLOPT_POSTFIELDS] = $body;
    }
    curl_setopt_array($ch, $options);
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($raw === false) {
        error_log('feeds: ' . $method . ' ' . strtok($url, '?') . ' could not be reached: ' . curl_error($ch));
        return ['status' => 0, 'raw' => '', 'body' => null, 'retry_after' => null];
    }

    $decoded = json_decode((string) $raw, true);
    return ['status' => $status, 'raw' => (string) $raw, 'body' => is_array($decoded) ? $decoded : null, 'retry_after' => $retryAfter];
}

/**
 * The first error detail in a Square, Qonto or OAuth error body, for the message the desktop shows.
 */
function feeds_error_detail(?array $body, string $fallback): string
{
    $first = $body['errors'][0] ?? null;
    if (is_array($first)) {
        $detail = $first['detail'] ?? $first['message'] ?? $first['code'] ?? null;
        if (is_string($detail) && $detail !== '') {
            return $detail;
        }
    }
    foreach (['error_description', 'message', 'error'] as $key) {
        if (isset($body[$key]) && is_string($body[$key]) && $body[$key] !== '') {
            return $body[$key];
        }
    }
    return $fallback;
}

/**
 * The error code in a Square, Qonto or OAuth error body, such as ACCESS_TOKEN_REVOKED or invalid_grant.
 */
function feeds_error_code(?array $body): ?string
{
    $first = $body['errors'][0] ?? null;
    if (is_array($first) && isset($first['code']) && is_string($first['code'])) {
        return $first['code'];
    }
    return isset($body['error']) && is_string($body['error']) ? $body['error'] : null;
}

/**
 * The response when it is a 2xx, otherwise a FeedsProviderError carrying the provider's status and first error detail.
 */
function feeds_expect_ok(array $response, string $what): array
{
    if ($response['status'] >= 200 && $response['status'] < 300) {
        return $response;
    }
    $fallback = $response['status'] === 0 ? 'no answer' : "$what failed";
    throw new FeedsProviderError(
        $response['status'],
        feeds_error_detail($response['body'], $fallback),
        $response['retry_after'],
        feeds_error_code($response['body'])
    );
}
