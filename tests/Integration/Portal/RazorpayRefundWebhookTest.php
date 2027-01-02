<?php
declare(strict_types=1);

namespace Tests\Integration\Portal;

use Tests\Helpers\DatabaseTestCase;

require_once PROJECT_ROOT . '/api/portal/webhooks/_razorpay_refunds.php';

/**
 * The refund.* events the Razorpay webhook hands to razorpay_webhook_refund_event(),
 * using the documented payloads: refund rfnd_FS8TWyPrCsa0OB of 50000 paise on
 * payment pay_FPoJKWQQ8lK13n, account acc_E7OQJcEANmBHTC.
 */
final class RazorpayRefundWebhookTest extends DatabaseTestCase
{
    private const ACCOUNT = 'acc_E7OQJcEANmBHTC';
    private const PAYMENT = 'pay_FPoJKWQQ8lK13n';
    private const REFUND = 'rfnd_FS8TWyPrCsa0OB';

    private ?string $savedAppEnv = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedAppEnv = $_ENV['APP_ENV'] ?? null;
        $_ENV['APP_ENV'] = 'sandbox';
    }

    protected function tearDown(): void
    {
        if ($this->savedAppEnv === null) {
            unset($_ENV['APP_ENV']);
        } else {
            $_ENV['APP_ENV'] = $this->savedAppEnv;
        }
        parent::tearDown();
    }

    private function event(string $name): array
    {
        return json_decode((string) file_get_contents(PROJECT_ROOT . '/tests/Fixtures/Razorpay/' . $name), true);
    }

    private function seedCompany(string $account = self::ACCOUNT): array
    {
        $companyId = $this->seedPortalCompany();
        $this->pdo->prepare("UPDATE portal_companies SET razorpay_account_id = ?, razorpay_mode = 'test' WHERE id = ?")
            ->execute([$account, $companyId]);
        return razorpay_company($this->pdo, $companyId);
    }

    private function seedPayment(array $company, float $amount = 5000.00): void
    {
        $this->seedPortalInvoice((int) $company['id'], 'INV-RZP-W1', $amount, balanceDue: 0.00, currency: 'INR', status: 'paid');
        $this->pdo->prepare(
            "INSERT INTO portal_payments
             (company_id, invoice_id, customer_name, amount, processing_fee,
              currency, payment_method, provider_payment_id, provider_transaction_id,
              reference_number, status, payment_environment, created_at)
             VALUES (?, 'INV-RZP-W1', 'Test Customer', ?, 0.00,
                     'INR', 'razorpay', ?, 'order_FPoIeimWki9j8A', ?, 'completed', 'sandbox', NOW())"
        )->execute([$company['id'], $amount, self::PAYMENT, 'PAY-' . date('Ymd') . '-RZW001']);
    }

    private function seedRequest(array $company, ?string $refundId = self::REFUND, string $state = 'processing'): int
    {
        $this->pdo->prepare(
            "INSERT INTO refund_requests
             (company_id, invoice_id, invoice_number, customer_name, provider,
              provider_payment_id, provider_refund_id, amount_cents, currency, state)
             VALUES (?, 'INV-RZP-W1', 'INV-RZP-W1', 'Test Customer', 'razorpay', ?, ?, 50000, 'INR', ?)"
        )->execute([$company['id'], self::PAYMENT, $refundId, $state]);
        return (int) $this->pdo->lastInsertId();
    }

    private function request(int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM refund_requests WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch();
    }

    private function ledgerRows(): array
    {
        $stmt = $this->pdo->prepare("SELECT company_id, amount, status, payment_method, provider_transaction_id FROM portal_payments WHERE provider_payment_id = ?");
        $stmt->execute(['refund_' . self::REFUND]);
        return $stmt->fetchAll();
    }

    private function paymentStatus(): string
    {
        $stmt = $this->pdo->prepare('SELECT status FROM portal_payments WHERE provider_payment_id = ?');
        $stmt->execute([self::PAYMENT]);
        return (string) $stmt->fetchColumn();
    }

    private function auditCount(int $requestId, string $eventType): int
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM refund_audit_log WHERE refund_request_id = ? AND event_type = ? AND actor_type = 'webhook'");
        $stmt->execute([$requestId, $eventType]);
        return (int) $stmt->fetchColumn();
    }

    public function test_refund_processed_completes_the_request_and_records_the_refund(): void
    {
        $company = $this->seedCompany();
        $this->seedPayment($company);
        $requestId = $this->seedRequest($company);

        razorpay_webhook_refund_event($this->pdo, $company, $this->event('refund-webhook-processed.json'));

        $request = $this->request($requestId);
        $this->assertSame('completed', $request['state']);
        $this->assertSame(self::REFUND, $request['provider_refund_id']);
        $this->assertNotNull($request['completed_at']);
        $this->assertSame(1, $this->auditCount($requestId, 'completed'));

        $ledger = $this->ledgerRows();
        $this->assertCount(1, $ledger);
        $this->assertSame(-500.00, (float) $ledger[0]['amount']);
        $this->assertSame('refunded', $ledger[0]['status']);
        $this->assertSame('razorpay', $ledger[0]['payment_method']);
        $this->assertSame(self::PAYMENT, $ledger[0]['provider_transaction_id']);
        $this->assertSame('completed', $this->paymentStatus());
    }

    public function test_a_repeat_delivery_changes_nothing(): void
    {
        $company = $this->seedCompany();
        $this->seedPayment($company);
        $requestId = $this->seedRequest($company);
        $event = $this->event('refund-webhook-processed.json');

        razorpay_webhook_refund_event($this->pdo, $company, $event);
        razorpay_webhook_refund_event($this->pdo, $company, $event);

        $this->assertCount(1, $this->ledgerRows());
        $this->assertSame(1, $this->auditCount($requestId, 'completed'));
        $this->assertSame('completed', $this->request($requestId)['state']);
    }

    public function test_the_receipt_finds_a_request_whose_refund_id_is_not_stored_yet(): void
    {
        $company = $this->seedCompany();
        $this->seedPayment($company);
        $requestId = $this->seedRequest($company, null);
        $event = $this->event('refund-webhook-processed.json');
        $event['payload']['refund']['entity']['receipt'] = 'argo_request_' . $requestId;

        razorpay_webhook_refund_event($this->pdo, $company, $event);

        $request = $this->request($requestId);
        $this->assertSame('completed', $request['state']);
        $this->assertSame(self::REFUND, $request['provider_refund_id']);
    }

    public function test_refund_failed_marks_the_request_failed(): void
    {
        $company = $this->seedCompany();
        $this->seedPayment($company);
        $requestId = $this->seedRequest($company);
        $event = $this->event('refund-webhook-failed.json');

        razorpay_webhook_refund_event($this->pdo, $company, $event);
        razorpay_webhook_refund_event($this->pdo, $company, $event);

        $request = $this->request($requestId);
        $this->assertSame('failed', $request['state']);
        $this->assertSame(RAZORPAY_REFUND_FAILED_AT_RAZORPAY, $request['state_reason']);
        $this->assertNull($request['completed_at']);
        $this->assertSame(1, $this->auditCount($requestId, 'failed'));
        $this->assertSame([], $this->ledgerRows());
        $this->assertSame('completed', $this->paymentStatus());
    }

    public function test_refund_failed_does_not_undo_a_completed_refund(): void
    {
        $company = $this->seedCompany();
        $this->seedPayment($company);
        $requestId = $this->seedRequest($company, self::REFUND, 'completed');

        razorpay_webhook_refund_event($this->pdo, $company, $this->event('refund-webhook-failed.json'));

        $this->assertSame('completed', $this->request($requestId)['state']);
    }

    public function test_refund_created_and_other_events_do_nothing(): void
    {
        $company = $this->seedCompany();
        $this->seedPayment($company);
        $requestId = $this->seedRequest($company);

        razorpay_webhook_refund_event($this->pdo, $company, $this->event('refund-webhook-created.json'));
        razorpay_webhook_refund_event($this->pdo, $company, $this->event('refund-webhook-speed-changed.json'));
        razorpay_webhook_refund_event($this->pdo, $company, ['event' => 'refund.processed']);

        $this->assertSame('processing', $this->request($requestId)['state']);
        $this->assertSame([], $this->ledgerRows());
    }

    public function test_a_refund_made_in_the_razorpay_dashboard_is_still_recorded(): void
    {
        $company = $this->seedCompany();
        $this->seedPayment($company, 500.00);

        razorpay_webhook_refund_event($this->pdo, $company, $this->event('refund-webhook-processed.json'));

        $ledger = $this->ledgerRows();
        $this->assertCount(1, $ledger);
        $this->assertSame(-500.00, (float) $ledger[0]['amount']);
        $this->assertSame('refunded', $this->paymentStatus());
    }

    public function test_another_company_on_the_same_account_touches_nothing(): void
    {
        $owner = $this->seedCompany();
        $this->seedPayment($owner);
        $requestId = $this->seedRequest($owner);
        $other = $this->seedCompany();

        razorpay_webhook_refund_event($this->pdo, $other, $this->event('refund-webhook-processed.json'));

        $this->assertSame('processing', $this->request($requestId)['state']);
        $this->assertSame([], $this->ledgerRows());
    }

    public function test_a_company_from_the_other_environment_or_account_is_ignored(): void
    {
        $company = $this->seedCompany();
        $this->seedPayment($company);
        $requestId = $this->seedRequest($company);
        $event = $this->event('refund-webhook-processed.json');

        razorpay_webhook_refund_event($this->pdo, ['environment' => 'production'] + $company, $event);
        razorpay_webhook_refund_event($this->pdo, $company, ['account_id' => 'acc_SomeoneElse'] + $event);

        $this->assertSame('processing', $this->request($requestId)['state']);
        $this->assertSame([], $this->ledgerRows());
    }
}
