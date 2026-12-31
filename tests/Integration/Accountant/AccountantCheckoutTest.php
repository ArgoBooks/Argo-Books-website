<?php
declare(strict_types=1);

namespace Tests\Integration\Accountant;

use Tests\Helpers\IntegrationTestCase;

require_once PROJECT_ROOT . '/premium_stripe.php';
require_once PROJECT_ROOT . '/accountant_functions.php';

/** A buyer referred by an accountant reaches Stripe with the accountant's chosen reward: half price for a year, or the free month. */
final class AccountantCheckoutTest extends IntegrationTestCase
{
    /** @var list<array{0: string, 1: mixed}> */
    private array $stripeCalls = [];
    /** @var list<int> */
    private array $userIds = [];
    private int $affiliateId;
    private string $source;

    protected function setUp(): void
    {
        parent::setUp();
        $suffix = substr(bin2hex(random_bytes(4)), 0, 8);
        $this->source = 'acct-shah' . $suffix;
        $accountantId = $this->user("shah_{$suffix}@example.test");
        $this->pdo->prepare("INSERT INTO affiliates (user_id, source_code, status, kind, full_name, firm_name, reward_mode, environment) VALUES (?, ?, 'approved', 'accountant', 'Mei Lin Shah', 'Shah & Co', 'client_discount', ?)")
            ->execute([$accountantId, $this->source, current_environment()]);
        $this->affiliateId = (int) $this->pdo->lastInsertId();

        premium_stripe_fake(function (string $op, mixed $arg): ?array {
            $this->stripeCalls[] = [$op, $arg];
            return $op === 'coupon.for' ? ['id' => $arg['id']] : null;
        });
    }

    protected function tearDown(): void
    {
        premium_stripe_fake(null);
        $this->pdo->prepare('DELETE FROM affiliates WHERE id = ?')->execute([$this->affiliateId]);
        foreach ($this->userIds as $id) {
            $this->pdo->prepare('DELETE FROM community_users WHERE id = ?')->execute([$id]);
        }
        parent::tearDown();
    }

    private function user(string $email): int
    {
        $this->pdo->prepare("INSERT INTO community_users (username, email, password_hash, role, email_verified, created_at) VALUES (?, ?, 'fake_hash', 'user', 1, NOW())")
            ->execute(['acct_' . bin2hex(random_bytes(4)), $email]);
        return $this->userIds[] = (int) $this->pdo->lastInsertId();
    }

    private function params(): array
    {
        return ['subscription_data' => ['trial_period_days' => 30, 'metadata' => []], 'metadata' => []];
    }

    public function testHalfPriceReplacesTheFreeMonthWithAFiftyPercentCouponForTwelveMonths(): void
    {
        $buyer = $this->user('buyer_' . bin2hex(random_bytes(4)) . '@example.test');

        $applied = checkout_discount_apply($this->pdo, $this->params(), $buyer, 'premium', 'monthly', ['source_code' => $this->source], premium_price_groups()['cad'], null);

        $this->assertArrayNotHasKey('trial_period_days', $applied['subscription_data']);
        $this->assertArrayNotHasKey('trial_end', $applied['subscription_data']);
        $this->assertSame([['coupon' => 'argo_acct_50_12']], $applied['discounts']);
        $this->assertSame(['id' => 'argo_acct_50_12', 'name' => 'Half price through your accountant', 'percent_off' => 50.0, 'months' => 12], $this->stripeCalls[0][1]);
        $this->assertSame('half_price', $applied['subscription_data']['metadata']['argo_accountant_offer']);
    }

    public function testAnAccountantWhoTakesThePayoutLeavesTheFreeMonth(): void
    {
        $this->pdo->prepare("UPDATE affiliates SET reward_mode = 'payout' WHERE id = ?")->execute([$this->affiliateId]);
        $buyer = $this->user('buyer_' . bin2hex(random_bytes(4)) . '@example.test');

        $applied = checkout_discount_apply($this->pdo, $this->params(), $buyer, 'premium', 'monthly', ['source_code' => $this->source], premium_price_groups()['cad'], null);

        $this->assertSame($this->params(), $applied);
        $this->assertSame([], $this->stripeCalls);
    }

    public function testAPlanChangeAndAnotherSourceGetNoHalfPrice(): void
    {
        $buyer = $this->user('buyer_' . bin2hex(random_bytes(4)) . '@example.test');
        $group = premium_price_groups()['cad'];

        $this->assertSame($this->params(), checkout_discount_apply($this->pdo, $this->params(), $buyer, 'premium', 'monthly', ['source_code' => $this->source], $group, ['subscription_id' => 'x']));
        $this->assertSame($this->params(), checkout_discount_apply($this->pdo, $this->params(), $buyer, 'premium', 'monthly', ['source_code' => 'aff-someone'], $group, null));
    }

    public function testTheCodeTypedInTheAppWinsOverAnOlderFirstVisit(): void
    {
        $_COOKIE[ACCOUNTANT_CODE_COOKIE] = $this->source;
        try {
            $this->assertSame($this->source, accountant_checkout_source('aff-someone'));
        } finally {
            unset($_COOKIE[ACCOUNTANT_CODE_COOKIE]);
        }
        $this->assertSame('aff-someone', accountant_checkout_source('aff-someone'));
    }
}
