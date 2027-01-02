<?php
declare(strict_types=1);

namespace Tests\Unit\Catchup;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/catch-up-bookkeeping/lib/jobs.php';
require_once PROJECT_ROOT . '/catch-up-bookkeeping/lib/read.php';
require_once PROJECT_ROOT . '/catch-up-bookkeeping/lib/books.php';

final class BooksTest extends TestCase
{
    protected function tearDown(): void
    {
        cu_ai_fake(null);
    }

    /** A file as cu_job_files() returns it, from [date, description, amount] rows. */
    private static function statement(string $name, string $account, array $rows, bool $card = false): array
    {
        $detail = cu_result('statement', 'done');
        $detail['account'] = $account;
        $detail['currency'] = 'CAD';
        $detail['credit_card'] = $card;
        $detail['check'] = ['status' => 'balanced', 'gap' => 0.0];
        foreach ($rows as [$date, $desc, $amount]) {
            $detail['lines'][] = ['date' => $date, 'desc' => $desc, 'amount' => $amount];
        }
        return ['name' => $name, 'kind' => 'statement', 'status' => 'done', 'detail' => $detail];
    }

    private static function receipt(string $supplier, string $date, float $total, string $method = 'Credit Card'): array
    {
        $detail = cu_result('receipt', 'done');
        $detail['receipt'] = ['supplier' => $supplier, 'date' => $date, 'total' => $total, 'tax' => round($total * 0.05, 2), 'method' => $method, 'summary' => 'Things'];
        return ['name' => strtolower($supplier) . '.jpg', 'kind' => 'receipt', 'status' => 'done', 'detail' => $detail];
    }

    /** Sorts books with a stand-in model that answers from a map of description words to [type, category, payee, sure]. */
    private static function sorted(array $books, array $answers): array
    {
        cu_ai_fake(function (string $op, array $request) use ($answers): ?string {
            preg_match_all('/^(\d+) \| (in|out) \| [\d.]+ \| \d+ \| (.*)$/m', $request['user'], $rows, PREG_SET_ORDER);
            $items = [];
            foreach ($rows as [, $n, , $desc]) {
                foreach ($answers as $word => $answer) {
                    if (stripos($desc, (string) $word) !== false) {
                        $items[] = ['n' => (int) $n, 'type' => $answer[0], 'category' => $answer[1], 'payee' => $answer[2] ?? '', 'sure' => $answer[3] ?? true];
                    }
                }
            }
            return json_encode(['items' => $items]);
        });
        while (!$books['sorted']) {
            $books = cu_sort_step($books);
        }
        return $books;
    }

    private static function line(array $books, string $word): array
    {
        foreach ($books['lines'] as $line) {
            if (stripos($line['desc'], $word) !== false) {
                return $line;
            }
        }
        self::fail("No line mentions $word");
    }

    public function testTwoFilesCoveringTheSameDaysAreCountedOnce(): void
    {
        $rows = [['2026-01-03', 'STRIPE PAYOUT', 1250.0], ['2026-01-04', 'FEE', -6.0], ['2026-01-15', 'STAPLES', -84.12], ['2026-01-20', 'RENT', -900.0]];
        $export = array_merge($rows, [['2026-02-02', 'STRIPE PAYOUT', 800.0]]);

        $books = cu_merge_files([self::statement('january.pdf', 'Chequing', $rows), self::statement('export.csv', 'export', $export)], '');

        $this->assertCount(5, $books['lines']);
        $this->assertSame(4, $books['files'][1]['duplicates']);
        $this->assertSame(4, cu_summary($books)['counts']['duplicates']);
    }

    public function testTwoAccountsThatShareAnAmountOrTwoAreBothKept(): void
    {
        $a = [['2026-01-03', 'COFFEE', -4.5], ['2026-01-04', 'RENT', -900.0], ['2026-01-09', 'PAYOUT', 300.0], ['2026-01-12', 'GAS', -40.0]];
        $b = [['2026-01-03', 'COFFEE', -4.5], ['2026-01-05', 'ADS', -75.0], ['2026-01-10', 'HOSTING', -12.0], ['2026-01-13', 'LUNCH', -18.0]];

        $books = cu_merge_files([self::statement('a.pdf', 'Chequing', $a), self::statement('b.pdf', 'Visa', $b, true)], '');

        $this->assertCount(8, $books['lines']);
    }

    public function testMoneyMovedBetweenTwoUploadedAccountsIsATransferOnBothSides(): void
    {
        $books = cu_merge_files([
            self::statement('chq.pdf', 'Chequing', [['2026-01-25', 'PAYMENT TO VISA', -412.5], ['2026-01-26', 'SHOPIFY PAYOUT', 412.5]]),
            self::statement('visa.pdf', 'Visa', [['2026-01-26', 'PAYMENT RECEIVED', 412.5], ['2026-01-11', 'STAPLES', -30.0]], true),
        ], '');

        $this->assertSame('transfer', self::line($books, 'PAYMENT TO VISA')['type']);
        $this->assertSame('transfer', self::line($books, 'PAYMENT RECEIVED')['type']);
        // The payout is the same amount in the same account as the payment, so it is left for sorting.
        $this->assertSame('', self::line($books, 'SHOPIFY')['type']);
    }

    public function testFilesOfOneAccountNeverPairWithEachOther(): void
    {
        $books = cu_merge_files([
            // Monthly downloads named for their month.
            self::statement('chequing-2026-01.csv', 'chequing-2026-01', [['2026-01-02', 'RENT', -900.0], ['2026-01-30', 'STAPLES', -64.0]]),
            self::statement('chequing-2026-02.csv', 'chequing-2026-02', [['2026-02-01', 'ETSY PAYOUT', 64.0], ['2026-02-20', 'RENT', -900.0]]),
            // Downloads that do not name the account, one starting as the other ends.
            self::statement('export.csv', 'export', [['2026-03-02', 'HOSTING', -12.0], ['2026-03-31', 'AMAZON', -40.0]]),
            self::statement('export (1).csv', 'export (1)', [['2026-04-01', 'STRIPE PAYOUT', 40.0], ['2026-04-15', 'HOSTING', -12.0]]),
            // A statement and an export of one account over some of the same days, known by the last digits.
            self::statement('may.pdf', 'RBC Chequing 4821', [['2026-05-03', 'RENT', -900.0], ['2026-05-28', 'STAPLES', -75.0]]),
            self::statement('may-june.csv', 'Chequing ****4821', [['2026-05-20', 'HOSTING', -12.0], ['2026-05-29', 'SQUARE PAYOUT', 75.0], ['2026-06-10', 'RENT', -900.0]]),
        ], '');

        $this->assertSame([''], array_values(array_unique(array_column($books['lines'], 'type'))));
        $this->assertSame([], array_merge(...array_column($books['lines'], 'flags')));
    }

    public function testOnlyWordingThatSaysMoneyMovedMakesASurePair(): void
    {
        $books = cu_merge_files([
            self::statement('chq.pdf', 'Chequing 4821', [
                ['2026-02-03', 'TRANSFER TO SAVINGS', -500.0], ['2026-02-10', 'INTERAC E-TRANSFER SENT', -300.0], ['2026-02-17', 'ONLINE TRANSFER TO J RIVERA', -1500.0],
            ]),
            self::statement('sav.pdf', 'Savings 9911', [
                ['2026-02-03', 'TRANSFER FROM CHEQUING', 500.0], ['2026-02-11', 'E-TRANSFER RECEIVED', 300.0], ['2026-02-18', 'SHOPIFY PAYOUT', 1500.0],
            ]),
        ], '');

        $this->assertSame(['transfer', true], [self::line($books, 'TO SAVINGS')['type'], self::line($books, 'TO SAVINGS')['sure']]);
        $this->assertSame(['transfer', true], [self::line($books, 'FROM CHEQUING')['type'], self::line($books, 'FROM CHEQUING')['sure']]);
        foreach (['E-TRANSFER SENT', 'E-TRANSFER RECEIVED', 'J RIVERA', 'SHOPIFY'] as $word) {
            $this->assertSame('', self::line($books, $word)['type']);
            $this->assertContains('maybe_transfer', self::line($books, $word)['flags']);
        }
    }

    public function testAPurchaseAndADepositThatOnlyShareAnAmountStayInTheBooksForACheck(): void
    {
        $books = cu_merge_files([
            self::statement('chq.pdf', 'Chequing', [['2026-01-10', 'ETSY PAYOUT', 120.0]]),
            self::statement('visa.pdf', 'Visa', [['2026-01-11', 'AMAZON', -120.0]], true),
        ], '');
        $books = self::sorted($books, ['ETSY' => ['income', 'Sales'], 'AMAZON' => ['expense', 'Supplies']]);
        $summary = cu_summary($books);

        $this->assertSame([120.0, 120.0], [$summary['income'], $summary['expenses']]);
        $this->assertSame([false, false], [self::line($books, 'ETSY')['sure'], self::line($books, 'AMAZON')['sure']]);
        $this->assertSame(2, $summary['counts']['unsure']);

        cu_edit_line($books, self::line($books, 'ETSY')['id'], 'income', 'Sales', false);
        $this->assertNotContains('maybe_transfer', self::line($books, 'ETSY')['flags']);
    }

    public function testALineIsNoLongerATransferOnceTheFileWithItsOtherSideIsGone(): void
    {
        $chequing = self::statement('chq.pdf', 'Chequing', [['2026-01-25', 'PAYMENT TO VISA', -412.5]]);
        $visa = self::statement('visa.pdf', 'Visa', [['2026-01-26', 'PAYMENT RECEIVED', 412.5]], true);
        $books = self::sorted(cu_merge_files([$chequing, $visa], ''), []);

        $rebuilt = cu_merge_files([$chequing], '', $books['lines']);

        $this->assertSame('', $rebuilt['lines'][0]['type']);
        $this->assertSame(['PAYMENT TO VISA'], array_column($rebuilt['todo'], 'desc'));
    }

    public function testAReceiptIsAttachedToTheLineThatPaidForIt(): void
    {
        $books = cu_merge_files([
            self::statement('visa.pdf', 'Visa', [['2026-03-05', 'STAPLES 00114', -56.5], ['2026-03-06', 'KLAVIYO', -56.5]], true),
            self::receipt('Staples', '2026-03-04', 56.5),
        ], '');

        $this->assertCount(2, $books['lines']);
        $this->assertSame('Staples', self::line($books, 'STAPLES')['receipt']['supplier']);
        $this->assertArrayNotHasKey('receipt', self::line($books, 'KLAVIYO'));
    }

    public function testALineNamingTheSupplierBeatsANearerOneThatDoesNot(): void
    {
        $books = cu_merge_files([
            self::statement('visa.pdf', 'Visa', [['2026-03-04', 'KLAVIYO', -56.5], ['2026-03-07', 'STAPLES 00114', -56.5]], true),
            self::receipt('Staples', '2026-03-04', 56.5),
        ], '');

        $this->assertArrayHasKey('receipt', self::line($books, 'STAPLES'));
    }

    public function testACashReceiptIsNeverPairedWithABankLineOfTheSameAmount(): void
    {
        $books = cu_merge_files([
            self::statement('visa.pdf', 'Visa', [['2026-06-09', 'KLAVIYO', -45.0]], true),
            self::receipt('Saturday Market', '2026-06-06', 45.0, 'Cash'),
        ], '');

        $this->assertCount(2, $books['lines']);
        $cash = self::line($books, 'Saturday Market');
        $this->assertSame('receipt', $cash['kind']);
        $this->assertSame(-45.0, $cash['amount']);
        $counts = cu_summary($books)['counts'];
        $this->assertSame([0, 1], [$counts['receipts_matched'], $counts['receipts_unmatched']]);
    }

    public function testAFileThatCouldNotBeReadIsListedButAddsNothing(): void
    {
        $failed = ['name' => 'blurry.pdf', 'kind' => 'other', 'status' => 'failed', 'detail' => cu_result('other', 'failed', 'Could not be read.')];

        $books = cu_merge_files([self::statement('a.pdf', 'Chequing', [['2026-01-03', 'PAYOUT', 100.0]]), $failed], '');

        $this->assertCount(1, $books['lines']);
        $this->assertSame(1, cu_summary($books)['counts']['failed_files']);
    }

    public function testEveryWordingIsSortedOnceAndAppliedToAllItsLines(): void
    {
        $asks = 0;
        $rows = [];
        for ($day = 1; $day <= 9; $day++) {
            $rows[] = ["2026-01-0$day", "USPS CLICKNSHIP 80034477$day$day$day", -10.0 * $day];
        }
        $books = cu_merge_files([self::statement('visa.pdf', 'Visa', $rows, true)], 'Coffee roaster');

        $this->assertCount(1, $books['todo']);
        $this->assertSame(9, $books['todo'][0]['count']);

        $books = self::sorted($books, ['USPS' => ['expense', 'Shipping', 'USPS']]);

        foreach ($books['lines'] as $line) {
            $this->assertSame(['expense', 'Shipping', 'USPS', true], [$line['type'], $line['category'], $line['payee'], $line['sure']]);
        }
    }

    public function testLinesThatDifferOnlyByNumbersDatesAndOrderCodesShareAWording(): void
    {
        $key = fn(string $desc, float $amount = -1.0): string => cu_group_key(['desc' => $desc, 'amount' => $amount, 'kind' => 'statement']);

        $this->assertSame($key('AMZN MKTP US*2K4RT1AB0'), $key('Amzn Mktp US*9Z1QQ7'));
        $this->assertSame($key('USPS CLICKNSHIP 800344777'), $key('USPS CLICKNSHIP 800399120'));
        $this->assertSame($key('POS 01/15 SHELL'), $key('POS 02/03 SHELL'));
        $this->assertSame($key('E-TRANSFER 2026/01/04 JANE'), $key('E-TRANSFER 2026/02/11 JANE'));
        $this->assertSame('out|STAPLES', $key('STAPLES00114'));
        $this->assertSame('out|7-ELEVEN TORONTO', $key('7-ELEVEN 34512 TORONTO'));
        $this->assertSame('out|WALMART2GO', $key('WALMART2GO'));
        $this->assertNotSame($key('SQ *COFFEE SHOP'), $key('SQ *FLOWER SHOP'));
        $this->assertNotSame($key('PAYPAL', -5.0), $key('PAYPAL', 5.0));
        $this->assertSame('out|(NO DESCRIPTION)', $key('12345'));
    }

    public function testACategoryTheModelMadeUpFallsBackAndIsFlagged(): void
    {
        $books = cu_merge_files([self::statement('visa.pdf', 'Visa', [['2026-01-03', 'POSTAGE STAMPS', -12.0]], true)], '');

        $books = self::sorted($books, ['POSTAGE' => ['expense', 'Stamps and things']]);

        $line = $books['lines'][0];
        $this->assertSame('expense', $line['type']);
        $this->assertContains($line['category'], pa_expense_categories());
        $this->assertFalse($line['sure']);
    }

    public function testWhenTheModelCannotBeReachedKeywordsSortWhatTheyCanAndFlagIt(): void
    {
        $books = cu_merge_files([self::statement('chq.pdf', 'Chequing', [
            ['2026-01-03', 'TRANSFER TO SAVINGS', -500.0],
            ['2026-01-04', 'CRA TAX PAYMENT', -800.0],
            ['2026-01-05', 'CHEQUE 104', -325.0],
            ['2026-01-06', 'INTEREST PAID', 1.5],
            ['2026-01-07', 'OFFICE SUPPLIES STORE', -40.0],
            ['2026-01-08', 'MYSTERY DEPOSIT', 77.0],
        ])], '');
        cu_ai_fake(fn(): ?string => null);
        while (!$books['sorted']) {
            $books = cu_sort_step($books);
        }

        $this->assertSame('transfer', self::line($books, 'SAVINGS')['type']);
        $this->assertSame('tax', self::line($books, 'CRA')['type']);
        $this->assertSame('review', self::line($books, 'CHEQUE')['type']);
        $this->assertSame(['income', 'Interest'], [self::line($books, 'INTEREST')['type'], self::line($books, 'INTEREST')['category']]);
        $this->assertSame(['expense', 'Supplies', false], array_values(array_intersect_key(self::line($books, 'OFFICE'), ['type' => 1, 'category' => 1, 'sure' => 1])));
        $this->assertSame('review', self::line($books, 'MYSTERY')['type']);
    }

    public function testProfitLeavesOutTransfersOwnerMoneyTaxesAndLoans(): void
    {
        $books = cu_merge_files([self::statement('chq.pdf', 'Chequing', [
            ['2026-01-03', 'SHOPIFY PAYOUT', 1000.0],
            ['2026-01-04', 'RENT', -400.0],
            ['2026-02-05', 'OWNER DRAW', -300.0],
            ['2026-02-06', 'CRA', -150.0],
            ['2026-02-07', 'LOAN PMT', -90.0],
            ['2026-02-08', 'TO SAVINGS', -50.0],
            ['2026-02-09', 'AMAZON REFUND', 25.0],
            ['2026-02-10', 'AMAZON', -60.0],
            ['2026-02-11', 'CHEQUE 9', -70.0],
        ])], '');
        $books = self::sorted($books, [
            'SHOPIFY' => ['income', 'Sales', 'Shopify'], 'RENT' => ['expense', 'Rent'], 'OWNER' => ['owner', ''], 'CRA' => ['tax', ''],
            'LOAN' => ['loan', ''], 'SAVINGS' => ['transfer', ''], 'AMAZON' => ['expense', 'Supplies', 'Amazon'], 'CHEQUE' => ['review', ''],
        ]);

        $summary = cu_summary($books);

        $this->assertSame(1000.0, $summary['income']);
        // A refund comes off the category it was spent in: 400 rent, and 60 less 25 of supplies.
        $this->assertSame(435.0, $summary['expenses']);
        $this->assertSame(565.0, $summary['profit']);
        $this->assertSame(['transfer' => 50.0, 'owner' => 300.0, 'tax' => 150.0, 'loan' => 90.0, 'review' => 70.0], $summary['other']);
        $this->assertSame([['month' => '2026-01', 'income' => 1000.0, 'expenses' => 400.0], ['month' => '2026-02', 'income' => 0.0, 'expenses' => 35.0]], $summary['months']);
        $this->assertSame(['Rent', 'Supplies'], array_column($summary['categories'], 'name'));
        $this->assertSame(['start' => '2026-01-03', 'end' => '2026-02-11'], $summary['period']);
        $this->assertSame(1, $summary['counts']['review']);
    }

    public function testChangingOneLineCanChangeEveryLineWordedTheSame(): void
    {
        $books = cu_merge_files([self::statement('visa.pdf', 'Visa', [
            ['2026-01-03', 'AMZN MKTP US*2K4RT1', -20.0], ['2026-01-09', 'AMZN MKTP US*9Z1QQ7', -35.0], ['2026-01-10', 'SHELL OIL', -50.0],
        ], true)], '');
        $books = self::sorted($books, ['AMZN' => ['expense', 'Supplies'], 'SHELL' => ['expense', 'Vehicle & fuel']]);

        $this->assertSame([1], cu_edit_line($books, 1, 'owner', '', false));
        $this->assertSame('Owner money', $books['lines'][0]['category']);
        $this->assertSame('Supplies', $books['lines'][1]['category']);

        $this->assertSame([1, 2], cu_edit_line($books, 2, 'expense', 'Cost of goods', true));
        $this->assertSame(['Cost of goods', 'Cost of goods', 'Vehicle & fuel'], array_column($books['lines'], 'category'));
    }

    public function testAChangeToSomethingThatDoesNotExistIsRefused(): void
    {
        $books = cu_merge_files([self::statement('visa.pdf', 'Visa', [['2026-01-03', 'AMZN', -20.0]], true)], '');
        $books = self::sorted($books, ['AMZN' => ['expense', 'Supplies']]);

        $this->assertSame([], cu_edit_line($books, 1, 'expense', 'Yachts', false));
        $this->assertSame([], cu_edit_line($books, 1, 'gift', '', false));
        $this->assertSame([], cu_edit_line($books, 99, 'owner', '', false));
        $this->assertSame('Supplies', $books['lines'][0]['category']);
    }

    public function testAddingAFileLaterKeepsWhatWasAlreadySorted(): void
    {
        $january = self::statement('jan.pdf', 'Visa', [['2026-01-03', 'AMZN', -20.0]], true);
        $books = self::sorted(cu_merge_files([$january], ''), ['AMZN' => ['expense', 'Supplies']]);
        cu_edit_line($books, 1, 'owner', '', false);

        $february = self::statement('feb.pdf', 'Visa', [['2026-02-03', 'SHELL OIL', -50.0]], true);
        $rebuilt = cu_merge_files([$january, $february], '', $books['lines']);

        $this->assertSame('owner', self::line($rebuilt, 'AMZN')['type']);
        $this->assertSame(['SHELL OIL'], array_column($rebuilt['todo'], 'desc'));
    }

    public function testThePageNeverReceivesWhichFileALineCameFrom(): void
    {
        $books = cu_merge_files([self::statement('visa.pdf', 'Visa', [['2026-01-03', 'AMZN', -20.0]], true)], '');
        $books = self::sorted($books, ['AMZN' => ['expense', 'Supplies', 'Amazon']]);

        $this->assertSame(
            ['id' => 1, 'date' => '2026-01-03', 'desc' => 'AMZN', 'payee' => 'Amazon', 'amount' => -20.0, 'account' => 'Visa', 'type' => 'expense',
                'category' => 'Supplies', 'sure' => true, 'receipt' => false, 'paired' => false, 'currency' => null],
            cu_public_line($books['lines'][0])
        );
    }

    public function testTheSampleBooksAreWhatTheStepsProduce(): void
    {
        $sample = json_decode((string) file_get_contents(PROJECT_ROOT . '/catch-up-bookkeeping/fixtures/sample-books.json'), true);
        $summary = cu_summary($sample);

        $this->assertTrue($sample['sorted']);
        $this->assertSame($summary['counts']['statements'], $summary['counts']['balanced']);
        $this->assertSame($summary['counts']['receipt_files'], $summary['counts']['receipts_matched'] + $summary['counts']['receipts_unmatched']);
        $this->assertEqualsWithDelta($summary['income'] - $summary['expenses'], $summary['profit'], 0.001);
        foreach ($sample['lines'] as $line) {
            $this->assertContains($line['type'], CU_TYPES);
        }
    }
}
