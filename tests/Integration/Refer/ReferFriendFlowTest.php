<?php
declare(strict_types=1);

namespace Tests\Integration\Refer;

use Tests\Helpers\IntegrationTestCase;

require_once PROJECT_ROOT . '/refer_friend.php';
require_once PROJECT_ROOT . '/premium_stripe.php';

/**
 * Refer a friend end to end: the link a copy of the app gets, a friend joining and earning a month, and the month moving a paying sharer's payment or switching on Premium for a sharer on the Free plan.
 * The functions under test open their own transactions, so rows are cleaned up by hand.
 */
final class ReferFriendFlowTest extends IntegrationTestCase
{
    /** @var array<int, array{0: string, 1: mixed}> */
    private array $stripeCalls = [];
    /** @var array<string, array> */
    private array $stripeSubscriptions = [];
    /** @var int[] */
    private array $userIds = [];
    /** @var string[] */
    private array $subscriptionIds = [];
    /** @var string[] */
    private array $deviceHashes = [];

    protected function setUp(): void
    {
        parent::setUp();
        premium_stripe_fake(function (string $op, mixed $arg): ?array {
            $this->stripeCalls[] = [$op, $arg];
            return match ($op) {
                'subscription.retrieve' => $this->stripeSubscriptions[$arg] ?? null,
                'subscription.push_back' => ['id' => $arg['id'], 'trial_end' => $arg['trial_end']],
                default => ['id' => 'ok'],
            };
        });
    }

    protected function tearDown(): void
    {
        premium_stripe_fake(null);

        $linkIds = [];
        if ($this->userIds !== []) {
            $in = implode(',', array_fill(0, count($this->userIds), '?'));
            $stmt = $this->pdo->prepare("SELECT id FROM refer_links WHERE user_id IN ($in)");
            $stmt->execute($this->userIds);
            $linkIds = $stmt->fetchAll(\PDO::FETCH_COLUMN);
        }
        if ($this->deviceHashes !== []) {
            $in = implode(',', array_fill(0, count($this->deviceHashes), '?'));
            $stmt = $this->pdo->prepare("SELECT id FROM refer_links WHERE device_hash IN ($in)");
            $stmt->execute($this->deviceHashes);
            $linkIds = array_merge($linkIds, $stmt->fetchAll(\PDO::FETCH_COLUMN));
        }
        if ($linkIds !== []) {
            $in = implode(',', array_fill(0, count($linkIds), '?'));
            $stmt = $this->pdo->prepare("SELECT free_subscription_id FROM refer_links WHERE id IN ($in) AND free_subscription_id IS NOT NULL");
            $stmt->execute($linkIds);
            $this->subscriptionIds = array_merge($this->subscriptionIds, $stmt->fetchAll(\PDO::FETCH_COLUMN));
            $this->pdo->prepare("DELETE FROM refer_friends WHERE link_id IN ($in)")->execute($linkIds);
            $this->pdo->prepare("DELETE FROM refer_links WHERE id IN ($in)")->execute($linkIds);
        }
        if ($this->subscriptionIds !== []) {
            $in = implode(',', array_fill(0, count($this->subscriptionIds), '?'));
            $this->pdo->prepare("DELETE FROM premium_subscription_payments WHERE subscription_id IN ($in)")->execute($this->subscriptionIds);
            $this->pdo->prepare("DELETE FROM premium_subscription_keys WHERE subscription_key IN ($in)")->execute($this->subscriptionIds);
            $this->pdo->prepare("DELETE FROM premium_subscriptions WHERE subscription_id IN ($in)")->execute($this->subscriptionIds);
        }
        if ($this->userIds !== []) {
            $in = implode(',', array_fill(0, count($this->userIds), '?'));
            $this->pdo->prepare("DELETE FROM community_users WHERE id IN ($in)")->execute($this->userIds);
        }
        parent::tearDown();
    }

    public function test_a_copy_of_the_app_keeps_one_link_and_its_owner_takes_it_over_with_premium(): void
    {
        $device = $this->device();
        $first = refer_link_for_app($this->pdo, $device, null);
        $again = refer_link_for_app($this->pdo, $device, null);
        $this->assertSame((int) $first['id'], (int) $again['id']);
        $this->assertNull($first['user_id']);
        $this->assertMatchesRegularExpression('/^[a-z0-9]{6}$/', $first['code']);

        $owner = $this->user();
        $sub = $this->subscription($owner, $device);
        $claimed = refer_link_for_app($this->pdo, $device, $sub['subscription_id']);
        $this->assertSame((int) $first['id'], (int) $claimed['id']);
        $this->assertSame($owner, (int) $claimed['user_id']);
        $this->assertSame((int) $first['id'], (int) refer_link_for_user($this->pdo, $owner)['id']);
    }

    public function test_a_computer_link_folds_into_the_account_link_and_its_code_keeps_working(): void
    {
        $owner = $this->user();
        $laptop = $this->device();
        $accountLink = refer_link_for_app($this->pdo, $laptop, $this->subscription($owner, $laptop)['subscription_id']);

        $desktop = $this->device();
        $desktopLink = refer_link_for_app($this->pdo, $desktop, null);
        $friend = $this->user();
        refer_record_join($this->pdo, $this->subscription($friend), ['argo_refer_link' => (string) $desktopLink['id']]);

        $this->pdo->prepare('UPDATE premium_subscription_keys SET device_id = ? WHERE subscription_key = ?')
            ->execute([$desktop, $accountLink['subscription_id']]);
        $after = refer_link_for_app($this->pdo, $desktop, $accountLink['subscription_id']);

        $this->assertSame((int) $accountLink['id'], (int) $after['id']);
        $this->assertSame((int) $accountLink['id'], (int) refer_link_by_code($this->pdo, $desktopLink['code'])['id']);
        $this->assertSame(1, refer_summary($this->pdo, $after)['joined']);
    }

    public function test_a_friend_joins_once_and_earns_a_month_after_a_full_paid_month(): void
    {
        $link = $this->sharerLink();
        $friend = $this->subscription($this->user());
        refer_record_join($this->pdo, $friend, ['argo_refer_link' => (string) $link['id']]);
        refer_record_join($this->pdo, $friend, ['argo_refer_link' => (string) $link['id']]);
        $this->assertSame(1, refer_summary($this->pdo, $link)['joined']);

        $this->payment($friend['subscription_id'], 10);
        $this->assertSame(['earned' => 0, 'self' => 0], refer_earn_months($this->pdo, 30));
        $this->assertSame('paying', refer_summary($this->pdo, $link)['friends'][0]['status']);

        $this->pdo->prepare('UPDATE premium_subscription_payments SET created_at = NOW() - INTERVAL 31 DAY WHERE subscription_id = ?')
            ->execute([$friend['subscription_id']]);
        $this->assertSame(['earned' => 1, 'self' => 0], refer_earn_months($this->pdo, 30));

        $summary = refer_summary($this->pdo, $link);
        $this->assertSame(1, $summary['paying']);
        $this->assertSame(1, $summary['months_earned']);
        $this->assertSame('month_earned', $summary['friends'][0]['status']);
    }

    public function test_a_refunded_first_payment_earns_nothing(): void
    {
        $link = $this->sharerLink();
        $friend = $this->subscription($this->user());
        refer_record_join($this->pdo, $friend, ['argo_refer_link' => (string) $link['id']]);
        $this->payment($friend['subscription_id'], 31, 'refunded');

        $this->assertSame(['earned' => 0, 'self' => 0], refer_earn_months($this->pdo, 30));
    }

    public function test_referring_yourself_earns_nothing(): void
    {
        $sharer = $this->user();
        $device = $this->device();
        $link = refer_link_for_app($this->pdo, $device, $this->subscription($sharer, $device)['subscription_id']);

        $sameAccount = $this->subscription($sharer);
        $sameComputer = $this->subscription($this->user(), $device);
        foreach ([$sameAccount, $sameComputer] as $row) {
            refer_record_join($this->pdo, $row, ['argo_refer_link' => (string) $link['id']]);
            $this->payment($row['subscription_id'], 31);
        }

        $this->assertSame(['earned' => 0, 'self' => 2], refer_earn_months($this->pdo, 30));
        $this->assertSame(['no_month', 'no_month'], array_column(refer_summary($this->pdo, $link)['friends'], 'status'));
    }

    public function test_the_offer_skips_your_own_link_and_people_who_had_premium(): void
    {
        $sharer = $this->user();
        $device = $this->device();
        $link = refer_link_for_app($this->pdo, $device, $this->subscription($sharer, $device)['subscription_id']);

        $this->assertNull(refer_offer_link($this->pdo, $sharer, $link['code']));
        $returning = $this->user();
        $this->subscription($returning, null, ['status' => 'expired', 'end_date' => '2026-01-01 00:00:00']);
        $this->assertNull(refer_offer_link($this->pdo, $returning, $link['code']));
        $this->assertSame((int) $link['id'], (int) refer_offer_link($this->pdo, $this->user(), $link['code'])['id']);
        $this->assertNull(refer_offer_link($this->pdo, $this->user(), 'zzzzzz'));
    }

    public function test_a_paying_sharer_has_their_next_payment_moved_back_once(): void
    {
        $sharer = $this->user();
        $device = $this->device();
        $sub = $this->subscription($sharer, $device, ['payment_method' => 'stripe', 'stripe_subscription_id' => 'sub_refer_' . bin2hex(random_bytes(4))]);
        $link = refer_link_for_app($this->pdo, $device, $sub['subscription_id']);
        $periodEnd = strtotime('+10 days');
        $this->stripeSubscriptions[$sub['stripe_subscription_id']] = $this->stripeSubscription($sub['stripe_subscription_id'], $periodEnd);
        $this->earnedFriends($link, 2);

        $this->assertSame('stripe', refer_apply_months($this->pdo, $link));
        $pushes = array_values(array_filter($this->stripeCalls, fn(array $call) => $call[0] === 'subscription.push_back'));
        $this->assertCount(1, $pushes);
        $this->assertSame($sub['stripe_subscription_id'], $pushes[0][1]['id']);
        $this->assertSame(refer_add_months($periodEnd, 2), $pushes[0][1]['trial_end']);

        $stmt = $this->pdo->prepare('SELECT UNIX_TIMESTAMP(end_date) FROM premium_subscriptions WHERE subscription_id = ?');
        $stmt->execute([$sub['subscription_id']]);
        $this->assertSame(refer_add_months($periodEnd, 2), (int) $stmt->fetchColumn());

        $months = refer_summary($this->pdo, $link)['months'];
        $this->assertSame('moved', $months['state']);
        $this->assertSame(2, $months['count']);

        $this->assertSame('none', refer_apply_months($this->pdo, $link));
        $this->assertCount(1, array_filter($this->stripeCalls, fn(array $call) => $call[0] === 'subscription.push_back'));
    }

    public function test_a_sharer_whose_plan_is_ending_keeps_their_months_waiting(): void
    {
        $sharer = $this->user();
        $device = $this->device();
        $sub = $this->subscription($sharer, $device, ['payment_method' => 'stripe', 'stripe_subscription_id' => 'sub_refer_' . bin2hex(random_bytes(4))]);
        $link = refer_link_for_app($this->pdo, $device, $sub['subscription_id']);
        $this->stripeSubscriptions[$sub['stripe_subscription_id']] = ['cancel_at_period_end' => true]
            + $this->stripeSubscription($sub['stripe_subscription_id'], strtotime('+10 days'));
        $this->earnedFriends($link, 1);

        $this->assertSame('waiting', refer_apply_months($this->pdo, $link));
        $this->assertSame([], array_filter($this->stripeCalls, fn(array $call) => $call[0] === 'subscription.push_back'));
        $this->assertSame('saved', refer_summary($this->pdo, $link)['months']['state']);
    }

    public function test_a_free_plan_sharer_gets_premium_with_no_card_and_later_months_run_on(): void
    {
        $device = $this->device();
        $link = refer_link_for_app($this->pdo, $device, null);
        $this->earnedFriends($link, 1);

        $this->assertSame('waiting', refer_apply_months($this->pdo, $link));
        $this->assertSame('free', refer_apply_months($this->pdo, $link, $device));

        $link = refer_link_by_id($this->pdo, (int) $link['id']);
        $key = refer_free_key_for_device($this->pdo, $link, $device);
        $this->assertNotNull($key);
        $this->assertSame($link['free_subscription_id'], $key['key']);
        $this->assertSame('premium', $key['plan']);
        $this->assertNull(refer_free_key_for_device($this->pdo, $link, $this->device()));
        $this->assertSame([null, null], refer_license_owner($this->pdo, $key['key'], $device));

        $stmt = $this->pdo->prepare("SELECT payment_method, auto_renew, amount, end_date FROM premium_subscriptions WHERE subscription_id = ?");
        $stmt->execute([$key['key']]);
        $row = $stmt->fetch();
        $this->assertSame('referral', $row['payment_method']);
        $this->assertSame(0, (int) $row['auto_renew']);
        $this->assertSame(0.0, (float) $row['amount']);

        $this->earnedFriends($link, 1);
        $this->assertSame('free', refer_apply_months($this->pdo, $link));
        $stmt->execute([$key['key']]);
        $longer = $stmt->fetch();
        $oneMonthOn = $this->pdo->prepare('SELECT ? + INTERVAL 1 MONTH');
        $oneMonthOn->execute([$row['end_date']]);
        $this->assertSame(substr((string) $oneMonthOn->fetchColumn(), 0, 16), substr((string) $longer['end_date'], 0, 16));

        $months = refer_summary($this->pdo, $link)['months'];
        $this->assertSame('premium_on', $months['state']);
        $this->assertSame(2, $months['count']);
    }

    private function user(): int
    {
        $suffix = bin2hex(random_bytes(4));
        $this->pdo->prepare(
            "INSERT INTO community_users (username, email, password_hash, role, email_verified, created_at)
             VALUES (?, ?, 'fake_hash', 'user', 1, NOW())"
        )->execute(["refer_test_{$suffix}", "refer_{$suffix}@example.test"]);
        $id = (int) $this->pdo->lastInsertId();
        $this->userIds[] = $id;
        return $id;
    }

    private function device(): string
    {
        $device = 'refer-test-' . bin2hex(random_bytes(8));
        $this->deviceHashes[] = hash('sha256', $device);
        return $device;
    }

    /** A Premium subscription row with a key of the same id, bound to $device when given. */
    private function subscription(int $userId, ?string $device = null, array $values = []): array
    {
        $row = $values + [
            'subscription_id' => 'REFERTEST-' . strtoupper(bin2hex(random_bytes(6))),
            'user_id' => $userId,
            'status' => 'active',
            'payment_method' => 'stripe',
            'stripe_subscription_id' => null,
            'end_date' => date('Y-m-d H:i:s', strtotime('+30 days')),
        ];
        $this->pdo->prepare(
            "INSERT INTO premium_subscriptions (subscription_id, user_id, billing_cycle, amount, currency, start_date, end_date, status,
                payment_method, stripe_subscription_id, auto_renew, plan_tier, environment)
             VALUES (?, ?, 'monthly', 15.00, 'CAD', NOW(), ?, ?, ?, ?, 1, 'premium', ?)"
        )->execute([
            $row['subscription_id'], $row['user_id'], $row['end_date'], $row['status'], $row['payment_method'], $row['stripe_subscription_id'], current_environment(),
        ]);
        $this->pdo->prepare(
            "INSERT INTO premium_subscription_keys (subscription_key, duration_months, plan_tier, redeemed_at, device_id, subscription_id)
             VALUES (?, 1, 'premium', NOW(), ?, ?)"
        )->execute([$row['subscription_id'], $device, $row['subscription_id']]);
        $this->subscriptionIds[] = $row['subscription_id'];
        return $row;
    }

    private function payment(string $subscriptionId, int $daysAgo, string $status = 'completed'): void
    {
        $this->pdo->prepare(
            "INSERT INTO premium_subscription_payments (subscription_id, amount, currency, payment_method, transaction_id, status, payment_type, environment, created_at)
             VALUES (?, 15.00, 'CAD', 'stripe', ?, ?, 'initial', ?, NOW() - INTERVAL ? DAY)"
        )->execute([$subscriptionId, 'in_refer_' . bin2hex(random_bytes(6)), $status, current_environment(), $daysAgo]);
    }

    /** A sharer with Premium on their own computer, and the link their copy of the app has. */
    private function sharerLink(): array
    {
        $device = $this->device();
        return refer_link_for_app($this->pdo, $device, $this->subscription($this->user(), $device)['subscription_id']);
    }

    /** Friends who joined through $link and have each earned a month. */
    private function earnedFriends(array $link, int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            $friend = $this->subscription($this->user());
            refer_record_join($this->pdo, $friend, ['argo_refer_link' => (string) $link['id']]);
            $this->payment($friend['subscription_id'], 31);
        }
        refer_earn_months($this->pdo, 30);
    }

    private function stripeSubscription(string $id, int $periodEnd): array
    {
        return [
            'id' => $id,
            'object' => 'subscription',
            'livemode' => current_environment() === 'production',
            'status' => 'active',
            'cancel_at_period_end' => false,
            'cancel_at' => null,
            'schedule' => null,
            'trial_end' => null,
            'items' => ['data' => [['id' => "si_$id", 'current_period_end' => $periodEnd]]],
        ];
    }
}
