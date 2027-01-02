<?php
declare(strict_types=1);

namespace Tests\Integration\Shopify;

use Tests\Helpers\DatabaseTestCase;
use Tests\Helpers\LocalApiServer;

require_once PROJECT_ROOT . '/shopify/lib/webhooks.php';
require_once __DIR__ . '/shopify-test-env.php';

final class ComplianceTest extends DatabaseTestCase
{
    use LocalApiServer;

    private const SHOP_TABLES = [
        'shopify_order_taxes', 'shopify_refunds', 'shopify_orders', 'shopify_payouts', 'shopify_import_batches',
        'shopify_pairing_codes', 'shopify_connections', 'shopify_refresh_queue', 'shopify_books_summaries',
    ];

    private static string $baseUrl = '';
    private static string $secret = '';

    /** @var array<int, string> The Premium subscription id each seeded shop bills. */
    private array $subscriptions = [];

    public static function setUpBeforeClass(): void
    {
        self::$secret = shopify_test_server_env(PROJECT_ROOT)['SHOPIFY_API_SECRET'];
        self::$baseUrl = self::startApiServer(PROJECT_ROOT . '/tests/Integration/Shopify/shopify-router.php');
    }

    public static function tearDownAfterClass(): void
    {
        self::stopApiServer();
    }

    protected function tearDown(): void
    {
        shopify_mail_fake(null);
        parent::tearDown();
    }

    private static function domain(string $name): string
    {
        return $name . '-' . bin2hex(random_bytes(4)) . '.myshopify.com';
    }

    /** A shop with one row in every shopify_* table and a Premium row it bills. */
    private function seedShop(string $domain): int
    {
        $env = current_environment();
        $shopId = (int) shopify_shop_upsert($this->pdo, $domain)['id'];
        $tag = bin2hex(random_bytes(6));

        $this->pdo->prepare(
            "INSERT INTO shopify_connections (environment, shop_id, token_hash, owner_identity_hash, company_uid, device_id)
             VALUES (?, ?, ?, ?, 'company', 'device')"
        )->execute([$env, $shopId, hash('sha256', 'token' . $tag), hash('sha256', 'device' . $tag)]);
        $connectionId = (int) $this->pdo->lastInsertId();

        $orderId = $this->seedOrder($shopId, 'gid://shopify/Order/450789469', 'CA', 'ON');
        $this->pdo->prepare("INSERT INTO shopify_order_taxes (environment, shop_id, order_id, title, rate_percent, amount) VALUES (?, ?, ?, 'HST', 13, 1300)")
            ->execute([$env, $shopId, $orderId]);
        $this->pdo->prepare("INSERT INTO shopify_refunds (environment, shop_id, refund_gid, order_id, created_on, amount, currency) VALUES (?, ?, 'gid://shopify/Refund/1', ?, CURDATE(), 500, 'CAD')")
            ->execute([$env, $shopId, $orderId]);
        $this->pdo->prepare("INSERT INTO shopify_payouts (environment, shop_id, payout_gid, status, net, currency) VALUES (?, ?, 'gid://shopify/ShopifyPaymentsPayout/1', 'paid', 9000, 'CAD')")
            ->execute([$env, $shopId]);
        $this->pdo->prepare("INSERT INTO shopify_import_batches (environment, shop_id, connection_id, public_id, idempotency_key) VALUES (?, ?, ?, ?, ?)")
            ->execute([$env, $shopId, $connectionId, 'sib_' . bin2hex(random_bytes(12)), 'key-' . $tag]);
        $this->pdo->prepare("INSERT INTO shopify_pairing_codes (environment, shop_id, code, expires_at) VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 15 MINUTE))")
            ->execute([$env, $shopId, strtoupper(substr($tag, 0, 6))]);
        $this->pdo->prepare("INSERT INTO shopify_refresh_queue (environment, shop_id, gid) VALUES (?, ?, 'gid://shopify/Order/450789469')")
            ->execute([$env, $shopId]);
        $this->pdo->prepare("INSERT INTO shopify_books_summaries (shop_id, environment, summary) VALUES (?, ?, '{}')")
            ->execute([$shopId, $env]);
        $this->pdo->prepare("INSERT INTO shopify_webhook_seen (webhook_id, environment, topic, shop_domain) VALUES (?, ?, 'orders/create', ?)")
            ->execute(['a3-' . $tag, $env, $domain]);
        $this->pdo->prepare(
            "INSERT INTO premium_subscriptions
             (subscription_id, email, billing_cycle, amount, currency, start_date, end_date, status, payment_method, auto_renew, shopify_shop_id, environment)
             VALUES (?, 'owner@example.test', 'monthly', 11.00, 'USD', NOW(), NOW(), 'expired', 'shopify', 0, ?, ?)"
        )->execute(['PREM-TEST-SHOPIFY-' . $tag, $shopId, $env]);
        $this->subscriptions[$shopId] = 'PREM-TEST-SHOPIFY-' . $tag;

        return $shopId;
    }

    private function seedOrder(int $shopId, string $gid, ?string $country, ?string $region): int
    {
        $this->pdo->prepare(
            "INSERT INTO shopify_orders
             (environment, shop_id, order_gid, processed_at, processed_on, currency, total, country, region, shopify_updated_at)
             VALUES (?, ?, ?, UTC_TIMESTAMP(), CURDATE(), 'CAD', 11300, ?, ?, UTC_TIMESTAMP())"
        )->execute([current_environment(), $shopId, $gid, $country, $region]);
        return (int) $this->pdo->lastInsertId();
    }

    private function rowsFor(int $shopId, string $domain): array
    {
        $env = current_environment();
        $counts = [];
        foreach (self::SHOP_TABLES as $table) {
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE shop_id = ? AND environment = ?");
            $stmt->execute([$shopId, $env]);
            $counts[$table] = (int) $stmt->fetchColumn();
        }
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM shopify_webhook_seen WHERE shop_domain = ? AND environment = ?');
        $stmt->execute([$domain, $env]);
        $counts['shopify_webhook_seen'] = (int) $stmt->fetchColumn();
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM shopify_shops WHERE id = ? AND environment = ?');
        $stmt->execute([$shopId, $env]);
        $counts['shopify_shops'] = (int) $stmt->fetchColumn();
        return $counts;
    }

    private function orderPlace(int $shopId, string $gid): array
    {
        $stmt = $this->pdo->prepare('SELECT country, region FROM shopify_orders WHERE shop_id = ? AND order_gid = ? AND environment = ?');
        $stmt->execute([$shopId, $gid, current_environment()]);
        return $stmt->fetch();
    }

    public function testShopRedactDeletesShopRowsAndKeepsPremiumRow(): void
    {
        $domain = self::domain('a3-redact');
        $shopId = $this->seedShop($domain);
        $otherDomain = self::domain('a3-keep');
        $otherId = $this->seedShop($otherDomain);
        $this->pdo->prepare('UPDATE shopify_shops SET uninstalled_at = NOW() - INTERVAL 2 DAY WHERE id IN (?, ?) AND environment = ?')
            ->execute([$shopId, $otherId, current_environment()]);

        shopify_webhook_dispatch($this->pdo, 'shop/redact', $domain, ['shop_id' => 1, 'shop_domain' => $domain]);

        $this->assertSame(array_fill_keys(array_keys($this->rowsFor($shopId, $domain)), 0), $this->rowsFor($shopId, $domain));
        $this->assertSame(array_fill_keys(array_keys($this->rowsFor($otherId, $otherDomain)), 1), $this->rowsFor($otherId, $otherDomain));

        $premium = $this->pdo->prepare('SELECT email, shopify_shop_id FROM premium_subscriptions WHERE subscription_id = ? AND environment = ?');
        $premium->execute([$this->subscriptions[$shopId], current_environment()]);
        $this->assertSame(['email' => null, 'shopify_shop_id' => null], $premium->fetch());
        $premium->execute([$this->subscriptions[$otherId], current_environment()]);
        $this->assertSame(['email' => 'owner@example.test', 'shopify_shop_id' => $otherId], $premium->fetch());

        $this->assertNull(shopify_shop_by_domain($this->pdo, $domain));
        $reinstalled = shopify_shop_upsert($this->pdo, $domain);
        $this->assertNotSame($shopId, (int) $reinstalled['id']);
    }

    public function testShopRedactSkipsAShopInstalledAfterTheRequest(): void
    {
        $domain = self::domain('a3-installed');
        $shopId = $this->seedShop($domain);
        $before = $this->rowsFor($shopId, $domain);

        shopify_webhook_dispatch($this->pdo, 'shop/redact', $domain, ['shop_domain' => $domain], time() - 86400);

        $this->assertSame($before, $this->rowsFor($shopId, $domain));
    }

    public function testShopRedactSkipsAnInstalledShopWhenTheRequestTimeIsUnknown(): void
    {
        $domain = self::domain('a3-untimed');
        $shopId = $this->seedShop($domain);
        $before = $this->rowsFor($shopId, $domain);

        shopify_webhook_dispatch($this->pdo, 'shop/redact', $domain, ['shop_domain' => $domain]);

        $this->assertSame($before, $this->rowsFor($shopId, $domain));
    }

    public function testShopRedactKeepsAShopReinstalledWithin48HoursOfTheUninstall(): void
    {
        $domain = self::domain('a3-quick-reinstall');
        $shopId = $this->seedShop($domain);
        // Uninstalled two days before the request and reinstalled a day later, with the app/uninstalled webhook lost.
        $this->pdo->prepare('UPDATE shopify_shops SET installed_at = NOW() - INTERVAL 1 DAY WHERE id = ? AND environment = ?')
            ->execute([$shopId, current_environment()]);
        $before = $this->rowsFor($shopId, $domain);

        shopify_webhook_dispatch($this->pdo, 'shop/redact', $domain, ['shop_domain' => $domain], time() - 3600);

        $this->assertSame($before, $this->rowsFor($shopId, $domain));
        $this->assertNull(shopify_shop_by_domain($this->pdo, $domain)['uninstalled_at']);
    }

    public function testShopRedactKeepsAShopMarkedInstalledThatStillHoldsTokens(): void
    {
        $domain = self::domain('a3-live-tokens');
        $shopId = $this->seedShop($domain);
        $this->pdo->prepare(
            'UPDATE shopify_shops SET installed_at = NOW() - INTERVAL 10 DAY, refresh_token_enc = ?, refresh_expires_at = NOW() + INTERVAL 60 DAY
             WHERE id = ? AND environment = ?'
        )->execute([portal_encrypt('shprt_live'), $shopId, current_environment()]);
        $before = $this->rowsFor($shopId, $domain);

        shopify_webhook_dispatch($this->pdo, 'shop/redact', $domain, ['shop_domain' => $domain], time() - 86400);

        $this->assertSame($before, $this->rowsFor($shopId, $domain));
        $this->assertNull(shopify_shop_by_domain($this->pdo, $domain)['uninstalled_at']);
    }

    public function testShopRedactUninstallsAndPurgesAShopThatLooksInstalledButWasInstalledBeforeTheRequest(): void
    {
        $domain = self::domain('a3-lost-uninstall');
        $shopId = $this->seedShop($domain);
        $this->pdo->prepare('UPDATE shopify_shops SET installed_at = NOW() - INTERVAL 10 DAY WHERE id = ? AND environment = ?')
            ->execute([$shopId, current_environment()]);

        shopify_webhook_dispatch($this->pdo, 'shop/redact', $domain, ['shop_domain' => $domain], time() - 86400);

        $this->assertSame(array_fill_keys(array_keys($this->rowsFor($shopId, $domain)), 0), $this->rowsFor($shopId, $domain));
        $premium = $this->pdo->prepare('SELECT email, shopify_shop_id, status FROM premium_subscriptions WHERE subscription_id = ? AND environment = ?');
        $premium->execute([$this->subscriptions[$shopId], current_environment()]);
        $this->assertSame(['email' => null, 'shopify_shop_id' => null, 'status' => 'expired'], $premium->fetch());
    }

    public function testCustomersRedactClearsOnlyListedOrders(): void
    {
        $domain = self::domain('a3-customer');
        $shopId = (int) shopify_shop_upsert($this->pdo, $domain)['id'];
        $otherId = (int) shopify_shop_upsert($this->pdo, self::domain('a3-other'))['id'];
        foreach ([1001, 1002, 1003] as $id) {
            $this->seedOrder($shopId, 'gid://shopify/Order/' . $id, 'CA', 'ON');
        }
        $this->seedOrder($otherId, 'gid://shopify/Order/1001', 'CA', 'BC');

        shopify_webhook_dispatch($this->pdo, 'customers/redact', $domain, [
            'shop_domain' => $domain,
            'customer' => ['id' => 207119551, 'email' => 'john@example.com'],
            'orders_to_redact' => [1001, '1002', 'gid://shopify/Order/1003', -5],
        ]);

        $this->assertSame(['country' => null, 'region' => null], $this->orderPlace($shopId, 'gid://shopify/Order/1001'));
        $this->assertSame(['country' => null, 'region' => null], $this->orderPlace($shopId, 'gid://shopify/Order/1002'));
        $this->assertSame(['country' => 'CA', 'region' => 'ON'], $this->orderPlace($shopId, 'gid://shopify/Order/1003'));
        $this->assertSame(['country' => 'CA', 'region' => 'BC'], $this->orderPlace($otherId, 'gid://shopify/Order/1001'));
    }

    public function testDataRequestEmailsSupportThePlaceHeldAndChangesNothing(): void
    {
        $domain = self::domain('a3-request');
        $shopId = $this->seedShop($domain);
        $this->seedOrder($shopId, 'gid://shopify/Order/450789470', null, null);
        $before = $this->rowsFor($shopId, $domain);
        $shopBefore = shopify_shop($this->pdo, $shopId);
        $orderBefore = $this->orderPlace($shopId, 'gid://shopify/Order/450789469');
        $sent = [];
        shopify_mail_fake(static function (string $to, string $subject, string $html) use (&$sent): bool {
            $sent[] = ['to' => $to, 'subject' => $subject, 'html' => $html];
            return true;
        });

        shopify_webhook_dispatch($this->pdo, 'customers/data_request', $domain, [
            'shop_domain' => $domain,
            'customer' => ['id' => 207119551],
            'orders_requested' => [450789469, 450789470, 'not-an-id'],
            'data_request' => ['id' => 9999],
        ]);

        $this->assertCount(1, $sent);
        $this->assertSame('support@argorobots.com', $sent[0]['to']);
        $this->assertStringContainsString($domain, $sent[0]['subject']);
        $this->assertStringContainsString('(request 9999)', $sent[0]['html']);
        $this->assertStringContainsString('<tr><td>450789469</td><td>CA</td><td>ON</td></tr>', $sent[0]['html']);
        // An order whose place was never kept, or was redacted, holds nothing about the customer.
        $this->assertStringNotContainsString('450789470', $sent[0]['html']);
        $this->assertSame($before, $this->rowsFor($shopId, $domain));
        $this->assertSame($shopBefore, shopify_shop($this->pdo, $shopId));
        $this->assertSame($orderBefore, $this->orderPlace($shopId, 'gid://shopify/Order/450789469'));
    }

    public function testDataRequestWithNothingHeldSendsNothing(): void
    {
        $domain = self::domain('a3-request-none');
        $this->seedShop($domain);
        $sent = 0;
        shopify_mail_fake(static function () use (&$sent): bool {
            $sent++;
            return true;
        });

        shopify_webhook_dispatch($this->pdo, 'customers/data_request', $domain, ['orders_requested' => [1]]);
        shopify_webhook_dispatch($this->pdo, 'customers/data_request', self::domain('a3-request-unknown'), ['orders_requested' => [450789469]]);

        $this->assertSame(0, $sent);
    }

    public function testDataRequestThatCannotBeEmailedFails(): void
    {
        $domain = self::domain('a3-request-fail');
        $this->seedShop($domain);
        shopify_mail_fake(static fn (): bool => false);

        // The webhook then answers with an error, so Shopify sends the request again.
        $this->expectException(\RuntimeException::class);
        shopify_webhook_dispatch($this->pdo, 'customers/data_request', $domain, ['orders_requested' => [450789469]]);
    }

    public function testRedactForUnknownShopIs200(): void
    {
        // The server commits what it writes, so this test runs outside the transaction and removes its rows itself.
        $this->pdo->rollBack();
        $domain = self::domain('a3-never');
        $env = current_environment();
        $statuses = [];

        try {
            foreach (['shop/redact' => ['shop_id' => 1, 'shop_domain' => $domain], 'customers/redact' => ['shop_domain' => $domain, 'orders_to_redact' => [1]]] as $topic => $payload) {
                $body = json_encode($payload);
                $ch = curl_init(self::$baseUrl . '/webhooks/shopify.php');
                curl_setopt_array($ch, [
                    CURLOPT_POST => true,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT => 20,
                    CURLOPT_POSTFIELDS => $body,
                    CURLOPT_HTTPHEADER => [
                        'Content-Type: application/json',
                        'X-Shopify-Topic: ' . $topic,
                        'X-Shopify-Shop-Domain: ' . $domain,
                        'X-Shopify-Webhook-Id: a3-' . bin2hex(random_bytes(12)),
                        'X-Shopify-Hmac-Sha256: ' . base64_encode(hash_hmac('sha256', $body, self::$secret, true)),
                    ],
                ]);
                curl_exec($ch);
                $statuses[$topic] = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
                curl_close($ch);
            }
        } finally {
            $this->pdo->prepare('DELETE FROM shopify_webhook_seen WHERE shop_domain = ? AND environment = ?')->execute([$domain, $env]);
        }

        $this->assertSame(['shop/redact' => 200, 'customers/redact' => 200], $statuses);
    }
}
