<?php
declare(strict_types=1);

namespace Tests\Unit\Shopify;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/shopify/lib/payouts.php';

final class PayoutRowTest extends TestCase
{
    public function testPaidPayout(): void
    {
        $row = shopify_payout_row([
            'id' => 'gid://shopify/ShopifyPaymentsPayout/88001',
            'legacyResourceId' => '88001',
            // 02:30 UTC on 1 December is still 30 November in Toronto.
            'issuedAt' => '2026-12-01T02:30:00Z',
            'status' => 'PAID',
            'net' => ['amount' => '1980.40', 'currencyCode' => 'CAD'],
            'transactionType' => 'DEPOSIT',
        ], 'America/Toronto');

        $this->assertSame('gid://shopify/ShopifyPaymentsPayout/88001', $row['payout_gid']);
        $this->assertSame(88001, $row['legacy_id']);
        $this->assertSame('paid', $row['status']);
        $this->assertSame(198040, $row['net']);
        $this->assertSame('CAD', $row['currency']);
        $this->assertSame('2026-12-01 02:30:00', $row['issued_at']);
        $this->assertSame('2026-11-30', $row['issued_on']);
    }
}
