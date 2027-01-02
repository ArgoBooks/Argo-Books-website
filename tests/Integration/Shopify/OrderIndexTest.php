<?php
declare(strict_types=1);

namespace Tests\Integration\Shopify;

use PHPUnit\Framework\AssertionFailedError;
use ShopifyReauthNeeded;
use Tests\Helpers\DatabaseTestCase;

require_once PROJECT_ROOT . '/shopify/lib/orders.php';
require_once PROJECT_ROOT . '/shopify/lib/webhooks.php';

final class OrderIndexTest extends DatabaseTestCase
{
    private int $shopId;
    private string $domain;

    protected function setUp(): void
    {
        parent::setUp();
        $this->domain = 'a4-index-' . bin2hex(random_bytes(4)) . '.myshopify.com';
        $this->shopId = (int) shopify_shop_upsert($this->pdo, $this->domain)['id'];
        $this->pdo->prepare(
            "UPDATE shopify_shops
             SET access_token_enc = ?, access_expires_at = DATE_ADD(NOW(), INTERVAL 30 MINUTE), iana_timezone = 'America/Toronto', currency = 'CAD'
             WHERE id = ? AND environment = ?"
        )->execute([portal_encrypt('shpat_live'), $this->shopId, current_environment()]);
    }

    protected function tearDown(): void
    {
        shopify_http_fake(null);
        shopify_sleep_fake(null);
        parent::tearDown();
    }

    private static function fixture(string $name): array
    {
        return json_decode((string) file_get_contents(PROJECT_ROOT . '/tests/Fixtures/Shopify/' . $name), true, 512, JSON_THROW_ON_ERROR);
    }

    private static function reply(array $json): array
    {
        return ['status' => 200, 'headers' => [], 'body' => json_encode($json)];
    }

    private static function isLinesQuery(?string $body): bool
    {
        return str_contains((string) (json_decode((string) $body, true)['query'] ?? ''), 'lineItems(first:');
    }

    private static function noLines(): array
    {
        return self::reply(['data' => ['order' => ['lineItems' => ['pageInfo' => ['hasNextPage' => false, 'endCursor' => null], 'nodes' => []]]]]);
    }

    private function store(array $order): void
    {
        shopify_order_store($this->pdo, $this->shopId, shopify_order_row($order, 'America/Toronto', true));
    }

    private function orderRows(): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM shopify_orders WHERE shop_id = ? AND environment = ? ORDER BY id');
        $stmt->execute([$this->shopId, current_environment()]);
        return $stmt->fetchAll();
    }

    private function taxRows(): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT title, rate_percent, amount FROM shopify_order_taxes WHERE shop_id = ? AND environment = ? ORDER BY title'
        );
        $stmt->execute([$this->shopId, current_environment()]);
        return $stmt->fetchAll();
    }

    private function refundRows(): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM shopify_refunds WHERE shop_id = ? AND environment = ? ORDER BY id');
        $stmt->execute([$this->shopId, current_environment()]);
        return $stmt->fetchAll();
    }

    private function queueRows(): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM shopify_refresh_queue WHERE shop_id = ? AND environment = ? ORDER BY id');
        $stmt->execute([$this->shopId, current_environment()]);
        return $stmt->fetchAll();
    }

    public function testOlderUpdateNeverOverwritesNewer(): void
    {
        $newer = self::fixture('order_ontario.json');
        $newer['updatedAt'] = '2026-12-10T16:00:00Z';
        $newer['displayFinancialStatus'] = 'PARTIALLY_REFUNDED';
        $newer['totalRefundedSet'] = ['shopMoney' => ['amount' => '20.0', 'currencyCode' => 'CAD']];
        $newer['refunds'] = [[
            'id' => 'gid://shopify/Refund/8001',
            'processedAt' => '2026-12-10T16:00:00Z',
            'totalRefundedSet' => ['shopMoney' => ['amount' => '20.0']],
            'refundLineItems' => ['nodes' => [['totalTaxSet' => ['shopMoney' => ['amount' => '2.3']]]]],
            'refundShippingLines' => ['nodes' => []],
        ]];
        $older = self::fixture('order_ontario.json');
        $older['updatedAt'] = '2026-12-10T15:05:00Z';
        $older['taxLines'][] = ['title' => 'Old levy', 'ratePercentage' => 1.0, 'priceSet' => ['shopMoney' => ['amount' => '1.0']]];
        $older['shippingAddress'] = ['countryCodeV2' => 'CA', 'provinceCode' => 'MB'];

        $this->store($newer);
        $this->store($older);

        $rows = $this->orderRows();
        $this->assertCount(1, $rows);
        $this->assertSame('PARTIALLY_REFUNDED', $rows[0]['financial_status']);
        $this->assertSame(2000, (int) $rows[0]['refunded']);
        $this->assertSame('ON', $rows[0]['region']);
        $this->assertSame('2026-12-10 16:00:00', $rows[0]['shopify_updated_at']);
        $this->assertSame(['HST'], array_column($this->taxRows(), 'title'));
        $refunds = $this->refundRows();
        $this->assertCount(1, $refunds);
        $this->assertSame(230, (int) $refunds[0]['tax']);
    }

    public function testSameOrderTwiceIsOneRow(): void
    {
        $order = self::fixture('order_ontario.json');

        $this->store($order);
        $this->store($order);

        $this->assertCount(1, $this->orderRows());
        $this->assertCount(1, $this->taxRows());
    }

    public function testStoreNeverChangesImportStatus(): void
    {
        $order = self::fixture('order_ontario.json');
        $this->store($order);
        $this->pdo->prepare("UPDATE shopify_orders SET import_status = 'imported' WHERE shop_id = ? AND environment = ?")
            ->execute([$this->shopId, current_environment()]);

        $order['updatedAt'] = '2026-12-11T09:00:00Z';
        $order['displayFinancialStatus'] = 'REFUNDED';
        $this->store($order);

        $row = $this->orderRows()[0];
        $this->assertSame('imported', $row['import_status']);
        $this->assertSame('REFUNDED', $row['financial_status']);
    }

    public function testRefreshReplacesTaxRows(): void
    {
        $this->store(self::fixture('order_ontario.json'));

        $changed = self::fixture('order_quebec.json');
        $changed['id'] = 'gid://shopify/Order/5001';
        $changed['updatedAt'] = '2026-12-12T10:00:00Z';
        shopify_http_fake(function (string $method, string $url, array $headers, ?string $body) use ($changed): array {
            if (self::isLinesQuery($body)) {
                return self::noLines();
            }
            $sent = json_decode((string) $body, true);
            $this->assertStringContainsString('order(id: $id)', $sent['query']);
            $this->assertStringContainsString('displayFinancialStatus', $sent['query']);
            $this->assertSame(['id' => 'gid://shopify/Order/5001'], $sent['variables']);
            return self::reply(['data' => ['order' => $changed]]);
        });

        shopify_order_refresh($this->pdo, $this->shopId, 'gid://shopify/Order/5001');

        $this->assertSame(['GST', 'QST'], array_column($this->taxRows(), 'title'));
        $this->assertCount(1, $this->orderRows());
        $this->assertSame('QC', $this->orderRows()[0]['region']);
    }

    public function testRefundKeepsKnownTaxWhenACopyWithoutTaxArrives(): void
    {
        $order = self::fixture('order_ontario.json');
        $order['refunds'] = [[
            'id' => 'gid://shopify/Refund/8002',
            'processedAt' => '2026-12-10T16:00:00Z',
            'totalRefundedSet' => ['shopMoney' => ['amount' => '11.3']],
            'refundLineItems' => ['nodes' => [['totalTaxSet' => ['shopMoney' => ['amount' => '1.3']]]]],
            'refundShippingLines' => ['nodes' => []],
        ]];
        $this->store($order);

        unset($order['refunds'][0]['refundLineItems'], $order['refunds'][0]['refundShippingLines'], $order['currentTotalTaxSet']);
        $this->store($order);

        $refunds = $this->refundRows();
        $this->assertCount(1, $refunds);
        $this->assertSame(130, (int) $refunds[0]['tax']);
        $this->assertSame(1130, (int) $refunds[0]['amount']);
        $this->assertSame('CAD', $refunds[0]['currency']);
    }

    public function testRedactedPlaceStaysClearedOnReread(): void
    {
        $order = self::fixture('order_ontario.json');
        $this->store($order);

        shopify_webhook_dispatch($this->pdo, 'customers/redact', $this->domain, ['orders_to_redact' => [5001]]);
        $order['updatedAt'] = '2026-12-14T08:00:00Z';
        $this->store($order);

        $row = $this->orderRows()[0];
        $this->assertNull($row['country']);
        $this->assertNull($row['region']);
        $this->assertSame('2026-12-14 08:00:00', $row['shopify_updated_at']);
    }

    public function testRedactBeforeTheOrderIsIndexedKeepsItsPlaceOut(): void
    {
        shopify_webhook_dispatch($this->pdo, 'customers/redact', $this->domain, ['orders_to_redact' => [5001]]);
        shopify_webhook_dispatch($this->pdo, 'customers/redact', $this->domain, ['orders_to_redact' => [5001]]);

        $this->store(self::fixture('order_ontario.json'));

        $row = $this->orderRows()[0];
        $this->assertNull($row['country']);
        $this->assertNull($row['region']);
    }

    public function testUnknownRefundTaxIsStoredAsNull(): void
    {
        $order = self::fixture('order_ontario.json');
        $order['refunds'] = [
            ['id' => 'gid://shopify/Refund/8003', 'processedAt' => '2026-12-11T15:00:00Z', 'totalRefundedSet' => ['shopMoney' => ['amount' => '20']]],
            ['id' => 'gid://shopify/Refund/8004', 'processedAt' => '2026-12-12T15:00:00Z', 'totalRefundedSet' => ['shopMoney' => ['amount' => '36.5']]],
        ];

        $this->store($order);

        $this->assertSame([null, null], array_column($this->refundRows(), 'tax'));
    }

    public function testFeeInAnotherCurrencyIsStoredAsNull(): void
    {
        $order = self::fixture('order_ontario.json');
        $order['transactions'][1]['fees'][0]['amount']['currencyCode'] = 'USD';

        $this->store($order);

        $this->assertNull($this->orderRows()[0]['fees']);
        $this->assertNull($this->orderRows()[0]['fee_tax']);
    }

    public function testWebhookRowsDrainBeforeBackfillRows(): void
    {
        shopify_queue_order($this->pdo, $this->shopId, 'gid://shopify/Order/5002', true);
        shopify_queue_order($this->pdo, $this->shopId, 'gid://shopify/Order/5001');
        $read = [];
        shopify_http_fake(function (string $method, string $url, array $headers, ?string $body) use (&$read): array {
            if (self::isLinesQuery($body)) {
                return self::noLines();
            }
            $read[] = json_decode((string) $body, true)['variables']['id'];
            return self::reply(['data' => ['order' => self::fixture('order_ontario.json')]]);
        });

        $this->assertSame(1, shopify_queue_drain($this->pdo, $this->shopId, 1));

        $this->assertSame(['gid://shopify/Order/5001'], $read);
        $this->assertSame(['gid://shopify/Order/5002'], array_column($this->queueRows(), 'gid'));
    }

    public function testWebhookRequeueMovesABackfillRowForward(): void
    {
        shopify_queue_order($this->pdo, $this->shopId, 'gid://shopify/Order/5001', true);
        shopify_queue_order($this->pdo, $this->shopId, 'gid://shopify/Order/5001');
        shopify_queue_order($this->pdo, $this->shopId, 'gid://shopify/Order/5001', true);

        $this->assertSame(0, (int) $this->queueRows()[0]['from_backfill']);
    }

    public function testFailedReadAfterATakeoverLeavesTheOtherClaim(): void
    {
        shopify_queue_order($this->pdo, $this->shopId, 'gid://shopify/Order/5001');
        $other = str_repeat('b', 32);
        shopify_http_fake(function () use ($other): array {
            $this->pdo->prepare('UPDATE shopify_refresh_queue SET claim_token = ?, claimed_at = DATE_ADD(NOW(), INTERVAL 1 SECOND) WHERE shop_id = ? AND environment = ?')
                ->execute([$other, $this->shopId, current_environment()]);
            return ['status' => 500, 'headers' => [], 'body' => 'Internal Server Error'];
        });

        $this->assertSame(0, shopify_queue_drain($this->pdo, $this->shopId));

        $row = $this->queueRows()[0];
        $this->assertSame($other, $row['claim_token']);
        $this->assertNotNull($row['claimed_at']);
        $this->assertSame(0, (int) $row['attempts']);
    }

    public function testQueueDrainRefreshesAndDeletes(): void
    {
        shopify_queue_order($this->pdo, $this->shopId, 'gid://shopify/Order/5001');
        shopify_http_fake(fn (): array => self::reply(['data' => ['order' => self::fixture('order_ontario.json')]]));

        $this->assertSame(1, shopify_queue_drain($this->pdo, $this->shopId));

        $this->assertSame([], $this->queueRows());
        $this->assertCount(1, $this->orderRows());
    }

    public function testQueueDrainDropsAfterFiveFailures(): void
    {
        shopify_queue_order($this->pdo, $this->shopId, 'gid://shopify/Order/5001');
        shopify_http_fake(fn (): array => self::reply(['errors' => [['message' => 'Invalid id', 'extensions' => ['code' => 'BAD_REQUEST']]]]));

        for ($i = 1; $i <= 4; $i++) {
            $this->assertSame(0, shopify_queue_drain($this->pdo, $this->shopId, 50, $failures));
            $this->assertSame(['failed' => 1, 'dropped' => 0], $failures);
            $rows = $this->queueRows();
            $this->assertCount(1, $rows);
            $this->assertSame($i, (int) $rows[0]['attempts']);
            $this->assertNull($rows[0]['claim_token']);
            $this->assertNull($rows[0]['claimed_at']);
        }

        $this->assertSame(0, shopify_queue_drain($this->pdo, $this->shopId, 50, $failures));
        $this->assertSame(['failed' => 1, 'dropped' => 1], $failures);
        $this->assertSame([], $this->queueRows());
    }

    public function testServerErrorsKeepTheRowQueued(): void
    {
        shopify_queue_order($this->pdo, $this->shopId, 'gid://shopify/Order/5001');
        shopify_http_fake(fn (): array => ['status' => 502, 'headers' => [], 'body' => 'Bad Gateway']);

        for ($i = 1; $i <= 5; $i++) {
            $this->assertSame(0, shopify_queue_drain($this->pdo, $this->shopId, 50, $failures));
            $this->assertSame(['failed' => 1, 'dropped' => 0], $failures);
            $rows = $this->queueRows();
            $this->assertCount(1, $rows);
            $this->assertSame(0, (int) $rows[0]['attempts']);
            $this->assertNull($rows[0]['claim_token']);
            // The row rests until its claim runs out, so the next drain leaves it alone.
            $this->assertNotNull($rows[0]['claimed_at']);
            $this->assertSame(0, shopify_queue_drain($this->pdo, $this->shopId, 50, $failures));
            $this->assertSame(['failed' => 0, 'dropped' => 0], $failures);
            $this->pdo->prepare('UPDATE shopify_refresh_queue SET claimed_at = DATE_SUB(NOW(), INTERVAL 1 HOUR) WHERE shop_id = ? AND environment = ?')
                ->execute([$this->shopId, current_environment()]);
        }

        shopify_http_fake(function (string $method, string $url, array $headers, ?string $body): array {
            return self::isLinesQuery($body) ? self::noLines() : self::reply(['data' => ['order' => self::fixture('order_ontario.json')]]);
        });
        $this->assertSame(1, shopify_queue_drain($this->pdo, $this->shopId));
        $this->assertSame([], $this->queueRows());
    }

    public function testThrottledReadKeepsTheRowQueued(): void
    {
        shopify_queue_order($this->pdo, $this->shopId, 'gid://shopify/Order/5001');
        shopify_sleep_fake(static function (): void {
        });
        shopify_http_fake(fn (): array => self::reply(['errors' => [['message' => 'Throttled', 'extensions' => ['code' => 'THROTTLED']]]]));

        $this->assertSame(0, shopify_queue_drain($this->pdo, $this->shopId, 50, $failures));

        $this->assertSame(['failed' => 1, 'dropped' => 0], $failures);
        $this->assertSame(0, (int) $this->queueRows()[0]['attempts']);
    }

    public function testTwoUnreachableReadsInARowStopTheDrain(): void
    {
        foreach (['5001', '5002', '5003'] as $id) {
            shopify_queue_order($this->pdo, $this->shopId, 'gid://shopify/Order/' . $id);
        }
        $calls = 0;
        shopify_http_fake(function () use (&$calls): array {
            $calls++;
            return ['status' => 0, 'headers' => [], 'body' => ''];
        });

        $this->assertSame(0, shopify_queue_drain($this->pdo, $this->shopId, 50, $failures));

        $this->assertSame(2, $calls);
        $this->assertSame(['failed' => 2, 'dropped' => 0], $failures);
        $rows = $this->queueRows();
        $this->assertSame([0, 0, 0], array_map(fn (array $r): int => (int) $r['attempts'], $rows));
        // The order never tried goes back at once, while the two that failed rest out their claim.
        $this->assertNotNull($rows[0]['claimed_at']);
        $this->assertNotNull($rows[1]['claimed_at']);
        $this->assertNull($rows[2]['claimed_at']);
    }

    public function testRefreshLeavesGiftCardLinesOutOfTheSale(): void
    {
        $order = self::fixture('order_ontario.json');
        $order['subtotalPriceSet'] = ['shopMoney' => ['amount' => '150.0', 'currencyCode' => 'CAD']];
        $order['totalPriceSet'] = ['shopMoney' => ['amount' => '174.3', 'currencyCode' => 'CAD']];
        $pages = [
            ['pageInfo' => ['hasNextPage' => true, 'endCursor' => 'c1'], 'nodes' => [
                ['id' => 'gid://shopify/LineItem/1', 'isGiftCard' => false, 'originalTotalSet' => ['shopMoney' => ['amount' => '100.0']], 'discountAllocations' => []],
            ]],
            ['pageInfo' => ['hasNextPage' => false, 'endCursor' => 'c2'], 'nodes' => [
                ['id' => 'gid://shopify/LineItem/2', 'isGiftCard' => true, 'originalTotalSet' => ['shopMoney' => ['amount' => '50.0']], 'discountAllocations' => []],
            ]],
        ];
        $afters = [];
        shopify_http_fake(function (string $method, string $url, array $headers, ?string $body) use ($order, &$pages, &$afters): array {
            if (!self::isLinesQuery($body)) {
                return self::reply(['data' => ['order' => $order]]);
            }
            $afters[] = json_decode((string) $body, true)['variables']['after'] ?? null;
            return self::reply(['data' => ['order' => ['lineItems' => array_shift($pages)]]]);
        });

        shopify_order_refresh($this->pdo, $this->shopId, 'gid://shopify/Order/5001');

        $this->assertSame([null, 'c1'], $afters);
        $row = $this->orderRows()[0];
        $this->assertSame(10000, (int) $row['subtotal']);
        $this->assertSame(12430, (int) $row['total']);
        $this->assertSame(1, (int) $row['counts']);
    }

    public function testQueueDrainSkipsRowClaimedByAnotherDrain(): void
    {
        $this->pdo->prepare(
            "INSERT INTO shopify_refresh_queue (environment, shop_id, gid, claim_token, claimed_at) VALUES (?, ?, 'gid://shopify/Order/5001', ?, NOW())"
        )->execute([current_environment(), $this->shopId, str_repeat('a', 32)]);
        $calls = 0;
        shopify_http_fake(function () use (&$calls): array {
            $calls++;
            return self::reply(['data' => ['order' => null]]);
        });

        $this->assertSame(0, shopify_queue_drain($this->pdo, $this->shopId));

        $this->assertSame(0, $calls);
        $this->assertCount(1, $this->queueRows());
    }

    public function testQueueDrainTakesOverAnAbandonedClaim(): void
    {
        $this->pdo->prepare(
            "INSERT INTO shopify_refresh_queue (environment, shop_id, gid, claim_token, claimed_at)
             VALUES (?, ?, 'gid://shopify/Order/5001', ?, DATE_SUB(NOW(), INTERVAL 1 HOUR))"
        )->execute([current_environment(), $this->shopId, str_repeat('a', 32)]);
        shopify_http_fake(fn (): array => self::reply(['data' => ['order' => self::fixture('order_ontario.json')]]));

        $this->assertSame(1, shopify_queue_drain($this->pdo, $this->shopId));
        $this->assertSame([], $this->queueRows());
    }

    public function testOrderQueuedAgainDuringFetchStaysQueued(): void
    {
        shopify_queue_order($this->pdo, $this->shopId, 'gid://shopify/Order/5001');
        shopify_http_fake(function (): array {
            shopify_queue_order($this->pdo, $this->shopId, 'gid://shopify/Order/5001');
            return self::reply(['data' => ['order' => self::fixture('order_ontario.json')]]);
        });

        shopify_queue_drain($this->pdo, $this->shopId);

        $rows = $this->queueRows();
        $this->assertCount(1, $rows);
        $this->assertNull($rows[0]['claim_token']);
        $this->assertNull($rows[0]['claimed_at']);

        shopify_http_fake(fn (): array => self::reply(['data' => ['order' => self::fixture('order_ontario.json')]]));
        $this->assertSame(1, shopify_queue_drain($this->pdo, $this->shopId));
        $this->assertSame([], $this->queueRows());
    }

    public function testDeletedOrderLeavesTheQueue(): void
    {
        shopify_queue_order($this->pdo, $this->shopId, 'gid://shopify/Order/5999');
        shopify_http_fake(fn (): array => self::reply(['data' => ['order' => null]]));

        $this->assertSame(1, shopify_queue_drain($this->pdo, $this->shopId));
        $this->assertSame([], $this->queueRows());
        $this->assertSame([], $this->orderRows());
    }

    public function testReauthStopsTheDrainWithoutCountingAttempts(): void
    {
        shopify_queue_order($this->pdo, $this->shopId, 'gid://shopify/Order/5001');
        shopify_queue_order($this->pdo, $this->shopId, 'gid://shopify/Order/5002');
        $calls = 0;
        shopify_http_fake(function () use (&$calls): array {
            $calls++;
            return ['status' => 401, 'headers' => [], 'body' => json_encode(['errors' => '[API] Invalid API key or access token'])];
        });

        try {
            shopify_queue_drain($this->pdo, $this->shopId);
            $this->fail('Expected ShopifyReauthNeeded');
        } catch (ShopifyReauthNeeded) {
        }

        $this->assertSame(1, $calls);
        $rows = $this->queueRows();
        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertSame(0, (int) $row['attempts']);
            $this->assertNull($row['claim_token']);
            $this->assertNull($row['claimed_at']);
        }
    }

    public function testAfterResponseDrainsTheQueue(): void
    {
        shopify_queue_order($this->pdo, $this->shopId, 'gid://shopify/Order/5001');
        shopify_http_fake(fn (): array => self::reply(['data' => ['order' => self::fixture('order_ontario.json')]]));

        shopify_webhook_after_response($this->pdo, 'orders/updated', $this->domain);

        $this->assertSame([], $this->queueRows());
        $this->assertCount(1, $this->orderRows());
    }

    public function testAfterResponseLeavesTheQueueToAWorkerAlreadyReadingIt(): void
    {
        shopify_queue_order($this->pdo, $this->shopId, 'gid://shopify/Order/5001');
        shopify_http_fake(static function (): array {
            throw new AssertionFailedError('a second worker read the queue');
        });
        $other = new \PDO(
            "mysql:host={$_ENV['DB_HOST']};dbname={$_ENV['DB_NAME']};charset=utf8mb4",
            $_ENV['DB_USERNAME'],
            $_ENV['DB_PASSWORD'],
            [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
        );
        $lock = $other->prepare('SELECT GET_LOCK(?, 0)');
        $lock->execute([shopify_drain_lock_name($this->shopId)]);
        $this->assertSame('1', (string) $lock->fetchColumn());
        try {
            shopify_webhook_after_response($this->pdo, 'orders/updated', $this->domain);
        } finally {
            $other->prepare('SELECT RELEASE_LOCK(?)')->execute([shopify_drain_lock_name($this->shopId)]);
        }

        $this->assertCount(1, $this->queueRows());
        $this->assertNull($this->queueRows()[0]['claim_token']);
    }

    public function testAfterResponseReadsOnlyAFewOrders(): void
    {
        for ($i = 1; $i <= SHOPIFY_WEBHOOK_DRAIN_MAX + 3; $i++) {
            shopify_queue_order($this->pdo, $this->shopId, 'gid://shopify/Order/' . (6000 + $i));
        }
        $reads = 0;
        shopify_http_fake(function () use (&$reads): array {
            $reads++;
            return self::reply(['data' => ['order' => self::fixture('order_ontario.json')]]);
        });

        shopify_webhook_after_response($this->pdo, 'orders/updated', $this->domain);

        $this->assertSame(SHOPIFY_WEBHOOK_DRAIN_MAX, $reads);
        $this->assertCount(3, $this->queueRows(), 'the cron reads the rest');
    }
}
