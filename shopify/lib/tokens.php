<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/http.php';
require_once __DIR__ . '/shops.php';
require_once __DIR__ . '/graphql.php';

/**
 * The shop's row with whether its stored tokens can still be used.
 */
function shopify_token_state(PDO $pdo, int $shopId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT *,
                (access_token_enc IS NOT NULL AND (access_expires_at IS NULL OR access_expires_at > DATE_ADD(NOW(), INTERVAL 60 SECOND))) AS access_fresh,
                (refresh_token_enc IS NOT NULL AND refresh_expires_at > NOW()) AS refresh_live
         FROM shopify_shops WHERE id = ? AND environment = ?'
    );
    $stmt->execute([$shopId, current_environment()]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

/**
 * An access token for the shop's Admin API, exchanged or refreshed when the stored one is about to expire.
 *
 * @throws ShopifyReauthNeeded when there is neither a session token nor a live refresh token, or Shopify refuses the one there is
 * @throws ShopifyTokenUnavailable when another request holds the token lock too long, a refresh is asked for inside a transaction, or Shopify refuses this server's client secret
 */
function shopify_access_token(PDO $pdo, int $shopId, ?string $idToken = null): string
{
    $state = shopify_token_state($pdo, $shopId);
    if ($state === null) {
        throw new ShopifyReauthNeeded('Unknown Shopify shop ' . $shopId);
    }
    if ((int) $state['access_fresh'] === 1) {
        return portal_decrypt($state['access_token_enc']);
    }

    $lockName = 'shopify_token_' . current_environment() . '_' . $shopId;
    $lock = $pdo->prepare('SELECT GET_LOCK(?, 10)');
    $lock->execute([$lockName]);
    if ((int) $lock->fetchColumn() !== 1) {
        throw new ShopifyTokenUnavailable('Timed out waiting for the Shopify token lock for shop ' . $shopId);
    }

    $exchanged = false;
    try {
        // Another request may have renewed the token while this one waited for the lock.
        $state = shopify_token_state($pdo, $shopId);
        if ($state === null) {
            throw new ShopifyReauthNeeded('Unknown Shopify shop ' . $shopId);
        }
        if ((int) $state['access_fresh'] === 1) {
            return portal_decrypt($state['access_token_enc']);
        }

        if ($idToken !== null && $idToken !== '') {
            $pair = shopify_token_request($state['shop_domain'], [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:token-exchange',
                'subject_token' => $idToken,
                'subject_token_type' => 'urn:ietf:params:oauth:token-type:id_token',
                'requested_token_type' => 'urn:shopify:params:oauth:token-type:offline-access-token',
                'expiring' => '1',
            ]);
            $exchanged = true;
        } elseif ((int) $state['refresh_live'] === 1) {
            // Shopify retires a refresh token once used, and the lock frees before an open transaction commits, so a second request would refresh with the retired one.
            if ($pdo->inTransaction()) {
                error_log('shopify_access_token: refresh refused inside a transaction for shop ' . $shopId);
                throw new ShopifyTokenUnavailable('Refreshing a Shopify token inside a database transaction for shop ' . $shopId);
            }
            try {
                $pair = shopify_token_request($state['shop_domain'], [
                    'grant_type' => 'refresh_token',
                    'refresh_token' => portal_decrypt($state['refresh_token_enc']),
                ]);
            } catch (ShopifyTokenRevoked | ShopifyGrantRefused $e) {
                // A refused refresh token never works again, so later calls skip straight to asking for a session.
                $pdo->prepare(
                    'UPDATE shopify_shops SET refresh_token_enc = NULL, refresh_expires_at = NULL
                     WHERE id = ? AND environment = ? AND refresh_token_enc = ?'
                )->execute([$shopId, current_environment(), $state['refresh_token_enc']]);
                throw $e;
            }
        } else {
            throw new ShopifyReauthNeeded('No session token or live refresh token for shop ' . $shopId);
        }

        shopify_store_tokens($pdo, $shopId, $pair, $exchanged);
    } finally {
        $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
    }

    if ($exchanged) {
        shopify_read_shop_facts($pdo, $shopId);
    }

    return $pair['access_token'];
}

/**
 * Post to the shop's token endpoint and return Shopify's answer.
 *
 * @return array{access_token: string, expires_in: ?int, refresh_token: ?string, refresh_token_expires_in: ?int, scope: ?string}
 */
function shopify_token_request(string $shopDomain, array $grant): array
{
    $config = shopify_config();
    if ($config['api_key'] === '' || $config['api_secret'] === '') {
        throw new RuntimeException('SHOPIFY_API_KEY and SHOPIFY_API_SECRET must be set.');
    }

    $form = ['client_id' => $config['api_key'], 'client_secret' => $config['api_secret']] + $grant;
    $response = shopify_http(
        'POST',
        'https://' . $shopDomain . '/admin/oauth/access_token',
        ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'],
        http_build_query($form, '', '&', PHP_QUERY_RFC3986),
        // Finishes inside the 10 seconds other requests wait for the token lock.
        8
    );

    $json = json_decode($response['body'], true);
    $reason = is_array($json) ? array_filter(
        ['error' => $json['error'] ?? null, 'error_description' => $json['error_description'] ?? null],
        'is_string'
    ) : [];
    // Shopify answers 400 or 401 when the session token or refresh token is no longer accepted.
    if ($response['status'] === 400 || $response['status'] === 401) {
        error_log('shopify_token_request: ' . $grant['grant_type'] . ' refused for ' . $shopDomain . ': ' . json_encode($reason));
        $message = 'Shopify refused the ' . $grant['grant_type'] . ' grant for ' . $shopDomain;
        $error = $reason['error'] ?? '';
        // invalid_client means this server's own client id or secret is wrong, which says nothing about the shop.
        if ($error === 'invalid_client') {
            throw new ShopifyClientRefused($message . ' with invalid_client; check SHOPIFY_API_KEY and SHOPIFY_API_SECRET', $response['status']);
        }
        if ($response['status'] === 401) {
            throw new ShopifyTokenRevoked($message, 401);
        }
        if ($error === 'invalid_grant') {
            throw new ShopifyGrantRefused($message, 400);
        }
        throw new ShopifyReauthNeeded($message, $response['status']);
    }
    if ($response['status'] !== 200 || !is_array($json) || !is_string($json['access_token'] ?? null) || $json['access_token'] === '') {
        throw new ShopifyApiError('Shopify token request failed with HTTP ' . $response['status'] . ' for ' . $shopDomain, $reason === [] ? [] : [$reason]);
    }

    return [
        'access_token' => $json['access_token'],
        'expires_in' => isset($json['expires_in']) ? (int) $json['expires_in'] : null,
        'refresh_token' => is_string($json['refresh_token'] ?? null) ? $json['refresh_token'] : null,
        'refresh_token_expires_in' => isset($json['refresh_token_expires_in']) ? (int) $json['refresh_token_expires_in'] : null,
        'scope' => is_string($json['scope'] ?? null) ? $json['scope'] : null,
    ];
}

/**
 * Save a new token pair, encrypted, with the time each one expires; $exchanged marks a pair a session token was exchanged for.
 */
function shopify_store_tokens(PDO $pdo, int $shopId, array $pair, bool $exchanged = false): void
{
    $pdo->prepare(
        'UPDATE shopify_shops
         SET access_token_enc = ?,
             access_expires_at = IF(? IS NULL, NULL, DATE_ADD(NOW(), INTERVAL ? SECOND)),
             refresh_token_enc = COALESCE(?, refresh_token_enc),
             refresh_expires_at = IF(? IS NULL, refresh_expires_at, DATE_ADD(NOW(), INTERVAL ? SECOND)),
             scopes = COALESCE(?, scopes),
             token_exchanged_at = IF(?, NOW(), token_exchanged_at)
         WHERE id = ? AND environment = ?'
    )->execute([
        portal_encrypt($pair['access_token']),
        $pair['expires_in'], $pair['expires_in'],
        $pair['refresh_token'] === null ? null : portal_encrypt($pair['refresh_token']),
        $pair['refresh_token'] === null ? null : $pair['refresh_token_expires_in'],
        $pair['refresh_token_expires_in'],
        $pair['scope'],
        $exchanged ? 1 : 0,
        $shopId,
        current_environment(),
    ]);
}

/**
 * Forget the access token Shopify refused, unless another request has stored a newer one since.
 */
function shopify_clear_access_token(PDO $pdo, int $shopId, string $refusedToken): void
{
    $stmt = $pdo->prepare('SELECT access_token_enc FROM shopify_shops WHERE id = ? AND environment = ?');
    $stmt->execute([$shopId, current_environment()]);
    $stored = $stmt->fetchColumn();
    if (!is_string($stored) || !hash_equals(portal_decrypt($stored), $refusedToken)) {
        return;
    }
    $pdo->prepare(
        'UPDATE shopify_shops SET access_token_enc = NULL, access_expires_at = NULL
         WHERE id = ? AND environment = ? AND access_token_enc = ?'
    )->execute([$shopId, current_environment(), $stored]);
}

/**
 * Copy the shop's name, currency, time zone, country and whether it is a Partner development store from Shopify into its row.
 */
function shopify_read_shop_facts(PDO $pdo, int $shopId): void
{
    try {
        $data = shopify_graphql($pdo, $shopId, 'query { shop { id name currencyCode ianaTimezone billingAddress { countryCodeV2 } plan { partnerDevelopment } } }');
    } catch (ShopifyApiError | ShopifyReauthNeeded $e) {
        // The token still works without these, and the next exchange reads them again.
        error_log('shopify_read_shop_facts: shop ' . $shopId . ': ' . $e->getMessage());
        return;
    }

    $shop = $data['shop'] ?? null;
    if (!is_array($shop)) {
        return;
    }

    $development = $shop['plan']['partnerDevelopment'] ?? null;
    $pdo->prepare(
        'UPDATE shopify_shops
         SET shop_gid = ?, shop_name = ?, currency = ?, iana_timezone = ?, country = ?, partner_development = ?
         WHERE id = ? AND environment = ?'
    )->execute([
        $shop['id'] ?? null,
        $shop['name'] ?? null,
        $shop['currencyCode'] ?? null,
        $shop['ianaTimezone'] ?? null,
        $shop['billingAddress']['countryCodeV2'] ?? null,
        is_bool($development) ? (int) $development : null,
        $shopId,
        current_environment(),
    ]);
}
