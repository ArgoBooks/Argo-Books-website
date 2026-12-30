<?php
declare(strict_types=1);

namespace Tests\Unit\Pricing;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/premium_entitlement.php';

/**
 * The price a subscription's own page shows it is billed at.
 */
final class SubscriptionPriceTextTest extends TestCase
{
    private function row(array $values): array
    {
        return $values + ['amount' => 11.26, 'currency' => 'CAD', 'charged_amount' => null, 'charged_currency' => null, 'price_group' => null, 'plan_tier' => 'premium', 'billing_cycle' => 'monthly'];
    }

    public function test_a_price_with_the_tax_inside_shows_what_the_buyer_pays(): void
    {
        $this->assertSame('€9.00 EUR', premium_subscription_price_text($this->row(['charged_amount' => 7.56, 'charged_currency' => 'EUR', 'price_group' => 'eur_9_90_incl'])));
        $this->assertSame('€90.00 EUR', premium_subscription_price_text($this->row(['charged_amount' => 75.63, 'charged_currency' => 'EUR', 'price_group' => 'eur_9_90_incl', 'billing_cycle' => 'yearly'])));
        $this->assertSame('¥980 JPY', premium_subscription_price_text($this->row(['charged_amount' => 891, 'charged_currency' => 'JPY', 'price_group' => 'jpy_980_9800_incl'])));
        $this->assertSame('R199.00 ZAR', premium_subscription_price_text($this->row(['charged_amount' => 173.04, 'charged_currency' => 'ZAR', 'price_group' => 'zar_99_990_199_1990_incl', 'plan_tier' => 'premium_payroll'])));
    }

    public function test_the_only_group_in_a_currency_is_used_when_none_is_recorded(): void
    {
        $this->assertSame('₹399.00 INR', premium_subscription_price_text($this->row(['charged_amount' => 338.14, 'charged_currency' => 'INR'])));
    }

    public function test_a_price_with_tax_added_on_top_shows_as_charged(): void
    {
        $this->assertSame('$12.00 USD', premium_subscription_price_text($this->row(['charged_amount' => 12, 'charged_currency' => 'USD', 'price_group' => 'usd_12_120_24_240_excl'])));
        $this->assertSame('$15.00 CAD', premium_subscription_price_text($this->row(['amount' => 15])));
    }

    public function test_a_price_whose_group_cannot_be_told_says_it_is_before_tax(): void
    {
        $this->assertSame('€7.56 EUR before tax', premium_subscription_price_text($this->row(['charged_amount' => 7.56, 'charged_currency' => 'EUR'])));
        $this->assertSame('€7.56 EUR before tax', premium_subscription_price_text($this->row(['charged_amount' => 7.56, 'charged_currency' => 'EUR', 'price_group' => 'usd_12_120_24_240_excl'])));
    }
}
