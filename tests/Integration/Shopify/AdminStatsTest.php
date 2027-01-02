<?php
declare(strict_types=1);

namespace Tests\Integration\Shopify;

use DateTimeImmutable;
use PHPUnit\Framework\AssertionFailedError;
use Tests\Helpers\DatabaseTestCase;

require_once PROJECT_ROOT . '/shopify/lib/admin_stats.php';

final class AdminStatsTest extends DatabaseTestCase
{
    private ?string $savedEnv;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedEnv = $_ENV['APP_ENV'] ?? null;
    }

    protected function tearDown(): void
    {
        shopify_http_fake(null);
        if ($this->savedEnv === null) {
            unset($_ENV['APP_ENV']);
        } else {
            $_ENV['APP_ENV'] = $this->savedEnv;
        }
        parent::tearDown();
    }

    private function seedShop(string $plan = 'free', bool $trial = false, bool $uninstalled = false, ?string $environment = null, string $name = 'Shop'): int
    {
        $this->pdo->prepare(
            "INSERT INTO shopify_shops (environment, shop_domain, shop_name, plan_handle, trial_ends_at, uninstalled_at, installed_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW())"
        )->execute([
            $environment ?? current_environment(),
            'a9-' . bin2hex(random_bytes(4)) . '.myshopify.com',
            $name,
            $plan,
            $trial ? date('Y-m-d H:i:s', time() + 86400 * 5) : null,
            $uninstalled ? date('Y-m-d H:i:s') : null,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    private function seedFiveShops(?string $environment = null): void
    {
        $this->seedShop('free', false, false, $environment);
        $this->seedShop('premium', true, false, $environment);
        $this->seedShop('premium', false, false, $environment);
        $this->seedShop('premium-payroll', false, false, $environment);
        $this->seedShop('premium', false, true, $environment);
    }

    private function baseline(): array
    {
        return shopify_admin_stats($this->pdo, 'all');
    }

    public function testCountsByPlanAndTrial(): void
    {
        $before = $this->baseline();
        $this->seedFiveShops();
        $stats = $this->baseline();

        $this->assertSame($before['installed'] + 4, $stats['installed']);
        $this->assertSame($before['in_trial'] + 1, $stats['in_trial']);
        $this->assertEqualsWithDelta($before['monthly_usd'] + 33.0, $stats['monthly_usd'], 0.001);
        $this->assertSame(($before['by_plan']['premium'] ?? 0) + 2, $stats['by_plan']['premium']);
        $this->assertSame($before['uninstalls_in_range'] + 1, $stats['uninstalls_in_range']);
        $this->assertLessThanOrEqual(20, count($stats['recent']));
    }

    public function testOtherEnvironmentIgnored(): void
    {
        $before = $this->baseline();
        $this->seedFiveShops(current_environment() === 'sandbox' ? 'production' : 'sandbox');

        $this->assertSame($before, $this->baseline());
    }

    public function testRecentListsNewestInstallsWithPlan(): void
    {
        $id = $this->seedShop('premium', false, false, null, 'Newest Candles');
        $this->pdo->prepare('UPDATE shopify_shops SET installed_at = DATE_ADD(NOW(), INTERVAL 1 DAY) WHERE id = ?')->execute([$id]);

        $recent = shopify_admin_stats($this->pdo, '7d')['recent'][0];

        $this->assertSame('Newest Candles', $recent['shop_name']);
        $this->assertSame('premium', $recent['plan_handle']);
        $this->assertFalse((bool) $recent['paired']);
    }

    public function testRangeLimitsInstallsButNotTheInstalledCount(): void
    {
        $before = ['7d' => shopify_admin_stats($this->pdo, '7d'), '30d' => shopify_admin_stats($this->pdo, '30d'), 'all' => shopify_admin_stats($this->pdo, 'all')];
        $id = $this->seedShop('free');
        $this->pdo->prepare('UPDATE shopify_shops SET installed_at = DATE_SUB(NOW(), INTERVAL 40 DAY) WHERE id = ?')->execute([$id]);

        foreach (['7d', '30d'] as $range) {
            $this->assertSame($before[$range]['installs_in_range'], shopify_admin_stats($this->pdo, $range)['installs_in_range']);
        }
        $all = shopify_admin_stats($this->pdo, 'all');
        $this->assertSame($before['all']['installs_in_range'] + 1, $all['installs_in_range']);
        $this->assertSame($before['7d']['installed'] + 1, shopify_admin_stats($this->pdo, '7d')['installed']);
    }

    public function testReadOrdersAgainResetsACappedShopAndStartsTheRead(): void
    {
        $id = $this->seedShop('free', false, false, null, 'Capped Co');
        $this->pdo->prepare(
            "UPDATE shopify_shops
             SET access_token_enc = ?, access_expires_at = DATE_ADD(NOW(), INTERVAL 30 MINUTE), iana_timezone = 'America/Toronto', currency = 'CAD',
                 scopes = 'read_orders,read_all_orders', bulk_operation_id = 'gid://shopify/BulkOperation/1', bulk_status = 'failed',
                 bulk_from = '2026-01-01', bulk_retries = 3, bulk_started_at = DATE_SUB(NOW(), INTERVAL 1 HOUR)
             WHERE id = ?"
        )->execute([portal_encrypt('shpat_live'), $id]);
        $mine = static fn (array $rows): array => array_values(array_filter($rows, static fn (array $r): bool => (int) $r['id'] === $GLOBALS['a9_id']));
        $GLOBALS['a9_id'] = $id;

        $listed = $mine(shopify_admin_capped_shops($this->pdo));
        $this->assertCount(1, $listed);
        $this->assertSame('Capped Co', $listed[0]['shop_name']);
        $this->assertSame(3, (int) $listed[0]['bulk_retries']);

        $started = [];
        shopify_http_fake(function (string $method, string $url, array $headers, ?string $body) use (&$started): array {
            $sent = json_decode((string) $body, true);
            if (!str_contains((string) $sent['query'], 'bulkOperationRunQuery')) {
                throw new AssertionFailedError('Unexpected call: ' . $sent['query']);
            }
            $started[] = $sent['variables']['query'];
            return ['status' => 200, 'headers' => [], 'body' => json_encode(['data' => ['bulkOperationRunQuery' => [
                'bulkOperation' => ['id' => 'gid://shopify/BulkOperation/2', 'status' => 'CREATED'], 'userErrors' => [],
            ]]])];
        });

        $outcome = shopify_admin_read_orders_again($this->pdo, $id, new DateTimeImmutable('now'));

        $this->assertSame('started', $outcome);
        $this->assertCount(1, $started);
        $row = $this->pdo->query('SELECT bulk_status, bulk_retries FROM shopify_shops WHERE id = ' . $id)->fetch();
        $this->assertSame('running', $row['bulk_status']);
        $this->assertSame(0, (int) $row['bulk_retries']);
        $this->assertSame([], $mine(shopify_admin_capped_shops($this->pdo)));
    }

    public function testReadOrdersAgainIgnoresAShopOfAnotherEnvironment(): void
    {
        $id = $this->seedShop('free', false, false, current_environment() === 'sandbox' ? 'production' : 'sandbox');
        $this->pdo->prepare("UPDATE shopify_shops SET bulk_status = 'failed', bulk_retries = 3 WHERE id = ?")->execute([$id]);
        shopify_http_fake(static function (): array {
            throw new AssertionFailedError('No call to Shopify expected');
        });

        $this->assertSame('missing', shopify_admin_read_orders_again($this->pdo, $id, new DateTimeImmutable('now')));
        $this->assertSame(3, (int) $this->pdo->query('SELECT bulk_retries FROM shopify_shops WHERE id = ' . $id)->fetchColumn());
    }

    public function testAResetShopIsPickedUpByTheCronsCatchUpWhenTheFirstStartFails(): void
    {
        $id = $this->seedShop();
        $this->pdo->prepare(
            "UPDATE shopify_shops
             SET access_token_enc = ?, access_expires_at = DATE_ADD(NOW(), INTERVAL 30 MINUTE), iana_timezone = 'America/Toronto', currency = 'CAD',
                 scopes = 'read_orders,read_all_orders', bulk_status = 'failed', bulk_from = '2026-01-01', bulk_retries = 3, bulk_started_at = NOW()
             WHERE id = ?"
        )->execute([portal_encrypt('shpat_live'), $id]);
        shopify_http_fake(static fn (): array => ['status' => 503, 'headers' => [], 'body' => '']);
        $now = new DateTimeImmutable('now');

        $this->assertSame('waiting', shopify_admin_read_orders_again($this->pdo, $id, $now));

        $started = 0;
        shopify_http_fake(function () use (&$started): array {
            $started++;
            return ['status' => 200, 'headers' => [], 'body' => json_encode(['data' => ['bulkOperationRunQuery' => [
                'bulkOperation' => ['id' => 'gid://shopify/BulkOperation/3', 'status' => 'CREATED'], 'userErrors' => [],
            ]]])];
        });
        $this->assertSame('started', shopify_backfill_catch_up($this->pdo, shopify_shop($this->pdo, $id), $now));
        $this->assertSame(1, $started);
    }
}
