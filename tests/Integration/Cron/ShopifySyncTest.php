<?php
declare(strict_types=1);

namespace Tests\Integration\Cron;

use PDO;
use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/shopify/lib/shops.php';

/**
 * The 15-minute Shopify cron, run as its own process against the test database with Shopify replaced by the runner's stand-in.
 */
final class ShopifySyncTest extends TestCase
{
    private const SHOP_TABLES = [
        'shopify_order_taxes', 'shopify_refunds', 'shopify_orders', 'shopify_payouts', 'shopify_import_batches',
        'shopify_pairing_codes', 'shopify_connections', 'shopify_refresh_queue', 'shopify_books_summaries', 'shopify_redacted_orders',
    ];
    // Tests run as sandbox, whose runs the cron records apart from production's.
    private const CRON_NAME = 'shopify_sync_sandbox';

    private PDO $pdo;
    private string $scenarioFile = '';
    /** @var list<string> Premium rows a test made, which the cron's own process commits. */
    private array $premiumIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo = $GLOBALS['pdo'];
        if (!is_dir(PROJECT_ROOT . '/cron/logs')) {
            mkdir(PROJECT_ROOT . '/cron/logs', 0755, true);
        }
        // The cron reads every store in the environment, so the test database starts with none.
        $this->clearShops();
        $this->pdo->exec("DELETE FROM cron_runs WHERE cron_name IN ('shopify_sync', 'shopify_sync_sandbox')");
    }

    protected function tearDown(): void
    {
        foreach ($this->premiumIds as $subscriptionId) {
            $this->pdo->prepare('DELETE FROM premium_subscription_keys WHERE subscription_id = ?')->execute([$subscriptionId]);
            $this->pdo->prepare('DELETE FROM premium_subscriptions WHERE subscription_id = ?')->execute([$subscriptionId]);
        }
        $this->clearShops();
        $this->pdo->exec("DELETE FROM cron_runs WHERE cron_name IN ('shopify_sync', 'shopify_sync_sandbox')");
        if ($this->scenarioFile !== '') {
            @unlink($this->scenarioFile);
        }
        parent::tearDown();
    }

    private function clearShops(): void
    {
        $env = current_environment();
        foreach (self::SHOP_TABLES as $table) {
            $this->pdo->prepare("DELETE FROM {$table} WHERE environment = ?")->execute([$env]);
        }
        $this->pdo->prepare('DELETE FROM shopify_webhook_seen WHERE environment = ?')->execute([$env]);
        $this->pdo->prepare('DELETE FROM shopify_shops WHERE environment = ?')->execute([$env]);
    }

    private function seedShop(string $name, bool $freshToken = true): array
    {
        $domain = 'a5-sync-' . $name . '-' . bin2hex(random_bytes(3)) . '.myshopify.com';
        $shopId = (int) shopify_shop_upsert($this->pdo, $domain)['id'];
        $this->pdo->prepare(
            "UPDATE shopify_shops
             SET access_token_enc = ?, access_expires_at = DATE_ADD(NOW(), INTERVAL ? MINUTE),
                 refresh_token_enc = ?, refresh_expires_at = DATE_ADD(NOW(), INTERVAL 60 DAY),
                 iana_timezone = 'America/Toronto', currency = 'CAD'
             WHERE id = ? AND environment = ?"
        )->execute([portal_encrypt('shpat_live'), $freshToken ? 30 : -5, portal_encrypt('shprt_live'), $shopId, current_environment()]);
        return ['id' => $shopId, 'domain' => $domain];
    }

    private function runCron(array $scenario): array
    {
        $this->scenarioFile = (string) tempnam(sys_get_temp_dir(), 'shopify-sync-');
        file_put_contents($this->scenarioFile, json_encode($scenario));

        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/shopify-sync-runner.php', $this->scenarioFile],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            PROJECT_ROOT
        );
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);

        $runs = $this->pdo->prepare('SELECT status, metrics, error_message FROM cron_runs WHERE cron_name = ? ORDER BY id');
        $runs->execute([self::CRON_NAME]);
        $runs = $runs->fetchAll();
        $this->assertSame(0, $exit, "the cron exited $exit: $output");
        $this->assertSame('', trim($output), 'the cron wrote output');
        $this->assertCount(1, $runs, 'one run is recorded');
        $this->assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM cron_runs WHERE cron_name = 'shopify_sync'")->fetchColumn(), 'a sandbox run is recorded under the production name');
        $runs[0]['metrics'] = json_decode((string) $runs[0]['metrics'], true) ?? [];
        return $runs[0];
    }

    private function payout(int $id): array
    {
        return [
            'id' => 'gid://shopify/ShopifyPaymentsPayout/' . $id,
            'legacyResourceId' => (string) $id,
            'issuedAt' => gmdate('Y-m-d\TH:i:s\Z', time() - 86400),
            'status' => 'PAID',
            'net' => ['amount' => '100.00', 'currencyCode' => 'CAD'],
            'transactionType' => 'DEPOSIT',
        ];
    }

    /** Give a store a Shopify-billed Premium row whose billing cycle ends in 30 minutes, so the run reads its plan again. */
    private function planEndingSoon(array $shop): void
    {
        $env = current_environment();
        $subscriptionId = 'PREM-TEST-A6-' . strtoupper(bin2hex(random_bytes(4)));
        $this->premiumIds[] = $subscriptionId;
        $this->pdo->prepare(
            "UPDATE shopify_shops SET shop_gid = ?, plan_handle = 'premium', plan_checked_at = NOW(), plan_cycle_end_at = DATE_ADD(NOW(), INTERVAL 30 MINUTE), subscription_id = ?
             WHERE id = ? AND environment = ?"
        )->execute(['gid://shopify/Shop/' . $shop['id'], $subscriptionId, $shop['id'], $env]);
        $this->pdo->prepare(
            "INSERT INTO premium_subscriptions
             (subscription_id, billing_cycle, amount, currency, start_date, end_date, status, payment_method, auto_renew, plan_tier, shopify_shop_id, environment)
             VALUES (?, 'monthly', 11.00, 'USD', NOW(), DATE_ADD(NOW(), INTERVAL 30 MINUTE), 'active', 'shopify', 1, 'premium', ?, ?)"
        )->execute([$subscriptionId, $shop['id'], $env]);
    }

    private function shopRow(int $shopId): array|false
    {
        $stmt = $this->pdo->prepare('SELECT * FROM shopify_shops WHERE id = ? AND environment = ?');
        $stmt->execute([$shopId, current_environment()]);
        return $stmt->fetch();
    }

    public function testRunRecordsMetrics(): void
    {
        $maple = $this->seedShop('maple');
        $birch = $this->seedShop('birch');
        $this->pdo->prepare(
            'INSERT INTO shopify_refresh_queue (environment, shop_id, gid, queued_at) VALUES (?, ?, ?, NOW())'
        )->execute([current_environment(), $maple['id'], 'gid://shopify/Order/9001']);

        $run = $this->runCron([
            $maple['domain'] => ['mode' => 'ok', 'payouts' => [$this->payout(77001)]],
            $birch['domain'] => ['mode' => 'ok', 'payouts' => []],
        ]);

        $this->assertSame('ok', $run['status'], (string) $run['error_message']);
        $this->assertSame(2, $run['metrics']['shops_checked'] ?? null);
        $this->assertSame(1, $run['metrics']['orders_refreshed'] ?? null);
        $this->assertSame(1, $run['metrics']['payouts_new'] ?? null);
        $this->assertSame(0, $run['metrics']['shop_errors'] ?? null);
        $this->assertNotNull($this->shopRow($birch['id'])['payouts_checked_at']);
    }

    public function testOneShopFailingDoesNotStopTheOther(): void
    {
        $failing = $this->seedShop('failing');
        $working = $this->seedShop('working');

        $run = $this->runCron([
            $failing['domain'] => ['mode' => 'fail'],
            $working['domain'] => ['mode' => 'ok', 'payouts' => [$this->payout(77002)]],
        ]);

        $this->assertSame('ok', $run['status']);
        $this->assertSame(1, $run['metrics']['shop_errors'] ?? null);
        $this->assertSame(1, $run['metrics']['payouts_new'] ?? null);
        $this->assertNull($this->shopRow($failing['id'])['payouts_checked_at']);
    }

    public function testEveryShopFailingIsAnError(): void
    {
        $failing = $this->seedShop('failing');

        $run = $this->runCron([$failing['domain'] => ['mode' => 'fail']]);

        $this->assertSame('error', $run['status']);
        $this->assertSame(1, $run['metrics']['shop_errors'] ?? null);
    }

    public function testBackfillOutcomesAreCounted(): void
    {
        $failed = $this->seedShop('failed');
        $this->pdo->prepare(
            "UPDATE shopify_shops SET bulk_operation_id = 'gid://shopify/BulkOperation/1', bulk_status = 'running', bulk_from = '2025-01-01', bulk_started_at = NOW()
             WHERE id = ? AND environment = ?"
        )->execute([$failed['id'], current_environment()]);

        $run = $this->runCron([$failed['domain'] => ['mode' => 'ok', 'bulk_status' => 'FAILED']]);

        $this->assertSame(1, $run['metrics']['backfills_failed'] ?? null);
        $this->assertSame('failed', $this->shopRow($failed['id'])['bulk_status']);
    }

    public function testFinishedBackfillStartsTheWaitingEarlierOne(): void
    {
        $shop = $this->seedShop('earlier');
        $this->pdo->prepare(
            "UPDATE shopify_shops SET bulk_operation_id = 'gid://shopify/BulkOperation/1', bulk_status = 'running', bulk_from = '2026-01-01',
                    bulk_started_at = NOW(), import_from = '2025-06-01', scopes = 'read_orders,read_all_orders'
             WHERE id = ? AND environment = ?"
        )->execute([$shop['id'], current_environment()]);

        $run = $this->runCron([$shop['domain'] => ['mode' => 'ok', 'bulk_status' => 'COMPLETED']]);

        $this->assertSame('ok', $run['status'], (string) $run['error_message']);
        $this->assertSame(1, $run['metrics']['backfills_finished'] ?? null);
        $this->assertSame(1, $run['metrics']['backfills_started'] ?? null);
        $row = $this->shopRow($shop['id']);
        $this->assertSame('2026-01-01', $row['indexed_from']);
        $this->assertSame('running', $row['bulk_status']);
        $this->assertSame('2025-06-01', $row['bulk_from']);
    }

    public function testPurgesShopUninstalledOver30Days(): void
    {
        $gone = $this->seedShop('gone');
        $recent = $this->seedShop('recent');
        $this->pdo->prepare('UPDATE shopify_shops SET uninstalled_at = DATE_SUB(NOW(), INTERVAL 31 DAY) WHERE id = ? AND environment = ?')
            ->execute([$gone['id'], current_environment()]);
        $this->pdo->prepare('UPDATE shopify_shops SET uninstalled_at = DATE_SUB(NOW(), INTERVAL 3 DAY) WHERE id = ? AND environment = ?')
            ->execute([$recent['id'], current_environment()]);
        $this->pdo->prepare(
            "INSERT INTO shopify_payouts (environment, shop_id, payout_gid, status, currency) VALUES (?, ?, 'gid://shopify/ShopifyPaymentsPayout/1', 'paid', 'CAD')"
        )->execute([current_environment(), $gone['id']]);

        $run = $this->runCron([]);

        $this->assertSame('ok', $run['status']);
        $this->assertSame(1, $run['metrics']['shops_purged'] ?? null);
        $this->assertSame(0, $run['metrics']['shops_checked'] ?? null);
        $this->assertFalse($this->shopRow($gone['id']));
        $this->assertNotFalse($this->shopRow($recent['id']));
        $payouts = $this->pdo->prepare('SELECT COUNT(*) FROM shopify_payouts WHERE shop_id = ? AND environment = ?');
        $payouts->execute([$gone['id'], current_environment()]);
        $this->assertSame(0, (int) $payouts->fetchColumn());
    }

    public function testTheOnlyStoreRefusingItsTokenIsNotUninstalled(): void
    {
        $revoked = $this->seedShop('revoked', false);

        $run = $this->runCron([$revoked['domain'] => ['mode' => 'revoked']]);

        // With no other store to renew, a wrong secret on this server looks the same as an uninstall.
        $this->assertSame('error', $run['status']);
        $this->assertArrayNotHasKey('shops_uninstalled', $run['metrics']);
        $this->assertSame(1, $run['metrics']['shops_need_reopen'] ?? null);
        $this->assertNull($this->shopRow($revoked['id'])['uninstalled_at']);
    }

    public function testEveryStoreRefusingItsTokenUninstallsNone(): void
    {
        $first = $this->seedShop('first', false);
        $second = $this->seedShop('second', false);

        $run = $this->runCron([$first['domain'] => ['mode' => 'revoked'], $second['domain'] => ['mode' => 'revoked']]);

        $this->assertSame('error', $run['status']);
        $this->assertArrayNotHasKey('shops_uninstalled', $run['metrics']);
        $this->assertSame(2, $run['metrics']['shops_need_reopen'] ?? null);
        $this->assertNull($this->shopRow($first['id'])['uninstalled_at']);
        $this->assertNull($this->shopRow($second['id'])['uninstalled_at']);
    }

    public function testOneOfSeveralRefusingItsTokenIsUninstalled(): void
    {
        $revoked = $this->seedShop('revoked', false);
        $maple = $this->seedShop('maple');
        $birch = $this->seedShop('birch');

        $run = $this->runCron([
            $revoked['domain'] => ['mode' => 'revoked'],
            $maple['domain'] => ['mode' => 'ok'],
            $birch['domain'] => ['mode' => 'ok'],
        ]);

        $this->assertSame('ok', $run['status'], (string) $run['error_message']);
        $this->assertSame(1, $run['metrics']['shops_uninstalled'] ?? null);
        $this->assertNotNull($this->shopRow($revoked['id'])['uninstalled_at']);
        $this->assertNull($this->shopRow($maple['id'])['uninstalled_at']);
        $this->assertNull($this->shopRow($birch['id'])['uninstalled_at']);
    }

    public function testRecentlyStoredTokensRefusedAreUninstalledToo(): void
    {
        $recent = $this->seedShop('recent');
        $maple = $this->seedShop('maple');

        $run = $this->runCron([$recent['domain'] => ['mode' => 'revoked'], $maple['domain'] => ['mode' => 'ok']]);

        $this->assertSame(1, $run['metrics']['shops_uninstalled'] ?? null);
        $shop = $this->shopRow($recent['id']);
        $this->assertNotNull($shop['uninstalled_at']);
        $this->assertNull($shop['refresh_token_enc']);
    }

    public function testTimeBudgetDefersStoresToTheNextRun(): void
    {
        $maple = $this->seedShop('maple');
        $birch = $this->seedShop('birch');

        $run = $this->runCron([
            '_budget' => 0,
            $maple['domain'] => ['mode' => 'ok', 'payouts' => [$this->payout(77003)]],
            $birch['domain'] => ['mode' => 'ok'],
        ]);

        $this->assertSame('ok', $run['status']);
        $this->assertSame(2, $run['metrics']['shops_deferred'] ?? null);
        $this->assertSame(0, $run['metrics']['shops_checked'] ?? null);
        $this->assertNull($this->shopRow($maple['id'])['payouts_checked_at']);
    }

    public function testDeletesOldWebhookIdsAndExpiredPairingCodes(): void
    {
        $shop = $this->seedShop('tidy');
        $env = current_environment();
        $seen = $this->pdo->prepare('INSERT INTO shopify_webhook_seen (webhook_id, environment, topic, shop_domain, received_at) VALUES (?, ?, ?, ?, DATE_SUB(NOW(), INTERVAL ? DAY))');
        $seen->execute(['a5-old-' . bin2hex(random_bytes(4)), $env, 'orders/create', $shop['domain'], 8]);
        $seen->execute(['a5-new-' . bin2hex(random_bytes(4)), $env, 'orders/create', $shop['domain'], 6]);
        $code = $this->pdo->prepare('INSERT INTO shopify_pairing_codes (environment, shop_id, code, expires_at) VALUES (?, ?, ?, DATE_SUB(NOW(), INTERVAL ? HOUR))');
        $code->execute([$env, $shop['id'], 'AB2345', 25]);
        $code->execute([$env, $shop['id'], 'AB2346', 2]);

        $run = $this->runCron([$shop['domain'] => ['mode' => 'ok']]);

        $this->assertSame(1, $run['metrics']['webhook_ids_deleted'] ?? null);
        $this->assertSame(1, $run['metrics']['pairing_codes_deleted'] ?? null);
        $left = $this->pdo->prepare('SELECT code FROM shopify_pairing_codes WHERE shop_id = ? AND environment = ?');
        $left->execute([$shop['id'], $env]);
        $this->assertSame(['AB2346'], $left->fetchAll(PDO::FETCH_COLUMN));
    }

    public function testRechecksPlansNearTheCycleEnd(): void
    {
        $ending = $this->seedShop('ending');
        $later = $this->seedShop('later');
        $env = current_environment();
        $setPlan = $this->pdo->prepare(
            "UPDATE shopify_shops SET shop_gid = ?, plan_handle = 'premium', plan_checked_at = NOW(), plan_cycle_end_at = DATE_ADD(NOW(), INTERVAL ? MINUTE), subscription_id = ?
             WHERE id = ? AND environment = ?"
        );
        foreach ([[$ending, 30], [$later, 3 * 24 * 60]] as [$shop, $minutes]) {
            $subscriptionId = 'PREM-TEST-A6-' . strtoupper(bin2hex(random_bytes(4)));
            $this->premiumIds[] = $subscriptionId;
            $setPlan->execute(['gid://shopify/Shop/' . $shop['id'], $minutes, $subscriptionId, $shop['id'], $env]);
            $this->pdo->prepare(
                "INSERT INTO premium_subscriptions
                 (subscription_id, billing_cycle, amount, currency, start_date, end_date, status, payment_method, auto_renew, plan_tier, shopify_shop_id, environment)
                 VALUES (?, 'monthly', 11.00, 'USD', NOW(), DATE_ADD(NOW(), INTERVAL ? MINUTE), 'active', 'shopify', 1, 'premium', ?, ?)"
            )->execute([$subscriptionId, $minutes, $shop['id'], $env]);
        }

        $run = $this->runCron([
            $ending['domain'] => ['mode' => 'ok'],
            $later['domain'] => ['mode' => 'ok'],
            '_partner' => [],
        ]);

        $this->assertSame('ok', $run['status'], (string) $run['error_message']);
        $this->assertSame(1, $run['metrics']['plans_rechecked'] ?? null);
        $this->assertSame('free', $this->shopRow($ending['id'])['plan_handle']);
        $this->assertSame('premium', $this->shopRow($later['id'])['plan_handle']);
        $status = $this->pdo->prepare('SELECT status FROM premium_subscriptions WHERE shopify_shop_id = ? AND environment = ?');
        $status->execute([$ending['id'], $env]);
        $this->assertSame('expired', $status->fetchColumn());
        $status->execute([$later['id'], $env]);
        $this->assertSame('active', $status->fetchColumn());
    }

    public function testEveryPlanCheckFailingIsAnError(): void
    {
        $ending = $this->seedShop('ending');
        $this->planEndingSoon($ending);

        $run = $this->runCron([
            $ending['domain'] => ['mode' => 'ok'],
            '_partner' => ['gid://shopify/Shop/' . $ending['id'] => 'fail'],
        ]);

        $this->assertSame('error', $run['status']);
        $this->assertSame('Every plan check failed; check SHOPIFY_PARTNER_TOKEN and SHOPIFY_APP_GID.', $run['error_message']);
        $this->assertSame(0, $run['metrics']['plans_rechecked'] ?? null);
        $this->assertSame(1, $run['metrics']['shop_errors'] ?? null);
        $this->assertSame('premium', $this->shopRow($ending['id'])['plan_handle']);
    }

    public function testOnePlanCheckFailingIsNotAnError(): void
    {
        $failing = $this->seedShop('failing');
        $ending = $this->seedShop('ending');
        $this->planEndingSoon($failing);
        $this->planEndingSoon($ending);

        $run = $this->runCron([
            $failing['domain'] => ['mode' => 'ok'],
            $ending['domain'] => ['mode' => 'ok'],
            '_partner' => ['gid://shopify/Shop/' . $failing['id'] => 'fail'],
        ]);

        $this->assertSame('ok', $run['status'], (string) $run['error_message']);
        $this->assertSame(1, $run['metrics']['plans_rechecked'] ?? null);
        $this->assertSame(1, $run['metrics']['shop_errors'] ?? null);
        $this->assertSame('premium', $this->shopRow($failing['id'])['plan_handle']);
        $this->assertSame('free', $this->shopRow($ending['id'])['plan_handle']);
    }

    public function testPlanChecksLeftByTheBudgetAreCounted(): void
    {
        $ending = $this->seedShop('ending');
        $this->pdo->prepare(
            "UPDATE shopify_shops SET shop_gid = ?, plan_handle = 'premium', plan_cycle_end_at = DATE_SUB(NOW(), INTERVAL 5 MINUTE) WHERE id = ? AND environment = ?"
        )->execute(['gid://shopify/Shop/' . $ending['id'], $ending['id'], current_environment()]);

        $run = $this->runCron(['_budget' => 0, $ending['domain'] => ['mode' => 'ok']]);

        $this->assertSame(0, $run['metrics']['plans_rechecked'] ?? null);
        $this->assertSame(1, $run['metrics']['plans_deferred'] ?? null);
        $this->assertSame('premium', $this->shopRow($ending['id'])['plan_handle']);
    }
}
