<?php
require_once __DIR__ . '/../../env_helper.php';

const SHOPIFY_API_VERSION = '2026-10';

/**
 * The Shopify app's settings for this server, read from .env on each call so tests can change them.
 *
 * @return array{api_key: string, api_secret: string, app_handle: string, partner_id: string, partner_token: string, app_gid: string}
 */
function shopify_config(): array
{
    return [
        'api_key' => (string) env('SHOPIFY_API_KEY', ''),
        'api_secret' => (string) env('SHOPIFY_API_SECRET', ''),
        'app_handle' => (string) env('SHOPIFY_APP_HANDLE', ''),
        'partner_id' => (string) env('SHOPIFY_PARTNER_ID', ''),
        'partner_token' => (string) env('SHOPIFY_PARTNER_TOKEN', ''),
        'app_gid' => (string) env('SHOPIFY_APP_GID', ''),
    ];
}

/**
 * Whether this server has the client id and secret it needs to verify Shopify's requests.
 */
function shopify_configured(): bool
{
    $config = shopify_config();
    return $config['api_key'] !== '' && $config['api_secret'] !== '';
}

/**
 * Whether a value is a store's own myshopify.com address, such as maple.myshopify.com.
 */
function shopify_valid_shop_domain(string $domain): bool
{
    return preg_match('/^[a-z0-9][a-z0-9-]*\.myshopify\.com$/D', $domain) === 1;
}

/**
 * The Content-Security-Policy value for a page shown inside the Shopify admin.
 *
 * Only the named store's admin may frame the page; a missing or invalid store lets nobody frame it.
 */
function shopify_frame_csp(?string $shopDomain): string
{
    $ancestors = $shopDomain !== null && shopify_valid_shop_domain($shopDomain)
        ? 'https://' . $shopDomain . ' https://admin.shopify.com'
        : "'none'";

    return implode('; ', [
        "default-src 'self'",
        "script-src 'self' https://cdn.shopify.com",
        "style-src 'self' 'unsafe-inline' https://cdn.shopify.com",
        "font-src 'self' https://cdn.shopify.com",
        "img-src 'self' data: https://cdn.shopify.com",
        "connect-src 'self' https://*.shopify.com https://*.shopifysvc.com",
        // The Open in Argo Books link opens the desktop app through a hidden frame.
        'frame-src argobooks:',
        "object-src 'none'",
        "base-uri 'self'",
        "form-action 'self'",
        'frame-ancestors ' . $ancestors,
    ]);
}
