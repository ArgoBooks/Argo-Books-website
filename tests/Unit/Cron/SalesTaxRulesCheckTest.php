<?php
declare(strict_types=1);

namespace Tests\Unit\Cron;

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../cron/lib/sales_tax_rules_check.php';

final class SalesTaxRulesCheckTest extends TestCase
{
    private string $dir;
    private \DateTimeImmutable $today;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/sales_tax_check_' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        $this->today = new \DateTimeImmutable('2027-01-15');
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $f) {
            unlink($f);
        }
        rmdir($this->dir);
    }

    private function writeIndex(array $countries): void
    {
        file_put_contents($this->dir . '/index.json', json_encode(['generatedOn' => '2027-01-01T00:00:00', 'countries' => $countries, 'dropped' => []]));
    }

    private function entry(string $code, string $name, string $reviewBy): array
    {
        return ['code' => $code, 'name' => $name, 'revision' => 1, 'reviewBy' => $reviewBy . 'T00:00:00'];
    }

    public function testMissingFileAndReviewDue(): void
    {
        $this->writeIndex([
            $this->entry('CA', 'Canada', '2027-01-25'),
            $this->entry('GB', 'United Kingdom', '2027-09-01'),
        ]);
        file_put_contents($this->dir . '/CA.json.gz', gzencode(json_encode(['country' => 'CA'])));

        $status = sales_tax_rules_status($this->dir, $this->today);

        $this->assertTrue($status['index']);
        $this->assertSame(1, $status['files']);
        $this->assertSame(['GB'], $status['missing']);
        $this->assertSame([], $status['unreadable']);
        $this->assertSame([['code' => 'CA', 'name' => 'Canada', 'reviewBy' => '2027-01-25']], $status['reviewDue']);
    }

    public function testCorruptFileIsUnreadable(): void
    {
        $this->writeIndex([
            $this->entry('CA', 'Canada', '2027-09-01'),
            $this->entry('GB', 'United Kingdom', '2027-09-01'),
        ]);
        file_put_contents($this->dir . '/CA.json.gz', gzencode(json_encode(['country' => 'CA'])));
        file_put_contents($this->dir . '/GB.json.gz', 'not gzip');

        $status = sales_tax_rules_status($this->dir, $this->today);

        $this->assertSame(['GB'], $status['unreadable']);
        $this->assertSame([], $status['missing']);
        $this->assertSame([], $status['reviewDue']);
    }

    public function testPastReviewDateIsDue(): void
    {
        $this->writeIndex([$this->entry('CA', 'Canada', '2026-12-01')]);
        file_put_contents($this->dir . '/CA.json.gz', gzencode('{}'));

        $this->assertCount(1, sales_tax_rules_status($this->dir, $this->today)['reviewDue']);
    }

    public function testMissingFolderReportsNoIndex(): void
    {
        $status = sales_tax_rules_status($this->dir . '/nope', $this->today);

        $this->assertFalse($status['index']);
        $this->assertSame(0, $status['files']);
        $this->assertSame([], $status['missing']);
        $this->assertSame([], $status['unreadable']);
        $this->assertSame([], $status['reviewDue']);
    }

    public function testBrokenIndexReportsNoIndex(): void
    {
        file_put_contents($this->dir . '/index.json', '{broken');

        $this->assertFalse(sales_tax_rules_status($this->dir, $this->today)['index']);
    }
}
