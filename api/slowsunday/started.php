<?php
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../slowsunday/lib/stats.php';

// A free game has nothing to look up at the store, so its start only counts the copy as a player.
$body = slowsunday_body();
slowsunday_rate_limit('slowsunday_status_ip', get_client_ip());
if (!in_array($body['game'] ?? null, SLOWSUNDAY_FREE_DOWNLOADS, true)) {
    slowsunday_fail(400, 'UNKNOWN_GAME', 'That game does not report starts here.');
}
$install = slowsunday_require_install($body);
$hash = slowsunday_install_hash($install);
slowsunday_rate_limit('slowsunday_status_install', $hash);

try {
    if (!is_nontracked_ip(get_client_ip())) {
        slowsunday_record_player(slowsunday_pdo(), $body['game'], $hash);
    }
} catch (PDOException $e) {
    error_log('slowsunday started stats: ' . $e->getMessage());
}
slowsunday_respond(200, ['ok' => true]);
