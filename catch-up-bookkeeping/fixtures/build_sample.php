<?php
// Rebuilds fixtures/sample-books.json, the made-up books behind "See a sample". Run it by hand after changing the steps: php build_sample.php

if (php_sapi_name() !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../lib/jobs.php';
require_once __DIR__ . '/../lib/read.php';
require_once __DIR__ . '/../lib/books.php';
require_once __DIR__ . '/../lib/fake_ai.php';

cu_ai_fake('cu_fake_ai_answer');

$names = [];
for ($month = 1; $month <= 12; $month++) {
    $names[] = sprintf('checking-2026-%02d.pdf', $month);
    $names[] = sprintf('visa-2026-%02d.pdf', $month);
    $names[] = sprintf('receipt-uline-2026-%02d.jpg', $month);
}
array_push($names, 'receipt-roaster-2026-03.jpg', 'receipt-staples-2026-05.jpg', 'receipt-market-2026-06.jpg', 'receipt-market-2026-07.jpg');

$files = [];
foreach ($names as $name) {
    $doc = ['fake' => true, 'name' => $name, 'mime' => str_ends_with($name, '.pdf') ? 'application/pdf' : 'image/jpeg'];
    $result = cu_finish_result(cu_document_result(cu_ai_ask($doc, cu_document_prompt()), $doc), $name);
    $files[] = ['name' => $name, 'kind' => $result['kind'], 'status' => $result['status'], 'detail' => $result];
}

$books = cu_merge_files($files, 'A small coffee roaster that sells online, at farmers markets and to a few cafes.');
while (!$books['sorted']) {
    $books = cu_sort_step($books);
}

file_put_contents(__DIR__ . '/sample-books.json', json_encode($books, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
$summary = cu_summary($books);
fwrite(STDERR, sprintf("%d lines, income %.2f, expenses %.2f, profit %.2f\n", count($books['lines']), $summary['income'], $summary['expenses'], $summary['profit']));
fwrite(STDERR, json_encode($summary['counts']) . "\n" . json_encode($summary['other']) . "\n");
foreach ($summary['categories'] as $c) {
    fwrite(STDERR, sprintf("  %-26s %10.2f  %3d\n", $c['name'], $c['total'], $c['count']));
}
