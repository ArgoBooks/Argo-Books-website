<?php
declare(strict_types=1);

namespace Tests\Unit\Catchup;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/catch-up-bookkeeping/lib/jobs.php';
require_once PROJECT_ROOT . '/catch-up-bookkeeping/lib/read.php';

final class ReadTest extends TestCase
{
    private array $files = [];
    /** @var list<string> every prompt the stand-in model was asked */
    private array $asked = [];

    protected function tearDown(): void
    {
        cu_ai_fake(null);
        cu_ai_deadline(null);
        array_map('unlink', $this->files);
    }

    /** Installs a stand-in model that gives the queued answers in order, then repeats the last one. */
    private function model(array ...$answers): void
    {
        $this->asked = [];
        cu_ai_fake(function (string $op, array $request) use (&$answers): ?string {
            $this->asked[] = $request['prompt'] ?? $request['user'];
            $answer = count($answers) > 1 ? array_shift($answers) : $answers[0];
            return $answer === [] ? null : json_encode($answer);
        });
    }

    private function read(string $name, string $bytes): array
    {
        $path = tempnam(sys_get_temp_dir(), 'cu');
        file_put_contents($path, $bytes);
        $this->files[] = $path;
        return cu_read_file($path, $name);
    }

    private static function pdf(int $pages = 1): string
    {
        return "%PDF-1.4\n" . str_repeat("<< /Type /Page >>\n", $pages);
    }

    private static function statement(array $amounts, ?float $opening, ?float $closing, array $extra = []): array
    {
        return $extra + [
            'kind' => 'statement', 'accountName' => 'Test Chequing 4821', 'currency' => 'CAD',
            'openingBalance' => $opening, 'closingBalance' => $closing, 'creditCard' => false, 'accountCount' => 1,
            'lines' => array_map(fn($a, $i) => ['date' => sprintf('2026-03-%02d', $i + 1), 'description' => "Row $i", 'amount' => $a], $amounts, array_keys($amounts)),
        ];
    }

    public function testAFileIsRecognisedByItsBytesNotItsName(): void
    {
        $this->assertSame('pdf', cu_sniff('%PDF-1.7 ...', 'photo.jpg')['type']);
        $this->assertSame('image', cu_sniff("\xFF\xD8\xFF\xE0....", 'statement.pdf')['type']);
        $this->assertSame('image/png', cu_sniff("\x89PNG\r\n\x1a\n", 'a.png')['mime']);
        $this->assertSame('csv', cu_sniff("Date,Amount\n", 'export.csv')['type']);
        $this->assertNull(cu_sniff('MZ' . "\0\0\0", 'setup.exe'));
        $this->assertNull(cu_sniff("PK\x03\x04", 'archive.zip'));
    }

    public function testAStatementThatAddsUpIsReadInOneAsk(): void
    {
        $this->model(self::statement([100.0, -40.0], 1000.0, 1060.0));

        $result = $this->read('march.pdf', self::pdf());

        $this->assertSame('statement', $result['kind']);
        $this->assertSame('done', $result['status']);
        $this->assertSame('balanced', $result['check']['status']);
        $this->assertSame('Test Chequing 4821', $result['account']);
        $this->assertSame('CAD', $result['currency']);
        $this->assertSame([100.0, -40.0], array_column($result['lines'], 'amount'));
        $this->assertCount(1, $this->asked);
    }

    public function testAStatementThatIsOffGetsASecondLookThatIsKeptWhenItAddsUp(): void
    {
        $this->model(self::statement([100.0], 1000.0, 1060.0), self::statement([100.0, -40.0], 1000.0, 1060.0));

        $result = $this->read('march.pdf', self::pdf());

        $this->assertCount(2, $this->asked);
        $this->assertSame('balanced', $result['check']['status']);
        $this->assertCount(2, $result['lines']);
    }

    public function testASecondLookThatIsNoBetterIsThrownAway(): void
    {
        $this->model(self::statement([100.0], 1000.0, 1060.0), self::statement([100.0, -400.0], 1000.0, 1060.0));

        $result = $this->read('march.pdf', self::pdf());

        $this->assertSame('off', $result['check']['status']);
        $this->assertSame(-40.0, $result['check']['gap']);
        $this->assertCount(1, $result['lines']);
    }

    public function testNoSecondLookWhenTheRequestIsNearlyOutOfTime(): void
    {
        $this->model(self::statement([100.0], 1000.0, 1060.0));
        cu_ai_deadline(microtime(true) + 30);

        $result = $this->read('march.pdf', self::pdf());

        $this->assertCount(1, $this->asked);
        $this->assertSame('off', $result['check']['status']);
    }

    public function testALongStatementIsReadInRunsOfPagesAndCheckedAsAWhole(): void
    {
        $this->model(
            self::statement([100.0, -20.0], 1000.0, null),
            self::statement([-30.0], null, null),
            self::statement([50.0], null, 1100.0),
        );

        $result = $this->read('year.pdf', self::pdf(14));

        $this->assertCount(3, $this->asked);
        $this->assertStringContainsString('Read only pages 1 to 6', $this->asked[0]);
        $this->assertStringContainsString('Read only pages 13 to 14', $this->asked[2]);
        $this->assertSame([100.0, -20.0, -30.0, 50.0], array_column($result['lines'], 'amount'));
        $this->assertSame('balanced', $result['check']['status']);
    }

    public function testALongStatementWithAnUnreadRunOfPagesIsNotCalledBalanced(): void
    {
        $this->model(self::statement([100.0], 1000.0, null), [], self::statement([50.0], null, 1150.0));

        $result = $this->read('year.pdf', self::pdf(14));

        $this->assertSame('done', $result['status']);
        $this->assertSame('unchecked', $result['check']['status']);
        $this->assertStringContainsString('may be missing transactions', $result['message']);
    }

    public function testAReceiptPhoto(): void
    {
        $this->model(['kind' => 'receipt', 'supplierName' => 'Staples', 'transactionDate' => '2026-03-04', 'totalAmount' => 56.5,
            'taxTotal' => 6.5, 'currencyCode' => 'CAD', 'paymentMethod' => 'Credit Card', 'summary' => 'Printer ink']);

        $result = $this->read('IMG_2041.jpg', "\xFF\xD8\xFF\xE0 not really a photo");

        $this->assertSame('receipt', $result['kind']);
        $this->assertSame('done', $result['status']);
        $this->assertSame(['supplier' => 'Staples', 'date' => '2026-03-04', 'total' => 56.5, 'tax' => 6.5, 'method' => 'Credit Card', 'summary' => 'Printer ink'], $result['receipt']);
        $this->assertSame([], $result['lines']);
    }

    public function testAReceiptWithNoTotalFails(): void
    {
        $this->model(['kind' => 'receipt', 'supplierName' => 'Staples', 'transactionDate' => '2026-03-04', 'totalAmount' => 0]);

        $this->assertSame('failed', $this->read('blurry.jpg', "\xFF\xD8\xFF\xE0")['status']);
    }

    public function testSomethingThatIsNotAStatementOrReceiptIsLeftOutWithAReason(): void
    {
        $this->model(['kind' => 'other', 'what' => 'a lease agreement']);

        $result = $this->read('lease.pdf', self::pdf());

        $this->assertSame('skipped', $result['status']);
        $this->assertStringContainsString('a lease agreement', $result['message']);
    }

    public function testAnAnswerThatIsNotJsonFailsTheFileWithoutThrowing(): void
    {
        cu_ai_fake(fn(): string => 'Sorry, I cannot read this.');

        $result = $this->read('march.pdf', self::pdf());

        $this->assertSame('failed', $result['status']);
        $this->assertNotSame('', $result['message']);
    }

    public function testAPdfWithTooManyPagesIsTurnedAwayBeforeTheModelIsAsked(): void
    {
        $this->model(self::statement([1.0], 0.0, 1.0));

        $result = $this->read('archive.pdf', self::pdf(CU_MAX_PAGES + 1));

        $this->assertSame('failed', $result['status']);
        $this->assertSame([], $this->asked);
    }

    public function testRowsWithNoDateOrNoAmountAreDropped(): void
    {
        $statement = self::statement([100.0, 0.0, 25.0], null, null);
        $statement['lines'][2]['date'] = '';
        $this->model($statement);

        $result = $this->read('march.pdf', self::pdf());

        $this->assertSame([100.0], array_column($result['lines'], 'amount'));
        $this->assertSame('One row had no date and was left out.', $result['message']);
    }

    public function testAnAccountIsNamedAfterItsFileWhenTheDocumentDoesNotSay(): void
    {
        $this->model(self::statement([100.0], null, null, ['accountName' => '']));

        $this->assertSame('march statement', $this->read('march statement.pdf', self::pdf())['account']);
    }

    public function testAnUnsupportedFileNeverReachesTheModel(): void
    {
        $this->model(self::statement([1.0], 0.0, 1.0));

        $result = $this->read('setup.exe', "MZ\0\0\0binary");

        $this->assertSame('failed', $result['status']);
        $this->assertSame([], $this->asked);
    }
}
