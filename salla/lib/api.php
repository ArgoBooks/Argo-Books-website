<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/../../db_connect.php';

/**
 * Salla withdrew the store's tokens, as when the merchant removes the app; only a new install brings them back.
 */
class SallaReauthNeeded extends RuntimeException
{
}

/**
 * Salla could not be reached or answered with an error that may pass, such as its rate limit.
 */
class SallaUnavailable extends RuntimeException
{
}

/**
 * Install (or with null remove) a stand-in for every call to Salla, so tests never touch the network.
 */
function salla_http_fake(?callable $fn): void
{
    $GLOBALS['salla_http_fake'] = $fn;
}

/**
 * Send one request to Salla.
 *
 * @param list<string> $headers Lines such as "Accept: application/json".
 * @return array{status: int, headers: array<string, string>, body: string} Status 0 when the request could not be made; header names are lower case.
 */
function salla_http(string $method, string $url, array $headers, ?string $body, int $timeout = 30): array
{
    $fake = $GLOBALS['salla_http_fake'] ?? null;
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
        CURLOPT_USERAGENT => 'ArgoBooks-Salla/1.0',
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
        error_log('salla_http: ' . $method . ' ' . strtok($url, '?') . ' failed: ' . curl_error($ch));
    }
    curl_close($ch);

    return ['status' => $status, 'headers' => $responseHeaders, 'body' => $response === false ? '' : (string) $response];
}

/**
 * The store's row, or null when it is unknown.
 */
function salla_store(PDO $pdo, int $storeId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM salla_stores WHERE id = ? AND environment = ?');
    $stmt->execute([$storeId, current_environment()]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

/**
 * When a token Salla sent expires, as a MySQL DATETIME in UTC: Salla's docs give `expires` both as a unix time and as seconds from now.
 */
function salla_token_expiry(mixed $expires, int $now): string
{
    $value = is_numeric($expires) ? (int) $expires : 0;
    if ($value <= 0) {
        $value = $now + 14 * 86400;
    } elseif ($value < 1000000000) {
        $value = $now + $value;
    }
    return gmdate('Y-m-d H:i:s', $value);
}

/**
 * Save a token pair Salla sent, encrypted; the refresh token is kept for a month, as Salla's docs give it.
 */
function salla_store_tokens(PDO $pdo, int $storeId, array $pair): void
{
    $now = time();
    $pdo->prepare(
        'UPDATE salla_stores
         SET access_token_enc = ?, access_expires_at = ?, refresh_token_enc = COALESCE(?, refresh_token_enc),
             refresh_expires_at = IF(? IS NULL, refresh_expires_at, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 30 DAY)), scopes = COALESCE(?, scopes)
         WHERE id = ? AND environment = ?'
    )->execute([
        portal_encrypt((string) $pair['access_token']),
        salla_token_expiry($pair['expires'] ?? $pair['expires_in'] ?? null, $now),
        isset($pair['refresh_token']) && $pair['refresh_token'] !== '' ? portal_encrypt((string) $pair['refresh_token']) : null,
        isset($pair['refresh_token']) && $pair['refresh_token'] !== '' ? 1 : null,
        isset($pair['scope']) && is_string($pair['scope']) ? substr($pair['scope'], 0, 500) : null,
        $storeId,
        current_environment(),
    ]);
}

/**
 * An access token for the store, refreshed under a lock a day before it runs out, since Salla's refresh tokens work only once.
 *
 * @param string|null $refused a token Salla just refused, which is renewed rather than returned again
 * @throws SallaReauthNeeded when the store has no live refresh token or Salla refuses it
 * @throws SallaUnavailable when another request holds the lock too long or Salla can't be reached
 */
function salla_access_token(PDO $pdo, int $storeId, ?string $refused = null): string
{
    $fresh = static function () use ($pdo, $storeId): ?array {
        $stmt = $pdo->prepare(
            'SELECT *, (access_token_enc IS NOT NULL AND access_expires_at > DATE_ADD(UTC_TIMESTAMP(), INTERVAL 1 DAY)) AS access_fresh,
                    (refresh_token_enc IS NOT NULL AND (refresh_expires_at IS NULL OR refresh_expires_at > UTC_TIMESTAMP())) AS refresh_live
             FROM salla_stores WHERE id = ? AND environment = ?'
        );
        $stmt->execute([$storeId, current_environment()]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    };
    $usable = static fn (?array $state): bool => $state !== null && (int) $state['access_fresh'] === 1
        && ($refused === null || portal_decrypt($state['access_token_enc']) !== $refused);

    $state = $fresh();
    if ($state === null || $state['uninstalled_at'] !== null) {
        throw new SallaReauthNeeded('Salla store ' . $storeId . ' is not installed');
    }
    if ($usable($state)) {
        return portal_decrypt($state['access_token_enc']);
    }
    if ($pdo->inTransaction()) {
        throw new SallaUnavailable('Refreshing a Salla token inside a database transaction for store ' . $storeId);
    }

    $lockName = 'salla_token_' . current_environment() . '_' . $storeId;
    $lock = $pdo->prepare('SELECT GET_LOCK(?, 10)');
    $lock->execute([$lockName]);
    if ((int) $lock->fetchColumn() !== 1) {
        throw new SallaUnavailable('Timed out waiting for the Salla token lock for store ' . $storeId);
    }
    try {
        // Another request may have renewed the token while this one waited for the lock.
        $state = $fresh();
        if ($usable($state)) {
            return portal_decrypt($state['access_token_enc']);
        }
        if ($state === null || (int) $state['refresh_live'] !== 1) {
            // A token that has not run out yet still works while the refresh token is gone.
            if ($refused === null && $state !== null && $state['access_token_enc'] !== null && strtotime($state['access_expires_at'] . ' UTC') > time()) {
                return portal_decrypt($state['access_token_enc']);
            }
            throw new SallaReauthNeeded('No live Salla refresh token for store ' . $storeId);
        }

        $config = salla_config();
        $response = salla_http('POST', SALLA_TOKEN_URL, ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'], http_build_query([
            'client_id' => $config['client_id'],
            'client_secret' => $config['client_secret'],
            'grant_type' => 'refresh_token',
            'refresh_token' => portal_decrypt($state['refresh_token_enc']),
        ], '', '&', PHP_QUERY_RFC3986), 8);
        $json = json_decode($response['body'], true);
        if ($response['status'] === 400 || $response['status'] === 401) {
            // A refused refresh token never works again, so the store waits for a new install.
            $pdo->prepare('UPDATE salla_stores SET refresh_token_enc = NULL WHERE id = ? AND environment = ?')->execute([$storeId, current_environment()]);
            error_log('salla_access_token: refresh refused for store ' . $storeId . ' with HTTP ' . $response['status']);
            throw new SallaReauthNeeded('Salla refused the refresh token for store ' . $storeId);
        }
        if ($response['status'] !== 200 || !is_array($json) || !is_string($json['access_token'] ?? null) || $json['access_token'] === '') {
            throw new SallaUnavailable('Salla token refresh failed with HTTP ' . $response['status'] . ' for store ' . $storeId);
        }
        salla_store_tokens($pdo, $storeId, $json);
        return $json['access_token'];
    } finally {
        $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
    }
}

/**
 * GET a Merchant API path for the store and return the decoded answer.
 *
 * @throws SallaReauthNeeded when Salla refuses the store's token
 * @throws SallaUnavailable when Salla can't be reached, is over its rate limit or answers with an error
 */
function salla_get(PDO $pdo, int $storeId, string $path, array $query = []): array
{
    $url = SALLA_API_BASE . $path . ($query === [] ? '' : '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986));
    $headers = static fn (string $token): array => ['Authorization: Bearer ' . $token, 'Accept: application/json', 'Accept-Language: ar'];
    $token = salla_access_token($pdo, $storeId);
    $response = salla_http('GET', $url, $headers($token));
    if ($response['status'] === 401) {
        // Salla can end a token before its expiry time, so a refused one is renewed once before the store counts as removed.
        $response = salla_http('GET', $url, $headers(salla_access_token($pdo, $storeId, $token)));
    }
    if ($response['status'] === 401) {
        error_log('salla_get: 401 for store ' . $storeId . ' on ' . $path);
        throw new SallaReauthNeeded('Salla refused the token for store ' . $storeId);
    }
    if ($response['status'] === 429) {
        throw new SallaUnavailable('Salla rate limit reached for store ' . $storeId);
    }
    $json = json_decode($response['body'], true);
    if ($response['status'] !== 200 || !is_array($json)) {
        throw new SallaUnavailable('Salla answered HTTP ' . $response['status'] . ' on ' . $path . ' for store ' . $storeId);
    }
    return $json;
}

/**
 * A Salla amount in halalas: Salla sends a number, a string, or an object with `amount`.
 */
function salla_minor(mixed $value): int
{
    if (is_array($value)) {
        $value = $value['amount'] ?? 0;
        if (is_array($value)) {
            $value = $value['amount'] ?? 0;
        }
    }
    return is_numeric($value) ? (int) round(((float) $value) * 100) : 0;
}

/**
 * A Salla date, sent as {date, timezone} or as a string, in the store's own time as 2027-01-20T09:12:00, or null when unreadable.
 */
function salla_local_time(mixed $value): ?string
{
    $text = is_array($value) ? ($value['date'] ?? null) : $value;
    if (!is_string($text) || trim($text) === '') {
        return null;
    }
    try {
        $zone = new DateTimeZone(is_array($value) && is_string($value['timezone'] ?? null) ? $value['timezone'] : 'Asia/Riyadh');
        $time = new DateTimeImmutable($text, $zone);
    } catch (Exception $e) {
        return null;
    }
    return $time->setTimezone(new DateTimeZone('Asia/Riyadh'))->format('Y-m-d\TH:i:s');
}
