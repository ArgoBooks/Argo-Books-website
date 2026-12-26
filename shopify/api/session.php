<?php
// Opens the embedded app for the shop behind the session token: first reads on install, and what the pages need to start.

require_once __DIR__ . '/../lib/embedded.php';

shopify_embedded_method(['POST']);
$pdo = shopify_embedded_pdo();
$session = shopify_require_session($pdo);

shopify_embedded_answer(static fn (): array => shopify_session_open($pdo, $session, new DateTimeImmutable('now')));
