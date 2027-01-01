<?php
// Qonto's OAuth and Business API calls for the bank feed.

const FEEDS_QONTO_SCOPES = 'organization.read offline_access webhook';
// Each refresh token Qonto issues lasts 90 days; its token answer does not say so.
const FEEDS_QONTO_REFRESH_SECONDS = 7776000;
const FEEDS_QONTO_WEBHOOK_TYPE = 'v1/consent-revocations';
const FEEDS_QONTO_SIGNATURE_TOLERANCE = 300;

/**
 * The Qonto sign-in page the desktop opens in the browser.
 */
function feeds_qonto_authorize_url(array $config, string $state): string
{
    $params = [
        'client_id' => $config['client_id'],
        'redirect_uri' => feeds_redirect_uri('qonto'),
        'response_type' => 'code',
        'scope' => FEEDS_QONTO_SCOPES,
        'state' => $state,
    ];
    return $config['authorize_url'] . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
}

/**
 * @return list<string>
 */
function feeds_qonto_headers(array $config, ?string $accessToken): array
{
    $headers = [];
    if ($config['staging_token'] !== '') {
        $headers[] = 'X-Qonto-Staging-Token: ' . $config['staging_token'];
    }
    if ($accessToken !== null) {
        $headers[] = 'Authorization: Bearer ' . $accessToken;
    }
    return $headers;
}

/**
 * Exchange a code or a refresh token at Qonto's token endpoint, which takes a form body and never a Basic header.
 *
 * @param array $grant grant_type plus code and redirect_uri, or refresh_token
 * @return array{access_token: string, refresh_token: string, expires_in: int, refresh_expires_in: ?int, account_id: ?string, scopes: string}
 */
function feeds_qonto_token(array $config, array $grant): array
{
    $body = http_build_query(['client_id' => $config['client_id'], 'client_secret' => $config['client_secret']] + $grant, '', '&', PHP_QUERY_RFC3986);
    $headers = feeds_qonto_headers($config, null);
    $headers[] = 'Content-Type: application/x-www-form-urlencoded';
    $response = feeds_expect_ok(feeds_http('POST', $config['token_url'], $headers, $body), 'Qonto token request');

    $data = $response['body'] ?? [];
    $access = is_string($data['access_token'] ?? null) ? $data['access_token'] : '';
    $refresh = is_string($data['refresh_token'] ?? null) ? $data['refresh_token'] : '';
    if ($access === '' || $refresh === '') {
        throw new FeedsProviderError(502, 'Qonto answered without an access token or refresh token.');
    }

    return [
        'access_token' => $access,
        'refresh_token' => $refresh,
        'expires_in' => max(60, (int) ($data['expires_in'] ?? 3600)),
        'refresh_expires_in' => FEEDS_QONTO_REFRESH_SECONDS,
        'account_id' => null,
        'scopes' => is_string($data['scope'] ?? null) ? $data['scope'] : FEEDS_QONTO_SCOPES,
    ];
}

/**
 * One Qonto API call with the business's access token; the caller decides what a failed status means.
 */
function feeds_qonto_call(array $config, string $accessToken, string $method, string $path, ?array $json = null): array
{
    $headers = feeds_qonto_headers($config, $accessToken);
    $body = null;
    if ($json !== null) {
        $headers[] = 'Content-Type: application/json';
        $body = json_encode($json, JSON_UNESCAPED_SLASHES);
    }
    return feeds_http($method, $config['api_base'] . $path, $headers, $body);
}

/**
 * The organization's id and name, or nulls when Qonto does not answer.
 *
 * @return array{id: ?string, name: ?string}
 */
function feeds_qonto_account(array $config, string $accessToken): array
{
    $response = feeds_qonto_call($config, $accessToken, 'GET', '/v2/organization');
    $organization = $response['status'] === 200 ? ($response['body']['organization'] ?? $response['body']) : null;
    if (!is_array($organization)) {
        error_log('feeds: Qonto organization answered ' . $response['status']);
        return ['id' => null, 'name' => null];
    }
    $name = $organization['name'] ?? $organization['legal_name'] ?? null;
    return [
        'id' => is_string($organization['id'] ?? null) ? $organization['id'] : null,
        'name' => is_string($name) ? $name : null,
    ];
}

/**
 * Subscribe this connection to Qonto's consent revocations, or null when Qonto refuses.
 *
 * @return ?array{id: string, secret: string}
 */
function feeds_qonto_create_webhook(array $config, string $accessToken): ?array
{
    // Qonto shows a subscription's secret only once, so this site picks it rather than relying on reading it back.
    $secret = bin2hex(random_bytes(32));
    $response = feeds_qonto_call($config, $accessToken, 'POST', '/v2/webhook_subscriptions', [
        'callback_url' => site_url('/webhooks/qonto-feed.php'),
        'types' => [FEEDS_QONTO_WEBHOOK_TYPE],
        'secret' => $secret,
        'description' => 'Argo Books: connection removed',
    ]);
    $subscription = $response['body']['webhook_subscription'] ?? $response['body'] ?? null;
    if ($response['status'] < 200 || $response['status'] >= 300 || !is_string($subscription['id'] ?? null)) {
        error_log('feeds: Qonto webhook subscription answered ' . $response['status'] . ': ' . feeds_error_detail($response['body'], 'no detail'));
        return null;
    }
    return [
        'id' => $subscription['id'],
        'secret' => is_string($subscription['secret'] ?? null) && $subscription['secret'] !== '' ? $subscription['secret'] : $secret,
    ];
}

function feeds_qonto_delete_webhook(array $config, string $accessToken, string $subscriptionId): void
{
    feeds_expect_ok(
        feeds_qonto_call($config, $accessToken, 'DELETE', '/v2/webhook_subscriptions/' . rawurlencode($subscriptionId)),
        'Qonto webhook delete'
    );
}

/**
 * Revoke the consent the business gave, which Qonto applies to every consent of the member who signed in.
 */
function feeds_qonto_revoke(array $config, string $accessToken): void
{
    feeds_expect_ok(feeds_qonto_call($config, $accessToken, 'DELETE', '/v2/oauth2/consents'), 'Qonto consent revoke');
}

/**
 * Whether X-Qonto-Signature (t=<timestamp>,v1=<hex HMAC-SHA256 of "<timestamp>.<raw body>">) is valid and no more than five minutes from now.
 */
function feeds_qonto_signature_valid(string $header, string $rawBody, string $secret, ?int $now = null): bool
{
    if ($secret === '' || $header === '') {
        return false;
    }

    $timestamp = null;
    $signatures = [];
    foreach (explode(',', $header) as $part) {
        [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
        if ($key === 't' && ctype_digit($value)) {
            $timestamp = $value;
        } elseif ($key === 'v1' && $value !== '') {
            $signatures[] = strtolower($value);
        }
    }
    if ($timestamp === null || $signatures === [] || abs(($now ?? time()) - (int) $timestamp) > FEEDS_QONTO_SIGNATURE_TOLERANCE) {
        return false;
    }

    $expected = hash_hmac('sha256', $timestamp . '.' . $rawBody, $secret);
    foreach ($signatures as $signature) {
        if (hash_equals($expected, $signature)) {
            return true;
        }
    }
    return false;
}
