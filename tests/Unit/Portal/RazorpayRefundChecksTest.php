<?php
declare(strict_types=1);

namespace Tests\Unit\Portal;

use PHPUnit\Framework\TestCase;
use RazorpayException;
use RuntimeException;

require_once PROJECT_ROOT . '/api/portal/refunds/_provider_razorpay.php';

final class RazorpayRefundChecksTest extends TestCase
{
    private const ENV_KEYS = ['APP_ENV', 'RAZORPAY_ENABLED'];

    private array $savedEnv = [];

    protected function setUp(): void
    {
        foreach (self::ENV_KEYS as $key) {
            $this->savedEnv[$key] = $_ENV[$key] ?? null;
        }
        $_ENV['APP_ENV'] = 'sandbox';
        $_ENV['RAZORPAY_ENABLED'] = 'true';
    }

    protected function tearDown(): void
    {
        foreach ($this->savedEnv as $key => $value) {
            if ($value === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $value;
            }
        }
    }

    private function fixture(string $name): array
    {
        return json_decode((string) file_get_contents(PROJECT_ROOT . '/tests/Fixtures/Razorpay/' . $name), true);
    }

    /** The documented captured netbanking payment: 2100 paise, nothing refunded yet. */
    private function payment(array $changes = []): array
    {
        return $changes + $this->fixture('refund-payment-netbanking.json');
    }

    private function dayAfter(array $payment): int
    {
        return (int) $payment['created_at'] + 86400;
    }

    private function errorCode(?array $problem): ?string
    {
        return $problem['body']['error'] ?? null;
    }

    public function test_razorpay_refund_states_map_to_the_dispatcher_outcomes(): void
    {
        $this->assertSame('completed', refund_classify_provider_status('razorpay', 'processed'));
        $this->assertSame('failed', refund_classify_provider_status('razorpay', 'failed'));
        $this->assertSame('processing', refund_classify_provider_status('razorpay', 'pending'));
        $this->assertSame('processing', refund_classify_provider_status('razorpay', null));
        $this->assertSame('processing', refund_classify_provider_status('razorpay', 'something_new'));
    }

    public function test_the_other_providers_map_as_before(): void
    {
        $this->assertSame('completed', refund_classify_provider_status('stripe', 'succeeded'));
        $this->assertSame('completed', refund_classify_provider_status('paypal', 'COMPLETED'));
        $this->assertSame('failed', refund_classify_provider_status('square', 'REJECTED'));
        $this->assertSame('processing', refund_classify_provider_status('square', 'PENDING'));
    }

    public function test_a_captured_rupee_payment_can_be_refunded_up_to_what_is_left(): void
    {
        $payment = $this->payment();
        $this->assertSame(2100, refund_razorpay_refundable_cents($payment));
        $this->assertNull(refund_razorpay_payment_problem($payment, 2100, 'INR', $this->dayAfter($payment)));

        $partly = $this->payment(['amount_refunded' => 1000]);
        $this->assertNull(refund_razorpay_payment_problem($partly, 1100, 'INR', $this->dayAfter($partly)));

        $problem = refund_razorpay_payment_problem($partly, 1101, 'INR', $this->dayAfter($partly));
        $this->assertSame(422, $problem['status']);
        $this->assertSame('AMOUNT_EXCEEDS_REFUNDABLE', $this->errorCode($problem));
        $this->assertSame(1100, $problem['body']['refundable_cents']);
    }

    public function test_only_a_captured_payment_can_be_refunded(): void
    {
        foreach (['authorized', 'failed', 'created'] as $status) {
            $payment = $this->payment(['status' => $status]);
            $problem = refund_razorpay_payment_problem($payment, 100, 'INR', $this->dayAfter($payment));
            $this->assertSame(409, $problem['status']);
            $this->assertSame('NOT_REFUNDABLE', $this->errorCode($problem));
        }

        $refunded = $this->payment(['status' => 'refunded', 'amount_refunded' => 2100]);
        $this->assertSame('ALREADY_FULLY_REFUNDED', $this->errorCode(refund_razorpay_payment_problem($refunded, 100, 'INR', $this->dayAfter($refunded))));
    }

    public function test_only_rupee_payments_and_rupee_refunds_are_accepted(): void
    {
        $dollars = $this->payment(['currency' => 'USD']);
        $this->assertSame('CURRENCY_NOT_SUPPORTED', $this->errorCode(refund_razorpay_payment_problem($dollars, 100, 'USD', $this->dayAfter($dollars))));

        $payment = $this->payment();
        $problem = refund_razorpay_payment_problem($payment, 100, 'CAD', $this->dayAfter($payment));
        $this->assertSame(400, $problem['status']);
        $this->assertSame('CURRENCY_MISMATCH', $this->errorCode($problem));

        $this->assertNull(refund_razorpay_payment_problem($payment, 100, 'inr', $this->dayAfter($payment)));
    }

    public function test_a_payment_older_than_six_months_is_refused(): void
    {
        $payment = $this->payment();
        $createdAt = (int) $payment['created_at'];

        $this->assertNull(refund_razorpay_payment_problem($payment, 100, 'INR', (int) strtotime('+5 months', $createdAt)));

        $problem = refund_razorpay_payment_problem($payment, 100, 'INR', (int) strtotime('+7 months', $createdAt));
        $this->assertSame(409, $problem['status']);
        $this->assertSame('CHARGE_TOO_OLD', $this->errorCode($problem));
    }

    public function test_a_refund_under_one_rupee_is_refused(): void
    {
        $payment = $this->payment();
        $this->assertSame('AMOUNT_TOO_SMALL', $this->errorCode(refund_razorpay_payment_problem($payment, 99, 'INR', $this->dayAfter($payment))));
        $this->assertNull(refund_razorpay_payment_problem($payment, 100, 'INR', $this->dayAfter($payment)));
    }

    public function test_a_company_must_be_switched_on_and_connected_in_this_mode(): void
    {
        $company = ['razorpay_account_id' => 'acc_E7OQJcEANmBHTC', 'razorpay_mode' => 'test', 'razorpay_access_token' => 'encrypted'];
        $this->assertNull(refund_razorpay_connection_problem($company));

        $this->assertSame('PROVIDER_NOT_CONNECTED', $this->errorCode(refund_razorpay_connection_problem(['razorpay_account_id' => null] + $company)));
        $this->assertSame('PROVIDER_NOT_CONNECTED', $this->errorCode(refund_razorpay_connection_problem(['razorpay_mode' => 'live'] + $company)));
        $this->assertSame('PROVIDER_NOT_CONNECTED', $this->errorCode(refund_razorpay_connection_problem(['razorpay_access_token' => null] + $company)));

        $_ENV['RAZORPAY_ENABLED'] = 'false';
        $problem = refund_razorpay_connection_problem($company);
        $this->assertSame(503, $problem['status']);
        $this->assertSame('PROVIDER_UNSUPPORTED', $this->errorCode($problem));
    }

    public function test_failure_messages_are_plain_and_fit_the_state_reason_column(): void
    {
        $badRequest = razorpay_error(['status' => 400, 'body' => $this->fixture('refund-error-bad-request.json')], 'Razorpay POST /payments/pay_x/refund');
        $cases = [
            RAZORPAY_REFUND_NOT_CONNECTED => new RazorpayException('Razorpay is not connected for this business.', 0, 'NOT_CONNECTED'),
            RAZORPAY_REFUND_TOKEN_EXPIRED => new RazorpayException('Razorpay access has run out for this business.', 0, 'TOKEN_EXPIRED'),
            'Razorpay refused the refund: The amount must be at least INR 1.00' => $badRequest,
        ];
        foreach ($cases as $expected => $exception) {
            $this->assertSame($expected, refund_razorpay_failure_message($exception));
        }

        $this->assertSame(RAZORPAY_REFUND_TOKEN_EXPIRED, refund_razorpay_failure_message(new RazorpayException('x', 401, 'BAD_REQUEST_ERROR')));
        $this->assertSame(RAZORPAY_REFUND_UNREACHABLE, refund_razorpay_failure_message(new RazorpayException('Could not reach Razorpay: timeout')));
        $this->assertSame(RAZORPAY_REFUND_UNREACHABLE, refund_razorpay_failure_message(new RazorpayException('x', 502, 'SERVER_ERROR', ['error' => ['code' => 'SERVER_ERROR', 'description' => 'Busy']])));
        $this->assertSame(RAZORPAY_REFUND_UNREACHABLE, refund_razorpay_failure_message(new RuntimeException('Decryption failed.')));

        $long = new RazorpayException('x', 400, 'BAD_REQUEST_ERROR', ['error' => ['code' => 'BAD_REQUEST_ERROR', 'description' => str_repeat('word ', 60)]]);
        $this->assertLessThanOrEqual(100, mb_strlen(refund_razorpay_failure_message($long)));

        foreach ([RAZORPAY_REFUND_NOT_CONNECTED, RAZORPAY_REFUND_TOKEN_EXPIRED, RAZORPAY_REFUND_UNREACHABLE, RAZORPAY_REFUND_SWITCHED_OFF, RAZORPAY_REFUND_FAILED_AT_RAZORPAY] as $message) {
            $this->assertLessThanOrEqual(100, mb_strlen($message));
        }
    }

    public function test_lookup_failures_map_to_the_refund_error_codes(): void
    {
        $missing = razorpay_error(['status' => 400, 'body' => $this->fixture('refund-error-payment-not-found.json')], 'Razorpay GET /payments/pay_x');
        $problem = refund_razorpay_lookup_problem($missing);
        $this->assertSame(404, $problem['status']);
        $this->assertSame('PROVIDER_PAYMENT_NOT_FOUND', $this->errorCode($problem));

        $problem = refund_razorpay_lookup_problem(new RazorpayException('Razorpay access has run out for this business.', 0, 'TOKEN_EXPIRED'));
        $this->assertSame(409, $problem['status']);
        $this->assertSame('PROVIDER_NOT_CONNECTED', $this->errorCode($problem));
        $this->assertSame(RAZORPAY_REFUND_TOKEN_EXPIRED, $problem['body']['message']);

        $problem = refund_razorpay_lookup_problem(new RazorpayException('Could not reach Razorpay: timeout'));
        $this->assertSame(502, $problem['status']);
        $this->assertSame('PROVIDER_LOOKUP_FAILED', $this->errorCode($problem));
    }

    public function test_only_razorpay_payment_ids_are_sent_to_razorpay(): void
    {
        $this->assertTrue(refund_razorpay_valid_payment_id('pay_29QQoUBi66xm2f'));
        $this->assertFalse(refund_razorpay_valid_payment_id('order_GjCr5oKh4AVC51'));
        $this->assertFalse(refund_razorpay_valid_payment_id('pay_29QQ/../refunds'));
        $this->assertFalse(refund_razorpay_valid_payment_id(''));
    }
}
