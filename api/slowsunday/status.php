<?php
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../slowsunday/lib/stats.php';

$body = slowsunday_body();
slowsunday_rate_limit('slowsunday_status_ip', get_client_ip());
$game = slowsunday_require_game($body);
$install = slowsunday_require_install($body);
slowsunday_rate_limit('slowsunday_status_install', slowsunday_install_hash($install));

$owned = slowsunday_status(slowsunday_pdo(), $game, $install);
try {
    if (!is_nontracked_ip(get_client_ip())) {
        slowsunday_record_player(slowsunday_pdo(), $game['id'], slowsunday_install_hash($install));
    }
} catch (PDOException $e) {
    error_log('slowsunday status stats: ' . $e->getMessage());
}
slowsunday_respond(200, ['owned' => $owned]);
