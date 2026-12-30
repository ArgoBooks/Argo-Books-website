<?php
declare(strict_types=1);

namespace Tests\Unit\Catchup;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/catch-up-bookkeeping/lib/read.php';

final class PageRunsTest extends TestCase
{
    private const DOC = ['fake' => true, 'name' => 'year.pdf', 'bytes' => '', 'mime' => 'application/pdf'];

    /** @var list<int> the first page of every run the stand-in model was asked for */
    private array $asked = [];

    protected function tearDown(): void
    {
        cu_ai_fake(null);
    }

    /** A statement of $pages pages whose PDF does not say how many it has: each run of six pages holds one line, and $past says what a run after the last page returns. */
    private function model(int $pages, string $past = 'empty'): void
    {
        $this->asked = [];
        cu_ai_fake(function (string $op, array $request) use ($pages, $past): ?string {
            preg_match('/Read only pages (\d+) to (\d+)/', $request['prompt'], $m);
            $from = (int) $m[1];
            $this->asked[] = $from;
            if ($from > $pages) {
                $from = $past === 'repeat' ? (int) (floor(($pages - 1) / 6) * 6 + 1) : 0;
            }
            $lines = $from === 0 ? [] : [['date' => sprintf('2026-%02d-01', min(12, intdiv($from, 6) + 1)), 'description' => "Pages from $from", 'amount' => -10.0]];
            return json_encode(['kind' => 'statement', 'accountName' => 'Chequing 4821', 'currency' => 'CAD', 'openingBalance' => $from === 1 ? 1000.0 : null,
                'closingBalance' => null, 'creditCard' => false, 'accountCount' => 1, 'lines' => $lines]);
        });
    }

    public function testAPdfOfUnknownLengthIsReadUntilARunComesBackEmpty(): void
    {
        $this->model(52);

        $result = cu_read_long_statement(self::DOC, null);

        $this->assertSame('done', $result['status']);
        $this->assertCount(9, $result['lines']);
        $this->assertSame('Pages from 49', $result['lines'][8]['desc']);
        // Runs are asked four at a time, so the reading stops with the batch that went past the last page.
        $this->assertSame([1, 7, 13, 19, 25, 31, 37, 43, 49, 55, 61, 67], $this->asked);
    }

    public function testARunThatRepeatsTheLastPagesEndsTheReadingWithoutCountingThemTwice(): void
    {
        $this->model(20, 'repeat');

        $result = cu_read_long_statement(self::DOC, null);

        $this->assertSame(['Pages from 1', 'Pages from 7', 'Pages from 13', 'Pages from 19'], array_column($result['lines'], 'desc'));
    }

    public function testAPdfOfUnknownLengthPastTheLimitIsTurnedAway(): void
    {
        $this->model(400);

        $result = cu_read_long_statement(self::DOC, null);

        $this->assertSame('failed', $result['status']);
        $this->assertStringContainsString((string) CU_MAX_PAGES, $result['message']);
    }

    public function testAKnownPageCountIsReadInOneGo(): void
    {
        $this->model(14);

        $result = cu_read_long_statement(self::DOC, 14);

        $this->assertSame([1, 7, 13], $this->asked);
        $this->assertCount(3, $result['lines']);
    }
}
