<?php
declare(strict_types=1);

namespace Tests\Integration\Shopify;

use PDO;
use PHPUnit\Framework\TestCase;
use Tests\Helpers\LocalApiServer;

require_once PROJECT_ROOT . '/shopify/lib/webhooks.php';
require_once __DIR__ . '/shopify-test-env.php';

/**
 * The webhook endpoint over HTTP, on a local server in its own process, so the rows each test seeds are committed and removed in tearDown.
 */
final class WebhookEndpointTest extends TestCase
{
    use LocalApiServer;

    private const SHOPIFY_TABLES = [
        'shopify_order_taxes', 'shopify_refunds', 'shopify_orders', 'shopify_payouts', 'shopify_import_batches',
        'shopify_pairing_codes', 'shopify_connections', 'shopify_refresh_queue', 'shopify_books_summaries',
    ];

    private static string $baseUrl = '';
    private static string $secret = '';

    private PDO $pdo;
    private string $domain;
    private string $subscriptionId;
    private int $shopId;

    public static function setUpBeforeClass(): void
    {
        self::$secret = shopify_test_server_env(PROJECT_ROOT)['SHOPIFY_API_SECRET'];
        self::$baseUrl = self::startApiServer(PROJECT_ROOT . '/tests/Integration/Shopify/shopify-router.php');
    }

    public static function tearDownAfterClass(): void
    {
        self::stopApiServer();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo = $GLOBALS['pdo'];
        $tag = bin2hex(random_bytes(4));
        $this->domain = "a3-hook-{$tag}.myshopify.com";
        $this->subscriptionId = "PREM-TEST-SHOPIFY-{$tag}";
        $this->shopId = (int) shopify_shop_upsert($this->pdo, $this->domain)['id'];
    }

    protected function tearDown(): void
    {
        $env = current_environment();
        foreach (self::SHOPIFY_TABLES as $table) {
            $this->pdo->prepare("DELETE FROM {$table} WHERE shop_id = ? AND environment = ?")->execute([$this->shopId, $env]);
        }
        $this->pdo->prepare('DELETE FROM shopify_webhook_seen WHERE shop_domain = ? AND environment = ?')->execute([$this->domain, $env]);
        $this->pdo->prepare('DELETE FROM shopify_shops WHERE shop_domain = ? AND environment = ?')->execute([$this->domain, $env]);
        $this->pdo->prepare('DELETE FROM premium_subscriptions WHERE subscription_id = ?')->execute([$this->subscriptionId]);
        parent::tearDown();
    }

    /**
     * @return array{status: int, body: string}
     */
    private function deliver(
        string $topic,
        array|string $payload,
        ?string $webhookId = null,
        ?string $hmac = null,
        string $method = 'POST',
        ?string $domain = null,
        array $headers = [],
    ): array {
        $body = is_string($payload) ? $payload : json_encode($payload);
        $ch = curl_init(self::$baseUrl . '/webhooks/shopify.php');
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_POSTFIELDS => $method === 'POST' ? $body : null,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'X-Shopify-Topic: ' . $topic,
                'X-Shopify-Shop-Domain: ' . ($domain ?? $this->domain),
                'X-Shopify-Webhook-Id: ' . ($webhookId ?? self::webhookId()),
                'X-Shopify-Hmac-Sha256: ' . ($hmac ?? base64_encode(hash_hmac('sha256', $body, self::$secret, true))),
                ...$headers,
            ],
        ]);
        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        return ['status' => $status, 'body' => (string) $response];
    }

    private static function webhookId(): string
    {
        return 'a3-' . bin2hex(random_bytes(12));
    }

    /** @return list<string> */
    private function queuedGids(): array
    {
        $stmt = $this->pdo->prepare('SELECT gid FROM shopify_refresh_queue WHERE shop_id = ? AND environment = ? ORDER BY id');
        $stmt->execute([$this->shopId, current_environment()]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    private function shopRow(): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM shopify_shops WHERE id = ? AND environment = ?');
        $stmt->execute([$this->shopId, current_environment()]);
        return $stmt->fetch();
    }

    public function testBadHmacIs401(): void
    {
        $payload = ['admin_graphql_api_id' => 'gid://shopify/Order/1001'];

        $forged = base64_encode(hash_hmac('sha256', json_encode($payload), 'not-the-secret', true));
        $this->assertSame(401, $this->deliver('orders/create', $payload, null, $forged)['status']);
        $this->assertSame(401, $this->deliver('orders/create', $payload, null, '')['status']);
        $this->assertSame([], $this->queuedGids());

        $seen = $this->pdo->prepare('SELECT COUNT(*) FROM shopify_webhook_seen WHERE shop_domain = ? AND environment = ?');
        $seen->execute([$this->domain, current_environment()]);
        $this->assertSame(0, (int) $seen->fetchColumn());
    }

    public function testGetIs405(): void
    {
        $this->assertSame(405, $this->deliver('orders/create', [], null, null, 'GET')['status']);
    }

    public function testDuplicateWebhookIdIsProcessedOnce(): void
    {
        $id = self::webhookId();

        $first = $this->deliver('orders/create', ['admin_graphql_api_id' => 'gid://shopify/Order/1001'], $id);
        // A different order under the same id shows the second delivery did no work, since one order is queued only once anyway.
        $second = $this->deliver('orders/create', ['admin_graphql_api_id' => 'gid://shopify/Order/1002'], $id);

        $this->assertSame(200, $first['status']);
        $this->assertSame(200, $second['status']);
        $this->assertSame(['gid://shopify/Order/1001'], $this->queuedGids());
    }

    public function testRefundAndTransactionQueueTheirOrder(): void
    {
        $this->assertSame(200, $this->deliver('refunds/create', [
            'id' => 509562969, 'order_id' => 450789469, 'admin_graphql_api_id' => 'gid://shopify/Refund/509562969',
        ])['status']);
        $this->assertSame(200, $this->deliver('order_transactions/create', [
            'id' => 389404469, 'order_id' => 450789470, 'admin_graphql_api_id' => 'gid://shopify/OrderTransaction/389404469',
        ])['status']);

        $this->assertSame(['gid://shopify/Order/450789469', 'gid://shopify/Order/450789470'], $this->queuedGids());
    }

    public function testUninstallEndsEverything(): void
    {
        $env = current_environment();
        $this->pdo->prepare(
            'UPDATE shopify_shops SET access_token_enc = ?, access_expires_at = DATE_ADD(NOW(), INTERVAL 1 HOUR),
                    refresh_token_enc = ?, refresh_expires_at = DATE_ADD(NOW(), INTERVAL 30 DAY)
             WHERE id = ? AND environment = ?'
        )->execute([portal_encrypt('shpat_test'), portal_encrypt('shprt_test'), $this->shopId, $env]);
        $this->pdo->prepare(
            "INSERT INTO shopify_connections (environment, shop_id, token_hash, owner_identity_hash, company_uid, device_id)
             VALUES (?, ?, ?, ?, 'company-a3', 'device-a3')"
        )->execute([$env, $this->shopId, hash('sha256', $this->domain . '-token'), hash('sha256', 'device-a3')]);
        $this->pdo->prepare(
            "INSERT INTO premium_subscriptions
             (subscription_id, email, billing_cycle, amount, currency, start_date, end_date, status, payment_method, auto_renew, shopify_shop_id, environment)
             VALUES (?, 'owner@example.test', 'monthly', 11.00, 'USD', NOW(), DATE_ADD(NOW(), INTERVAL 20 DAY), 'active', 'shopify', 1, ?, ?)"
        )->execute([$this->subscriptionId, $this->shopId, $env]);

        $this->assertSame(200, $this->deliver('app/uninstalled', ['id' => 1, 'myshopify_domain' => $this->domain])['status']);

        $shop = $this->shopRow();
        $this->assertNull($shop['access_token_enc']);
        $this->assertNull($shop['access_expires_at']);
        $this->assertNull($shop['refresh_token_enc']);
        $this->assertNull($shop['refresh_expires_at']);
        $this->assertNotNull($shop['uninstalled_at']);

        $connection = $this->pdo->prepare('SELECT ended_at, ended_reason FROM shopify_connections WHERE shop_id = ? AND environment = ?');
        $connection->execute([$this->shopId, $env]);
        $row = $connection->fetch();
        $this->assertNotNull($row['ended_at']);
        $this->assertSame('uninstalled', $row['ended_reason']);

        $premium = $this->pdo->prepare('SELECT status, auto_renew, end_date <= NOW() AS ended FROM premium_subscriptions WHERE subscription_id = ?');
        $premium->execute([$this->subscriptionId]);
        $row = $premium->fetch();
        $this->assertSame('expired', $row['status']);
        $this->assertSame(0, (int) $row['auto_renew']);
        $this->assertSame(1, (int) $row['ended']);
    }

    public function testLateUninstallRetryKeepsAStoreThatReinstalled(): void
    {
        $this->pdo->prepare(
            'UPDATE shopify_shops SET access_token_enc = ?, refresh_token_enc = ?, refresh_expires_at = DATE_ADD(NOW(), INTERVAL 30 DAY),
                    token_exchanged_at = NOW() WHERE id = ? AND environment = ?'
        )->execute([portal_encrypt('shpat_new'), portal_encrypt('shprt_new'), $this->shopId, current_environment()]);

        $response = $this->deliver('app/uninstalled', ['id' => 1], headers: ['X-Shopify-Triggered-At: ' . self::triggeredAt(time() - 3600)]);

        $this->assertSame(200, $response['status']);
        $shop = $this->shopRow();
        $this->assertNull($shop['uninstalled_at']);
        $this->assertNotNull($shop['refresh_token_enc']);
    }

    public function testUninstallAfterTheLastExchangeEndsTheStore(): void
    {
        $this->pdo->prepare('UPDATE shopify_shops SET token_exchanged_at = NOW() - INTERVAL 1 DAY WHERE id = ? AND environment = ?')
            ->execute([$this->shopId, current_environment()]);

        $response = $this->deliver('app/uninstalled', ['id' => 1], headers: ['X-Shopify-Triggered-At: ' . self::triggeredAt(time() - 60)]);

        $this->assertSame(200, $response['status']);
        $this->assertNotNull($this->shopRow()['uninstalled_at']);
    }

    public function testReinstallAfterUninstallClearsUninstalledAt(): void
    {
        $this->assertSame(200, $this->deliver('app/uninstalled', ['id' => 1])['status']);
        $this->assertNotNull($this->shopRow()['uninstalled_at']);

        $reinstalled = shopify_shop_upsert($this->pdo, $this->domain);

        $this->assertSame($this->shopId, (int) $reinstalled['id']);
        $this->assertNull($reinstalled['uninstalled_at']);
    }

    public function testOrderForUnknownShopIs200(): void
    {
        $unknown = 'a3-unknown-' . bin2hex(random_bytes(4)) . '.myshopify.com';

        try {
            $response = $this->deliver('orders/create', ['admin_graphql_api_id' => 'gid://shopify/Order/1001'], null, null, 'POST', $unknown);
            $this->assertSame(200, $response['status']);
            $this->assertNull(shopify_shop_by_domain($this->pdo, $unknown));
        } finally {
            $this->pdo->prepare('DELETE FROM shopify_webhook_seen WHERE shop_domain = ? AND environment = ?')->execute([$unknown, current_environment()]);
        }
    }

    private function seenCount(?string $webhookId = null): int
    {
        $sql = 'SELECT COUNT(*) FROM shopify_webhook_seen WHERE shop_domain = ? AND environment = ?';
        $params = [$this->domain, current_environment()];
        if ($webhookId !== null) {
            $sql .= ' AND webhook_id = ?';
            $params[] = $webhookId;
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    /** Shopify's X-Shopify-Triggered-At, with the nine fractional digits it sends. */
    private static function triggeredAt(int $time): string
    {
        return gmdate('Y-m-d\TH:i:s', $time) . '.877041743Z';
    }

    public function testMalformedBodyIs400(): void
    {
        $this->assertSame(400, $this->deliver('orders/create', 'not json')['status']);
        $this->assertSame(0, $this->seenCount());
    }

    public function testMissingSecretIs500(): void
    {
        $response = $this->deliver('orders/create', ['admin_graphql_api_id' => 'gid://shopify/Order/1001'], headers: ['X-Harness-Unset-Env: SHOPIFY_API_SECRET']);

        $this->assertSame(500, $response['status']);
        $this->assertSame([], $this->queuedGids());
    }

    public function testFailedHandlerLeavesNoSeenRowAndRedeliveryRuns(): void
    {
        $id = self::webhookId();
        // Longer than the queue's gid column, so the insert fails the way a dropped connection would.
        $tooLong = 'gid://shopify/Order/' . str_repeat('9', 90);

        try {
            shopify_webhook_process($this->pdo, 'orders/create', $this->domain, $id, ['admin_graphql_api_id' => $tooLong]);
            $this->fail('the handler should have thrown');
        } catch (\PDOException) {
        }
        $this->assertSame(0, $this->seenCount($id));

        $this->assertTrue(shopify_webhook_process($this->pdo, 'orders/create', $this->domain, $id, ['admin_graphql_api_id' => 'gid://shopify/Order/1001']));
        $this->assertSame(1, $this->seenCount($id));
        $this->assertSame(['gid://shopify/Order/1001'], $this->queuedGids());
        $this->assertFalse(shopify_webhook_process($this->pdo, 'orders/create', $this->domain, $id, ['admin_graphql_api_id' => 'gid://shopify/Order/1002']));
    }

    public function testRepeatUninstallKeepsTheFirstUninstalledAt(): void
    {
        $this->pdo->prepare("UPDATE shopify_shops SET uninstalled_at = '2026-12-01 10:00:00' WHERE id = ? AND environment = ?")
            ->execute([$this->shopId, current_environment()]);

        $this->assertSame(200, $this->deliver('app/uninstalled', ['id' => 1])['status']);

        $this->assertSame('2026-12-01 10:00:00', $this->shopRow()['uninstalled_at']);
    }

    public function testShopRedactDeletesAnUninstalledShopAndKeepsItsOwnSeenRow(): void
    {
        $this->pdo->prepare(
            'UPDATE shopify_shops SET installed_at = NOW() - INTERVAL 10 DAY, uninstalled_at = NOW() - INTERVAL 3 DAY WHERE id = ? AND environment = ?'
        )->execute([$this->shopId, current_environment()]);
        $id = self::webhookId();

        $response = $this->deliver('shop/redact', ['shop_domain' => $this->domain], $id, headers: ['X-Shopify-Triggered-At: ' . self::triggeredAt(time() - 86400)]);

        $this->assertSame(200, $response['status']);
        $this->assertNull(shopify_shop_by_domain($this->pdo, $this->domain));
        $this->assertSame(1, $this->seenCount($id));
        $this->assertSame(200, $this->deliver('shop/redact', ['shop_domain' => $this->domain], $id)['status']);
    }

    public function testDuplicateShopRedactAfterReinstallKeepsTheNewInstall(): void
    {
        $this->pdo->prepare(
            'UPDATE shopify_shops SET installed_at = NOW() - INTERVAL 10 DAY, uninstalled_at = NOW() - INTERVAL 3 DAY WHERE id = ? AND environment = ?'
        )->execute([$this->shopId, current_environment()]);
        $requested = self::triggeredAt(time() - 86400);
        shopify_shop_upsert($this->pdo, $this->domain);
        $this->pdo->prepare("INSERT INTO shopify_refresh_queue (environment, shop_id, gid) VALUES (?, ?, 'gid://shopify/Order/1001')")
            ->execute([current_environment(), $this->shopId]);

        $this->assertSame(200, $this->deliver('shop/redact', ['shop_domain' => $this->domain], headers: ['X-Shopify-Triggered-At: ' . $requested])['status']);
        $this->assertSame($this->shopId, (int) shopify_shop_by_domain($this->pdo, $this->domain)['id']);
        $this->assertSame(['gid://shopify/Order/1001'], $this->queuedGids());

        // Uninstalled again since the request was made: a later shop/redact covers the new install, so this one still keeps it.
        $this->assertSame(200, $this->deliver('app/uninstalled', ['id' => 1])['status']);
        $this->assertSame(200, $this->deliver('shop/redact', ['shop_domain' => $this->domain], headers: ['X-Shopify-Triggered-At: ' . $requested])['status']);
        $this->assertSame($this->shopId, (int) shopify_shop_by_domain($this->pdo, $this->domain)['id']);
    }
}
