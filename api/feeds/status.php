<?php
// Tells the desktop polling with its fp_ token how the sign-in went, and hands over the connection token once.

require_once __DIR__ . '/../portal/portal-helper.php';
require_once __DIR__ . '/lib/endpoint.php';

$pdo = feeds_endpoint(['POST']);
$row = feeds_poll_request($pdo);

send_json_response(200, ['success' => true] + feeds_poll_status($pdo, (int) $row['id']));
