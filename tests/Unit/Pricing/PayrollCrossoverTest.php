<?php
declare(strict_types=1);

namespace Tests\Unit\Pricing;

use PHPUnit\Framework\TestCase;

final class PayrollCrossoverTest extends TestCase
{
    public function test_counts_headcounts_that_cost_less(): void
    {
        // Wagepoint Lite against $30: $24 at one person, $28 at two, $32 at three.
        $this->assertSame(2, payroll_cheaper_up_to(20, 4, 30));
    }

    public function test_equal_price_is_not_cheaper(): void
    {
        $this->assertSame(1, payroll_cheaper_up_to(20, 5, 30));
    }

    public function test_base_at_or_above_the_flat_price_is_never_cheaper(): void
    {
        $this->assertSame(0, payroll_cheaper_up_to(40, 6, 30));
        $this->assertSame(0, payroll_cheaper_up_to(30, 0, 30));
    }

    public function test_no_per_employee_fee_below_the_flat_price_has_no_crossover(): void
    {
        $this->assertNull(payroll_cheaper_up_to(20, 0, 30));
    }

    public function test_crossover_past_the_cap_is_null(): void
    {
        $this->assertNull(payroll_cheaper_up_to(0, 0.01, 30, 500));
        $this->assertSame(9, payroll_cheaper_up_to(0, 3, 30, 500));
    }
}
