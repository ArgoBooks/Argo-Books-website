<?php
// A new pairing code for Argo Books on the merchant's computer (POST), or whether a computer has claimed one (GET).

require_once __DIR__ . '/../lib/embedded.php';

$method = shopify_embedded_method(['GET', 'POST']);
$pdo = shopify_embedded_pdo();
$session = shopify_require_session($pdo);
$shopId = (int) $session['shop']['id'];

shopify_embedded_answer(static function () use ($pdo, $shopId, $method): array {
    if ($method === 'GET') {
        return shopify_pairing_status($pdo, $shopId);
    }
    $code = shopify_pairing_code_create($pdo, $shopId);
    return ['code' => $code['display'], 'expires_at' => $code['expires_at']];
});
