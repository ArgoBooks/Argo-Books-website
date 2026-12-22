<?php
require_once __DIR__ . '/config.php';

/**
 * Shopify needs the merchant to open the app again before the server can call Shopify for this shop.
 */
class ShopifyReauthNeeded extends RuntimeException
{
}

/**
 * Shopify answered a call with errors; $errors holds them as Shopify sent them.
 */
class ShopifyApiError extends RuntimeException
{
    public array $errors;

    public function __construct(string $message, array $errors = [], int $code = 0, ?Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
        $this->errors = $errors;
    }
}

/**
 * A token could not be renewed right now; the call can be tried again later.
 */
class ShopifyTokenUnavailable extends RuntimeException
{
}

/**
 * Install (or with null remove) a stand-in for every call to Shopify, so tests never touch the network.
 */
function shopify_http_fake(?callable $fn): void
{
    $GLOBALS['shopify_http_fake'] = $fn;
}

/**
 * Send one request to Shopify.
 *
 * @param list<string> $headers Lines such as "Content-Type: application/json".
 * @return array{status: int, headers: array<string, string>, body: string} Status 0 when the request could not be made; header names are lower case.
 */
function shopify_http(string $method, string $url, array $headers, ?string $body, int $timeout = 60): array
{
    $fake = $GLOBALS['shopify_http_fake'] ?? null;
    if ($fake !== null) {
        return $fake($method, $url, $headers, $body);
    }

    $responseHeaders = [];
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => min(10, $timeout),
        CURLOPT_USERAGENT => 'ArgoBooks-Shopify/1.0',
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$responseHeaders): int {
            $parts = explode(':', $line, 2);
            if (count($parts) === 2) {
                $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
            }
            return strlen($line);
        },
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    $response = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    if ($response === false) {
        error_log('shopify_http: ' . $method . ' ' . $url . ' failed: ' . curl_error($ch));
    }
    curl_close($ch);

    return ['status' => $status, 'headers' => $responseHeaders, 'body' => $response === false ? '' : (string) $response];
}

/**
 * Install (or with null remove) a stand-in for shopify_sleep(), so tests that hit Shopify's rate limit finish at once.
 */
function shopify_sleep_fake(?callable $fn): void
{
    $GLOBALS['shopify_sleep_fake'] = $fn;
}

/**
 * Wait before calling Shopify again.
 */
function shopify_sleep(int $seconds): void
{
    $fake = $GLOBALS['shopify_sleep_fake'] ?? null;
    if ($fake !== null) {
        $fake($seconds);
        return;
    }
    sleep($seconds);
}
