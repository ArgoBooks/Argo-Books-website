<?php
// Lets the owner of paid books change how a line is sorted, alone or with every line worded the same.

require_once __DIR__ . '/_common.php';
require_once __DIR__ . '/../lib/books.php';

cu_api_begin();
$job = cu_api_job($pdo, $_POST['job'] ?? null);
if (!cu_is_paid($job) || $job['status'] !== 'ready') {
    cu_fail(403, 'locked', 'Unlock the books to make changes.');
}

$books = cu_load_books($job);
$changed = cu_edit_line($books, (int) ($_POST['id'] ?? 0), (string) ($_POST['type'] ?? ''), (string) ($_POST['category'] ?? ''), ($_POST['all'] ?? '') === '1');
if ($changed === []) {
    cu_fail(400, 'bad_change', 'That change could not be made.');
}
cu_save_books($pdo, (int) $job['id'], $books, 'ready');

$first = null;
foreach ($books['lines'] as $line) {
    if ($line['id'] === $changed[0]) {
        $first = cu_public_line($line, (string) ($books['currency'] ?? ''));
    }
}
cu_json(200, ['ok' => true, 'changed' => $changed, 'line' => $first, 'summary' => cu_summary($books)]);
