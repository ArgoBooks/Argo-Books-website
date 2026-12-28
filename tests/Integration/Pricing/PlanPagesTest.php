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

    /** Sets today's exchange rates for the pages to read, and returns a function that puts back what was there. */
    private function useRates(): \Closure
    {
        $pdo = $GLOBALS['pdo'];
        $saved = $pdo->query('SELECT rates, source FROM exchange_rates WHERE rate_date = CURDATE()')->fetch(\PDO::FETCH_ASSOC);
        $pdo->prepare("REPLACE INTO exchange_rates (rate_date, rates, source) VALUES (CURDATE(), ?, 'openexchangerates')")
            ->execute([json_encode(['USD' => 1, 'CAD' => 1.37, 'INR' => 85])]);
        return function () use ($pdo, $saved): void {
            if ($saved === false) {
                $pdo->exec('DELETE FROM exchange_rates WHERE rate_date = CURDATE()');
            } else {
                $pdo->prepare('REPLACE INTO exchange_rates (rate_date, rates, source) VALUES (CURDATE(), ?, ?)')->execute([$saved['rates'], $saved['source']]);
            }
        };
    }

    public function test_a_visitor_from_india_sees_rupee_prices_with_gst_included(): void
    {
        $html = $this->page('/pricing/?country=IN');

        $this->assertStringContainsString('<span class="pcard-currency">₹</span>', $html);
        $this->assertStringContainsString('data-cycle="monthly">399</span>', $html);
        $this->assertStringContainsString('data-cycle="monthly">799</span>', $html);
        $this->assertStringContainsString('INR/month', $html);
        $this->assertStringContainsString('Billed annually at ₹3,999 INR', $html);
        $this->assertStringContainsString('GST included', $html);
        $this->assertStringContainsString('Save up to ₹1,589', $html);
        $this->assertStringContainsString('<strong>₹399 INR/month</strong> or <strong>₹3,999 INR/year</strong>', $html);
        $this->assertStringContainsString('Premium for ₹399/month', $html);
        preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $match);
        $this->assertStringContainsString('$15 CAD/month', $match[1] ?? '');
        $this->assertStringNotContainsString('₹', $match[1] ?? '');
    }

    public function test_a_visitor_elsewhere_sees_an_estimate_beside_the_cad_price_charged(): void
    {
        $restore = $this->useRates();
        try {
            $html = $this->page('/pricing/?country=US');
        } finally {
            $restore();
        }

        $this->assertStringContainsString('<span class="pcard-currency">&asymp; $</span>', $html);
        $this->assertStringContainsString('data-cycle="monthly">11</span>', $html);
        $this->assertStringContainsString('USD/month', $html);
        $this->assertStringContainsString("CA$15 a month, charged in your currency at Stripe&#039;s rate, plus any sales tax", $html);
        $this->assertStringContainsString('Billed annually at CA$150, about $113 USD', $html);
        $this->assertStringContainsString('Save up to about $45', $html);
        $this->assertStringContainsString('Premium for about $11 USD/month', $html);
        $this->assertStringNotContainsString('GST included', $html);
    }

    public function test_the_plans_api_keeps_its_cad_fields_and_adds_the_local_prices(): void
    {
        $json = json_decode($this->page('/api/pricing/plans.php?country=IN'), true);

        $this->assertSame('CAD', $json['pricing']['currency']);
        $this->assertEquals(15, $json['pricing']['premium_monthly_price']);
        $this->assertSame('$150 CAD', $json['pricing']['premium_yearly_price_display']);
        $this->assertSame('$300 CAD', $json['pricing']['premium_payroll_yearly_price_display']);
        $this->assertSame('$60', $json['pricing']['yearly_savings_up_to_display']);
        $local = $json['pricing']['local'];
        $this->assertSame('INR', $local['currency']);
        $this->assertSame('₹', $local['symbol']);
        $this->assertTrue($local['exact']);
        $this->assertEquals(399, $local['premium_monthly_price']);
        $this->assertEquals(7999, $local['premium_payroll_yearly_price']);
        $this->assertEquals(1589, $local['yearly_savings']);
        $this->assertEquals(15, $local['cad']['premium_monthly_price']);
    }

    public function test_the_plans_api_starts_no_session_for_an_app_that_sends_no_user_agent(): void
    {
        $body = file_get_contents(self::$baseUrl . '/api/pricing/plans.php?country=IN', false, stream_context_create(['http' => ['user_agent' => '']]));
        $headers = implode("\n", $http_response_header ?? []);

        $this->assertStringNotContainsStringIgnoringCase('Set-Cookie', $headers);
        $this->assertSame('INR', json_decode((string) $body, true)['pricing']['local']['currency']);
    }

    public function test_the_plans_api_gives_cad_when_the_country_is_unknown(): void
    {
        $local = json_decode($this->page('/api/pricing/plans.php'), true)['pricing']['local'];

        $this->assertSame('CAD', $local['currency']);
        $this->assertTrue($local['exact']);
        $this->assertEquals(30, $local['premium_payroll_monthly_price']);
    }

    public function test_the_terms_state_the_rupee_prices(): void
    {
        $text = html_entity_decode(strip_tags($this->page('/legal/terms.php')));

        $this->assertStringContainsString('In India, Premium is ₹399 a month or ₹3,999 a year and Premium with payroll ₹799 a month or ₹7,999 a year, GST included.', $text);
    }

    public function test_a_rupee_subscriber_changes_plan_by_checkout(): void
    {
        $pdo = $GLOBALS['pdo'];
        $tag = bin2hex(random_bytes(4));
        $pdo->prepare("INSERT INTO community_users (username, email, password_hash, email_verified) VALUES (?, ?, 'x', 1)")
            ->execute(["inr$tag", "inr$tag@example.test"]);
        $userId = (int) $pdo->lastInsertId();
        $pdo->prepare(
            "INSERT INTO premium_subscriptions
             (subscription_id, user_id, email, billing_cycle, amount, currency, charged_amount, charged_currency, start_date, end_date, status, payment_method,
              stripe_customer_id, stripe_subscription_id, auto_renew, plan_tier, environment, created_at)
             VALUES (?, ?, ?, 'monthly', 6.43, 'CAD', 399.00, 'INR', NOW(), DATE_ADD(NOW(), INTERVAL 1 MONTH), 'active', 'stripe',
              'cus_inr', ?, 1, 'premium', ?, NOW())"
        )->execute(["PREM-TEST-INR-$tag", $userId, "inr$tag@example.test", "sub_inr_$tag", current_environment()]);

        try {
            $html = $this->page('/community/users/subscription.php', $userId);
            $profile = $this->page('/community/users/profile.php', $userId);
        } finally {
            $pdo->prepare('DELETE FROM premium_subscriptions WHERE subscription_id = ?')->execute(["PREM-TEST-INR-$tag"]);
            $pdo->prepare('DELETE FROM community_users WHERE id = ?')->execute([$userId]);
        }

        $this->assertStringContainsString('₹399.00 INR/month', $html);
        $this->assertStringContainsString('href="../../pricing/premium/checkout/?billing=yearly&amp;plan=premium_payroll&amp;change=1"', $html);
        $this->assertStringContainsString('Premium with payroll, monthly: ₹799 a month', $html);
        $this->assertStringNotContainsString('billing=monthly&amp;plan=premium&amp;change=1', $html);
        $this->assertStringNotContainsString('>Add payroll</button>', $html);
        $this->assertStringContainsString('the unused part of this one is refunded', $html);
        $this->assertStringContainsString('Monthly, ₹399.00 INR', $profile);
    }
}
