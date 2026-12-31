<?php
// Razorpay refund events for the portal, called from webhooks/razorpay.php once the signature and the company are known.

require_once __DIR__ . '/../_razorpay.php';
require_once __DIR__ . '/../portal-helper.php';
require_once __DIR__ . '/../_audit.php';
require_once __DIR__ . '/../_refund_helpers.php';
require_once __DIR__ . '/../refunds/_provider_razorpay.php';

/** Settles the portal refund that a refund.processed or refund.failed event reports; a throw means the webhook should answer 500 so Razorpay sends it again. */
function razorpay_webhook_refund_event(PDO $pdo, array $company, array $event): void
{
    $type = (string) ($event['event'] ?? '');
    if ($type !== 'refund.processed' && $type !== 'refund.failed') {
        return;
    }
    if (($company['environment'] ?? null) !== current_environment() || empty($company['id'])) {
        return;
    }
    if (!empty($event['account_id']) && $event['account_id'] !== ($company['razorpay_account_id'] ?? null)) {
        return;
    }

    $refund = $event['payload']['refund']['entity'] ?? null;
    if (!is_array($refund)) {
        return;
    }
    $refundId = (string) ($refund['id'] ?? '');
    $paymentId = (string) ($refund['payment_id'] ?? '');
    if ($refundId === '' || $paymentId === '') {
        return;
    }

    $request = razorpay_refund_request_for_event($pdo, (int) $company['id'], $paymentId, $refund);

    if ($type === 'refund.failed') {
        if ($request) {
            refund_razorpay_mark_failed($pdo, $request, $refundId, 'webhook', ['reconciled_via_webhook' => true]);
        }
        return;
    }

    razorpay_webhook_record_refund($pdo, $company, $request, $refund);
    if (!$request) {
        return;
    }

    // Only the UPDATE that actually flips the state notifies, so a race with the synchronous path cannot send two completion emails.
    $upd = $pdo->prepare(
        "UPDATE refund_requests
         SET state = 'completed', provider_refund_id = ?, completed_at = NOW(), cancel_token = NULL, updated_at = NOW()
         WHERE id = ? AND state IN ('processing','cooling_off')"
    );
    $upd->execute([$refundId, $request['id']]);
    if ($upd->rowCount() === 0) {
        return;
    }
    audit_log($pdo, (int) $request['company_id'], 'completed', 'webhook', null, (int) $request['id'], null, [
        'provider_refund_id' => $refundId,
        'reconciled_via_webhook' => true,
    ]);
    $request['state'] = 'completed';
    $request['provider_refund_id'] = $refundId;
    try {
        refund_notify_completion($pdo, $request);
    } catch (\Throwable $e) {
        error_log('refund_notify_completion threw after Razorpay refund ' . $refundId . ': ' . $e->getMessage());
    }
}

/** The company's refund request a Razorpay refund belongs to, by the refund id stored when it was issued or else by the receipt sent with it. */
function razorpay_refund_request_for_event(PDO $pdo, int $companyId, string $paymentId, array $refund): ?array
{
    $stmt = $pdo->prepare(
        "SELECT * FROM refund_requests
         WHERE company_id = ? AND provider = 'razorpay' AND provider_payment_id = ? AND provider_refund_id = ?
         LIMIT 1"
    );
    $stmt->execute([$companyId, $paymentId, (string) $refund['id']]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row) {
        return $row;
    }

    // The event can arrive before the refund call returns and stores the refund id, and the receipt still names the request.
    if (!preg_match('/^argo_request_(\d+)$/', (string) ($refund['receipt'] ?? ''), $m)) {
        return null;
    }
    $stmt = $pdo->prepare(
        "SELECT * FROM refund_requests
         WHERE id = ? AND company_id = ? AND provider = 'razorpay' AND provider_payment_id = ? AND provider_refund_id IS NULL
         LIMIT 1"
    );
    $stmt->execute([(int) $m[1], $companyId, $paymentId]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Writes the negative portal payment for a processed refund, from the request when Argo Books made it and from the original payment when it was made in Razorpay's dashboard. */
function razorpay_webhook_record_refund(PDO $pdo, array $company, ?array $request, array $refund): void
{
    $refundId = (string) $refund['id'];
    $paymentId = (string) $refund['payment_id'];

    $ledgerRequest = $request;
    if (!$ledgerRequest) {
        $stmt = $pdo->prepare(
            "SELECT * FROM portal_payments
             WHERE company_id = ? AND provider_payment_id = ? AND payment_method = 'razorpay' AND amount > 0
             LIMIT 1"
        );
        $stmt->execute([(int) $company['id'], $paymentId]);
        $original = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$original) {
            error_log("Razorpay webhook: refund $refundId is for payment $paymentId, which is not a portal payment of company {$company['id']}");
            return;
        }
        $amountCents = provider_amount_to_hundredths((int) ($refund['amount'] ?? 0), (string) ($refund['currency'] ?? $original['currency']));
        if ($amountCents <= 0) {
            return;
        }
        $ledgerRequest = [
            'company_id' => (int) $company['id'],
            'invoice_id' => $original['invoice_id'],
            'customer_name' => $original['customer_name'],
            'amount_cents' => $amountCents,
            'currency' => $original['currency'],
            'provider' => 'razorpay',
            'provider_payment_id' => $paymentId,
        ];
    }

    // The refund row and the original payment's refunded status are saved together, because a redelivery finds the row and would skip the status.
    $ownTransaction = !$pdo->inTransaction();
    if ($ownTransaction) {
        $pdo->beginTransaction();
    }
    try {
        refund_record_ledger($pdo, $ledgerRequest, $refundId, $company);
        $check = $pdo->prepare('SELECT 1 FROM portal_payments WHERE provider_payment_id = ? LIMIT 1');
        $check->execute(['refund_' . $refundId]);
        if ($check->fetchColumn() === false) {
            throw new RuntimeException("Razorpay refund $refundId was not recorded");
        }
        if ($ownTransaction) {
            $pdo->commit();
        }
    } catch (\Throwable $e) {
        if ($ownTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
