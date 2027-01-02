<?php
declare(strict_types=1);

namespace Tests\Integration\Shopify;

use Tests\Helpers\DatabaseTestCase;

require_once PROJECT_ROOT . '/shopify/lib/billing.php';
require_once PROJECT_ROOT . '/shopify/lib/session.php';
require_once PROJECT_ROOT . '/shopify/lib/webhooks.php';
require_once PROJECT_ROOT . '/shopify/lib/desktop_api.php';

final class BillingTest extends DatabaseTestCase
{
    private const ENV_KEYS = ['SHOPIFY_API_KEY', 'SHOPIFY_API_SECRET', 'SHOPIFY_APP_HANDLE', 'SHOPIFY_PARTNER_ID', 'SHOPIFY_PARTNER_TOKEN', 'SHOPIFY_APP_GID'];

    private int $shopId;
    private string $domain;
    private string $deviceId;
    private array $savedEnv = [];
    private array $savedServer = [];

    /** The subscription the Partner API stand-in reports, or null for none. */
    private ?array $subscription = null;
    private bool $partnerFails = false;
    private int $partnerCalls = 0;
    /** When set, the Partner API answers with this data in place of the subscription. */
    private ?array $partnerData = null;
    /** When set, runs inside the Partner API call, before it answers. */
    private ?\Closure $duringRead = null;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::ENV_KEYS as $key) {
            $this->savedEnv[$key] = $_ENV[$key] ?? null;
        }
        $this->savedServer = $_SERVER;
        $_ENV['SHOPIFY_API_KEY'] = 'test-client-id';
        $_ENV['SHOPIFY_API_SECRET'] = 'test-app-secret';
        $_ENV['SHOPIFY_APP_HANDLE'] = 'argo-books-test';
        $_ENV['SHOPIFY_PARTNER_ID'] = '123';
        $_ENV['SHOPIFY_PARTNER_TOKEN'] = 'prtapi_test';
        $_ENV['SHOPIFY_APP_GID'] = 'gid://shopify/App/42';

        $this->domain = 'a6-billing-' . bin2hex(random_bytes(4)) . '.myshopify.com';
        $this->shopId = (int) shopify_shop_upsert($this->pdo, $this->domain)['id'];
        $this->pdo->prepare('UPDATE shopify_shops SET shop_gid = ? WHERE id = ? AND environment = ?')
            ->execute(['gid://shopify/Shop/' . random_int(1000, 999999), $this->shopId, current_environment()]);
        $this->deviceId = 'a6-device-' . bin2hex(random_bytes(6));

        shopify_http_fake(function (string $method, string $url, array $headers, ?string $body): array {
            $this->assertStringStartsWith('https://partners.shopify.com/123/api/' . SHOPIFY_API_VERSION . '/graphql.json', $url);
            $sent = json_decode((string) $body, true);
            $this->assertStringContainsString('activeSubscription(', (string) $sent['query']);
            $this->assertSame('gid://shopify/App/42', $sent['variables']['appId']);
            $this->partnerCalls++;
            if ($this->partnerFails) {
                return ['status' => 503, 'headers' => [], 'body' => 'Service Unavailable'];
            }
            if ($this->duringRead !== null) {
                $during = $this->duringRead;
                $this->duringRead = null;
                $during();
            }
            $data = $this->partnerData ?? ['activeSubscription' => $this->subscription];
            return ['status' => 200, 'headers' => [], 'body' => json_encode(['data' => $data])];
        });
    }

    protected function tearDown(): void
    {
        shopify_http_fake(null);
        foreach ($this->savedEnv as $key => $value) {
            if ($value === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $value;
            }
        }
        $_SERVER = $this->savedServer;
        parent::tearDown();
    }

    private static function iso(int $secondsFromNow): string
    {
        return gmdate('Y-m-d\TH:i:s\Z', time() + $secondsFromNow);
    }

    private static function paid(string $handle, bool $cancelAtEnd = false, int $endsIn = 30 * 86400): array
    {
        return shopify_plan_from_subscription(self::subscription($handle, $cancelAtEnd, $endsIn));
    }

    private static function subscription(string $handle, bool $cancelAtEnd = false, int $endsIn = 30 * 86400, ?array $pendingUpdate = null): array
    {
        return [
            'trialEndsAt' => null,
            'cancelAtEndOfCycle' => $cancelAtEnd,
            'currentBillingCycle' => ['startTime' => self::iso(-86400), 'endTime' => self::iso($endsIn)],
            'items' => [['handle' => $handle]],
            'pendingUpdate' => $pendingUpdate,
        ];
    }

    private function pair(): void
    {
        $tag = bin2hex(random_bytes(6));
        $this->pdo->prepare(
            "INSERT INTO shopify_connections (environment, shop_id, token_hash, owner_identity_hash, company_uid, device_id)
             VALUES (?, ?, ?, ?, 'company-a6', ?)"
        )->execute([current_environment(), $this->shopId, hash('sha256', 'token' . $tag), hash('sha256', $this->deviceId), $this->deviceId]);
    }

    private function shop(): array
    {
        return shopify_shop($this->pdo, $this->shopId);
    }

    /** @return list<array> */
    private function premiumRows(): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM premium_subscriptions WHERE shopify_shop_id = ? AND environment = ?');
        $stmt->execute([$this->shopId, current_environment()]);
        return $stmt->fetchAll();
    }

    private function premiumRow(): array
    {
        $rows = $this->premiumRows();
        $this->assertCount(1, $rows, 'the shop has one Premium row');
        return $rows[0];
    }

    /** @return list<array> */
    private function keyRows(string $subscriptionId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM premium_subscription_keys WHERE subscription_id = ?');
        $stmt->execute([$subscriptionId]);
        return $stmt->fetchAll();
    }

    public function testFirstPaidPlanCreatesRowAndKey(): void
    {
        shopify_plan_apply($this->pdo, $this->shopId, self::paid('premium'));

        $row = $this->premiumRow();
        $this->assertSame('USD', $row['currency']);
        $this->assertSame('11.00', $row['amount']);
        $this->assertSame('shopify', $row['payment_method']);
        $this->assertSame('premium', $row['plan_tier']);
        $this->assertSame('monthly', $row['billing_cycle']);
        $this->assertSame('active', $row['status']);
        $this->assertSame(1, (int) $row['auto_renew']);
        $this->assertNull($row['email']);
        $this->assertSame(current_environment(), $row['environment']);
        $this->assertMatchesRegularExpression('/^PREM(-[2-9A-HJKMNP-TV-Z]{4}){4}$/D', $row['subscription_id']);

        $keys = $this->keyRows($row['subscription_id']);
        $this->assertCount(1, $keys);
        $this->assertSame($row['subscription_id'], $keys[0]['subscription_key']);
        $this->assertSame(1, (int) $keys[0]['duration_months']);
        $this->assertSame('Shopify plan', $keys[0]['notes']);
        $this->assertNull($keys[0]['redeemed_at'], 'an unpaired shop leaves the key for the desktop to claim');
        $this->assertNull($keys[0]['device_id']);
        $this->assertNull($keys[0]['email']);

        $shop = $this->shop();
        $this->assertSame('premium', $shop['plan_handle']);
        $this->assertSame($row['subscription_id'], $shop['subscription_id']);
        $this->assertNotNull($shop['plan_cycle_end_at']);
        $this->assertSame(0, (int) $shop['cancel_at_cycle_end']);
    }

    public function testPairedShopKeyIsBound(): void
    {
        $this->pair();
        shopify_plan_apply($this->pdo, $this->shopId, self::paid('premium'));

        $row = $this->premiumRow();
        $key = $this->keyRows($row['subscription_id'])[0];
        $this->assertSame($this->deviceId, $key['device_id']);
        $this->assertNotNull($key['redeemed_at']);

        $result = validate_license($row['subscription_id'], $this->deviceId);
        $this->assertTrue($result['success'], json_encode($result));
        $this->assertSame('valid', $result['status']);
        $this->assertSame('premium', $result['plan']);
    }

    public function testCancelledPlanKeepsPremiumUntilCycleEnd(): void
    {
        $this->pair();
        shopify_plan_apply($this->pdo, $this->shopId, self::paid('premium'));
        shopify_plan_apply($this->pdo, $this->shopId, self::paid('premium', true, 10 * 86400));

        $row = $this->premiumRow();
        $this->assertSame('cancelled', $row['status']);
        $this->assertSame(0, (int) $row['auto_renew']);
        $daysLeft = $this->pdo->query("SELECT TIMESTAMPDIFF(HOUR, NOW(), end_date) FROM premium_subscriptions WHERE subscription_id = '" . $row['subscription_id'] . "'")->fetchColumn();
        $this->assertEqualsWithDelta(240, (int) $daysLeft, 1, 'Premium ends with the cycle, ten days ahead');
        $this->assertSame(1, (int) $this->shop()['cancel_at_cycle_end']);

        $result = validate_license($row['subscription_id'], $this->deviceId);
        $this->assertTrue($result['success'], json_encode($result));

        // The day the cycle ends Premium ends too, with no renewal grace.
        $this->pdo->prepare('UPDATE premium_subscriptions SET end_date = DATE_SUB(NOW(), INTERVAL 1 MINUTE) WHERE subscription_id = ?')
            ->execute([$row['subscription_id']]);
        $this->assertSame('expired', validate_license($row['subscription_id'], $this->deviceId)['status']);
    }

    public function testDowngradeToFreeExpires(): void
    {
        $this->pair();
        shopify_plan_apply($this->pdo, $this->shopId, self::paid('premium'));
        shopify_plan_apply($this->pdo, $this->shopId, shopify_plan_from_subscription(null));

        $row = $this->premiumRow();
        $this->assertSame('expired', $row['status']);
        $this->assertSame(0, (int) $row['auto_renew']);
        $this->assertSame('free', $this->shop()['plan_handle']);
        $this->assertSame($row['subscription_id'], $this->shop()['subscription_id'], 'the shop keeps its row for a later upgrade');

        $result = validate_license($row['subscription_id'], $this->deviceId);
        $this->assertFalse($result['success']);
        $this->assertSame('expired', $result['status']);
    }

    public function testFreePlanWithoutRowCreatesNothing(): void
    {
        shopify_plan_apply($this->pdo, $this->shopId, shopify_plan_from_subscription(null));

        $this->assertSame([], $this->premiumRows());
        $this->assertSame('free', $this->shop()['plan_handle']);
        $this->assertNull($this->shop()['subscription_id']);
    }

    public function testReupgradeReusesRowAndKey(): void
    {
        $this->pair();
        shopify_plan_apply($this->pdo, $this->shopId, self::paid('premium'));
        $first = $this->premiumRow()['subscription_id'];

        shopify_plan_apply($this->pdo, $this->shopId, shopify_plan_from_subscription(null));
        shopify_plan_apply($this->pdo, $this->shopId, self::paid('premium'));

        $row = $this->premiumRow();
        $this->assertSame($first, $row['subscription_id']);
        $this->assertSame('active', $row['status']);
        $this->assertSame(1, (int) $row['auto_renew']);
        $this->assertCount(1, $this->keyRows($first));
        $this->assertTrue(validate_license($first, $this->deviceId)['success']);
    }

    public function testReinstallAfterRedactGetsNewRowAndKey(): void
    {
        $this->pair();
        shopify_plan_apply($this->pdo, $this->shopId, self::paid('premium'));
        $first = $this->premiumRow()['subscription_id'];

        shopify_shop_uninstalled($this->pdo, $this->shopId);
        shopify_shop_redact($this->pdo, $this->domain, time() + 60);
        $this->shopId = (int) shopify_shop_upsert($this->pdo, $this->domain)['id'];
        shopify_plan_apply($this->pdo, $this->shopId, self::paid('premium'));

        $this->assertNotSame($first, $this->premiumRow()['subscription_id']);
    }

    public function testUpgradeToPayrollChangesTier(): void
    {
        $this->pair();
        shopify_plan_apply($this->pdo, $this->shopId, self::paid('premium'));
        shopify_plan_apply($this->pdo, $this->shopId, self::paid('premium-payroll'));

        $row = $this->premiumRow();
        $this->assertSame('22.00', $row['amount']);
        $this->assertSame('premium_payroll', $row['plan_tier']);
        $this->assertSame('premium-payroll', $this->shop()['plan_handle']);

        $result = validate_license($row['subscription_id'], $this->deviceId);
        $this->assertTrue($result['success']);
        $this->assertSame('premium_payroll', $result['plan']);
    }

    public function testApplyingTheSamePlanTwiceKeepsOneRow(): void
    {
        shopify_plan_apply($this->pdo, $this->shopId, self::paid('premium'));
        shopify_plan_apply($this->pdo, $this->shopId, self::paid('premium'));

        $row = $this->premiumRow();
        $this->assertCount(1, $this->keyRows($row['subscription_id']));
    }

    public function testRefreshUsesCacheForFiveMinutes(): void
    {
        $this->subscription = self::subscription('premium');

        $this->assertSame('premium', shopify_plan_refresh($this->pdo, $this->shopId)['handle']);
        $this->assertSame(1, $this->partnerCalls);
        $this->assertNotNull($this->shop()['plan_checked_at']);

        $this->subscription = self::subscription('premium-payroll');
        $cached = shopify_plan_refresh($this->pdo, $this->shopId);
        $this->assertSame(1, $this->partnerCalls, 'a plan read under five minutes ago is not read again');
        $this->assertSame('premium', $cached['handle']);
        $this->assertSame('premium', $cached['tier']);

        $this->pdo->prepare('UPDATE shopify_shops SET plan_checked_at = DATE_SUB(NOW(), INTERVAL 6 MINUTE) WHERE id = ? AND environment = ?')
            ->execute([$this->shopId, current_environment()]);
        $this->assertSame('premium-payroll', shopify_plan_refresh($this->pdo, $this->shopId)['handle']);
        $this->assertSame(2, $this->partnerCalls);

        $this->assertSame('premium-payroll', shopify_plan_refresh($this->pdo, $this->shopId, true)['handle']);
        $this->assertSame(3, $this->partnerCalls, 'a forced refresh ignores the cache');
    }

    public function testPartnerFailureKeepsStoredPlan(): void
    {
        $this->subscription = self::subscription('premium');
        shopify_plan_refresh($this->pdo, $this->shopId, true);
        $subscriptionId = $this->premiumRow()['subscription_id'];

        $this->partnerFails = true;
        $plan = shopify_plan_refresh($this->pdo, $this->shopId, true);

        $this->assertSame('premium', $plan['handle']);
        $this->assertSame('premium', $plan['tier']);
        $this->assertSame('active', $this->premiumRow()['status']);
        $this->assertSame($subscriptionId, $this->premiumRow()['subscription_id']);
    }

    public function testPlanWebhookForcesRefresh(): void
    {
        $this->subscription = self::subscription('premium');
        shopify_plan_refresh($this->pdo, $this->shopId);
        $this->assertSame(1, $this->partnerCalls);

        $this->subscription = self::subscription('premium-payroll');
        shopify_webhook_dispatch($this->pdo, 'app_subscriptions/update', $this->domain, [
            'app_subscription' => ['admin_graphql_api_id' => 'gid://shopify/AppSubscription/1', 'name' => 'Premium with payroll', 'status' => 'ACTIVE'],
        ]);

        $this->assertSame(2, $this->partnerCalls, 'the webhook reads the plan even inside the five minutes');
        $this->assertSame('premium-payroll', $this->shop()['plan_handle']);
        $this->assertSame('premium_payroll', $this->premiumRow()['plan_tier']);
    }

    public function testPlanWebhookFailsWhenThePlanCannotBeRead(): void
    {
        $this->partnerFails = true;

        $this->expectException(\RuntimeException::class);
        shopify_webhook_dispatch($this->pdo, 'app_subscriptions/update', $this->domain, ['app_subscription' => ['status' => 'ACTIVE']]);
    }

    public function testUninstalledShopStaysExpired(): void
    {
        $this->pair();
        shopify_plan_apply($this->pdo, $this->shopId, self::paid('premium'));
        $subscriptionId = $this->premiumRow()['subscription_id'];

        // A plan read before the uninstall applies after it.
        shopify_shop_uninstalled($this->pdo, $this->shopId);
        shopify_plan_apply($this->pdo, $this->shopId, self::paid('premium'));

        $this->assertSame('expired', $this->premiumRow()['status']);
        $this->assertSame(0, (int) $this->premiumRow()['auto_renew']);
        $this->assertSame('expired', validate_license($subscriptionId, $this->deviceId)['status']);
    }

    public function testUninstallPutsTheShopOnTheFreePlan(): void
    {
        shopify_plan_apply($this->pdo, $this->shopId, self::paid('premium-payroll'));
        $this->assertSame('premium-payroll', $this->shop()['plan_handle']);

        shopify_shop_uninstalled($this->pdo, $this->shopId);
        shopify_shop_upsert($this->pdo, $this->domain);

        $shop = $this->shop();
        $this->assertNull($shop['uninstalled_at']);
        $this->assertSame('free', $shop['plan_handle']);
        $this->assertNull($shop['plan_checked_at']);
        $this->assertNull($shop['plan_cycle_end_at']);
        $this->assertSame(['plan' => 'free', 'license_key' => null], shopify_desktop_plan($shop));
        $this->assertSame(SHOPIFY_FREE_ORDERS_PER_MONTH, shopify_desktop_month_cap($shop));
        $this->assertSame('free', shopify_plan_stored(shopify_plan_row($this->pdo, $this->shopId))['handle']);
    }

    public function testAnswerWithoutActiveSubscriptionKeepsThePlan(): void
    {
        $this->subscription = self::subscription('premium');
        shopify_plan_refresh($this->pdo, $this->shopId, true);

        $this->partnerData = [];
        $plan = shopify_plan_refresh($this->pdo, $this->shopId, true);

        $this->assertSame('premium', $plan['handle']);
        $this->assertSame('active', $this->premiumRow()['status']);
        $this->assertSame('premium', $this->shop()['plan_handle']);

        $this->expectException(\RuntimeException::class);
        shopify_active_subscription('gid://shopify/Shop/1');
    }

    public function testOlderReadDoesNotOverwriteNewer(): void
    {
        $this->subscription = self::subscription('premium');
        // A read that starts later and finishes first, while this one waits on the Partner API.
        $this->duringRead = function (): void {
            $started = $this->pdo->query('SELECT DATE_ADD(NOW(), INTERVAL 2 SECOND)')->fetchColumn();
            shopify_plan_apply($this->pdo, $this->shopId, self::paid('premium-payroll'), (string) $started);
        };

        $plan = shopify_plan_refresh($this->pdo, $this->shopId, true);

        $this->assertSame('premium-payroll', $plan['handle']);
        $this->assertSame('premium-payroll', $this->shop()['plan_handle']);
        $this->assertSame('premium_payroll', $this->premiumRow()['plan_tier']);
    }

    public function testPayrollPlanKeyCarriesItsTier(): void
    {
        shopify_plan_apply($this->pdo, $this->shopId, self::paid('premium-payroll'));
        $plain = $this->premiumRow()['subscription_id'];
        $this->assertSame('premium_payroll', $this->keyRows($plain)[0]['plan_tier']);

        $this->pdo->prepare('DELETE FROM premium_subscriptions WHERE shopify_shop_id = ? AND environment = ?')->execute([$this->shopId, current_environment()]);
        shopify_plan_apply($this->pdo, $this->shopId, self::paid('premium'));
        $this->assertSame('premium', $this->keyRows($this->premiumRow()['subscription_id'])[0]['plan_tier']);
    }

    public function testScheduledDowngradeToFreeStopsRenewal(): void
    {
        $this->pair();
        $this->subscription = self::subscription('premium', false, 10 * 86400, ['items' => [['handle' => 'free']]]);

        shopify_plan_refresh($this->pdo, $this->shopId, true);

        $row = $this->premiumRow();
        $this->assertSame(0, (int) $row['auto_renew']);
        $this->assertSame('premium', $row['plan_tier']);
        $this->assertTrue(validate_license($row['subscription_id'], $this->deviceId)['success'], 'Premium lasts to the end of the paid cycle');
    }

    public function testPlanWebhookWithoutShopGidWaitsForTheSession(): void
    {
        $this->pdo->prepare('UPDATE shopify_shops SET shop_gid = NULL WHERE id = ? AND environment = ?')
            ->execute([$this->shopId, current_environment()]);

        shopify_webhook_dispatch($this->pdo, 'app_subscriptions/update', $this->domain, ['app_subscription' => ['status' => 'ACTIVE']]);

        $this->assertSame(0, $this->partnerCalls);
        $this->assertSame('free', $this->shop()['plan_handle']);
    }

    public function testOpeningTheAppRefreshesThePlan(): void
    {
        $this->subscription = self::subscription('premium');
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $this->sessionToken();
        $_SERVER['REMOTE_ADDR'] = '203.0.113.' . random_int(1, 254);

        $session = shopify_require_session($this->pdo);

        $this->assertSame(1, $this->partnerCalls);
        $this->assertSame('premium', $session['shop']['plan_handle']);
        $this->assertCount(1, $this->premiumRows());

        shopify_require_session($this->pdo);
        $this->assertSame(1, $this->partnerCalls, 'opening the app again within five minutes uses the stored plan');
    }

    public function testPlansUrl(): void
    {
        $this->assertSame(
            'https://admin.shopify.com/store/maple-goods/charges/argo-books-test/pricing_plans',
            shopify_plans_url(['shop_domain' => 'maple-goods.myshopify.com'])
        );
    }

    private function sessionToken(): string
    {
        $b64 = static fn (string $raw): string => rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
        $header = $b64(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $payload = $b64(json_encode([
            'iss' => 'https://' . $this->domain . '/admin',
            'dest' => 'https://' . $this->domain,
            'aud' => 'test-client-id',
            'sub' => '42',
            'exp' => time() + 60,
            'nbf' => time() - 5,
            'iat' => time() - 5,
            'jti' => bin2hex(random_bytes(8)),
            'sid' => 'session-a6',
        ]));
        return $header . '.' . $payload . '.' . $b64(hash_hmac('sha256', $header . '.' . $payload, 'test-app-secret', true));
    }
}
