<?php
declare(strict_types=1);

namespace Tests\Unit\Premium;

use PHPUnit\Framework\TestCase;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Stripe\StripeClient;

require_once PROJECT_ROOT . '/premium_stripe.php';

/**
 * The billing page setup premium_stripe_portal_session() asks Stripe for, with Stripe answered by a stand-in so no request leaves the machine.
 */
final class StripePortalSetupTest extends TestCase
{
    private FakePortalStripe $stripe;

    protected function setUp(): void
    {
        $this->stripe = new FakePortalStripe();
        ApiRequestor::setHttpClient($this->stripe);
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
    }

    private function openPage(array $arg = []): void
    {
        premium_stripe_portal_session(new StripeClient(['api_key' => 'sk_test_fake']), $arg + ['customer' => 'cus_test', 'return_url' => 'https://example.test/']);
    }

    /** The one POST the page made to $path. */
    private function posted(string $path): array
    {
        $posts = array_values(array_filter(
            $this->stripe->requests,
            fn(array $request) => $request['method'] === 'post' && parse_url($request['url'], PHP_URL_PATH) === $path
        ));
        $this->assertCount(1, $posts, "one POST to $path");
        return $posts[0];
    }

    public function test_a_plan_switch_keeps_a_free_trial_going(): void
    {
        $this->openPage();

        $setup = $this->posted('/v1/billing_portal/configurations');
        $this->assertSame('continue_trial', $setup['params']['features']['subscription_update']['trial_update_behavior']);
        $this->assertContains('Stripe-Version: 2025-09-30.clover', $setup['headers']);
    }

    public function test_a_subscriber_on_an_older_price_finds_it_in_the_page_setup(): void
    {
        $this->openPage(['current_price' => ['id' => 'price_older_monthly', 'product' => 'argo_books_premium', 'interval' => 'month']]);

        $setup = $this->posted('/v1/billing_portal/configurations');
        $products = $setup['params']['features']['subscription_update']['products'];
        $this->assertSame(['price_older_monthly', 'price_argo_premium_yearly'], $products[0]['prices']);
        $this->assertSame(['price_argo_premium_payroll_monthly', 'price_argo_premium_payroll_yearly'], $products[1]['prices']);
        $this->assertStringStartsWith('price_older_monthly,', $setup['params']['metadata']['argo_premium_prices']);
    }

    public function test_add_payroll_from_an_older_price_moves_to_the_current_payroll_price(): void
    {
        $this->openPage([
            'current_price' => ['id' => 'price_older_monthly', 'product' => 'argo_books_premium', 'interval' => 'month'],
            'switch' => ['subscription' => 'sub_test', 'item' => 'si_test', 'plan' => 'premium_payroll', 'cycle' => 'monthly'],
        ]);

        $session = $this->posted('/v1/billing_portal/sessions');
        $this->assertSame('bpc_test', $session['params']['configuration']);
        $this->assertSame('price_argo_premium_payroll_monthly', $session['params']['flow_data']['subscription_update_confirm']['items'][0]['price']);
    }

    public function test_a_subscription_billed_in_rupees_gets_a_page_without_plan_switching(): void
    {
        $this->openPage(['plan_switching' => false]);

        $setup = $this->posted('/v1/billing_portal/configurations');
        $this->assertSame(['enabled' => 'false'], $setup['params']['features']['subscription_update']);
        $this->assertSame('0', $setup['params']['metadata']['argo_plan_switching']);
    }

    public function test_a_price_from_another_product_is_left_out(): void
    {
        $this->openPage(['current_price' => ['id' => 'price_elsewhere', 'product' => 'some_other_product', 'interval' => 'month']]);

        $setup = $this->posted('/v1/billing_portal/configurations');
        $this->assertStringNotContainsString('price_elsewhere', $setup['params']['metadata']['argo_premium_prices']);
    }

    /** The price ids the page setup offers, by product. */
    private function offered(): array
    {
        $setup = $this->posted('/v1/billing_portal/configurations');
        $offered = [];
        foreach ($setup['params']['features']['subscription_update']['products'] ?? [] as $product) {
            $offered[$product['product']] = $product['prices'];
        }
        return $offered;
    }

    public function test_a_subscriber_in_a_price_group_switches_between_that_groups_prices(): void
    {
        $this->openPage(['premium_group' => 'inr_399_3999_799_7999_incl']);

        $this->assertSame([
            'argo_books_premium' => ['price_argo_premium_monthly_inr_399_3999_799_7999_incl', 'price_argo_premium_yearly_inr_399_3999_799_7999_incl'],
            'argo_books_premium_payroll' => ['price_argo_premium_payroll_monthly_inr_399_3999_799_7999_incl', 'price_argo_premium_payroll_yearly_inr_399_3999_799_7999_incl'],
        ], $this->offered());
    }

    public function test_a_group_takes_payroll_from_the_group_that_prices_it_in_the_same_currency(): void
    {
        $this->openPage(['premium_group' => 'usd_9_90_excl']);

        $offered = $this->offered();
        $this->assertSame(['price_argo_premium_monthly_usd_9_90_excl', 'price_argo_premium_yearly_usd_9_90_excl'], $offered['argo_books_premium']);
        $this->assertSame(['price_argo_premium_payroll_monthly_usd_12_120_24_240_excl', 'price_argo_premium_payroll_yearly_usd_12_120_24_240_excl'], $offered['argo_books_premium_payroll']);
    }

    public function test_a_euro_group_takes_payroll_from_irelands_price(): void
    {
        $this->openPage(['premium_group' => 'eur_9_90_incl']);

        $offered = $this->offered();
        $this->assertSame(['price_argo_premium_monthly_eur_9_90_incl', 'price_argo_premium_yearly_eur_9_90_incl'], $offered['argo_books_premium']);
        $this->assertSame(['price_argo_premium_payroll_monthly_eur_10_100_20_200_incl', 'price_argo_premium_payroll_yearly_eur_10_100_20_200_incl'], $offered['argo_books_premium_payroll']);
    }

    public function test_a_group_with_no_payroll_price_in_its_currency_offers_premium_only(): void
    {
        $this->openPage([
            'premium_group' => 'gbp_8_80_incl',
            'switch' => ['subscription' => 'sub_test', 'item' => 'si_test', 'plan' => 'premium_payroll', 'cycle' => 'monthly'],
        ]);

        $this->assertSame(['argo_books_premium' => ['price_argo_premium_monthly_gbp_8_80_incl', 'price_argo_premium_yearly_gbp_8_80_incl']], $this->offered());
        $this->assertArrayNotHasKey('flow_data', $this->posted('/v1/billing_portal/sessions')['params']);
    }

    public function test_a_subscriber_whose_group_is_unknown_gets_a_page_without_plan_switching(): void
    {
        foreach (['no_longer_a_group', null] as $group) {
            $this->stripe->requests = [];
            $this->openPage(['premium_group' => $group]);

            $setup = $this->posted('/v1/billing_portal/configurations');
            $this->assertSame(['enabled' => 'false'], $setup['params']['features']['subscription_update']);
        }
        $this->assertSame([], array_filter($this->stripe->requests, fn(array $request) => str_contains($request['url'], '/v1/prices')));
    }

    public function test_premium_and_payroll_come_from_the_groups_they_are_named_from(): void
    {
        $this->openPage(['premium_group' => 'usd_5_50_incl', 'payroll_group' => 'usd_12_120_24_240_excl']);

        $offered = $this->offered();
        $this->assertSame(['price_argo_premium_monthly_usd_5_50_incl', 'price_argo_premium_yearly_usd_5_50_incl'], $offered['argo_books_premium']);
        $this->assertSame(['price_argo_premium_payroll_monthly_usd_12_120_24_240_excl', 'price_argo_premium_payroll_yearly_usd_12_120_24_240_excl'], $offered['argo_books_premium_payroll']);
    }

    public function test_a_payroll_subscriber_where_payroll_is_not_offered_can_still_move_down_to_premium(): void
    {
        $this->openPage([
            'premium_group' => 'usd_5_50_incl',
            'payroll_group' => null,
            'current_price' => ['id' => 'price_us_payroll_monthly', 'product' => 'argo_books_premium_payroll', 'interval' => 'month'],
        ]);

        $offered = $this->offered();
        $this->assertSame(['price_argo_premium_monthly_usd_5_50_incl', 'price_argo_premium_yearly_usd_5_50_incl'], $offered['argo_books_premium']);
        $this->assertSame(['price_us_payroll_monthly'], $offered['argo_books_premium_payroll']);
    }

    public function test_a_premium_subscriber_where_payroll_is_not_offered_gets_premium_only(): void
    {
        $this->openPage(['premium_group' => 'cad', 'payroll_group' => null]);

        $this->assertSame(['argo_books_premium'], array_keys($this->offered()));
    }

    public function test_a_payroll_group_in_another_currency_is_not_offered(): void
    {
        $this->openPage(['premium_group' => 'eur_9_90_incl', 'payroll_group' => 'cad']);

        $this->assertSame(['argo_books_premium'], array_keys($this->offered()));
    }

    public function test_a_page_setup_past_the_first_hundred_is_found_and_reused(): void
    {
        $prices = 'price_argo_premium_monthly,price_argo_premium_yearly,price_argo_premium_payroll_monthly,price_argo_premium_payroll_yearly';
        $other = fn(int $i) => ['id' => "bpc_other_$i", 'object' => 'billing_portal.configuration', 'metadata' => ['argo_premium_prices' => "price_other_$i"]];
        $this->stripe->configurationPages = [
            ['object' => 'list', 'url' => '/v1/billing_portal/configurations', 'has_more' => true, 'data' => array_map($other, range(1, 100))],
            ['object' => 'list', 'url' => '/v1/billing_portal/configurations', 'has_more' => false, 'data' => [[
                'id' => 'bpc_found', 'object' => 'billing_portal.configuration',
                'metadata' => ['argo_premium_prices' => $prices, 'argo_portal_version' => PREMIUM_PORTAL_VERSION, 'argo_plan_switching' => '1'],
            ]]],
        ];

        $this->openPage();

        $creates = array_filter($this->stripe->requests, fn(array $r) => $r['method'] === 'post' && str_ends_with((string) parse_url($r['url'], PHP_URL_PATH), '/configurations'));
        $this->assertSame([], $creates);
        $this->assertSame('bpc_found', $this->posted('/v1/billing_portal/sessions')['params']['configuration']);
    }
}

/** Answers the Stripe calls a billing page makes: each plan's current price, no existing page setup, and a new setup and session. */
final class FakePortalStripe implements ClientInterface
{
    /** @var list<array{method: string, url: string, headers: array, params: array}> */
    public array $requests = [];
    /** The pages of existing page setups Stripe lists, one per request in turn. */
    public array $configurationPages = [['object' => 'list', 'url' => '/v1/billing_portal/configurations', 'data' => []]];
    private int $configurationPage = 0;

    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
    {
        $this->requests[] = ['method' => $method, 'url' => $absUrl, 'headers' => $headers, 'params' => $params];
        $body = match ([$method, parse_url($absUrl, PHP_URL_PATH)]) {
            ['get', '/v1/prices'] => ['object' => 'list', 'data' => [$this->price((string) $params['lookup_keys'][0])]],
            ['get', '/v1/billing_portal/configurations'] => $this->configurationPages[$this->configurationPage++] ?? ['object' => 'list', 'data' => []],
            ['post', '/v1/billing_portal/configurations'] => ['id' => 'bpc_test', 'object' => 'billing_portal.configuration'],
            ['post', '/v1/billing_portal/sessions'] => ['id' => 'bps_test', 'object' => 'billing_portal.session', 'url' => 'https://billing.stripe.com/p/session/test'],
            default => throw new \RuntimeException("Unexpected Stripe request: $method $absUrl"),
        };
        return [json_encode($body), 200, []];
    }

    /** The active price for a lookup key, at the amounts its price group gives, so the page creates no new price. */
    private function price(string $lookupKey): array
    {
        preg_match('/^argo_premium_(payroll_)?(monthly|yearly)(?:_(.+))?$/', $lookupKey, $match);
        $plan = $match[1] !== '' ? 'premium_payroll' : 'premium';
        $cycle = $match[2];
        $group = premium_price_groups()[$match[3] ?? 'cad'];
        $currency = strtolower($group['currency']);
        return [
            'id' => 'price_' . $lookupKey,
            'object' => 'price',
            'unit_amount' => premium_stripe_minor(premium_plan_price($plan, $cycle), 'CAD'),
            'currency' => 'cad',
            'currency_options' => $currency === 'cad' ? [] : [$currency => [
                'unit_amount' => premium_stripe_minor(premium_group_price($group, $plan, $cycle), $currency),
                'tax_behavior' => $group['tax_included'] ? 'inclusive' : 'exclusive',
            ]],
            'recurring' => ['interval' => $cycle === 'yearly' ? 'year' : 'month'],
        ];
    }
}
