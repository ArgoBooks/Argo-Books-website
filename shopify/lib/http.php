<?php
require_once __DIR__ . '/config.php';

/**
 * Shopify needs the merchant to open the app again before the server can call Shopify for this shop.
 */
class ShopifyReauthNeeded extends RuntimeException
{
}

/**
 * Shopify refused the shop's token with 401, as it does for every token once the merchant uninstalls the app.
 */
class ShopifyTokenRevoked extends ShopifyReauthNeeded
{
}

/**
 * Shopify refused a grant with invalid_grant, as it does for a refresh token that is used up, expired or revoked.
 */
class ShopifyGrantRefused extends ShopifyReauthNeeded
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
 * Shopify refused this server's own client id or secret, so no shop's token can be renewed until the app settings are fixed.
 */
class ShopifyClientRefused extends ShopifyTokenUnavailable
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
 * Save the body of a GET request straight to a file, for results too large to hold in memory; returns the HTTP status, 0 when the request could not be made.
 */
function shopify_http_download(string $url, string $path, int $timeout = 900): int
{
    $fake = $GLOBALS['shopify_http_fake'] ?? null;
    if ($fake !== null) {
        $response = $fake('GET', $url, [], null);
        file_put_contents($path, $response['body']);
        return $response['status'];
    }

    $file = fopen($path, 'wb');
    if ($file === false) {
        error_log('shopify_http_download: cannot write ' . $path);
        return 0;
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_FILE => $file,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_USERAGENT => 'ArgoBooks-Shopify/1.0',
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 3,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
    ]);
    $ok = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    if ($ok === false) {
        error_log('shopify_http_download: GET ' . strtok($url, '?') . ' failed: ' . curl_error($ch));
    }
    curl_close($ch);
    fclose($file);

    return $ok === false ? 0 : $status;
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
