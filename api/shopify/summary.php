<?php
// Keeps the summary of the books the paired desktop sends, which the Overview shows in place of Shopify's own tax figures.

require_once __DIR__ . '/../portal/portal-helper.php';
require_once __DIR__ . '/../../shopify/lib/desktop_api.php';

set_portal_headers();
require_method(['POST']);
header('Cache-Control: no-store');

$pdo = shopify_desktop_pdo();
['shop' => $shop] = shopify_desktop_auth($pdo);
$body = shopify_desktop_body(SHOPIFY_SUMMARY_MAX_BYTES);

try {
    shopify_store_summary($pdo, (int) $shop['id'], $body);
} catch (InvalidArgumentException $e) {
    send_error_response(400, $e->getMessage(), 'INVALID_SUMMARY');
}

send_json_response(200, ['success' => true]);
