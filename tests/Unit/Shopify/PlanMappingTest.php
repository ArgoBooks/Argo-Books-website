<?php
declare(strict_types=1);

namespace Tests\Unit\Shopify;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/shopify/lib/billing.php';

final class PlanMappingTest extends TestCase
{
    private const ENV_KEYS = ['APP_ENV', 'SHOPIFY_NO_CHARGE_SHOPS'];

    private array $savedEnv = [];

    protected function setUp(): void
    {
        foreach (self::ENV_KEYS as $key) {
            $this->savedEnv[$key] = $_ENV[$key] ?? null;
        }
        unset($_ENV['SHOPIFY_NO_CHARGE_SHOPS']);
    }

    protected function tearDown(): void
    {
        foreach ($this->savedEnv as $key => $value) {
            if ($value === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $value;
            }
        }
    }

    private static function priced(string $handle, string $amount): array
    {
        return self::subscription($handle, ['items' => [['handle' => $handle, 'price' => ['amount' => $amount]]]]);
    }

    private static function subscription(string $handle, array $extra = []): array
    {
        return array_merge([
            'trialEndsAt' => null,
            'cancelAtEndOfCycle' => false,
            'currentBillingCycle' => ['startTime' => '2026-12-01T00:00:00Z', 'endTime' => '2026-12-31T00:00:00Z'],
            'items' => [['handle' => $handle]],
            'pendingUpdate' => null,
        ], $extra);
    }

    public function testNullIsFree(): void
    {
        $plan = shopify_plan_from_subscription(null);

        $this->assertSame('free', $plan['handle']);
        $this->assertNull($plan['tier']);
        $this->assertNull($plan['ends_at']);
        $this->assertNull($plan['trial_ends_at']);
        $this->assertFalse($plan['cancel_at_end']);

        $this->assertSame('free', shopify_plan_from_subscription(self::subscription('free'))['handle']);
        $this->assertNull(shopify_plan_from_subscription(self::subscription('free'))['tier']);
    }

    public function testPremiumItem(): void
    {
        $plan = shopify_plan_from_subscription(self::subscription('premium'));

        $this->assertSame('premium', $plan['handle']);
        $this->assertSame('premium', $plan['tier']);
        $this->assertSame('2026-12-31T00:00:00Z', $plan['ends_at']);
        $this->assertFalse($plan['cancel_at_end']);
    }

    public function testPayrollItem(): void
    {
        $plan = shopify_plan_from_subscription(self::subscription('premium-payroll'));

        $this->assertSame('premium-payroll', $plan['handle']);
        $this->assertSame('premium_payroll', $plan['tier']);
    }

    public function testTrialWithoutCycleUsesTrialEnd(): void
    {
        $plan = shopify_plan_from_subscription(self::subscription('premium', [
            'trialEndsAt' => '2027-01-04T00:00:00Z',
            'currentBillingCycle' => null,
        ]));

        $this->assertSame('premium', $plan['tier']);
        $this->assertSame('2027-01-04T00:00:00Z', $plan['ends_at']);
        $this->assertSame('2027-01-04T00:00:00Z', $plan['trial_ends_at']);
    }

    public function testPendingDowngradeToFreeEndsAtCycleEnd(): void
    {
        $toFree = shopify_plan_from_subscription(self::subscription('premium', ['pendingUpdate' => ['items' => [['handle' => 'free']]]]));
        $this->assertTrue($toFree['cancel_at_end']);
        $this->assertSame('premium', $toFree['tier']);

        $toPremium = shopify_plan_from_subscription(self::subscription('premium-payroll', ['pendingUpdate' => ['items' => [['handle' => 'premium']]]]));
        $this->assertFalse($toPremium['cancel_at_end']);
        $this->assertSame('premium_payroll', $toPremium['tier']);
    }

    public function testCancelAtEndOfCycle(): void
    {
        $plan = shopify_plan_from_subscription(self::subscription('premium', ['cancelAtEndOfCycle' => true]));

        $this->assertTrue($plan['cancel_at_end']);
        $this->assertSame('premium', $plan['tier']);
        $this->assertSame('2026-12-31T00:00:00Z', $plan['ends_at']);
    }

    public function testNoChargePaidPlanIsFreeInProduction(): void
    {
        $_ENV['APP_ENV'] = 'production';

        $plan = shopify_plan_from_subscription(self::priced('premium-payroll', '0.0'), 'merchant.myshopify.com', false);
        $this->assertSame('free', $plan['handle']);
        $this->assertNull($plan['tier']);
        $this->assertNull($plan['ends_at']);

        $tiered = self::subscription('premium', ['items' => [[
            'handle' => 'premium',
            'price' => ['tiers' => [['amount' => '0', 'amountPerUnit' => null], ['amount' => null, 'amountPerUnit' => '0.00']]],
        ]]]);
        $this->assertSame('free', shopify_plan_from_subscription($tiered, 'merchant.myshopify.com', false)['handle']);
    }

    public function testDevelopmentStoreIsFreeInProductionWhateverThePrice(): void
    {
        $_ENV['APP_ENV'] = 'production';

        $plan = shopify_plan_from_subscription(self::priced('premium-payroll', '22.00'), 'partner.myshopify.com', true);
        $this->assertSame('free', $plan['handle']);
        $this->assertNull($plan['tier']);
    }

    public function testStoreNotReadYetIsFreeInProduction(): void
    {
        $_ENV['APP_ENV'] = 'production';

        $this->assertSame('free', shopify_plan_from_subscription(self::priced('premium', '11.00'), 'merchant.myshopify.com')['handle']);
        $this->assertSame('free', shopify_plan_from_subscription(self::priced('premium', '11.00'), 'merchant.myshopify.com', null)['handle']);
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function unreadablePrices(): array
    {
        return [
            'no price' => [null],
            'empty fragment' => [[]],
            'amount not a number' => [['amount' => 'USD']],
            'amount missing' => [['amount' => null]],
            'negative amount' => [['amount' => '-11.00']],
            'nested money object' => [['amount' => ['amount' => '11.00', 'currencyCode' => 'USD']]],
            'empty tiers' => [['tiers' => []]],
            'unreadable tiers' => [['tiers' => [['amount' => 'x', 'amountPerUnit' => null], 'oops']]],
        ];
    }

    #[DataProvider('unreadablePrices')]
    public function testUnreadablePriceIsFreeInProduction(mixed $price): void
    {
        $_ENV['APP_ENV'] = 'production';

        $item = ['handle' => 'premium'];
        if ($price !== null) {
            $item['price'] = $price;
        }
        $subscription = self::subscription('premium', ['items' => [$item]]);
        $this->assertFalse(shopify_item_is_charged($item));
        $this->assertSame('free', shopify_plan_from_subscription($subscription, 'merchant.myshopify.com', false)['handle']);
    }

    public function testNoChargePaidPlanKeepsItsHandleOnSandbox(): void
    {
        $_ENV['APP_ENV'] = 'sandbox';

        $plan = shopify_plan_from_subscription(self::priced('premium', '0.0'), 'partner.myshopify.com', true);
        $this->assertSame('premium', $plan['handle']);
        $this->assertSame('premium', $plan['tier']);

        $this->assertSame('premium', shopify_plan_from_subscription(self::subscription('premium'), 'partner.myshopify.com')['tier']);
    }

    public function testListedShopKeepsANoChargePaidPlan(): void
    {
        $_ENV['APP_ENV'] = 'production';
        $_ENV['SHOPIFY_NO_CHARGE_SHOPS'] = 'other.myshopify.com, Review-Store.myshopify.com';

        $plan = shopify_plan_from_subscription(self::priced('premium-payroll', '0'), 'review-store.myshopify.com', true);
        $this->assertSame('premium-payroll', $plan['handle']);
        $this->assertSame('premium_payroll', $plan['tier']);

        $this->assertSame('free', shopify_plan_from_subscription(self::priced('premium-payroll', '0'), 'unlisted.myshopify.com', false)['handle']);
        $this->assertSame('free', shopify_plan_from_subscription(self::priced('premium-payroll', '22.00'), 'unlisted.myshopify.com', true)['handle']);
    }

    public function testChargedPaidPlanIsPaidInProduction(): void
    {
        $_ENV['APP_ENV'] = 'production';

        $plan = shopify_plan_from_subscription(self::priced('premium', '11.0'), 'merchant.myshopify.com', false);
        $this->assertSame('premium', $plan['handle']);
        $this->assertSame('premium', $plan['tier']);

        $tiered = self::subscription('premium-payroll', ['items' => [[
            'handle' => 'premium-payroll',
            'price' => ['tiers' => [['amount' => '22.00', 'amountPerUnit' => null]]],
        ]]]);
        $this->assertSame('premium_payroll', shopify_plan_from_subscription($tiered, 'merchant.myshopify.com', false)['tier']);
    }
}
