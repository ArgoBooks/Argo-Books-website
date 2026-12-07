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

if ($photo !== null) {
    $limit = pixeltwin_check_limit_hit($steamId, get_client_ip());
    if ($limit !== null) {
        send_rate_limited_response($limit, $limit === 'pixeltwin_check_global' ? 'Pixel Twin is very busy right now. Please try again later.' : null);
    }
}

try {
    $result = pixeltwin_draw($pdo, $order, $note, $photo);
} catch (PixelTwinCheckUnavailable $e) {
    send_error_response(503, "We couldn't check your photo right now. Please try again in a minute.", 'CHECK_UNAVAILABLE');
}
send_json_response($result['status'], $result['body']);
