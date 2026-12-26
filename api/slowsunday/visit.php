<?php
require_once __DIR__ . '/../../db_connect.php';
require_once __DIR__ . '/../../rate_limit_helper.php';
require_once __DIR__ . '/../../slowsunday/lib/stats.php';
require_once __DIR__ . '/../../slowsunday/lib/affiliates.php';

header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}
http_response_code(204);
$body = json_decode((string) file_get_contents('php://input', false, null, 0, 4096), true);
// The cookie is a header, so it goes out before the response is closed.
try {
    $cookie = $pdo !== null && is_array($body) ? slowsunday_ref_cookie_header($pdo, $body['from'] ?? null, $body['ref'] ?? null) : null;
    if ($cookie !== null) {
        header($cookie);
    }
} catch (Throwable $e) {
    error_log('slowsunday visit cookie: ' . get_class($e) . ': ' . $e->getMessage());
}
slowsunday_finish_response();

try {
    $ip = get_client_ip();
    $userAgent = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500);
    $page = slowsunday_stats_page(is_array($body) ? ($body['page'] ?? null) : null);
    if ($pdo === null || $page === null || !slowsunday_stats_trackable($ip, $userAgent) || rate_limit_hit('slowsunday_visit_ip', $ip)) {
        exit;
    }
    slowsunday_record_visit(
        $pdo,
        slowsunday_stats_visitor($pdo, $ip, $userAgent),
        $page,
        slowsunday_stats_source($body['from'] ?? null, $body['referrer'] ?? null),
        slowsunday_stats_device($userAgent),
        slowsunday_stats_country($body['zone'] ?? null)
    );
} catch (Throwable $e) {
    error_log('slowsunday visit: ' . get_class($e) . ': ' . $e->getMessage());
}
