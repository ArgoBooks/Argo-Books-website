<?php
declare(strict_types=1);

namespace Tests\Integration\Shopify;

use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\TestCase;

/**
 * What the paired desktop is offered, claims, releases and reports back.
 */
final class DesktopApiTest extends TestCase
{
    use DesktopHarness;

    private int $nextOrder = 1;

    /** @var list<list<string>> The ids each nodes query asked for. */
    private array $nodeQueries = [];

    /** @var list<string> Orders the Shopify stand-in answers null for, as for an order it no longer lets the app read. */
    private array $gone = [];

    /**
     * Index one counting order processed at $iso (UTC) for the Toronto shop and return its gid.
     */
    private function order(string $iso, array $columns = []): string
    {
        $gid = 'gid://shopify/Order/' . (9000 + $this->nextOrder++);
        $row = array_merge([
            'environment' => current_environment(),
            'shop_id' => $this->shopId,
            'order_gid' => $gid,
            'name' => '#' . (1000 + $this->nextOrder),
            'processed_at' => shopify_utc_datetime($iso),
            'processed_on' => shopify_shop_date($iso, 'America/Toronto'),
            'financial_status' => 'PAID',
            'counts' => 1,
            'currency' => 'CAD',
            'total' => 1000,
            'shopify_updated_at' => shopify_utc_datetime($iso),
            'import_status' => 'pending',
        ], $columns);
        $this->pdo->prepare(
            'INSERT INTO shopify_orders (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')'
        )->execute(array_values($row));
        return $gid;
    }

    private function orderId(string $gid): int
    {
        $stmt = $this->pdo->prepare('SELECT id FROM shopify_orders WHERE shop_id = ? AND order_gid = ? AND environment = ?');
        $stmt->execute([$this->shopId, $gid, current_environment()]);
        return (int) $stmt->fetchColumn();
    }

    private function refund(string $orderGid, string $refundGid, ?int $tax, string $status = 'pending'): void
    {
        $this->pdo->prepare(
            "INSERT INTO shopify_refunds (environment, shop_id, refund_gid, order_id, created_on, amount, tax, currency, import_status)
             VALUES (?, ?, ?, ?, '2026-12-12', 500, ?, 'CAD', ?)"
        )->execute([current_environment(), $this->shopId, $refundGid, $this->orderId($orderGid), $tax, $status]);
    }

    private function payout(string $gid, string $status, string $issuedOn = '2026-12-15', int $matched = 0): void
    {
        $this->pdo->prepare(
            "INSERT INTO shopify_payouts (environment, shop_id, payout_gid, issued_at, issued_on, status, net, currency, order_count, matched_in_books)
             VALUES (?, ?, ?, ?, ?, ?, 12000, 'CAD', 3, ?)"
        )->execute([current_environment(), $this->shopId, $gid, $issuedOn . ' 12:00:00', $issuedOn, $status, $matched]);
    }

    private function importStatus(string $table, string $gidColumn, string $gid): array
    {
        $stmt = $this->pdo->prepare("SELECT import_status, import_batch_id FROM {$table} WHERE shop_id = ? AND {$gidColumn} = ? AND environment = ?");
        $stmt->execute([$this->shopId, $gid, current_environment()]);
        return $stmt->fetch();
    }

    private function batchCount(): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM shopify_import_batches WHERE shop_id = ? AND environment = ?');
        $stmt->execute([$this->shopId, current_environment()]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Answer every nodes query with a small order for each id asked for.
     */
    private function fakeShopify(): void
    {
        shopify_http_fake(function (string $method, string $url, array $headers, ?string $body): array {
            $this->assertSame('https://' . $this->domain . '/admin/api/' . SHOPIFY_API_VERSION . '/graphql.json', $url);
            $sent = json_decode((string) $body, true);
            if (!str_contains((string) $sent['query'], 'nodes(ids:')) {
                throw new AssertionFailedError('Unexpected query: ' . $sent['query']);
            }
            $ids = $sent['variables']['ids'];
            $this->nodeQueries[] = $ids;

            $nodes = [];
            foreach ($ids as $id) {
                $stmt = $this->pdo->prepare('SELECT name, processed_at FROM shopify_orders WHERE shop_id = ? AND order_gid = ? AND environment = ?');
                $stmt->execute([$this->shopId, $id, current_environment()]);
                $row = $stmt->fetch();
                $nodes[] = $row === false || in_array($id, $this->gone, true)
                    ? null
                    : self::gqlOrder($id, $row['name'], str_replace(' ', 'T', $row['processed_at']) . 'Z');
            }
            return ['status' => 200, 'headers' => [], 'body' => json_encode(['data' => ['nodes' => $nodes]])];
        });
    }

    private static function gqlOrder(string $id, string $name, string $processedAt): array
    {
        $money = static fn (string $amount): array => ['shopMoney' => ['amount' => $amount, 'currencyCode' => 'CAD']];
        return [
            'id' => $id,
            'name' => $name,
            'processedAt' => $processedAt,
            'currencyCode' => 'CAD',
            'taxesIncluded' => false,
            'subtotalPriceSet' => $money('10.0'),
            'totalDiscountsSet' => $money('0.0'),
            'totalShippingPriceSet' => $money('0.0'),
            'totalTaxSet' => $money('1.3'),
            'totalPriceSet' => $money('11.3'),
            'shippingAddress' => ['name' => 'Jane Doe', 'countryCodeV2' => 'CA', 'provinceCode' => 'ON'],
            'billingAddress' => null,
            'lineItems' => ['pageInfo' => ['hasNextPage' => false, 'endCursor' => null], 'nodes' => [[
                'title' => 'Mug', 'sku' => 'MUG', 'quantity' => 1, 'originalUnitPriceSet' => $money('10.0'), 'discountAllocations' => [],
                'taxLines' => [['title' => 'HST', 'ratePercentage' => 13.0, 'priceSet' => $money('1.3')]],
            ]]],
            'shippingLines' => ['nodes' => []],
            'transactions' => [],
        ];
    }

    /**
     * Every order the desktop is offered, following next_cursor to the end.
     *
     * @return list<array>
     */
    private function allOfferedOrders(): array
    {
        $orders = [];
        $cursor = '';
        for ($pages = 0; $pages < 10; $pages++) {
            $page = shopify_pending_page($this->pdo, $this->shop(), $cursor);
            $orders = array_merge($orders, $page['orders']);
            if (!$page['has_more']) {
                $this->assertNull($page['next_cursor']);
                return $orders;
            }
            $cursor = (string) $page['next_cursor'];
        }
        throw new AssertionFailedError('pending never ran out');
    }

    private function seedDecemberAndNovember(): array
    {
        $december = [];
        for ($i = 0; $i < 55; $i++) {
            $december[] = $this->order(gmdate('Y-m-d\TH:i:s\Z', strtotime('2026-12-02T12:00:00Z') + $i * 3600));
        }
        $november = [
            $this->order('2026-11-10T15:00:00Z'),
            $this->order('2026-11-20T15:00:00Z'),
            // 23:30 on 30 November in Toronto.
            $this->order('2026-12-01T04:30:00Z'),
        ];
        $this->order('2026-12-03T10:00:00Z', ['counts' => 0, 'financial_status' => 'PENDING']);
        $this->setShop('import_from', '2026-11-01');
        return ['december' => $december, 'november' => $november];
    }

    public function testFreePlanOffersFiftyPerMonth(): void
    {
        ['december' => $december, 'november' => $november] = $this->seedDecemberAndNovember();

        $this->assertSame(['orders' => 53, 'refunds' => 0, 'payouts' => 0, 'held_for_plan' => 5], shopify_pending_counts($this->pdo, $this->shop()));

        $this->fakeShopify();
        $offered = array_column($this->allOfferedOrders(), null, 'id');
        $this->assertCount(53, $offered);
        $this->assertSame('2026-11-30', $offered[$november[2]]['processed_on']);
        foreach (array_slice($december, 0, 50) as $gid) {
            $this->assertArrayHasKey($gid, $offered);
        }
        foreach (array_slice($december, 50) as $gid) {
            $this->assertArrayNotHasKey($gid, $offered, 'the 51st and later December orders wait for a paid plan');
        }
    }

    public function testImportedOrdersStillTakeTheirPlaceInTheMonth(): void
    {
        ['december' => $december] = $this->seedDecemberAndNovember();
        $pair = $this->pairInProcess();
        shopify_claim($this->pdo, $this->shop(), $this->connection($pair['connection_id']), ['order_ids' => array_slice($december, 0, 10)], 'first-ten');

        $this->assertSame(['orders' => 43, 'refunds' => 0, 'payouts' => 0, 'held_for_plan' => 5], shopify_pending_counts($this->pdo, $this->shop()));
    }

    public function testPaidPlanOffersAll(): void
    {
        $this->seedDecemberAndNovember();
        $this->setShop('plan_handle', 'premium');

        $this->assertSame(['orders' => 58, 'refunds' => 0, 'payouts' => 0, 'held_for_plan' => 0], shopify_pending_counts($this->pdo, $this->shop()));
    }

    public function testImportFromLimitsOffer(): void
    {
        $this->order('2026-11-15T15:00:00Z');
        $this->order('2026-12-05T15:00:00Z');
        $this->order('2026-12-10T15:00:00Z');
        $this->payout('gid://shopify/ShopifyPaymentsPayout/1', 'paid', '2026-11-20');
        $this->payout('gid://shopify/ShopifyPaymentsPayout/2', 'paid', '2026-12-20');

        $this->setShop('import_from', '2026-12-01');
        $this->assertSame(['orders' => 2, 'refunds' => 0, 'payouts' => 1, 'held_for_plan' => 0], shopify_pending_counts($this->pdo, $this->shop()));

        $this->setShop('import_from', null);
        $this->setShop('indexed_from', '2026-11-01');
        $this->assertSame(['orders' => 3, 'refunds' => 0, 'payouts' => 2, 'held_for_plan' => 0], shopify_pending_counts($this->pdo, $this->shop()));

        $this->setShop('indexed_from', null);
        $this->assertSame(['orders' => 0, 'refunds' => 0, 'payouts' => 0, 'held_for_plan' => 0], shopify_pending_counts($this->pdo, $this->shop()));
        $this->fakeShopify();
        $page = shopify_pending_page($this->pdo, $this->shop(), '');
        $this->assertSame(['orders' => [], 'refunds' => [], 'payouts' => [], 'has_more' => false, 'next_cursor' => null], $page);
        $this->assertSame([], $this->nodeQueries);
    }

    public function testPendingPageShapes(): void
    {
        $this->setShop('import_from', '2026-12-01');
        $gid = $this->order('2026-12-05T15:00:00Z');
        $this->refund($gid, 'gid://shopify/Refund/1', 65);
        $this->payout('gid://shopify/ShopifyPaymentsPayout/7', 'scheduled');
        $this->payout('gid://shopify/ShopifyPaymentsPayout/8', 'failed');
        $this->fakeShopify();

        $page = shopify_pending_page($this->pdo, $this->shop(), '');

        $this->assertCount(1, $page['orders']);
        $this->assertSame($gid, $page['orders'][0]['id']);
        $this->assertSame('2026-12-05', $page['orders'][0]['processed_on']);
        $this->assertSame([[
            'id' => 'gid://shopify/Refund/1', 'order_id' => $gid, 'order_name' => $page['orders'][0]['name'],
            'created_on' => '2026-12-12', 'amount' => 500, 'tax' => 65, 'currency' => 'CAD',
        ]], $page['refunds']);
        $this->assertSame([[
            'id' => 'gid://shopify/ShopifyPaymentsPayout/7', 'issued_on' => '2026-12-15', 'status' => 'scheduled',
            'net' => 12000, 'currency' => 'CAD', 'order_count' => 3,
        ]], $page['payouts']);
    }

    public function testBadCursorIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        shopify_pending_page($this->pdo, $this->shop(), 'not a cursor');
    }

    public function testClaimMarksImportedAndReplaysKey(): void
    {
        $this->setShop('import_from', '2026-12-01');
        $first = $this->order('2026-12-05T15:00:00Z');
        $second = $this->order('2026-12-06T15:00:00Z');
        $this->refund($first, 'gid://shopify/Refund/1', 65);
        $this->payout('gid://shopify/ShopifyPaymentsPayout/7', 'paid');
        $pair = $this->pairInProcess();
        $connection = $this->connection($pair['connection_id']);
        $ids = ['order_ids' => [$first, $second], 'refund_ids' => ['gid://shopify/Refund/1'], 'payout_ids' => ['gid://shopify/ShopifyPaymentsPayout/7']];

        $batchId = shopify_claim($this->pdo, $this->shop(), $connection, $ids, 'key-1');

        $this->assertMatchesRegularExpression('/^sib_[0-9a-f]{24}$/D', $batchId);
        $this->assertSame('imported', $this->importStatus('shopify_orders', 'order_gid', $first)['import_status']);
        $this->assertSame('imported', $this->importStatus('shopify_orders', 'order_gid', $second)['import_status']);
        $this->assertSame('imported', $this->importStatus('shopify_refunds', 'refund_gid', 'gid://shopify/Refund/1')['import_status']);
        $this->assertSame('imported', $this->importStatus('shopify_payouts', 'payout_gid', 'gid://shopify/ShopifyPaymentsPayout/7')['import_status']);
        $this->assertSame(['orders' => 0, 'refunds' => 0, 'payouts' => 0, 'held_for_plan' => 0], shopify_pending_counts($this->pdo, $this->shop()));
        $this->assertNotNull(shopify_last_import_at($this->pdo, $pair['connection_id']));

        $this->assertSame($batchId, shopify_claim($this->pdo, $this->shop(), $connection, $ids, 'key-1'));
        $this->assertSame(1, $this->batchCount());
    }

    public function testClaimAlreadyImportedIs409AndClaimsNothing(): void
    {
        $this->setShop('import_from', '2026-12-01');
        $taken = $this->order('2026-12-05T15:00:00Z');
        $free = $this->order('2026-12-06T15:00:00Z');
        $pair = $this->pairInProcess();
        shopify_claim($this->pdo, $this->shop(), $this->connection($pair['connection_id']), ['order_ids' => [$taken]], 'key-1');

        $response = $this->desktop($pair['token'], 'POST', '/api/shopify/claim.php', [
            'order_ids' => [$free, $taken], 'refund_ids' => [], 'payout_ids' => [], 'idempotency_key' => 'key-2',
        ]);

        $this->assertSame(409, $response['status'], $response['body']);
        $this->assertSame('ALREADY_CLAIMED', $response['json']['errorCode']);
        $this->assertSame('pending', $this->importStatus('shopify_orders', 'order_gid', $free)['import_status']);
        $this->assertSame(1, $this->batchCount());

        $ok = $this->desktop($pair['token'], 'POST', '/api/shopify/claim.php', [
            'order_ids' => [$free], 'refund_ids' => [], 'payout_ids' => [], 'idempotency_key' => 'key-3',
        ]);
        $this->assertSame(200, $ok['status'], $ok['body']);
        $this->assertMatchesRegularExpression('/^sib_[0-9a-f]{24}$/D', $ok['json']['batch_id']);
    }

    public function testReleaseReturnsObjectsToPending(): void
    {
        $this->setShop('import_from', '2026-12-01');
        $gid = $this->order('2026-12-05T15:00:00Z');
        $this->refund($gid, 'gid://shopify/Refund/1', 65);
        $pair = $this->pairInProcess();
        $batchId = shopify_claim($this->pdo, $this->shop(), $this->connection($pair['connection_id']), ['order_ids' => [$gid], 'refund_ids' => ['gid://shopify/Refund/1']], 'key-1');

        $response = $this->desktop($pair['token'], 'POST', '/api/shopify/release.php', ['batch_id' => $batchId]);

        $this->assertSame(200, $response['status'], $response['body']);
        $this->assertTrue($response['json']['success']);
        $this->assertSame(['import_status' => 'pending', 'import_batch_id' => null], $this->importStatus('shopify_orders', 'order_gid', $gid));
        $this->assertSame('pending', $this->importStatus('shopify_refunds', 'refund_gid', 'gid://shopify/Refund/1')['import_status']);
        $this->assertSame(['orders' => 1, 'refunds' => 1, 'payouts' => 0, 'held_for_plan' => 0], shopify_pending_counts($this->pdo, $this->shop()));
        $this->assertTrue(shopify_release($this->pdo, $this->shop(), $batchId), 'releasing twice is harmless');

        $missing = $this->desktop($pair['token'], 'POST', '/api/shopify/release.php', ['batch_id' => 'sib_' . str_repeat('0', 24)]);
        $this->assertSame(404, $missing['status']);
        $this->assertSame('NOT_FOUND', $missing['json']['errorCode']);
    }

    public function testRefundOfUnimportedOrderWaits(): void
    {
        $this->setShop('import_from', '2026-12-01');
        $beforeStart = $this->order('2026-11-15T15:00:00Z');
        $offered = $this->order('2026-12-05T15:00:00Z');
        $imported = $this->order('2026-12-02T15:00:00Z', ['import_status' => 'imported']);
        $this->refund($beforeStart, 'gid://shopify/Refund/1', 65);
        $this->refund($offered, 'gid://shopify/Refund/2', 65);
        $this->refund($imported, 'gid://shopify/Refund/3', 65);
        $this->refund($imported, 'gid://shopify/Refund/4', null);

        $this->assertSame(['orders' => 1, 'refunds' => 2, 'payouts' => 0, 'held_for_plan' => 0], shopify_pending_counts($this->pdo, $this->shop()));

        $this->fakeShopify();
        $page = shopify_pending_page($this->pdo, $this->shop(), '');
        $refundIds = array_column($page['refunds'], 'id');
        sort($refundIds);
        $this->assertSame(['gid://shopify/Refund/2', 'gid://shopify/Refund/3'], $refundIds);
    }

    public function testRefundsOfImportedOrdersAndPayoutsComeOnTheFirstPageOnly(): void
    {
        $this->setShop('import_from', '2026-12-01');
        $this->setShop('plan_handle', 'premium');
        $imported = $this->order('2026-12-01T15:00:00Z', ['import_status' => 'imported']);
        $this->refund($imported, 'gid://shopify/Refund/9', 65);
        $this->payout('gid://shopify/ShopifyPaymentsPayout/7', 'paid');
        for ($i = 0; $i < 3; $i++) {
            $this->order('2026-12-0' . (3 + $i) . 'T15:00:00Z');
        }
        $this->fakeShopify();

        $first = shopify_pending_page($this->pdo, $this->shop(), '', 2);
        $second = shopify_pending_page($this->pdo, $this->shop(), (string) $first['next_cursor'], 2);

        $this->assertTrue($first['has_more']);
        $this->assertCount(2, $first['orders']);
        $this->assertSame(['gid://shopify/Refund/9'], array_column($first['refunds'], 'id'));
        $this->assertCount(1, $first['payouts']);
        $this->assertFalse($second['has_more']);
        $this->assertCount(1, $second['orders']);
        $this->assertSame([], $second['refunds']);
        $this->assertSame([], $second['payouts']);
    }

    public function testUninstalledShopIs410(): void
    {
        $pair = $this->pairInProcess();
        shopify_shop_uninstalled($this->pdo, $this->shopId);

        $response = $this->desktop($pair['token'], 'GET', '/api/shopify/pending.php?count_only=1');

        $this->assertSame(410, $response['status']);
        $this->assertSame('SHOP_UNINSTALLED', $response['json']['errorCode']);
    }

    public function testCountOnlyAnswer(): void
    {
        $this->setShop('import_from', '2026-12-01');
        $this->order('2026-12-05T15:00:00Z');
        $pair = $this->pairInProcess();

        $response = $this->desktop($pair['token'], 'GET', '/api/shopify/pending.php?count_only=1');

        $this->assertSame(200, $response['status'], $response['body']);
        $this->assertSame([
            'success' => true,
            'counts' => ['orders' => 1, 'refunds' => 0, 'payouts' => 0, 'held_for_plan' => 0],
            'reading' => false,
            'plan' => 'free',
            'license_key' => null,
            'last_import_at' => null,
        ], $response['json']);
        $this->assertNotNull($this->connection($pair['connection_id'])['last_seen_at']);
    }

    public function testSummaryStoredAndMarksPayouts(): void
    {
        $this->payout('gid://shopify/ShopifyPaymentsPayout/1', 'paid');
        $this->payout('gid://shopify/ShopifyPaymentsPayout/2', 'paid', '2026-12-16', 1);
        $pair = $this->pairInProcess();
        $summary = [
            'generated_at' => '2026-12-21T10:00:00Z',
            'currency' => 'CAD',
            'registrations' => [
                ['agency_id' => 'ca-cra', 'agency_name' => 'Canada Revenue Agency', 'currency' => 'CAD', 'period_start' => '2026-10-01', 'period_end' => '2026-12-31', 'due_date' => '2027-01-31', 'collected' => 11700, 'claim_back' => 3250],
                ['agency_id' => 'us-wa', 'agency_name' => 'Washington Department of Revenue', 'currency' => 'USD', 'period_start' => '2026-12-01', 'period_end' => '2026-12-31', 'due_date' => null, 'collected' => 800, 'claim_back' => 0],
            ],
            'unregistered' => [['name' => 'Texas', 'total' => 4200000, 'currency' => 'USD', 'threshold' => 50000000, 'threshold_text' => 'US$500,000 a year']],
            'matched_payout_ids' => ['gid://shopify/ShopifyPaymentsPayout/1'],
        ];

        $response = $this->desktop($pair['token'], 'POST', '/api/shopify/summary.php', $summary);

        $this->assertSame(200, $response['status'], $response['body']);
        $this->assertTrue($response['json']['success']);
        $stmt = $this->pdo->prepare('SELECT payout_gid, matched_in_books FROM shopify_payouts WHERE shop_id = ? AND environment = ? ORDER BY payout_gid');
        $stmt->execute([$this->shopId, current_environment()]);
        $this->assertSame([
            ['payout_gid' => 'gid://shopify/ShopifyPaymentsPayout/1', 'matched_in_books' => 1],
            ['payout_gid' => 'gid://shopify/ShopifyPaymentsPayout/2', 'matched_in_books' => 0],
        ], $stmt->fetchAll());

        $stored = $this->pdo->prepare('SELECT summary FROM shopify_books_summaries WHERE shop_id = ? AND environment = ?');
        $stored->execute([$this->shopId, current_environment()]);
        $this->assertEquals($summary, json_decode((string) $stored->fetchColumn(), true));

        unset($summary['registrations'][1]['currency']);
        $refused = $this->desktop($pair['token'], 'POST', '/api/shopify/summary.php', $summary);
        $this->assertSame(400, $refused['status']);
        $this->assertSame('INVALID_SUMMARY', $refused['json']['errorCode']);
    }

    public function testOversizeSummaryIs413(): void
    {
        $pair = $this->pairInProcess();
        $ids = static fn (int $count): array => array_map(static fn (int $i): string => 'gid://shopify/ShopifyPaymentsPayout/' . (100000000 + $i), range(1, $count));
        $summary = [
            'generated_at' => '2026-12-21T10:00:00Z', 'currency' => 'CAD', 'registrations' => [], 'unregistered' => [],
            'matched_payout_ids' => $ids(5000),
        ];
        // The most payout ids the desktop sends fit.
        $this->assertGreaterThan(65536, strlen(json_encode($summary)));
        $accepted = $this->desktop($pair['token'], 'POST', '/api/shopify/summary.php', $summary);
        $this->assertSame(200, $accepted['status'], $accepted['body']);

        $summary['matched_payout_ids'] = $ids(12000);
        $this->assertGreaterThan(SHOPIFY_SUMMARY_MAX_BYTES, strlen(json_encode($summary)));
        $response = $this->desktop($pair['token'], 'POST', '/api/shopify/summary.php', $summary);

        $this->assertSame(413, $response['status']);
        $this->assertSame('PAYLOAD_TOO_LARGE', $response['json']['errorCode']);
    }

    public function testDetailFetchedInChunksOfTen(): void
    {
        $this->setShop('import_from', '2026-12-01');
        for ($i = 0; $i < 25; $i++) {
            $this->order(gmdate('Y-m-d\TH:i:s\Z', strtotime('2026-12-02T12:00:00Z') + $i * 60));
        }
        $this->fakeShopify();

        $page = shopify_pending_page($this->pdo, $this->shop(), '');

        $this->assertCount(25, $page['orders']);
        $this->assertSame([10, 10, 5], array_map('count', $this->nodeQueries));
        $this->assertFalse($page['has_more']);
    }

    public function testLongOrderReadsTheRestOfItsLines(): void
    {
        $this->setShop('import_from', '2026-12-01');
        $gid = $this->order('2026-12-05T15:00:00Z');
        $line = static fn (string $title): array => [
            'title' => $title, 'sku' => null, 'quantity' => 1, 'originalUnitPriceSet' => ['shopMoney' => ['amount' => '1.0']],
            'discountAllocations' => [], 'taxLines' => [],
        ];
        $queries = [];
        shopify_http_fake(function (string $method, string $url, array $headers, ?string $body) use ($gid, $line, &$queries): array {
            $sent = json_decode((string) $body, true);
            $queries[] = $sent;
            if (str_contains((string) $sent['query'], 'nodes(ids:')) {
                $order = self::gqlOrder($gid, '#1', '2026-12-05T15:00:00Z');
                $order['lineItems'] = ['pageInfo' => ['hasNextPage' => true, 'endCursor' => 'c1'], 'nodes' => [$line('a'), $line('b')]];
                return ['status' => 200, 'headers' => [], 'body' => json_encode(['data' => ['nodes' => [$order]]])];
            }
            $this->assertSame(['id' => $gid, 'after' => 'c1'], $sent['variables']);
            return ['status' => 200, 'headers' => [], 'body' => json_encode(['data' => ['order' => ['lineItems' => [
                'pageInfo' => ['hasNextPage' => false, 'endCursor' => 'c2'], 'nodes' => [$line('c')],
            ]]]])];
        });

        $page = shopify_pending_page($this->pdo, $this->shop(), '');

        $this->assertSame(['a', 'b', 'c'], array_column($page['orders'][0]['lines'], 'title'));
        $this->assertSame([null, null, null], array_column($page['orders'][0]['lines'], 'variant_title'));
        $this->assertCount(2, $queries);
    }

    public function testRedactedOrderComesWithoutCustomer(): void
    {
        $this->setShop('import_from', '2026-12-01');
        $gid = $this->order('2026-12-05T15:00:00Z');
        $this->pdo->prepare('INSERT INTO shopify_redacted_orders (environment, shop_id, order_gid) VALUES (?, ?, ?)')
            ->execute([current_environment(), $this->shopId, $gid]);
        $this->fakeShopify();

        $order = shopify_pending_page($this->pdo, $this->shop(), '')['orders'][0];

        $this->assertNull($order['customer_name']);
        $this->assertNull($order['country']);
        $this->assertNull($order['region']);
    }

    private static function daysAgo(float $days): string
    {
        return gmdate('Y-m-d\TH:i:s\Z', (int) (time() - $days * 86400));
    }

    public function testOlderThanSixtyDaysWaitsForReadAllOrders(): void
    {
        $this->setShop('import_from', gmdate('Y-m-d', time() - 120 * 86400));
        $this->setShop('plan_handle', 'premium');
        $this->setShop('scopes', 'read_orders,read_shopify_payments_payouts');
        $old = $this->order(self::daysAgo(70));
        $recent = $this->order(self::daysAgo(10));
        $this->refund($old, 'gid://shopify/Refund/1', 65);

        $this->assertSame(['orders' => 1, 'refunds' => 0, 'payouts' => 0, 'held_for_plan' => 0], shopify_pending_counts($this->pdo, $this->shop()));
        $this->fakeShopify();
        $page = shopify_pending_page($this->pdo, $this->shop(), '');
        $this->assertSame([$recent], array_column($page['orders'], 'id'));
        $this->assertSame([[$recent]], $this->nodeQueries);
        $this->assertSame('pending', $this->importStatus('shopify_orders', 'order_gid', $old)['import_status']);

        $this->setShop('scopes', 'read_orders,read_all_orders');
        $this->assertSame(['orders' => 2, 'refunds' => 1, 'payouts' => 0, 'held_for_plan' => 0], shopify_pending_counts($this->pdo, $this->shop()));
    }

    public function testOrderShopifyWontReturnIsMarkedUnreadable(): void
    {
        $this->setShop('import_from', gmdate('Y-m-d', time() - 120 * 86400));
        $this->setShop('scopes', 'read_orders');
        $atTheEdge = $this->order(self::daysAgo(59.5));
        $gone = $this->order(self::daysAgo(10));
        $here = $this->order(self::daysAgo(5));
        $this->gone = [$atTheEdge, $gone];
        $this->fakeShopify();

        $page = shopify_pending_page($this->pdo, $this->shop(), '');

        $this->assertSame([$here], array_column($page['orders'], 'id'));
        $this->assertSame('unreadable', $this->importStatus('shopify_orders', 'order_gid', $gone)['import_status']);
        $this->assertSame('pending', $this->importStatus('shopify_orders', 'order_gid', $atTheEdge)['import_status'], 'an order at the 60-day edge may just have passed it');
        $this->assertSame(2, shopify_pending_counts($this->pdo, $this->shop())['orders']);
        $this->nodeQueries = [];
        shopify_pending_page($this->pdo, $this->shop(), '');
        $this->assertSame([[$atTheEdge, $here]], $this->nodeQueries, 'an unreadable order is not asked for again');

        $copy = json_decode((string) file_get_contents(PROJECT_ROOT . '/tests/Fixtures/Shopify/order_ontario.json'), true);
        $copy['id'] = $gone;
        $copy['processedAt'] = self::daysAgo(10);
        $copy['updatedAt'] = self::daysAgo(0);
        shopify_order_store($this->pdo, $this->shopId, shopify_order_row($copy, 'America/Toronto', true));

        $this->assertSame('pending', $this->importStatus('shopify_orders', 'order_gid', $gone)['import_status']);
        $this->assertSame(3, shopify_pending_counts($this->pdo, $this->shop())['orders']);
    }

    public function testManyShippingLinesAreAllRead(): void
    {
        $this->setShop('import_from', '2026-12-01');
        $gid = $this->order('2026-12-05T15:00:00Z');
        $shippingLine = static fn (string $amount): array => [
            'taxLines' => [['title' => 'GST', 'ratePercentage' => 5.0, 'priceSet' => ['shopMoney' => ['amount' => $amount]]]],
        ];
        $queries = [];
        shopify_http_fake(function (string $method, string $url, array $headers, ?string $body) use ($gid, $shippingLine, &$queries): array {
            $sent = json_decode((string) $body, true);
            $queries[] = $sent;
            if (str_contains((string) $sent['query'], 'nodes(ids:')) {
                $order = self::gqlOrder($gid, '#1', '2026-12-05T15:00:00Z');
                $order['totalTaxSet'] = ['shopMoney' => ['amount' => '1.55', 'currencyCode' => 'CAD']];
                $order['shippingLines'] = [
                    'pageInfo' => ['hasNextPage' => true, 'endCursor' => 's3'],
                    'nodes' => [$shippingLine('0.05'), $shippingLine('0.05'), $shippingLine('0.05')],
                ];
                return ['status' => 200, 'headers' => [], 'body' => json_encode(['data' => ['nodes' => [$order]]])];
            }
            $this->assertStringContainsString('shippingLines(first: ', (string) $sent['query']);
            $this->assertSame(['id' => $gid, 'after' => 's3'], $sent['variables']);
            return ['status' => 200, 'headers' => [], 'body' => json_encode(['data' => ['order' => ['shippingLines' => [
                'pageInfo' => ['hasNextPage' => false, 'endCursor' => 's5'], 'nodes' => [$shippingLine('0.05'), $shippingLine('0.05')],
            ]]]])];
        });

        $order = shopify_pending_page($this->pdo, $this->shop(), '')['orders'][0];

        $this->assertCount(5, $order['shipping_tax_lines']);
        $this->assertCount(2, $queries);
        $sum = array_sum(array_column($order['shipping_tax_lines'], 'amount'));
        foreach ($order['lines'] as $line) {
            $sum += array_sum(array_column($line['tax_lines'], 'amount'));
        }
        $this->assertSame($order['tax'], $sum);
    }

    public function testReleasedBatchKeyIs409(): void
    {
        $this->setShop('import_from', '2026-12-01');
        $gid = $this->order('2026-12-05T15:00:00Z');
        $pair = $this->pairInProcess();
        $claim = ['order_ids' => [$gid], 'refund_ids' => [], 'payout_ids' => [], 'idempotency_key' => 'redo-key'];

        $first = $this->desktop($pair['token'], 'POST', '/api/shopify/claim.php', $claim);
        $this->assertSame(200, $first['status'], $first['body']);
        $this->assertSame(200, $this->desktop($pair['token'], 'POST', '/api/shopify/release.php', ['batch_id' => $first['json']['batch_id']])['status']);

        $again = $this->desktop($pair['token'], 'POST', '/api/shopify/claim.php', $claim);

        $this->assertSame(409, $again['status'], $again['body']);
        $this->assertSame('BATCH_RELEASED', $again['json']['errorCode']);
        $this->assertSame('pending', $this->importStatus('shopify_orders', 'order_gid', $gid)['import_status']);
        $fresh = $this->desktop($pair['token'], 'POST', '/api/shopify/claim.php', array_merge($claim, ['idempotency_key' => 'redo-key-2']));
        $this->assertSame(200, $fresh['status'], $fresh['body']);
        $this->assertSame('imported', $this->importStatus('shopify_orders', 'order_gid', $gid)['import_status']);
    }

    public function testCountsComeOnTheFirstPageOnly(): void
    {
        $this->setShop('import_from', '2026-12-01');
        $pair = $this->pairInProcess();

        $first = $this->desktop($pair['token'], 'GET', '/api/shopify/pending.php');
        $later = $this->desktop($pair['token'], 'GET', '/api/shopify/pending.php?cursor=' . shopify_pending_cursor_encode('2026-12-05 15:00:00', 1));

        $this->assertSame(200, $first['status'], $first['body']);
        $this->assertSame(['orders' => 0, 'refunds' => 0, 'payouts' => 0, 'held_for_plan' => 0], $first['json']['counts']);
        $this->assertSame(200, $later['status'], $later['body']);
        $this->assertArrayHasKey('counts', $later['json']);
        $this->assertNull($later['json']['counts']);
    }

    public function testSummaryTimeMustBeIso8601(): void
    {
        $pair = $this->pairInProcess();
        $summary = ['generated_at' => 'now', 'currency' => 'CAD', 'registrations' => [], 'unregistered' => [], 'matched_payout_ids' => []];

        $refused = $this->desktop($pair['token'], 'POST', '/api/shopify/summary.php', $summary);

        $this->assertSame(400, $refused['status']);
        $this->assertSame('INVALID_SUMMARY', $refused['json']['errorCode']);
        foreach (['2026-12-21T10:00:00Z', '2026-12-21T10:00:00.1234567-05:00', '2026-12-21T10:00:00'] as $time) {
            $summary['generated_at'] = $time;
            $this->assertSame(200, $this->desktop($pair['token'], 'POST', '/api/shopify/summary.php', $summary)['status'], $time);
        }
        foreach (['2026-02-30T10:00:00Z', '2026-12-21 10:00:00', 'tomorrow', '2026-12-21T25:00:00Z'] as $time) {
            $this->assertFalse(shopify_iso_datetime($time), $time);
        }
    }
}
