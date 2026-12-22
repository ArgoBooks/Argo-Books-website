<?php
declare(strict_types=1);

namespace Tests\Unit\Shopify;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/shopify/lib/billing.php';

final class PlanMappingTest extends TestCase
{
    private static function subscription(string $handle, array $extra = []): array
    {
        return array_merge([
            'trialEndsAt' => null,
            'cancelAtEndOfCycle' => false,
            'currentBillingCycle' => ['startTime' => '2026-12-01T00:00:00Z', 'endTime' => '2026-12-31T00:00:00Z'],
            'items' => [['handle' => $handle]],
            'pendingUpdate' => null,
        ], $extra);
    }

    public function testNullIsFree(): void
    {
        $plan = shopify_plan_from_subscription(null);

        $this->assertSame('free', $plan['handle']);
        $this->assertNull($plan['tier']);
        $this->assertNull($plan['ends_at']);
        $this->assertNull($plan['trial_ends_at']);
        $this->assertFalse($plan['cancel_at_end']);

        $this->assertSame('free', shopify_plan_from_subscription(self::subscription('free'))['handle']);
        $this->assertNull(shopify_plan_from_subscription(self::subscription('free'))['tier']);
    }

    public function testPremiumItem(): void
    {
        $plan = shopify_plan_from_subscription(self::subscription('premium'));

        $this->assertSame('premium', $plan['handle']);
        $this->assertSame('premium', $plan['tier']);
        $this->assertSame('2026-12-31T00:00:00Z', $plan['ends_at']);
        $this->assertFalse($plan['cancel_at_end']);
    }

    public function testPayrollItem(): void
    {
        $plan = shopify_plan_from_subscription(self::subscription('premium-payroll'));

        $this->assertSame('premium-payroll', $plan['handle']);
        $this->assertSame('premium_payroll', $plan['tier']);
    }

    public function testTrialWithoutCycleUsesTrialEnd(): void
    {
        $plan = shopify_plan_from_subscription(self::subscription('premium', [
            'trialEndsAt' => '2027-01-04T00:00:00Z',
            'currentBillingCycle' => null,
        ]));

        $this->assertSame('premium', $plan['tier']);
        $this->assertSame('2027-01-04T00:00:00Z', $plan['ends_at']);
        $this->assertSame('2027-01-04T00:00:00Z', $plan['trial_ends_at']);
    }

    public function testPendingDowngradeToFreeEndsAtCycleEnd(): void
    {
        $toFree = shopify_plan_from_subscription(self::subscription('premium', ['pendingUpdate' => ['items' => [['handle' => 'free']]]]));
        $this->assertTrue($toFree['cancel_at_end']);
        $this->assertSame('premium', $toFree['tier']);

        $toPremium = shopify_plan_from_subscription(self::subscription('premium-payroll', ['pendingUpdate' => ['items' => [['handle' => 'premium']]]]));
        $this->assertFalse($toPremium['cancel_at_end']);
        $this->assertSame('premium_payroll', $toPremium['tier']);
    }

    public function testCancelAtEndOfCycle(): void
    {
        $plan = shopify_plan_from_subscription(self::subscription('premium', ['cancelAtEndOfCycle' => true]));

        $this->assertTrue($plan['cancel_at_end']);
        $this->assertSame('premium', $plan['tier']);
        $this->assertSame('2026-12-31T00:00:00Z', $plan['ends_at']);
    }
}
