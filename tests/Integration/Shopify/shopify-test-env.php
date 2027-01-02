<?php
/**
 * The Shopify app settings the local test server runs with: .env.testing's values, or fixed test values where it has none.
 * Tests sign requests with this secret rather than $_ENV's, which PHPUnit's process may have filled from .env.
 *
 * @return array{SHOPIFY_API_KEY: string, SHOPIFY_API_SECRET: string, SHOPIFY_APP_HANDLE: string}
 */
function shopify_test_server_env(string $root): array
{
    $file = $root . '/.env.testing';
    $testing = is_file($file) ? Dotenv\Dotenv::parse((string) file_get_contents($file)) : [];
    $defaults = [
        'SHOPIFY_API_KEY' => 'test-client-id',
        'SHOPIFY_API_SECRET' => 'test-app-secret',
        'SHOPIFY_APP_HANDLE' => 'argo-books-test',
    ];

    $values = [];
    foreach ($defaults as $key => $default) {
        $value = (string) ($testing[$key] ?? '');
        $values[$key] = $value !== '' ? $value : $default;
    }
    return $values;
}
