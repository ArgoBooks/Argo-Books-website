<?php
// The Settings page's data (GET), and its actions (POST): disconnect the paired computer, or hide the Overview's setup card.

require_once __DIR__ . '/../lib/embedded.php';

$method = shopify_embedded_method(['GET', 'POST']);
$pdo = shopify_embedded_pdo();
$session = shopify_require_session($pdo);

if ($method === 'GET') {
    shopify_embedded_json(shopify_embedded_settings($pdo, $session['shop'], new DateTimeImmutable('now')));
}

$body = shopify_embedded_body();
try {
    $result = shopify_embedded_settings_action($pdo, $session['shop'], is_string($body['action'] ?? null) ? $body['action'] : '');
} catch (InvalidArgumentException $e) {
    shopify_embedded_json(['error' => 'UNKNOWN_ACTION'], 400);
}
shopify_embedded_json($result);
