<?php
declare(strict_types=1);

namespace Tests\Integration\Partners;

use Tests\Helpers\IntegrationTestCase;

require_once PROJECT_ROOT . '/partners/lib/partners.php';

/**
 * A member's claim of a partner's free year, a checkout code reaching Stripe's settings, and the partner name the app is told.
 * partner_claim() opens its own transaction, so rows are cleaned up by hand.
 */
final class PartnerClaimTest extends IntegrationTestCase
{
    /** @var list<array{0: string, 1: mixed}> */
    private array $stripeCalls = [];
    /** @var list<array{0: string, 1: array}> */
    private array $mails = [];
    private bool $stripeRefuses = false;
    private int $partnerId;
    private string $suffix;
    private ?string $savedKey;
    /** @var list<int> */
    private array $userIds = [];
    /** @var list<string> */
    private array $subscriptionIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedKey = $_ENV['PORTAL_ENCRYPTION_KEY'] ?? null;
        $_ENV['PORTAL_ENCRYPTION_KEY'] = str_repeat('cd', 32);
        $this->suffix = bin2hex(random_bytes(4));
        $this->pdo->prepare("
            INSERT INTO partners (slug, name, source_code, offer, status, offer_months, plan_tier, check_list, check_number, check_domain, environment, launched_at)
            VALUES (?, 'Prairie Bookkeepers Association', ?, 'free_year', 'live', 12, 'premium', 1, 1, 0, ?, NOW())
        ")->execute(["pba-{$this->suffix}", "pba-{$this->suffix}", current_environment()]);
        $this->partnerId = (int) $this->pdo->lastInsertId();
        $this->addMember('jordan@northfieldbooks.ca', 'PBA-04127');
        $this->addMember('', 'PBA-05512');

        premium_stripe_fake(function (string $op, mixed $arg): ?array {
            $this->stripeCalls[] = [$op, $arg];
            if ($this->stripeRefuses) {
                return null;
            }
            return match ($op) {
                'coupon.for' => ['id' => $arg['id']],
                'subscription.free_year' => ['id' => $arg['id']],
                default => null,
            };
        });
        premium_mail_fake(function (string $function, array $args): bool {
            $this->mails[] = [$function, $args];
            return true;
        });
    }

    protected function tearDown(): void
    {
        premium_stripe_fake(null);
        premium_mail_fake(null);
        $keys = $this->pdo->prepare('SELECT subscription_key FROM partner_claims WHERE partner_id = ? AND subscription_key IS NOT NULL');
        $keys->execute([$this->partnerId]);
        foreach ($keys->fetchAll(\PDO::FETCH_COLUMN) as $key) {
            $this->pdo->prepare('DELETE FROM premium_subscription_keys WHERE subscription_key = ?')->execute([$key]);
        }
        $this->pdo->prepare('DELETE FROM checkout_discount_uses WHERE discount_id IN (SELECT id FROM checkout_discounts WHERE partner_id = ?)')->execute([$this->partnerId]);
        $this->pdo->prepare('DELETE FROM checkout_discounts WHERE partner_id = ?')->execute([$this->partnerId]);
        $this->pdo->prepare('DELETE FROM key_orders WHERE organisation = ?')->execute(["Advice centre {$this->suffix}"]);
        foreach (['partner_claims', 'partner_members'] as $table) {
            $this->pdo->prepare("DELETE FROM $table WHERE partner_id = ?")->execute([$this->partnerId]);
        }
        $this->pdo->prepare('DELETE FROM partners WHERE id = ?')->execute([$this->partnerId]);
        foreach ($this->subscriptionIds as $id) {
            $this->pdo->prepare('DELETE FROM premium_subscription_keys WHERE subscription_key = ?')->execute([$id]);
            $this->pdo->prepare('DELETE FROM premium_subscriptions WHERE subscription_id = ?')->execute([$id]);
        }
        foreach ($this->userIds as $id) {
            $this->pdo->prepare('DELETE FROM community_users WHERE id = ?')->execute([$id]);
        }
        if ($this->savedKey === null) {
            unset($_ENV['PORTAL_ENCRYPTION_KEY']);
        } else {
            $_ENV['PORTAL_ENCRYPTION_KEY'] = $this->savedKey;
        }
        parent::tearDown();
    }

    private function addMember(string $email, string $number): void
    {
        $this->pdo->prepare('INSERT INTO partner_members (partner_id, number_hash, email_hash, number_enc, email_enc, created_at) VALUES (?, ?, ?, ?, ?, NOW())')->execute([
            $this->partnerId,
            $number === '' ? null : partner_member_hash($this->partnerId, 'number', $number),
            $email === '' ? null : partner_member_hash($this->partnerId, 'email', $email),
            $number === '' ? null : portal_encrypt($number),
            $email === '' ? null : portal_encrypt($email),
        ]);
    }

    private function partner(): array
    {
        return partner_by_id($this->pdo, $this->partnerId);
    }

    private function user(string $email): int
    {
        $this->pdo->prepare("INSERT INTO community_users (username, email, password_hash, role, email_verified, created_at) VALUES (?, ?, 'fake_hash', 'user', 1, NOW())")
            ->execute(['partner_' . bin2hex(random_bytes(4)), $email]);
        return $this->userIds[] = (int) $this->pdo->lastInsertId();
    }

    private function stripeSubscription(string $email, ?int $userId = null): string
    {
        $id = 'PREM-TEST-' . strtoupper(bin2hex(random_bytes(4)));
        $this->pdo->prepare("
            INSERT INTO premium_subscriptions (subscription_id, user_id, email, billing_cycle, amount, currency, start_date, end_date, status, payment_method,
                stripe_subscription_id, auto_renew, plan_tier, environment, created_at)
            VALUES (?, ?, ?, 'monthly', 15.00, 'CAD', NOW(), NOW() + INTERVAL 1 MONTH, 'active', 'stripe', ?, 1, 'premium', ?, NOW())
        ")->execute([$id, $userId, $email, 'sub_test_' . bin2hex(random_bytes(4)), current_environment()]);
        $this->pdo->prepare("INSERT INTO premium_subscription_keys (subscription_key, email, duration_months, redeemed_at, subscription_id) VALUES (?, ?, 1, NOW(), ?)")
            ->execute([$id, $email, $id]);
        return $this->subscriptionIds[] = $id;
    }

    public function testAMemberOnTheListGetsAKeyTiedToTheirEmail(): void
    {
        $result = partner_claim($this->pdo, $this->partner(), 'Jordan@NorthfieldBooks.ca', '', '203.0.113.5');

        $this->assertSame('sent', $result['status']);
        $this->assertSame('list_email', $result['claim']['matched_by']);
        $key = $this->pdo->prepare('SELECT email, duration_months, plan_tier FROM premium_subscription_keys WHERE subscription_key = ?');
        $key->execute([$result['claim']['subscription_key']]);
        $this->assertSame(['email' => 'jordan@northfieldbooks.ca', 'duration_months' => 12, 'plan_tier' => 'premium'], $key->fetch());
        $this->assertCount(1, $this->mails);
        $this->assertSame('partner_send_email', $this->mails[0][0]);
        $this->assertStringContainsString($result['claim']['subscription_key'], $this->mails[0][1][2]);
        $this->assertSame('Prairie Bookkeepers Association', partner_name_for_key($this->pdo, $result['claim']['subscription_key']));
    }

    public function testASecondClaimByTheSameEmailReturnsTheFirst(): void
    {
        $first = partner_claim($this->pdo, $this->partner(), 'jordan@northfieldbooks.ca', '', '203.0.113.5');
        $again = partner_claim($this->pdo, $this->partner(), 'jordan@northfieldbooks.ca', '', '203.0.113.5');

        $this->assertSame('already', $again['status']);
        $this->assertSame($first['claim']['id'], $again['claim']['id']);
        $this->assertCount(1, $this->mails);
    }

    public function testAListEntryClaimsOnceWhicheverWayItIsMatched(): void
    {
        $this->assertSame('sent', partner_claim($this->pdo, $this->partner(), 'jordan@northfieldbooks.ca', '', '203.0.113.5')['status']);

        $this->assertSame('number_used', partner_claim($this->pdo, $this->partner(), 'someone@else.ca', 'PBA-04127', '203.0.113.6')['status']);
    }

    public function testAMemberWithADifferentEmailMatchesByNumber(): void
    {
        $result = partner_claim($this->pdo, $this->partner(), 'dana@newpractice.ca', 'pba 05512', '203.0.113.5');

        $this->assertSame('sent', $result['status']);
        $this->assertSame('list_number', $result['claim']['matched_by']);
        $this->assertSame('PBA05512', partner_claim_number($result['claim']));
    }

    public function testSomeoneNotOnTheListIsTurnedAway(): void
    {
        $this->assertSame('not_found', partner_claim($this->pdo, $this->partner(), 'stranger@example.ca', 'PBA-99999', '203.0.113.5')['status']);
        $this->assertSame('invalid', partner_claim($this->pdo, $this->partner(), 'not-an-email', '', '203.0.113.5')['status']);
        $this->assertSame([], $this->mails);
    }

    public function testAnyNumberPassesOnlyWhenThereIsNoList(): void
    {
        $this->pdo->prepare('UPDATE partners SET check_list = 0 WHERE id = ?')->execute([$this->partnerId]);

        $result = partner_claim($this->pdo, $this->partner(), 'new@member.ca', 'PBA-70001', '203.0.113.5');

        $this->assertSame('sent', $result['status']);
        $this->assertSame('number', $result['claim']['matched_by']);
    }

    public function testAMemberWhoAlreadyPaysGetsTwelveFreeMonthsOnStripe(): void
    {
        $subscriptionId = $this->stripeSubscription('jordan@northfieldbooks.ca');

        $result = partner_claim($this->pdo, $this->partner(), 'jordan@northfieldbooks.ca', '', '203.0.113.5');

        $this->assertSame('credited', $result['status']);
        $this->assertNull($result['claim']['subscription_key']);
        $this->assertSame('credit_applied', $result['claim']['free_year_status']);
        $this->assertSame('subscription.free_year', $this->stripeCalls[0][0]);
        $this->assertSame(100.0, $this->stripeCalls[0][1]['coupon']['percent_off']);
        $this->assertSame(12, $this->stripeCalls[0][1]['coupon']['months']);
        $this->assertSame('Prairie Bookkeepers Association', partner_name_for_key($this->pdo, $subscriptionId));
    }

    public function testAFreeYearStripeRefusesWaitsForARetry(): void
    {
        $this->stripeSubscription('jordan@northfieldbooks.ca');
        $this->stripeRefuses = true;

        $result = partner_claim($this->pdo, $this->partner(), 'jordan@northfieldbooks.ca', '', '203.0.113.5');
        $this->assertSame('credit_pending', $result['status']);
        $this->assertSame([], $this->mails);

        $this->stripeRefuses = false;
        $this->assertTrue(partner_apply_credit($this->pdo, $this->partner(), (int) $result['claim']['id']));
        $this->assertSame('credit_applied', partner_claim_by_id($this->pdo, (int) $result['claim']['id'])['free_year_status']);
        $this->assertCount(1, $this->mails);
    }

    public function testAResendSendsTheSameKey(): void
    {
        $claim = partner_claim($this->pdo, $this->partner(), 'jordan@northfieldbooks.ca', '', '203.0.113.5')['claim'];

        $this->assertTrue(partner_resend_claim($this->pdo, $this->partner(), $claim));
        $this->assertSame(2, (int) partner_claim_by_id($this->pdo, (int) $claim['id'])['sent_count']);
        $this->assertStringContainsString($claim['subscription_key'], $this->mails[1][1][2]);
    }

    public function testACodeAddsFreeMonthsAndACouponToTheCheckout(): void
    {
        $this->pdo->prepare("
            INSERT INTO checkout_discounts (code, code_type, partner_id, label, free_months, percent_off, percent_off_months, plans, new_customers_only, active, environment)
            VALUES (?, 'partner', ?, 'Prairie offer', 3, 30, 12, 'premium,premium_payroll', 1, 1, ?)
        ")->execute(["PBA{$this->suffix}", $this->partnerId, current_environment()]);
        $userId = $this->user("buyer_{$this->suffix}@example.test");
        $params = ['subscription_data' => ['trial_period_days' => 30, 'metadata' => []], 'metadata' => []];

        $applied = checkout_discount_apply($this->pdo, $params, $userId, 'premium', 'monthly', ['discount_code' => strtolower("pba{$this->suffix}")], premium_price_groups()['cad'], null);

        $this->assertArrayNotHasKey('trial_period_days', $applied['subscription_data']);
        $this->assertEqualsWithDelta(checkout_discount_add_months(time(), 3), $applied['subscription_data']['trial_end'], 5);
        $this->assertSame([['coupon' => 'argo_d' . $this->pdo->query("SELECT id FROM checkout_discounts WHERE code = 'PBA{$this->suffix}'")->fetchColumn() . '_30_12']], $applied['discounts']);
        $this->assertSame("PBA{$this->suffix}", $applied['subscription_data']['metadata']['argo_discount']);
        $use = $this->pdo->prepare('SELECT first_payment_amount, first_payment_currency FROM checkout_discount_uses WHERE user_id = ?');
        $use->execute([$userId]);
        $this->assertSame(['first_payment_amount' => '10.50', 'first_payment_currency' => 'CAD'], $use->fetch());

        $subscriptionId = $this->stripeSubscription("buyer_{$this->suffix}@example.test", $userId);
        $this->assertSame('Prairie Bookkeepers Association', partner_name_for_key($this->pdo, $subscriptionId));

        $this->assertSame($params, checkout_discount_apply($this->pdo, $params, $userId, 'premium', 'monthly', ['discount_code' => "PBA{$this->suffix}"], premium_price_groups()['cad'], ['subscription_id' => 'x']));
        $this->assertNotNull(checkout_discount_refusal($this->pdo, checkout_discount_find($this->pdo, "PBA{$this->suffix}"), $userId, 'premium'));
    }

    public function testABulkKeyNamesTheOrganisationThatBoughtIt(): void
    {
        $key = 'PREM-TEST-' . strtoupper(bin2hex(random_bytes(4)));
        $userId = $this->user("org_{$this->suffix}@example.test");
        $this->pdo->prepare("INSERT INTO key_orders (user_id, organisation, quantity, unit_price, total, stripe_session_id, status, paid_at, environment) VALUES (?, ?, 1, 150, 150, ?, 'paid', NOW(), ?)")
            ->execute([$userId, "Advice centre {$this->suffix}", 'cs_test_' . $this->suffix, current_environment()]);
        $orderId = (int) $this->pdo->lastInsertId();
        $this->pdo->prepare('INSERT INTO key_order_keys (order_id, subscription_key) VALUES (?, ?)')->execute([$orderId, $key]);

        $this->assertSame("Advice centre {$this->suffix}", partner_name_for_key($this->pdo, $key));
        $this->assertNull(partner_name_for_key($this->pdo, 'PREM-NONE-0000-0000-0000'));
    }
}
