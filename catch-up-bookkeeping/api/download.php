<?php
// Hands over the finished books as a file: the Excel workbook, the CSV, or the workbook the Argo Books app imports.

require_once __DIR__ . '/_common.php';
require_once __DIR__ . '/../lib/export.php';

cu_api_begin('GET');

if (($_GET['sample'] ?? '') === '1') {
    $books = json_decode((string) file_get_contents(__DIR__ . '/../fixtures/sample-books.json'), true);
    $prefix = 'sample-';
} else {
    $job = cu_api_job($pdo, $_GET['job'] ?? null);
    if (!cu_is_paid($job) || $job['status'] !== 'ready') {
        cu_fail(403, 'locked', 'Unlock the books to download them.');
    }
    $books = cu_load_books($job);
    $prefix = '';
}
if (!is_array($books) || empty($books['lines'])) {
    cu_fail(500, 'lost', 'These books could not be opened.');
}

$xlsx = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
[$bytes, $name, $type] = match ($_GET['kind'] ?? 'books') {
    'argo' => [cu_argo_xlsx($books), cu_export_name($books, $prefix . 'argo-books-import') . '.xlsx', $xlsx],
    'csv' => [cu_books_csv($books), cu_export_name($books, $prefix . 'transactions') . '.csv', 'text/csv; charset=utf-8'],
    default => [cu_books_xlsx($books), cu_export_name($books, $prefix . 'books') . '.xlsx', $xlsx],
};

header('Content-Type: ' . $type);
header('Content-Disposition: attachment; filename="' . $name . '"');
header('Content-Length: ' . strlen($bytes));
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
echo $bytes;
