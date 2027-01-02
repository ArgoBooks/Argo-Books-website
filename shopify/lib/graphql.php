<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/http.php';
require_once __DIR__ . '/shops.php';
require_once __DIR__ . '/tokens.php';

const SHOPIFY_THROTTLE_RETRIES = 3;

/**
 * Run a query against the shop's Admin GraphQL API and return its data.
 *
 * @throws ShopifyApiError when Shopify answers with errors
 * @throws ShopifyReauthNeeded when no access token can be had without the merchant
 */
function shopify_graphql(PDO $pdo, int $shopId, string $query, array $variables = [], ?string $idToken = null): array
{
    $shop = shopify_shop($pdo, $shopId);
    if ($shop === null) {
        throw new ShopifyReauthNeeded('Unknown Shopify shop ' . $shopId);
    }

    $url = 'https://' . $shop['shop_domain'] . '/admin/api/' . SHOPIFY_API_VERSION . '/graphql.json';
    $body = json_encode(['query' => $query, 'variables' => (object) $variables], JSON_UNESCAPED_SLASHES);
    $throttleRetries = 0;
    $retriedUnauthorized = false;

    while (true) {
        $token = shopify_access_token($pdo, $shopId, $idToken);
        $response = shopify_http('POST', $url, [
            'Content-Type: application/json',
            'Accept: application/json',
            'X-Shopify-Access-Token: ' . $token,
        ], $body);

        if ($response['status'] === 401) {
            if ($retriedUnauthorized) {
                throw new ShopifyReauthNeeded('Shopify refused the access token for shop ' . $shopId);
            }
            shopify_clear_access_token($pdo, $shopId, $token);
            $retriedUnauthorized = true;
            continue;
        }

        $json = json_decode($response['body'], true);
        $errors = is_array($json) ? shopify_graphql_errors($json) : [];

        if ($errors !== [] && shopify_graphql_throttled($errors) && $throttleRetries < SHOPIFY_THROTTLE_RETRIES) {
            $throttleRetries++;
            shopify_sleep(shopify_throttle_wait($json));
            continue;
        }
        if ($errors !== []) {
            // Shopify also answers a server error with an errors body, so the status travels with the errors to tell the two apart.
            throw new ShopifyApiError('Shopify GraphQL error for shop ' . $shopId . ': ' . shopify_graphql_error_text($errors), $errors, (int) $response['status']);
        }
        if ($response['status'] !== 200 || !is_array($json)) {
            throw new ShopifyApiError('Shopify GraphQL request for shop ' . $shopId . ' failed with HTTP ' . $response['status'], [], (int) $response['status']);
        }

        return is_array($json['data'] ?? null) ? $json['data'] : [];
    }
}

/**
 * Run a query against the Partner API with the organization's token and return its data.
 *
 * @throws ShopifyApiError when Shopify answers with errors
 */
function shopify_partner_graphql(string $query, array $variables): array
{
    $config = shopify_config();
    if ($config['partner_id'] === '' || $config['partner_token'] === '') {
        throw new RuntimeException('SHOPIFY_PARTNER_ID and SHOPIFY_PARTNER_TOKEN must be set.');
    }

    $response = shopify_http(
        'POST',
        'https://partners.shopify.com/' . rawurlencode($config['partner_id']) . '/api/' . SHOPIFY_API_VERSION . '/graphql.json',
        ['Content-Type: application/json', 'Accept: application/json', 'X-Shopify-Access-Token: ' . $config['partner_token']],
        json_encode(['query' => $query, 'variables' => (object) $variables], JSON_UNESCAPED_SLASHES)
    );

    $json = json_decode($response['body'], true);
    $errors = is_array($json) ? shopify_graphql_errors($json) : [];
    if ($errors !== []) {
        throw new ShopifyApiError('Shopify Partner API error: ' . shopify_graphql_error_text($errors), $errors);
    }
    if ($response['status'] !== 200 || !is_array($json)) {
        throw new ShopifyApiError('Shopify Partner API request failed with HTTP ' . $response['status']);
    }

    return is_array($json['data'] ?? null) ? $json['data'] : [];
}

/**
 * The response's errors as a list, since Shopify sends a bare string for some failures.
 */
function shopify_graphql_errors(array $json): array
{
    $errors = $json['errors'] ?? [];
    if (is_string($errors)) {
        return [['message' => $errors]];
    }
    return is_array($errors) ? array_values($errors) : [];
}

function shopify_graphql_throttled(array $errors): bool
{
    foreach ($errors as $error) {
        if (is_array($error) && ($error['extensions']['code'] ?? null) === 'THROTTLED') {
            return true;
        }
    }
    return false;
}

/**
 * Seconds until the shop's bucket holds enough points for the query that was refused.
 */
function shopify_throttle_wait(array $json): int
{
    $cost = $json['extensions']['cost'] ?? [];
    $requested = (float) ($cost['requestedQueryCost'] ?? 0);
    $available = (float) ($cost['throttleStatus']['currentlyAvailable'] ?? 0);
    $restoreRate = (float) ($cost['throttleStatus']['restoreRate'] ?? 0);
    if ($restoreRate <= 0) {
        return 1;
    }
    return max(1, (int) ceil(($requested - $available) / $restoreRate));
}

function shopify_graphql_error_text(array $errors): string
{
    $messages = [];
    foreach ($errors as $error) {
        $messages[] = is_array($error) ? (string) ($error['message'] ?? json_encode($error)) : (string) $error;
    }
    return implode('; ', $messages);
}
