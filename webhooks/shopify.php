<?php
// Shopify webhooks for the Argo Books app: order changes, uninstall, plan changes, bulk reads and the privacy compliance topics.

require_once __DIR__ . '/../shopify/lib/webhooks.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}

$secret = shopify_config()['api_secret'];
if ($secret === '') {
    error_log('shopify webhook: SHOPIFY_API_SECRET is not set for ' . current_environment());
    http_response_code(500);
    exit;
}

$rawBody = (string) file_get_contents('php://input');
if (!shopify_webhook_verified($rawBody, (string) ($_SERVER['HTTP_X_SHOPIFY_HMAC_SHA256'] ?? ''), $secret)) {
    http_response_code(401);
    exit;
}

$topic = (string) ($_SERVER['HTTP_X_SHOPIFY_TOPIC'] ?? '');
$shopDomain = strtolower((string) ($_SERVER['HTTP_X_SHOPIFY_SHOP_DOMAIN'] ?? ''));
$webhookId = (string) ($_SERVER['HTTP_X_SHOPIFY_WEBHOOK_ID'] ?? '');
$payload = json_decode($rawBody, true);

if ($topic === '' || $webhookId === '' || strlen($webhookId) > 100 || !shopify_valid_shop_domain($shopDomain) || !is_array($payload)) {
    error_log('shopify webhook: signed delivery without a usable topic, shop, id or body: ' . $topic . ' ' . $shopDomain . ' ' . $webhookId);
    http_response_code(400);
    exit;
}

if (!$pdo instanceof PDO) {
    error_log('shopify webhook: no database connection');
    http_response_code(500);
    exit;
}

$handled = false;
try {
    if (shopify_webhook_first_time($pdo, $webhookId, $topic, $shopDomain)) {
        $handled = true;
        shopify_webhook_dispatch($pdo, $topic, $shopDomain, $payload);
    }
} catch (Throwable $e) {
    error_log('shopify webhook: ' . $topic . ' ' . $webhookId . ' for ' . $shopDomain . ' failed: ' . $e->getMessage());
    if ($handled) {
        try {
            shopify_webhook_forget($pdo, $webhookId);
        } catch (Throwable $forgetError) {
            error_log('shopify webhook: could not forget ' . $webhookId . ': ' . $forgetError->getMessage());
        }
    }
    http_response_code(500);
    exit;
}

http_response_code(200);
header('Content-Type: application/json');
echo json_encode(['received' => true]);

if ($handled && function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
    try {
        shopify_webhook_after_response($pdo, $topic, $shopDomain);
    } catch (Throwable $e) {
        error_log('shopify webhook: after-response work for ' . $shopDomain . ' failed: ' . $e->getMessage());
    }
}
