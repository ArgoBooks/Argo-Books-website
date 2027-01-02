<?php
// Takes one uploaded file, reads its transactions and stores them. The file itself is gone when the request ends.

require_once __DIR__ . '/_common.php';
require_once __DIR__ . '/../lib/read.php';
require_once __DIR__ . '/../lib/books.php';

@set_time_limit(300);
ignore_user_abort(true);

$ip = cu_api_begin();
$tooLarge = 'This file is too large. The limit is ' . cu_max_file_mb() . ' MB.';
// A body over post_max_size reaches PHP with every field dropped, the job included, so it is answered before the job is looked up.
if ($_POST === [] && $_FILES === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    cu_fail(413, 'too_large', $tooLarge);
}
$job = cu_api_job($pdo, $_POST['job'] ?? null);

$upload = $_FILES['file'] ?? null;
if (!is_array($upload) || is_array($upload['error'] ?? null)) {
    cu_fail(400, 'no_file', 'That file did not arrive. Please try it again.');
}
$name = mb_substr(basename((string) ($upload['name'] ?? 'file')), 0, 200);
if (in_array($upload['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || (int) $upload['size'] > cu_max_file_bytes()) {
    cu_fail(413, 'too_large', $tooLarge);
}
if ($upload['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name']) || (int) $upload['size'] === 0) {
    cu_fail(400, 'upload_failed', 'That file did not upload properly. Please try it again.');
}

$hash = hash_file('sha256', $upload['tmp_name']);
$files = cu_job_files($pdo, (int) $job['id'], false);
foreach ($files as $file) {
    if ($file['content_hash'] === $hash) {
        cu_json(200, ['ok' => true, 'duplicate' => true, 'file' => cu_api_file($file, cu_is_paid($job))]);
    }
}
if (count($files) >= CU_MAX_FILES) {
    cu_fail(400, 'too_many_files', 'One set of books takes up to ' . CU_MAX_FILES . ' files. Remove one to add another.');
}
if (!cu_is_local($ip) && (rate_limit_hit('catchup_files', $ip) || rate_limit_hit('catchup_files_site', 'all'))) {
    cu_fail(429, 'too_many', 'That is a lot of files for one day. Please come back tomorrow, or email contact@argorobots.com if you need more.');
}

// The page stops waiting at five minutes, so the model is never asked anything that could run past that.
cu_ai_deadline(microtime(true) + 270);
$result = cu_read_file($upload['tmp_name'], $name);
@unlink($upload['tmp_name']);

// One payment is one set of books, so paid books take new files only for the accounts they already hold.
if (cu_is_paid($job) && cu_is_other_account($result, cu_paid_accounts(cu_job_files($pdo, (int) $job['id'])))) {
    $result = ['status' => 'skipped', 'message' => CU_OTHER_ACCOUNT_MESSAGE, 'lines' => [], 'receipt' => null] + $result;
}

try {
    $id = cu_save_file($pdo, (int) $job['id'], $name, (int) $upload['size'], $hash, $result);
} catch (PDOException $e) {
    // Two uploads of the same file at once both pass the check above, and the second is turned away here by the unique key.
    if (($e->errorInfo[1] ?? 0) !== 1062) {
        throw $e;
    }
    cu_json(200, ['ok' => true, 'duplicate' => true, 'file' => null]);
}
$pdo->prepare("UPDATE catchup_jobs SET status = 'uploading' WHERE id = ? AND environment = ?")->execute([$job['id'], current_environment()]);

cu_json(200, ['ok' => true, 'file' => [
    'id' => $id,
    'name' => $name,
    'kind' => $result['kind'],
    'status' => $result['status'],
    'lines' => count($result['lines']),
    'check' => $result['check']['status'],
    'message' => $result['message'],
]]);
