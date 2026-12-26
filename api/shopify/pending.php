<?php
// What the paired desktop can bring in: the counts alone, or a page of orders, refunds and payouts with each order read from Shopify now.

require_once __DIR__ . '/../portal/portal-helper.php';
require_once __DIR__ . '/../../shopify/lib/desktop_api.php';

set_portal_headers();
require_method(['GET']);
header('Cache-Control: no-store');

$pdo = shopify_desktop_pdo();
['connection' => $connection, 'shop' => $shop] = shopify_desktop_auth($pdo);
$shopId = (int) $shop['id'];

shopify_plan_refresh($pdo, $shopId);
$shop = shopify_shop($pdo, $shopId) ?? $shop;
$plan = shopify_desktop_plan($shop);
if ($plan['license_key'] !== null) {
    shopify_shop_key_bind($pdo, $shopId, (string) $connection['device_id']);
}
$cursor = is_string($_GET['cursor'] ?? null) ? $_GET['cursor'] : '';
// Counts change only as pages are claimed, so a sync paging through reads them once, on its first page.
$counts = $cursor === '' || !empty($_GET['count_only']) ? shopify_pending_counts($pdo, $shop) : null;

if (!empty($_GET['count_only'])) {
    send_json_response(200, [
        'success' => true,
        'counts' => $counts,
        'reading' => shopify_desktop_reading($shop),
        'plan' => $plan['plan'],
        'license_key' => $plan['license_key'],
        'last_import_at' => shopify_last_import_at($pdo, (int) $connection['id']),
    ]);
}

try {
    shopify_pending_cursor_decode($cursor);
} catch (InvalidArgumentException $e) {
    send_error_response(400, 'That page of orders is no longer available. Start the sync again.', 'INVALID_CURSOR');
}

try {
    $page = shopify_pending_page($pdo, $shop, $cursor, (int) ($_GET['limit'] ?? SHOPIFY_PENDING_PAGE_MAX));
} catch (ShopifyReauthNeeded $e) {
    error_log('shopify desktop: pending for shop ' . $shopId . ' needs the merchant: ' . $e->getMessage());
    send_error_response(503, 'Open Argo Books in your Shopify admin, then try again.', 'SHOPIFY_REAUTH');
} catch (ShopifyTokenUnavailable | ShopifyApiError $e) {
    error_log('shopify desktop: pending for shop ' . $shopId . ' failed: ' . $e->getMessage());
    send_error_response(503, "Shopify didn't answer. Try again in a few minutes.", 'SHOPIFY_UNAVAILABLE');
}

send_json_response(200, [
    'success' => true,
    'orders' => $page['orders'],
    'refunds' => $page['refunds'],
    'payouts' => $page['payouts'],
    'counts' => $counts,
    'reading' => shopify_desktop_reading($shop),
    'has_more' => $page['has_more'],
    'next_cursor' => $page['next_cursor'],
    'plan' => $plan['plan'],
    'license_key' => $plan['license_key'],
]);
