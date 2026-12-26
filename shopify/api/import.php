<?php
// Saves the first day the merchant wants in the books and reads older orders from Shopify when the index does not reach it.

require_once __DIR__ . '/../lib/embedded.php';

shopify_embedded_method(['POST']);
$pdo = shopify_embedded_pdo();
$session = shopify_require_session($pdo);
$body = shopify_embedded_body();

try {
    shopify_embedded_answer(static function () use ($pdo, $session, $body): array {
        $shopId = (int) $session['shop']['id'];
        // This request's session token renews a lost Shopify token before the date is saved, so App Bridge's retry finishes the change.
        shopify_session_step('token', $shopId, static fn () => shopify_access_token($pdo, $shopId, $session['id_token']));
        return shopify_import_from_set($pdo, $session['shop'], is_string($body['from'] ?? null) ? $body['from'] : '', new DateTimeImmutable('now'));
    });
} catch (InvalidArgumentException $e) {
    shopify_embedded_json(['error' => 'INVALID_DATE', 'message' => $e->getMessage()], 400);
}
