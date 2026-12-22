<?php
// Saves the first day the merchant wants in the books and reads older orders from Shopify when the index does not reach it.

require_once __DIR__ . '/../lib/embedded.php';

shopify_embedded_method(['POST']);
$pdo = shopify_embedded_pdo();
$session = shopify_require_session($pdo);
$body = shopify_embedded_body();

try {
    $result = shopify_import_from_set($pdo, $session['shop'], is_string($body['from'] ?? null) ? $body['from'] : '', new DateTimeImmutable('now'));
} catch (InvalidArgumentException $e) {
    shopify_embedded_json(['error' => 'INVALID_DATE', 'message' => $e->getMessage()], 400);
}
shopify_embedded_json($result);
