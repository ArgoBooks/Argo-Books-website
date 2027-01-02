<?php
declare(strict_types=1);

namespace Tests\Unit\Catchup;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/catch-up-bookkeeping/lib/tables.php';

final class ColumnsTest extends TestCase
{
    private const COLUMNS = ['header' => 0, 'date' => 0, 'desc' => 1, 'descs' => [1], 'type' => null, 'amount' => 2, 'debit' => null, 'credit' => null, 'balance' => null];

    #[DataProvider('styles_')]
    public function testTheDecimalStyleOfAColumnComesFromTheCellsOnlyOneReadingExplains(array $cells, string $expected): void
    {
        $this->assertSame($expected, cu_decimal_style($cells));
    }

    public static function styles_(): array
    {
        return [
            'dot cents' => [['12.50', '1,234.56', '-3.00'], 'dot'],
            'comma cents' => [['-1.200,00', '2.380,50', '-39,95', '500,00'], 'comma'],
            'one digit after a comma' => [['12,5', '3', '7,25'], 'comma'],
            'dots before three digits only' => [['1.234', '567', '2.000'], 'comma'],
            'commas before three digits only' => [['1,234', '567', '2,000'], 'dot'],
            'no separators' => [['12', '400', ''], 'dot'],
            'cents outweigh a thousands mark' => [['1.234', '12.50', '3.10'], 'dot'],
            'two dots' => [['1.234.567', '12'], 'comma'],
        ];
    }

    public function testAColumnWithCommaCentsReadsEveryCellThatWay(): void
    {
        $rows = [['Datum', 'Text', 'Betrag'], ['03.01.2026', 'Miete', '-1.234'], ['05.01.2026', 'Kunde', '12,5'], ['09.01.2026', 'Telekom', '-39,95']];

        $this->assertSame([-1234.0, 12.5, -39.95], array_column(cu_bank_rows($rows, self::COLUMNS)['lines'], 'amount'));
    }

    public function testACellOnItsOwnWithOneDigitAfterACommaIsCents(): void
    {
        $this->assertSame(12.5, cu_parse_amount('12,5'));
        $this->assertSame(1234.0, cu_parse_amount('1.234', 'comma'));
        $this->assertSame(1234.0, cu_parse_amount('1,234', 'dot'));
    }

    public function testATypeColumnIsIgnoredWhenTheAmountsAreAlreadySigned(): void
    {
        $rows = [['Date', 'Description', 'Type', 'Amount'], ['2026-02-01', 'Coffee', 'Sale', '-12.34'], ['2026-02-02', 'Payment Thank You', 'Payment', '500.00'], ['2026-02-03', 'Refund', 'Return', '5.00']];
        $columns = ['desc' => 1, 'descs' => [1], 'type' => 2, 'amount' => 3] + self::COLUMNS;

        $this->assertFalse(cu_amounts_unsigned(array_slice($rows, 1), 3));
        $this->assertSame([-12.34, 500.0, 5.0], array_column(cu_bank_rows($rows, $columns)['lines'], 'amount'));
    }

    public function testATypeColumnGivesUnsignedAmountsTheirDirection(): void
    {
        $rows = [['Date', 'Description', 'Type', 'Amount'], ['2026-02-01', 'Coffee beans', 'Debit', '300.00'], ['2026-02-03', 'Customer', 'Credit', '900.00']];
        $columns = ['desc' => 1, 'descs' => [1], 'type' => 2, 'amount' => 3] + self::COLUMNS;

        $this->assertTrue(cu_amounts_unsigned(array_slice($rows, 1), 3));
        $this->assertSame([-300.0, 900.0], array_column(cu_bank_rows($rows, $columns)['lines'], 'amount'));
    }

    public function testEveryRowFollowingTheBalanceIsAnExactFit(): void
    {
        $lines = array_map(fn($amount) => ['amount' => $amount], [100.0, -20.0, -30.0, 50.0, -10.0]);
        $balances = [100.0, 80.0, 50.0, 100.0, 90.0];

        $this->assertSame(['sign' => 'as_is', 'exact' => true], cu_balance_fit($lines, $balances));
        $this->assertSame(['sign' => 'as_is', 'exact' => true], cu_balance_fit(array_reverse($lines), array_reverse($balances)));
        $this->assertSame(['sign' => 'flipped', 'exact' => true], cu_balance_fit(array_map(fn($line) => ['amount' => -$line['amount']], $lines), $balances));
        $this->assertNull(cu_balance_fit($lines, [1.0, 7.0, 3.0, 9.0, 2.0]));
    }

    public function testAFileWhereMostRowsFollowTheBalanceGetsItsSignsButIsNotSaidToAddUp(): void
    {
        $rows = [['Date', 'Description', 'Amount', 'Balance']];
        $balance = 0.0;
        for ($i = 0; $i < 30; $i++) {
            $amount = $i % 3 === 0 ? 40.0 : -10.0;
            $balance += $amount;
            // One balance is printed wrong, so one row in thirty does not follow it.
            $rows[] = [sprintf('2026-01-%02d', $i + 1), "Line $i", number_format($amount, 2, '.', ''), number_format($balance + ($i === 20 ? 5.0 : 0.0), 2, '.', '')];
        }

        $read = cu_bank_rows($rows, ['balance' => 3] + self::COLUMNS);

        $this->assertFalse($read['balanced']);
        $this->assertTrue($read['bank_like']);
        $this->assertSame(40.0, $read['lines'][0]['amount']);
    }
}
