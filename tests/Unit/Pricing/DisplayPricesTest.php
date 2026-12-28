<?php
declare(strict_types=1);

namespace Tests\Unit\Pricing;

use PHPUnit\Framework\TestCase;

/**
 * The Premium prices a visitor sees for their country, worked out from fixed exchange rates so no database is read.
 */
final class DisplayPricesTest extends TestCase
{
    private const RATES = ['USD' => 1.0, 'CAD' => 1.37, 'INR' => 85.0, 'JPY' => 150.0, 'EUR' => 0.92];

    public function test_india_pays_its_own_rupee_prices_with_gst_included(): void
    {
        $prices = premium_display_prices('IN', self::RATES);

        $this->assertSame('INR', $prices['currency']);
        $this->assertSame('₹', $prices['symbol']);
        $this->assertTrue($prices['exact']);
        $this->assertTrue($prices['tax_included']);
        $this->assertSame(399.0, $prices['premium_monthly_price']);
        $this->assertSame(3999.0, $prices['premium_yearly_price']);
        $this->assertSame(799.0, $prices['premium_payroll_monthly_price']);
        $this->assertSame(7999.0, $prices['premium_payroll_yearly_price']);
        $this->assertSame(1589.0, $prices['yearly_savings']);
        $this->assertSame(333.25, $prices['premium_yearly_per_month']);
        $this->assertSame(15.0, $prices['cad']['premium_monthly_price']);
    }

    public function test_india_keeps_its_prices_without_any_exchange_rate(): void
    {
        $this->assertSame(399.0, premium_display_prices('in', [])['premium_monthly_price']);
    }

    public function test_canada_sees_the_cad_prices(): void
    {
        $prices = premium_display_prices('CA', self::RATES);

        $this->assertSame('CAD', $prices['currency']);
        $this->assertTrue($prices['exact']);
        $this->assertFalse($prices['tax_included']);
        $this->assertSame(15.0, $prices['premium_monthly_price']);
        $this->assertSame(150.0, $prices['premium_yearly_price']);
        $this->assertSame(30.0, $prices['premium_payroll_monthly_price']);
        $this->assertSame(300.0, $prices['premium_payroll_yearly_price']);
        $this->assertSame(60.0, $prices['yearly_savings']);
        $this->assertSame(12.5, $prices['premium_yearly_per_month']);
    }

    public function test_an_unknown_country_sees_the_cad_prices(): void
    {
        foreach ([null, '', 'XX'] as $country) {
            $prices = premium_display_prices($country, self::RATES);
            $this->assertSame('CAD', $prices['currency']);
            $this->assertTrue($prices['exact']);
            $this->assertSame(15.0, $prices['premium_monthly_price']);
        }
    }

    public function test_a_currency_with_no_rate_sees_the_cad_prices(): void
    {
        $prices = premium_display_prices('GB', self::RATES);

        $this->assertSame('CAD', $prices['currency']);
        $this->assertSame('$', $prices['symbol']);
        $this->assertTrue($prices['exact']);
        $this->assertSame(150.0, $prices['premium_yearly_price']);
    }

    public function test_another_country_sees_the_converted_price_plus_three_percent_in_whole_units(): void
    {
        $prices = premium_display_prices('US', self::RATES);

        $this->assertSame('USD', $prices['currency']);
        $this->assertSame('$', $prices['symbol']);
        $this->assertFalse($prices['exact']);
        $this->assertFalse($prices['tax_included']);
        // 15 / 1.37 * 1.03 = 11.28, and so on for the rest.
        $this->assertSame(11.0, $prices['premium_monthly_price']);
        $this->assertSame(113.0, $prices['premium_yearly_price']);
        $this->assertSame(23.0, $prices['premium_payroll_monthly_price']);
        $this->assertSame(226.0, $prices['premium_payroll_yearly_price']);
        $this->assertSame(45.0, $prices['yearly_savings']);
        $this->assertSame(9.0, $prices['premium_yearly_per_month']);
        $this->assertSame(19.0, $prices['premium_payroll_yearly_per_month']);
        $this->assertSame(150.0, $prices['cad']['premium_yearly_price']);
    }

    public function test_a_converted_price_from_a_thousand_up_keeps_three_significant_figures(): void
    {
        $prices = premium_display_prices('JP', self::RATES);

        $this->assertSame('JPY', $prices['currency']);
        $this->assertFalse($prices['exact']);
        // 15 / 1.37 * 150 * 1.03 = 1,691.6
        $this->assertSame(1690.0, $prices['premium_monthly_price']);
        $this->assertSame(16900.0, $prices['premium_yearly_price']);
        $this->assertSame(3380.0, $prices['premium_payroll_monthly_price']);
        $this->assertSame(33800.0, $prices['premium_payroll_yearly_price']);
        $this->assertSame(6770.0, $prices['yearly_savings']);
    }

    public function test_the_rounding_rule(): void
    {
        $this->assertSame(11.0, premium_round_local(11.49));
        $this->assertSame(12.0, premium_round_local(11.5));
        $this->assertSame(1000.0, premium_round_local(999.6));
        $this->assertSame(1000.0, premium_round_local(1000.0));
        $this->assertSame(1240.0, premium_round_local(1235.0));
        $this->assertSame(98800.0, premium_round_local(98765.0));
        $this->assertSame(1230000.0, premium_round_local(1234567.0));
    }

    public function test_an_amount_in_rupees_converts_to_cad_at_the_days_rate(): void
    {
        $this->assertSame(6.43, pricing_to_cad(399.0, 'INR', self::RATES));
        $this->assertSame(15.0, pricing_to_cad(15.0, 'cad', []));
        $this->assertNull(pricing_to_cad(399.0, 'INR', ['USD' => 1.0]));
    }

    public function test_the_plan_price_in_rupees(): void
    {
        $this->assertSame(7999.0, premium_plan_price('premium_payroll', 'yearly', 'INR'));
        $this->assertSame(399.0, premium_plan_price('premium', 'monthly', 'inr'));
        $this->assertSame(15.0, premium_plan_price('premium', 'monthly', 'USD'));
    }
}
