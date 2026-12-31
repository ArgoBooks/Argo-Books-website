<?php
declare(strict_types=1);

namespace Tests\Unit\Pricing;

use PHPUnit\Framework\TestCase;

/**
 * The table of Premium prices set in each country's own currency, and the price groups and checkout prices built from it.
 */
final class LocalPriceTableTest extends TestCase
{
    /** The currencies Stripe lets a Canadian account charge in, from https://docs.stripe.com/currencies. */
    private const STRIPE_CURRENCIES = 'USD AED AFN ALL AMD ANG AOA ARS AUD AWG AZN BAM BBD BDT BIF BMD BND BOB BRL BSD BWP BYN BZD CAD CDF CHF CLP CNY COP CRC CVE CZK DJF DKK DOP DZD EGP ETB EUR FJD FKP GBP GEL GIP GMD GNF GTQ GYD HKD HNL HTG HUF IDR ILS INR ISK JMD JPY KES KGS KHR KMF KRW KYD KZT LAK LBP LKR LRD LSL MAD MDL MGA MKD MMK MNT MOP MUR MVR MWK MXN MYR MZN NAD NGN NIO NOK NPR NZD PAB PEN PGK PHP PKR PLN PYG QAR RON RSD RUB RWF SAR SBD SCR SEK SGD SHP SLE SOS SRD STD SZL THB TJS TOP TRY TTD TWD TZS UAH UGX UYU UZS VND VUV WST XAF XCD XCG XOF XPF YER ZAR ZMW';

    /** Rows other than Canada's, whose amounts come from the CAD prices in the environment. */
    private function localRows(): array
    {
        return array_filter(premium_local_price_table(), fn(array $row) => $row['currency'] !== 'CAD');
    }

    public function test_every_price_is_a_whole_amount_and_a_year_costs_less_than_twelve_months(): void
    {
        foreach ($this->localRows() as $country => $row) {
            foreach (['monthly', 'yearly', 'payroll_monthly', 'payroll_yearly'] as $key) {
                if (!isset($row[$key])) {
                    continue;
                }
                $this->assertGreaterThan(0, $row[$key], "$country $key");
                $this->assertEquals(floor($row[$key]), $row[$key], "$country $key is not a whole amount");
            }
            $this->assertLessThan($row['monthly'] * 12, $row['yearly'], $country);
            $this->assertGreaterThan($row['monthly'], $row['yearly'], $country);
            $this->assertIsBool($row['tax_included'], $country);
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $row['set_on'], $country);
        }
    }

    public function test_every_currency_can_be_charged_by_stripe(): void
    {
        $chargeable = explode(' ', self::STRIPE_CURRENCIES);
        foreach (premium_local_price_table() as $country => $row) {
            $this->assertContains($row['currency'], $chargeable, "$country is priced in a currency Stripe can't charge");
        }
    }

    /** cad_at_set is the monthly price in CAD at the rate on the day it was set, so this holds the floor at that rate. */
    public function test_no_price_is_under_about_five_dollars_cad_a_month(): void
    {
        foreach ($this->localRows() as $country => $row) {
            $this->assertGreaterThanOrEqual(5.0, $row['cad_at_set'], $country);
        }
    }

    public function test_only_the_payroll_countries_have_a_payroll_price_of_their_own(): void
    {
        foreach ($this->localRows() as $country => $row) {
            $payroll = in_array($country, PREMIUM_PAYROLL_COUNTRIES, true);
            $this->assertSame($payroll, isset($row['payroll_monthly'], $row['payroll_yearly']), $country);
            if ($payroll) {
                $this->assertGreaterThan($row['monthly'], $row['payroll_monthly'], $country);
                $this->assertLessThan($row['payroll_monthly'] * 12, $row['payroll_yearly'], $country);
            }
        }
        $this->assertSame([799, 7999], [premium_local_price_table()['IN']['payroll_monthly'], premium_local_price_table()['IN']['payroll_yearly']]);
        $this->assertSame([199, 1990], [premium_local_price_table()['ZA']['payroll_monthly'], premium_local_price_table()['ZA']['payroll_yearly']]);
        $this->assertSame([24, 240], [premium_local_price_table()['SG']['payroll_monthly'], premium_local_price_table()['SG']['payroll_yearly']]);
        $this->assertSame([20, 200], [premium_local_price_table()['IE']['payroll_monthly'], premium_local_price_table()['IE']['payroll_yearly']]);
    }

    public function test_payroll_is_offered_only_in_the_payroll_countries(): void
    {
        foreach (PREMIUM_PAYROLL_COUNTRIES as $country) {
            $this->assertTrue(premium_payroll_offered_in($country), $country);
        }
        $this->assertTrue(premium_payroll_offered_in('za'));
        $this->assertTrue(premium_payroll_offered_in(null));
        $this->assertTrue(premium_payroll_offered_in(''));
        $this->assertFalse(premium_payroll_offered_in('DE'));
        $this->assertFalse(premium_payroll_offered_in('PR'));
        $this->assertFalse(premium_payroll_offered_in('CN'));
    }

    public function test_a_country_taken_off_the_payroll_list_loses_its_payroll_price(): void
    {
        $groups = premium_build_price_groups(premium_local_price_table(), ['CA', 'US', 'IN', 'SG']);

        $this->assertArrayNotHasKey('zar_99_990_199_1990_incl', $groups);
        $this->assertSame(['ZA'], $groups['zar_99_990_incl']['countries']);
        $this->assertNull($groups['zar_99_990_incl']['payroll_monthly']);
        $this->assertSame(24.0, $groups['sgd_12_120_24_240_incl']['payroll_monthly']);
        $this->assertArrayNotHasKey('eur_10_100_20_200_incl', $groups);
        $this->assertSame(['IE', 'LU'], $groups['eur_10_100_incl']['countries']);
        $this->assertSame(premium_price_groups(), premium_build_price_groups(premium_local_price_table(), PREMIUM_PAYROLL_COUNTRIES));
    }

    public function test_each_currency_has_at_most_one_payroll_price(): void
    {
        $currencies = [];
        foreach (premium_price_groups() as $group) {
            if ($group['payroll_monthly'] !== null) {
                $this->assertNotContains($group['currency'], $currencies);
                $currencies[] = $group['currency'];
            }
        }
        $this->assertContains('CAD', $currencies);
    }

    public function test_a_euro_subscriber_anywhere_takes_payroll_from_irelands_price(): void
    {
        $group = premium_payroll_price_group('EUR');
        $this->assertSame('eur_10_100_20_200_incl', $group['key']);
        $this->assertSame(['IE'], $group['countries']);
        $this->assertSame([20.0, 200.0], [premium_group_price($group, 'premium_payroll', 'monthly'), premium_group_price($group, 'premium_payroll', 'yearly')]);
        $this->assertNull(premium_payroll_price_group('GBP'));
    }

    public function test_countries_premium_is_not_sold_in_have_no_price(): void
    {
        foreach (PREMIUM_UNSOLD_COUNTRIES as $country) {
            $this->assertArrayNotHasKey($country, premium_local_price_table());
            $this->assertFalse(premium_sold_in($country));
            $this->assertFalse(premium_sold_in(strtolower($country)));
        }
        $this->assertContains('CN', PREMIUM_UNSOLD_COUNTRIES);
        $this->assertContains('RU', PREMIUM_UNSOLD_COUNTRIES);
        $this->assertTrue(premium_sold_in('UA'));
        $this->assertTrue(premium_sold_in(null));
    }

    public function test_countries_with_the_same_prices_share_a_group(): void
    {
        $this->assertSame('eur_9_90_incl', premium_country_price_group('DE')['key']);
        $this->assertSame('eur_9_90_incl', premium_country_price_group('at')['key']);
        $this->assertSame('eur_10_100_incl', premium_country_price_group('LU')['key']);
        $this->assertSame('eur_10_100_20_200_incl', premium_country_price_group('IE')['key']);
        $this->assertSame('eur_5_50_incl', premium_country_price_group('BG')['key']);
        $this->assertSame('usd_5_50_incl', premium_country_price_group('GH')['key']);
        $this->assertSame('usd_5_50_incl', premium_country_price_group('ZW')['key']);
        $this->assertSame('usd_12_120_24_240_excl', premium_country_price_group('US')['key']);
        $this->assertSame('usd_9_90_excl', premium_country_price_group('PR')['key']);
        $this->assertSame('inr_399_3999_799_7999_incl', premium_country_price_group('IN')['key']);
        $this->assertSame('cad', premium_country_price_group('CA')['key']);
        $this->assertNull(premium_country_price_group('EG'));
        $this->assertNull(premium_country_price_group('CN'));
        $this->assertNull(premium_country_price_group(null));
    }

    public function test_every_country_is_in_exactly_one_group(): void
    {
        $seen = [];
        foreach (premium_price_groups() as $key => $group) {
            $this->assertSame($key, $group['key']);
            foreach ($group['countries'] as $country) {
                $this->assertArrayNotHasKey($country, $seen, "$country is in two groups");
                $seen[$country] = $key;
            }
        }
        $this->assertEqualsCanonicalizing(array_keys(premium_local_price_table()), array_keys($seen));
    }

    public function test_the_checkout_charges_a_countrys_own_group_in_its_currency(): void
    {
        $de = premium_checkout_price('DE', 'premium');
        $this->assertSame('eur_9_90_incl', $de['group']['key']);
        $this->assertSame('EUR', $de['currency']);

        $us = premium_checkout_price('US', 'premium_payroll');
        $this->assertSame('usd_12_120_24_240_excl', $us['group']['key']);
        $this->assertSame('USD', $us['currency']);
    }

    public function test_the_checkout_takes_payroll_from_the_countrys_own_price_or_else_cad(): void
    {
        $us = premium_checkout_price('US', 'premium_payroll');
        $this->assertSame('usd_12_120_24_240_excl', $us['group']['key']);
        $this->assertSame('USD', $us['currency']);

        $ie = premium_checkout_price('IE', 'premium_payroll');
        $this->assertSame('eur_10_100_20_200_incl', $ie['group']['key']);
        $this->assertSame('EUR', $ie['currency']);

        foreach (['PR', 'DE', 'MX'] as $country) {
            $checkout = premium_checkout_price($country, 'premium_payroll');
            $this->assertSame('cad', $checkout['group']['key'], $country);
            $this->assertNull($checkout['currency'], $country);
        }
    }

    public function test_the_checkout_charges_cad_without_naming_a_currency_elsewhere(): void
    {
        foreach (['CA', 'EG', 'HK', null] as $country) {
            $checkout = premium_checkout_price($country, 'premium');
            $this->assertSame('cad', $checkout['group']['key'], (string) $country);
            $this->assertNull($checkout['currency'], (string) $country);
        }
    }
}
