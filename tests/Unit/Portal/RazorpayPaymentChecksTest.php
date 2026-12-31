<?php
declare(strict_types=1);

namespace Tests\Unit\Portal;

use PDO;
use PHPUnit\Framework\TestCase;
use Tests\Helpers\RazorpayTestSupport;

require_once PROJECT_ROOT . '/api/portal/_razorpay_payments.php';

final class RazorpayPaymentChecksTest extends TestCase
{
    use RazorpayTestSupport;

    protected function setUp(): void
    {
        $this->useRazorpayTestSettings();
    }

    protected function tearDown(): void
    {
        $this->restoreRazorpaySettings();
    }

    private static function orderRow(array $overrides = []): array
    {
        return $overrides + [
            'id' => 1,
            'company_id' => 7,
            'invoice_id' => 'INV/26-27/0438',
            'razorpay_order_id' => 'order_GjCr5oKh4AVC51',
            'amount_paise' => 100,
            'currency' => 'INR',
            'processing_fee' => '0.00',
            'environment' => 'sandbox',
        ];
    }

    public function test_receipt_is_the_invoice_number(): void
    {
        $this->assertSame('INV/26-27/0438', razorpay_order_receipt('INV/26-27/0438'));
        $this->assertSame('INV/26-27/0438-2', razorpay_order_receipt('INV/26-27/0438', '2'));
    }

    public function test_receipt_keeps_to_the_characters_and_length_razorpay_accepts(): void
    {
        $this->assertSame('Facture-n-12', razorpay_order_receipt('Facture n°12'));
        $this->assertSame('invoice', razorpay_order_receipt(''));

        $long = str_repeat('A', 60);
        $this->assertSame(str_repeat('A', 40), razorpay_order_receipt($long));
        $withSuffix = razorpay_order_receipt($long, '12');
        $this->assertSame(40, strlen($withSuffix));
        $this->assertStringEndsWith('-12', $withSuffix);
    }

    public function test_a_captured_payment_on_the_order_for_its_amount_can_be_recorded(): void
    {
        $this->assertNull(razorpay_payment_problem(self::orderRow(), self::razorpayFixture('payment-card-captured')));
    }

    public function test_a_payment_on_another_order_is_refused(): void
    {
        $payment = self::razorpayFixture('payment-card-captured');
        $this->assertSame('PAYMENT_MISMATCH', razorpay_payment_problem(self::orderRow(['razorpay_order_id' => 'order_SomeoneElse1']), $payment));

        $payment['order_id'] = null;
        $this->assertSame('PAYMENT_MISMATCH', razorpay_payment_problem(self::orderRow(), $payment));
    }

    public function test_a_payment_for_a_different_amount_or_currency_is_refused(): void
    {
        $payment = self::razorpayFixture('payment-card-captured');
        $this->assertSame('AMOUNT_MISMATCH', razorpay_payment_problem(self::orderRow(['amount_paise' => 5000]), $payment));

        $payment['currency'] = 'USD';
        $this->assertSame('CURRENCY_MISMATCH', razorpay_payment_problem(self::orderRow(), $payment));
    }

    public function test_an_authorized_payment_is_still_being_confirmed(): void
    {
        $payment = self::razorpayFixture('payment-netbanking-authorized');
        $order = self::orderRow(['razorpay_order_id' => 'order_DESlLckIVRkHWj']);

        $this->assertSame('PAYMENT_PENDING', razorpay_payment_problem($order, $payment));
    }

    public function test_a_failed_payment_is_not_completed(): void
    {
        $payment = self::razorpayFixture('payment-card-failed');
        $payment['order_id'] = 'order_GjCr5oKh4AVC51';

        $this->assertSame('PAYMENT_NOT_COMPLETED', razorpay_payment_problem(self::orderRow(['amount_paise' => 10000]), $payment));
    }

    public function test_events_are_routed_by_type(): void
    {
        $this->assertSame('record', razorpay_webhook_route('payment.captured'));
        $this->assertSame('record', razorpay_webhook_route('order.paid'));
        $this->assertSame('failed', razorpay_webhook_route('payment.failed'));
        $this->assertSame('revoked', razorpay_webhook_route('account.app.authorization_revoked'));
        $this->assertSame('refund', razorpay_webhook_route('refund.created'));
        $this->assertSame('refund', razorpay_webhook_route('refund.processed'));
        $this->assertSame('refund', razorpay_webhook_route('refund.failed'));
        $this->assertSame('refund', razorpay_webhook_route('refund.speed_changed'));
        $this->assertSame('ignore', razorpay_webhook_route('payment.authorized'));
        $this->assertSame('ignore', razorpay_webhook_route('payment.downtime.started'));
        $this->assertSame('ignore', razorpay_webhook_route(''));
    }

    public function test_events_the_portal_does_not_use_are_answered_without_touching_the_database(): void
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->expects($this->never())->method('prepare');

        $authorized = self::razorpayFixture('webhook-payment-captured');
        $authorized['event'] = 'payment.authorized';
        $this->assertSame(200, razorpay_webhook_dispatch($pdo, $authorized));
        $this->assertSame(200, razorpay_webhook_dispatch($pdo, ['event' => 'payment.downtime.started', 'account_id' => 'acc_CWX291oykl9aZA']));
        $this->assertSame(200, razorpay_webhook_dispatch($pdo, ['event' => 'payment.captured', 'payload' => []]));
        $this->assertSame(200, razorpay_webhook_dispatch($pdo, ['event' => 'account.app.authorization_revoked', 'contains' => []]));
    }
}
