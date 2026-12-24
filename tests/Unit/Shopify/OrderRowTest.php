<?php
declare(strict_types=1);

namespace Tests\Unit\Shopify;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/shopify/lib/orders.php';

final class OrderRowTest extends TestCase
{
    private static function fixture(string $name): array
    {
        return json_decode((string) file_get_contents(PROJECT_ROOT . '/tests/Fixtures/Shopify/' . $name), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testOntarioOrder(): void
    {
        $row = shopify_order_row(self::fixture('order_ontario.json'), 'America/Toronto', false);
        $order = $row['order'];

        $this->assertSame('gid://shopify/Order/5001', $order['order_gid']);
        $this->assertSame('#1001', $order['name']);
        $this->assertSame('CAD', $order['currency']);
        $this->assertSame(10000, $order['subtotal']);
        $this->assertSame(1000, $order['shipping']);
        $this->assertSame(0, $order['discounts']);
        $this->assertSame(12430, $order['total']);
        $this->assertSame(1430, $order['tax']);
        $this->assertSame(390, $order['fees']);
        $this->assertSame(51, $order['fee_tax']);
        $this->assertSame('CA', $order['country']);
        $this->assertSame('ON', $order['region']);
        $this->assertSame(1, $order['tax_charged']);
        $this->assertSame(1, $order['counts']);
        $this->assertSame(0, $order['test']);
        $this->assertSame('PAID', $order['financial_status']);
        $this->assertSame('2026-12-10 15:00:00', $order['processed_at']);
        $this->assertSame('2026-12-10', $order['processed_on']);
        $this->assertSame('2026-12-10 15:05:00', $order['shopify_updated_at']);
        $this->assertNull($order['cancelled_at']);
        $this->assertSame([['title' => 'HST', 'rate_percent' => 13.0, 'amount' => 1430]], $row['taxes']);
        $this->assertSame([], $row['refunds']);
    }

    public function testProcessedOnUsesShopTimeZone(): void
    {
        $order = self::fixture('order_ontario.json');
        $order['processedAt'] = '2026-12-01T04:30:00Z';

        $row = shopify_order_row($order, 'America/Toronto', false)['order'];

        $this->assertSame('2026-11-30', $row['processed_on']);
        $this->assertSame('2026-12-01 04:30:00', $row['processed_at']);
    }

    public function testQuebecOrderKeepsBothTaxLines(): void
    {
        $row = shopify_order_row(self::fixture('order_quebec.json'), 'America/Toronto', false);

        $this->assertSame([
            ['title' => 'GST', 'rate_percent' => 5.0, 'amount' => 500],
            ['title' => 'QST', 'rate_percent' => 9.975, 'amount' => 998],
        ], $row['taxes']);
        $this->assertSame(1498, $row['order']['tax']);
        // No shipping address, so the place comes from the billing address.
        $this->assertSame('CA', $row['order']['country']);
        $this->assertSame('QC', $row['order']['region']);
    }

    public function testTestOrderCountsOnlyOnSandbox(): void
    {
        $order = self::fixture('order_test.json');

        $this->assertSame(0, shopify_order_row($order, 'America/Toronto', false)['order']['counts']);
        $this->assertSame(1, shopify_order_row($order, 'America/Toronto', true)['order']['counts']);
        $this->assertSame(1, shopify_order_row($order, 'America/Toronto', false)['order']['test']);
    }

    public function testVoidedOrderDoesNotCount(): void
    {
        $row = shopify_order_row(self::fixture('order_voided.json'), 'America/New_York', true)['order'];

        $this->assertSame(0, $row['counts']);
        $this->assertSame(0, $row['tax_charged']);
        $this->assertSame('2026-12-13 10:00:00', $row['cancelled_at']);
    }

    public function testRefundedStatusesCount(): void
    {
        $order = self::fixture('order_ontario.json');
        foreach (['PAID' => 1, 'PARTIALLY_PAID' => 1, 'PARTIALLY_REFUNDED' => 1, 'REFUNDED' => 1, 'PENDING' => 0, 'AUTHORIZED' => 0, 'EXPIRED' => 0] as $status => $counts) {
            $order['displayFinancialStatus'] = $status;
            $this->assertSame($counts, shopify_order_row($order, 'America/Toronto', false)['order']['counts'], $status);
        }
    }

    public function testRefundTaxAddsLinesShippingAndAdjustments(): void
    {
        $order = self::fixture('order_ontario.json');
        $order['displayFinancialStatus'] = 'PARTIALLY_REFUNDED';
        $order['totalRefundedSet'] = ['shopMoney' => ['amount' => '67.8', 'currencyCode' => 'CAD']];
        $order['refunds'] = [[
            'id' => 'gid://shopify/Refund/9001',
            'processedAt' => '2026-12-01T03:00:00Z',
            'totalRefundedSet' => ['shopMoney' => ['amount' => '67.8']],
            'refundLineItems' => ['nodes' => [['totalTaxSet' => ['shopMoney' => ['amount' => '6.5']]]]],
            'refundShippingLines' => ['nodes' => [['taxAmountSet' => ['shopMoney' => ['amount' => '1.3']]]]],
            'orderAdjustments' => ['nodes' => [['taxAmountSet' => ['shopMoney' => ['amount' => '-0.1']]]]],
        ]];

        $row = shopify_order_row($order, 'America/Toronto', false);

        $this->assertSame(6780, $row['order']['refunded']);
        $this->assertSame([
            ['refund_gid' => 'gid://shopify/Refund/9001', 'created_on' => '2026-11-30', 'amount' => 6780, 'tax' => 770],
        ], $row['refunds']);
    }

    public function testSingleRefundWithoutTaxDetailHasUnknownTax(): void
    {
        $order = self::fixture('order_ontario.json');
        $order['currentTotalTaxSet'] = ['shopMoney' => ['amount' => '7.8', 'currencyCode' => 'CAD']];
        $order['refunds'] = [['id' => 'gid://shopify/Refund/9002', 'processedAt' => '2026-12-11T15:00:00Z', 'totalRefundedSet' => ['shopMoney' => ['amount' => '56.5']]]];

        $this->assertNull(shopify_order_row($order, 'America/Toronto', false)['refunds'][0]['tax']);
    }

    public function testGiftCardLinesAreLeftOutOfTheSale(): void
    {
        $order = self::fixture('order_ontario.json');
        $order['subtotalPriceSet'] = ['shopMoney' => ['amount' => '150.0', 'currencyCode' => 'CAD']];
        $order['totalPriceSet'] = ['shopMoney' => ['amount' => '174.3', 'currencyCode' => 'CAD']];
        $order['lineItems'] = ['pageInfo' => ['hasNextPage' => false], 'nodes' => [
            ['id' => 'gid://shopify/LineItem/1', 'isGiftCard' => false, 'originalTotalSet' => ['shopMoney' => ['amount' => '100.0']], 'discountAllocations' => []],
            ['id' => 'gid://shopify/LineItem/2', 'isGiftCard' => true, 'originalTotalSet' => ['shopMoney' => ['amount' => '50.0']], 'discountAllocations' => []],
        ]];

        $row = shopify_order_row($order, 'America/Toronto', false)['order'];

        $this->assertSame(10000, $row['subtotal']);
        $this->assertSame(12430, $row['total']);
        $this->assertSame(1430, $row['tax']);
        $this->assertSame(1, $row['counts']);
    }

    public function testOrderOfOnlyGiftCardsDoesNotCount(): void
    {
        $order = self::fixture('order_ontario.json');
        $order['subtotalPriceSet'] = ['shopMoney' => ['amount' => '50.0', 'currencyCode' => 'CAD']];
        $order['totalShippingPriceSet'] = ['shopMoney' => ['amount' => '0.0', 'currencyCode' => 'CAD']];
        $order['totalTaxSet'] = ['shopMoney' => ['amount' => '0.0', 'currencyCode' => 'CAD']];
        $order['totalPriceSet'] = ['shopMoney' => ['amount' => '50.0', 'currencyCode' => 'CAD']];
        $order['taxLines'] = [];
        $order['lineItems'] = ['pageInfo' => ['hasNextPage' => false], 'nodes' => [
            ['id' => 'gid://shopify/LineItem/2', 'isGiftCard' => true, 'originalTotalSet' => ['shopMoney' => ['amount' => '50.0']], 'discountAllocations' => []],
        ]];

        $row = shopify_order_row($order, 'America/Toronto', false)['order'];
        $this->assertSame(0, $row['counts']);
        $this->assertSame(0, $row['subtotal']);
        $this->assertSame(0, $row['total']);

        // A line list cut short cannot show that nothing but gift cards was sold.
        $order['lineItems']['pageInfo']['hasNextPage'] = true;
        $this->assertSame(1, shopify_order_row($order, 'America/Toronto', false)['order']['counts']);
    }

    public function testSeveralRefundsWithoutTaxDetailHaveUnknownTax(): void
    {
        $order = self::fixture('order_ontario.json');
        $order['currentTotalTaxSet'] = ['shopMoney' => ['amount' => '7.8', 'currencyCode' => 'CAD']];
        $order['refunds'] = [
            ['id' => 'gid://shopify/Refund/9003', 'processedAt' => '2026-12-11T15:00:00Z', 'totalRefundedSet' => ['shopMoney' => ['amount' => '20']]],
            ['id' => 'gid://shopify/Refund/9004', 'processedAt' => '2026-12-12T15:00:00Z', 'totalRefundedSet' => ['shopMoney' => ['amount' => '36.5']]],
        ];

        $refunds = shopify_order_row($order, 'America/Toronto', false)['refunds'];

        $this->assertNull($refunds[0]['tax']);
        $this->assertNull($refunds[1]['tax']);
    }

    public function testFeeInAnotherCurrencyIsUnknown(): void
    {
        $order = self::fixture('order_ontario.json');
        $order['transactions'][1]['fees'][0]['amount']['currencyCode'] = 'USD';

        $row = shopify_order_row($order, 'America/Toronto', false)['order'];

        $this->assertNull($row['fees']);
        $this->assertNull($row['fee_tax']);
    }

    public function testZeroDecimalCurrency(): void
    {
        $this->assertSame(1500, shopify_minor('1500', 'JPY'));
        $this->assertSame(1500, shopify_minor('1500.0', 'JPY'));
        $this->assertSame(12430, shopify_minor('124.3', 'CAD'));
        $this->assertSame(51, shopify_minor('0.51', 'CAD'));
        $this->assertSame(-390, shopify_minor('-3.9', 'CAD'));
        $this->assertSame(1001, shopify_minor('10.005', 'USD'));
    }

    public function testPlaceAndDateHelpers(): void
    {
        $this->assertSame(['country' => 'CA', 'region' => 'ON'], shopify_order_place(['countryCodeV2' => 'CA', 'provinceCode' => 'ON'], ['countryCodeV2' => 'US', 'provinceCode' => 'NY']));
        $this->assertSame(['country' => 'US', 'region' => 'NY'], shopify_order_place(null, ['countryCodeV2' => 'US', 'provinceCode' => 'NY']));
        $this->assertSame(['country' => null, 'region' => null], shopify_order_place(null, null));
        $this->assertSame('2026-11-30', shopify_shop_date('2026-12-01T04:30:00Z', 'America/Toronto'));
    }
}
