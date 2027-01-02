<?php
// The start of every catch-up bookkeeping endpoint: the right method, a database, and the job its token names.

require_once __DIR__ . '/../lib/jobs.php';

/** Refuses anything but the expected method and returns the caller's IP. */
function cu_api_begin(string $method = 'POST'): string
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== $method) {
        header('Allow: ' . $method);
        cu_fail(405, 'method', 'This address only takes ' . $method . ' requests.');
    }
    if (!($GLOBALS['pdo'] ?? null) instanceof PDO) {
        cu_fail(503, 'unavailable', 'This is not available right now. Please try again in a few minutes.');
    }
    $ip = get_client_ip();
    if (!cu_is_local($ip) && rate_limit_hit('catchup_requests', $ip)) {
        cu_fail(429, 'slow_down', 'Too many requests. Please wait a few minutes and try again.');
    }
    return $ip;
}

/** The job a token names, or a 404 that says the same thing for a wrong link and an expired one. */
function cu_api_job(PDO $pdo, mixed $token): array
{
    $job = cu_job_by_token($pdo, $token);
    if ($job === null) {
        cu_fail(404, 'not_found', 'These books could not be found. The link may be wrong, or the books may have expired.');
    }
    return $job;
}

/** A file as the page shows it in the upload list. $paidJob marks the files a payment covers, which cannot be removed. */
function cu_api_file(array $file, bool $paidJob = false): array
{
    return [
        'id' => (int) $file['id'],
        'name' => $file['name'],
        'kind' => $file['kind'],
        'status' => $file['status'],
        'lines' => (int) $file['line_count'],
        'check' => $file['check_status'],
        'message' => (string) ($file['message'] ?? ''),
        'locked' => $paidJob && (int) ($file['paid_for'] ?? 0) === 1,
    ];
}
