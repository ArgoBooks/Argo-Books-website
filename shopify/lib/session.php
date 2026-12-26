<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/shops.php';
require_once __DIR__ . '/billing.php';
require_once __DIR__ . '/../../rate_limit_helper.php';

// Shopify stamps nbf with the second it issues the token, so a server clock slightly behind Shopify's would otherwise refuse every fresh one.
const SHOPIFY_SESSION_LEEWAY = 10;

/**
 * Decode one JWT segment, accepting only unpadded base64url.
 */
function shopify_b64url_decode(string $segment): ?string
{
    if ($segment === '' || preg_match('/^[A-Za-z0-9_-]+$/D', $segment) !== 1 || strlen($segment) % 4 === 1) {
        return null;
    }
    $decoded = base64_decode(strtr($segment, '-_', '+/'), true);
    return $decoded === false ? null : $decoded;
}

/**
 * The store and user a Shopify session token was issued for, and when it was issued, or null unless every check passes.
 *
 * @return array{shop: string, sub: string, sid: string, iat: int}|null
 */
function shopify_verify_session_token(string $jwt, string $secret, string $clientId, int $now): ?array
{
    if ($secret === '' || $clientId === '') {
        return null;
    }

    $parts = explode('.', $jwt);
    if (count($parts) !== 3) {
        return null;
    }
    [$headerB64, $payloadB64, $signatureB64] = $parts;

    $headerJson = shopify_b64url_decode($headerB64);
    $payloadJson = shopify_b64url_decode($payloadB64);
    $signature = shopify_b64url_decode($signatureB64);
    if ($headerJson === null || $payloadJson === null || $signature === null) {
        return null;
    }

    $header = json_decode($headerJson, true);
    if (!is_array($header) || ($header['alg'] ?? null) !== 'HS256') {
        return null;
    }

    $expected = hash_hmac('sha256', $headerB64 . '.' . $payloadB64, $secret, true);
    if (!hash_equals($expected, $signature)) {
        return null;
    }

    $claims = json_decode($payloadJson, true);
    if (!is_array($claims)) {
        return null;
    }

    if (($claims['aud'] ?? null) !== $clientId) {
        return null;
    }
    if (!is_int($claims['exp'] ?? null) || $claims['exp'] <= $now - SHOPIFY_SESSION_LEEWAY) {
        return null;
    }
    if (!is_int($claims['nbf'] ?? null) || $claims['nbf'] > $now + SHOPIFY_SESSION_LEEWAY) {
        return null;
    }

    $dest = $claims['dest'] ?? null;
    if (!is_string($dest) || !str_starts_with($dest, 'https://')) {
        return null;
    }
    $shop = substr($dest, strlen('https://'));
    if (!shopify_valid_shop_domain($shop)) {
        return null;
    }
    if (($claims['iss'] ?? null) !== $dest . '/admin') {
        return null;
    }

    return [
        'shop' => $shop,
        'sub' => is_scalar($claims['sub'] ?? null) ? (string) $claims['sub'] : '',
        'sid' => is_scalar($claims['sid'] ?? null) ? (string) $claims['sid'] : '',
        'iat' => is_int($claims['iat'] ?? null) ? $claims['iat'] : $claims['nbf'],
    ];
}

/**
 * The bearer token on this request, or an empty string.
 */
function shopify_bearer_token(): string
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

/**
 * End the request with a JSON error for the embedded app.
 */
function shopify_session_reject(int $status, string $error): never
{
    http_response_code($status);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    if ($status === 401) {
        // App Bridge fetches a fresh session token and repeats the request when it sees this header.
        header('X-Shopify-Retry-Invalid-Session-Request: 1');
    }
    if ($status === 429) {
        header('Retry-After: ' . rate_limit_window('shopify_session'));
    }
    echo json_encode(['error' => $error]);
    exit;
}

/**
 * The shop behind this request's session token, or the request ends with a JSON error; created is true on the request that first stored the shop.
 *
 * @return array{shop: array, id_token: string, created: bool}
 */
function shopify_require_session(PDO $pdo): array
{
    if (!shopify_configured()) {
        shopify_session_reject(500, 'NOT_CONFIGURED');
    }

    $ip = get_client_ip();
    if (rate_limit_exceeded('shopify_session', $ip)) {
        shopify_session_reject(429, 'RATE_LIMITED');
    }

    $config = shopify_config();
    $idToken = shopify_bearer_token();
    $claims = $idToken === '' ? null : shopify_verify_session_token($idToken, $config['api_secret'], $config['api_key'], time());
    if ($claims === null) {
        rate_limit_record('shopify_session', $ip);
        shopify_session_reject(401, 'INVALID_SESSION');
    }

    // A token issued before the uninstall comes from an app page left open, which must not mark the store installed again and so keep its data past shop/redact.
    if (shopify_session_predates_uninstall($pdo, $claims['shop'], $claims['iat'])) {
        shopify_session_reject(401, 'INVALID_SESSION');
    }

    $shop = shopify_shop_upsert($pdo, $claims['shop'], $created);
    shopify_plan_refresh($pdo, (int) $shop['id']);

    return ['shop' => shopify_shop($pdo, (int) $shop['id']) ?? $shop, 'id_token' => $idToken, 'created' => $created];
}

/**
 * Whether the store is marked uninstalled and the session token was issued no later than the uninstall.
 */
function shopify_session_predates_uninstall(PDO $pdo, string $domain, int $issuedAt): bool
{
    $stmt = $pdo->prepare(
        'SELECT UNIX_TIMESTAMP(uninstalled_at) FROM shopify_shops WHERE shop_domain = ? AND environment = ? AND uninstalled_at IS NOT NULL'
    );
    $stmt->execute([$domain, current_environment()]);
    $uninstalledAt = $stmt->fetchColumn();
    return $uninstalledAt !== false && $uninstalledAt !== null && $issuedAt <= (int) $uninstalledAt;
}
