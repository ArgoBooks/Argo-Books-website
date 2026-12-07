<?php
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../pixeltwin/lib/vision.php';

require_method('POST');
set_time_limit(120);

$steamId = pixeltwin_require_session();

$limit = pixeltwin_check_limit_hit($steamId, get_client_ip());
if ($limit !== null) {
    send_rate_limited_response($limit, $limit === 'pixeltwin_check_global' ? 'Pixel Twin is very busy right now. Please try again later.' : null);
}

$photo = pixeltwin_body()['photo'] ?? '';
if (!is_string($photo) || $photo === '') {
    send_error_response(400, 'A photo is required', 'BAD_IMAGE');
}
if (strlen($photo) > 2100000) {
    send_error_response(413, 'That photo is too large', 'PAYLOAD_TOO_LARGE');
}
$bytes = base64_decode($photo, true);
if ($bytes === false) {
    send_error_response(400, 'That photo could not be read', 'BAD_IMAGE');
}

try {
    $result = pixeltwin_check_photo($pdo, $steamId, $bytes);
} catch (PixelTwinCheckUnavailable $e) {
    send_error_response(503, "We couldn't check your photo right now. Please try again in a minute.", 'CHECK_UNAVAILABLE');
}

if (!$result['ok']) {
    send_json_response(200, [
        'success' => false,
        'errorCode' => 'PHOTO_REJECTED',
        'reason' => $result['reason'],
        'message' => $result['message'],
    ]);
}

send_json_response(200, ['success' => true, 'order' => $result['order']]);