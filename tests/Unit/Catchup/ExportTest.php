<?php
declare(strict_types=1);

namespace Tests\Unit\Catchup;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/catch-up-bookkeeping/lib/jobs.php';
require_once PROJECT_ROOT . '/catch-up-bookkeeping/lib/read.php';
require_once PROJECT_ROOT . '/catch-up-bookkeeping/lib/export.php';

final class ExportTest extends TestCase
{
    /** Finished books from [date, description, amount, type, category, payee] rows, with an optional receipt on the first. */
    private static function books(array $rows, ?array $receipt = null): array
    {
        $lines = [];
        foreach ($rows as $i => [$date, $desc, $amount, $type, $category, $payee]) {
            $lines[] = ['id' => $i + 1, 'date' => $date, 'desc' => $desc, 'amount' => $amount, 'file' => 0, 'account' => 'Visa 4821', 'card' => true,
                'kind' => 'statement', 'type' => $type, 'category' => $category, 'payee' => $payee, 'sure' => true, 'flags' => []];
        }
        if ($receipt !== null) {
            $lines[0]['receipt'] = $receipt;
        }
        return [
            'currency' => 'CAD', 'business' => '', 'sorted' => true, 'todo' => [], 'rules' => [], 'lines' => $lines, 'receipts' => [],
            'files' => [['name' => 'visa-2026-01.pdf', 'kind' => 'statement', 'status' => 'done', 'account' => 'Visa 4821', 'lines' => count($lines),
                'duplicates' => 0, 'check' => 'balanced', 'message' => '']],
        ];
    }

    private static function sample(): array
    {
        return self::books([
            ['2026-01-03', 'STAPLES 00114', -56.5, 'expense', 'Supplies', 'Staples'],
            ['2026-01-04', 'SHOPIFY PAYOUT', 1000.0, 'income', 'Sales', 'Shopify'],
            ['2026-01-05', 'STAPLES REFUND', 20.0, 'expense', 'Supplies', 'Staples'],
            ['2026-01-06', 'REFUND TO CUSTOMER', -30.0, 'income', 'Sales', ''],
            ['2026-01-07', 'TO SAVINGS', -500.0, 'transfer', 'Transfer', ''],
            ['2026-02-08', 'CHEQUE 12', -75.0, 'review', 'Needs a look', ''],
        ], ['supplier' => 'Staples', 'date' => '2026-01-03', 'total' => 56.5, 'tax' => 6.5, 'method' => 'Credit Card', 'summary' => 'Ink']);
    }

    private static function sheet(string $xlsx, string $part): string
    {
        $path = tempnam(sys_get_temp_dir(), 'cu');
        file_put_contents($path, $xlsx);
        $zip = new \ZipArchive();
        $zip->open($path);
        $xml = (string) $zip->getFromName($part);
        $zip->close();
        unlink($path);
        return $xml;
    }

    public function testTheWorkbookHasEverySheetAndTheSummaryMatchesTheBooks(): void
    {
        $book = cu_books_workbook(self::sample());

        $this->assertSame(['Summary', 'By month', 'By category', 'Transactions', 'Needs a look', 'Files'], array_keys($book));
        $summary = array_column($book['Summary']['rows'], 1, 0);
        // A refund comes off the side it belongs to: 1000 less 30 in, 56.50 less 20 out.
        $this->assertSame(970.0, $summary['Money in (income)']);
        $this->assertSame(36.5, $summary['Money out (expenses)']);
        $this->assertSame(933.5, $summary['Profit']);
        $this->assertSame(500.0, $summary['Moved between your own accounts']);
        $this->assertCount(6, $book['Transactions']['rows']);
        $this->assertSame(['CHEQUE 12'], array_column($book['Needs a look']['rows'], 1));
    }

    public function testATransactionRowSplitsMoneyInAndOutAndCarriesItsReceipt(): void
    {
        $books = self::sample();

        $spent = cu_export_row($books['lines'][0], $books['files']);
        $earned = cu_export_row($books['lines'][1], $books['files']);

        $this->assertSame(['2026-01-03', 'STAPLES 00114', 'Staples', 'Visa 4821', 'Expense', 'Supplies', '', 56.5, 6.5, 'Receipt attached', 'visa-2026-01.pdf'], $spent);
        $this->assertSame([1000.0, ''], [$earned[6], $earned[7]]);
    }

    public function testTheWorkbookIsARealExcelFile(): void
    {
        $xlsx = cu_books_xlsx(self::sample());

        $this->assertStringStartsWith("PK\x03\x04", $xlsx);
        $this->assertStringContainsString('Summary', self::sheet($xlsx, 'xl/workbook.xml'));
        $this->assertStringContainsString('Needs a look', self::sheet($xlsx, 'xl/workbook.xml'));
    }

    public function testTextThatASpreadsheetWouldRunAsAFormulaIsQuotedInTheCsv(): void
    {
        $books = self::books([['2026-01-03', '=HYPERLINK("http://bad.example","click")', -5.0, 'expense', 'Other', '+1 800 555 0100']]);

        $csv = cu_books_csv($books);
        $rows = array_map(fn($line) => str_getcsv($line, ',', '"', ''), explode("\n", trim(substr($csv, 3))));

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertSame("'=HYPERLINK(\"http://bad.example\",\"click\")", $rows[1][1]);
        $this->assertSame("'+1 800 555 0100", $rows[1][2]);
        $this->assertSame('-5.00', $rows[1][6]);
    }

    public function testTheArgoFileHoldsOnlyIncomeAndExpensesWithEveryAmountPositive(): void
    {
        $book = cu_argo_workbook(self::sample());

        $this->assertSame(['Suppliers', 'Customers', 'Products', 'Expenses', 'Revenue'], array_keys($book));
        $this->assertSame([['SUP-001', 'Staples']], array_map(fn($r) => array_slice($r, 0, 2), $book['Suppliers']['rows']));
        $this->assertSame([['CUS-001', 'Shopify']], array_map(fn($r) => array_slice($r, 0, 2), $book['Customers']['rows']));

        $expense = array_combine($book['Expenses']['headers'], $book['Expenses']['rows'][0]);
        $this->assertSame(['2026-01-03', 'SUP-001', 'Staples', 'Supplies', 50.0, 6.5, 56.5, 'STAPLES 00114', 'CreditCard', 'CAD'],
            [$expense['Date'], $expense['Supplier ID'], $expense['Supplier Name'], $expense['Product'], $expense['Unit Price'], $expense['Tax'], $expense['Total'],
                $expense['Reference'], $expense['Payment Method'], $expense['Currency']]);

        // Money back from a supplier is entered as income, and money back to a customer as an expense, so no amount is negative.
        $this->assertSame(['Supplies', 'Refunds given'], array_column($book['Expenses']['rows'], 4));
        $this->assertSame(['Sales', 'Refunds received'], array_column($book['Revenue']['rows'], 5));
        foreach ([...$book['Expenses']['rows'], ...$book['Revenue']['rows']] as $row) {
            $this->assertGreaterThan(0, $row[array_search('Total', count($row) === 17 ? $book['Expenses']['headers'] : $book['Revenue']['headers'], true)]);
        }
    }

    public function testTheArgoFileAddsUpToTheSameProfitAsTheBooks(): void
    {
        $books = self::sample();
        $book = cu_argo_workbook($books);

        $out = array_sum(array_column($book['Expenses']['rows'], 9));
        $in = array_sum(array_column($book['Revenue']['rows'], 10));

        $this->assertEqualsWithDelta(cu_summary($books)['profit'], $in - $out, 0.001);
    }

    public function testEveryCategoryBecomesAProductTheAppCanFileUnder(): void
    {
        $products = cu_argo_workbook(self::sample())['Products'];

        $rows = array_map(fn($row) => array_combine($products['headers'], $row), $products['rows']);
        $this->assertSame(
            [['Supplies', 'Expenses', 'Supplies'], ['Sales', 'Revenue', 'Sales'], ['Refunds received', 'Revenue', 'Other income'], ['Refunds given', 'Expenses', 'Other']],
            array_map(fn($r) => [$r['Name'], $r['Type'], $r['Category Name']], $rows)
        );
        $this->assertSame(['Service'], array_values(array_unique(array_column($rows, 'Item Type'))));
    }

    public function testBooksWithNoIncomeLeaveTheRevenueSheetsOut(): void
    {
        $book = cu_argo_workbook(self::books([['2026-01-03', 'RENT', -900.0, 'expense', 'Rent', '']]));

        $this->assertSame(['Products', 'Expenses'], array_keys($book));
    }

    public function testADownloadIsNamedForTheMonthsItCovers(): void
    {
        $this->assertSame('books-2026-01-to-2026-02', cu_export_name(self::sample(), 'books'));
        $this->assertSame('books-2026-01', cu_export_name(self::books([['2026-01-03', 'RENT', -900.0, 'expense', 'Rent', '']]), 'books'));
        $this->assertSame('books', cu_export_name(self::books([]), 'books'));
    }

    public function testTheSampleBooksExportCleanly(): void
    {
        $sample = json_decode((string) file_get_contents(PROJECT_ROOT . '/catch-up-bookkeeping/fixtures/sample-books.json'), true);

        $argo = cu_argo_workbook($sample);
        $in = array_sum(array_column($argo['Revenue']['rows'], 10));
        $out = array_sum(array_column($argo['Expenses']['rows'], 9));

        $this->assertEqualsWithDelta(cu_summary($sample)['profit'], $in - $out, 0.01);
        $this->assertStringStartsWith("PK\x03\x04", cu_argo_xlsx($sample));
        $this->assertCount(count($sample['lines']), cu_books_workbook($sample)['Transactions']['rows']);
    }
}
