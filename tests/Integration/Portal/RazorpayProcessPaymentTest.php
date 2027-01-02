<?php
declare(strict_types=1);

namespace Tests\Integration\Portal;

use RazorpayPortalError;
use Tests\Helpers\DatabaseTestCase;
use Tests\Helpers\RazorpayTestSupport;

require_once PROJECT_ROOT . '/api/portal/_razorpay_payments.php';

/**
 * process-payment records a Razorpay payment only when Checkout's signature matches the portal's own order
 * for the invoice and Razorpay reports the payment captured on that order, for its amount.
 */
final class RazorpayProcessPaymentTest extends DatabaseTestCase
{
    use RazorpayTestSupport;

    private const PAYMENT_ID = 'pay_DG4ZdRK8ZnXC3k';
    private const ORDER_ID = 'order_GjCr5oKh4AVC51';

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

    private static function signature(string $orderId, string $paymentId): string
    {
        return hash_hmac('sha256', $orderId . '|' . $paymentId, 'test_secret');
    }

    /** A company with a ₹1.00 invoice and the order checkout made for it, matching the documented card payment. */
    private function invoiceWithOrder(string $invoiceId = 'INV-RZP-1', float $processingFee = 0.00): array
    {
        $companyId = $this->seedRazorpayCompany('acc_BFQ7uQEaa7j2z7');
        $this->seedPortalInvoice($companyId, $invoiceId, 1.00 - $processingFee, null, 'INR');
        $this->pdo->prepare('UPDATE portal_invoices SET customer_email = ? WHERE company_id = ? AND invoice_id = ?')
            ->execute(['accounts@cafemocha.example', $companyId, $invoiceId]);
        $this->seedRazorpayOrder($companyId, $invoiceId, self::ORDER_ID, 100, $processingFee);
        return $this->razorpayInvoice($companyId, $invoiceId);
    }

    private function confirm(array $invoice, string $paymentId = self::PAYMENT_ID, string $orderId = self::ORDER_ID, ?string $signature = null, int $amountCents = 100): array
    {
        return razorpay_confirm_payment(
            $this->pdo,
            $invoice,
            $paymentId,
            $orderId,
            $signature ?? self::signature($orderId, $paymentId),
            $amountCents,
            function (array $params): bool {
                $this->emails[] = $params;
                return true;
            }
        );
    }

    private function refusal(callable $call): RazorpayPortalError
    {
        try {
            $call();
        } catch (RazorpayPortalError $e) {
            return $e;
        }
        $this->fail('Expected the payment to be refused');
    }

    public function test_records_a_captured_payment_once_and_emails_the_customer_once(): void
    {
        $invoice = $this->invoiceWithOrder();
        $this->answerRazorpayWith(['status' => 200, 'body' => self::razorpayFixture('payment-card-captured')]);

        $first = $this->confirm($invoice);

        $this->assertSame('recorded', $first['status']);
        $this->assertSame('GET', $this->razorpayRequests[0]['method']);
        $this->assertSame('https://api.razorpay.com/v1/payments/' . self::PAYMENT_ID, $this->razorpayRequests[0]['url']);

        $rows = $this->razorpayPaymentRows(self::PAYMENT_ID);
        $this->assertCount(1, $rows);
        $this->assertSame('razorpay', $rows[0]['payment_method']);
        $this->assertSame(self::ORDER_ID, $rows[0]['provider_transaction_id']);
        $this->assertSame('INR', $rows[0]['currency']);
        $this->assertSame(1.00, (float) $rows[0]['amount']);
        $this->assertSame('sandbox', $rows[0]['payment_environment']);
        $this->assertSame($first['reference_number'], $rows[0]['reference_number']);

        $paid = $this->razorpayInvoice((int) $invoice['company_id'], 'INV-RZP-1');
        $this->assertSame(0.00, (float) $paid['balance_due']);
        $this->assertSame('paid', $paid['status']);

        $this->assertCount(1, $this->emails);
        $this->assertSame('accounts@cafemocha.example', $this->emails[0]['customerEmail']);
        $this->assertSame('razorpay', $this->emails[0]['paymentMethod']);
        $this->assertSame($first['reference_number'], $this->emails[0]['referenceNumber']);

        $second = $this->confirm($invoice);

        $this->assertSame('recorded', $second['status']);
        $this->assertSame($first['reference_number'], $second['reference_number']);
        $this->assertCount(1, $this->razorpayRequests, 'A payment already recorded is not fetched again');
        $this->assertCount(1, $this->razorpayPaymentRows(self::PAYMENT_ID));
        $this->assertCount(1, $this->emails);
    }

    public function test_the_processing_fee_comes_from_the_order(): void
    {
        $invoice = $this->invoiceWithOrder('INV-RZP-FEE', 0.03);
        $this->answerRazorpayWith(['status' => 200, 'body' => self::razorpayFixture('payment-card-captured')]);

        $this->confirm($invoice);

        $rows = $this->razorpayPaymentRows(self::PAYMENT_ID);
        $this->assertSame(0.03, (float) $rows[0]['processing_fee']);
        $this->assertSame(0.00, (float) $this->razorpayInvoice((int) $invoice['company_id'], 'INV-RZP-FEE')['balance_due']);
    }

    public function test_an_authorized_payment_is_left_for_the_webhook(): void
    {
        $companyId = $this->seedRazorpayCompany('acc_BFQ7uQEaa7j2z7');
        $this->seedPortalInvoice($companyId, 'INV-RZP-AUTH', 1.00, null, 'INR');
        $this->seedRazorpayOrder($companyId, 'INV-RZP-AUTH', 'order_DESlLckIVRkHWj', 100);
        $this->answerRazorpayWith(['status' => 200, 'body' => self::razorpayFixture('payment-netbanking-authorized')]);

        $result = $this->confirm($this->razorpayInvoice($companyId, 'INV-RZP-AUTH'), 'pay_DESlfW9H8K9uqM', 'order_DESlLckIVRkHWj');

        $this->assertSame('pending', $result['status']);
        $this->assertSame('pay_DESlfW9H8K9uqM', $result['payment_id']);
        $this->assertSame([], $this->razorpayPaymentRows('pay_DESlfW9H8K9uqM'));
        $this->assertSame([], $this->emails);
    }

    public function test_a_payment_razorpay_cannot_be_asked_about_is_left_for_the_webhook(): void
    {
        $invoice = $this->invoiceWithOrder();
        $this->answerRazorpayWith(['status' => 500, 'body' => ['error' => ['code' => 'SERVER_ERROR', 'description' => 'The server encountered an error.']]]);

        $result = $this->confirm($invoice);

        $this->assertSame('pending', $result['status']);
        $this->assertSame([], $this->razorpayPaymentRows(self::PAYMENT_ID));
    }

    public function test_a_signature_that_does_not_match_the_order_is_refused_before_razorpay_is_asked(): void
    {
        $invoice = $this->invoiceWithOrder();
        $this->answerRazorpayWith();

        $e = $this->refusal(fn () => $this->confirm($invoice, self::PAYMENT_ID, self::ORDER_ID, self::signature('order_SomeOtherOrder', self::PAYMENT_ID)));

        $this->assertSame('INVALID_SIGNATURE', $e->errorCode);
        $this->assertSame([], $this->razorpayRequests);
        $this->assertSame([], $this->razorpayPaymentRows(self::PAYMENT_ID));
    }

    public function test_an_order_made_for_another_invoice_is_refused(): void
    {
        $invoice = $this->invoiceWithOrder();
        $this->seedPortalInvoice((int) $invoice['company_id'], 'INV-RZP-OTHER', 1.00, null, 'INR');
        $this->answerRazorpayWith();

        $e = $this->refusal(fn () => $this->confirm($this->razorpayInvoice((int) $invoice['company_id'], 'INV-RZP-OTHER')));

        $this->assertSame('PAYMENT_MISMATCH', $e->errorCode);
        $this->assertSame([], $this->razorpayRequests);
    }

    public function test_an_order_from_the_other_environment_is_refused(): void
    {
        $companyId = $this->seedRazorpayCompany('acc_BFQ7uQEaa7j2z7');
        $this->seedPortalInvoice($companyId, 'INV-RZP-LIVE', 1.00, null, 'INR');
        $this->seedRazorpayOrder($companyId, 'INV-RZP-LIVE', self::ORDER_ID, 100, 0.00, 'production');
        $this->answerRazorpayWith();

        $e = $this->refusal(fn () => $this->confirm($this->razorpayInvoice($companyId, 'INV-RZP-LIVE')));

        $this->assertSame('PAYMENT_MISMATCH', $e->errorCode);
    }

    public function test_a_payment_captured_on_another_order_is_refused(): void
    {
        $invoice = $this->invoiceWithOrder();
        $payment = self::razorpayFixture('payment-card-captured');
        $payment['order_id'] = 'order_SomeOtherOrder';
        $this->answerRazorpayWith(['status' => 200, 'body' => $payment]);

        $e = $this->refusal(fn () => $this->confirm($invoice));

        $this->assertSame('PAYMENT_MISMATCH', $e->errorCode);
        $this->assertSame([], $this->razorpayPaymentRows(self::PAYMENT_ID));
    }

    public function test_a_payment_for_less_than_the_order_is_refused(): void
    {
        $companyId = $this->seedRazorpayCompany('acc_BFQ7uQEaa7j2z7');
        $this->seedPortalInvoice($companyId, 'INV-RZP-MORE', 50.00, null, 'INR');
        $this->seedRazorpayOrder($companyId, 'INV-RZP-MORE', self::ORDER_ID, 5000);
        $this->answerRazorpayWith(['status' => 200, 'body' => self::razorpayFixture('payment-card-captured')]);

        $e = $this->refusal(fn () => $this->confirm($this->razorpayInvoice($companyId, 'INV-RZP-MORE'), self::PAYMENT_ID, self::ORDER_ID, null, 5000));

        $this->assertSame('AMOUNT_MISMATCH', $e->errorCode);
        $this->assertSame([], $this->razorpayPaymentRows(self::PAYMENT_ID));
    }

    public function test_the_amount_the_browser_sends_must_match_the_order(): void
    {
        $invoice = $this->invoiceWithOrder();
        $this->answerRazorpayWith();

        $e = $this->refusal(fn () => $this->confirm($invoice, self::PAYMENT_ID, self::ORDER_ID, null, 5000));

        $this->assertSame('AMOUNT_MISMATCH', $e->errorCode);
    }

    public function test_a_failed_payment_is_not_recorded(): void
    {
        $companyId = $this->seedRazorpayCompany('acc_BFQ7uQEaa7j2z7');
        $this->seedPortalInvoice($companyId, 'INV-RZP-FAIL', 100.00, null, 'INR');
        $this->seedRazorpayOrder($companyId, 'INV-RZP-FAIL', 'order_FailedCard01', 10000);
        $payment = self::razorpayFixture('payment-card-failed');
        $payment['order_id'] = 'order_FailedCard01';
        $this->answerRazorpayWith(['status' => 200, 'body' => $payment]);

        $e = $this->refusal(fn () => $this->confirm($this->razorpayInvoice($companyId, 'INV-RZP-FAIL'), 'pay_Kb8P4crStfXJea', 'order_FailedCard01', null, 10000));

        $this->assertSame('PAYMENT_NOT_COMPLETED', $e->errorCode);
        $this->assertSame([], $this->razorpayPaymentRows('pay_Kb8P4crStfXJea'));
    }

    public function test_refused_while_razorpay_is_switched_off(): void
    {
        $invoice = $this->invoiceWithOrder();
        $_ENV['RAZORPAY_ENABLED'] = 'false';

        $e = $this->refusal(fn () => $this->confirm($invoice));

        $this->assertSame('PROVIDER_UNSUPPORTED', $e->errorCode);
        $this->assertSame(503, $e->httpStatus);
    }
}
