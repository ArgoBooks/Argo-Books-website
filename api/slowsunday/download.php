<?php
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../slowsunday/lib/games.php';

// The site's address comes from .env, and a download needs nothing else, so it works while the database is down.
Dotenv\Dotenv::createImmutable(__DIR__ . '/../..')->safeLoad();

header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

$id = $_GET['game'] ?? null;
$url = slowsunday_downloadable($id) ? slowsunday_download_url($id, $_GET['os'] ?? null, __DIR__ . '/../../slowsundaygames/updates') : null;
if ($url === null) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo "This download is not available right now. Please try again later, or write to us from the support page.\n";
    exit;
}
header('Location: ' . $url, true, 302);

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    exit;
}
try {
    require_once __DIR__ . '/../../slowsunday/lib/stats.php';
    slowsunday_finish_response();
    require_once __DIR__ . '/../../db_connect.php';
    require_once __DIR__ . '/../../rate_limit_helper.php';
    $ip = get_client_ip();
    $userAgent = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500);
    if ($pdo !== null && slowsunday_stats_trackable($ip, $userAgent) && !rate_limit_hit('slowsunday_download_ip', $ip)) {
        slowsunday_record_download(
            $pdo,
            $id,
            (string) $_GET['os'],
            slowsunday_stats_visitor($pdo, $ip, $userAgent),
            slowsunday_stats_source(null, $_SERVER['HTTP_REFERER'] ?? null),
            slowsunday_stats_device($userAgent)
        );
    }
} catch (Throwable $e) {
    error_log('slowsunday download stats: ' . get_class($e) . ': ' . $e->getMessage());
}
