<?php
declare(strict_types=1);

namespace Tests\Unit\Affiliate;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/community/affiliate/affiliate_functions.php';

/**
 * The commission rate and window new affiliates join on come from .env, with
 * safe defaults when a value is missing or nonsensical.
 */
final class AffiliateTermsTest extends TestCase
{
    private const KEYS = ['AFFILIATE_COMMISSION_RATE', 'AFFILIATE_COMMISSION_MONTHS', 'AFFILIATE_CUSTOMER_TRIAL_DAYS'];

    private array $saved = [];

    protected function setUp(): void
    {
        foreach (self::KEYS as $key) {
            $this->saved[$key] = [$_ENV[$key] ?? null, getenv($key)];
            unset($_ENV[$key]);
            putenv($key);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->saved as $key => [$env, $process]) {
            if ($env === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $env;
            }
            $process === false ? putenv($key) : putenv("$key=$process");
        }
    }

    public function test_defaults_are_half_for_twelve_months(): void
    {
        $this->assertSame(0.5, affiliate_commission_rate());
        $this->assertSame(12, affiliate_commission_months());
    }

    public function test_env_values_are_used(): void
    {
        $_ENV['AFFILIATE_COMMISSION_RATE'] = '0.3';
        $_ENV['AFFILIATE_COMMISSION_MONTHS'] = '24';
        $this->assertSame(0.3, affiliate_commission_rate());
        $this->assertSame(24, affiliate_commission_months());
    }

    public function test_a_rate_outside_zero_to_one_falls_back_to_the_default(): void
    {
        $_ENV['AFFILIATE_COMMISSION_RATE'] = '50';
        $this->assertSame(0.5, affiliate_commission_rate());
        $_ENV['AFFILIATE_COMMISSION_RATE'] = '-0.2';
        $this->assertSame(0.5, affiliate_commission_rate());
        $_ENV['AFFILIATE_COMMISSION_RATE'] = 'half';
        $this->assertSame(0.5, affiliate_commission_rate());
    }

    public function test_zero_and_one_are_allowed_rates(): void
    {
        $_ENV['AFFILIATE_COMMISSION_RATE'] = '0';
        $this->assertSame(0.0, affiliate_commission_rate());
        $_ENV['AFFILIATE_COMMISSION_RATE'] = '1';
        $this->assertSame(1.0, affiliate_commission_rate());
    }

    public function test_a_window_of_zero_or_less_falls_back_to_twelve(): void
    {
        $_ENV['AFFILIATE_COMMISSION_MONTHS'] = '0';
        $this->assertSame(12, affiliate_commission_months());
        $_ENV['AFFILIATE_COMMISSION_MONTHS'] = '-3';
        $this->assertSame(12, affiliate_commission_months());
    }

    public function test_the_customer_trial_defaults_to_thirty_days_and_zero_turns_it_off(): void
    {
        $this->assertSame(30, affiliate_customer_trial_days());
        $_ENV['AFFILIATE_CUSTOMER_TRIAL_DAYS'] = '0';
        $this->assertSame(0, affiliate_customer_trial_days());
        $_ENV['AFFILIATE_CUSTOMER_TRIAL_DAYS'] = '14';
        $this->assertSame(14, affiliate_customer_trial_days());
        $this->assertSame('their first month free', affiliate_customer_offer_label(30));
        $this->assertSame('their first 14 days free', affiliate_customer_offer_label(14));
    }

    public function test_labels_read_naturally(): void
    {
        $this->assertSame('50', affiliate_percent_label(0.5));
        $this->assertSame('37.5', affiliate_percent_label(0.375));
        $this->assertSame('12 months', affiliate_months_label(12));
        $this->assertSame('1 month', affiliate_months_label(1));
    }
}
