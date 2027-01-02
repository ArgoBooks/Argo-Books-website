<?php
declare(strict_types=1);

namespace Tests\Integration\License;

use Tests\Helpers\IntegrationTestCase;

final class ResellerBatchPlanTest extends IntegrationTestCase
{
    private const LABEL = 'ResellerBatchPlanTest';

    protected function tearDown(): void
    {
        $this->pdo->prepare('DELETE FROM premium_subscription_keys WHERE batch_label LIKE ?')->execute([self::LABEL . '%']);
        parent::tearDown();
    }

    public function test_a_batch_carries_its_plan(): void
    {
        $created = generate_reseller_batch(self::LABEL . ' ca', 3, 0, 'premium_payroll_ca');

        $this->assertSame(3, $created);
        $this->assertSame(['premium_payroll_ca'], $this->batchPlans(self::LABEL . ' ca'));
    }

    public function test_a_batch_defaults_to_premium(): void
    {
        $created = generate_reseller_batch(self::LABEL . ' default', 2, 12);

        $this->assertSame(2, $created);
        $this->assertSame(['premium'], $this->batchPlans(self::LABEL . ' default'));
    }

    /** @return string[] the distinct plans in the batch */
    private function batchPlans(string $label): array
    {
        $stmt = $this->pdo->prepare('SELECT DISTINCT plan_tier FROM premium_subscription_keys WHERE batch_label = ?');
        $stmt->execute([$label]);
        return $stmt->fetchAll(\PDO::FETCH_COLUMN);
    }
}
