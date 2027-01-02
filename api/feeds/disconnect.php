<?php
// Ends a company's connection when the business disconnects it in Argo Books: revoked at the provider, tokens wiped.

require_once __DIR__ . '/../portal/portal-helper.php';
require_once __DIR__ . '/lib/endpoint.php';

$pdo = feeds_endpoint(['POST']);
$row = feeds_connection_request($pdo);

feeds_disconnect($pdo, $row);
send_json_response(200, ['success' => true]);
