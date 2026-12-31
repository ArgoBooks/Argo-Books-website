<?php
declare(strict_types=1);

namespace Tests\Integration\Premium;

use Tests\Helpers\IntegrationTestCase;

require_once PROJECT_ROOT . '/premium_referral_offer.php';

/**
 * The free-month offer the site shows a visitor, which has to match what Premium checkout gives them: the same session and visitor cookie, the same affiliate rules.
 */
final class PremiumReferralOfferTest extends IntegrationTestCase
{
    private array $savedSession = [];
    private array $savedCookie = [];
    private ?string $savedTrialDays = null;
    /** @var int[] */
    private array $userIds = [];
    /** @var string[] */
    private array $visitorIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedSession = $_SESSION ?? [];
        $this->savedCookie = $_COOKIE;
        $this->savedTrialDays = $_ENV['AFFILIATE_CUSTOMER_TRIAL_DAYS'] ?? null;
        $_ENV['AFFILIATE_CUSTOMER_TRIAL_DAYS'] = '30';
        $_SESSION = [];
        $_COOKIE = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->savedSession;
        $_COOKIE = $this->savedCookie;
        if ($this->savedTrialDays === null) {
            unset($_ENV['AFFILIATE_CUSTOMER_TRIAL_DAYS']);
        } else {
            $_ENV['AFFILIATE_CUSTOMER_TRIAL_DAYS'] = $this->savedTrialDays;
        }
        foreach ($this->visitorIds as $visitorId) {
            $this->pdo->prepare('DELETE FROM referral_events WHERE visitor_id = ?')->execute([$visitorId]);
        }
        foreach ($this->userIds as $userId) {
            $this->pdo->prepare('DELETE FROM affiliates WHERE user_id = ?')->execute([$userId]);
            $this->pdo->prepare('DELETE FROM community_users WHERE id = ?')->execute([$userId]);
        }
        parent::tearDown();
    }

    private function user(): int
    {
        $suffix = bin2hex(random_bytes(4));
        $this->pdo->prepare(
            "INSERT INTO community_users (username, email, password_hash, role, email_verified, created_at)
             VALUES (?, ?, 'fake_hash', 'user', 1, NOW())"
        )->execute(["offer_test_{$suffix}", "offer_{$suffix}@example.test"]);
        $id = (int) $this->pdo->lastInsertId();
        $this->userIds[] = $id;
        return $id;
    }

    /** An affiliate in this environment with the given status; returns [their user id, their source code]. */
    private function affiliate(string $status): array
    {
        $userId = $this->user();
        $code = 'aff-offer-test-' . bin2hex(random_bytes(4));
        $this->pdo->prepare('INSERT INTO affiliates (user_id, source_code, status, environment) VALUES (?, ?, ?, ?)')
            ->execute([$userId, $code, $status, current_environment()]);
        return [$userId, $code];
    }

    private function visitorClicked(string $code, string $when = 'NOW()'): string
    {
        $visitorId = generate_uuid_v4();
        $this->pdo->prepare("INSERT INTO referral_events (visitor_id, source_code, event_type, environment, created_at) VALUES (?, ?, 'landing', ?, $when)")
            ->execute([$visitorId, $code, current_environment()]);
        $this->visitorIds[] = $visitorId;
        return $visitorId;
    }

    public function test_a_signed_out_visitor_with_an_approved_affiliates_code_gets_the_free_month(): void
    {
        [, $code] = $this->affiliate('approved');
        $_SESSION['referral_source'] = $code;

        $this->assertSame(30, premium_referral_trial_days());
    }

    public function test_an_unknown_code_or_no_code_gets_nothing(): void
    {
        $this->assertSame(0, premium_referral_trial_days());

        $_SESSION['referral_source'] = 'some-ad-campaign';
        $this->assertSame(0, premium_referral_trial_days());
    }

    public function test_a_pending_affiliates_code_gets_nothing(): void
    {
        [, $code] = $this->affiliate('pending');
        $_SESSION['referral_source'] = $code;

        $this->assertSame(0, premium_referral_trial_days());
    }

    public function test_the_affiliate_signed_in_gets_nothing_but_a_new_customer_does(): void
    {
        [$affiliateUserId, $code] = $this->affiliate('approved');
        $_SESSION['referral_source'] = $code;

        $_SESSION['user_id'] = $affiliateUserId;
        $this->assertSame(0, premium_referral_trial_days());

        $_SESSION['user_id'] = $this->user();
        $this->assertSame(30, premium_referral_trial_days());
    }

    public function test_a_signed_in_customer_who_has_had_premium_gets_nothing(): void
    {
        [, $code] = $this->affiliate('approved');
        $userId = $this->user();
        $subscriptionId = 'OFFER-TEST-' . bin2hex(random_bytes(4));
        $this->pdo->prepare(
            "INSERT INTO premium_subscriptions (subscription_id, user_id, billing_cycle, amount, currency, start_date, end_date, status, payment_method, environment)
             VALUES (?, ?, 'monthly', 15.00, 'CAD', NOW() - INTERVAL 2 MONTH, NOW() - INTERVAL 1 MONTH, 'cancelled', 'stripe', ?)"
        )->execute([$subscriptionId, $userId, current_environment()]);
        $this->trackSubscription($subscriptionId);

        $_SESSION['referral_source'] = $code;
        $_SESSION['user_id'] = $userId;

        $this->assertSame(0, premium_referral_trial_days());
    }

    public function test_the_visitor_cookie_carries_the_offer_until_the_attribution_window_closes(): void
    {
        [, $code] = $this->affiliate('approved');

        $_COOKIE[ARGO_VISITOR_COOKIE] = $this->visitorClicked($code);
        $this->assertSame(30, premium_referral_trial_days());

        $_SESSION = [];
        $_COOKIE[ARGO_VISITOR_COOKIE] = $this->visitorClicked($code, 'NOW() - INTERVAL ' . (affiliate_attribution_days() + 1) . ' DAY');
        $this->assertSame(0, premium_referral_trial_days());
    }

    public function test_the_offer_text_names_a_month_or_the_days(): void
    {
        $this->assertSame(
            ['bar' => 'Your first month of Premium is free.', 'headline' => 'First month free', 'button' => 'Start your free month'],
            premium_referral_offer_text(30)
        );
        $this->assertSame(
            ['bar' => 'Your first 14 days of Premium are free.', 'headline' => 'First 14 days free', 'button' => 'Start your 14 days free'],
            premium_referral_offer_text(14)
        );
    }
}
