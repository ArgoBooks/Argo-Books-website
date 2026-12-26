<?php
declare(strict_types=1);

namespace Tests\Integration\Shopify;

use PHPUnit\Framework\AssertionFailedError;
use Tests\Helpers\DatabaseTestCase;

require_once PROJECT_ROOT . '/shopify/lib/payouts.php';
require_once PROJECT_ROOT . '/shopify/lib/backfill.php';

final class PayoutsTest extends DatabaseTestCase
{
    private int $shopId;

    /** @var list<array{query: string, variables: array}> */
    private array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();
        $domain = 'a5-payouts-' . bin2hex(random_bytes(4)) . '.myshopify.com';
        $this->shopId = (int) shopify_shop_upsert($this->pdo, $domain)['id'];
        $this->pdo->prepare(
            "UPDATE shopify_shops
             SET access_token_enc = ?, access_expires_at = DATE_ADD(NOW(), INTERVAL 30 MINUTE), iana_timezone = 'America/Toronto', currency = 'CAD',
                 payouts_checked_at = DATE_SUB(NOW(), INTERVAL 1 HOUR)
             WHERE id = ? AND environment = ?"
        )->execute([portal_encrypt('shpat_live'), $this->shopId, current_environment()]);
    }

    protected function tearDown(): void
    {
        shopify_http_fake(null);
        parent::tearDown();
    }

    private static function payout(int $id, string $status, string $net, string $type = 'DEPOSIT', string $issuedAt = '2026-12-15T12:00:00Z'): array
    {
        return [
            'id' => 'gid://shopify/ShopifyPaymentsPayout/' . $id,
            'legacyResourceId' => (string) $id,
            'issuedAt' => $issuedAt,
            'status' => $status,
            'net' => ['amount' => $net, 'currencyCode' => 'CAD'],
            'transactionType' => $type,
        ];
    }

    /**
     * Answer payout and balance transaction queries; $payoutPages is one list of payouts per page, null for a store without Shopify Payments.
     *
     * @param list<string> $balanceTypes
     */
    private function fake(?array $payoutPages, array $balanceTypes = []): void
    {
        shopify_http_fake(function (string $method, string $url, array $headers, ?string $body) use ($payoutPages, $balanceTypes): array {
            $sent = json_decode((string) $body, true);
            $query = (string) $sent['query'];
            $variables = (array) ($sent['variables'] ?? []);
            $this->calls[] = ['query' => $query, 'variables' => $variables];

            if ($payoutPages === null) {
                return self::reply(['data' => ['shopifyPaymentsAccount' => null]]);
            }
            if (str_contains($query, 'payouts(')) {
                $page = $variables['after'] === null ? 0 : (int) substr((string) $variables['after'], strlen('page-'));
                $hasNext = $page + 1 < count($payoutPages);
                return self::reply(['data' => ['shopifyPaymentsAccount' => ['payouts' => [
                    'pageInfo' => ['hasNextPage' => $hasNext, 'endCursor' => $hasNext ? 'page-' . ($page + 1) : null],
                    'nodes' => $payoutPages[$page],
                ]]]]);
            }
            if (str_contains($query, 'balanceTransactions(')) {
                return self::reply(['data' => ['shopifyPaymentsAccount' => ['balanceTransactions' => [
                    'pageInfo' => ['hasNextPage' => false, 'endCursor' => null],
                    'nodes' => array_map(static fn (string $type): array => ['type' => $type], $balanceTypes),
                ]]]]);
            }
            throw new AssertionFailedError('Unexpected query: ' . $query);
        });
    }

    private static function reply(array $json): array
    {
        return ['status' => 200, 'headers' => [], 'body' => json_encode($json)];
    }

    private function payoutRows(): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT payout_gid, legacy_id, status, net, currency, order_count, issued_on, matched_in_books, import_status
             FROM shopify_payouts WHERE shop_id = ? AND environment = ? ORDER BY payout_gid'
        );
        $stmt->execute([$this->shopId, current_environment()]);
        return $stmt->fetchAll();
    }

    private function storePayout(int $id, string $status, int $net, string $issuedOn = '2026-12-15', int $matched = 0, string $importStatus = 'pending'): void
    {
        $this->pdo->prepare(
            'INSERT INTO shopify_payouts (environment, shop_id, payout_gid, legacy_id, issued_at, issued_on, status, net, currency, order_count, matched_in_books, import_status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            current_environment(), $this->shopId, 'gid://shopify/ShopifyPaymentsPayout/' . $id, $id, $issuedOn . ' 12:00:00', $issuedOn,
            $status, $net, 'CAD', 4, $matched, $importStatus,
        ]);
    }

    private function shopValue(string $column): mixed
    {
        $stmt = $this->pdo->prepare("SELECT {$column} FROM shopify_shops WHERE id = ? AND environment = ?");
        $stmt->execute([$this->shopId, current_environment()]);
        return $stmt->fetchColumn();
    }

    private function setShop(string $column, ?string $value): void
    {
        $this->pdo->prepare("UPDATE shopify_shops SET {$column} = ? WHERE id = ? AND environment = ?")
            ->execute([$value, $this->shopId, current_environment()]);
    }

    /** @return list<string> The issued_at filters the payout queries sent. */
    private function payoutQueries(): array
    {
        $filters = [];
        foreach ($this->calls as $call) {
            if (str_contains($call['query'], 'payouts(')) {
                $filters[] = (string) $call['variables']['query'];
            }
        }
        return $filters;
    }

    public function testNewPayoutCountsCharges(): void
    {
        $this->fake([[self::payout(88001, 'SCHEDULED', '1980.40')]], ['CHARGE', 'CHARGE', 'REFUND', 'CHARGE']);

        $result = shopify_payouts_refresh($this->pdo, $this->shopId);

        $this->assertSame(['new' => 1, 'updated' => 0], $result);
        $rows = $this->payoutRows();
        $this->assertCount(1, $rows);
        $this->assertSame('scheduled', $rows[0]['status']);
        $this->assertSame(198040, (int) $rows[0]['net']);
        $this->assertSame(3, (int) $rows[0]['order_count']);
        $this->assertSame(88001, (int) $rows[0]['legacy_id']);
        $balance = array_values(array_filter($this->calls, static fn (array $c): bool => str_contains($c['query'], 'balanceTransactions(')));
        $this->assertCount(1, $balance);
        $this->assertSame('payments_transfer_id:88001', $balance[0]['variables']['query']);
    }

    public function testStatusChangeKeepsMatchedFlag(): void
    {
        $this->storePayout(88001, 'scheduled', 198040, '2026-12-15', 1, 'imported');
        $this->fake([[self::payout(88001, 'PAID', '1980.40')]], ['CHARGE', 'CHARGE']);

        $result = shopify_payouts_refresh($this->pdo, $this->shopId);

        $this->assertSame(['new' => 0, 'updated' => 1], $result);
        $row = $this->payoutRows()[0];
        $this->assertSame('paid', $row['status']);
        $this->assertSame(1, (int) $row['matched_in_books']);
        $this->assertSame('imported', $row['import_status']);
        $this->assertSame(2, (int) $row['order_count']);
    }

    public function testUnchangedPayoutIsNotReadAgain(): void
    {
        $this->storePayout(88001, 'paid', 198040);
        $this->fake([[self::payout(88001, 'PAID', '1980.40')]], ['CHARGE']);

        $this->assertSame(['new' => 0, 'updated' => 0], shopify_payouts_refresh($this->pdo, $this->shopId));

        $this->assertSame(4, (int) $this->payoutRows()[0]['order_count']);
        foreach ($this->calls as $call) {
            $this->assertStringNotContainsString('balanceTransactions(', $call['query']);
        }
    }

    public function testWithdrawalPayoutIgnored(): void
    {
        $this->fake([[self::payout(88002, 'PAID', '-25.00', 'WITHDRAWAL')]], ['CHARGE']);

        $this->assertSame(['new' => 0, 'updated' => 0], shopify_payouts_refresh($this->pdo, $this->shopId));

        $this->assertSame([], $this->payoutRows());
    }

    public function testNoShopifyPaymentsIsQuiet(): void
    {
        $this->setShop('payouts_checked_at', null);
        $this->fake(null);

        $this->assertSame(['new' => 0, 'updated' => 0], shopify_payouts_refresh($this->pdo, $this->shopId));

        $this->assertSame([], $this->payoutRows());
        $this->assertCount(1, $this->calls);
        $this->assertNotNull($this->shopValue('payouts_checked_at'));
    }

    public function testFirstRefreshPagesBackToIndexedFrom(): void
    {
        $this->setShop('payouts_checked_at', null);
        $this->setShop('indexed_from', '2025-03-01');
        $this->fake([
            [self::payout(88003, 'PAID', '10.00', 'DEPOSIT', '2026-12-10T12:00:00Z')],
            [self::payout(88004, 'PAID', '20.00', 'DEPOSIT', '2025-04-10T12:00:00Z')],
        ], ['CHARGE']);

        $this->assertSame(['new' => 2, 'updated' => 0], shopify_payouts_refresh($this->pdo, $this->shopId));

        $this->assertSame(['issued_at:>=2025-03-01', 'issued_at:>=2025-03-01'], $this->payoutQueries());
        $this->assertCount(2, $this->payoutRows());
        $this->assertNotNull($this->shopValue('payouts_checked_at'));
    }

    public function testFirstRefreshBeforeAnyBackfillUsesTheRequestedStart(): void
    {
        $this->setShop('payouts_checked_at', null);
        $this->setShop('bulk_from', '2025-06-01');
        $this->fake([[]]);

        shopify_payouts_refresh($this->pdo, $this->shopId);

        $this->assertSame(['issued_at:>=2025-06-01'], $this->payoutQueries());
    }

    public function testLaterRefreshKeepsSixtyDays(): void
    {
        $this->setShop('indexed_from', '2025-03-01');
        $this->fake([[]]);

        shopify_payouts_refresh($this->pdo, $this->shopId);

        $since = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->modify('-60 days')->format('Y-m-d');
        $this->assertSame(['issued_at:>=' . $since], $this->payoutQueries());
    }

    public function testOldScheduledPayoutIsReadAgain(): void
    {
        $issued = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->modify('-90 days');
        $this->storePayout(88005, 'scheduled', 5000, $issued->format('Y-m-d'));
        $this->fake([[]]);

        shopify_payouts_refresh($this->pdo, $this->shopId);

        // A day earlier, since the stored day is the shop's and Shopify filters on the UTC day.
        $this->assertSame(['issued_at:>=' . $issued->modify('-1 day')->format('Y-m-d')], $this->payoutQueries());
    }

    public function testPastTheDeadlineNothingIsReadAndTheShopStaysDue(): void
    {
        $before = $this->shopValue('payouts_checked_at');
        $this->fake([[self::payout(88006, 'PAID', '10.00')]], ['CHARGE']);

        $this->assertSame(['new' => 0, 'updated' => 0], shopify_payouts_refresh($this->pdo, $this->shopId, microtime(true) - 1));

        $this->assertSame([], $this->calls);
        $this->assertSame($before, $this->shopValue('payouts_checked_at'));
    }

    public function testFinishedBackfillPagesBackAgain(): void
    {
        $this->pdo->prepare(
            "UPDATE shopify_shops SET bulk_operation_id = 'gid://shopify/BulkOperation/1', bulk_status = 'running', bulk_from = '2025-01-01', bulk_started_at = NOW()
             WHERE id = ? AND environment = ?"
        )->execute([$this->shopId, current_environment()]);
        shopify_http_fake(static fn (): array => self::reply(['data' => ['bulkOperation' => [
            'id' => 'gid://shopify/BulkOperation/1', 'status' => 'COMPLETED', 'errorCode' => null, 'objectCount' => '0', 'url' => null,
        ]]]));

        $this->assertSame('done', shopify_backfill_finish($this->pdo, $this->shopId));

        $this->assertNull($this->shopValue('payouts_checked_at'));
    }
}
