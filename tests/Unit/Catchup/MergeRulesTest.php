<?php
declare(strict_types=1);

namespace Tests\Unit\Catchup;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/catch-up-bookkeeping/lib/read.php';
require_once PROJECT_ROOT . '/catch-up-bookkeeping/lib/books.php';

final class MergeRulesTest extends TestCase
{
    protected function tearDown(): void
    {
        cu_ai_fake(null);
    }

    private static function statement(string $name, string $account, array $rows, ?string $currency = 'CAD', int $id = 0, int $paid = 0): array
    {
        $detail = cu_result('statement', 'done');
        $detail['account'] = $account;
        $detail['currency'] = $currency;
        foreach ($rows as [$date, $desc, $amount]) {
            $detail['lines'][] = ['date' => $date, 'desc' => $desc, 'amount' => $amount];
        }
        return ['id' => $id, 'name' => $name, 'kind' => 'statement', 'status' => 'done', 'detail' => $detail, 'paid_for' => $paid];
    }

    private static function receipt(string $name, string $supplier, string $date, float $total, string $method = 'Credit Card'): array
    {
        $detail = cu_result('receipt', 'done');
        $detail['receipt'] = ['supplier' => $supplier, 'date' => $date, 'total' => $total, 'tax' => 0.0, 'method' => $method, 'summary' => 'Things'];
        return ['name' => $name, 'kind' => 'receipt', 'status' => 'done', 'detail' => $detail];
    }

    /** Answers every sorting question with the same expense, after failing the first $failures calls. */
    private static function model(int $failures = 0): void
    {
        cu_ai_fake(function (string $op, array $request) use (&$failures): ?string {
            if ($failures-- > 0) {
                return null;
            }
            preg_match_all('/^(\d+) \| /m', $request['user'], $rows);
            return json_encode(['items' => array_map(fn($n) => ['n' => (int) $n, 'type' => 'expense', 'category' => 'Supplies', 'payee' => '', 'sure' => true], $rows[1])]);
        });
    }

    private static function sort(array $books): array
    {
        $steps = 0;
        while (!$books['sorted'] && $steps++ < 20) {
            $books = cu_sort_step($books);
        }
        return $books;
    }

    public function testTheBooksTakeTheCurrencyMostLinesArePrintedIn(): void
    {
        $this->assertSame(['currency' => 'CAD', 'source' => 'found'], cu_pick_currency(['USD' => 3, 'CAD' => 10], null));
        $this->assertSame(['currency' => CU_GUESS_CURRENCY, 'source' => 'guess'], cu_pick_currency([], null));
        $this->assertSame(['currency' => 'EUR', 'source' => 'chosen'], cu_pick_currency(['CAD' => 10], 'EUR'));
    }

    public function testFilesThatPrintNoCurrencyAreShownInTheOwnersPick(): void
    {
        $export = self::statement('export.csv', 'export', [['2026-01-03', 'STAPLES', -40.0]], null);

        $this->assertSame(['USD', 'guess'], array_values(array_intersect_key(cu_merge_files([$export], ''), ['currency' => 1, 'currency_source' => 1])));
        $this->assertSame(['GBP', 'chosen'], array_values(array_intersect_key(cu_merge_files([$export], '', [], 'GBP'), ['currency' => 1, 'currency_source' => 1])));
    }

    public function testLinesInASecondCurrencyAreFlaggedAndLeftOutOfTheTotals(): void
    {
        self::model();
        $books = self::sort(cu_merge_files([
            self::statement('cad.pdf', 'Chequing 4821', [['2026-01-03', 'STAPLES', -40.0], ['2026-01-04', 'RENT', -900.0]], 'CAD'),
            self::statement('usd.pdf', 'USD account 7710', [['2026-01-05', 'ADOBE', -55.0]], 'USD'),
        ], ''));

        $summary = cu_summary($books);

        $this->assertSame('CAD', $summary['currency']);
        $this->assertSame(940.0, $summary['expenses']);
        $this->assertSame(1, $summary['counts']['foreign']);
        $this->assertSame(['USD'], $summary['foreign_currencies']);
        $adobe = array_values(array_filter($books['lines'], fn($line) => $line['desc'] === 'ADOBE'))[0];
        $this->assertSame('USD', cu_public_line($adobe, 'CAD')['currency']);
    }

    public function testACashReceiptInSomeDollarIsCountedInDollarBooks(): void
    {
        self::model();
        $usd = self::receipt('market.jpg', 'Saturday Market', '2026-06-06', 45.0, 'Cash');
        $usd['detail']['currency'] = 'USD';
        $eur = self::receipt('paris.jpg', 'Cafe de Flore', '2026-06-07', 12.0, 'Cash');
        $eur['detail']['currency'] = 'EUR';

        $books = self::sort(cu_merge_files([self::statement('chq.pdf', 'Chequing 4821', [['2026-06-01', 'RENT', -900.0]], 'CAD'), $usd, $eur], ''));
        $summary = cu_summary($books);

        $this->assertSame(945.0, $summary['expenses']);
        $this->assertSame(['EUR'], $summary['foreign_currencies']);
    }

    public function testASecondCopyOfAReceiptIsCountedOnce(): void
    {
        $books = cu_merge_files([
            self::statement('visa.pdf', 'Visa 4521', [['2026-03-05', 'STAPLES 00114', -56.5]]),
            self::receipt('staples.jpg', 'Staples', '2026-03-04', 56.5),
            self::receipt('staples-again.jpg', 'STAPLES', '2026-03-04', 56.5),
        ], '');

        $this->assertCount(1, $books['lines']);
        $this->assertTrue($books['files'][2]['repeat'] ?? false);
        $this->assertSame(1, cu_summary($books)['counts']['receipts_repeated']);
    }

    public function testAnInvoiceWithNoBankLineNeedsALookAndIsNotCounted(): void
    {
        self::model();
        $books = self::sort(cu_merge_files([
            self::statement('chq.pdf', 'Chequing 4821', [['2026-03-05', 'RENT', -900.0]]),
            self::receipt('invoice.pdf', 'Green Coffee Co', '2026-03-01', 1200.0, 'Bank transfer'),
        ], ''));

        $invoice = array_values(array_filter($books['lines'], fn($line) => $line['kind'] === 'receipt'))[0];
        $summary = cu_summary($books);

        $this->assertSame('review', $invoice['type']);
        $this->assertContains('not_cash', $invoice['flags']);
        $this->assertSame(900.0, $summary['expenses']);
        $this->assertSame(1, $summary['counts']['receipts_review']);
    }

    public function testAnAccountIsKnownByItsNameOrTheLastDigitsOfItsNumber(): void
    {
        $this->assertTrue(cu_same_account('VISA ****4521', ['Business Visa 4521']));
        $this->assertTrue(cu_same_account('Chequing', ['chequing']));
        $this->assertFalse(cu_same_account('Savings 9911', ['Chequing 4821']));
        // A year in a name is not the end of an account number, and months, dates and words for the file do not name the account.
        $this->assertSame(['label:chequing'], cu_account_marks('Chequing statement March 2026'));
        $this->assertFalse(cu_same_account('Savings 2026', ['Chequing 2026']));
        $this->assertTrue(cu_same_account('chequing-2026-02', ['chequing-2026-01']));
        $this->assertSame([], cu_account_marks('export (1)'));
    }

    public function testAPaidJobTurnsAwayAFileForAnotherAccount(): void
    {
        $files = [
            self::statement('jan.pdf', 'Chequing 4821', [['2026-01-03', 'RENT', -900.0]], 'CAD', 1, 1),
            self::statement('feb.pdf', 'Chequing ****4821', [['2026-02-03', 'RENT', -900.0]], 'CAD', 2),
            self::statement('other.pdf', 'Savings 9911', [['2026-02-04', 'INTEREST', 1.0]], 'CAD', 3),
        ];

        $checked = cu_refuse_other_accounts($files);

        $this->assertSame([3], $checked['refused']);
        $this->assertSame(['done', 'done', 'skipped'], array_column($checked['files'], 'status'));
        $this->assertSame([], $checked['files'][2]['detail']['lines']);
    }

    public function testABusySortingServiceIsAskedAgainBeforeKeywordsAreUsed(): void
    {
        self::model(2);
        $books = cu_merge_files([self::statement('visa.pdf', 'Visa 4521', [['2026-01-03', 'POSTAGE', -12.0]])], '');

        $books = cu_sort_step($books);
        $this->assertFalse($books['sorted']);
        $this->assertGreaterThan(0, $books['wait']);

        $books = self::sort($books);
        $this->assertSame(['expense', 'Supplies', true], [$books['lines'][0]['type'], $books['lines'][0]['category'], $books['lines'][0]['sure']]);
        $this->assertNotContains('guessed', $books['lines'][0]['flags']);
    }

    public function testLinesSortedByKeywordsAreMarkedAndSortedAgainOnARebuild(): void
    {
        $file = self::statement('visa.pdf', 'Visa 4521', [['2026-01-03', 'OFFICE SUPPLIES STORE', -40.0]]);
        self::model(CU_SORT_TRIES);
        $books = self::sort(cu_merge_files([$file], ''));

        $this->assertContains('guessed', $books['lines'][0]['flags']);
        $this->assertFalse($books['lines'][0]['sure']);
        $this->assertSame(1, cu_summary($books)['counts']['guessed']);

        $rebuilt = cu_merge_files([$file], '', $books['lines']);
        $this->assertSame(['OFFICE SUPPLIES STORE'], array_column($rebuilt['todo'], 'desc'));

        cu_edit_line($books, 1, 'expense', 'Supplies', false);
        $this->assertNotContains('guessed', $books['lines'][0]['flags']);
    }

    public function testAHandChangeOutlastsTransferPairingOnARebuild(): void
    {
        $files = [
            self::statement('chq.pdf', 'Chequing 4821', [['2026-01-25', 'PAYMENT TO VISA', -412.5]]),
            self::statement('visa.pdf', 'Visa 4521', [['2026-01-26', 'PAYMENT RECEIVED', 412.5]]),
        ];
        $books = cu_merge_files($files, '');
        $this->assertSame(['transfer', 'transfer'], array_column($books['lines'], 'type'));

        cu_edit_line($books, 1, 'expense', 'Supplies', false);
        $rebuilt = cu_merge_files($files, '', $books['lines']);

        $this->assertSame(['expense', 'Supplies'], [$rebuilt['lines'][0]['type'], $rebuilt['lines'][0]['category']]);
        $this->assertTrue($rebuilt['lines'][0]['edited']);
    }

    public function testASheetCategoryOutsideTheListIsSwappedAndLeftForACheck(): void
    {
        $detail = cu_result('sheet', 'done');
        $detail['lines'][] = ['date' => '2026-01-03', 'desc' => 'Printer paper', 'amount' => -20.0, 'payee' => '', 'category' => 'Stamps and things'];
        $books = cu_merge_files([['name' => 'costs.xlsx', 'kind' => 'sheet', 'status' => 'done', 'detail' => $detail]], '');

        $this->assertSame('expense', $books['lines'][0]['type']);
        $this->assertContains($books['lines'][0]['category'], pa_expense_categories());
        $this->assertFalse($books['lines'][0]['sure']);
    }
}
