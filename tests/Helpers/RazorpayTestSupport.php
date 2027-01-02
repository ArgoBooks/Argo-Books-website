<?php
declare(strict_types=1);

namespace Tests\Helpers;

/** Razorpay settings, recorded Razorpay answers and a connected company for the portal's Razorpay tests; nothing here reaches Razorpay. */
trait RazorpayTestSupport
{
    private array $savedRazorpayEnv = [];

    /** @var list<array{method: string, url: string, headers: array, json: ?array}> */
    private array $razorpayRequests = [];

    private function useRazorpayTestSettings(): void
    {
        foreach (['APP_ENV', 'RAZORPAY_ENABLED', 'RAZORPAY_TEST_CLIENT_ID', 'RAZORPAY_TEST_CLIENT_SECRET', 'RAZORPAY_TEST_WEBHOOK_SECRET'] as $key) {
            $this->savedRazorpayEnv[$key] = $_ENV[$key] ?? null;
        }
        $_ENV['APP_ENV'] = 'sandbox';
        $_ENV['RAZORPAY_ENABLED'] = 'true';
        $_ENV['RAZORPAY_TEST_CLIENT_ID'] = 'test_client';
        $_ENV['RAZORPAY_TEST_CLIENT_SECRET'] = 'test_secret';
        $_ENV['RAZORPAY_TEST_WEBHOOK_SECRET'] = 'test_webhook_secret';
        $this->razorpayRequests = [];
        razorpay_set_transport(function () {
            throw new \LogicException('A test reached for Razorpay without a recorded answer.');
        });
    }

    private function restoreRazorpaySettings(): void
    {
        razorpay_set_transport(null);
        foreach ($this->savedRazorpayEnv as $key => $value) {
            if ($value === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $value;
            }
        }
    }

    private static function razorpayFixture(string $name): array
    {
        return json_decode((string) file_get_contents(PROJECT_ROOT . '/tests/Fixtures/Razorpay/' . $name . '.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    /** Answers each call to Razorpay with the next of $responses, and keeps every request in razorpayRequests. */
    private function answerRazorpayWith(array ...$responses): void
    {
        razorpay_set_transport(function (string $method, string $url, array $headers, ?array $json) use (&$responses) {
            $this->razorpayRequests[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'json' => $json];
            if ($responses === []) {
                throw new \LogicException("No recorded Razorpay answer left for $method $url");
            }
            return array_shift($responses);
        });
    }

    /** A portal company connected to Razorpay in test mode, with an access token good for another month. */
    private function seedRazorpayCompany(string $accountId, string $name = 'Deshmukh Home Furnishings'): int
    {
        $id = $this->seedPortalCompany($name);
        $this->pdo->prepare(
            "UPDATE portal_companies
             SET razorpay_account_id = ?, razorpay_public_token = 'rzp_test_oauth_XXXXXXXXXXXXXX',
                 razorpay_access_token = ?, razorpay_refresh_token = ?,
                 razorpay_token_expires_at = DATE_ADD(NOW(), INTERVAL 30 DAY), razorpay_mode = 'test'
             WHERE id = ?"
        )->execute([$accountId, portal_encrypt('access-1'), portal_encrypt('refresh-1'), $id]);
        return $id;
    }

    private function seedRazorpayOrder(int $companyId, string $invoiceId, string $orderId, int $amountPaise, float $processingFee = 0.00, string $environment = 'sandbox'): void
    {
        $this->pdo->prepare(
            'INSERT INTO portal_razorpay_orders
             (company_id, invoice_id, razorpay_order_id, amount_paise, currency, processing_fee, environment)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([$companyId, $invoiceId, $orderId, $amountPaise, 'INR', $processingFee, $environment]);
    }

    /** The invoice as get_invoice_by_token returns it, which is what checkout and process-payment hand on. */
    private function razorpayInvoice(int $companyId, string $invoiceId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT pi.*, pc.company_name, pc.company_logo_url, pc.razorpay_account_id, pc.razorpay_mode
             FROM portal_invoices pi JOIN portal_companies pc ON pc.id = pi.company_id
             WHERE pi.company_id = ? AND pi.invoice_id = ?'
        );
        $stmt->execute([$companyId, $invoiceId]);
        return $stmt->fetch();
    }

    /** @return list<array> The portal_payments rows for a Razorpay payment id */
    private function razorpayPaymentRows(string $paymentId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM portal_payments WHERE provider_payment_id = ?');
        $stmt->execute([$paymentId]);
        return $stmt->fetchAll();
    }
}
