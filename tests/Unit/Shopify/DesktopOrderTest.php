<?php
declare(strict_types=1);

namespace Tests\Unit\Shopify;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/shopify/lib/desktop_api.php';

final class DesktopOrderTest extends TestCase
{
    private static function fixture(): array
    {
        return json_decode((string) file_get_contents(PROJECT_ROOT . '/tests/Fixtures/Shopify/order_detail_bc.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testBcOrderShape(): void
    {
        $order = shopify_desktop_order(self::fixture(), 'America/Vancouver');

        $this->assertSame('gid://shopify/Order/7001', $order['id']);
        $this->assertSame('#1042', $order['name']);
        $this->assertSame('2026-11-30', $order['processed_on']);
        $this->assertSame('CAD', $order['currency']);
        $this->assertFalse($order['taxes_included']);
        $this->assertSame('Jane Doe', $order['customer_name']);
        $this->assertSame('CA', $order['country']);
        $this->assertSame('BC', $order['region']);
        $this->assertSame(6000, $order['subtotal']);
        $this->assertSame(500, $order['discount']);
        $this->assertSame(1000, $order['shipping']);
        $this->assertSame(770, $order['tax']);
        $this->assertSame(7770, $order['total']);

        $this->assertCount(2, $order['lines']);
        $this->assertSame([
            'title' => 'Maple Mug',
            'variant_title' => 'Large / Red',
            'sku' => 'MUG-01',
            'quantity' => 2,
            'unit_price' => 2000,
            'discount' => 0,
            'tax_lines' => [
                ['title' => 'GST', 'rate_percent' => 5.0, 'amount' => 200],
                ['title' => 'PST', 'rate_percent' => 7.0, 'amount' => 280],
            ],
        ], $order['lines'][0]);
        $this->assertNull($order['lines'][1]['sku']);
        $this->assertNull($order['lines'][1]['variant_title']);
        $this->assertSame(500, $order['lines'][1]['discount']);
        $this->assertSame(1, $order['lines'][1]['quantity']);
        $this->assertCount(2, $order['lines'][1]['tax_lines']);

        $this->assertSame([['title' => 'GST', 'rate_percent' => 5.0, 'amount' => 50]], $order['shipping_tax_lines']);
        $this->assertSame([['amount' => 255, 'tax' => 13]], $order['fees']);
        $this->assertFalse($order['fees_unknown']);

        $sum = 0;
        foreach ($order['lines'] as $line) {
            foreach ($line['tax_lines'] as $taxLine) {
                $sum += $taxLine['amount'];
            }
        }
        foreach ($order['shipping_tax_lines'] as $taxLine) {
            $sum += $taxLine['amount'];
        }
        $this->assertSame($order['tax'], $sum);
    }

    public function testLineFieldsKeepTheirSeparators(): void
    {
        $fields = shopify_desktop_line_fields();
        $this->assertStringContainsString(" variantTitle ", $fields);
        $this->assertStringContainsString(" quantity ", $fields);
        $this->assertStringContainsString(" originalUnitPriceSet {", $fields);
    }

    public function testRatePercentIsANumberInJson(): void
    {
        $json = json_encode(shopify_desktop_order(self::fixture(), 'America/Vancouver'));

        $this->assertMatchesRegularExpression('/"rate_percent":5(\.0)?,/', $json);
        $this->assertStringContainsString('"quantity":2,', $json);
    }

    public function testFeeInAnotherCurrencyIsLeftOut(): void
    {
        $order = self::fixture();
        $order['transactions'][0]['fees'][] = [
            'amount' => ['amount' => '1.00', 'currencyCode' => 'USD'],
            'taxAmount' => ['amount' => '0.00', 'currencyCode' => 'USD'],
        ];

        $shaped = shopify_desktop_order($order, 'America/Vancouver');

        $this->assertSame([['amount' => 255, 'tax' => 13]], $shaped['fees']);
        $this->assertTrue($shaped['fees_unknown']);
    }

    public function testCustomerNameFallsBackToShippingAddress(): void
    {
        $order = self::fixture();
        $order['billingAddress'] = null;
        $order['shippingAddress']['name'] = '  Sam Lee ';

        $this->assertSame('Sam Lee', shopify_desktop_order($order, 'America/Vancouver')['customer_name']);

        $order['shippingAddress'] = null;
        $shaped = shopify_desktop_order($order, 'America/Vancouver');
        $this->assertNull($shaped['customer_name']);
        $this->assertNull($shaped['country']);
        $this->assertNull($shaped['region']);
    }
}
