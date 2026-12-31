<?php
declare(strict_types=1);

namespace Tests\Unit\Currency;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The payment portal and its emails show rupees in lakh and crore groups, as an Indian GST
 * invoice prints them, and every other currency exactly as number_format() always has.
 */
final class CurrencyNumberFormatTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../../shared/currencies.php';
    }

    /** @return array<string,array{0:float,1:string}> */
    public static function rupeeProvider(): array
    {
        return [
            'zero'                     => [0.0, '0.00'],
            'paise only'               => [0.5, '0.50'],
            'hundreds need no comma'   => [999.0, '999.00'],
            'thousand'                 => [1000.0, '1,000.00'],
            'ten thousand'             => [42480.0, '42,480.00'],
            'one lakh'                 => [100000.0, '1,00,000.00'],
            'lakhs'                    => [125000.0, '1,25,000.00'],
            'ten lakh'                 => [1000000.0, '10,00,000.00'],
            'one crore'                => [10000000.0, '1,00,00,000.00'],
            'crore with paise'         => [12345678.9, '1,23,45,678.90'],
            'hundred crore'            => [1000000000.0, '1,00,00,00,000.00'],
            'rounds up into a group'   => [99999.999, '1,00,000.00'],
            'negative lakhs'           => [-125000.0, '-1,25,000.00'],
            'negative crore'           => [-12345678.9, '-1,23,45,678.90'],
            'negative under a rupee'   => [-0.25, '-0.25'],
            'rounds to zero unsigned'  => [-0.001, '0.00'],
        ];
    }

    #[DataProvider('rupeeProvider')]
    public function test_rupees_group_in_lakhs_and_crores(float $amount, string $expected): void
    {
        $this->assertSame($expected, argo_currency_number_format($amount, 'INR'));
    }

    /** @return array<string,array{0:float,1:string}> */
    public static function otherCurrencyProvider(): array
    {
        return [
            'USD'          => [125000.0, 'USD'],
            'CAD crore'    => [12345678.9, 'CAD'],
            'EUR negative' => [-12345678.9, 'EUR'],
            'JPY'          => [1234.5, 'JPY'],
            'GBP zero'     => [0.0, 'GBP'],
            'unknown code' => [100000.0, 'XYZ'],
        ];
    }

    #[DataProvider('otherCurrencyProvider')]
    public function test_other_currencies_keep_number_format(float $amount, string $code): void
    {
        $this->assertSame(number_format($amount, 2), argo_currency_number_format($amount, $code));
    }

    public function test_dollars_group_in_thousands(): void
    {
        $this->assertSame('12,345,678.90', argo_currency_number_format(12345678.9, 'USD'));
    }
}
