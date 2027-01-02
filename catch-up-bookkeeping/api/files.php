<?php
// Lists a job's files, so the upload page can pick a job back up when the visitor returns to add more.

require_once __DIR__ . '/_common.php';

cu_api_begin('GET');
$job = cu_api_job($pdo, $_GET['job'] ?? null);

cu_json(200, [
    'ok' => true,
    'status' => $job['status'],
    'paid' => cu_is_paid($job),
    'business' => cu_job_business($job),
    'files' => array_map(fn(array $file) => cu_api_file($file, cu_is_paid($job)), cu_job_files($pdo, (int) $job['id'], false)),
]);
