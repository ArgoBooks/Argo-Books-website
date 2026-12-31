<?php
declare(strict_types=1);

namespace Tests\Integration\Portal;

use Tests\Helpers\DatabaseTestCase;

require_once PROJECT_ROOT . '/api/portal/refunds/_provider_razorpay.php';

/**
 * A Razorpay refund issued through the dispatcher, and the stale-processing
 * cron's lookup of one whose webhook never came, against recorded responses.
 */
final class RazorpayRefundTest extends DatabaseTestCase
{
    private const ENV_KEYS = ['APP_ENV', 'RAZORPAY_ENABLED', 'RAZORPAY_TEST_CLIENT_ID', 'RAZORPAY_TEST_CLIENT_SECRET', 'PORTAL_ENCRYPTION_KEY'];

    private array $savedEnv = [];
    private array $calls = [];
    private int $companyId;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::ENV_KEYS as $key) {
            $this->savedEnv[$key] = $_ENV[$key] ?? null;
        }
        $_ENV['APP_ENV'] = 'sandbox';
        $_ENV['RAZORPAY_ENABLED'] = 'true';
        $_ENV['RAZORPAY_TEST_CLIENT_ID'] = 'test_client';
        $_ENV['RAZORPAY_TEST_CLIENT_SECRET'] = 'test_secret';
        $_ENV['PORTAL_ENCRYPTION_KEY'] = str_repeat('cd', 32);
        $this->calls = [];
    }

    protected function tearDown(): void
    {
        razorpay_set_transport(null);
        foreach ($this->savedEnv as $key => $value) {
            if ($value === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $value;
            }
        }
        parent::tearDown();
    }

    private function fixture(string $name): array
    {
        return json_decode((string) file_get_contents(PROJECT_ROOT . '/tests/Fixtures/Razorpay/' . $name), true);
    }

    /** Razorpay answers each call with the next response, and every call is kept for the assertions. */
    private function answer(array ...$responses): void
    {
        razorpay_set_transport(function (string $method, string $url, array $headers, ?array $json) use (&$responses) {
            $this->calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'json' => $json];
            return array_shift($responses) ?? ['status' => 500, 'body' => null];
        });
    }

    private function seedConnectedCompany(string $expiresAt = '+30 days'): array
    {
        $this->companyId = $this->seedPortalCompany();
        $this->pdo->prepare(
            "UPDATE portal_companies
             SET razorpay_account_id = 'acc_E7OQJcEANmBHTC', razorpay_public_token = 'rzp_test_oauth_X',
                 razorpay_access_token = ?, razorpay_refresh_token = ?, razorpay_token_expires_at = ?, razorpay_mode = 'test'
             WHERE id = ?"
        )->execute([
            portal_encrypt('access-1'),
            portal_encrypt('refresh-1'),
            date('Y-m-d H:i:s', (int) strtotime($expiresAt)),
            $this->companyId,
        ]);
        return razorpay_company($this->pdo, $this->companyId);
    }

    private function seedProcessingRequest(string $paymentId, int $refundPaise, int $paymentPaise, ?string $refundId = null): int
    {
        $this->seedPortalInvoice($this->companyId, 'INV-RZP-1', $paymentPaise / 100, balanceDue: 0.00, currency: 'INR', status: 'paid');
        $this->pdo->prepare(
            "INSERT INTO portal_payments
             (company_id, invoice_id, customer_name, amount, processing_fee,
              currency, payment_method, provider_payment_id, provider_transaction_id,
              reference_number, status, payment_environment, created_at)
             VALUES (?, 'INV-RZP-1', 'Test Customer', ?, 0.00,
                     'INR', 'razorpay', ?, 'order_GjCr5oKh4AVC51', ?, 'completed', 'sandbox', NOW())"
        )->execute([$this->companyId, $paymentPaise / 100, $paymentId, 'PAY-' . date('Ymd') . '-RZ0001']);

        $this->pdo->prepare(
            "INSERT INTO refund_requests
             (company_id, invoice_id, invoice_number, customer_name, provider,
              provider_payment_id, provider_refund_id, amount_cents, currency, state)
             VALUES (?, 'INV-RZP-1', 'INV-RZP-1', 'Test Customer', 'razorpay', ?, ?, ?, 'INR', 'processing')"
        )->execute([$this->companyId, $paymentId, $refundId, $refundPaise]);
        return (int) $this->pdo->lastInsertId();
    }

    private function request(int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM refund_requests WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch();
    }

    private function ledgerRow(string $refundId): array|false
    {
        $stmt = $this->pdo->prepare('SELECT amount, status, payment_method, provider_transaction_id FROM portal_payments WHERE provider_payment_id = ?');
        $stmt->execute(['refund_' . $refundId]);
        return $stmt->fetch();
    }

    private function paymentStatus(string $paymentId): string
    {
        $stmt = $this->pdo->prepare('SELECT status FROM portal_payments WHERE provider_payment_id = ?');
        $stmt->execute([$paymentId]);
        return (string) $stmt->fetchColumn();
    }

    /** The row and company the stale-processing cron builds from its own SELECT. */
    private function cronRowAndCompany(int $requestId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT r.*, c.environment, c.stripe_account_id,
                    c.razorpay_account_id, c.razorpay_access_token, c.razorpay_token_expires_at, c.razorpay_mode
             FROM refund_requests r INNER JOIN portal_companies c ON c.id = r.company_id
             WHERE r.id = ?'
        );
        $stmt->execute([$requestId]);
        $row = $stmt->fetch();
        $company = [
            'id' => (int) $row['company_id'],
            'environment' => $row['environment'],
            'razorpay_account_id' => $row['razorpay_account_id'],
            'razorpay_access_token' => $row['razorpay_access_token'],
            'razorpay_token_expires_at' => $row['razorpay_token_expires_at'],
            'razorpay_mode' => $row['razorpay_mode'],
        ];
        return [$row, $company];
    }

    public function test_a_processed_refund_completes_the_request_and_records_it(): void
    {
        $company = $this->seedConnectedCompany();
        $requestId = $this->seedProcessingRequest('pay_29QQoUBi66xm2f', 500100, 500100);
        $this->answer(['status' => 200, 'body' => $this->fixture('refund-create-normal.json')]);

        refund_execute_against_provider($this->pdo, $company, $requestId);

        $this->assertCount(1, $this->calls);
        $call = $this->calls[0];
        $this->assertSame('POST', $call['method']);
        $this->assertSame('https://api.razorpay.com/v1/payments/pay_29QQoUBi66xm2f/refund', $call['url']);
        $this->assertSame('Bearer access-1', $call['headers']['Authorization']);
        $this->assertSame(500100, $call['json']['amount']);
        $this->assertSame('normal', $call['json']['speed']);
        $this->assertSame('argo_request_' . $requestId, $call['json']['receipt']);

        $request = $this->request($requestId);
        $this->assertSame('completed', $request['state']);
        $this->assertSame('rfnd_FP8QHiV938haTz', $request['provider_refund_id']);
        $this->assertNotNull($request['completed_at']);

        $ledger = $this->ledgerRow('rfnd_FP8QHiV938haTz');
        $this->assertNotFalse($ledger);
        $this->assertSame(-5001.00, (float) $ledger['amount']);
        $this->assertSame('refunded', $ledger['status']);
        $this->assertSame('razorpay', $ledger['payment_method']);
        $this->assertSame('pay_29QQoUBi66xm2f', $ledger['provider_transaction_id']);
        $this->assertSame('refunded', $this->paymentStatus('pay_29QQoUBi66xm2f'));
    }

    public function test_a_partial_refund_leaves_the_payment_completed(): void
    {
        $company = $this->seedConnectedCompany();
        $requestId = $this->seedProcessingRequest('pay_29QQoUBi66xm2f', 500100, 1000000);
        $this->answer(['status' => 200, 'body' => $this->fixture('refund-create-normal.json')]);

        refund_execute_against_provider($this->pdo, $company, $requestId);

        $this->assertSame('completed', $this->request($requestId)['state']);
        $this->assertSame('completed', $this->paymentStatus('pay_29QQoUBi66xm2f'));
    }

    public function test_a_pending_refund_waits_for_the_webhook(): void
    {
        $company = $this->seedConnectedCompany();
        $requestId = $this->seedProcessingRequest('pay_29QQoUBi66xm2f', 500100, 500100);
        $pending = $this->fixture('refund-create-normal.json');
        $pending['status'] = 'pending';
        $this->answer(['status' => 200, 'body' => $pending]);

        refund_execute_against_provider($this->pdo, $company, $requestId);

        $request = $this->request($requestId);
        $this->assertSame('processing', $request['state']);
        $this->assertSame('rfnd_FP8QHiV938haTz', $request['provider_refund_id']);
        $this->assertFalse($this->ledgerRow('rfnd_FP8QHiV938haTz'));
        $this->assertSame('completed', $this->paymentStatus('pay_29QQoUBi66xm2f'));
    }

    public function test_a_refund_razorpay_marks_failed_fails_the_request(): void
    {
        $company = $this->seedConnectedCompany();
        $requestId = $this->seedProcessingRequest('pay_29QQoUBi66xm2f', 500100, 500100);
        $failed = $this->fixture('refund-create-normal.json');
        $failed['status'] = 'failed';
        $this->answer(['status' => 200, 'body' => $failed]);

        refund_execute_against_provider($this->pdo, $company, $requestId);

        $this->assertSame('failed', $this->request($requestId)['state']);
        $this->assertFalse($this->ledgerRow('rfnd_FP8QHiV938haTz'));
    }

    public function test_a_refused_refund_fails_with_razorpays_reason(): void
    {
        $company = $this->seedConnectedCompany();
        $requestId = $this->seedProcessingRequest('pay_29QQoUBi66xm2f', 50, 500100);
        $this->answer(['status' => 400, 'body' => $this->fixture('refund-error-bad-request.json')]);

        refund_execute_against_provider($this->pdo, $company, $requestId);

        $request = $this->request($requestId);
        $this->assertSame('failed', $request['state']);
        $this->assertSame('Razorpay refused the refund: The amount must be at least INR 1.00', $request['state_reason']);
    }

    public function test_a_company_that_is_no_longer_connected_fails_without_calling_razorpay(): void
    {
        $this->seedConnectedCompany();
        $requestId = $this->seedProcessingRequest('pay_29QQoUBi66xm2f', 500100, 500100);
        razorpay_clear_connection($this->pdo, $this->companyId, RAZORPAY_ERROR_DISCONNECTED);
        $company = razorpay_company($this->pdo, $this->companyId);
        $this->answer();

        refund_execute_against_provider($this->pdo, $company, $requestId);

        $this->assertSame([], $this->calls);
        $request = $this->request($requestId);
        $this->assertSame('failed', $request['state']);
        $this->assertSame(RAZORPAY_REFUND_NOT_CONNECTED, $request['state_reason']);
    }

    public function test_a_company_whose_token_has_run_out_fails_with_a_plain_message(): void
    {
        $company = $this->seedConnectedCompany('-1 day');
        $requestId = $this->seedProcessingRequest('pay_29QQoUBi66xm2f', 500100, 500100);
        // Error text from razorpay-oauth-errors.txt, in the error shape from razorpay-api-errors.txt.
        $this->answer(['status' => 400, 'body' => ['error' => ['code' => 'BAD_REQUEST_ERROR', 'description' => 'Token has been revoked']]]);

        refund_execute_against_provider($this->pdo, $company, $requestId);

        $this->assertCount(1, $this->calls);
        $this->assertSame('https://auth.razorpay.com/token', $this->calls[0]['url']);
        $request = $this->request($requestId);
        $this->assertSame('failed', $request['state']);
        $this->assertSame(RAZORPAY_REFUND_TOKEN_EXPIRED, $request['state_reason']);
    }

    public function test_the_stale_cron_completes_a_refund_razorpay_has_processed(): void
    {
        $this->seedConnectedCompany();
        $requestId = $this->seedProcessingRequest('pay_FIKOnlyii5QGNx', 300100, 500000, 'rfnd_AABBdHIieexn5c');
        [$row, $company] = $this->cronRowAndCompany($requestId);
        $this->answer(['status' => 200, 'body' => $this->fixture('refund-fetch-specific.json')]);

        $this->assertTrue(refund_razorpay_reconcile($this->pdo, $row, $company));

        $this->assertSame('GET', $this->calls[0]['method']);
        $this->assertSame('https://api.razorpay.com/v1/payments/pay_FIKOnlyii5QGNx/refunds/rfnd_AABBdHIieexn5c', $this->calls[0]['url']);
        $this->assertSame('completed', $this->request($requestId)['state']);
        $this->assertSame(-3001.00, (float) $this->ledgerRow('rfnd_AABBdHIieexn5c')['amount']);
        $this->assertSame('completed', $this->paymentStatus('pay_FIKOnlyii5QGNx'));

        $this->answer(['status' => 200, 'body' => $this->fixture('refund-fetch-specific.json')]);
        $this->assertFalse(refund_razorpay_reconcile($this->pdo, $row, $company));
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM portal_payments WHERE company_id = ? AND amount < 0');
        $stmt->execute([$this->companyId]);
        $this->assertSame(1, (int) $stmt->fetchColumn());
    }

    public function test_the_stale_cron_fails_a_refund_razorpay_could_not_make(): void
    {
        $this->seedConnectedCompany();
        $requestId = $this->seedProcessingRequest('pay_FIKOnlyii5QGNx', 300100, 500000, 'rfnd_AABBdHIieexn5c');
        [$row, $company] = $this->cronRowAndCompany($requestId);
        $failed = $this->fixture('refund-fetch-specific.json');
        $failed['status'] = 'failed';
        $this->answer(['status' => 200, 'body' => $failed]);

        $this->assertTrue(refund_razorpay_reconcile($this->pdo, $row, $company));

        $request = $this->request($requestId);
        $this->assertSame('failed', $request['state']);
        $this->assertSame(RAZORPAY_REFUND_FAILED_AT_RAZORPAY, $request['state_reason']);
        $this->assertFalse($this->ledgerRow('rfnd_AABBdHIieexn5c'));
    }

    public function test_the_stale_cron_leaves_a_pending_refund_alone(): void
    {
        $this->seedConnectedCompany();
        $requestId = $this->seedProcessingRequest('pay_FIKOnlyii5QGNx', 300100, 500000, 'rfnd_AABBdHIieexn5c');
        [$row, $company] = $this->cronRowAndCompany($requestId);
        $pending = $this->fixture('refund-fetch-specific.json');
        $pending['status'] = 'pending';
        $this->answer(['status' => 200, 'body' => $pending]);

        $this->assertFalse(refund_razorpay_reconcile($this->pdo, $row, $company));
        $this->assertSame('processing', $this->request($requestId)['state']);
    }
}
