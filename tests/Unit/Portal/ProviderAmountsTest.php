<?php
declare(strict_types=1);

namespace Tests\Unit\Portal;

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../api/portal/_provider_amounts.php';

/**
 * Stripe and Square charge yen and the other zero-decimal currencies in whole units, so the
 * hundredths this site keeps have to be converted, or a customer is charged 100 times the invoice.
 */
final class ProviderAmountsTest extends TestCase
{
    public function test_yen_is_charged_in_whole_yen(): void
    {
        $this->assertSame(5000, provider_amount_from_hundredths(500000, 'jpy'));
    }

    public function test_dollars_are_charged_in_cents(): void
    {
        $this->assertSame(12345, provider_amount_from_hundredths(12345, 'USD'));
    }

    public function test_a_yen_refund_reported_by_square_reads_as_yen(): void
    {
        $this->assertSame(5000.0, provider_amount_to_major(5000, 'JPY'));
        $this->assertSame(500000, provider_amount_to_hundredths(5000, 'JPY'));
    }

    public function test_a_dollar_payment_reported_by_square_reads_as_dollars(): void
    {
        $this->assertSame(123.45, provider_amount_to_major(12345, 'USD'));
        $this->assertSame(12345, provider_amount_to_hundredths(12345, 'USD'));
    }
}
