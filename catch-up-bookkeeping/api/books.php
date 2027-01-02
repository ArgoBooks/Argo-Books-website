<?php
// The books as the results page shows them: everything for a paid job or the sample, and only the totals and the first few lines for a preview.

require_once __DIR__ . '/_common.php';
require_once __DIR__ . '/../lib/books.php';
require_once __DIR__ . '/../lib/pay.php';

cu_api_begin('GET');

$sample = ($_GET['sample'] ?? '') === '1';
if ($sample) {
    $books = json_decode((string) file_get_contents(__DIR__ . '/../fixtures/sample-books.json'), true);
    $job = ['status' => 'ready', 'expires_at' => null, 'audience' => 'owner'];
    $paid = true;
} else {
    $job = cu_api_job($pdo, $_GET['job'] ?? null);

    // Stripe sends the buyer back with the id of their payment, which unlocks the books even before Stripe's own notice arrives.
    $sessionId = $_GET['paid'] ?? null;
    if (!cu_is_paid($job) && is_string($sessionId) && preg_match('/^cs_[A-Za-z0-9_]{10,200}\z/', $sessionId)) {
        try {
            $session = premium_stripe('checkout.retrieve', $sessionId);
            if (($session['metadata']['catchup_job'] ?? '') === (string) $job['id'] && cu_fulfil_checkout($pdo, $session)) {
                $job = cu_api_job($pdo, $_GET['job']);
            }
        } catch (PremiumStripeUnavailable $e) {
            error_log('catchup: could not confirm payment for job ' . $job['id'] . ': ' . $e->getMessage());
        }
    }

    if ($job['status'] !== 'ready') {
        $files = array_map('cu_api_file', cu_job_files($pdo, (int) $job['id'], false));
        cu_json(200, ['ok' => true, 'status' => $job['status'], 'paid' => cu_is_paid($job), 'files' => $files, 'business' => cu_job_business($job)]);
    }
    $books = cu_load_books($job);
    $paid = cu_is_paid($job);
}

if (!is_array($books) || empty($books['lines'])) {
    cu_fail(500, 'lost', 'These books could not be opened. Please email contact@argorobots.com and we will sort it out.');
}

$summary = cu_summary($books);
$lines = array_map(fn(array $line) => cu_public_line($line, $summary['currency']), $paid ? $books['lines'] : array_slice($books['lines'], 0, CU_PREVIEW_ROWS));
if (!$paid) {
    // A preview names every category but gives amounts for the top three only, and those amounts never reach the browser.
    foreach ($summary['categories'] as $i => &$category) {
        if ($i >= 3) {
            $category['total'] = null;
            $category['share'] = null;
            $category['count'] = null;
        }
    }
    unset($category);
    $summary['payees'] = [];
}

cu_json(200, [
    'ok' => true,
    'status' => 'ready',
    'paid' => $paid,
    'sample' => $sample,
    'refunded' => !$sample && $job['refunded_at'] !== null,
    'audience' => $job['audience'],
    'price' => cu_price_label(),
    'expires' => $job['expires_at'],
    'summary' => $summary,
    'lines' => $lines,
    'files' => $books['files'],
    'business' => $sample ? '' : cu_job_business($job),
    'types' => cu_type_labels(),
    'expense_categories' => pa_expense_categories(),
    'income_categories' => CU_INCOME_CATEGORIES,
]);
