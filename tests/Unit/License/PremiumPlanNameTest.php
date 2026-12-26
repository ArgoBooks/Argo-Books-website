<?php
declare(strict_types=1);

namespace Tests\Unit\License;

use PHPUnit\Framework\TestCase;

final class PremiumPlanNameTest extends TestCase
{
    public function test_each_plan_has_its_name(): void
    {
        $this->assertSame('Premium', premium_plan_name('premium'));
        $this->assertSame('Premium with payroll', premium_plan_name('premium_payroll'));
        $this->assertSame('Premium with Canadian payroll', premium_plan_name('premium_payroll_ca'));
    }

    public function test_an_unknown_tier_is_premium(): void
    {
        $this->assertSame('premium', premium_plan_tier('gold'));
        $this->assertSame('premium', premium_plan_tier(null));
    }
}
