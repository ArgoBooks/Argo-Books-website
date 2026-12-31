<?php
// Stripe webhook for the Argo Books Stripe account: Premium checkouts, renewals, plan changes, cancellations and refunds, catch-up bookkeeping payments, and Premium keys bought in bulk.

require_once __DIR__ . '/../premium_stripe.php';
require_once __DIR__ . '/../catch-up-bookkeeping/lib/pay.php';
require_once __DIR__ . '/../partners/lib/key_orders.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    exit;
}

$secret = premium_stripe_webhook_secret();
if ($secret === '') {
    error_log('premium webhook: no webhook secret for ' . current_environment());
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
    error_log('premium webhook: rejected: ' . $e->getMessage());
    http_response_code(400);
    exit;
}

if (!$pdo instanceof PDO) {
    error_log('premium webhook: no database connection');
    http_response_code(503);
    exit;
}

try {
    $object = $event->data->object->toArray();
    switch ($event->type) {
        case 'checkout.session.completed':
        case 'checkout.session.async_payment_succeeded':
            // Catch-up bookkeeping is a one-time payment on the same Stripe account, told apart by the product named in its metadata.
            if (($object['metadata']['argo_product'] ?? '') === 'catchup') {
                cu_fulfil_checkout($pdo, $object, true);
                break;
            }
            if (($object['metadata']['argo_product'] ?? '') === 'premium_keys') {
                key_order_fulfil($pdo, $object);
                break;
            }
            premium_fulfil_checkout($pdo, $object);
            break;
        case 'invoice.paid':
            premium_record_invoice_paid($pdo, $object);
            break;
        case 'customer.subscription.updated':
        case 'customer.subscription.deleted':
            premium_sync_latest_subscription($pdo, $object);
            break;
        case 'charge.refunded':
            if (($object['metadata']['argo_product'] ?? '') === 'catchup') {
                cu_record_refund($pdo, $object);
                break;
            }
            if (($object['metadata']['argo_product'] ?? '') === 'premium_keys') {
                key_order_record_refund($pdo, $object);
                break;
            }
            premium_record_refund($pdo, $object);
            break;
    }
} catch (\Throwable $e) {
    // Every handler is keyed on Stripe's ids, so Stripe's retry after this answer cannot record anything twice.
    error_log('premium webhook: ' . $event->type . ' ' . $event->id . ' failed: ' . $e->getMessage());
    http_response_code(500);
    exit;
}

http_response_code(200);
header('Content-Type: application/json');
echo json_encode(['received' => true]);
