<?php
require_once __DIR__ . '/_order_endpoint.php';

$note = is_string($body['note'] ?? null) ? $body['note'] : null;
$photo = null;
if (isset($body['photo'])) {
    if (!is_string($body['photo']) || strlen($body['photo']) > 2100000) {
        send_error_response(413, 'That photo is too large', 'PAYLOAD_TOO_LARGE');
    }
    $photo = base64_decode($body['photo'], true);
    if ($photo === false) {
        send_error_response(400, 'That photo could not be read', 'BAD_IMAGE');
    }
}

$result = pixeltwin_draw($pdo, $order, $note, $photo);
send_json_response($result['status'], $result['body']);
