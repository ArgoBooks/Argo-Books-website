<?php
// The shop's current plan, the three plans, and the Shopify page where the merchant picks one.

require_once __DIR__ . '/../lib/embedded.php';

shopify_embedded_method(['GET']);
$pdo = shopify_embedded_pdo();
$session = shopify_require_session($pdo);

shopify_embedded_answer(static fn (): array => shopify_embedded_plan($pdo, $session['shop']));
