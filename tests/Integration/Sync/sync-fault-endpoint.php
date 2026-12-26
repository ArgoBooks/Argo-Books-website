<?php
// Test-only endpoint, never deployed: it breaks in the way X-Harness-Fault names, to show the api/sync guard still answers in JSON.
require_once dirname(__DIR__, 3) . '/api/sync/_bootstrap.php';

$fault = $_SERVER['HTTP_X_HARNESS_FAULT'] ?? '';

if ($fault === 'stray-output') {
    echo '<b>stray output</b>';
    trigger_error('harness warning', E_USER_WARNING);
    sync_respond(200, ['success' => true]);
}
if ($fault === 'exception') {
    throw new RuntimeException('harness exception');
}
if ($fault === 'database') {
    throw new PDOException('harness database failure');
}
if ($fault === 'database-refused' || $fault === 'database-too-large') {
    $refusal = new PDOException('harness database refusal');
    $refusal->errorInfo = ['HY000', $fault === 'database-refused' ? 1406 : 1153, 'harness'];
    throw $refusal;
}
if ($fault === 'fatal') {
    require __DIR__ . '/no-such-file.php';
}
if ($fault === 'no-answer') {
    echo 'partial output';
    return;
}

sync_respond(200, ['success' => true, 'fault' => 'none']);
