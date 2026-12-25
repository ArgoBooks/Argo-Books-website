<?php
// Takes one file back out of a job, such as a statement uploaded by mistake.

require_once __DIR__ . '/_common.php';

cu_api_begin();
$job = cu_api_job($pdo, $_POST['job'] ?? null);

$stmt = $pdo->prepare('DELETE FROM catchup_files WHERE id = ? AND job_id = ?');
$stmt->execute([(int) ($_POST['file'] ?? 0), $job['id']]);
if ($stmt->rowCount() === 1) {
    $pdo->prepare("UPDATE catchup_jobs SET status = 'uploading' WHERE id = ? AND environment = ?")->execute([$job['id'], current_environment()]);
}
cu_json(200, ['ok' => true]);
