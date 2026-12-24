<?php
declare(strict_types=1);

namespace Tests\Integration\Shopify;

use InvalidArgumentException;
use PHPUnit\Framework\AssertionFailedError;
use Tests\Helpers\DatabaseTestCase;

require_once PROJECT_ROOT . '/shopify/lib/backfill.php';
require_once PROJECT_ROOT . '/shopify/lib/webhooks.php';

final class BackfillTest extends DatabaseTestCase
{
    private const OPERATION = 'gid://shopify/BulkOperation/720918';
    private const RESULT_URL = 'https://storage.googleapis.com/shopify-tiers-assets-prod-us-east1/bulk-result.jsonl';

    private int $shopId;
    private string $domain;
    private ?string $savedEnv;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedEnv = $_ENV['APP_ENV'] ?? null;
        $this->seedShop();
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

    private function seedShop(): void
    {
        $this->domain = 'a4-backfill-' . bin2hex(random_bytes(4)) . '.myshopify.com';
        $this->shopId = (int) shopify_shop_upsert($this->pdo, $this->domain)['id'];
        $this->pdo->prepare(
            "UPDATE shopify_shops
             SET access_token_enc = ?, access_expires_at = DATE_ADD(NOW(), INTERVAL 30 MINUTE), iana_timezone = 'America/Toronto', currency = 'CAD',
                 scopes = 'read_orders,read_all_orders'
             WHERE id = ? AND environment = ?"
        )->execute([portal_encrypt('shpat_live'), $this->shopId, current_environment()]);
    }

    private static function reply(array $json): array
    {
        return ['status' => 200, 'headers' => [], 'body' => json_encode($json)];
    }

    private static function noCalls(): callable
    {
        return static function (string $method, string $url): array {
            throw new AssertionFailedError("Unexpected HTTP call: $method $url");
        };
    }

    private function shopRow(): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM shopify_shops WHERE id = ? AND environment = ?');
        $stmt->execute([$this->shopId, current_environment()]);
        return $stmt->fetch();
    }

    private function setBackfill(?string $operationId, ?string $status, ?string $indexedFrom = null, ?string $bulkFrom = null, int $failures = 0, int $ageDays = 0): void
    {
        $this->pdo->prepare(
            'UPDATE shopify_shops
             SET bulk_operation_id = ?, bulk_status = ?, indexed_from = ?, bulk_from = ?, bulk_failures = ?, bulk_started_at = DATE_SUB(NOW(), INTERVAL ? DAY)
             WHERE id = ? AND environment = ?'
        )->execute([$operationId, $status, $indexedFrom, $bulkFrom, $failures, $ageDays, $this->shopId, current_environment()]);
    }

    private function orderCounts(): array
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) AS orders, COALESCE(SUM(counts), 0) AS counting FROM shopify_orders WHERE shop_id = ? AND environment = ?');
        $stmt->execute([$this->shopId, current_environment()]);
        $row = $stmt->fetch();
        return [(int) $row['orders'], (int) $row['counting']];
    }

    private function finishFake(string $status, ?string $url, int &$downloads, int $downloadStatus = 200): callable
    {
        return function (string $method, string $url_, array $headers, ?string $body) use ($status, $url, &$downloads, $downloadStatus): array {
            if ($url_ === self::RESULT_URL) {
                $this->assertSame('GET', $method);
                $downloads++;
                $file = $downloadStatus === 200 ? (string) file_get_contents(PROJECT_ROOT . '/tests/Fixtures/Shopify/backfill.jsonl') : 'Expired';
                return ['status' => $downloadStatus, 'headers' => [], 'body' => $file];
            }
            $sent = json_decode((string) $body, true);
            $this->assertStringContainsString('bulkOperation(id: $id)', $sent['query']);
            $this->assertSame(['id' => self::OPERATION], $sent['variables']);
            return self::reply(['data' => ['bulkOperation' => [
                'id' => self::OPERATION, 'status' => $status, 'errorCode' => null, 'objectCount' => '3', 'url' => $url,
            ]]]);
        };
    }

    public function testIngestStoresEveryLine(): void
    {
        $_ENV['APP_ENV'] = 'production';
        $this->seedShop();

        $stored = shopify_backfill_ingest($this->pdo, $this->shopId, PROJECT_ROOT . '/tests/Fixtures/Shopify/backfill.jsonl');

        $this->assertSame(3, $stored);
        $this->assertSame([3, 2], $this->orderCounts());
        // The bulk read has no tax detail per refund, so the refund's tax waits for the order's own read.
        $refund = $this->pdo->prepare('SELECT tax FROM shopify_refunds WHERE shop_id = ? AND environment = ?');
        $refund->execute([$this->shopId, 'production']);
        $this->assertSame([null], $refund->fetchAll(\PDO::FETCH_COLUMN));
        $queue = $this->pdo->prepare('SELECT gid, from_backfill FROM shopify_refresh_queue WHERE shop_id = ? AND environment = ?');
        $queue->execute([$this->shopId, 'production']);
        $this->assertSame([['gid' => 'gid://shopify/Order/6003', 'from_backfill' => 1]], array_map(
            fn (array $r): array => ['gid' => $r['gid'], 'from_backfill' => (int) $r['from_backfill']],
            $queue->fetchAll()
        ));
    }

    public function testIngestLeavesGiftCardLinesOutOfTheSale(): void
    {
        $order = json_decode((string) file_get_contents(PROJECT_ROOT . '/tests/Fixtures/Shopify/order_ontario.json'), true);
        $order['subtotalPriceSet'] = ['shopMoney' => ['amount' => '150.0', 'currencyCode' => 'CAD']];
        $order['totalPriceSet'] = ['shopMoney' => ['amount' => '174.3', 'currencyCode' => 'CAD']];
        $card = json_decode((string) file_get_contents(PROJECT_ROOT . '/tests/Fixtures/Shopify/order_ontario.json'), true);
        $card['id'] = 'gid://shopify/Order/5002';
        $card['name'] = '#1002';
        $card['subtotalPriceSet'] = ['shopMoney' => ['amount' => '50.0', 'currencyCode' => 'CAD']];
        $card['totalShippingPriceSet'] = ['shopMoney' => ['amount' => '0.0', 'currencyCode' => 'CAD']];
        $card['totalTaxSet'] = ['shopMoney' => ['amount' => '0.0', 'currencyCode' => 'CAD']];
        $card['totalPriceSet'] = ['shopMoney' => ['amount' => '50.0', 'currencyCode' => 'CAD']];
        $card['taxLines'] = [];
        $line = static fn (string $id, string $parent, bool $giftCard, string $amount): array => [
            'id' => 'gid://shopify/LineItem/' . $id, 'isGiftCard' => $giftCard,
            'originalTotalSet' => ['shopMoney' => ['amount' => $amount]], 'discountAllocations' => [], '__parentId' => $parent,
        ];
        $rows = [
            $order,
            $line('1', 'gid://shopify/Order/5001', false, '100.0'),
            $line('2', 'gid://shopify/Order/5001', true, '50.0'),
            $card,
            $line('3', 'gid://shopify/Order/5002', true, '50.0'),
            // A line apart from its order sends that order to be read again on its own.
            $line('4', 'gid://shopify/Order/5001', false, '10.0'),
        ];
        $path = (string) tempnam(sys_get_temp_dir(), 'a4-test-');
        file_put_contents($path, implode("\n", array_map('json_encode', $rows)) . "\n");

        try {
            $this->assertSame(2, shopify_backfill_ingest($this->pdo, $this->shopId, $path));
        } finally {
            unlink($path);
        }

        $stmt = $this->pdo->prepare('SELECT order_gid, subtotal, total, counts FROM shopify_orders WHERE shop_id = ? AND environment = ? ORDER BY order_gid');
        $stmt->execute([$this->shopId, current_environment()]);
        $this->assertSame([
            ['order_gid' => 'gid://shopify/Order/5001', 'subtotal' => 10000, 'total' => 12430, 'counts' => 1],
            ['order_gid' => 'gid://shopify/Order/5002', 'subtotal' => 0, 'total' => 0, 'counts' => 0],
        ], array_map(fn (array $r): array => [
            'order_gid' => $r['order_gid'], 'subtotal' => (int) $r['subtotal'], 'total' => (int) $r['total'], 'counts' => (int) $r['counts'],
        ], $stmt->fetchAll()));
        $queue = $this->pdo->prepare('SELECT gid FROM shopify_refresh_queue WHERE shop_id = ? AND environment = ?');
        $queue->execute([$this->shopId, current_environment()]);
        $this->assertSame(['gid://shopify/Order/5001'], $queue->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function testRefreshFillsInTheRefundTax(): void
    {
        shopify_backfill_ingest($this->pdo, $this->shopId, PROJECT_ROOT . '/tests/Fixtures/Shopify/backfill.jsonl');
        $lines = file(PROJECT_ROOT . '/tests/Fixtures/Shopify/backfill.jsonl', FILE_IGNORE_NEW_LINES);
        $order = json_decode($lines[2], true);
        $order['refunds'][0]['refundLineItems'] = ['nodes' => [['totalTaxSet' => ['shopMoney' => ['amount' => '5.2']]]]];
        $order['refunds'][0]['refundShippingLines'] = ['nodes' => [['taxAmountSet' => ['shopMoney' => ['amount' => '1.3']]]]];
        $order['refunds'][0]['orderAdjustments'] = ['nodes' => [['taxAmountSet' => ['shopMoney' => ['amount' => '-0.5']]]]];
        shopify_http_fake(fn (): array => self::reply(['data' => ['order' => $order]]));

        $this->assertSame(1, shopify_queue_drain($this->pdo, $this->shopId));

        $refund = $this->pdo->prepare('SELECT tax FROM shopify_refunds WHERE shop_id = ? AND environment = ?');
        $refund->execute([$this->shopId, current_environment()]);
        $this->assertSame([600], array_map('intval', $refund->fetchAll(\PDO::FETCH_COLUMN)));
    }

    public function testIngestQueuesAnOrderWithSeveralRefunds(): void
    {
        $order = json_decode((string) file_get_contents(PROJECT_ROOT . '/tests/Fixtures/Shopify/order_ontario.json'), true);
        $order['currentTotalTaxSet'] = ['shopMoney' => ['amount' => '7.8', 'currencyCode' => 'CAD']];
        $order['refunds'] = [
            ['id' => 'gid://shopify/Refund/7101', 'processedAt' => '2026-12-11T15:00:00Z', 'totalRefundedSet' => ['shopMoney' => ['amount' => '20']]],
            ['id' => 'gid://shopify/Refund/7102', 'processedAt' => '2026-12-12T15:00:00Z', 'totalRefundedSet' => ['shopMoney' => ['amount' => '36.5']]],
        ];
        $path = (string) tempnam(sys_get_temp_dir(), 'a4-test-');
        file_put_contents($path, json_encode($order) . "\n");

        try {
            $this->assertSame(1, shopify_backfill_ingest($this->pdo, $this->shopId, $path));
        } finally {
            unlink($path);
        }

        $queue = $this->pdo->prepare('SELECT gid, from_backfill FROM shopify_refresh_queue WHERE shop_id = ? AND environment = ?');
        $queue->execute([$this->shopId, current_environment()]);
        $this->assertSame([['gid' => 'gid://shopify/Order/5001', 'from_backfill' => 1]], array_map(
            fn (array $r): array => ['gid' => $r['gid'], 'from_backfill' => (int) $r['from_backfill']],
            $queue->fetchAll()
        ));
        $refunds = $this->pdo->prepare('SELECT tax FROM shopify_refunds WHERE shop_id = ? AND environment = ?');
        $refunds->execute([$this->shopId, current_environment()]);
        $this->assertSame([null, null], $refunds->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function testStartSendsProcessedAtFilter(): void
    {
        shopify_http_fake(function (string $method, string $url, array $headers, ?string $body): array {
            $sent = json_decode((string) $body, true);
            $this->assertStringContainsString('bulkOperationRunQuery', $sent['query']);
            $this->assertStringContainsString('processed_at:>=2026-01-01', $sent['variables']['query']);
            $this->assertStringContainsString('displayFinancialStatus', $sent['variables']['query']);
            $this->assertStringNotContainsString('refundLineItems', $sent['variables']['query']);
            $this->assertStringContainsString('lineItems { edges { node { id isGiftCard', $sent['variables']['query']);
            return self::reply(['data' => ['bulkOperationRunQuery' => [
                'bulkOperation' => ['id' => self::OPERATION, 'status' => 'CREATED'],
                'userErrors' => [],
            ]]]);
        });

        shopify_backfill_start($this->pdo, $this->shopId, '2026-01-01');

        $shop = $this->shopRow();
        $this->assertSame(self::OPERATION, $shop['bulk_operation_id']);
        $this->assertSame('running', $shop['bulk_status']);
        $this->assertSame('2026-01-01', $shop['bulk_from']);
        $this->assertNotNull($shop['bulk_started_at']);
        $this->assertSame(0, (int) $shop['bulk_failures']);
        // The index covers the earlier days only once the backfill is done.
        $this->assertNull($shop['indexed_from']);
    }

    public function testDoneMovesIndexedFromBack(): void
    {
        $this->setBackfill(self::OPERATION, 'running', '2026-03-01', '2026-01-01');
        $downloads = 0;
        shopify_http_fake($this->finishFake('COMPLETED', null, $downloads));

        $this->assertSame('done', shopify_backfill_finish($this->pdo, $this->shopId));

        $this->assertSame('2026-01-01', $this->shopRow()['indexed_from']);
    }

    public function testDoneKeepsAnEarlierIndexedFrom(): void
    {
        $this->setBackfill(self::OPERATION, 'running', '2025-06-01', '2026-01-01');
        $downloads = 0;
        shopify_http_fake($this->finishFake('COMPLETED', null, $downloads));

        shopify_backfill_finish($this->pdo, $this->shopId);

        $this->assertSame('2025-06-01', $this->shopRow()['indexed_from']);
    }

    public function testDownloadFailuresRetryThenGiveUp(): void
    {
        $this->setBackfill(self::OPERATION, 'running', '2026-03-01', '2026-01-01');
        $downloads = 0;
        shopify_http_fake($this->finishFake('COMPLETED', self::RESULT_URL, $downloads, 403));

        for ($i = 1; $i <= 4; $i++) {
            $this->assertSame('retry', shopify_backfill_finish($this->pdo, $this->shopId));
            $this->assertSame('running', $this->shopRow()['bulk_status']);
            $this->assertSame($i, (int) $this->shopRow()['bulk_failures']);
        }
        $this->assertSame('failed', shopify_backfill_finish($this->pdo, $this->shopId));

        $shop = $this->shopRow();
        $this->assertSame('failed', $shop['bulk_status']);
        $this->assertSame('2026-03-01', $shop['indexed_from']);
        $this->assertSame(5, $downloads);
    }

    public function testOldBackfillGivesUpOnItsFirstFailure(): void
    {
        $this->setBackfill(self::OPERATION, 'running', null, '2026-01-01', 0, 7);
        $downloads = 0;
        shopify_http_fake($this->finishFake('COMPLETED', self::RESULT_URL, $downloads, 403));

        $this->assertSame('failed', shopify_backfill_finish($this->pdo, $this->shopId));
        $this->assertSame('failed', $this->shopRow()['bulk_status']);
    }

    public function testGivenUpBackfillCanStartAgain(): void
    {
        $this->setBackfill('gid://shopify/BulkOperation/1', 'failed', null, '2026-01-01', 5);
        shopify_http_fake(fn (): array => self::reply(['data' => ['bulkOperationRunQuery' => [
            'bulkOperation' => ['id' => self::OPERATION, 'status' => 'CREATED'],
            'userErrors' => [],
        ]]]));

        shopify_backfill_start($this->pdo, $this->shopId, '2026-01-01');

        $shop = $this->shopRow();
        $this->assertSame('running', $shop['bulk_status']);
        $this->assertSame(0, (int) $shop['bulk_failures']);
    }

    public function testStartWhileRunningDoesNothing(): void
    {
        $this->setBackfill('gid://shopify/BulkOperation/1', 'running', '2026-03-01', '2026-02-01');
        shopify_http_fake(self::noCalls());

        shopify_backfill_start($this->pdo, $this->shopId, '2026-01-01');

        $shop = $this->shopRow();
        $this->assertSame('gid://shopify/BulkOperation/1', $shop['bulk_operation_id']);
        $this->assertSame('2026-02-01', $shop['bulk_from']);
        $this->assertSame('2026-03-01', $shop['indexed_from']);
    }

    public function testStartRefusesAMalformedDate(): void
    {
        shopify_http_fake(self::noCalls());
        $this->expectException(InvalidArgumentException::class);

        shopify_backfill_start($this->pdo, $this->shopId, '2026-01-01" OR "x');
    }

    public function testStartUserErrorLeavesNoRunningBackfill(): void
    {
        shopify_http_fake(fn (): array => self::reply(['data' => ['bulkOperationRunQuery' => [
            'bulkOperation' => null,
            'userErrors' => [['field' => null, 'message' => 'A bulk query operation for this app and shop is already in progress']],
        ]]]));

        try {
            shopify_backfill_start($this->pdo, $this->shopId, '2026-01-01');
            $this->fail('Expected ShopifyApiError');
        } catch (\ShopifyApiError) {
        }

        $this->assertNull($this->shopRow()['bulk_status']);
    }

    public function testFinishWebhookIngests(): void
    {
        $this->setBackfill(self::OPERATION, 'running', '2026-03-01', '2026-01-01');
        $downloads = 0;
        shopify_http_fake($this->finishFake('COMPLETED', self::RESULT_URL, $downloads));
        $payload = ['admin_graphql_api_id' => self::OPERATION, 'status' => 'completed', 'type' => 'query', 'error_code' => null];

        $this->assertTrue(shopify_webhook_process($this->pdo, 'bulk_operations/finish', $this->domain, 'a4-' . bin2hex(random_bytes(8)), $payload));
        shopify_webhook_after_response($this->pdo, 'bulk_operations/finish', $this->domain);

        $this->assertSame(1, $downloads);
        $this->assertSame(3, $this->orderCounts()[0]);
        $this->assertSame('done', $this->shopRow()['bulk_status']);
        $this->assertSame('2026-01-01', $this->shopRow()['indexed_from']);

        // A second delivery under a new id finds the backfill done and reads nothing.
        shopify_http_fake(self::noCalls());
        shopify_webhook_dispatch($this->pdo, 'bulk_operations/finish', $this->domain, $payload);
        $this->assertSame('idle', shopify_backfill_finish($this->pdo, $this->shopId));
        $this->assertSame(3, $this->orderCounts()[0]);
    }

    public function testFinishWhileStillRunningWaits(): void
    {
        $this->setBackfill(self::OPERATION, 'running');
        $downloads = 0;
        shopify_http_fake($this->finishFake('RUNNING', null, $downloads));

        $this->assertSame('running', shopify_backfill_finish($this->pdo, $this->shopId));

        $this->assertSame('running', $this->shopRow()['bulk_status']);
        $this->assertSame(0, $downloads);
    }

    public function testFinishFailedOperationIsMarkedFailed(): void
    {
        $this->setBackfill(self::OPERATION, 'running', '2026-03-01', '2026-01-01');
        $downloads = 0;
        shopify_http_fake($this->finishFake('FAILED', null, $downloads));

        $this->assertSame('failed', shopify_backfill_finish($this->pdo, $this->shopId));

        $this->assertSame('failed', $this->shopRow()['bulk_status']);
        $this->assertSame('2026-03-01', $this->shopRow()['indexed_from']);
        $this->assertSame(0, $downloads);
    }

    public function testFinishWithNoOrdersIsDone(): void
    {
        $this->setBackfill(self::OPERATION, 'running');
        $downloads = 0;
        shopify_http_fake($this->finishFake('COMPLETED', null, $downloads));

        shopify_backfill_finish($this->pdo, $this->shopId);

        $this->assertSame('done', $this->shopRow()['bulk_status']);
        $this->assertSame([0, 0], $this->orderCounts());
    }

    /**
     * A fake Shopify that starts every backfill it is asked for and reports each one finished with no orders.
     */
    private function bulkFake(array &$started, bool $refuse = false): callable
    {
        return static function (string $method, string $url, array $headers, ?string $body) use (&$started, $refuse): array {
            $sent = json_decode((string) $body, true);
            if (str_contains((string) $sent['query'], 'bulkOperationRunQuery')) {
                $started[] = (string) $sent['variables']['query'];
                $errors = $refuse ? [['field' => null, 'message' => 'A bulk query operation for this app and shop is already in progress']] : [];
                return self::reply(['data' => ['bulkOperationRunQuery' => [
                    'bulkOperation' => $refuse ? null : ['id' => self::OPERATION, 'status' => 'CREATED'], 'userErrors' => $errors,
                ]]]);
            }
            return self::reply(['data' => ['bulkOperation' => [
                'id' => self::OPERATION, 'status' => 'COMPLETED', 'errorCode' => null, 'objectCount' => '0', 'url' => null,
            ]]]);
        };
    }

    public function testNoFullHistoryFinishInAZoneBehindTheDatabaseIsCovered(): void
    {
        $zone = 'Pacific/Pago_Pago';
        $this->pdo->prepare("UPDATE shopify_shops SET scopes = 'read_orders', iana_timezone = ? WHERE id = ? AND environment = ?")
            ->execute([$zone, $this->shopId, current_environment()]);
        // 1 a.m. on the database's date is still the day before in a zone eleven hours behind UTC.
        $databaseDay = (string) $this->pdo->query('SELECT CURDATE()')->fetchColumn();
        $now = new \DateTimeImmutable('@' . (int) $this->pdo->query("SELECT UNIX_TIMESTAMP(CONCAT(CURDATE(), ' 01:00:00'))")->fetchColumn());
        $shopDay = $now->setTimezone(new \DateTimeZone($zone))->format('Y-m-d');
        $this->assertLessThan($databaseDay, $shopDay);
        $readable = (new \DateTimeImmutable($shopDay))->modify('-' . SHOPIFY_READABLE_INDEX_DAYS . ' days')->format('Y-m-d');
        $started = [];
        shopify_http_fake($this->bulkFake($started));

        $this->assertSame('started', shopify_backfill_catch_up($this->pdo, $this->shopRow(), $now));
        $this->pdo->prepare("UPDATE shopify_shops SET bulk_started_at = CONCAT(CURDATE(), ' 01:00:00') WHERE id = ? AND environment = ?")
            ->execute([$this->shopId, current_environment()]);
        $this->assertSame('done', shopify_backfill_finish($this->pdo, $this->shopId));

        $this->assertSame(max($readable, substr($shopDay, 0, 4) . '-01-01'), $this->shopRow()['indexed_from']);
        $this->assertSame('covered', shopify_backfill_catch_up($this->pdo, $this->shopRow(), $now));
        $this->assertCount(1, $started);
    }

    public function testFailedBackfillIsStartedAgainAtMostThreeTimes(): void
    {
        $now = new \DateTimeImmutable('now');
        $target = shopify_backfill_target($this->shopRow(), $now);
        $this->setBackfill(self::OPERATION, 'failed', null, $target, 0, 1);
        $started = [];
        shopify_http_fake($this->bulkFake($started));

        for ($retry = 1; $retry <= SHOPIFY_BACKFILL_MAX_RETRIES; $retry++) {
            $this->assertSame('started', shopify_backfill_catch_up($this->pdo, $this->shopRow(), $now));
            $this->assertSame($retry, (int) $this->shopRow()['bulk_retries']);
            $this->setBackfill(self::OPERATION, 'failed', null, $target, 0, 1);
        }
        $this->assertSame('failed', shopify_backfill_catch_up($this->pdo, $this->shopRow(), $now));
        $this->assertCount(SHOPIFY_BACKFILL_MAX_RETRIES, $started);

        // An earlier date is a new read, so it gets its own tries.
        $earlier = (new \DateTimeImmutable($target))->modify('-1 year')->format('Y-m-d');
        $this->pdo->prepare('UPDATE shopify_shops SET import_from = ? WHERE id = ? AND environment = ?')
            ->execute([$earlier, $this->shopId, current_environment()]);
        $this->assertSame('started', shopify_backfill_catch_up($this->pdo, $this->shopRow(), $now));
        $this->assertSame(0, (int) $this->shopRow()['bulk_retries']);
    }

    public function testRefusedStartRestsBeforeTryingAgain(): void
    {
        $now = new \DateTimeImmutable('now');
        $started = [];
        shopify_http_fake($this->bulkFake($started, true));

        $this->assertSame('waiting', shopify_backfill_catch_up($this->pdo, $this->shopRow(), $now));
        $this->assertSame('failed', $this->shopRow()['bulk_status']);
        $this->assertSame('waiting', shopify_backfill_catch_up($this->pdo, $this->shopRow(), $now));

        $this->assertCount(1, $started);
    }

    public function testStartThatFailsForAShortReasonIsNotCounted(): void
    {
        $now = new \DateTimeImmutable('now');
        $target = shopify_backfill_target($this->shopRow(), $now);
        $this->setBackfill(self::OPERATION, 'failed', null, $target, 0, 1);
        $this->pdo->prepare('UPDATE shopify_shops SET bulk_retries = 1 WHERE id = ? AND environment = ?')->execute([$this->shopId, current_environment()]);
        $before = $this->shopRow();
        $calls = 0;
        shopify_http_fake(function () use (&$calls): array {
            $calls++;
            return ['status' => 503, 'headers' => [], 'body' => 'Service Unavailable'];
        });

        $this->assertSame('waiting', shopify_backfill_catch_up($this->pdo, $this->shopRow(), $now));
        $this->assertSame('waiting', shopify_backfill_catch_up($this->pdo, $this->shopRow(), $now));

        $after = $this->shopRow();
        $this->assertSame(2, $calls, 'the next run asks Shopify again');
        $this->assertSame(1, (int) $after['bulk_retries']);
        $this->assertSame('failed', $after['bulk_status']);
        $this->assertSame($before['bulk_started_at'], $after['bulk_started_at']);
    }

    public function testRefusedStartCountsTowardTheCap(): void
    {
        $now = new \DateTimeImmutable('now');
        $target = shopify_backfill_target($this->shopRow(), $now);
        $this->setBackfill(self::OPERATION, 'failed', null, $target, 0, 1);
        $started = [];
        shopify_http_fake($this->bulkFake($started, true));

        $this->assertSame('waiting', shopify_backfill_catch_up($this->pdo, $this->shopRow(), $now));

        $this->assertSame(1, (int) $this->shopRow()['bulk_retries']);
    }

    public function testStartRefusedWithAClientErrorStatusCounts(): void
    {
        $now = new \DateTimeImmutable('now');
        $target = shopify_backfill_target($this->shopRow(), $now);
        foreach ([402, 403, 404, 423] as $status) {
            $this->setBackfill(self::OPERATION, 'failed', null, $target, 0, 1);
            $this->pdo->prepare('UPDATE shopify_shops SET bulk_retries = 1 WHERE id = ? AND environment = ?')->execute([$this->shopId, current_environment()]);
            shopify_http_fake(static fn (): array => ['status' => $status, 'headers' => [], 'body' => 'Forbidden']);

            $this->assertSame('waiting', shopify_backfill_catch_up($this->pdo, $this->shopRow(), $now));
            $this->assertSame(2, (int) $this->shopRow()['bulk_retries'], "HTTP $status counts");
        }
    }

    /** @return list<array> The fixture's orders as a page read returns them. */
    private static function pagedOrders(): array
    {
        $orders = [];
        foreach (file(PROJECT_ROOT . '/tests/Fixtures/Shopify/backfill.jsonl', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $object = json_decode($line, true);
            if (is_array($object) && !isset($object['__parentId'])) {
                $object['lineItems'] = ['pageInfo' => ['hasNextPage' => false], 'nodes' => []];
                $orders[] = $object;
            }
        }
        return $orders;
    }

    /** Answers each page read from the fixture's orders, two to a page, recording the cursor each read sent. */
    private function pagesFake(array &$afters): callable
    {
        $orders = self::pagedOrders();
        return function (string $method, string $url, array $headers, ?string $body) use ($orders, &$afters): array {
            $sent = json_decode((string) $body, true);
            $this->assertStringContainsString('orders(first: ' . SHOPIFY_PAGED_ORDERS, $sent['query']);
            $this->assertSame('processed_at:>=2026-01-01', $sent['variables']['search']);
            $after = $sent['variables']['after'] ?? null;
            $afters[] = $after;
            $start = $after === null ? 0 : (int) substr($after, 1);
            $nodes = array_slice($orders, $start, 2);
            $next = $start + 2;
            return self::reply(['data' => ['orders' => [
                'pageInfo' => ['hasNextPage' => $next < count($orders), 'endCursor' => 'c' . $next],
                'nodes' => $nodes,
            ]]]);
        };
    }

    public function testDeniedBulkReadIsReadPageByPage(): void
    {
        shopify_http_fake(fn (): array => self::reply([
            'errors' => [['message' => 'Access denied for bulkOperationRunQuery field.', 'extensions' => ['code' => 'ACCESS_DENIED']]],
            'data' => ['bulkOperationRunQuery' => null],
        ]));
        shopify_backfill_start($this->pdo, $this->shopId, '2026-01-01');

        $shop = $this->shopRow();
        $this->assertSame('paging', $shop['bulk_status']);
        $this->assertSame('2026-01-01', $shop['bulk_from']);
        $this->assertNull($shop['bulk_operation_id']);
        shopify_http_fake(self::noCalls());
        $this->assertSame('running', shopify_backfill_catch_up($this->pdo, $shop, new \DateTimeImmutable('2026-06-01')));

        $afters = [];
        shopify_http_fake($this->pagesFake($afters));
        $this->assertSame('done', shopify_backfill_page_through($this->pdo, $this->shopId, microtime(true) + 60));

        $shop = $this->shopRow();
        $this->assertSame('done', $shop['bulk_status']);
        $this->assertSame('2026-01-01', $shop['indexed_from']);
        $this->assertNull($shop['bulk_cursor']);
        $this->assertSame(count(self::pagedOrders()), $this->orderCounts()[0]);
        $this->assertSame(null, $afters[0]);
        $this->assertSame('c2', $afters[1]);
    }

    public function testPagedReadCarriesOnWhereItStopped(): void
    {
        $this->setBackfill(null, 'paging', null, '2026-01-01');
        $afters = [];
        shopify_http_fake($this->pagesFake($afters));

        $this->assertSame('running', shopify_backfill_page_through($this->pdo, $this->shopId, 0.0));
        $this->assertSame('c2', $this->shopRow()['bulk_cursor']);
        $this->assertNull($this->shopRow()['indexed_from']);

        $this->assertSame('done', shopify_backfill_page_through($this->pdo, $this->shopId, microtime(true) + 60));
        $this->assertSame([null, 'c2'], array_slice($afters, 0, 2));
        $this->assertSame('2026-01-01', $this->shopRow()['indexed_from']);
    }

    public function testDeniedBulkOperationTurnsToPaging(): void
    {
        $this->setBackfill(self::OPERATION, 'running', null, '2026-01-01');
        shopify_http_fake(fn (): array => self::reply(['data' => ['bulkOperation' => [
            'id' => self::OPERATION, 'status' => 'FAILED', 'errorCode' => 'ACCESS_DENIED', 'objectCount' => '0', 'url' => null,
        ]]]));

        $this->assertSame('running', shopify_backfill_finish($this->pdo, $this->shopId));
        $shop = $this->shopRow();
        $this->assertSame('paging', $shop['bulk_status']);
        $this->assertNull($shop['bulk_operation_id']);
    }

    public function testRefusedPagesGiveThePagedReadUp(): void
    {
        $this->setBackfill(null, 'paging', null, '2026-01-01');
        shopify_http_fake(fn (): array => self::reply([
            'errors' => [['message' => 'Access denied for orders field.', 'extensions' => ['code' => 'ACCESS_DENIED']]],
        ]));

        for ($i = 1; $i < SHOPIFY_BACKFILL_MAX_FAILURES; $i++) {
            $this->assertSame('retry', shopify_backfill_page_through($this->pdo, $this->shopId, microtime(true) + 60));
        }
        $this->assertSame('failed', shopify_backfill_page_through($this->pdo, $this->shopId, microtime(true) + 60));
        $this->assertSame('failed', $this->shopRow()['bulk_status']);
    }
}
