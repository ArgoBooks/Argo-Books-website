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
             SET access_token_enc = ?, access_expires_at = DATE_ADD(NOW(), INTERVAL 30 MINUTE), iana_timezone = 'America/Toronto', currency = 'CAD'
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

    private function setBackfill(?string $operationId, ?string $status, ?string $indexedFrom = null): void
    {
        $this->pdo->prepare('UPDATE shopify_shops SET bulk_operation_id = ?, bulk_status = ?, indexed_from = ? WHERE id = ? AND environment = ?')
            ->execute([$operationId, $status, $indexedFrom, $this->shopId, current_environment()]);
    }

    private function orderCounts(): array
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) AS orders, COALESCE(SUM(counts), 0) AS counting FROM shopify_orders WHERE shop_id = ? AND environment = ?');
        $stmt->execute([$this->shopId, current_environment()]);
        $row = $stmt->fetch();
        return [(int) $row['orders'], (int) $row['counting']];
    }

    private function finishFake(string $status, ?string $url, int &$downloads): callable
    {
        return function (string $method, string $url_, array $headers, ?string $body) use ($status, $url, &$downloads): array {
            if ($url_ === self::RESULT_URL) {
                $this->assertSame('GET', $method);
                $downloads++;
                return ['status' => 200, 'headers' => [], 'body' => (string) file_get_contents(PROJECT_ROOT . '/tests/Fixtures/Shopify/backfill.jsonl')];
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
        // The bulk read leaves out each refund's tax, so an order with refunds is read again on its own.
        $queue = $this->pdo->prepare('SELECT gid FROM shopify_refresh_queue WHERE shop_id = ? AND environment = ?');
        $queue->execute([$this->shopId, 'production']);
        $this->assertSame(['gid://shopify/Order/6003'], $queue->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function testStartSendsProcessedAtFilter(): void
    {
        shopify_http_fake(function (string $method, string $url, array $headers, ?string $body): array {
            $sent = json_decode((string) $body, true);
            $this->assertStringContainsString('bulkOperationRunQuery', $sent['query']);
            $this->assertStringContainsString('processed_at:>=2026-01-01', $sent['variables']['query']);
            $this->assertStringContainsString('displayFinancialStatus', $sent['variables']['query']);
            $this->assertStringNotContainsString('refundLineItems', $sent['variables']['query']);
            return self::reply(['data' => ['bulkOperationRunQuery' => [
                'bulkOperation' => ['id' => self::OPERATION, 'status' => 'CREATED'],
                'userErrors' => [],
            ]]]);
        });

        shopify_backfill_start($this->pdo, $this->shopId, '2026-01-01');

        $shop = $this->shopRow();
        $this->assertSame(self::OPERATION, $shop['bulk_operation_id']);
        $this->assertSame('running', $shop['bulk_status']);
        $this->assertSame('2026-01-01', $shop['indexed_from']);
    }

    public function testStartKeepsAnEarlierIndexedFrom(): void
    {
        $this->setBackfill(null, 'done', '2025-06-01');
        shopify_http_fake(fn (): array => self::reply(['data' => ['bulkOperationRunQuery' => [
            'bulkOperation' => ['id' => self::OPERATION, 'status' => 'CREATED'],
            'userErrors' => [],
        ]]]));

        shopify_backfill_start($this->pdo, $this->shopId, '2026-01-01');

        $this->assertSame('2025-06-01', $this->shopRow()['indexed_from']);
    }

    public function testStartWhileRunningDoesNothing(): void
    {
        $this->setBackfill('gid://shopify/BulkOperation/1', 'running', '2026-03-01');
        shopify_http_fake(self::noCalls());

        shopify_backfill_start($this->pdo, $this->shopId, '2026-01-01');

        $shop = $this->shopRow();
        $this->assertSame('gid://shopify/BulkOperation/1', $shop['bulk_operation_id']);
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
        $this->setBackfill(self::OPERATION, 'running', '2026-01-01');
        $downloads = 0;
        shopify_http_fake($this->finishFake('COMPLETED', self::RESULT_URL, $downloads));
        $payload = ['admin_graphql_api_id' => self::OPERATION, 'status' => 'completed', 'type' => 'query', 'error_code' => null];

        $this->assertTrue(shopify_webhook_process($this->pdo, 'bulk_operations/finish', $this->domain, 'a4-' . bin2hex(random_bytes(8)), $payload));
        shopify_webhook_after_response($this->pdo, 'bulk_operations/finish', $this->domain);

        $this->assertSame(1, $downloads);
        $this->assertSame(3, $this->orderCounts()[0]);
        $this->assertSame('done', $this->shopRow()['bulk_status']);

        // A second delivery under a new id finds the backfill done and reads nothing.
        shopify_http_fake(self::noCalls());
        shopify_webhook_dispatch($this->pdo, 'bulk_operations/finish', $this->domain, $payload);
        shopify_backfill_finish($this->pdo, $this->shopId);
        $this->assertSame(3, $this->orderCounts()[0]);
    }

    public function testFinishWhileStillRunningWaits(): void
    {
        $this->setBackfill(self::OPERATION, 'running');
        $downloads = 0;
        shopify_http_fake($this->finishFake('RUNNING', null, $downloads));

        shopify_backfill_finish($this->pdo, $this->shopId);

        $this->assertSame('running', $this->shopRow()['bulk_status']);
        $this->assertSame(0, $downloads);
    }

    public function testFinishFailedOperationIsMarkedFailed(): void
    {
        $this->setBackfill(self::OPERATION, 'running');
        $downloads = 0;
        shopify_http_fake($this->finishFake('FAILED', null, $downloads));

        shopify_backfill_finish($this->pdo, $this->shopId);

        $this->assertSame('failed', $this->shopRow()['bulk_status']);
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
}
