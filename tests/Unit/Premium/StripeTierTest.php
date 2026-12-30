<?php
declare(strict_types=1);

namespace Tests\Unit\Premium;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/premium_stripe.php';

final class StripeTierTest extends TestCase
{
    public function test_payroll_product_is_payroll(): void
    {
        $this->assertSame('premium_payroll', premium_stripe_tier(['product' => 'argo_books_premium_payroll'], 'premium'));
        $this->assertSame('premium_payroll', premium_stripe_tier(['product' => 'argo_books_premium_payroll'], 'premium_payroll_ca'));
    }

    public function test_expanded_product_object_is_read(): void
    {
        $this->assertSame('premium_payroll', premium_stripe_tier(['product' => ['id' => 'argo_books_premium_payroll', 'object' => 'product']], 'premium'));
        $this->assertSame('premium', premium_stripe_tier(['product' => ['id' => 'argo_books_premium', 'object' => 'product']], 'premium_payroll'));
    }

    public function test_premium_product_keeps_canadian_payroll(): void
    {
        $this->assertSame('premium_payroll_ca', premium_stripe_tier(['product' => 'argo_books_premium'], 'premium_payroll_ca'));
    }

    public function test_premium_product_is_premium(): void
    {
        $this->assertSame('premium', premium_stripe_tier(['product' => 'argo_books_premium'], 'premium'));
        $this->assertSame('premium', premium_stripe_tier(['product' => 'argo_books_premium'], 'premium_payroll'));
        $this->assertSame('premium', premium_stripe_tier(['product' => 'argo_books_premium'], 'premium_payroll', 'premium_payroll'));
    }

    public function test_premium_product_keeps_the_canadian_payroll_its_key_records(): void
    {
        $this->assertSame('premium_payroll_ca', premium_stripe_tier(['product' => 'argo_books_premium'], 'premium_payroll', 'premium_payroll_ca'));
        $this->assertSame('premium_payroll', premium_stripe_tier(['product' => 'argo_books_premium_payroll'], 'premium_payroll_ca', 'premium_payroll_ca'));
    }

    public function test_checkout_opened_before_the_payroll_plan_keeps_canadian_payroll(): void
    {
        $this->assertSame('premium_payroll_ca', premium_checkout_tier(['argo_product' => 'premium'], ['product' => 'argo_books_premium']));
        $this->assertSame('premium_payroll_ca', premium_checkout_tier(['argo_plan' => ''], ['product' => 'argo_books_premium']));
    }

    public function test_checkout_naming_its_plan_gets_that_plan(): void
    {
        $this->assertSame('premium', premium_checkout_tier(['argo_plan' => 'premium'], ['product' => 'argo_books_premium']));
        $this->assertSame('premium_payroll', premium_checkout_tier(['argo_plan' => 'premium_payroll'], ['product' => 'argo_books_premium_payroll']));
        $this->assertSame('premium_payroll', premium_checkout_tier([], ['product' => 'argo_books_premium_payroll']));
    }

    public function test_checkout_plan_only_accepts_payroll(): void
    {
        $this->assertSame('premium_payroll', premium_checkout_plan('premium_payroll'));
        $this->assertSame('premium', premium_checkout_plan('premium'));
        $this->assertSame('premium', premium_checkout_plan('premium_payroll_ca'));
        $this->assertSame('premium', premium_checkout_plan('PREMIUM_PAYROLL'));
        $this->assertSame('premium', premium_checkout_plan(''));
        $this->assertSame('premium', premium_checkout_plan(null));
    }
}
