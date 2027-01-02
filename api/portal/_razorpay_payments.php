<?php
// Razorpay invoice payments on the portal: the order checkout makes, and the checks and recording that process-payment and the webhook share.

require_once __DIR__ . '/portal-helper.php';
require_once __DIR__ . '/_razorpay.php';

/** Razorpay refuses an order for less than one rupee. */
const RAZORPAY_MIN_PAISE = 100;

/** A refusal for the customer, carrying the HTTP status and error code the portal endpoints answer with. */
class RazorpayPortalError extends RuntimeException
{
    public int $httpStatus;
    public string $errorCode;

    public function __construct(int $httpStatus, string $errorCode, string $message)
    {
        parent::__construct($message, $httpStatus);
        $this->httpStatus = $httpStatus;
        $this->errorCode = $errorCode;
    }
}

/** The order's receipt: the invoice number in the characters Razorpay accepts, cut to its 40, with $suffix kept whole on the end. */
function razorpay_order_receipt(string $invoiceId, string $suffix = ''): string
{
    $safe = (string) preg_replace('/[^A-Za-z0-9_\-\/#.]/u', '-', $invoiceId);
    if ($safe === '') {
        $safe = 'invoice';
    }
    $suffix = $suffix === '' ? '' : '-' . $suffix;
    return substr($safe, 0, 40 - strlen($suffix)) . $suffix;
}

/** Creates the Razorpay order for $amountCents on the invoice and returns what Checkout opens with, or throws RazorpayPortalError. */
function razorpay_create_checkout(PDO $pdo, array $invoice, int $amountCents, float $processingFee): array
{
    if (!razorpay_enabled()) {
        throw new RazorpayPortalError(503, 'PROVIDER_UNSUPPORTED', 'Razorpay payments are not available right now. Please choose another way to pay.');
    }
    if (!razorpay_configured()) {
        error_log('Portal Razorpay checkout: the ' . razorpay_mode() . ' mode client id or secret is missing');
        throw new RazorpayPortalError(500, 'PROVIDER_NOT_CONFIGURED', 'Razorpay payments are not available right now. Please choose another way to pay.');
    }

    $company = razorpay_company($pdo, (int) $invoice['company_id']);
    if (!$company || !razorpay_is_connected($company) || empty($company['razorpay_public_token'])) {
        throw new RazorpayPortalError(400, 'RAZORPAY_NOT_CONNECTED', 'Razorpay is not set up for this business.');
    }
    if (strtoupper((string) ($invoice['currency'] ?? '')) !== 'INR') {
        throw new RazorpayPortalError(400, 'CURRENCY_UNSUPPORTED', 'Razorpay can only take payments in Indian rupees (INR).');
    }
    if ($amountCents < RAZORPAY_MIN_PAISE) {
        throw new RazorpayPortalError(400, 'AMOUNT_TOO_SMALL', 'Razorpay payments must be at least ₹1.00.');
    }

    $invoiceId = (string) $invoice['invoice_id'];
    $environment = current_environment();
    $count = $pdo->prepare('SELECT COUNT(*) FROM portal_razorpay_orders WHERE company_id = ? AND invoice_id = ? AND environment = ?');
    $count->execute([(int) $company['id'], $invoiceId, $environment]);
    $earlierOrders = (int) $count->fetchColumn();

    // Razorpay refuses a receipt it has already seen, so each later order on the invoice carries its attempt number.
    $body = [
        'amount' => $amountCents,
        'currency' => 'INR',
        'receipt' => razorpay_order_receipt($invoiceId, $earlierOrders > 0 ? (string) ($earlierOrders + 1) : ''),
        'notes' => [
            'portal_invoice_id' => $invoiceId,
            'portal_company_id' => (string) $company['id'],
            'processing_fee' => number_format($processingFee, 2, '.', ''),
        ],
    ];

    try {
        $order = razorpay_post_order($pdo, $company, $body);
    } catch (RazorpayException $e) {
        error_log("Portal Razorpay order for company {$company['id']} invoice $invoiceId failed: " . $e->getMessage());
        if (in_array($e->razorpayCode, ['NOT_CONNECTED', 'TOKEN_EXPIRED'], true) || $e->httpStatus === 401) {
            throw new RazorpayPortalError(400, 'RAZORPAY_NOT_CONNECTED', 'Razorpay is not set up for this business.');
        }
        throw new RazorpayPortalError(502, 'RAZORPAY_ERROR', 'Razorpay could not start this payment. Please try again.');
    }

    $orderId = (string) ($order['id'] ?? '');
    if (!preg_match('/^order_[A-Za-z0-9]+$/', $orderId)
        || (int) ($order['amount'] ?? 0) !== $amountCents
        || strtoupper((string) ($order['currency'] ?? '')) !== 'INR') {
        error_log("Portal Razorpay order for company {$company['id']} invoice $invoiceId came back unexpected: " . json_encode($order));
        throw new RazorpayPortalError(502, 'RAZORPAY_ERROR', 'Razorpay could not start this payment. Please try again.');
    }

    $pdo->prepare(
        'INSERT INTO portal_razorpay_orders
         (company_id, invoice_id, razorpay_order_id, amount_paise, currency, processing_fee, environment)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    )->execute([(int) $company['id'], $invoiceId, $orderId, $amountCents, 'INR', round($processingFee, 2), $environment]);

    $companyName = trim((string) ($company['company_name'] ?? ''));
    $logo = (string) ($company['company_logo_url'] ?? '');
    return [
        'key' => (string) $company['razorpay_public_token'],
        'order_id' => $orderId,
        'amount' => $amountCents,
        'currency' => 'INR',
        'name' => $companyName !== '' ? $companyName : 'Invoice ' . $invoiceId,
        'description' => 'Invoice ' . $invoiceId,
        'image' => preg_match('#^https?://#i', $logo) ? $logo : null,
    ];
}

/** POST /orders, tried once more with a random suffix when another order already holds the receipt, as a second business on the same Razorpay account with the same invoice number would. */
function razorpay_post_order(PDO $pdo, array $company, array $body): array
{
    try {
        return razorpay_api($pdo, $company, 'POST', '/orders', $body);
    } catch (RazorpayException $e) {
        if ($e->httpStatus !== 400 || stripos($e->getMessage(), 'duplicate') === false) {
            throw $e;
        }
        $body['receipt'] = razorpay_order_receipt((string) $body['notes']['portal_invoice_id'], bin2hex(random_bytes(3)));
        return razorpay_api($pdo, $company, 'POST', '/orders', $body);
    }
}

/** The order checkout made, in this site's environment, and only for that company's invoice when they are given. */
function razorpay_find_order(PDO $pdo, string $orderId, ?int $companyId = null, ?string $invoiceId = null): ?array
{
    $sql = 'SELECT id, company_id, invoice_id, razorpay_order_id, amount_paise, currency, processing_fee, environment
            FROM portal_razorpay_orders WHERE razorpay_order_id = ? AND environment = ?';
    $params = [$orderId, current_environment()];
    if ($companyId !== null) {
        $sql .= ' AND company_id = ?';
        $params[] = $companyId;
    }
    if ($invoiceId !== null) {
        $sql .= ' AND invoice_id = ?';
        $params[] = $invoiceId;
    }
    $stmt = $pdo->prepare($sql . ' LIMIT 1');
    $stmt->execute($params);
    return $stmt->fetch() ?: null;
}

/** Why a Razorpay payment cannot be recorded against the order, or null when it is captured on that order, for its amount, in rupees. */
function razorpay_payment_problem(array $order, array $payment): ?string
{
    if ((string) ($payment['order_id'] ?? '') !== (string) $order['razorpay_order_id']) {
        return 'PAYMENT_MISMATCH';
    }
    if (strtoupper((string) ($payment['currency'] ?? '')) !== 'INR' || strtoupper((string) $order['currency']) !== 'INR') {
        return 'CURRENCY_MISMATCH';
    }
    if (!isset($payment['amount']) || (int) $payment['amount'] !== (int) $order['amount_paise']) {
        return 'AMOUNT_MISMATCH';
    }
    $status = (string) ($payment['status'] ?? '');
    if ($status === 'captured') {
        return null;
    }
    // An authorized payment still settles once Razorpay captures it, and the webhook records it then.
    return in_array($status, ['created', 'authorized'], true) ? 'PAYMENT_PENDING' : 'PAYMENT_NOT_COMPLETED';
}

/** The invoice an order pays, with the details the confirmation email needs. */
function razorpay_portal_invoice(PDO $pdo, int $companyId, string $invoiceId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT pi.id, pi.invoice_id, pi.customer_name, pi.customer_email, pc.company_name
         FROM portal_invoices pi
         JOIN portal_companies pc ON pc.id = pi.company_id
         WHERE pi.company_id = ? AND pi.invoice_id = ? AND pi.environment = ?
         LIMIT 1'
    );
    $stmt->execute([$companyId, $invoiceId, current_environment()]);
    return $stmt->fetch() ?: null;
}

/** Records a captured payment against its order and emails the customer only when this call made the row; returns record_portal_payment's answer. */
function razorpay_record_payment(PDO $pdo, array $order, string $paymentId, ?array $invoice = null, ?callable $sendConfirmation = null): array
{
    $invoice ??= razorpay_portal_invoice($pdo, (int) $order['company_id'], (string) $order['invoice_id']);
    $amount = round((int) $order['amount_paise'] / 100, 2);

    $result = record_portal_payment([
        'company_id' => (int) $order['company_id'],
        'invoice_id' => (string) $order['invoice_id'],
        'customer_name' => $invoice['customer_name'] ?? '',
        'amount' => $amount,
        'processing_fee' => round((float) $order['processing_fee'], 2),
        'currency' => 'INR',
        'payment_method' => 'razorpay',
        'provider_payment_id' => $paymentId,
        'provider_transaction_id' => (string) $order['razorpay_order_id'],
        'reference_number' => generate_reference_number(),
        'status' => 'completed',
        'payment_environment' => current_environment(),
    ]);

    if (!empty($result['success']) && !empty($result['inserted']) && !empty($invoice['customer_email'])) {
        $send = $sendConfirmation ?? 'send_payment_confirmation';
        try {
            $send([
                'customerEmail' => $invoice['customer_email'],
                'customerName' => $invoice['customer_name'] ?? '',
                'companyName' => $invoice['company_name'] ?? '',
                'invoiceId' => (string) $order['invoice_id'],
                'amount' => $amount,
                'currency' => 'INR',
                'referenceNumber' => $result['reference_number'],
                'paymentMethod' => 'razorpay',
                'freePlan' => isset($invoice['id']) ? portal_invoice_free_plan($pdo, (int) $invoice['id']) : null,
            ]);
        } catch (\Throwable $e) {
            error_log("Portal Razorpay confirmation email for $paymentId failed: " . $e->getMessage());
        }
    }

    return $result;
}

/** Checks the payment Checkout reported for the invoice and records it; answers ['status' => 'recorded' or 'pending', ...] or throws RazorpayPortalError. */
function razorpay_confirm_payment(PDO $pdo, array $invoice, string $paymentId, string $orderId, string $signature, int $amountCents, ?callable $sendConfirmation = null): array
{
    if (!razorpay_enabled()) {
        throw new RazorpayPortalError(503, 'PROVIDER_UNSUPPORTED', 'Razorpay payments are not available right now. Please choose another way to pay.');
    }
    if (!preg_match('/^pay_[A-Za-z0-9]+$/', $paymentId) || !preg_match('/^order_[A-Za-z0-9]+$/', $orderId)) {
        throw new RazorpayPortalError(400, 'INVALID_PAYMENT_ID', 'Invalid Razorpay payment details.');
    }

    $companyId = (int) $invoice['company_id'];
    $invoiceId = (string) $invoice['invoice_id'];
    $order = razorpay_find_order($pdo, $orderId, $companyId, $invoiceId);
    if (!$order) {
        error_log("Portal Razorpay payment $paymentId names order $orderId, which is not an order for company $companyId invoice $invoiceId");
        throw new RazorpayPortalError(400, 'PAYMENT_MISMATCH', 'This payment does not belong to this invoice.');
    }
    if (!razorpay_payment_signature_valid((string) $order['razorpay_order_id'], $paymentId, $signature)) {
        error_log("Portal Razorpay payment $paymentId on order $orderId has a signature that does not match");
        throw new RazorpayPortalError(400, 'INVALID_SIGNATURE', 'This payment could not be verified.');
    }
    if (abs($amountCents - (int) $order['amount_paise']) > 1) {
        error_log("Portal Razorpay amount mismatch for invoice $invoiceId (order $orderId)");
        throw new RazorpayPortalError(400, 'AMOUNT_MISMATCH', 'Payment amount mismatch.');
    }

    $amount = round((int) $order['amount_paise'] / 100, 2);
    $recorded = find_recorded_portal_payment($paymentId, $companyId, $invoiceId);
    if ($recorded !== null) {
        return ['status' => 'recorded', 'reference_number' => $recorded['reference_number'], 'amount' => $amount];
    }

    $pending = ['status' => 'pending', 'payment_id' => $paymentId, 'amount' => $amount];
    try {
        $company = razorpay_company($pdo, $companyId) ?? [];
        $payment = razorpay_api($pdo, $company, 'GET', '/payments/' . $paymentId);
    } catch (RazorpayException $e) {
        // The signature proves the customer paid, so they hear it is being confirmed and the webhook records it.
        error_log("Portal Razorpay payment $paymentId could not be fetched: " . $e->getMessage());
        return $pending;
    }

    $problem = razorpay_payment_problem($order, $payment);
    if ($problem === 'PAYMENT_PENDING') {
        return $pending;
    }
    if ($problem === 'PAYMENT_NOT_COMPLETED') {
        throw new RazorpayPortalError(400, 'PAYMENT_NOT_COMPLETED', 'The payment did not go through. Status: ' . ($payment['status'] ?? 'unknown'));
    }
    if ($problem !== null) {
        error_log("Portal Razorpay payment $paymentId does not match order $orderId: $problem");
        throw new RazorpayPortalError(400, $problem === 'AMOUNT_MISMATCH' ? 'AMOUNT_MISMATCH' : 'PAYMENT_MISMATCH', 'This payment does not belong to this invoice.');
    }

    $result = razorpay_record_payment($pdo, $order, $paymentId, $invoice, $sendConfirmation);
    if (empty($result['success'])) {
        error_log("CRITICAL: Portal Razorpay payment $paymentId for invoice $invoiceId was captured but not recorded: " . ($result['message'] ?? $result['error'] ?? 'unknown error'));
        return $pending;
    }

    return ['status' => 'recorded', 'reference_number' => $result['reference_number'], 'amount' => $amount];
}

/** What the webhook does with an event type: record, failed, revoked, refund or ignore. */
function razorpay_webhook_route(string $eventType): string
{
    if (in_array($eventType, ['payment.captured', 'order.paid'], true)) {
        return 'record';
    }
    if ($eventType === 'payment.failed') {
        return 'failed';
    }
    if ($eventType === 'account.app.authorization_revoked') {
        return 'revoked';
    }
    return str_starts_with($eventType, 'refund.') ? 'refund' : 'ignore';
}

/** Handles one verified webhook event and returns the HTTP status to answer with; a 500 makes Razorpay deliver it again. */
function razorpay_webhook_dispatch(PDO $pdo, array $event, ?callable $sendConfirmation = null, ?callable $refundHandler = null): int
{
    switch (razorpay_webhook_route((string) ($event['event'] ?? ''))) {
        case 'record':
            return razorpay_webhook_record($pdo, $event, $sendConfirmation);
        case 'failed':
            razorpay_webhook_log_failure($pdo, $event);
            return 200;
        case 'revoked':
            razorpay_webhook_revoked($pdo, $event);
            return 200;
        case 'refund':
            return razorpay_webhook_refund($pdo, $event, $refundHandler);
        default:
            return 200;
    }
}

/** The order a payment event is about, and its company, when the order is the portal's and the event comes from the account that company is connected to. */
function razorpay_webhook_order(PDO $pdo, array $event, string $orderId): ?array
{
    if ($orderId === '') {
        return null;
    }
    // The application's webhook carries every payment on each connected account, most of them nothing to do with the portal.
    $order = razorpay_find_order($pdo, $orderId);
    if (!$order) {
        return null;
    }
    $company = razorpay_company($pdo, (int) $order['company_id']);
    $accountId = (string) ($event['account_id'] ?? '');
    if (!$company || $accountId === '' || (string) ($company['razorpay_account_id'] ?? '') !== $accountId) {
        error_log("Portal Razorpay webhook: ignored {$event['event']} for order $orderId from account " . ($accountId ?: 'none') . ", which is not the account connected for company {$order['company_id']}");
        return null;
    }
    return ['order' => $order, 'company' => $company];
}

function razorpay_webhook_record(PDO $pdo, array $event, ?callable $sendConfirmation): int
{
    $payment = $event['payload']['payment']['entity'] ?? null;
    if (!is_array($payment) || empty($payment['id'])) {
        return 200;
    }
    $match = razorpay_webhook_order($pdo, $event, (string) ($payment['order_id'] ?? ''));
    if ($match === null) {
        return 200;
    }

    $problem = razorpay_payment_problem($match['order'], $payment);
    if ($problem !== null) {
        error_log("Portal Razorpay webhook: payment {$payment['id']} on order {$match['order']['razorpay_order_id']} not recorded: $problem");
        return 200;
    }

    $result = razorpay_record_payment($pdo, $match['order'], (string) $payment['id'], null, $sendConfirmation);
    if (empty($result['success'])) {
        error_log("Portal Razorpay webhook: payment {$payment['id']} not recorded: " . ($result['message'] ?? $result['error'] ?? 'unknown error'));
        return 500;
    }
    return 200;
}

function razorpay_webhook_log_failure(PDO $pdo, array $event): void
{
    $payment = $event['payload']['payment']['entity'] ?? [];
    $orderId = (string) ($payment['order_id'] ?? '');
    if ($orderId === '' || !razorpay_find_order($pdo, $orderId)) {
        return;
    }
    error_log("Portal Razorpay payment " . ($payment['id'] ?? 'unknown') . " on order $orderId failed: " . ($payment['error_description'] ?? 'no description'));
}

/** Clears every company in this environment connected to the account that revoked Argo Books' access. */
function razorpay_webhook_revoked(PDO $pdo, array $event): void
{
    $accountId = (string) ($event['account_id'] ?? '');
    if ($accountId === '') {
        return;
    }
    foreach (razorpay_companies_by_account($pdo, $accountId) as $company) {
        razorpay_clear_connection($pdo, (int) $company['id'], RAZORPAY_ERROR_DISCONNECTED);
        error_log("Portal Razorpay webhook: account $accountId revoked access, so company {$company['id']} is disconnected");
    }
}

/** Passes a refund event to the refunds handler with the company whose portal payment it refunds. */
function razorpay_webhook_refund(PDO $pdo, array $event, ?callable $refundHandler): int
{
    $orderId = (string) ($event['payload']['payment']['entity']['order_id'] ?? '');
    if ($orderId === '') {
        $paymentId = (string) ($event['payload']['refund']['entity']['payment_id'] ?? '');
        $stmt = $pdo->prepare(
            "SELECT provider_transaction_id FROM portal_payments
             WHERE provider_payment_id = ? AND payment_method = 'razorpay' AND payment_environment = ? AND amount > 0
             LIMIT 1"
        );
        $stmt->execute([$paymentId, current_environment()]);
        $orderId = (string) ($stmt->fetchColumn() ?: '');
    }
    $match = razorpay_webhook_order($pdo, $event, $orderId);
    if ($match === null) {
        return 200;
    }

    if ($refundHandler === null) {
        require_once __DIR__ . '/webhooks/_razorpay_refunds.php';
        $refundHandler = 'razorpay_webhook_refund_event';
    }
    try {
        $refundHandler($pdo, $match['company'], $event);
    } catch (\Throwable $e) {
        error_log("Portal Razorpay webhook: {$event['event']} failed: " . $e->getMessage());
        return 500;
    }
    return 200;
}
