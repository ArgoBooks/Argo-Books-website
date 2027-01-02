<?php
// Ends the desktop's connection to the Salla store when the merchant disconnects it in Argo Books.

require_once __DIR__ . '/../portal/portal-helper.php';
require_once __DIR__ . '/../../salla/lib/desktop_api.php';

set_portal_headers();
require_method(['POST']);
header('Cache-Control: no-store');

$pdo = salla_desktop_pdo();
['connection' => $connection, 'store' => $store] = salla_desktop_auth($pdo);

salla_connection_end($pdo, (int) $store['id'], 'disconnected', (int) $connection['id']);

send_json_response(200, ['success' => true]);
