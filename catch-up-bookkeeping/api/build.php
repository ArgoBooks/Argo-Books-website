<?php
// Builds the books from the job's files, one short step per request so no single request runs long: first the merge, then the sorting in batches.

require_once __DIR__ . '/_common.php';
require_once __DIR__ . '/../lib/books.php';

@set_time_limit(180);
ignore_user_abort(true);

cu_api_begin();
$job = cu_api_job($pdo, $_POST['job'] ?? null);

if ($job['status'] === 'ready') {
    cu_json(200, ['ok' => true, 'done' => true, 'progress' => 1]);
}

if ($job['status'] === 'uploading') {
    $files = cu_job_files($pdo, (int) $job['id']);
    if (cu_is_paid($job)) {
        $checked = cu_refuse_other_accounts($files);
        $files = $checked['files'];
        $refuse = $pdo->prepare("UPDATE catchup_files SET status = 'skipped', message = ?, line_count = 0, detail = ? WHERE id = ? AND job_id = ?");
        foreach ($files as $file) {
            if (in_array((int) $file['id'], $checked['refused'], true)) {
                $refuse->execute([CU_OTHER_ACCOUNT_MESSAGE, cu_pack($file['detail']), $file['id'], $job['id']]);
            }
        }
    }
    $readable = array_filter($files, fn($file) => $file['status'] === 'done');
    if ($readable === []) {
        cu_fail(400, 'nothing_to_build', 'None of the files could be read, so there is nothing to build yet. Add a bank statement or a bank export.');
    }
    // What the business does is typed beside the files, so it arrives with the request that starts the build.
    $business = mb_substr(trim(preg_replace('/\s+/', ' ', (string) ($_POST['business'] ?? ''))), 0, 300);
    if ($business !== '') {
        $pdo->prepare('UPDATE catchup_jobs SET business = ? WHERE id = ? AND environment = ?')->execute([portal_encrypt($business), $job['id'], current_environment()]);
    } else {
        $business = cu_job_business($job);
    }
    $books = cu_merge_files($files, $business, cu_load_books($job)['lines'] ?? [], $job['chosen_currency'] ?? null);
    if ($books['lines'] === []) {
        cu_fail(400, 'nothing_to_build', 'No transactions were found in these files. Add a bank statement or a bank export.');
    }
    if (count($books['lines']) > CU_MAX_LINES) {
        cu_fail(400, 'too_many_lines', 'These files hold ' . number_format(count($books['lines'])) . ' transactions, more than the ' . number_format(CU_MAX_LINES)
            . ' one set of books takes. Take some files out, or split them into two sets of books, such as one per account.');
    }
    $books['total_groups'] = count($books['todo']);
    cu_save_books($pdo, (int) $job['id'], $books, 'building');
    cu_json(200, ['ok' => true, 'done' => false, 'progress' => 0.1, 'stage' => 'sorting', 'lines' => count($books['lines'])]);
}

$books = cu_load_books($job);
if ($books === []) {
    cu_fail(500, 'lost', 'Something went wrong building your books. Please try again.');
}
cu_ai_deadline(microtime(true) + 150);
$books = cu_sort_step($books);
cu_save_books($pdo, (int) $job['id'], $books, $books['sorted'] ? 'ready' : 'building');

$total = max(1, (int) ($books['total_groups'] ?? 1));
cu_json(200, [
    'ok' => true,
    'done' => $books['sorted'],
    'progress' => $books['sorted'] ? 1 : round(0.1 + 0.9 * (1 - count($books['todo']) / $total), 3),
    'stage' => 'sorting',
    'lines' => count($books['lines']),
    'wait' => $books['sorted'] ? 0 : (int) ($books['wait'] ?? 0),
]);
