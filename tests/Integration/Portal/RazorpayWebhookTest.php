<?php
declare(strict_types=1);

namespace Tests\Integration\Portal;

use PDO;
use Tests\Helpers\DatabaseTestCase;
use Tests\Helpers\RazorpayTestSupport;

require_once PROJECT_ROOT . '/api/portal/_razorpay_payments.php';

/**
 * Razorpay delivers each event at least once, so a payment the browser or an earlier delivery already
 * recorded must be recorded, and emailed about, exactly once.
 */
final class RazorpayWebhookTest extends DatabaseTestCase
{
    use RazorpayTestSupport;

    private const ACCOUNT_ID = 'acc_BFQ7uQEaa7j2z7';
    private const PAYMENT_ID = 'pay_DESlfW9H8K9uqM';
    private const ORDER_ID = 'order_DESlLckIVRkHWj';

    /** @var list<array> */
    private array $emails = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->useRazorpayTestSettings();
        $this->emails = [];
    }

    protected function tearDown(): void
    {
        $this->restoreRazorpaySettings();
        parent::tearDown();
    }

    private function deliver(array $event, ?callable $refundHandler = null): int
    {
        return razorpay_webhook_dispatch($this->pdo, $event, function (array $params): bool {
            $this->emails[] = $params;
            return true;
        }, $refundHandler);
    }

    /** A company on the documented account with a ₹1.00 invoice and the order the documented payment was made on. */
    private function companyWithOrder(string $accountId = self::ACCOUNT_ID, string $invoiceId = 'INV-RZP-WH'): int
    {
        $companyId = $this->seedRazorpayCompany($accountId);
        $this->seedPortalInvoice($companyId, $invoiceId, 1.00, null, 'INR');
        $this->pdo->prepare('UPDATE portal_invoices SET customer_email = ? WHERE company_id = ? AND invoice_id = ?')
            ->execute(['accounts@cafemocha.example', $companyId, $invoiceId]);
        $this->seedRazorpayOrder($companyId, $invoiceId, self::ORDER_ID, 100);
        return $companyId;
    }

    /** order.paid carries the payment entity as payment.captured does, with the order beside it. */
    private static function orderPaid(): array
    {
        $event = self::razorpayFixture('webhook-payment-captured');
        $order = self::razorpayFixture('order-created');
        $order = array_merge($order, ['id' => self::ORDER_ID, 'amount' => 100, 'amount_due' => 0, 'amount_paid' => 100, 'attempts' => 1, 'status' => 'paid']);
        $event['event'] = 'order.paid';
        $event['contains'] = ['payment', 'order'];
        $event['payload']['order'] = ['entity' => $order];
        return $event;
    }

    public function test_a_captured_payment_is_recorded_once_however_often_it_is_delivered(): void
    {
        $companyId = $this->companyWithOrder();
        $captured = self::razorpayFixture('webhook-payment-captured');

        $this->assertSame(200, $this->deliver($captured));
        $this->assertSame(200, $this->deliver($captured));
        $this->assertSame(200, $this->deliver(self::orderPaid()));

        $rows = $this->razorpayPaymentRows(self::PAYMENT_ID);
        $this->assertCount(1, $rows);
        $this->assertSame($companyId, (int) $rows[0]['company_id']);
        $this->assertSame('INV-RZP-WH', $rows[0]['invoice_id']);
        $this->assertSame('razorpay', $rows[0]['payment_method']);
        $this->assertSame(self::ORDER_ID, $rows[0]['provider_transaction_id']);
        $this->assertSame('INR', $rows[0]['currency']);
        $this->assertSame('sandbox', $rows[0]['payment_environment']);
        $this->assertSame('paid', $this->razorpayInvoice($companyId, 'INV-RZP-WH')['status']);

        $this->assertCount(1, $this->emails);
        $this->assertSame($rows[0]['reference_number'], $this->emails[0]['referenceNumber']);
    }

    public function test_order_paid_alone_records_the_payment(): void
    {
        $this->companyWithOrder();

        $this->assertSame(200, $this->deliver(self::orderPaid()));

        $this->assertCount(1, $this->razorpayPaymentRows(self::PAYMENT_ID));
    }

    public function test_a_payment_the_browser_recorded_first_is_not_recorded_or_emailed_again(): void
    {
        $companyId = $this->companyWithOrder();
        $payment = self::razorpayFixture('webhook-payment-captured')['payload']['payment']['entity'];
        $this->answerRazorpayWith(['status' => 200, 'body' => $payment]);
        $browser = razorpay_confirm_payment(
            $this->pdo,
            $this->razorpayInvoice($companyId, 'INV-RZP-WH'),
            self::PAYMENT_ID,
            self::ORDER_ID,
            hash_hmac('sha256', self::ORDER_ID . '|' . self::PAYMENT_ID, 'test_secret'),
            100,
            function (array $params): bool {
                $this->emails[] = $params;
                return true;
            }
        );

        $this->assertSame(200, $this->deliver(self::razorpayFixture('webhook-payment-captured')));

        $rows = $this->razorpayPaymentRows(self::PAYMENT_ID);
        $this->assertCount(1, $rows);
        $this->assertSame($browser['reference_number'], $rows[0]['reference_number']);
        $this->assertCount(1, $this->emails);
        $this->assertSame(0.00, (float) $this->razorpayInvoice($companyId, 'INV-RZP-WH')['balance_due']);
    }

    public function test_a_payment_from_an_account_the_company_is_not_connected_to_is_ignored(): void
    {
        $this->companyWithOrder('acc_SomeOtherAccount');

        $this->assertSame(200, $this->deliver(self::razorpayFixture('webhook-payment-captured')));

        $this->assertSame([], $this->razorpayPaymentRows(self::PAYMENT_ID));
        $this->assertSame([], $this->emails);
    }

    public function test_a_payment_on_an_order_the_portal_did_not_make_is_ignored(): void
    {
        $this->seedRazorpayCompany(self::ACCOUNT_ID);

        $this->assertSame(200, $this->deliver(self::razorpayFixture('webhook-payment-captured')));

        $this->assertSame([], $this->razorpayPaymentRows(self::PAYMENT_ID));
    }

    public function test_an_order_from_the_other_environment_is_ignored(): void
    {
        $companyId = $this->seedRazorpayCompany(self::ACCOUNT_ID);
        $this->seedPortalInvoice($companyId, 'INV-RZP-LIVE', 1.00, null, 'INR');
        $this->seedRazorpayOrder($companyId, 'INV-RZP-LIVE', self::ORDER_ID, 100, 0.00, 'production');

        $this->assertSame(200, $this->deliver(self::razorpayFixture('webhook-payment-captured')));

        $this->assertSame([], $this->razorpayPaymentRows(self::PAYMENT_ID));
    }

    public function test_a_payment_for_another_amount_is_not_recorded(): void
    {
        $companyId = $this->seedRazorpayCompany(self::ACCOUNT_ID);
        $this->seedPortalInvoice($companyId, 'INV-RZP-MORE', 50.00, null, 'INR');
        $this->seedRazorpayOrder($companyId, 'INV-RZP-MORE', self::ORDER_ID, 5000);

        $this->assertSame(200, $this->deliver(self::razorpayFixture('webhook-payment-captured')));

        $this->assertSame([], $this->razorpayPaymentRows(self::PAYMENT_ID));
    }

    public function test_a_failed_payment_records_nothing(): void
    {
        $companyId = $this->seedRazorpayCompany(self::ACCOUNT_ID);
        $this->seedPortalInvoice($companyId, 'INV-RZP-FAIL', 500.00, null, 'INR');
        $this->seedRazorpayOrder($companyId, 'INV-RZP-FAIL', 'order_DEATVTRRctwEGb', 50000);

        $this->assertSame(200, $this->deliver(self::razorpayFixture('webhook-payment-failed')));

        $this->assertSame([], $this->razorpayPaymentRows('pay_DEAU825sJlCbGa'));
    }

    public function test_a_revoked_authorization_disconnects_every_company_on_that_account(): void
    {
        $first = $this->seedRazorpayCompany('acc_Dhk2qDbmu6FwZH', 'First Co');
        $second = $this->seedRazorpayCompany('acc_Dhk2qDbmu6FwZH', 'Second Co');
        $other = $this->seedRazorpayCompany('acc_SomeOtherAccount', 'Other Co');
        $revoked = self::razorpayFixture('webhook-authorization-revoked');

        $this->assertSame(200, $this->deliver($revoked));
        $this->assertSame(200, $this->deliver($revoked));

        foreach ([$first, $second] as $companyId) {
            $company = razorpay_company($this->pdo, $companyId);
            $this->assertNull($company['razorpay_account_id']);
            $this->assertNull($company['razorpay_access_token']);
            $this->assertSame('disconnected', $company['razorpay_connect_error']);
        }
        $this->assertSame('acc_SomeOtherAccount', razorpay_company($this->pdo, $other)['razorpay_account_id']);
    }

    public function test_a_refund_event_goes_to_the_refunds_handler_with_the_company(): void
    {
        $companyId = $this->seedRazorpayCompany('acc_E7OQJcEANmBHTC');
        $this->seedPortalInvoice($companyId, 'INV-RZP-REF', 5000.00, 0.00, 'INR', 'paid');
        $this->seedRazorpayOrder($companyId, 'INV-RZP-REF', 'order_FPoIeimWki9j8A', 500000);
        $calls = [];

        $status = $this->deliver(self::razorpayFixture('webhook-refund-processed'), function (PDO $pdo, array $company, array $event) use (&$calls): void {
            $calls[] = [(int) $company['id'], $event['event']];
        });

        $this->assertSame(200, $status);
        $this->assertSame([[$companyId, 'refund.processed']], $calls);
    }

    public function test_a_refund_event_from_another_account_is_not_passed_on(): void
    {
        $companyId = $this->seedRazorpayCompany('acc_SomeOtherAccount');
        $this->seedPortalInvoice($companyId, 'INV-RZP-REF', 5000.00, 0.00, 'INR', 'paid');
        $this->seedRazorpayOrder($companyId, 'INV-RZP-REF', 'order_FPoIeimWki9j8A', 500000);
        $calls = 0;

        $status = $this->deliver(self::razorpayFixture('webhook-refund-processed'), function () use (&$calls): void {
            $calls++;
        });

        $this->assertSame(200, $status);
        $this->assertSame(0, $calls);
    }

    public function test_a_refund_the_handler_could_not_settle_is_delivered_again(): void
    {
        $companyId = $this->seedRazorpayCompany('acc_E7OQJcEANmBHTC');
        $this->seedPortalInvoice($companyId, 'INV-RZP-REF', 5000.00, 0.00, 'INR', 'paid');
        $this->seedRazorpayOrder($companyId, 'INV-RZP-REF', 'order_FPoIeimWki9j8A', 500000);

        $status = $this->deliver(self::razorpayFixture('webhook-refund-processed'), function (): void {
            throw new \RuntimeException('refund row not saved');
        });

        $this->assertSame(500, $status);
    }
}
