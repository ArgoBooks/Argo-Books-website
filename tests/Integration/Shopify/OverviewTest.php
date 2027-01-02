<?php
declare(strict_types=1);

namespace Tests\Integration\Shopify;

use DateTimeImmutable;
use Tests\Helpers\DatabaseTestCase;

require_once PROJECT_ROOT . '/shopify/lib/overview.php';

final class OverviewTest extends DatabaseTestCase
{
    private const RULES = PROJECT_ROOT . '/tests/Fixtures/Shopify/rules';

    private int $shopId;
    private int $orderNumber = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shopId = (int) shopify_shop_upsert($this->pdo, 'a8-overview-' . bin2hex(random_bytes(4)) . '.myshopify.com')['id'];
        $this->pdo->prepare(
            "UPDATE shopify_shops SET shop_name = 'Maple Candle Co.', currency = 'CAD', country = 'CA', iana_timezone = 'America/Toronto'
             WHERE id = ? AND environment = ?"
        )->execute([$this->shopId, current_environment()]);
    }

    private function shop(): array
    {
        return shopify_shop($this->pdo, $this->shopId);
    }

    private static function december(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-21T15:00:00Z');
    }

    private function overview(?DateTimeImmutable $now = null, string $rules = self::RULES): array
    {
        return shopify_overview($this->pdo, $this->shop(), $now ?? self::december(), $rules);
    }

    /**
     * Store one order straight in the index and return its id.
     */
    private function order(int $total, array $values = []): int
    {
        $this->orderNumber++;
        $row = array_merge([
            'processed_on' => '2026-12-10',
            'counts' => 1,
            'test' => 0,
            'financial_status' => 'PAID',
            'tax' => 0,
            'refunded' => 0,
            'fees' => 0,
            'fee_tax' => 0,
            'country' => 'CA',
            'region' => 'ON',
            'tax_charged' => 1,
            'currency' => 'CAD',
        ], $values);
        $this->pdo->prepare(
            'INSERT INTO shopify_orders
             (environment, shop_id, order_gid, name, processed_at, processed_on, financial_status, counts, test, currency,
              subtotal, tax, total, refunded, fees, fee_tax, country, region, tax_charged, shopify_updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
        )->execute([
            current_environment(), $this->shopId, 'gid://shopify/Order/' . (8000 + $this->orderNumber), '#' . (1000 + $this->orderNumber),
            $row['processed_on'] . ' 15:00:00', $row['processed_on'], $row['financial_status'], $row['counts'], $row['test'], $row['currency'],
            $total - $row['tax'], $row['tax'], $total, $row['refunded'], $row['fees'], $row['fee_tax'],
            $row['country'], $row['region'], $row['tax_charged'],
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    private function tax(int $orderId, string $title, float $rate, int $amount): void
    {
        $this->pdo->prepare(
            'INSERT INTO shopify_order_taxes (environment, shop_id, order_id, title, rate_percent, amount) VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([current_environment(), $this->shopId, $orderId, $title, $rate, $amount]);
    }

    private function refund(int $orderId, int $amount, ?int $tax, string $createdOn = '2026-12-15'): void
    {
        $this->pdo->prepare(
            "INSERT INTO shopify_refunds (environment, shop_id, refund_gid, order_id, created_on, amount, tax, currency)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'CAD')"
        )->execute([current_environment(), $this->shopId, 'gid://shopify/Refund/' . bin2hex(random_bytes(4)), $orderId, $createdOn, $amount, $tax]);
    }

    private function payout(string $status, string $issuedOn, int $net, int $orders = 3, bool $matched = false, string $currency = 'CAD'): void
    {
        $this->pdo->prepare(
            "INSERT INTO shopify_payouts (environment, shop_id, payout_gid, issued_at, issued_on, status, net, currency, order_count, matched_in_books)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        )->execute([
            current_environment(), $this->shopId, 'gid://shopify/ShopifyPaymentsPayout/' . bin2hex(random_bytes(4)),
            $issuedOn . ' 12:00:00', $issuedOn, $status, $net, $currency, $orders, $matched ? 1 : 0,
        ]);
    }

    private function summary(array $summary): void
    {
        $this->pdo->prepare('INSERT INTO shopify_books_summaries (shop_id, environment, summary) VALUES (?, ?, ?)')
            ->execute([$this->shopId, current_environment(), json_encode($summary)]);
    }

    public function testMonthCards(): void
    {
        $first = $this->order(12430, ['fees' => 390, 'fee_tax' => 51]);
        $this->order(5000, ['fees' => 175, 'fee_tax' => 23]);
        $this->order(2570, ['fees' => 105, 'fee_tax' => 14]);
        $this->order(9999, ['test' => 1, 'counts' => 0, 'fees' => 300]);
        $this->order(4444, ['financial_status' => 'VOIDED', 'counts' => 0, 'fees' => 200]);
        $this->refund($first, 1000, 115);

        $overview = $this->overview();

        $this->assertSame('December', $overview['month_label']);
        $this->assertSame(['amount' => 20000, 'orders' => 3], $overview['sales']);
        $this->assertSame(['amount' => 1000, 'orders' => 1], $overview['refunds']);
        $this->assertSame(390 + 51 + 175 + 23 + 105 + 14, $overview['fees']);
        $this->assertSame(0, $overview['fees_unknown']);
        $this->assertSame('CAD', $overview['currency']);
        $this->assertNull($overview['connection']);
    }

    public function testFeeInAnotherCurrencyIsCountedNotSummed(): void
    {
        $this->order(12430, ['fees' => 390, 'fee_tax' => 51]);
        $this->order(5000, ['fees' => null, 'fee_tax' => null]);

        $overview = $this->overview();

        $this->assertSame(441, $overview['fees']);
        $this->assertSame(1, $overview['fees_unknown']);
    }

    public function testScheduledPayoutsAreNotInBank(): void
    {
        $this->payout('scheduled', '2026-12-19', 398010, 41);
        $this->payout('scheduled', '2026-12-16', 340255, 38);
        $this->payout('paid', '2026-12-12', 411075, 45);

        $overview = $this->overview();

        $this->assertSame(2, $overview['paid_out']['not_in_bank']);
        $this->assertSame(398010 + 340255 + 411075, $overview['paid_out']['amount']);
        $this->assertSame(
            ['Not in the bank yet', 'Not in the bank yet', 'Sent to your bank'],
            array_column($overview['payouts'], 'label')
        );
        $this->assertSame(['2026-12-19', 41, 398010], [$overview['payouts'][0]['date'], $overview['payouts'][0]['orders'], $overview['payouts'][0]['amount']]);
    }

    public function testScheduledPayoutFromLastMonthIsStillNotInBank(): void
    {
        $this->payout('scheduled', '2026-11-30', 1000);

        $overview = $this->overview();

        $this->assertSame(1, $overview['paid_out']['not_in_bank']);
        $this->assertSame(0, $overview['paid_out']['amount']);
    }

    public function testPayoutInAnotherCurrencyIsLeftOffTheCard(): void
    {
        $this->payout('scheduled', '2026-12-19', 5000, 2, false, 'USD');
        $this->payout('scheduled', '2026-12-18', 7000);

        $overview = $this->overview();

        $this->assertSame(['amount' => 7000, 'not_in_bank' => 1], $overview['paid_out']);
        $this->assertSame(['USD', 'CAD'], array_column($overview['payouts'], 'currency'), 'the list still shows it in its own currency');
    }

    public function testEmptyBooksSummaryKeepsShopifyTax(): void
    {
        $this->tax($this->order(12430, ['tax' => 1430]), 'HST', 13.0, 1430);
        $this->summary([
            'generated_at' => '2026-12-21T10:00:00Z',
            'currency' => 'CAD',
            'registrations' => [],
            'unregistered' => [],
            'matched_payout_ids' => [],
        ]);

        $tax = $this->overview()['tax'];

        $this->assertSame('shopify', $tax['source']);
        $this->assertSame(['HST 13%'], array_column($tax['rows'], 'name'));
    }

    public function testTimeZoneAliasIsUsed(): void
    {
        $this->pdo->prepare("UPDATE shopify_shops SET iana_timezone = 'Europe/Kiev' WHERE id = ? AND environment = ?")
            ->execute([$this->shopId, current_environment()]);
        $this->order(1000, ['processed_on' => '2026-12-01']);

        // 22:30 UTC on 30 November is already 1 December in Kyiv.
        $overview = $this->overview(new DateTimeImmutable('2026-11-30T22:30:00Z'));

        $this->assertSame('December', $overview['month_label']);
        $this->assertSame(1, $overview['sales']['orders']);
        $this->assertSame('Europe/Kiev', shopify_shop_timezone($this->pdo, $this->shopId));
    }

    public function testMatchedPayoutLabel(): void
    {
        $this->payout('paid', '2026-12-12', 411075, 45, true);

        $this->assertSame('Matched to bank', $this->overview()['payouts'][0]['label']);
    }

    public function testRecentPayoutsAreTheLastFive(): void
    {
        foreach (['2026-12-01', '2026-12-03', '2026-12-05', '2026-12-07', '2026-12-09', '2026-12-11'] as $day) {
            $this->payout('paid', $day, 100);
        }
        $this->payout('failed', '2026-12-13', 100);

        $this->assertSame(
            ['2026-12-11', '2026-12-09', '2026-12-07', '2026-12-05', '2026-12-03'],
            array_column($this->overview()['payouts'], 'date')
        );
    }

    public function testTaxByShopifyNameBeforeSummary(): void
    {
        $this->tax($this->order(12430, ['tax' => 1430]), 'HST', 13.0, 1430);
        $this->tax($this->order(5650, ['tax' => 650]), 'HST', 13.0, 650);
        $quebec = $this->order(11498, ['tax' => 1498, 'region' => 'QC']);
        $this->tax($quebec, 'GST', 5.0, 500);
        $this->tax($quebec, 'QST', 9.975, 998);

        $tax = $this->overview()['tax'];

        $this->assertSame('shopify', $tax['source']);
        $this->assertSame([
            ['name' => 'HST 13%', 'amount' => 2080, 'currency' => 'CAD'],
            ['name' => 'QST 9.975%', 'amount' => 998, 'currency' => 'CAD'],
            ['name' => 'GST 5%', 'amount' => 500, 'currency' => 'CAD'],
        ], $tax['rows']);
        $this->assertNull($tax['claim_back']);
    }

    public function testRefundedTaxIsSubtractedByName(): void
    {
        $order = $this->order(11498, ['tax' => 1498, 'region' => 'QC']);
        $this->tax($order, 'GST', 5.0, 500);
        $this->tax($order, 'QST', 9.975, 998);
        $this->refund($order, 3000, 300);
        $this->refund($order, 1000, null);

        $tax = $this->overview()['tax'];

        // 300 split 998:500 gives QST 199 and GST 100, with the rounding left on the larger line.
        $this->assertSame(['QST 9.975%' => 998 - 200, 'GST 5%' => 400], array_column($tax['rows'], 'amount', 'name'));
        $this->assertSame(1, $tax['refunds_reading'], 'a refund whose tax is still being read is counted, not guessed');
    }

    public function testTaxFromBooksAfterSummary(): void
    {
        $this->tax($this->order(12430, ['tax' => 1430]), 'HST', 13.0, 1430);
        $this->summary([
            'generated_at' => '2026-12-21T10:00:00Z',
            'currency' => 'CAD',
            'registrations' => [
                ['agency_id' => 'ca-cra', 'agency_name' => 'Canada Revenue Agency (GST/HST)', 'currency' => 'CAD', 'period_start' => '2026-10-01',
                 'period_end' => '2026-12-31', 'due_date' => '2027-01-31', 'collected' => 131240, 'claim_back' => 28410],
                ['agency_id' => 'ca-rq', 'agency_name' => 'Revenu Québec (QST)', 'currency' => 'CAD', 'period_start' => '2026-10-01',
                 'period_end' => '2026-12-31', 'due_date' => '2027-01-31', 'collected' => 41025, 'claim_back' => 0],
            ],
            'unregistered' => [],
            'matched_payout_ids' => [],
        ]);

        $tax = $this->overview()['tax'];

        $this->assertSame('books', $tax['source']);
        $this->assertCount(2, $tax['rows']);
        $this->assertSame([131240, 41025], array_column($tax['rows'], 'amount'));
        $this->assertSame(28410, $tax['claim_back']);
        $this->assertSame('CAD', $tax['claim_back_currency']);
        $this->assertSame('October to December return', $tax['period_label']);
        $this->assertSame('2027-01-31', $tax['due_date']);
    }

    public function testBooksRowsKeepTheirOwnCurrency(): void
    {
        $this->summary([
            'generated_at' => '2026-12-21T10:00:00Z',
            'currency' => 'CAD',
            'registrations' => [
                ['agency_id' => 'ca-cra', 'agency_name' => 'Canada Revenue Agency', 'currency' => 'CAD', 'period_start' => '2026-12-01',
                 'period_end' => '2026-12-31', 'due_date' => '2027-01-31', 'collected' => 1000, 'claim_back' => 100],
                ['agency_id' => 'us-wa', 'agency_name' => 'Washington Department of Revenue', 'currency' => 'USD', 'period_start' => '2026-12-01',
                 'period_end' => '2026-12-31', 'due_date' => '2027-01-25', 'collected' => 2000, 'claim_back' => 0],
            ],
            'unregistered' => [],
            'matched_payout_ids' => [],
        ]);

        $tax = $this->overview()['tax'];

        $this->assertSame(['CAD', 'USD'], array_column($tax['rows'], 'currency'));
        $this->assertNull($tax['claim_back'], 'claim-backs in two currencies are not added together');
        $this->assertNull($tax['due_date'], 'agencies due on different days have no shared due date');
        $this->assertSame('December return', $tax['period_label']);
        $this->assertSame(['2027-01-31', '2027-01-25'], array_column($tax['rows'], 'due_date'));
    }

    public function testUnregisteredEstimate(): void
    {
        $this->order(500000, ['region' => 'BC', 'tax_charged' => 0, 'processed_on' => '2026-03-02']);
        $this->order(342000, ['region' => 'BC', 'tax_charged' => 0, 'processed_on' => '2026-11-20']);
        $this->order(900000, ['region' => 'BC', 'tax_charged' => 1]);
        $this->order(700000, ['region' => 'BC', 'tax_charged' => 0, 'processed_on' => '2025-12-31']);

        $places = shopify_unregistered_estimate($this->pdo, $this->shop(), 2026, self::RULES);

        $this->assertSame([[
            'name' => 'British Columbia',
            'total' => 842000,
            'currency' => 'CAD',
            'threshold' => 1000000,
            'threshold_text' => 'BC asks sellers to register for PST above CA$10,000.00.',
        ]], $places);
        $this->assertSame($places, $this->overview()['unregistered']);
    }

    public function testUnregisteredBelowHalfIsHidden(): void
    {
        $this->order(499999, ['region' => 'BC', 'tax_charged' => 0]);

        $this->assertSame([], shopify_unregistered_estimate($this->pdo, $this->shop(), 2026, self::RULES));
    }

    public function testThresholdInOtherCurrencyIsHidden(): void
    {
        $this->pdo->prepare("UPDATE shopify_shops SET currency = 'USD' WHERE id = ? AND environment = ?")->execute([$this->shopId, current_environment()]);
        $this->order(842000, ['region' => 'BC', 'tax_charged' => 0, 'currency' => 'USD']);

        $this->assertSame([], shopify_unregistered_estimate($this->pdo, $this->shop(), 2026, self::RULES));
    }

    public function testMissingRulesFileListsNothing(): void
    {
        $this->order(842000, ['region' => 'BC', 'tax_charged' => 0]);

        $this->assertSame([], shopify_unregistered_estimate($this->pdo, $this->shop(), 2026, PROJECT_ROOT . '/tests/Fixtures/Shopify/no-such-folder'));
    }

    public function testUnregisteredComesFromSummaryWhenThereIsOne(): void
    {
        $this->order(842000, ['region' => 'BC', 'tax_charged' => 0]);
        $this->summary([
            'generated_at' => '2026-12-21T10:00:00Z',
            'currency' => 'CAD',
            'registrations' => [],
            'unregistered' => [['name' => 'Washington', 'total' => 5000000, 'currency' => 'USD', 'threshold' => 10000000, 'threshold_text' => 'Register above US$100,000.']],
            'matched_payout_ids' => [],
        ]);

        $places = shopify_unregistered_estimate($this->pdo, $this->shop(), 2026, self::RULES);

        $this->assertSame(['Washington'], array_column($places, 'name'));
    }

    public function testMonthBoundsInShopTimeZone(): void
    {
        // 03:00 UTC on 1 December is still 30 November in Toronto.
        $this->order(1000, ['processed_on' => '2026-11-30']);
        $this->order(2000, ['processed_on' => '2026-12-01']);

        $overview = $this->overview(new DateTimeImmutable('2026-12-01T03:00:00Z'));

        $this->assertSame('November', $overview['month_label']);
        $this->assertSame(['amount' => 1000, 'orders' => 1], $overview['sales']);

        $this->assertSame(['amount' => 2000, 'orders' => 1], $this->overview(new DateTimeImmutable('2026-12-01T06:00:00Z'))['sales']);
    }

    public function testConnectionShowsCompanyAndLastSync(): void
    {
        $this->pdo->prepare(
            "INSERT INTO shopify_connections (environment, shop_id, token_hash, owner_identity_hash, company_uid, company_label, device_id)
             VALUES (?, ?, ?, ?, 'company-a8', 'Maple Candle Co.', 'a8-device')"
        )->execute([current_environment(), $this->shopId, hash('sha256', random_bytes(8)), hash('sha256', 'a8')]);
        $connectionId = (int) $this->pdo->lastInsertId();
        $this->pdo->prepare(
            "INSERT INTO shopify_import_batches (environment, shop_id, connection_id, public_id, idempotency_key, created_at)
             VALUES (?, ?, ?, ?, 'key-a8', NOW())"
        )->execute([current_environment(), $this->shopId, $connectionId, 'sib_' . bin2hex(random_bytes(12))]);

        $connection = $this->overview()['connection'];

        $this->assertSame('Maple Candle Co.', $connection['company_label']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', (string) $connection['last_sync']);
        $this->assertEqualsWithDelta(time(), strtotime((string) $connection['last_sync']), 60);
    }
}
