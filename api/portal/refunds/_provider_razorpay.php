<?php
declare(strict_types=1);

// Razorpay refunds come out of the business's own Razorpay account through its partner OAuth token; the desktop sends the pay_... id as provider_payment_id.

require_once __DIR__ . '/../_razorpay.php';
require_once __DIR__ . '/../_provider_amounts.php';
require_once __DIR__ . '/../_audit.php';
require_once __DIR__ . '/../_refund_helpers.php';

/** Razorpay makes normal refunds only on payments younger than this. */
const RAZORPAY_REFUND_MAX_AGE = '-6 months';

/** Razorpay refuses refunds smaller than one rupee. */
const RAZORPAY_REFUND_MIN_PAISE = 100;

// These messages reach the owner through refund_requests.state_reason, which holds 100 characters.
const RAZORPAY_REFUND_NOT_CONNECTED = 'Razorpay is no longer connected. Connect it again in Settings, then retry the refund.';
const RAZORPAY_REFUND_TOKEN_EXPIRED = 'Your Razorpay connection has run out. Connect it again in Settings, then retry the refund.';
const RAZORPAY_REFUND_UNREACHABLE = 'Razorpay could not be reached. Try the refund again in a few minutes.';
const RAZORPAY_REFUND_SWITCHED_OFF = 'Razorpay refunds are not available yet.';
const RAZORPAY_REFUND_FAILED_AT_RAZORPAY = 'Razorpay could not complete this refund. Check the payment in your Razorpay dashboard.';

function refund_razorpay_valid_payment_id(string $paymentId): bool
{
    return (bool) preg_match('/^pay_[A-Za-z0-9]+$/', $paymentId);
}

/** What is still refundable on a payment Razorpay returned, in hundredths as this site keeps amounts. */
function refund_razorpay_refundable_cents(array $payment): int
{
    $currency = strtoupper((string) ($payment['currency'] ?? 'INR'));
    $left = (int) ($payment['amount'] ?? 0) - (int) ($payment['amount_refunded'] ?? 0);
    return max(0, provider_amount_to_hundredths($left, $currency));
}

/** The plain message for a failed call to Razorpay, short enough for state_reason. */
function refund_razorpay_failure_message(Throwable $e): string
{
    if (!$e instanceof RazorpayException) {
        return RAZORPAY_REFUND_UNREACHABLE;
    }
    if ($e->razorpayCode === 'NOT_CONNECTED') {
        return RAZORPAY_REFUND_NOT_CONNECTED;
    }
    if ($e->razorpayCode === 'TOKEN_EXPIRED' || $e->httpStatus === 401) {
        return RAZORPAY_REFUND_TOKEN_EXPIRED;
    }
    $error = is_array($e->body['error'] ?? null) ? $e->body['error'] : [];
    $description = trim((string) ($error['description'] ?? ''));
    if ($e->httpStatus >= 400 && $e->httpStatus < 500 && $description !== '') {
        return mb_substr('Razorpay refused the refund: ' . $description, 0, 100);
    }
    return RAZORPAY_REFUND_UNREACHABLE;
}

/** The response for a company that cannot refund through Razorpay at all, or null when it can. */
function refund_razorpay_connection_problem(array $company): ?array
{
    if (!razorpay_enabled()) {
        return ['status' => 503, 'body' => ['success' => false, 'error' => 'PROVIDER_UNSUPPORTED', 'message' => RAZORPAY_REFUND_SWITCHED_OFF]];
    }
    if (!razorpay_is_connected($company) || empty($company['razorpay_access_token'])) {
        return ['status' => 409, 'body' => ['success' => false, 'error' => 'PROVIDER_NOT_CONNECTED', 'message' => RAZORPAY_REFUND_NOT_CONNECTED]];
    }
    return null;
}

/** The response for a payment lookup that Razorpay did not answer with the payment. */
function refund_razorpay_lookup_problem(Throwable $e): array
{
    $message = refund_razorpay_failure_message($e);
    if ($message === RAZORPAY_REFUND_NOT_CONNECTED || $message === RAZORPAY_REFUND_TOKEN_EXPIRED) {
        return ['status' => 409, 'body' => ['success' => false, 'error' => 'PROVIDER_NOT_CONNECTED', 'message' => $message]];
    }
    $status = $e instanceof RazorpayException ? $e->httpStatus : 0;
    if ($status === 400 || $status === 404) {
        return ['status' => 404, 'body' => [
            'success' => false,
            'error' => 'PROVIDER_PAYMENT_NOT_FOUND',
            'message' => 'Razorpay could not find this payment in the connected account.',
        ]];
    }
    return ['status' => 502, 'body' => ['success' => false, 'error' => 'PROVIDER_LOOKUP_FAILED', 'message' => $message]];
}

/** Why a payment Razorpay returned cannot take this refund, as the response to send, or null when it can. */
function refund_razorpay_payment_problem(array $payment, int $requestedCents, string $currency, ?int $now = null): ?array
{
    $fail = static fn (int $status, string $error, string $message, array $extra = []): array =>
        ['status' => $status, 'body' => ['success' => false, 'error' => $error, 'message' => $message] + $extra];

    $status = (string) ($payment['status'] ?? '');
    if ($status === 'refunded') {
        return $fail(409, 'ALREADY_FULLY_REFUNDED', 'This payment has already been refunded in full.');
    }
    if ($status !== 'captured') {
        return $fail(409, 'NOT_REFUNDABLE', "Razorpay can only refund a captured payment, and this one is $status.");
    }
    if (strtoupper((string) ($payment['currency'] ?? '')) !== 'INR') {
        return $fail(409, 'CURRENCY_NOT_SUPPORTED', 'Razorpay refunds are only for payments in Indian rupees.');
    }
    if (strtoupper($currency) !== 'INR') {
        return $fail(400, 'CURRENCY_MISMATCH', 'This refund must be in Indian rupees, the currency of the payment.');
    }
    $createdAt = (int) ($payment['created_at'] ?? 0);
    if ($createdAt > 0 && $createdAt < strtotime(RAZORPAY_REFUND_MAX_AGE, $now ?? time())) {
        return $fail(409, 'CHARGE_TOO_OLD', 'This payment is more than six months old, so Razorpay cannot refund it.');
    }
    $refundable = refund_razorpay_refundable_cents($payment);
    if ($requestedCents > $refundable) {
        return $fail(422, 'AMOUNT_EXCEEDS_REFUNDABLE', 'The refund is more than is left to refund on this payment.', ['refundable_cents' => $refundable]);
    }
    if ($requestedCents < RAZORPAY_REFUND_MIN_PAISE) {
        return $fail(422, 'AMOUNT_TOO_SMALL', 'Razorpay refunds must be at least ₹1.00.');
    }
    return null;
}

function refund_razorpay_respond(array $problem): never
{
    http_response_code($problem['status']);
    echo json_encode($problem['body']);
    exit;
}

/** Fetches the payment and checks it can take the refund, echoing JSON and exiting when not; returns what is still refundable in hundredths. */
function refund_razorpay_preflight(array $company, string $payment_id, int $requested_cents, string $currency = 'INR'): int
{
    global $pdo;

    $problem = refund_razorpay_connection_problem($company);
    if ($problem !== null) {
        refund_razorpay_respond($problem);
    }
    if (!refund_razorpay_valid_payment_id($payment_id)) {
        refund_razorpay_respond(['status' => 400, 'body' => [
            'success' => false,
            'error' => 'INVALID_PAYMENT_ID',
            'message' => 'This payment has no Razorpay payment id, so it cannot be refunded through Razorpay.',
        ]]);
    }

    try {
        $payment = razorpay_api($pdo, $company, 'GET', '/payments/' . $payment_id);
    } catch (Throwable $e) {
        error_log("Razorpay refund preflight for $payment_id: " . $e->getMessage());
        refund_razorpay_respond(refund_razorpay_lookup_problem($e));
    }

    $problem = refund_razorpay_payment_problem($payment, $requested_cents, $currency);
    if ($problem !== null) {
        refund_razorpay_respond($problem);
    }
    return refund_razorpay_refundable_cents($payment);
}

/** Makes a normal-speed refund and returns Razorpay's refund entity, throwing a RuntimeException with a plain message for the owner when it cannot. */
function refund_razorpay_issue(array $company, array $request): array
{
    global $pdo;

    $problem = refund_razorpay_connection_problem($company);
    if ($problem !== null) {
        throw new RuntimeException($problem['body']['message']);
    }
    if (strtoupper((string) $request['currency']) !== 'INR') {
        throw new RuntimeException('Razorpay refunds are only for payments in Indian rupees.');
    }
    $paymentId = (string) $request['provider_payment_id'];
    if (!refund_razorpay_valid_payment_id($paymentId)) {
        throw new RuntimeException('This payment has no Razorpay payment id, so it cannot be refunded through Razorpay.');
    }

    // Razorpay rejects a second refund with the same receipt on a payment, so a retried request can never refund twice.
    $receipt = substr('argo_request_' . (string) $request['id'], 0, 40);
    $body = [
        'amount' => provider_amount_from_hundredths((int) $request['amount_cents'], 'INR'),
        'speed' => 'normal',
        'receipt' => $receipt,
        'notes' => [
            'argo_request_id' => (string) $request['id'],
            'argo_invoice_number' => mb_substr((string) ($request['invoice_number'] ?? ''), 0, 100),
        ],
    ];

    try {
        return razorpay_api($pdo, $company, 'POST', '/payments/' . $paymentId . '/refund', $body);
    } catch (Throwable $e) {
        error_log('Razorpay refund for request ' . $request['id'] . ': ' . $e->getMessage());
        throw new RuntimeException(refund_razorpay_failure_message($e), 0, $e);
    }
}

/** Marks an in-flight request failed because Razorpay could not refund it; returns true when the state moved. */
function refund_razorpay_mark_failed(PDO $pdo, array $req, string $refundId, string $actor, array $details): bool
{
    $upd = $pdo->prepare(
        "UPDATE refund_requests
         SET state = 'failed', state_reason = ?, provider_refund_id = COALESCE(provider_refund_id, ?),
             cancel_token = NULL, updated_at = NOW()
         WHERE id = ? AND state IN ('processing','cooling_off')"
    );
    $upd->execute([RAZORPAY_REFUND_FAILED_AT_RAZORPAY, $refundId, $req['id']]);
    if ($upd->rowCount() === 0) {
        return false;
    }
    audit_log($pdo, (int) $req['company_id'], 'failed', $actor, null, (int) $req['id'], null, $details + [
        'provider_status' => 'failed',
        'provider_refund_id' => $refundId,
    ]);
    return true;
}

/** Asks Razorpay where a refund stuck in processing stands and settles the request if it has finished; returns true when the request moved. */
function refund_razorpay_reconcile(PDO $pdo, array $req, array $company): bool
{
    $refundId = (string) ($req['provider_refund_id'] ?? '');
    $paymentId = (string) $req['provider_payment_id'];
    if (!preg_match('/^rfnd_[A-Za-z0-9]+$/', $refundId) || !refund_razorpay_valid_payment_id($paymentId)) {
        return false;
    }

    $refund = razorpay_api($pdo, $company, 'GET', '/payments/' . $paymentId . '/refunds/' . $refundId);
    $outcome = refund_classify_provider_status('razorpay', isset($refund['status']) ? (string) $refund['status'] : null);
    if ($outcome === 'completed') {
        return refund_complete_from_stale_cron($pdo, $req, $company, $refundId);
    }
    if ($outcome === 'failed') {
        return refund_razorpay_mark_failed($pdo, $req, $refundId, 'system', ['reconciled_via_stale_cron' => true]);
    }
    return false;
}
