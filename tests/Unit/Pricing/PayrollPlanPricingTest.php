<?php
declare(strict_types=1);

namespace Tests\Unit\Pricing;

use PHPUnit\Framework\TestCase;

final class PayrollPlanPricingTest extends TestCase
{
    private const KEYS = ['PREMIUM_PAYROLL_MONTHLY_PRICE', 'PREMIUM_PAYROLL_YEARLY_PRICE'];

    protected function tearDown(): void
    {
        foreach (self::KEYS as $key) {
            unset($_ENV[$key]);
        }
        parent::tearDown();
    }

    public function test_payroll_prices_default_to_30_and_300(): void
    {
        $cfg = get_pricing_config();
        $this->assertSame(30.0, (float) $cfg['premium_payroll_monthly_price']);
        $this->assertSame(300.0, (float) $cfg['premium_payroll_yearly_price']);
    }

    public function test_payroll_price_env_is_parsed(): void
    {
        foreach (self::KEYS as $key) {
            $_ENV[$key] = '45.5';
            $this->assertSame(45.5, _pricing_parse_env($key, 30.00));
        }
    }

    public function test_plan_price_picks_the_plan(): void
    {
        $this->assertSame(300.0, premium_plan_price('premium_payroll', 'yearly'));
        $this->assertSame(15.0, premium_plan_price('premium', 'monthly'));
        $this->assertSame(15.0, premium_plan_price('gold', 'monthly'));
    }

    public function test_max_yearly_savings_is_60(): void
    {
        $this->assertSame(60.0, premium_max_yearly_savings());
    }

    public function test_placeholders_quote_the_payroll_price(): void
    {
        $this->assertSame('30', pricing_substitute('{argo_premium_payroll_monthly}'));
        $this->assertSame('300', pricing_substitute('{argo_premium_payroll_yearly}'));
        $this->assertSame('25.00', pricing_substitute('{argo_premium_payroll_yearly_per_month}'));
    }

    public function test_premium_features_no_longer_list_payroll(): void
    {
        $labels = array_column(get_plan_features()['premium']['features'], 'label');
        foreach ($labels as $label) {
            $this->assertStringNotContainsStringIgnoringCase('payroll', $label);
        }
    }

    public function test_payroll_features_fit_the_app_card(): void
    {
        $labels = array_column(get_plan_features()['premium_payroll']['features'], 'label');
        $this->assertCount(5, $labels);
        foreach ($labels as $label) {
            $this->assertLessThanOrEqual(45, strlen($label), $label);
        }
    }
}
