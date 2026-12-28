<?php
declare(strict_types=1);

namespace Tests\Unit\Premium;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/premium_stripe.php';

/**
 * The share of a rupee subscription's last payment that a plan change refunds when it ends that subscription early.
 */
final class UnusedRefundTest extends TestCase
{
    private const START = 1767225600;
    private const END = 1769904000;

    private static function stopped(?int $endedAt): array
    {
        return [
            'ended_at' => $endedAt,
            'items' => ['data' => [['current_period_start' => self::START, 'current_period_end' => self::END]]],
        ];
    }

    public function test_the_time_left_in_the_period_is_refunded(): void
    {
        $halfway = intdiv(self::START + self::END, 2);

        $this->assertSame(19950, premium_unused_refund(self::stopped($halfway), ['amount_paid' => 39900]));
    }

    public function test_a_part_of_the_smallest_unit_is_rounded_down(): void
    {
        // 39900 * (2678400 - 1000) / 2678400 = 39885.1
        $this->assertSame(39885, premium_unused_refund(self::stopped(self::START + 1000), ['amount_paid' => 39900]));
    }

    public function test_a_subscription_ended_as_its_period_began_keeps_one_paisa_charged(): void
    {
        $this->assertSame(39899, premium_unused_refund(self::stopped(self::START), ['amount_paid' => 39900]));
    }

    public function test_an_earlier_refund_of_the_same_payment_is_taken_into_account(): void
    {
        $halfway = intdiv(self::START + self::END, 2);

        $this->assertSame(899, premium_unused_refund(self::stopped($halfway), ['amount_paid' => 39900], 39000));
        $this->assertSame(0, premium_unused_refund(self::stopped($halfway), ['amount_paid' => 39900], 39899));
        $this->assertSame(0, premium_unused_refund(self::stopped($halfway), ['amount_paid' => 39900], 39900));
    }

    public function test_nothing_is_refunded_for_a_free_trial_or_a_finished_period(): void
    {
        $this->assertSame(0, premium_unused_refund(self::stopped(self::START + 100), ['amount_paid' => 0]));
        $this->assertSame(0, premium_unused_refund(self::stopped(self::END), ['amount_paid' => 39900]));
        $this->assertSame(0, premium_unused_refund(['ended_at' => self::START + 100], ['amount_paid' => 39900]));
    }
}
