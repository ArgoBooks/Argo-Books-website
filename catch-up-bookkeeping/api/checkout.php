<?php
// Sends the visitor to Stripe to pay for their finished books.

require_once __DIR__ . '/_common.php';
require_once __DIR__ . '/../lib/pay.php';

$ip = cu_api_begin();
$job = cu_api_job($pdo, $_POST['job'] ?? null);

if (cu_is_paid($job)) {
    cu_json(200, ['ok' => true, 'url' => cu_books_url($_POST['job'])]);
}
// A refunded purchase is settled by hand, so the same books are never charged for a second time here.
if ($job['refunded_at'] !== null) {
    cu_fail(409, 'refunded', 'This purchase was refunded, so these books cannot be bought again here. Please email contact@argorobots.com and we will sort it out.');
}
if ($job['status'] !== 'ready') {
    cu_fail(400, 'not_ready', 'These books are not finished building yet.');
}
if (!cu_is_local($ip) && rate_limit_hit('catchup_checkout', $ip)) {
    cu_fail(429, 'too_many', 'Too many tries. Please wait a few minutes and try again.');
}

try {
    cu_json(200, ['ok' => true, 'url' => cu_start_checkout($pdo, $job, $_POST['job'])]);
} catch (PremiumStripeUnavailable $e) {
    cu_fail(503, 'unavailable', 'The payment page could not be opened. Please try again in a minute.');
}
