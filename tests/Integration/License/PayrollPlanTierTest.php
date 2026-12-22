<?php
declare(strict_types=1);

namespace Tests\Integration\License;

use Tests\Helpers\IntegrationTestCase;

require_once PROJECT_ROOT . '/appsumo/appsumo_functions.php';

// redeem_premium_key() opens its own transaction, so these tests clean up rows by hand instead of rolling back.
final class PayrollPlanTierTest extends IntegrationTestCase
{
    private const DEVICE_A = 'device-payroll-plan-a';
    private const DEVICE_B = 'device-payroll-plan-b';

    /** @var string[] */
    private array $mintedKeys = [];

    protected function tearDown(): void
    {
        if ($this->mintedKeys !== []) {
            $placeholders = implode(',', array_fill(0, count($this->mintedKeys), '?'));
            $this->pdo->prepare("DELETE FROM premium_subscription_keys WHERE subscription_key IN ($placeholders)")
                ->execute($this->mintedKeys);
        }
        parent::tearDown();
    }

    public function test_a_plain_key_redeems_into_premium(): void
    {
        $key = $this->seedPremiumKey(12);

        $result = redeem_premium_key($key, self::DEVICE_A);

        $this->assertTrue($result['success'], json_encode($result));
        $this->assertSame('premium', $result['plan']);
        $this->assertSame('premium', $this->subscriptionPlan($result['subscription_id']));
    }

    public function test_a_payroll_key_redeems_into_premium_with_payroll(): void
    {
        $key = $this->seedPlanKey('premium_payroll');

        $result = redeem_premium_key($key, self::DEVICE_A);

        $this->assertTrue($result['success'], json_encode($result));
        $this->assertSame('premium_payroll', $result['plan']);
        $this->assertSame('premium_payroll', $this->subscriptionPlan($result['subscription_id']));
    }

    public function test_redeeming_again_on_another_computer_reports_the_plan(): void
    {
        $key = $this->seedPlanKey('premium_payroll_ca');
        $first = redeem_premium_key($key, self::DEVICE_A);
        $this->assertTrue($first['success'], json_encode($first));

        $second = redeem_premium_key($key, self::DEVICE_B);

        $this->assertTrue($second['success'], json_encode($second));
        $this->assertSame('premium_payroll_ca', $second['plan']);
    }

    public function test_a_recreated_subscription_keeps_the_key_plan(): void
    {
        $key = $this->seedPlanKey('premium_payroll');
        $first = redeem_premium_key($key, self::DEVICE_A);
        $this->assertTrue($first['success'], json_encode($first));
        $this->pdo->prepare('DELETE FROM premium_subscriptions WHERE subscription_id = ?')->execute([$first['subscription_id']]);

        $result = redeem_premium_key($key, self::DEVICE_A);

        $this->assertTrue($result['success'], json_encode($result));
        $this->assertSame('premium_payroll', $result['plan']);
        $this->assertSame('premium_payroll', $this->subscriptionPlan($result['subscription_id']));
    }

    public function test_validate_reports_canadian_payroll(): void
    {
        $key = $this->seedPlanKey('premium_payroll_ca');

        $before = validate_premium_key($key);
        $this->assertSame('valid', $before['status'], json_encode($before));
        $this->assertSame('premium_payroll_ca', $before['plan']);

        $this->assertTrue(redeem_premium_key($key, self::DEVICE_A)['success']);
        $after = validate_license($key, self::DEVICE_A);

        $this->assertTrue($after['success'], json_encode($after));
        $this->assertSame('premium_payroll_ca', $after['plan']);
    }

    public function test_a_generated_key_carries_its_plan(): void
    {
        $payrollKey = generate_premium_subscription_key('plan@example.test', 12, 'plan test', 'premium_payroll');
        $plainKey = generate_premium_subscription_key('plan@example.test', 12, 'plan test');
        $this->mintedKeys = array_filter([$payrollKey, $plainKey]);

        $this->assertSame('premium_payroll', $this->keyPlan($payrollKey));
        $this->assertSame('premium', $this->keyPlan($plainKey));
    }

    public function test_an_appsumo_key_has_canadian_payroll(): void
    {
        $key = appsumo_mint_key($this->pdo, 'lic-1', true);
        $this->mintedKeys[] = $key;

        $this->assertSame('premium_payroll_ca', $this->keyPlan($key));
    }

    private function seedPlanKey(string $planTier): string
    {
        $key = $this->seedPremiumKey(12);
        $this->pdo->prepare('UPDATE premium_subscription_keys SET plan_tier = ? WHERE subscription_key = ?')
            ->execute([$planTier, $key]);
        return $key;
    }

    private function subscriptionPlan(string $subscriptionId): string|false
    {
        $stmt = $this->pdo->prepare('SELECT plan_tier FROM premium_subscriptions WHERE subscription_id = ?');
        $stmt->execute([$subscriptionId]);
        return $stmt->fetchColumn();
    }

    private function keyPlan(string|false $key): string|false
    {
        $this->assertIsString($key);
        $stmt = $this->pdo->prepare('SELECT plan_tier FROM premium_subscription_keys WHERE subscription_key = ?');
        $stmt->execute([$key]);
        return $stmt->fetchColumn();
    }
}
