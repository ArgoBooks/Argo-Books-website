<?php
// Cancels a sign-in the desktop stopped waiting for.

require_once __DIR__ . '/../portal/portal-helper.php';
require_once __DIR__ . '/lib/endpoint.php';

$pdo = feeds_endpoint(['POST']);
$row = feeds_poll_request($pdo);

feeds_cancel($pdo, (int) $row['id']);
send_json_response(200, ['success' => true]);
