<?php
// This month's sales, refunds, fees, payouts and sales tax for the shop behind the session token.

require_once __DIR__ . '/../lib/embedded.php';

shopify_embedded_method(['GET']);
$pdo = shopify_embedded_pdo();
$session = shopify_require_session($pdo);

shopify_embedded_answer(static fn (): array => shopify_overview($pdo, $session['shop'], new DateTimeImmutable('now'), SHOPIFY_RULES_FOLDER));
