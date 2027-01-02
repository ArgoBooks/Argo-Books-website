<?php
declare(strict_types=1);

namespace Tests\Integration\Shopify;

use DateTimeImmutable;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/shopify/lib/embedded.php';
require_once PROJECT_ROOT . '/shopify/lib/webhooks.php';
require_once PROJECT_ROOT . '/tests/Integration/Shopify/shopify-test-env.php';

/**
 * The embedded app's endpoints: over HTTP where no Shopify call is made, in-process with the Shopify stand-in where one is.
 */
final class EmbeddedApiTest extends TestCase
{
    use DesktopHarness {
        setUp as harnessSetUp;
        tearDown as harnessTearDown;
    }

    private const ENV_KEYS = ['SHOPIFY_API_KEY', 'SHOPIFY_API_SECRET', 'SHOPIFY_APP_HANDLE', 'SHOPIFY_PARTNER_ID', 'SHOPIFY_PARTNER_TOKEN', 'SHOPIFY_APP_GID'];

    private array $savedEnv = [];
    private array $savedServer = [];
    private array $serverEnv = [];

    protected function setUp(): void
    {
        $this->harnessSetUp();
        $this->savedServer = $_SERVER;
        foreach (self::ENV_KEYS as $key) {
            $this->savedEnv[$key] = $_ENV[$key] ?? null;
        }
        // In-process calls sign and check tokens with the same values the test server runs with.
        $this->serverEnv = shopify_test_server_env(PROJECT_ROOT);
        foreach ($this->serverEnv as $key => $value) {
            $_ENV[$key] = $value;
        }
        $_ENV['SHOPIFY_PARTNER_ID'] = '123';
        $_ENV['SHOPIFY_PARTNER_TOKEN'] = 'prtapi_test';
        $_ENV['SHOPIFY_APP_GID'] = 'gid://shopify/App/42';
        rate_limit_clear('shopify_session', '127.0.0.1');
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->savedServer;
        foreach ($this->savedEnv as $key => $value) {
            if ($value === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $value;
            }
        }
        rate_limit_clear('shopify_session', '127.0.0.1');
        $this->harnessTearDown();
    }

    private function sessionToken(?string $domain = null): string
    {
        $domain ??= $this->domain;
        $b64 = static fn (string $raw): string => rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
        $header = $b64(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $payload = $b64(json_encode([
            'iss' => 'https://' . $domain . '/admin',
            'dest' => 'https://' . $domain,
            'aud' => $this->serverEnv['SHOPIFY_API_KEY'],
            'sub' => '42',
            'exp' => time() + 60,
            'nbf' => time() - 5,
            'iat' => time() - 5,
            'jti' => bin2hex(random_bytes(8)),
            'sid' => 'session-a8',
        ]));
        return $header . '.' . $payload . '.' . $b64(hash_hmac('sha256', $header . '.' . $payload, $this->serverEnv['SHOPIFY_API_SECRET'], true));
    }

    /**
     * Call an embedded endpoint over HTTP with a valid session token for the harness's shop.
     *
     * @return array{status: int, json: ?array, body: string}
     */
    private function embedded(string $method, string $path, ?array $body = null): array
    {
        return $this->call($method, $path, $body, ['Authorization: Bearer ' . $this->sessionToken()]);
    }

    public function testNoTokenIs401(): void
    {
        foreach (['session.php' => 'POST', 'overview.php' => 'GET', 'pairing.php' => 'GET', 'plan.php' => 'GET', 'settings.php' => 'GET', 'import.php' => 'POST'] as $file => $method) {
            $response = $this->call($method, '/shopify/api/' . $file);
            $this->assertSame(401, $response['status'], $file);
            $this->assertSame(['error' => 'INVALID_SESSION'], $response['json'], $file);
        }

        $forged = $this->call('GET', '/shopify/api/overview.php', null, ['Authorization: Bearer ' . $this->sessionToken() . 'x']);
        $this->assertSame(401, $forged['status']);
    }

    public function testOverviewOverHttp(): void
    {
        $response = $this->embedded('GET', '/shopify/api/overview.php');

        $this->assertSame(200, $response['status'], $response['body']);
        $this->assertSame('CAD', $response['json']['currency']);
        $this->assertSame(['amount' => 0, 'orders' => 0], $response['json']['sales']);
        $this->assertSame('shopify', $response['json']['tax']['source']);
    }

    public function testFirstSessionExchangesAndStartsBackfillOnce(): void
    {
        // The app opens on a store that has never been seen, so the session creates the shop row itself.
        $this->pdo->prepare('DELETE FROM shopify_shops WHERE id = ? AND environment = ?')->execute([$this->shopId, current_environment()]);

        $exchanges = 0;
        $bulkQueries = [];
        $payoutReads = 0;
        shopify_http_fake(function (string $method, string $url, array $headers, ?string $body) use (&$exchanges, &$bulkQueries, &$payoutReads): array {
            if ($url === 'https://' . $this->domain . '/admin/oauth/access_token') {
                $exchanges++;
                parse_str((string) $body, $form);
                $this->assertSame('urn:ietf:params:oauth:grant-type:token-exchange', $form['grant_type']);
                return ['status' => 200, 'headers' => [], 'body' => json_encode([
                    'access_token' => 'shpat_a8', 'expires_in' => 3600, 'refresh_token' => 'shprt_a8', 'refresh_token_expires_in' => 7776000,
                    'scope' => 'read_orders,read_shopify_payments_payouts,read_shopify_payments_accounts',
                ])];
            }
            if (str_starts_with($url, 'https://partners.shopify.com/')) {
                return ['status' => 200, 'headers' => [], 'body' => json_encode(['data' => ['activeSubscription' => null]])];
            }
            $this->assertSame('https://' . $this->domain . '/admin/api/' . SHOPIFY_API_VERSION . '/graphql.json', $url);
            $query = (string) json_decode((string) $body, true)['query'];
            if (str_contains($query, 'bulkOperationRunQuery')) {
                $bulkQueries[] = (string) json_decode((string) $body, true)['variables']['query'];
                return self::graphql(['bulkOperationRunQuery' => ['bulkOperation' => ['id' => 'gid://shopify/BulkOperation/8', 'status' => 'CREATED'], 'userErrors' => []]]);
            }
            if (str_contains($query, 'shopifyPaymentsAccount')) {
                $payoutReads++;
                return self::graphql(['shopifyPaymentsAccount' => null]);
            }
            if (str_contains($query, 'shop {')) {
                return self::graphql(['shop' => [
                    'id' => 'gid://shopify/Shop/808', 'name' => 'Maple Candle Co.', 'currencyCode' => 'CAD',
                    'ianaTimezone' => 'America/Toronto', 'billingAddress' => ['countryCodeV2' => 'CA'],
                ]]);
            }
            throw new AssertionFailedError('Unexpected Shopify query: ' . $query);
        });
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $this->sessionToken();
        $now = new DateTimeImmutable('now');

        $first = shopify_require_session($this->pdo);
        $this->shopId = (int) $first['shop']['id'];
        $opened = shopify_session_open($this->pdo, $first, $now);

        $second = shopify_require_session($this->pdo);
        $reopened = shopify_session_open($this->pdo, $second, $now);

        $this->assertSame(1, $exchanges);
        $this->assertCount(1, $bulkQueries);
        $yearStart = $now->setTimezone(new \DateTimeZone('America/Toronto'))->format('Y-01-01');
        // Without read_all_orders the first read starts at the first day Shopify lets the app see.
        $this->assertStringContainsString('processed_at:>=' . max($yearStart, (string) $opened['readable_from']), $bulkQueries[0]);
        $this->assertSame(1, $payoutReads);

        $this->assertTrue($first['created']);
        $this->assertFalse($second['created']);
        $this->assertTrue($opened['needs_connect'], 'the visit that installed the app opens on Connect');
        $this->assertFalse($reopened['needs_connect'], 'later visits go straight to the numbers');
        $this->assertSame(['name' => 'Maple Candle Co.', 'currency' => 'CAD'], $opened['shop']);
        $this->assertSame('free', $opened['plan']);
        $this->assertFalse($opened['paired']);
        $this->assertFalse($opened['reads_all_orders']);
        $this->assertSame($yearStart, $opened['year_start']);

        $shop = $this->shop();
        $this->assertSame('gid://shopify/Shop/808', $shop['shop_gid']);
        $this->assertSame('running', $shop['bulk_status']);
    }

    public function testSessionFromBeforeTheUninstallLeavesTheStoreUninstalled(): void
    {
        $this->pdo->prepare('UPDATE shopify_shops SET uninstalled_at = NOW() WHERE id = ? AND environment = ?')
            ->execute([$this->shopId, current_environment()]);

        $response = $this->embedded('GET', '/shopify/api/overview.php');

        $this->assertSame(401, $response['status'], $response['body']);
        $this->assertSame(['error' => 'INVALID_SESSION'], $response['json']);
        $this->assertNotNull($this->shop()['uninstalled_at']);
        $this->assertSame('2026-01-01', $this->shop()['indexed_from']);
    }

    public function testSessionAfterTheUninstallReinstallsAndForgetsTheIndexStart(): void
    {
        $this->setShop('bulk_status', 'done');
        $this->pdo->prepare('UPDATE shopify_shops SET uninstalled_at = DATE_SUB(NOW(), INTERVAL 1 HOUR) WHERE id = ? AND environment = ?')
            ->execute([$this->shopId, current_environment()]);

        $response = $this->embedded('GET', '/shopify/api/overview.php');

        $this->assertSame(200, $response['status'], $response['body']);
        $shop = $this->shop();
        $this->assertNull($shop['uninstalled_at']);
        $this->assertNull($shop['indexed_from']);
        $this->assertNull($shop['bulk_status']);
    }

    public function testReinstallReadsEveryOrderAgain(): void
    {
        $bulkQueries = [];
        shopify_http_fake(function (string $method, string $url, array $headers, ?string $body) use (&$bulkQueries): array {
            if (str_starts_with($url, 'https://partners.shopify.com/')) {
                return ['status' => 200, 'headers' => [], 'body' => json_encode(['data' => ['activeSubscription' => null]])];
            }
            $sent = json_decode((string) $body, true);
            if (str_contains((string) $sent['query'], 'bulkOperationRunQuery')) {
                $bulkQueries[] = (string) $sent['variables']['query'];
                return self::graphql(['bulkOperationRunQuery' => ['bulkOperation' => ['id' => 'gid://shopify/BulkOperation/14', 'status' => 'CREATED'], 'userErrors' => []]]);
            }
            return self::graphql(['shop' => ['id' => 'gid://shopify/Shop/912', 'name' => 'Maple Goods', 'currencyCode' => 'CAD',
                'ianaTimezone' => 'America/Toronto', 'billingAddress' => ['countryCodeV2' => 'CA']]]);
        });
        $now = new DateTimeImmutable('now');
        $yearStart = $now->setTimezone(new \DateTimeZone('America/Toronto'))->format('Y-01-01');
        $this->setShop('indexed_from', $yearStart);
        $this->setShop('bulk_status', 'done');
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $this->sessionToken();

        shopify_session_open($this->pdo, shopify_require_session($this->pdo), $now);
        $this->assertSame([], $bulkQueries, 'an installed store whose index reaches its start is covered');

        $this->pdo->prepare('UPDATE shopify_shops SET uninstalled_at = DATE_SUB(NOW(), INTERVAL 1 DAY) WHERE id = ? AND environment = ?')
            ->execute([$this->shopId, current_environment()]);
        $session = shopify_require_session($this->pdo);
        shopify_session_open($this->pdo, $session, $now);

        $this->assertFalse($session['created']);
        $this->assertCount(1, $bulkQueries);
        $this->assertStringContainsString('processed_at:>=' . $yearStart, $bulkQueries[0]);
        $this->assertSame('running', $this->shop()['bulk_status']);
    }

    public function testSessionRetriesAMissingShopFactsRead(): void
    {
        $factReads = 0;
        shopify_http_fake(function (string $method, string $url, array $headers, ?string $body) use (&$factReads): array {
            if (str_starts_with($url, 'https://partners.shopify.com/')) {
                return ['status' => 200, 'headers' => [], 'body' => json_encode(['data' => ['activeSubscription' => null]])];
            }
            $factReads++;
            return self::graphql(['shop' => [
                'id' => 'gid://shopify/Shop/909', 'name' => 'Maple Goods', 'currencyCode' => 'CAD',
                'ianaTimezone' => 'America/Toronto', 'billingAddress' => ['countryCodeV2' => 'CA'],
            ]]);
        });
        $this->setShop('bulk_status', 'done');
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $this->sessionToken();

        shopify_session_open($this->pdo, shopify_require_session($this->pdo), new DateTimeImmutable('now'));

        $this->assertSame(1, $factReads);
        $this->assertSame('gid://shopify/Shop/909', $this->shop()['shop_gid']);
        $this->assertNotNull($this->shop()['plan_checked_at'], 'the plan is read as soon as the shop gid is known');
    }

    public function testSessionReadsWhetherAKnownShopIsADevelopmentStore(): void
    {
        $factReads = 0;
        shopify_http_fake(function (string $method, string $url) use (&$factReads): array {
            if (str_starts_with($url, 'https://partners.shopify.com/')) {
                return ['status' => 200, 'headers' => [], 'body' => json_encode(['data' => ['activeSubscription' => null]])];
            }
            $factReads++;
            return self::graphql(['shop' => [
                'id' => 'gid://shopify/Shop/909', 'name' => 'Maple Goods', 'currencyCode' => 'CAD',
                'ianaTimezone' => 'America/Toronto', 'billingAddress' => ['countryCodeV2' => 'CA'], 'plan' => ['partnerDevelopment' => true],
            ]]);
        });
        $this->setShop('shop_gid', 'gid://shopify/Shop/909');
        $this->setShop('bulk_status', 'done');
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $this->sessionToken();

        shopify_session_open($this->pdo, shopify_require_session($this->pdo), new DateTimeImmutable('now'));

        $this->assertSame(1, $factReads, 'a shop read before the development flag existed is read once more');
        $this->assertSame(1, (int) $this->shop()['partner_development']);
    }

    public function testPairingCodeCreatedAndStatusAfterClaim(): void
    {
        $created = $this->embedded('POST', '/shopify/api/pairing.php');
        $this->assertSame(200, $created['status'], $created['body']);
        $this->assertMatchesRegularExpression('/^[' . SHOPIFY_PAIRING_ALPHABET . ']{3}-[' . SHOPIFY_PAIRING_ALPHABET . ']{3}$/', $created['json']['code']);

        $waiting = $this->embedded('GET', '/shopify/api/pairing.php');
        $this->assertSame(['paired' => false, 'company_label' => null, 'code_expired' => false], $waiting['json']);

        $claim = shopify_pairing_claim($this->pdo, $created['json']['code'], [
            'owner_identity_hash' => hash('sha256', 'a8-device'),
            'company_uid' => 'company-a8',
            'company_label' => 'Maple Candle Co.',
            'device_id' => 'a8-device',
            'app_version' => '2.0.28',
        ]);
        $this->assertNotNull($claim);

        $paired = $this->embedded('GET', '/shopify/api/pairing.php');
        $this->assertSame(['paired' => true, 'company_label' => 'Maple Candle Co.', 'code_expired' => false], $paired['json']);
    }

    public function testImportEarlierDateStartsBackfill(): void
    {
        $bulkQueries = [];
        shopify_http_fake(function (string $method, string $url, array $headers, ?string $body) use (&$bulkQueries): array {
            $sent = json_decode((string) $body, true);
            $this->assertStringContainsString('bulkOperationRunQuery', (string) $sent['query']);
            $bulkQueries[] = (string) $sent['variables']['query'];
            return self::graphql(['bulkOperationRunQuery' => ['bulkOperation' => ['id' => 'gid://shopify/BulkOperation/9', 'status' => 'CREATED'], 'userErrors' => []]]);
        });
        $now = new DateTimeImmutable('2026-12-21T15:00:00Z');

        $later = shopify_import_from_set($this->pdo, $this->shop(), '2026-03-01', $now);
        $this->assertSame(['import_from' => '2026-03-01', 'backfill' => 'covered'], $later);
        $this->assertSame([], $bulkQueries);

        $earlier = shopify_import_from_set($this->pdo, $this->shop(), '2025-06-01', $now);
        $this->assertSame(['import_from' => '2025-06-01', 'backfill' => 'started'], $earlier);
        $this->assertCount(1, $bulkQueries);
        $this->assertStringContainsString('processed_at:>=2025-06-01', $bulkQueries[0]);
        $this->assertSame('2025-06-01', $this->shop()['import_from']);

        $again = shopify_import_from_set($this->pdo, $this->shop(), '2025-09-01', $now);
        $this->assertSame('running', $again['backfill'], 'the running backfill already reaches back far enough');
        $this->assertCount(1, $bulkQueries);
    }

    public function testImportBeforeTheRunningBackfillWaitsForIt(): void
    {
        $bulkQueries = 0;
        shopify_http_fake(function () use (&$bulkQueries): array {
            $bulkQueries++;
            return self::graphql(['bulkOperationRunQuery' => ['bulkOperation' => ['id' => 'gid://shopify/BulkOperation/10', 'status' => 'CREATED'], 'userErrors' => []]]);
        });
        $this->setShop('indexed_from', null);
        $this->setShop('bulk_status', 'running');
        $this->setShop('bulk_from', '2026-01-01');
        $now = new DateTimeImmutable('2026-12-21T15:00:00Z');

        $this->assertSame('waiting', shopify_import_from_set($this->pdo, $this->shop(), '2025-01-01', $now)['backfill']);
        $this->assertSame(0, $bulkQueries);

        // Once the first backfill is done, the next visit reads the earlier orders.
        $this->setShop('bulk_status', 'done');
        $this->setShop('indexed_from', '2026-01-01');
        $this->assertSame('started', shopify_backfill_catch_up($this->pdo, $this->shop(), $now));
        $this->assertSame(1, $bulkQueries);
        $this->assertSame('2025-01-01', $this->shop()['bulk_from']);
    }

    public function testImportRefusesAFutureDate(): void
    {
        shopify_http_fake(static function (): array {
            throw new AssertionFailedError('No Shopify call is expected');
        });

        $response = $this->embedded('POST', '/shopify/api/import.php', ['from' => '2999-01-01']);

        $this->assertSame(400, $response['status']);
        $this->assertSame(['error' => 'INVALID_DATE', 'message' => 'Choose today or an earlier date.'], $response['json']);
        $this->assertNull($this->shop()['import_from']);
    }

    public function testPlanReturnsHostedUrl(): void
    {
        $_ENV['SHOPIFY_APP_HANDLE'] = 'argo-books';
        shopify_http_fake(static function (): array {
            throw new AssertionFailedError('A shop without a gid has no plan to read');
        });
        $shop = $this->shop();
        $shop['shop_domain'] = 'maple.myshopify.com';

        $plan = shopify_embedded_plan($this->pdo, $shop);

        $this->assertSame('https://admin.shopify.com/store/maple/charges/argo-books/pricing_plans', $plan['plans_url']);
        $this->assertSame('free', $plan['current']['handle']);
        $this->assertSame(['free', 'premium', 'premium-payroll'], array_column($plan['plans'], 'handle'));
        $this->assertSame(['CA$0', 'CA$15', 'CA$30'], array_column($plan['plans'], 'price'), 'a Canadian store sees Canadian prices');
        $this->assertSame('Billed by Shopify as US$11 a month', $plan['plans'][1]['billed']);
    }

    public function testPlanShowsUsPricesOutsideCanada(): void
    {
        $this->setShop('currency', 'USD');

        $response = $this->embedded('GET', '/shopify/api/plan.php');

        $this->assertSame(200, $response['status'], $response['body']);
        $this->assertSame(['US$0', 'US$11', 'US$22'], array_column($response['json']['plans'], 'price'));
        $this->assertNull($response['json']['plans'][1]['billed']);
        $this->assertStringEndsWith('/pricing_plans', $response['json']['plans_url']);
    }

    public function testCancelledPlanReportsItsEnd(): void
    {
        $plan = self::paidPlan();
        $plan['cancel_at_end'] = true;
        shopify_plan_apply($this->pdo, $this->shopId, $plan);

        $current = shopify_embedded_plan($this->pdo, $this->shop())['current'];

        $this->assertSame('premium', $current['handle']);
        $this->assertTrue($current['cancel_at_end']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', (string) $current['ends_on']);
    }

    public function testDisconnectEndsConnection(): void
    {
        $pairing = $this->pairInProcess();

        $settings = $this->embedded('GET', '/shopify/api/settings.php');
        $this->assertTrue($settings['json']['paired']);
        $this->assertSame('Maple Goods Ltd', $settings['json']['company_label']);

        $response = $this->embedded('POST', '/shopify/api/settings.php', ['action' => 'disconnect']);
        $this->assertSame(200, $response['status'], $response['body']);
        $this->assertSame(1, $response['json']['ended']);

        $connection = $this->connection($pairing['connection_id']);
        $this->assertSame('disconnected', $connection['ended_reason']);
        $this->assertNotNull($connection['ended_at']);
        $this->assertSame(409, $this->desktop($pairing['token'], 'GET', '/api/shopify/pending.php?count_only=1')['status']);
        $this->assertFalse($this->embedded('GET', '/shopify/api/settings.php')['json']['paired']);
    }

    public function testDismissSetup(): void
    {
        $response = $this->embedded('POST', '/shopify/api/settings.php', ['action' => 'dismiss_setup']);

        $this->assertSame(200, $response['status'], $response['body']);
        $this->assertSame(1, (int) $this->shop()['setup_dismissed']);
        $this->assertSame(400, $this->embedded('POST', '/shopify/api/settings.php', ['action' => 'explode'])['status']);
    }

    public function testSessionCarriesOnWhenShopifyIsDown(): void
    {
        $this->setShop('access_token_enc', null);
        $this->setShop('access_expires_at', null);
        shopify_http_fake(static function (string $method, string $url): array {
            return ['status' => 503, 'headers' => [], 'body' => 'Service Unavailable'];
        });
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $this->sessionToken();

        $opened = shopify_session_open($this->pdo, shopify_require_session($this->pdo), new DateTimeImmutable('now'));

        $this->assertSame(['name' => 'Maple Goods', 'currency' => 'CAD'], $opened['shop']);
        $this->assertFalse($opened['paired']);
    }

    public function testReauthAnswers401WithTheRetryHeader(): void
    {
        $answer = shopify_embedded_result(static function (): array {
            throw new \ShopifyReauthNeeded('No session token or live refresh token');
        });

        $this->assertSame(401, $answer['status']);
        $this->assertSame(['error' => 'REAUTH'], $answer['body']);
        $this->assertContains('X-Shopify-Retry-Invalid-Session-Request: 1', $answer['headers']);
    }

    public function testShopifyFailureAnswers503(): void
    {
        $answer = shopify_embedded_result(static function (): array {
            throw new \ShopifyApiError('Shopify GraphQL request failed with HTTP 502');
        });

        $this->assertSame(503, $answer['status']);
        $this->assertSame(['error' => 'TRY_AGAIN'], $answer['body']);
        $this->assertSame(['status' => 200, 'body' => ['ok' => true], 'headers' => []], shopify_embedded_result(static fn (): array => ['ok' => true]));
    }

    public function testFailedFirstBackfillStartsAgain(): void
    {
        $bulkQueries = [];
        shopify_http_fake(function (string $method, string $url, array $headers, ?string $body) use (&$bulkQueries): array {
            if (str_starts_with($url, 'https://partners.shopify.com/')) {
                return ['status' => 200, 'headers' => [], 'body' => json_encode(['data' => ['activeSubscription' => null]])];
            }
            $sent = json_decode((string) $body, true);
            if (str_contains((string) $sent['query'], 'bulkOperationRunQuery')) {
                $bulkQueries[] = (string) $sent['variables']['query'];
                return self::graphql(['bulkOperationRunQuery' => ['bulkOperation' => ['id' => 'gid://shopify/BulkOperation/11', 'status' => 'CREATED'], 'userErrors' => []]]);
            }
            return self::graphql(['shop' => ['id' => 'gid://shopify/Shop/910', 'name' => 'Maple Goods', 'currencyCode' => 'CAD',
                'ianaTimezone' => 'America/Toronto', 'billingAddress' => ['countryCodeV2' => 'CA']]]);
        });
        $this->setShop('indexed_from', null);
        $this->setShop('bulk_status', 'failed');
        $this->pdo->prepare('UPDATE shopify_shops SET bulk_started_at = DATE_SUB(NOW(), INTERVAL 1 HOUR) WHERE id = ? AND environment = ?')
            ->execute([$this->shopId, current_environment()]);
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $this->sessionToken();
        $now = new DateTimeImmutable('now');

        shopify_session_open($this->pdo, shopify_require_session($this->pdo), $now);
        $this->assertSame([], $bulkQueries, 'a backfill that failed within the last hours is not hammered');

        $this->pdo->prepare('UPDATE shopify_shops SET bulk_started_at = DATE_SUB(NOW(), INTERVAL 1 DAY) WHERE id = ? AND environment = ?')
            ->execute([$this->shopId, current_environment()]);
        shopify_session_open($this->pdo, shopify_require_session($this->pdo), $now);

        $this->assertCount(1, $bulkQueries);
        $this->assertStringContainsString('processed_at:>=' . $now->setTimezone(new \DateTimeZone('America/Toronto'))->format('Y-01-01'), $bulkQueries[0]);
        $this->assertSame('running', $this->shop()['bulk_status']);
    }

    public function testFinishWebhookStartsTheWaitingEarlierBackfill(): void
    {
        $bulkQueries = [];
        shopify_http_fake(function (string $method, string $url, array $headers, ?string $body) use (&$bulkQueries): array {
            $sent = json_decode((string) $body, true);
            if (str_contains((string) $sent['query'], 'bulkOperationRunQuery')) {
                $bulkQueries[] = (string) $sent['variables']['query'];
                return self::graphql(['bulkOperationRunQuery' => ['bulkOperation' => ['id' => 'gid://shopify/BulkOperation/12', 'status' => 'CREATED'], 'userErrors' => []]]);
            }
            $this->assertStringContainsString('bulkOperation(id:', (string) $sent['query']);
            return self::graphql(['bulkOperation' => ['id' => 'gid://shopify/BulkOperation/7', 'status' => 'COMPLETED', 'errorCode' => null, 'objectCount' => '0', 'url' => null]]);
        });
        $this->setShop('indexed_from', null);
        $this->setShop('bulk_operation_id', 'gid://shopify/BulkOperation/7');
        $this->setShop('bulk_status', 'running');
        $this->setShop('bulk_from', '2026-01-01');
        $this->setShop('bulk_started_at', gmdate('Y-m-d H:i:s'));
        $this->assertSame('waiting', shopify_import_from_set($this->pdo, $this->shop(), '2025-06-01', new DateTimeImmutable('2026-12-21T15:00:00Z'))['backfill']);

        shopify_webhook_after_response($this->pdo, 'bulk_operations/finish', $this->domain);

        $this->assertCount(1, $bulkQueries);
        $this->assertStringContainsString('processed_at:>=2025-06-01', $bulkQueries[0]);
        $this->assertSame('2026-01-01', $this->shop()['indexed_from']);
        $this->assertSame('2025-06-01', $this->shop()['bulk_from']);
    }

    public function testBackfillWithoutFullHistoryReadsFromWhatShopifyAllows(): void
    {
        $bulkQueries = [];
        shopify_http_fake(function (string $method, string $url, array $headers, ?string $body) use (&$bulkQueries): array {
            $sent = json_decode((string) $body, true);
            if (str_contains((string) $sent['query'], 'bulkOperationRunQuery')) {
                $bulkQueries[] = (string) $sent['variables']['query'];
                return self::graphql(['bulkOperationRunQuery' => ['bulkOperation' => ['id' => 'gid://shopify/BulkOperation/7', 'status' => 'CREATED'], 'userErrors' => []]]);
            }
            return self::graphql(['bulkOperation' => [
                'id' => 'gid://shopify/BulkOperation/7', 'status' => 'COMPLETED', 'errorCode' => null, 'objectCount' => '0', 'url' => null,
            ]]);
        });
        $this->setShop('scopes', 'read_orders,read_shopify_payments_payouts,read_shopify_payments_accounts');
        $this->setShop('indexed_from', null);
        $now = new DateTimeImmutable('now');
        $readable = shopify_readable_from($this->shop(), $now);

        shopify_backfill_start($this->pdo, $this->shopId, '2025-01-01', $now);
        $this->assertSame($readable, $this->shop()['bulk_from']);
        $this->assertStringContainsString('processed_at:>=' . $readable, $bulkQueries[0]);
        $this->assertSame('done', shopify_backfill_finish($this->pdo, $this->shopId));

        $this->assertSame($readable, $this->shop()['indexed_from']);
    }

    public function testApprovedFullHistoryIsReadBackToTheStartOfTheYear(): void
    {
        $now = new DateTimeImmutable('now');
        $this->setShop('scopes', 'read_orders,read_shopify_payments_payouts,read_shopify_payments_accounts');
        $floor = shopify_readable_from($this->shop(), $now);
        $this->setShop('indexed_from', $floor);
        $this->setShop('bulk_status', 'done');
        $this->setShop('shop_gid', 'gid://shopify/Shop/911');
        $this->setShop('access_token_enc', null);
        $this->setShop('access_expires_at', null);
        $scope = 'read_orders,read_shopify_payments_payouts,read_shopify_payments_accounts';
        $bulkQueries = [];
        shopify_http_fake(function (string $method, string $url, array $headers, ?string $body) use (&$bulkQueries, &$scope): array {
            if (str_ends_with($url, '/admin/oauth/access_token')) {
                return ['status' => 200, 'headers' => [], 'body' => json_encode([
                    'access_token' => 'shpat_a8b', 'expires_in' => 3600, 'refresh_token' => 'shprt_a8b', 'refresh_token_expires_in' => 7776000, 'scope' => $scope,
                ])];
            }
            if (str_starts_with($url, 'https://partners.shopify.com/')) {
                return ['status' => 200, 'headers' => [], 'body' => json_encode(['data' => ['activeSubscription' => null]])];
            }
            $sent = json_decode((string) $body, true);
            if (str_contains((string) $sent['query'], 'bulkOperationRunQuery')) {
                $bulkQueries[] = (string) $sent['variables']['query'];
                return self::graphql(['bulkOperationRunQuery' => ['bulkOperation' => ['id' => 'gid://shopify/BulkOperation/13', 'status' => 'CREATED'], 'userErrors' => []]]);
            }
            return self::graphql(['shop' => ['id' => 'gid://shopify/Shop/911', 'name' => 'Maple Goods', 'currencyCode' => 'CAD',
                'ianaTimezone' => 'America/Toronto', 'billingAddress' => ['countryCodeV2' => 'CA']]]);
        });
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $this->sessionToken();

        $before = shopify_session_open($this->pdo, shopify_require_session($this->pdo), $now);
        $this->assertSame([], $bulkQueries, 'the 60 days Shopify allows are already read');
        $this->assertFalse($before['reads_all_orders']);
        $this->assertSame($floor, shopify_embedded_settings($this->pdo, $this->shop(), $now)['indexed_from']);

        // Shopify approves full order history; the next token carries the scope.
        $scope .= ',read_all_orders';
        $this->setShop('access_token_enc', null);
        $this->setShop('access_expires_at', null);
        $after = shopify_session_open($this->pdo, shopify_require_session($this->pdo), $now);

        $this->assertTrue($after['reads_all_orders']);
        $this->assertCount(1, $bulkQueries);
        $this->assertStringContainsString('processed_at:>=' . $now->setTimezone(new \DateTimeZone('America/Toronto'))->format('Y-01-01'), $bulkQueries[0]);
    }

    public function testPlanDatesAreDaysInTheShopsZone(): void
    {
        $plan = self::paidPlan();
        $plan['ends_at'] = '2027-01-05T03:00:00Z';
        $plan['cancel_at_end'] = true;
        shopify_plan_apply($this->pdo, $this->shopId, $plan);

        $current = shopify_embedded_plan($this->pdo, $this->shop())['current'];

        $this->assertSame('2027-01-04', $current['ends_on'], '03:00 UTC on 5 January is still 4 January in Toronto');
        $this->assertFalse($current['in_trial']);
    }

    public function testIndexSendsShopCsp(): void
    {
        $ch = curl_init(self::$baseUrl . '/shopify/index.php?shop=maple.myshopify.com');
        $headers = [];
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$headers): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $headers[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return strlen($line);
            },
        ]);
        $body = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        $this->assertSame(200, $status);
        $this->assertStringContainsString('frame-ancestors https://maple.myshopify.com https://admin.shopify.com', $headers['content-security-policy'] ?? '');
        $this->assertArrayNotHasKey('set-cookie', $headers);
        $this->assertSame(1, preg_match('/<script\b[^>]*\bsrc="([^"]+)"/', $body, $first));
        $this->assertSame('https://cdn.shopify.com/shopifycloud/app-bridge.js', $first[1]);
        $this->assertMatchesRegularExpression('/<head>\s*<meta name="shopify-api-key" content="' . preg_quote($this->serverEnv['SHOPIFY_API_KEY'], '/') . '" \/>/', $body);
        $this->assertStringContainsString('https://cdn.shopify.com/shopifycloud/polaris-1.js', $body);
        $this->assertStringContainsString('<s-link href="/shopify/" rel="home">Overview</s-link>', $body);
        $this->assertSame(0, preg_match('/<script(?![^>]*\bsrc=)[^>]*>/', $body), 'no inline script, which the policy would block');
    }

    public function testSettingsFlagsABackfillThatGaveUp(): void
    {
        $now = new DateTimeImmutable('now');
        $target = shopify_backfill_target($this->shop(), $now);
        $this->assertFalse(shopify_embedded_settings($this->pdo, $this->shop(), $now)['backfill_capped']);

        $this->setShop('bulk_status', 'failed');
        $this->setShop('bulk_from', $target);
        $this->setShop('bulk_retries', (string) SHOPIFY_BACKFILL_MAX_RETRIES);
        $this->assertTrue(shopify_embedded_settings($this->pdo, $this->shop(), $now)['backfill_capped']);

        $this->setShop('bulk_retries', '1');
        $this->assertFalse(shopify_embedded_settings($this->pdo, $this->shop(), $now)['backfill_capped']);
    }

    private static function graphql(array $data): array
    {
        return ['status' => 200, 'headers' => [], 'body' => json_encode(['data' => $data])];
    }
}
