<?php
// Ends the desktop's connection to the store when the merchant disconnects it in Argo Books.

require_once __DIR__ . '/../portal/portal-helper.php';
require_once __DIR__ . '/../../shopify/lib/desktop_api.php';

set_portal_headers();
require_method(['POST']);
header('Cache-Control: no-store');

$pdo = shopify_desktop_pdo();
['connection' => $connection, 'shop' => $shop] = shopify_desktop_auth($pdo);

shopify_connection_end($pdo, (int) $shop['id'], 'disconnected', (int) $connection['id']);

send_json_response(200, ['success' => true]);
