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
}

/** Answers the Stripe calls a billing page makes: each plan's current price, no existing page setup, and a new setup and session. */
final class FakePortalStripe implements ClientInterface
{
    /** @var list<array{method: string, url: string, headers: array, params: array}> */
    public array $requests = [];

    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
    {
        $this->requests[] = ['method' => $method, 'url' => $absUrl, 'headers' => $headers, 'params' => $params];
        $body = match ([$method, parse_url($absUrl, PHP_URL_PATH)]) {
            ['get', '/v1/prices'] => ['object' => 'list', 'data' => [$this->price((string) $params['lookup_keys'][0])]],
            ['get', '/v1/billing_portal/configurations'] => ['object' => 'list', 'data' => []],
            ['post', '/v1/billing_portal/configurations'] => ['id' => 'bpc_test', 'object' => 'billing_portal.configuration'],
            ['post', '/v1/billing_portal/sessions'] => ['id' => 'bps_test', 'object' => 'billing_portal.session', 'url' => 'https://billing.stripe.com/p/session/test'],
            default => throw new \RuntimeException("Unexpected Stripe request: $method $absUrl"),
        };
        return [json_encode($body), 200, []];
    }

    /** The active price for a lookup key, at the amount config/pricing.php gives, so the page creates no new price. */
    private function price(string $lookupKey): array
    {
        $plan = str_contains($lookupKey, 'payroll') ? 'premium_payroll' : 'premium';
        $cycle = str_ends_with($lookupKey, 'yearly') ? 'yearly' : 'monthly';
        return [
            'id' => 'price_' . $lookupKey,
            'object' => 'price',
            'unit_amount' => (int) round(premium_plan_price($plan, $cycle) * 100),
            'currency' => 'cad',
            'currency_options' => ['inr' => ['unit_amount' => (int) round(premium_plan_price($plan, $cycle, 'INR') * 100), 'tax_behavior' => 'inclusive']],
            'recurring' => ['interval' => $cycle === 'yearly' ? 'year' : 'month'],
        ];
    }
}
