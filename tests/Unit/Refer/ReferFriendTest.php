<?php
declare(strict_types=1);

namespace Tests\Unit\Refer;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/refer_friend.php';
require_once PROJECT_ROOT . '/premium_stripe.php';

final class ReferFriendTest extends TestCase
{
    public function test_a_new_code_is_six_easy_to_read_characters(): void
    {
        for ($i = 0; $i < 50; $i++) {
            $code = refer_generate_code();
            $this->assertMatchesRegularExpression('/^[abcdefghjkmnpqrstuvwxyz23456789]{6}$/', $code);
        }
    }

    public function test_a_taken_code_is_never_handed_out(): void
    {
        $seen = [];
        $code = refer_generate_code(function (string $candidate) use (&$seen): bool {
            $seen[] = $candidate;
            return count($seen) < 3;
        });
        $this->assertCount(3, $seen);
        $this->assertSame($seen[2], $code);
    }

    public function test_generating_gives_up_when_every_code_is_taken(): void
    {
        $this->expectException(\RuntimeException::class);
        refer_generate_code(fn(string $code): bool => true);
    }

    public function test_a_pasted_code_is_trimmed_and_lower_cased(): void
    {
        $this->assertSame('k7q2mx', refer_normalize_code(' K7Q2MX '));
        $this->assertNull(refer_normalize_code('k7q2m'));
        $this->assertNull(refer_normalize_code('k7q2mx1'));
        $this->assertNull(refer_normalize_code('k7q-mx'));
        $this->assertNull(refer_normalize_code(null));
    }

    public function test_the_link_carries_only_the_code(): void
    {
        $this->assertMatchesRegularExpression('#^[a-z0-9.\-]+(:\d+)?/f/k7q2mx$#', refer_display_link('k7q2mx'));
        $this->assertStringEndsWith('/f/k7q2mx', refer_full_url('k7q2mx'));
        $this->assertStringEndsWith('/legal/referral-terms.php', refer_terms_url());
    }

    public function test_months_are_added_by_the_calendar(): void
    {
        $at = fn(string $day): int => strtotime($day . ' UTC');
        $this->assertSame($at('2027-03-20 10:00:00'), refer_add_months($at('2027-01-20 10:00:00'), 2));
        $this->assertSame($at('2028-01-05 00:00:00'), refer_add_months($at('2027-12-05 00:00:00'), 1));
    }

    public function test_a_month_that_is_too_short_lands_on_its_last_day(): void
    {
        $at = fn(string $day): int => strtotime($day . ' UTC');
        $this->assertSame($at('2027-02-28 08:00:00'), refer_add_months($at('2027-01-31 08:00:00'), 1));
        $this->assertSame($at('2028-02-29 08:00:00'), refer_add_months($at('2028-01-31 08:00:00'), 1));
        $this->assertSame($at('2027-04-30 08:00:00'), refer_add_months($at('2027-01-31 08:00:00'), 3));
    }

    public function test_the_next_payment_is_the_later_of_the_trial_end_and_the_period_end(): void
    {
        $sub = ['trial_end' => null, 'items' => ['data' => [['current_period_end' => 2000]]]];
        $this->assertSame(2000, refer_next_payment($sub));
        $this->assertSame(3000, refer_next_payment(['trial_end' => 3000] + $sub));
    }

    public function test_only_a_running_subscription_can_have_its_payment_moved(): void
    {
        $sub = [
            'status' => 'active',
            'cancel_at_period_end' => false,
            'cancel_at' => null,
            'schedule' => null,
            'trial_end' => null,
            'items' => ['data' => [['current_period_end' => time() + 86400]]],
        ];
        $this->assertTrue(refer_stripe_can_move($sub));
        $this->assertTrue(refer_stripe_can_move(['status' => 'trialing'] + $sub));
        $this->assertFalse(refer_stripe_can_move(['status' => 'past_due'] + $sub));
        $this->assertFalse(refer_stripe_can_move(['cancel_at_period_end' => true] + $sub));
        $this->assertFalse(refer_stripe_can_move(['cancel_at' => time() + 3600] + $sub));
        $this->assertFalse(refer_stripe_can_move(['schedule' => 'sub_sched_1'] + $sub));
        $this->assertFalse(refer_stripe_can_move(['items' => ['data' => [['current_period_end' => time() - 60]]]] + $sub));
    }

    public function test_a_friend_on_their_free_month(): void
    {
        $view = refer_friend_view($this->friend(['free_month_ends_at' => '2027-02-08 09:00:00']), 30, '2027-01-14 12:00:00');
        $this->assertSame('free_month', $view['status']);
        $this->assertSame('2027-01-09', $view['joined']);
        $this->assertSame('2027-02-08', $view['free_month_until']);
    }

    public function test_a_friend_whose_free_month_ended_without_paying(): void
    {
        $view = refer_friend_view($this->friend(['free_month_ends_at' => '2027-01-10 09:00:00']), 30, '2027-01-14 12:00:00');
        $this->assertSame('not_paying', $view['status']);
        $this->assertSame('2027-01-10', $view['free_month_until']);
    }

    public function test_a_paying_friend_shows_when_the_month_comes(): void
    {
        $view = refer_friend_view($this->friend(['first_paid_at' => '2027-01-01 09:00:00']), 30, '2027-01-14 12:00:00');
        $this->assertSame('paying', $view['status']);
        $this->assertSame('2027-01-01', $view['paying_since']);
        $this->assertSame('2027-01-31', $view['month_on']);
    }

    public function test_a_friend_who_earned_a_month(): void
    {
        $view = refer_friend_view($this->friend([
            'first_paid_at' => '2026-12-06 09:00:00',
            'paid_at' => '2026-12-06 09:00:00',
            'earned_at' => '2027-01-05 05:20:00',
        ]), 30, '2027-01-14 12:00:00');
        $this->assertSame('month_earned', $view['status']);
        $this->assertSame('2026-12-06', $view['paying_since']);
        $this->assertSame('2027-01-05', $view['month_on']);
    }

    public function test_a_friend_who_was_the_sharer_earns_nothing(): void
    {
        $view = refer_friend_view($this->friend(['first_paid_at' => '2026-12-06 09:00:00', 'refused' => 'self']), 30, '2027-01-14 12:00:00');
        $this->assertSame('no_month', $view['status']);
        $this->assertNull($view['free_month_until']);
    }

    public function test_one_batch_of_moved_months(): void
    {
        $from = strtotime('2027-01-20 UTC');
        $to = strtotime('2027-03-20 UTC');
        $rows = [['moved_from_ts' => $from, 'moved_to_ts' => $to], ['moved_from_ts' => $from, 'moved_to_ts' => $to]];
        $this->assertSame([2, $from, $to], refer_moved_chain($rows, strtotime('2027-01-14 UTC')));
    }

    public function test_a_later_batch_carries_the_earlier_one_with_it(): void
    {
        $jan = strtotime('2027-01-20 UTC');
        $feb = strtotime('2027-02-20 UTC');
        $apr = strtotime('2027-04-20 UTC');
        $rows = [
            ['moved_from_ts' => $jan, 'moved_to_ts' => $feb],
            ['moved_from_ts' => $feb, 'moved_to_ts' => $apr],
            ['moved_from_ts' => $feb, 'moved_to_ts' => $apr],
        ];
        $this->assertSame([3, $jan, $apr], refer_moved_chain($rows, strtotime('2027-01-25 UTC')));
    }

    public function test_months_already_used_up_are_not_shown(): void
    {
        $rows = [['moved_from_ts' => strtotime('2026-10-20 UTC'), 'moved_to_ts' => strtotime('2026-11-20 UTC')]];
        $this->assertSame([0, null, null], refer_moved_chain($rows, strtotime('2027-01-14 UTC')));
        $this->assertSame([0, null, null], refer_moved_chain([], strtotime('2027-01-14 UTC')));
    }

    private function friend(array $values): array
    {
        return $values + [
            'joined_at' => '2027-01-09 15:30:00',
            'free_month_ends_at' => null,
            'first_paid_at' => null,
            'paid_at' => null,
            'earned_at' => null,
            'refused' => null,
        ];
    }
}
