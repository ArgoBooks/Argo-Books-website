<?php
// Razorpay's webhook for the payment portal: records captured invoice payments, passes refund events on and ends connections a business revoked.

require_once __DIR__ . '/../portal-helper.php';
require_once __DIR__ . '/../_razorpay_payments.php';
require_once __DIR__ . '/_razorpay_refunds.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}

if (razorpay_webhook_secret() === '') {
    error_log('Portal Razorpay webhook: no webhook secret configured for ' . razorpay_mode() . ' mode');
    http_response_code(500);
    echo json_encode(['error' => 'Webhook not configured']);
    exit;
}

$payload = (string) file_get_contents('php://input');
if (!razorpay_webhook_signature_valid($payload, (string) ($_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? ''))) {
    error_log('Portal Razorpay webhook: invalid signature');
    http_response_code(400);
    exit;
}

$event = json_decode($payload, true);
if (!is_array($event)) {
    error_log('Portal Razorpay webhook: invalid payload');
    http_response_code(400);
    exit;
}

$confirmations = [];
try {
    $status = razorpay_webhook_dispatch($pdo, $event, function (array $params) use (&$confirmations): bool {
        $confirmations[] = $params;
        return true;
    });
} catch (\Throwable $e) {
    error_log('Portal Razorpay webhook: ' . ($event['event'] ?? 'unknown event') . ' failed: ' . $e->getMessage());
    $status = 500;
}

http_response_code($status);
header('Content-Type: application/json');
echo json_encode(['received' => $status < 300]);

// Razorpay waits only five seconds for the answer, so the customer's confirmation email goes out after it is sent.
ignore_user_abort(true);
if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
} elseif (function_exists('litespeed_finish_request')) {
    litespeed_finish_request();
}
foreach ($confirmations as $params) {
    send_payment_confirmation($params);
}
