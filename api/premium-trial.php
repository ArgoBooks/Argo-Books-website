<?php
declare(strict_types=1);

/**
 * POST /api/premium-trial.php
 *
 * Starts this computer's Premium trial the first time a free copy of the app asks, and says how long it has left.
 * Authenticated by the device id, since a computer on a trial has no licence key.
 *
 * Returns has_trial, and seconds_left counted on the database's clock so the app's own
 * clock and time zone cannot move the end.
 */

require_once __DIR__ . '/portal/portal-helper.php';
require_once __DIR__ . '/../premium_trial.php';

set_portal_headers();
require_method(['POST']);

$deviceHash = authenticate_device_request();
if (!$deviceHash) {
    send_error_response(401, 'Unauthorized.', 'UNAUTHORIZED');
}

if (rate_limit_hit('premium_trial_status_ip', get_client_ip())) {
    send_rate_limited_response('premium_trial_status_ip');
}

global $pdo;
premium_trial_start($pdo, $deviceHash);
$secondsLeft = premium_trial_seconds_left($pdo, $deviceHash);

send_json_response(200, [
    'success'      => true,
    'has_trial'    => $secondsLeft !== null,
    'seconds_left' => $secondsLeft ?? 0,
]);
