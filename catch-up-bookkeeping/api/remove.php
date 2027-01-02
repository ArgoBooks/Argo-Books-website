<?php
// Takes one file back out of a job, such as a statement uploaded by mistake.

require_once __DIR__ . '/_common.php';

cu_api_begin();
$job = cu_api_job($pdo, $_POST['job'] ?? null);
$fileId = (int) ($_POST['file'] ?? 0);

// The files a payment covers stay in the books, so one payment cannot be reused for a different set of statements.
if (cu_is_paid($job)) {
    $paid = $pdo->prepare('SELECT paid_for FROM catchup_files WHERE id = ? AND job_id = ?');
    $paid->execute([$fileId, $job['id']]);
    if ((int) $paid->fetchColumn() === 1) {
        cu_fail(409, 'paid_file', "This file is part of the books you paid for, so it can't be removed.");
    }
}

$stmt = $pdo->prepare('DELETE FROM catchup_files WHERE id = ? AND job_id = ?');
$stmt->execute([$fileId, $job['id']]);
if ($stmt->rowCount() === 1) {
    $pdo->prepare("UPDATE catchup_jobs SET status = 'uploading' WHERE id = ? AND environment = ?")->execute([$job['id'], current_environment()]);
}
cu_json(200, ['ok' => true]);
