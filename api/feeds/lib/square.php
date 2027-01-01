<?php
// Square's OAuth and API calls for the sales sync, which uses its own Square application, apart from the one that takes invoice payments.

// Square answers each call in the shape of the version named here, so a newer Square release cannot change what the desktop reads.
const FEEDS_SQUARE_VERSION = '2026-11-18';
const FEEDS_SQUARE_SCOPES = 'MERCHANT_PROFILE_READ ORDERS_READ PAYMENTS_READ PAYOUTS_READ';
// Square's access tokens last 30 days when the token answer leaves out its expiry.
const FEEDS_SQUARE_ACCESS_SECONDS = 2592000;

/**
 * The Square sign-in page the desktop opens in the browser.
 */
function feeds_square_authorize_url(array $config, string $state): string
{
    $params = [
        'client_id' => $config['client_id'],
        'scope' => FEEDS_SQUARE_SCOPES,
        'state' => $state,
    ];
    // Square's sandbox shows a blank sign-in page when session is sent, so only production sends it.
    if (current_environment() === 'production') {
        $params['session'] = 'false';
    }
    return $config['authorize_url'] . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
}

/**
 * @return list<string>
 */
function feeds_square_headers(?string $accessToken): array
{
    $headers = ['Square-Version: ' . FEEDS_SQUARE_VERSION, 'Content-Type: application/json'];
    if ($accessToken !== null) {
        $headers[] = 'Authorization: Bearer ' . $accessToken;
    }
    return $headers;
}

/**
 * Exchange a code or a refresh token at Square's token endpoint.
 *
 * @param array $grant grant_type plus code or refresh_token
 * @return array{access_token: string, refresh_token: string, expires_in: int, refresh_expires_in: ?int, account_id: ?string, scopes: string}
 */
function feeds_square_token(array $config, array $grant): array
{
    $body = ['client_id' => $config['client_id'], 'client_secret' => $config['client_secret']] + $grant;
    $response = feeds_expect_ok(
        feeds_http('POST', $config['token_url'], feeds_square_headers(null), json_encode($body, JSON_UNESCAPED_SLASHES)),
        'Square token request'
    );

    $data = $response['body'] ?? [];
    $access = is_string($data['access_token'] ?? null) ? $data['access_token'] : '';
    $refresh = is_string($data['refresh_token'] ?? null) ? $data['refresh_token'] : (string) ($grant['refresh_token'] ?? '');
    if ($access === '' || $refresh === '') {
        throw new FeedsProviderError(502, 'Square answered without an access token or refresh token.');
    }

    $expiresAt = is_string($data['expires_at'] ?? null) ? strtotime($data['expires_at']) : false;
    $expiresIn = $expiresAt !== false ? max(60, $expiresAt - time()) : FEEDS_SQUARE_ACCESS_SECONDS;

    return [
        'access_token' => $access,
        'refresh_token' => $refresh,
        'expires_in' => $expiresIn,
        'refresh_expires_in' => null,
        'account_id' => is_string($data['merchant_id'] ?? null) ? $data['merchant_id'] : null,
        'scopes' => FEEDS_SQUARE_SCOPES,
    ];
}

/**
 * One Square API call with the business's access token; the caller decides what a failed status means.
 */
function feeds_square_call(array $config, string $accessToken, string $method, string $path, ?array $json = null): array
{
    $body = $json === null ? null : json_encode($json, JSON_UNESCAPED_SLASHES);
    return feeds_http($method, $config['api_base'] . $path, feeds_square_headers($accessToken), $body);
}

/**
 * The merchant's id and business name, or nulls when Square does not answer.
 *
 * @return array{id: ?string, name: ?string}
 */
function feeds_square_account(array $config, string $accessToken): array
{
    $response = feeds_square_call($config, $accessToken, 'GET', '/v2/merchants/me');
    $merchant = $response['status'] === 200 ? ($response['body']['merchant'] ?? null) : null;
    if (!is_array($merchant)) {
        error_log('feeds: Square merchants/me answered ' . $response['status']);
        return ['id' => null, 'name' => null];
    }
    return [
        'id' => is_string($merchant['id'] ?? null) ? $merchant['id'] : null,
        'name' => is_string($merchant['business_name'] ?? null) ? $merchant['business_name'] : null,
    ];
}

/**
 * Revoke at Square; with $onlyAccessToken the merchant's other company files on the same account keep working.
 */
function feeds_square_revoke(array $config, string $accessToken, bool $onlyAccessToken): void
{
    $body = ['client_id' => $config['client_id'], 'access_token' => $accessToken];
    if ($onlyAccessToken) {
        $body['revoke_only_access_token'] = true;
    }
    $headers = [
        'Square-Version: ' . FEEDS_SQUARE_VERSION,
        'Content-Type: application/json',
        'Authorization: Client ' . $config['client_secret'],
    ];
    feeds_expect_ok(feeds_http('POST', $config['revoke_url'], $headers, json_encode($body, JSON_UNESCAPED_SLASHES)), 'Square revoke');
}

/**
 * Whether the signature Square sent is the HMAC-SHA256 of the notification URL and the raw body, keyed with the subscription's signature key.
 */
function feeds_square_signature_valid(string $notificationUrl, string $rawBody, string $signatureKey, string $signature): bool
{
    if ($signatureKey === '' || $signature === '') {
        return false;
    }
    $expected = base64_encode(hash_hmac('sha256', $notificationUrl . $rawBody, $signatureKey, true));
    return hash_equals($expected, $signature);
}
