<?php
// Stripe webhook for the Slow Sunday Games store's own Stripe account: checkout.session.completed, checkout.session.async_payment_succeeded and charge.refunded, for games, the Maximus Bundle, photo pets and photo pet gifts.

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../db_connect.php';
require_once __DIR__ . '/../slowsunday/lib/bundle.php';
require_once __DIR__ . '/../pixeltwin/lib/gifts.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    exit;
}

$secret = slowsunday_stripe_webhook_secret();
if ($secret === '') {
    error_log('slowsunday webhook: no webhook secret for ' . current_environment());
    http_response_code(500);
    exit;
}

try {
    $event = \Stripe\Webhook::constructEvent(
        (string) file_get_contents('php://input'),
        $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '',
        $secret
    );
} catch (\UnexpectedValueException | \Stripe\Exception\SignatureVerificationException $e) {
    error_log('slowsunday webhook: rejected: ' . $e->getMessage());
    http_response_code(400);
    exit;
}

if (!$pdo instanceof PDO) {
    error_log('slowsunday webhook: no database connection');
    http_response_code(503);
    exit;
}

try {
    $object = $event->data->object->toArray();
    switch ($event->type) {
        case 'checkout.session.completed':
        case 'checkout.session.async_payment_succeeded':
            if (isset($object['metadata']['pixeltwin_order'])) {
                // A false answer is a session this store does not recognise or one not paid yet, which a retry would not change.
                if (!pixeltwin_record_stripe_payment($pdo, $object)) {
                    error_log('pixeltwin webhook: session ' . ($object['id'] ?? '?') . ' did not match a payable order');
                }
                break;
            }
            if (isset($object['metadata']['pixeltwin_gift'])) {
                if (pixeltwin_record_gift_payment($pdo, $object) === null) {
                    error_log('pixeltwin webhook: session ' . ($object['id'] ?? '?') . ' did not match a payable gift');
                }
                break;
            }
            $purchaseId = isset($object['metadata']['bundle']) ? slowsunday_record_paid_bundle($pdo, $object) : slowsunday_record_paid_session($pdo, $object);
            if ($purchaseId !== null && slowsunday_receipt_pending($pdo, $purchaseId)) {
                // Stripe retries a failed webhook for days, which is how a receipt that failed to send goes out later.
                error_log('slowsunday webhook: receipt not sent for purchase ' . $purchaseId . ', asking Stripe to retry');
                http_response_code(500);
                exit;
            }
            break;
        case 'charge.refunded':
            // The charge carries the metadata its Checkout Session gave the payment, which names a photo pet order.
            if (isset($object['metadata']['pixeltwin_order'])) {
                pixeltwin_record_stripe_refund($pdo, $object);
                break;
            }
            if (isset($object['metadata']['pixeltwin_gift'])) {
                pixeltwin_record_gift_refund($pdo, $object);
                break;
            }
            slowsunday_record_refund($pdo, $object);
            break;
    }
} catch (\Throwable $e) {
    // Recording is keyed on the session and the payment, so Stripe's retry after this answer cannot count anything twice.
    error_log('slowsunday webhook: ' . $event->type . ' ' . $event->id . ' failed: ' . $e->getMessage());
    http_response_code(500);
    exit;
}

http_response_code(200);
header('Content-Type: application/json');
echo json_encode(['received' => true]);
