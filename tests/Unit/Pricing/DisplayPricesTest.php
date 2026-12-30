<?php
declare(strict_types=1);

namespace Tests\Unit\Pricing;

use PHPUnit\Framework\TestCase;

/**
 * The Premium prices a visitor sees for their country, worked out from fixed exchange rates so no database is read.
 */
final class DisplayPricesTest extends TestCase
{
    private const RATES = ['USD' => 1.0, 'CAD' => 1.37, 'INR' => 85.0, 'JPY' => 150.0, 'EUR' => 0.92, 'HKD' => 7.8, 'EGP' => 50.0, 'NGN' => 1500.0, 'AUD' => 1.5];

    public function test_india_pays_its_own_rupee_prices_with_gst_included(): void
    {
        $prices = premium_display_prices('IN', self::RATES);

        $this->assertSame('INR', $prices['currency']);
        $this->assertSame('₹', $prices['symbol']);
        $this->assertTrue($prices['exact']);
        $this->assertTrue($prices['tax_included']);
        $this->assertSame('GST included', $prices['tax_note']);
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
        $this->assertSame('Sales tax added at checkout', $prices['tax_note']);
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

    public function test_a_country_with_its_own_price_pays_it_whatever_the_rate(): void
    {
        $prices = premium_display_prices('DE', self::RATES);

        $this->assertSame('EUR', $prices['currency']);
        $this->assertSame('€', $prices['symbol']);
        $this->assertTrue($prices['exact']);
        $this->assertTrue($prices['tax_included']);
        $this->assertSame('VAT included', $prices['tax_note']);
        $this->assertSame(9.0, $prices['premium_monthly_price']);
        $this->assertSame(90.0, $prices['premium_yearly_price']);
        $this->assertSame(7.5, $prices['premium_yearly_per_month']);
        $this->assertSame(9.0, premium_display_prices('de', [])['premium_monthly_price']);
    }

    public function test_payroll_where_only_premium_has_a_local_price_is_the_cad_price_converted(): void
    {
        $payroll = premium_display_prices('DE', self::RATES)['plans']['premium_payroll'];

        $this->assertSame('EUR', $payroll['currency']);
        $this->assertFalse($payroll['exact']);
        // 30 / 1.37 * 0.92 * 1.03 = 20.75
        $this->assertSame(21.0, $payroll['monthly']);
        $this->assertSame(30.0, $payroll['cad_monthly']);
        // Stripe adds VAT on top of a converted CAD price.
        $this->assertSame('VAT added at checkout', $payroll['tax_note']);
        $this->assertFalse($payroll['tax_included']);
    }

    public function test_each_plan_carries_its_own_exactness_and_tax_note(): void
    {
        $prices = premium_display_prices('AU', self::RATES);

        $this->assertTrue($prices['plans']['premium']['exact']);
        $this->assertSame('GST included', $prices['plans']['premium']['tax_note']);
        $this->assertFalse($prices['plans']['premium_payroll']['exact']);
        $this->assertSame('GST added at checkout', $prices['plans']['premium_payroll']['tax_note']);
        // Older app versions read only the top level, which describes Premium.
        $this->assertTrue($prices['exact']);
        $this->assertSame('GST included', $prices['tax_note']);
        $this->assertSame(19.0, $prices['premium_monthly_price']);
        $this->assertSame(34.0, $prices['premium_payroll_monthly_price']);
    }

    public function test_a_converted_premium_price_keeps_no_note_at_the_top_level(): void
    {
        $prices = premium_display_prices('HK', self::RATES);

        $this->assertNull($prices['tax_note']);
        $this->assertSame('Tax added at checkout', $prices['plans']['premium']['tax_note']);
    }

    public function test_payroll_stays_in_cad_where_stripe_does_not_convert_it(): void
    {
        $prices = premium_display_prices('NG', self::RATES);

        $this->assertSame('NGN', $prices['currency']);
        $this->assertSame(4900.0, $prices['premium_monthly_price']);
        $this->assertSame('CAD', $prices['plans']['premium_payroll']['currency']);
        $this->assertTrue($prices['plans']['premium_payroll']['exact']);
        $this->assertSame(30.0, $prices['plans']['premium_payroll']['monthly']);
        // The app reads one currency, so it gets no payroll price it can't be charged in.
        $this->assertSame(0.0, $prices['premium_payroll_monthly_price']);
        $this->assertFalse($prices['payroll_exact']);
    }

    public function test_the_us_pays_its_own_prices_for_both_plans_with_tax_added(): void
    {
        $prices = premium_display_prices('US', self::RATES);

        $this->assertSame('USD', $prices['currency']);
        $this->assertTrue($prices['exact']);
        $this->assertFalse($prices['tax_included']);
        $this->assertSame('Sales tax added at checkout', $prices['tax_note']);
        $this->assertSame(12.0, $prices['premium_monthly_price']);
        $this->assertSame(120.0, $prices['premium_yearly_price']);
        $this->assertSame(24.0, $prices['premium_payroll_monthly_price']);
        $this->assertSame(240.0, $prices['premium_payroll_yearly_price']);
        $this->assertTrue($prices['payroll_exact']);
        $this->assertSame(48.0, $prices['yearly_savings']);
        $this->assertSame(10.0, $prices['premium_yearly_per_month']);
    }

    public function test_a_country_without_a_payroll_price_buys_it_in_the_same_currency_where_one_exists(): void
    {
        $prices = premium_display_prices('PR', self::RATES);

        $this->assertSame(9.0, $prices['premium_monthly_price']);
        $this->assertSame('USD', $prices['plans']['premium_payroll']['currency']);
        $this->assertTrue($prices['plans']['premium_payroll']['exact']);
        $this->assertSame(24.0, $prices['premium_payroll_monthly_price']);
        // Stripe collects no tax in Puerto Rico, so no note is shown.
        $this->assertNull($prices['tax_note']);
    }

    public function test_a_zero_decimal_currency_shows_its_per_month_price_in_whole_units(): void
    {
        $prices = premium_display_prices('JP', self::RATES);

        $this->assertSame('JPY', $prices['currency']);
        $this->assertTrue($prices['exact']);
        $this->assertSame(980.0, $prices['premium_monthly_price']);
        $this->assertSame(817.0, $prices['premium_yearly_per_month']);
        $this->assertSame('Consumption tax included', $prices['tax_note']);
    }

    public function test_a_country_stripe_converts_for_sees_the_cad_price_converted_plus_three_percent(): void
    {
        $prices = premium_display_prices('HK', self::RATES);

        $this->assertSame('HKD', $prices['currency']);
        $this->assertSame('HK$', $prices['symbol']);
        $this->assertFalse($prices['exact']);
        $this->assertFalse($prices['tax_included']);
        $this->assertNull($prices['tax_note']);
        // 15 / 1.37 * 7.8 * 1.03 = 87.96, and so on for the rest.
        $this->assertSame(88.0, $prices['premium_monthly_price']);
        $this->assertSame(880.0, $prices['premium_yearly_price']);
        $this->assertSame(176.0, $prices['premium_payroll_monthly_price']);
        $this->assertSame(1760.0, $prices['premium_payroll_yearly_price']);
        $this->assertSame(352.0, $prices['yearly_savings']);
        $this->assertSame(73.0, $prices['premium_yearly_per_month']);
        $this->assertSame(150.0, $prices['cad']['premium_yearly_price']);
    }

    public function test_a_country_stripe_converts_for_sees_cad_without_a_rate(): void
    {
        $prices = premium_display_prices('HK', ['USD' => 1.0, 'CAD' => 1.37]);

        $this->assertSame('CAD', $prices['currency']);
        $this->assertSame('$', $prices['symbol']);
        $this->assertTrue($prices['exact']);
        $this->assertSame(150.0, $prices['premium_yearly_price']);
    }

    public function test_a_country_stripe_does_not_convert_for_sees_cad_even_with_a_rate(): void
    {
        $prices = premium_display_prices('EG', self::RATES);

        $this->assertSame('CAD', $prices['currency']);
        $this->assertTrue($prices['exact']);
        $this->assertSame(15.0, $prices['premium_monthly_price']);
        $this->assertSame('Tax added at checkout', $prices['tax_note']);
    }

    public function test_a_country_where_premium_is_not_sold(): void
    {
        foreach (['CN', 'RU', 'ir'] as $country) {
            $prices = premium_display_prices($country, self::RATES);
            $this->assertFalse($prices['sellable'], $country);
            $this->assertSame('CAD', $prices['currency'], $country);
        }
        $this->assertTrue(premium_display_prices('DE', self::RATES)['sellable']);
        $this->assertTrue(premium_display_prices(null, self::RATES)['sellable']);
    }

    public function test_the_tax_note_only_shows_where_stripe_collects_the_tax(): void
    {
        $this->assertNull(premium_tax_note('AE', true));
        $this->assertNull(premium_tax_note('BR', true));
        $this->assertNull(premium_tax_note(null, false));
        $this->assertSame('GST included', premium_tax_note('AU', true));
        $this->assertSame('VAT added at checkout', premium_tax_note('PL', false));
    }

    public function test_prices_are_written_the_way_each_currency_writes_them(): void
    {
        $this->assertSame('€9', premium_money(9, 'EUR'));
        $this->assertSame('19 zł', premium_money(19, 'PLN'));
        $this->assertSame('¥9,800', premium_money(9800, 'JPY'));
        $this->assertSame('R1,990', premium_money(1990, 'ZAR'));
        $this->assertSame('€90 EUR', premium_money_with_code(90, 'EUR'));
        $this->assertSame('190 zł', premium_money_with_code(190, 'PLN'));
        $this->assertSame('CHF 120', premium_money_with_code(120, 'CHF'));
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

    public function test_the_plan_price_is_in_cad(): void
    {
        $this->assertSame(300.0, premium_plan_price('premium_payroll', 'yearly'));
        $this->assertSame(15.0, premium_plan_price('premium', 'monthly'));
    }
}
