<?php
declare(strict_types=1);

namespace Tests\Integration\Pricing;

use PHPUnit\Framework\TestCase;
use Tests\Helpers\LocalApiServer;

final class PlanPagesTest extends TestCase
{
    use LocalApiServer;

    private static string $baseUrl = '';

    public static function setUpBeforeClass(): void
    {
        self::$baseUrl = self::startApiServer(__DIR__ . '/pages-router.php');
    }

    public static function tearDownAfterClass(): void
    {
        self::stopApiServer();
    }

    private function page(string $path, ?int $userId = null): string
    {
        $context = stream_context_create(['http' => ['header' => $userId === null ? '' : "X-Harness-User-Id: $userId\r\n"]]);
        $html = @file_get_contents(self::$baseUrl . $path, false, $context);
        $this->assertIsString($html, "could not load $path");
        return $html;
    }

    private function assertThreePlans(string $html): void
    {
        $this->assertSame(3, substr_count($html, 'class="pcard '));
        $this->assertStringContainsString('Premium with payroll', strip_tags($html));
        $this->assertStringContainsString('data-plan="premium_payroll"', $html);
        $this->assertStringContainsString('Save up to $60', $html);
        $this->assertStringContainsString('data-cycle="monthly">30</span>', $html);
        $this->assertStringContainsString('id="premium-payroll"', $html);
    }

    public function test_pricing_page_shows_three_plans(): void
    {
        $this->assertThreePlans($this->page('/pricing/'));
    }

    public function test_premium_card_no_longer_lists_payroll(): void
    {
        $html = $this->page('/pricing/');
        $start = strpos($html, 'class="pcard pcard-premium"');
        $end = strpos($html, 'class="pcard pcard-payroll"');
        $this->assertNotFalse($start);
        $this->assertNotFalse($end);
        $premiumCard = substr($html, $start, $end - $start);
        $this->assertStringContainsString('Unlimited invoices', $premiumCard);
        $this->assertStringNotContainsString('Run payroll', $premiumCard);
        $this->assertStringContainsString('Run payroll', substr($html, $end));
    }

    public function test_home_page_shows_three_plans(): void
    {
        $this->assertThreePlans($this->page('/'));
    }

    public function test_pricing_payroll_section_names_its_plan(): void
    {
        $html = $this->page('/pricing/');
        $this->assertStringContainsString('What the paid plans add', $html);
        $this->assertStringNotContainsString('What Premium adds', $html);
        preg_match('#<div class="feature-detail-text">((?:(?!</div>).)*?Run payroll in the same app as your books.*?)</div>#s', $html, $match);
        $this->assertStringContainsString('Included in Premium with payroll', $match[1] ?? '');
    }

    public function test_canadian_payroll_holder_is_offered_us_payroll(): void
    {
        $pdo = $GLOBALS['pdo'];
        $tag = bin2hex(random_bytes(4));
        $pdo->prepare("INSERT INTO community_users (username, email, password_hash, email_verified) VALUES (?, ?, 'x', 1)")
            ->execute(["a4ca$tag", "a4ca$tag@example.test"]);
        $userId = (int) $pdo->lastInsertId();
        $pdo->prepare(
            "INSERT INTO premium_subscriptions
             (subscription_id, user_id, email, billing_cycle, amount, currency, start_date, end_date, status, payment_method,
              stripe_customer_id, stripe_subscription_id, auto_renew, plan_tier, environment, created_at)
             VALUES (?, ?, ?, 'monthly', 15.00, 'CAD', NOW(), DATE_ADD(NOW(), INTERVAL 1 MONTH), 'active', 'stripe',
              'cus_a4', 'sub_a4', 1, 'premium_payroll_ca', ?, NOW())"
        )->execute(["PREM-TEST-A4-$tag", $userId, "a4ca$tag@example.test", current_environment()]);

        try {
            $html = $this->page('/community/users/subscription.php', $userId);
        } finally {
            $pdo->prepare('DELETE FROM premium_subscriptions WHERE subscription_id = ?')->execute(["PREM-TEST-A4-$tag"]);
            $pdo->prepare('DELETE FROM community_users WHERE id = ?')->execute([$userId]);
        }

        $this->assertStringContainsString('Premium with Canadian payroll', $html);
        $this->assertStringContainsString('>Add US payroll</button>', $html);
        $this->assertStringContainsString('Add US payroll for CA$15 more a month.', $html);
        $this->assertStringContainsString('Canadian payroll: pay runs, remittances, T4s and ROEs', $html);
        $this->assertStringNotContainsString('W-2', $html);
    }

    public function test_account_without_a_subscription_is_offered_the_payroll_plan(): void
    {
        $pdo = $GLOBALS['pdo'];
        $tag = bin2hex(random_bytes(4));
        $pdo->prepare("INSERT INTO community_users (username, email, password_hash, email_verified) VALUES (?, ?, 'x', 1)")
            ->execute(["nosub$tag", "nosub$tag@example.test"]);
        $userId = (int) $pdo->lastInsertId();

        try {
            $html = $this->page('/community/users/subscription.php', $userId);
        } finally {
            $pdo->prepare('DELETE FROM community_users WHERE id = ?')->execute([$userId]);
        }

        $this->assertStringContainsString('No Subscription on This Account', $html);
        $this->assertStringContainsString('separate subscription from a license key or lifetime deal', $html);
        $this->assertStringContainsString('change your plan in your Shopify admin', $html);
        $this->assertStringContainsString('href="../../pricing/?plan=premium_payroll#premium-payroll"', $html);
        $this->assertStringContainsString('<span class="price">$30</span>', $html);
        $this->assertStringContainsString('<span class="price">$300</span>', $html);
        $this->assertStringNotContainsString('Subscribe to Premium', $html);
    }

    public function test_pricing_faq_explains_both_plans(): void
    {
        $html = $this->page('/pricing/');
        $this->assertStringContainsString('What is the difference between Premium and Premium with payroll?', $html);
        $this->assertStringContainsString('What does Premium include?', $html);
        preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $match);
        $schema = json_decode($match[1] ?? '', true);
        $this->assertIsArray($schema, 'the FAQ schema is not valid JSON');
        $byQuestion = [];
        foreach ($schema['mainEntity'] as $question) {
            $byQuestion[$question['name']] = $question['acceptedAnswer']['text'];
        }
        $this->assertStringNotContainsStringIgnoringCase('payroll', $byQuestion['What does Premium include?'] ?? '');
        $difference = $byQuestion['What is the difference between Premium and Premium with payroll?'] ?? '';
        $this->assertStringContainsString('no per-employee fees', $difference);
        $this->assertStringContainsString('$15', $difference);
        $this->assertStringContainsString('$30', $difference);
    }
}
