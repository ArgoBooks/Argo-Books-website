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

    /** The status line a page answers with, without following a redirect. */
    private function statusLine(string $path): string
    {
        $context = stream_context_create(['http' => ['follow_location' => 0, 'ignore_errors' => true]]);
        @file_get_contents(self::$baseUrl . $path, false, $context);
        return $http_response_header[0] ?? '';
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
        $this->assertStringContainsString('>Add payroll outside Canada</button>', $html);
        $this->assertStringContainsString('Add payroll outside Canada for CA$15 more a month.', $html);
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

    /** A signed-in user with an active Stripe subscription row, for the subscription page to show; returns the user's id and a function that removes both. */
    private function subscriber(string $currency = 'CAD', ?float $charged = null, string $tier = 'premium', ?string $priceGroup = null): array
    {
        $pdo = $GLOBALS['pdo'];
        $tag = bin2hex(random_bytes(4));
        $pdo->prepare("INSERT INTO community_users (username, email, password_hash, email_verified) VALUES (?, ?, 'x', 1)")
            ->execute(["sub$tag", "sub$tag@example.test"]);
        $userId = (int) $pdo->lastInsertId();
        $pdo->prepare(
            "INSERT INTO premium_subscriptions
             (subscription_id, user_id, email, billing_cycle, amount, currency, charged_amount, charged_currency, price_group, start_date, end_date, status, payment_method,
              stripe_customer_id, stripe_subscription_id, auto_renew, plan_tier, environment, created_at)
             VALUES (?, ?, ?, 'monthly', 10.00, 'CAD', ?, ?, ?, NOW(), DATE_ADD(NOW(), INTERVAL 1 MONTH), 'active', 'stripe',
              'cus_sub', ?, 1, ?, ?, NOW())"
        )->execute(["PREM-TEST-SUB-$tag", $userId, "sub$tag@example.test", $charged, $currency === 'CAD' ? null : $currency, $priceGroup, "sub_$tag", $tier, current_environment()]);
        return [$userId, function () use ($pdo, $tag, $userId): void {
            $pdo->prepare('DELETE FROM premium_subscriptions WHERE subscription_id = ?')->execute(["PREM-TEST-SUB-$tag"]);
            $pdo->prepare('DELETE FROM community_users WHERE id = ?')->execute([$userId]);
        }];
    }

    public function test_a_subscriber_where_premium_is_not_sold_is_offered_no_plan_change(): void
    {
        [$rupees, $removeRupees] = $this->subscriber('INR', 338.14);
        [$dollars, $removeDollars] = $this->subscriber();
        try {
            $rupeePage = $this->page('/community/users/subscription.php?country=CN', $rupees);
            $dollarPage = $this->page('/community/users/subscription.php?country=CN', $dollars);
        } finally {
            $removeRupees();
            $removeDollars();
        }

        $this->assertStringNotContainsString('change=1', $rupeePage);
        $this->assertStringContainsString('>Manage Billing</button>', $rupeePage);
        $this->assertStringNotContainsString('>Add payroll</button>', $dollarPage);
        $this->assertStringContainsString('>Manage Billing</button>', $dollarPage);
    }

    public function test_a_subscriber_outside_the_payroll_countries_can_still_add_payroll(): void
    {
        [$userId, $remove] = $this->subscriber();
        try {
            $mexico = $this->page('/community/users/subscription.php?country=MX', $userId);
        } finally {
            $remove();
        }

        $this->assertStringContainsString('>Add payroll</button>', $mexico);
    }

    public function test_an_account_without_a_subscription_outside_the_payroll_countries_is_offered_payroll(): void
    {
        $pdo = $GLOBALS['pdo'];
        $tag = bin2hex(random_bytes(4));
        $pdo->prepare("INSERT INTO community_users (username, email, password_hash, email_verified) VALUES (?, ?, 'x', 1)")
            ->execute(["nopay$tag", "nopay$tag@example.test"]);
        $userId = (int) $pdo->lastInsertId();
        try {
            $html = $this->page('/community/users/subscription.php?country=DE', $userId);
        } finally {
            $pdo->prepare('DELETE FROM community_users WHERE id = ?')->execute([$userId]);
        }

        $this->assertStringContainsString('Get the payroll plan', $html);
        $this->assertStringNotContainsString("can't be bought", html_entity_decode($html, ENT_QUOTES));
    }

    /** The text of the pricing page's FAQ answers for a visitor from $country. */
    private function faqText(string $country): string
    {
        $html = $this->page('/pricing/?country=' . $country);
        $start = strrpos($html, 'How does the Free plan work?');
        $this->assertNotFalse($start);
        return preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(substr($html, $start, 12000)), ENT_QUOTES));
    }

    public function test_the_faq_gives_each_plan_its_own_price_and_tax_note(): void
    {
        $us = $this->faqText('US');
        $this->assertStringContainsString('Premium is $12 USD/month or $120 USD/year, sales tax added at checkout. Premium with payroll is $24 USD/month or $240 USD/year, sales tax added at checkout.', $us);

        $india = $this->faqText('IN');
        $this->assertStringContainsString('Premium with payroll is ₹799 INR/month or ₹7,999 INR/year, GST included.', $india);
    }

    public function test_the_faq_gives_no_payroll_price_outside_the_payroll_countries(): void
    {
        $text = $this->faqText('DE');

        $this->assertStringContainsString('Premium is €9 EUR/month or €90 EUR/year, VAT included. See the plans', $text);
        $this->assertStringNotContainsString('CA$30', $text);
        $this->assertStringNotContainsString("can't be bought", $text);
        $this->assertStringContainsString('Premium is available at €9 EUR/month or €90 EUR/year, VAT included.', $text);
    }

    public function test_the_faq_offers_no_premium_price_where_premium_is_not_sold(): void
    {
        $text = $this->faqText('CN');

        $this->assertStringNotContainsString('Premium is available at', $text);
        $this->assertStringNotContainsString('Premium with payroll is $', $text);
        $this->assertStringContainsString("Premium can't be bought from your country.", $text);
    }

    public function test_add_payroll_states_the_difference_from_the_subscriptions_own_price(): void
    {
        [$us, $removeUs] = $this->subscriber('USD', 12.0, 'premium', 'usd_12_120_24_240_excl');
        [$pr, $removePr] = $this->subscriber('USD', 9.0, 'premium', 'usd_9_90_excl');
        try {
            $usPage = $this->page('/community/users/subscription.php?country=US', $us);
            $prPage = $this->page('/community/users/subscription.php?country=US', $pr);
        } finally {
            $removeUs();
            $removePr();
        }

        $this->assertStringContainsString('Add payroll for $12 USD more a month.', $usPage);
        $this->assertStringContainsString('Add payroll for $15 USD more a month.', $prPage);
    }

    public function test_the_price_line_shows_a_tax_inclusive_price_as_the_buyer_pays_it(): void
    {
        [$userId, $remove] = $this->subscriber('EUR', 7.56, 'premium', 'eur_9_90_incl');
        try {
            $html = $this->page('/community/users/subscription.php?country=DE', $userId);
            $profile = $this->page('/community/users/profile.php?country=DE', $userId);
        } finally {
            $remove();
        }

        $this->assertStringContainsString('€9.00 EUR/month', $html);
        $this->assertStringNotContainsString('7.56', $html);
        $this->assertStringContainsString('Monthly, €9.00 EUR', $profile);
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
            ->execute([json_encode(['USD' => 1, 'CAD' => 1.37, 'INR' => 85, 'HKD' => 7.8])]);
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
            $html = $this->page('/pricing/?country=HK');
        } finally {
            $restore();
        }

        $this->assertStringContainsString('<span class="pcard-currency">&asymp; HK$</span>', $html);
        $this->assertStringContainsString('data-cycle="monthly">88</span>', $html);
        $this->assertStringContainsString('HKD/month', $html);
        $this->assertStringContainsString("CA$15 a month, charged in your currency at Stripe&#039;s rate, plus any sales tax", $html);
        $this->assertStringContainsString('Billed annually at CA$150, about HK$880 HKD', $html);
        $this->assertStringContainsString('Save up to about HK$176', $html);
        $this->assertStringContainsString('Premium for about HK$88 HKD/month', $html);
        $this->assertStringNotContainsString('included</p>', $html);
    }

    public function test_a_visitor_from_the_us_sees_dollar_prices_with_tax_added_at_checkout(): void
    {
        $html = $this->page('/pricing/?country=US');

        $this->assertStringContainsString('<span class="pcard-currency">$</span>', $html);
        $this->assertStringContainsString('data-cycle="monthly">12</span>', $html);
        $this->assertStringContainsString('data-cycle="monthly">24</span>', $html);
        $this->assertStringContainsString('USD/month', $html);
        $this->assertStringContainsString('Billed annually at $120 USD', $html);
        $this->assertStringContainsString('Billed annually at $240 USD', $html);
        $this->assertStringContainsString('<p class="pcard-alt">Sales tax added at checkout</p>', $html);
        $this->assertStringNotContainsString('&asymp;', $html);
    }

    public function test_a_visitor_from_germany_sees_euro_prices_with_vat_included(): void
    {
        $html = $this->page('/pricing/?country=DE');

        $this->assertStringContainsString('<span class="pcard-currency">€</span>', $html);
        $this->assertStringContainsString('data-cycle="monthly">9</span>', $html);
        $this->assertStringContainsString('data-cycle="yearly">7.50</span>', $html);
        $this->assertStringContainsString('Billed annually at €90 EUR', $html);
        $this->assertStringContainsString('<p class="pcard-alt">VAT included</p>', $html);
    }

    public function test_payroll_is_left_off_the_cards_outside_the_payroll_countries(): void
    {
        $html = $this->page('/pricing/?country=DE');

        $this->assertSame(2, substr_count($html, 'class="pcard '));
        $this->assertStringContainsString('class="pcards-grid pcards-grid-two"', $html);
        $this->assertStringNotContainsString('id="premium-payroll"', $html);
        $this->assertStringNotContainsString('plan=premium_payroll', $html);
        $this->assertStringContainsString('Save up to €18', $html);
    }

    public function test_a_visitor_sent_for_payroll_sees_its_card_outside_the_payroll_countries(): void
    {
        $html = $this->page('/pricing/?country=MX&plan=premium_payroll');

        $this->assertSame(3, substr_count($html, 'class="pcard '));
        $this->assertStringContainsString('id="premium-payroll"', $html);
        $this->assertStringContainsString('data-plan="premium_payroll"', $html);
    }

    public function test_a_payroll_checkout_outside_the_payroll_countries_goes_on_to_sign_in(): void
    {
        $this->assertStringContainsString(' 302 ', $this->statusLine('/pricing/premium/checkout/?billing=monthly&plan=premium_payroll&country=MX'));
        $this->assertStringContainsString(' 403 ', $this->statusLine('/pricing/premium/checkout/?billing=monthly&plan=premium_payroll&country=CN'));
    }

    public function test_a_payroll_country_gets_its_own_payroll_price_on_the_cards(): void
    {
        $html = $this->page('/pricing/?country=ZA');

        $this->assertSame(3, substr_count($html, 'class="pcard '));
        $this->assertStringContainsString('data-cycle="monthly">199</span>', $html);
        $this->assertStringContainsString('Billed annually at R1,990 ZAR', $html);
    }

    public function test_the_plans_api_says_whether_payroll_is_offered(): void
    {
        $this->assertFalse(json_decode($this->page('/api/pricing/plans.php?country=DE'), true)['pricing']['local']['payroll_offered']);
        $this->assertTrue(json_decode($this->page('/api/pricing/plans.php?country=ZA'), true)['pricing']['local']['payroll_offered']);
        $this->assertTrue(json_decode($this->page('/api/pricing/plans.php'), true)['pricing']['local']['payroll_offered']);
    }

    public function test_a_currency_written_after_the_number_keeps_its_place(): void
    {
        $html = $this->page('/pricing/?country=PL');

        $this->assertStringContainsString('data-cycle="monthly">19</span>', $html);
        $this->assertStringContainsString('<span class="pcard-period">zł/month</span>', $html);
        $this->assertStringContainsString('19 zł/month', $html);
        $this->assertStringContainsString('Billed annually at 190 zł', $html);
    }

    public function test_a_visitor_where_premium_is_not_sold_gets_the_free_plan_and_no_checkout(): void
    {
        $html = $this->page('/pricing/?country=CN');

        $this->assertStringContainsString('class="pcard pcard-unavailable"', $html);
        $this->assertStringContainsString("Premium can't be bought from your country.", html_entity_decode($html, ENT_QUOTES));
        $this->assertStringNotContainsString('href="premium/?billing', $html);
        $this->assertStringContainsString('class="pcard pcard-free"', $html);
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

    public function test_the_plans_api_gives_a_table_price_and_its_tax_note(): void
    {
        $local = json_decode($this->page('/api/pricing/plans.php?country=DE'), true)['pricing']['local'];

        $this->assertSame('EUR', $local['currency']);
        $this->assertSame('€', $local['symbol']);
        $this->assertTrue($local['exact']);
        $this->assertTrue($local['sellable']);
        $this->assertEquals(9, $local['premium_monthly_price']);
        $this->assertEquals(90, $local['premium_yearly_price']);
        $this->assertSame('VAT included', $local['tax_note']);
        // Older app versions write "GST included" whenever this is true.
        $this->assertFalse($local['tax_included']);
    }

    public function test_the_plans_api_says_where_premium_is_not_sold(): void
    {
        $local = json_decode($this->page('/api/pricing/plans.php?country=CN'), true)['pricing']['local'];

        $this->assertFalse($local['sellable']);
        $this->assertSame('CAD', $local['currency']);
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

    public function test_the_terms_say_local_prices_are_charged_as_shown(): void
    {
        $text = preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($this->page('/legal/terms.php')), ENT_QUOTES));

        $this->assertStringContainsString('Where we offer Premium in your own currency, you pay the price shown in that currency on our pricing page, which also says whether tax is included in it or added at checkout.', $text);
        $this->assertStringNotContainsString('₹', $text);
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
        $this->assertStringContainsString('starts a new subscription at its price, GST included, and the unused part of this one is refunded', $html);
        $this->assertStringContainsString('Monthly, ₹399.00 INR', $profile);
    }
}
