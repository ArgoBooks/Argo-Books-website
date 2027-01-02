<?php
declare(strict_types=1);

namespace Tests\Integration\Portal;

use Tests\Helpers\DatabaseTestCase;

require_once PROJECT_ROOT . '/api/portal/refunds/_velocity.php';

final class RefundVelocityCurrencyTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->prepare("REPLACE INTO exchange_rates (rate_date, rates, source) VALUES (CURDATE(), ?, 'openexchangerates')")
            ->execute([json_encode(['USD' => 1, 'CAD' => 1.37, 'INR' => 85.0])]);
    }

    private function seedRefund(int $companyId, int $cents, string $currency, string $state = 'completed'): void
    {
        $this->pdo->prepare(
            "INSERT INTO refund_requests
             (company_id, invoice_id, invoice_number, provider, provider_payment_id, amount_cents, currency, state)
             VALUES (?, 'INV-VEL-1', 'INV-VEL-1', 'razorpay', ?, ?, ?, ?)"
        )->execute([$companyId, 'pay_' . bin2hex(random_bytes(6)), $cents, $currency, $state]);
    }

    public function test_rupee_refunds_count_towards_the_floors_in_canadian_dollars(): void
    {
        $companyId = $this->seedPortalCompany();
        $this->seedRefund($companyId, 3_000_000, 'INR');

        // ₹30,000 earlier plus ₹20,000 now is ₹50,000, about $806 CAD at 85 rupees to 1.37 dollars.
        $this->assertSame(80_588, refund_today_cad_cents($this->pdo, $companyId, 2_000_000, 'INR'));
    }

    public function test_canadian_refunds_count_as_they_stand(): void
    {
        $companyId = $this->seedPortalCompany();
        $this->seedRefund($companyId, 40_000, 'CAD');

        $this->assertSame(50_000, refund_today_cad_cents($this->pdo, $companyId, 10_000, 'CAD'));
    }

    public function test_cancelled_refunds_do_not_count(): void
    {
        $companyId = $this->seedPortalCompany();
        $this->seedRefund($companyId, 5_000_000, 'INR', 'cancelled');

        $this->assertSame(0, refund_today_cad_cents($this->pdo, $companyId, 0, 'INR'));
    }

    public function test_a_new_business_refunding_ten_thousand_rupees_is_not_held(): void
    {
        $companyId = $this->seedPortalCompany();
        $company = ['id' => $companyId, 'created_at' => date('Y-m-d H:i:s')];

        $velocity = refund_assess_velocity($this->pdo, $company, 1_000_000, 'INR');

        $this->assertSame('normal', $velocity['tier']);
    }

    public function test_a_new_business_still_hits_the_floor_at_its_canadian_value(): void
    {
        $companyId = $this->seedPortalCompany();
        $company = ['id' => $companyId, 'created_at' => date('Y-m-d H:i:s')];

        // ₹3,20,000 is about $5,158 CAD, past the $5,000 floor.
        $velocity = refund_assess_velocity($this->pdo, $company, 32_000_000, 'INR');

        $this->assertSame('hard_block', $velocity['tier']);
    }
}
