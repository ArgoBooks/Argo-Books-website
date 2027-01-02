<?php
declare(strict_types=1);

/**
 * POST /api/refer/status.php
 *
 * The Refer a friend window in the app reads its link, its friends and its free months here.
 * Authenticated by the device id, since a copy on the Free plan has no licence key; a key sent with it ties the link to the account it was bought with.
 * Waiting free months are given out first, and a copy holding no key gets the key that switches its free months of Premium on.
 */

require_once __DIR__ . '/../portal/portal-helper.php';
require_once __DIR__ . '/../../refer_friend.php';

set_portal_headers();
require_method(['POST']);

$deviceId = trim((string) ($_SERVER['HTTP_X_DEVICE_ID'] ?? ''));
if ($deviceId === '' || strlen($deviceId) > 255) {
    send_error_response(401, 'Unauthorized.', 'UNAUTHORIZED');
}

if (rate_limit_hit('refer_status_ip', get_client_ip())) {
    send_rate_limited_response('refer_status_ip');
}

$licenseKey = trim((string) ($_SERVER['HTTP_X_LICENSE_KEY'] ?? ''));
$licenseKey = $licenseKey === '' ? null : $licenseKey;

global $pdo;
try {
    $link = refer_link_for_app($pdo, $deviceId, $licenseKey);
    try {
        refer_apply_months($pdo, $link, $deviceId);
    } catch (Throwable $e) {
        // The months stay waiting and the daily run gives them out, so the window still opens.
        error_log('refer: giving out free months for link ' . $link['id'] . ' failed: ' . $e->getMessage());
    }
    $link = refer_link_by_id($pdo, (int) $link['id']) ?? $link;
    $free = $licenseKey === null ? refer_free_key_for_device($pdo, $link, $deviceId) : null;

    send_json_response(200, ['success' => true] + refer_summary($pdo, $link) + [
        'license_key' => $free['key'] ?? null,
        'plan' => $free['plan'] ?? null,
    ]);
} catch (Throwable $e) {
    error_log('refer: status failed: ' . $e->getMessage());
    send_error_response(503, 'Refer a friend is not available right now.', 'UNAVAILABLE');
}
