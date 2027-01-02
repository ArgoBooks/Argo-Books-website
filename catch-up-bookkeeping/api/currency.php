<?php
// Sets the currency of books whose files print none, which the owner picks on the books page.

require_once __DIR__ . '/_common.php';
require_once __DIR__ . '/../lib/books.php';
require_once __DIR__ . '/../../shared/currencies.php';

cu_api_begin();
$job = cu_api_job($pdo, $_POST['job'] ?? null);
$currency = strtoupper(trim((string) ($_POST['currency'] ?? '')));
if (!isset(argo_currencies_all()[$currency])) {
    cu_fail(400, 'bad_currency', 'That currency could not be used. Please pick another.');
}

$reply = cu_with_books_lock($pdo, (int) $job['id'], 10, function (array $job) use ($pdo, $currency): array {
    if ($job['status'] !== 'ready') {
        return [400, cu_error('not_ready', 'These books are not finished building yet.')];
    }
    $books = cu_load_books($job);
    if ($books === []) {
        return [500, cu_error('lost', 'These books could not be opened. Please email contact@argorobots.com and we will sort it out.')];
    }
    if (($books['currency_source'] ?? '') === 'found') {
        return [400, cu_error('currency_printed', 'These books are in the currency printed on your statements.')];
    }

    // The pick is kept on the job as well as in the books, so a rebuild after adding files keeps it.
    $pdo->prepare('UPDATE catchup_jobs SET chosen_currency = ? WHERE id = ? AND environment = ?')->execute([$currency, $job['id'], current_environment()]);
    $books['currency'] = $currency;
    $books['currency_source'] = 'chosen';
    cu_save_books($pdo, (int) $job['id'], $books, 'ready', 'ready');
    return [200, ['ok' => true, 'currency' => $currency]];
});
if ($reply === null) {
    cu_fail(503, 'busy', 'Your books are still saving another change. Please pick the currency again in a moment.');
}
cu_json($reply[0], $reply[1]);
