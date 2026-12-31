<?php
declare(strict_types=1);

namespace Tests\Integration\Portal;

use RazorpayPortalError;
use Tests\Helpers\DatabaseTestCase;
use Tests\Helpers\RazorpayTestSupport;

require_once PROJECT_ROOT . '/api/portal/_razorpay_payments.php';

/**
 * Checkout creates the Razorpay order on the business's own account and keeps a row for it,
 * since process-payment and the webhook accept a payment only against an order the portal made.
 */
final class RazorpayCheckoutTest extends DatabaseTestCase
{
    use RazorpayTestSupport;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useRazorpayTestSettings();
    }

    protected function tearDown(): void
    {
        $this->restoreRazorpaySettings();
        parent::tearDown();
    }

    private function createdOrder(string $id = 'order_RB58MiP5SPFYyM'): array
    {
        $order = self::razorpayFixture('order-created');
        $order['id'] = $id;
        return ['status' => 200, 'body' => $order];
    }

    private function orderRows(int $companyId, string $invoiceId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM portal_razorpay_orders WHERE company_id = ? AND invoice_id = ? ORDER BY id');
        $stmt->execute([$companyId, $invoiceId]);
        return $stmt->fetchAll();
    }

    private function refusal(callable $call): RazorpayPortalError
    {
        try {
            $call();
        } catch (RazorpayPortalError $e) {
            return $e;
        }
        $this->fail('Expected checkout to refuse');
    }

    public function test_creates_the_order_on_the_business_account_and_keeps_a_row_for_it(): void
    {
        $companyId = $this->seedRazorpayCompany('acc_BFQ7uQEaa7j2z7');
        $this->seedPortalInvoice($companyId, 'INV/26-27/0438', 50.00, null, 'INR');
        $this->answerRazorpayWith($this->createdOrder());

        $checkout = razorpay_create_checkout($this->pdo, $this->razorpayInvoice($companyId, 'INV/26-27/0438'), 5000, 1.25);

        $this->assertCount(1, $this->razorpayRequests);
        $request = $this->razorpayRequests[0];
        $this->assertSame('POST', $request['method']);
        $this->assertSame('https://api.razorpay.com/v1/orders', $request['url']);
        $this->assertSame('Bearer access-1', $request['headers']['Authorization']);
        $this->assertSame(5000, $request['json']['amount']);
        $this->assertSame('INR', $request['json']['currency']);
        $this->assertSame('INV/26-27/0438', $request['json']['receipt']);
        $this->assertSame(
            ['portal_invoice_id' => 'INV/26-27/0438', 'portal_company_id' => (string) $companyId, 'processing_fee' => '1.25'],
            $request['json']['notes']
        );

        $rows = $this->orderRows($companyId, 'INV/26-27/0438');
        $this->assertCount(1, $rows);
        $this->assertSame('order_RB58MiP5SPFYyM', $rows[0]['razorpay_order_id']);
        $this->assertSame(5000, (int) $rows[0]['amount_paise']);
        $this->assertSame('INR', $rows[0]['currency']);
        $this->assertSame(1.25, (float) $rows[0]['processing_fee']);
        $this->assertSame('sandbox', $rows[0]['environment']);

        $this->assertSame([
            'key' => 'rzp_test_oauth_XXXXXXXXXXXXXX',
            'order_id' => 'order_RB58MiP5SPFYyM',
            'amount' => 5000,
            'currency' => 'INR',
            'name' => 'Deshmukh Home Furnishings',
            'description' => 'Invoice INV/26-27/0438',
            'image' => null,
        ], $checkout);
    }

    public function test_hands_checkout_the_business_logo(): void
    {
        $companyId = $this->seedRazorpayCompany('acc_BFQ7uQEaa7j2z7');
        $this->pdo->prepare('UPDATE portal_companies SET company_logo_url = ? WHERE id = ?')
            ->execute(['https://argorobots.com/resources/uploads/logos/7_ab12cd34ef56ab78.png', $companyId]);
        $this->seedPortalInvoice($companyId, 'INV-LOGO', 50.00, null, 'INR');
        $this->answerRazorpayWith($this->createdOrder());

        $checkout = razorpay_create_checkout($this->pdo, $this->razorpayInvoice($companyId, 'INV-LOGO'), 5000, 0.00);

        $this->assertSame('https://argorobots.com/resources/uploads/logos/7_ab12cd34ef56ab78.png', $checkout['image']);
    }

    public function test_a_second_order_on_the_invoice_gets_its_own_receipt(): void
    {
        $companyId = $this->seedRazorpayCompany('acc_BFQ7uQEaa7j2z7');
        $this->seedPortalInvoice($companyId, 'INV-RETRY', 50.00, null, 'INR');
        $this->answerRazorpayWith($this->createdOrder('order_RB58MiP5SPFYyM'), $this->createdOrder('order_RB58MiP5SPFYyN'));
        $invoice = $this->razorpayInvoice($companyId, 'INV-RETRY');

        razorpay_create_checkout($this->pdo, $invoice, 5000, 0.00);
        razorpay_create_checkout($this->pdo, $invoice, 5000, 0.00);

        $this->assertSame('INV-RETRY', $this->razorpayRequests[0]['json']['receipt']);
        $this->assertSame('INV-RETRY-2', $this->razorpayRequests[1]['json']['receipt']);
        $this->assertCount(2, $this->orderRows($companyId, 'INV-RETRY'));
    }

    public function test_a_receipt_razorpay_has_already_seen_is_retried_with_another(): void
    {
        $companyId = $this->seedRazorpayCompany('acc_BFQ7uQEaa7j2z7');
        $this->seedPortalInvoice($companyId, 'INV-DUP', 50.00, null, 'INR');
        $duplicate = self::razorpayFixture('order-refused');
        $duplicate['error']['description'] = 'Duplicate request. This request has already been processed.';
        $duplicate['error']['field'] = 'receipt';
        $this->answerRazorpayWith(['status' => 400, 'body' => $duplicate], $this->createdOrder());

        razorpay_create_checkout($this->pdo, $this->razorpayInvoice($companyId, 'INV-DUP'), 5000, 0.00);

        $this->assertCount(2, $this->razorpayRequests);
        $retried = $this->razorpayRequests[1]['json']['receipt'];
        $this->assertMatchesRegularExpression('/^INV-DUP-[0-9a-f]{6}$/', $retried);
        $this->assertCount(1, $this->orderRows($companyId, 'INV-DUP'));
    }

    public function test_only_rupee_invoices_can_be_paid_through_razorpay(): void
    {
        $companyId = $this->seedRazorpayCompany('acc_BFQ7uQEaa7j2z7');
        $this->seedPortalInvoice($companyId, 'INV-USD', 50.00, null, 'USD');
        $this->answerRazorpayWith();

        $e = $this->refusal(fn () => razorpay_create_checkout($this->pdo, $this->razorpayInvoice($companyId, 'INV-USD'), 5000, 0.00));

        $this->assertSame('CURRENCY_UNSUPPORTED', $e->errorCode);
        $this->assertSame(400, $e->httpStatus);
        $this->assertSame([], $this->razorpayRequests);
    }

    public function test_an_order_under_one_rupee_is_refused_before_razorpay_is_asked(): void
    {
        $companyId = $this->seedRazorpayCompany('acc_BFQ7uQEaa7j2z7');
        $this->seedPortalInvoice($companyId, 'INV-SMALL', 0.99, null, 'INR');
        $this->answerRazorpayWith();

        $e = $this->refusal(fn () => razorpay_create_checkout($this->pdo, $this->razorpayInvoice($companyId, 'INV-SMALL'), 99, 0.00));

        $this->assertSame('AMOUNT_TOO_SMALL', $e->errorCode);
        $this->assertSame([], $this->razorpayRequests);
    }

    public function test_refused_while_razorpay_is_switched_off(): void
    {
        $companyId = $this->seedRazorpayCompany('acc_BFQ7uQEaa7j2z7');
        $this->seedPortalInvoice($companyId, 'INV-OFF', 50.00, null, 'INR');
        $_ENV['RAZORPAY_ENABLED'] = 'false';

        $e = $this->refusal(fn () => razorpay_create_checkout($this->pdo, $this->razorpayInvoice($companyId, 'INV-OFF'), 5000, 0.00));

        $this->assertSame('PROVIDER_UNSUPPORTED', $e->errorCode);
        $this->assertSame(503, $e->httpStatus);
    }

    public function test_refused_for_a_business_that_is_not_connected(): void
    {
        $companyId = $this->seedPortalCompany();
        $this->seedPortalInvoice($companyId, 'INV-NOT', 50.00, null, 'INR');

        $e = $this->refusal(fn () => razorpay_create_checkout($this->pdo, $this->razorpayInvoice($companyId, 'INV-NOT'), 5000, 0.00));

        $this->assertSame('RAZORPAY_NOT_CONNECTED', $e->errorCode);
    }

    public function test_a_token_that_ran_out_and_cannot_be_renewed_reads_as_not_connected(): void
    {
        $companyId = $this->seedRazorpayCompany('acc_BFQ7uQEaa7j2z7');
        $this->pdo->prepare('UPDATE portal_companies SET razorpay_token_expires_at = DATE_SUB(NOW(), INTERVAL 1 DAY) WHERE id = ?')
            ->execute([$companyId]);
        $this->seedPortalInvoice($companyId, 'INV-EXPIRED', 50.00, null, 'INR');
        $this->answerRazorpayWith(['status' => 400, 'body' => ['error' => 'invalid_grant', 'error_description' => 'Token has expired']]);

        $e = $this->refusal(fn () => razorpay_create_checkout($this->pdo, $this->razorpayInvoice($companyId, 'INV-EXPIRED'), 5000, 0.00));

        $this->assertSame('RAZORPAY_NOT_CONNECTED', $e->errorCode);
        $this->assertSame([], $this->orderRows($companyId, 'INV-EXPIRED'));
    }

    public function test_an_order_razorpay_refuses_leaves_no_row(): void
    {
        $companyId = $this->seedRazorpayCompany('acc_BFQ7uQEaa7j2z7');
        $this->seedPortalInvoice($companyId, 'INV-REFUSED', 50.00, null, 'INR');
        $this->answerRazorpayWith(['status' => 400, 'body' => self::razorpayFixture('order-refused')]);

        $e = $this->refusal(fn () => razorpay_create_checkout($this->pdo, $this->razorpayInvoice($companyId, 'INV-REFUSED'), 5000, 0.00));

        $this->assertSame('RAZORPAY_ERROR', $e->errorCode);
        $this->assertSame(502, $e->httpStatus);
        $this->assertSame([], $this->orderRows($companyId, 'INV-REFUSED'));
    }
}
