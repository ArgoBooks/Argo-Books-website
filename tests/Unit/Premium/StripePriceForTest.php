<?php
declare(strict_types=1);

namespace Tests\Unit\Premium;

use PHPUnit\Framework\TestCase;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Stripe\StripeClient;

require_once PROJECT_ROOT . '/premium_stripe.php';

/**
 * Which Stripe price premium_stripe_price_for() keeps and which it replaces, with Stripe's answers read from tests/Fixtures/Stripe so no request leaves the machine.
 */
final class StripePriceForTest extends TestCase
{
    private FakePriceStripe $stripe;

    protected function setUp(): void
    {
        $this->stripe = new FakePriceStripe();
        ApiRequestor::setHttpClient($this->stripe);
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
    }

    private static function fixture(string $name): array
    {
        return json_decode((string) file_get_contents(PROJECT_ROOT . "/tests/Fixtures/Stripe/$name.json"), true);
    }

    private function priceFor(string $plan = 'premium', string $cycle = 'monthly', string $group = 'cad'): \Stripe\Price
    {
        return premium_stripe_price_for(new StripeClient(['api_key' => 'sk_test_fake']), $plan, $cycle, $group);
    }

    /** @return list<array{method: string, path: string, params: array}> */
    private function posts(string $path): array
    {
        return array_values(array_filter($this->stripe->requests, fn(array $r) => $r['method'] === 'post' && $r['path'] === $path));
    }

    /** The recorded price with both amounts, filed under India's group. */
    private static function rupeePrices(): array
    {
        $prices = self::fixture('prices-premium-monthly-with-inr');
        $prices['data'][0]['lookup_key'] = 'argo_premium_monthly_inr_399_3999_799_7999_incl';
        return $prices;
    }

    public function test_a_cad_price_with_no_other_currency_is_kept(): void
    {
        $this->stripe->prices = self::fixture('prices-premium-monthly-cad-only');

        $price = $this->priceFor();

        $this->assertSame('price_1RwB7tBq8xKdT0aPremMo', $price->id);
        $this->assertCount(1, $this->stripe->requests);
        $this->assertSame(['data.currency_options'], $this->stripe->requests[0]['params']['expand']);
        $this->assertSame(['argo_premium_monthly'], $this->stripe->requests[0]['params']['lookup_keys']);
    }

    public function test_a_cad_price_that_still_holds_a_rupee_amount_is_replaced_by_a_cad_only_one(): void
    {
        $this->stripe->prices = self::fixture('prices-premium-monthly-with-inr');

        $price = $this->priceFor();

        $created = $this->posts('/v1/prices');
        $this->assertCount(1, $created);
        $params = $created[0]['params'];
        $this->assertSame('cad', $params['currency']);
        $this->assertSame(1500, $params['unit_amount']);
        $this->assertSame('exclusive', $params['tax_behavior']);
        $this->assertArrayNotHasKey('currency_options', $params);
        $this->assertSame('argo_premium_monthly', $params['lookup_key']);
        $this->assertSame('true', $params['transfer_lookup_key']);
        $this->assertSame(['argo_price_group' => 'cad'], $params['metadata']);
        $this->assertSame('price_new_argo_premium_monthly', $price->id);
        $this->assertSame([], $this->posts('/v1/products'));
    }

    public function test_a_cad_amount_that_no_longer_matches_makes_a_new_price(): void
    {
        $prices = self::fixture('prices-premium-monthly-cad-only');
        $prices['data'][0]['unit_amount'] = 1200;
        $this->stripe->prices = $prices;

        $this->priceFor();

        $this->assertCount(1, $this->posts('/v1/prices'));
    }

    public function test_a_group_price_with_both_amounts_and_its_tax_treatment_is_kept(): void
    {
        $this->stripe->prices = self::rupeePrices();

        $price = $this->priceFor('premium', 'monthly', 'inr_399_3999_799_7999_incl');

        $this->assertSame('price_1SjQ2cBq8xKdT0aPremMo', $price->id);
        $this->assertSame(['argo_premium_monthly_inr_399_3999_799_7999_incl'], $this->stripe->requests[0]['params']['lookup_keys']);
        $this->assertSame([], $this->posts('/v1/prices'));
    }

    public function test_a_group_amount_that_no_longer_matches_makes_a_new_price(): void
    {
        $prices = self::rupeePrices();
        $prices['data'][0]['currency_options']['inr']['unit_amount'] = 49900;
        $this->stripe->prices = $prices;

        $this->priceFor('premium', 'monthly', 'inr_399_3999_799_7999_incl');

        $this->assertCount(1, $this->posts('/v1/prices'));
    }

    public function test_a_group_amount_with_tax_added_on_top_where_it_should_be_inside_makes_a_new_price(): void
    {
        $prices = self::rupeePrices();
        $prices['data'][0]['currency_options']['inr']['tax_behavior'] = 'exclusive';
        $this->stripe->prices = $prices;

        $this->priceFor('premium', 'monthly', 'inr_399_3999_799_7999_incl');

        $this->assertCount(1, $this->posts('/v1/prices'));
    }

    public function test_a_new_group_price_holds_the_cad_amount_and_the_groups_own_amount(): void
    {
        $this->stripe->prices = self::fixture('prices-none');

        $this->priceFor('premium', 'yearly', 'eur_9_90_incl');

        $params = $this->posts('/v1/prices')[0]['params'];
        $this->assertSame('cad', $params['currency']);
        $this->assertSame(15000, $params['unit_amount']);
        $this->assertSame('year', $params['recurring']['interval']);
        $this->assertSame(['eur' => ['unit_amount' => 9000, 'tax_behavior' => 'inclusive']], $params['currency_options']);
        $this->assertSame('argo_premium_yearly_eur_9_90_incl', $params['lookup_key']);
        $this->assertSame(['argo_price_group' => 'eur_9_90_incl'], $params['metadata']);
    }

    public function test_a_group_where_tax_is_added_at_checkout_gets_an_exclusive_amount(): void
    {
        $this->stripe->prices = self::fixture('prices-none');

        $this->priceFor('premium', 'monthly', 'usd_12_120_24_240_excl');

        $params = $this->posts('/v1/prices')[0]['params'];
        $this->assertSame(['usd' => ['unit_amount' => 1200, 'tax_behavior' => 'exclusive']], $params['currency_options']);
    }

    public function test_a_zero_decimal_currency_is_sent_in_whole_units(): void
    {
        $this->stripe->prices = self::fixture('prices-none');

        $this->priceFor('premium', 'monthly', 'jpy_980_9800_incl');
        $this->priceFor('premium', 'monthly', 'krw_9900_99000_incl');
        $this->priceFor('premium', 'monthly', 'isk_1990_19900_incl');

        $created = $this->posts('/v1/prices');
        $this->assertSame(980, $created[0]['params']['currency_options']['jpy']['unit_amount']);
        $this->assertSame(9900, $created[1]['params']['currency_options']['krw']['unit_amount']);
        // Stripe takes the Icelandic krona in hundredths even though it has no smaller unit in use.
        $this->assertSame(199000, $created[2]['params']['currency_options']['isk']['unit_amount']);
    }

    public function test_the_first_payroll_price_makes_its_product(): void
    {
        $this->stripe->prices = self::fixture('prices-none');
        $this->stripe->productMissing = true;

        $this->priceFor('premium_payroll', 'yearly');

        $product = $this->posts('/v1/products');
        $this->assertCount(1, $product);
        $this->assertSame('argo_books_premium_payroll', $product[0]['params']['id']);
        $params = $this->posts('/v1/prices')[0]['params'];
        $this->assertSame(30000, $params['unit_amount']);
        $this->assertSame('year', $params['recurring']['interval']);
        $this->assertArrayNotHasKey('currency_options', $params);
        $this->assertSame('argo_premium_payroll_yearly', $params['lookup_key']);
    }

    public function test_a_payroll_group_price_charges_its_own_payroll_amount(): void
    {
        $this->stripe->prices = self::fixture('prices-none');

        $this->priceFor('premium_payroll', 'yearly', 'inr_399_3999_799_7999_incl');
        $this->priceFor('premium_payroll', 'monthly', 'zar_99_990_199_1990_incl');

        $created = $this->posts('/v1/prices');
        $this->assertSame(30000, $created[0]['params']['unit_amount']);
        $this->assertSame(['inr' => ['unit_amount' => 799900, 'tax_behavior' => 'inclusive']], $created[0]['params']['currency_options']);
        $this->assertSame('argo_premium_payroll_yearly_inr_399_3999_799_7999_incl', $created[0]['params']['lookup_key']);
        $this->assertSame(['zar' => ['unit_amount' => 19900, 'tax_behavior' => 'inclusive']], $created[1]['params']['currency_options']);
    }

    public function test_a_group_without_a_payroll_price_or_an_unknown_group_has_no_price(): void
    {
        foreach ([['premium_payroll', 'eur_9_90_incl'], ['premium', 'no_such_group']] as [$plan, $group]) {
            try {
                $this->priceFor($plan, 'monthly', $group);
                $this->fail("$plan in $group should have no price");
            } catch (\InvalidArgumentException) {
            }
        }
        $this->assertSame([], $this->stripe->requests);
    }
}

/** Answers the price lookup with a recorded price list, the product lookup with the product or Stripe's missing-product error, and echoes back what is created. */
final class FakePriceStripe implements ClientInterface
{
    /** @var list<array{method: string, path: string, params: array}> */
    public array $requests = [];
    public array $prices = [];
    public bool $productMissing = false;

    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
    {
        $path = (string) parse_url($absUrl, PHP_URL_PATH);
        $this->requests[] = ['method' => $method, 'path' => $path, 'params' => $params];
        [$body, $status] = match (true) {
            $method === 'get' && $path === '/v1/prices' => [$this->prices, 200],
            $method === 'get' && str_starts_with($path, '/v1/products/') => $this->productMissing
                ? [json_decode((string) file_get_contents(PROJECT_ROOT . '/tests/Fixtures/Stripe/product-missing.json'), true), 404]
                : [json_decode((string) file_get_contents(PROJECT_ROOT . '/tests/Fixtures/Stripe/product-premium.json'), true), 200],
            $method === 'post' && $path === '/v1/products' => [['object' => 'product'] + $params, 200],
            $method === 'post' && $path === '/v1/prices' => [['id' => 'price_new_' . $params['lookup_key'], 'object' => 'price'] + $params, 200],
            default => throw new \RuntimeException("Unexpected Stripe request: $method $absUrl"),
        };
        return [json_encode($body), $status, []];
    }
}
