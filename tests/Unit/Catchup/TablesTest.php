<?php
declare(strict_types=1);

namespace Tests\Unit\Catchup;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/catch-up-bookkeeping/lib/jobs.php';
require_once PROJECT_ROOT . '/catch-up-bookkeeping/lib/read.php';

final class TablesTest extends TestCase
{
    private array $files = [];

    protected function setUp(): void
    {
        // A bank export is read without the model, so any call to it here is a column the reader failed to find.
        cu_ai_fake(fn(string $op, array $request): ?string => null);
    }

    protected function tearDown(): void
    {
        cu_ai_fake(null);
        array_map('unlink', $this->files);
    }

    private function read(string $name, string $content): array
    {
        $path = tempnam(sys_get_temp_dir(), 'cu');
        file_put_contents($path, $content);
        $this->files[] = $path;
        return cu_read_file($path, $name);
    }

    private static function amounts(array $result): array
    {
        return array_column($result['lines'], 'amount');
    }

    #[DataProvider('amounts_')]
    public function testMoneyIsReadHoweverABankWritesIt(string $text, ?float $expected): void
    {
        $this->assertSame($expected, cu_parse_amount($text));
    }

    public static function amounts_(): array
    {
        return [
            'thousands' => ['1,234.56', 1234.56],
            'brackets mean money out' => ['(45.00)', -45.0],
            'currency sign' => ['$1,200', 1200.0],
            'trailing minus' => ['12.50-', -12.5],
            'comma for cents' => ['1.234,56', 1234.56],
            'credit marker' => ['45.00 CR', 45.0],
            'debit marker' => ['45.00 DR', -45.0],
            'minus before the sign' => ['-€9,99', -9.99],
            'words' => ['abc', null],
            'empty' => ['', null],
        ];
    }

    #[DataProvider('dates_')]
    public function testDatesAreReadInEveryCommonLayout(string $text, string $order, ?string $expected): void
    {
        $this->assertSame($expected, cu_parse_date($text, $order));
    }

    public static function dates_(): array
    {
        return [
            ['2026-01-05', 'mdy', '2026-01-05'],
            ['1/3/2026', 'mdy', '2026-01-03'],
            ['28/01/2026', 'dmy', '2026-01-28'],
            ['Jan 5, 2026', 'mdy', '2026-01-05'],
            ['05-Jan-26', 'mdy', '2026-01-05'],
            ['20260105', 'mdy', '2026-01-05'],
            ['03.01.2026', 'dmy', '2026-01-03'],
            ['2026-01-05 13:22:01', 'mdy', '2026-01-05'],
            ['31/02/2026', 'dmy', null],
            ['hello', 'mdy', null],
        ];
    }

    public function testADayAboveTwelveSettlesWhichNumberIsTheDay(): void
    {
        $this->assertSame('dmy', cu_date_order(['03/01/2026', '28/01/2026']));
        $this->assertSame('mdy', cu_date_order(['01/03/2026', '01/28/2026']));
    }

    public function testDatesWithDotsAreDayFirst(): void
    {
        $this->assertSame('dmy', cu_date_order(['03.01.2026', '05.01.2026']));
    }

    public function testAmbiguousDatesFollowTheOrderTheRowsRunIn(): void
    {
        // Read month first these jump from March to May to September, and read day first they are three days in January.
        $this->assertSame('dmy', cu_date_order(['03/01/2026', '05/01/2026', '09/01/2026', '12/01/2026', '02/02/2026']));
        $this->assertSame('mdy', cu_date_order(['01/03/2026', '01/05/2026', '01/09/2026', '01/12/2026', '02/02/2026']));
    }

    public function testAnAccountNumberIsNotMoney(): void
    {
        $this->assertFalse(cu_looks_like_money('01234-5001234'));
        $this->assertFalse(cu_looks_like_money('800-344-7779'));
        $this->assertTrue(cu_looks_like_money('-1,234.50'));
        $this->assertTrue(cu_looks_like_money('(45.00)'));
    }

    public function testASignedAmountColumnNamedForItsCurrency(): void
    {
        $result = $this->read('rbc.csv', <<<CSV
            "Account Type","Account Number","Transaction Date","Cheque Number","Description 1","Description 2","CAD$","USD$"
            Chequing,01234-5001234,1/3/2026,,"MISC PAYMENT","STRIPE PAYOUT",1250.00,,
            Chequing,01234-5001234,1/4/2026,,"Monthly fee",,-6.00,,
            Chequing,01234-5001234,1/15/2026,,"INTERAC purchase - 1234","STAPLES #114",-84.12,,
            CSV);

        $this->assertSame('statement', $result['kind']);
        $this->assertSame([1250.0, -6.0, -84.12], self::amounts($result));
        $this->assertSame('MISC PAYMENT STRIPE PAYOUT', $result['lines'][0]['desc']);
        $this->assertSame('2026-01-15', $result['lines'][2]['date']);
    }

    public function testAFileWithNoHeaderAndSeparateInAndOutColumns(): void
    {
        $result = $this->read('td.csv', <<<CSV
            01/03/2026,STRIPE PAYOUT,,1250.00,6250.00
            01/04/2026,MONTHLY ACCOUNT FEE,16.95,,6233.05
            01/15/2026,STAPLES #114 TORONTO,84.12,,6148.93
            01/20/2026,SHOPIFY PAYOUT,,412.33,6561.26
            01/28/2026,TFR-TO 6612345,500.00,,6061.26
            CSV);

        $this->assertSame([1250.0, -16.95, -84.12, 412.33, -500.0], self::amounts($result));
        $this->assertSame('balanced', $result['check']['status']);
    }

    public function testANewestFirstExportWithDayFirstDates(): void
    {
        $result = $this->read('uk.csv', <<<CSV
            Date,Type,Description,Value,Balance,Account Name,Account Number
            28/01/2026,POS,"AMAZON UK",-23.99,1976.01,Business,123
            15/01/2026,D/D,"BT GROUP",-45.00,2000.00,Business,123
            13/01/2026,BAC,"CLIENT LTD INV 22",900.00,2045.00,Business,123
            03/01/2026,POS,"TESCO",-5.00,1145.00,Business,123
            CSV);

        $this->assertSame('2026-01-28', $result['lines'][0]['date']);
        $this->assertSame([-23.99, -45.0, 900.0, -5.0], self::amounts($result));
        $this->assertSame('balanced', $result['check']['status']);
    }

    public function testACardExportThatListsPurchasesAsPlusIsTurnedRound(): void
    {
        $result = $this->read('amex.csv', <<<CSV
            Date,Description,Amount
            01/05/2026,UBER TRIP,24.50
            01/09/2026,ADOBE CREATIVE CLOUD,54.99
            01/12/2026,PAYMENT RECEIVED - THANK YOU,-600.00
            01/20/2026,DELTA AIR LINES,410.20
            CSV);

        $this->assertSame([-24.5, -54.99, 600.0, -410.2], self::amounts($result));
    }

    public function testASemicolonFileWithCommaCentsAndDotDates(): void
    {
        $result = $this->read('sparkasse.csv', <<<CSV
            Buchungstag;Verwendungszweck;Betrag;Saldo
            03.01.2026;Miete Januar;-1.200,00;3.800,00
            05.01.2026;Kunde Mueller Rechnung 12;2.380,50;6.180,50
            09.01.2026;Telekom;-39,95;6.140,55
            12.01.2026;Kunde Schmidt;500,00;6.640,55
            CSV);

        $this->assertSame(['2026-01-03', '2026-01-05', '2026-01-09', '2026-01-12'], array_column($result['lines'], 'date'));
        $this->assertSame([-1200.0, 2380.5, -39.95, 500.0], self::amounts($result));
        $this->assertSame('balanced', $result['check']['status']);
    }

    public function testAPlainListOfAmountsIsSpending(): void
    {
        $result = $this->read('expenses.csv', "Date,Vendor,Total\n2026-01-05,Staples,45.20\n2026-01-09,Home Depot,120.00\n2026-01-12,Canva,16.99\n");

        $this->assertSame('sheet', $result['kind']);
        $this->assertSame([-45.2, -120.0, -16.99], self::amounts($result));
        $this->assertSame('Staples', $result['lines'][0]['desc']);
    }

    public function testAPlainListNamedForSalesIsIncome(): void
    {
        $result = $this->read('sales-2026.csv', "Date,Customer,Total\n2026-01-05,Acme,450.00\n2026-01-09,Birch,120.00\n2026-01-12,Cedar,80.00\n");

        $this->assertSame([450.0, 120.0, 80.0], self::amounts($result));
    }

    public function testATypeColumnGivesAnUnsignedAmountItsDirection(): void
    {
        $result = $this->read('typed.csv', "Date,Description,Type,Amount\n2026-02-01,Coffee beans,Debit,300.00\n2026-02-03,Customer payment,Credit,900.00\n2026-02-04,Fee,Debit,2.50\n");

        $this->assertSame('statement', $result['kind']);
        $this->assertSame([-300.0, 900.0, -2.5], self::amounts($result));
    }

    public function testAFileThatIsNotATableOfTransactionsFails(): void
    {
        $result = $this->read('notes.txt', "hello there\nthis is not a statement\n");

        $this->assertSame('failed', $result['status']);
        $this->assertSame([], $result['lines']);
    }
}
