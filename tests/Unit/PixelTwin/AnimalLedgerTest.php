<?php
declare(strict_types=1);

namespace Tests\Unit\PixelTwin;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/tests/manual/pixeltwin_animal_ledger.php';

final class AnimalLedgerTest extends TestCase
{
    private const HEADER = "time,kind,name,cost_usd,cost_generations,job_bill,usd_left\r\n";

    private string $path;

    protected function setUp(): void
    {
        $this->path = (string) tempnam(sys_get_temp_dir(), 'ledger');
    }

    protected function tearDown(): void
    {
        if (is_file($this->path)) {
            unlink($this->path);
        }
    }

    public function test_row_cost_takes_the_larger_of_balance_change_and_bill(): void
    {
        $this->assertEqualsWithDelta(0.012, pt_ledger_row_cost(['cost_usd' => '0.0100', 'job_bill' => '0.0120 usd + 0 gen']), 1e-9);
        $this->assertEqualsWithDelta(0.03, pt_ledger_row_cost(['cost_usd' => '0.0300', 'job_bill' => '0.0120 usd + 0 gen']), 1e-9);
        $this->assertEqualsWithDelta(0.03, pt_ledger_row_cost(['cost_usd' => '0.0300', 'job_bill' => '']), 1e-9);
    }

    public function test_row_cost_uses_the_bill_after_a_top_up(): void
    {
        $this->assertEqualsWithDelta(0.05, pt_ledger_row_cost(['cost_usd' => '-19.8000', 'job_bill' => '0.0500 usd + 0 gen']), 1e-9);
        $this->assertEqualsWithDelta(0.0, pt_ledger_row_cost(['cost_usd' => '-19.8000', 'job_bill' => '']), 1e-9);
    }

    public function test_spent_counts_only_marked_rows(): void
    {
        file_put_contents($this->path, self::HEADER
            . "2026-12-09T00:10:13,animate-pixminimax,C:/scratch/pet_spike/chicken/sleep_loop,0.5000,0,0.0075 usd + 0 gen,20.4421\r\n"
            . "2026-12-09T01:00:00,pipeline-idle,more_pets_1/guinea_pig/idle/job-1,0.0100,0,0.0120 usd + 0 gen,20.4300\r\n"
            . "2026-12-09T01:00:06,pipeline-walk,more_pets_1/guinea_pig/walk/job-2,0.0000,0,0.0090 usd + 0 gen,20.4300\r\n"
            . "2026-12-09T01:00:12,character-proflash,more_pets_1/rabbit/character/job-3,0.0500,0,,20.3800\r\n"
            . "2026-12-09T01:00:18,animate,assets/more_pets_1/rabbit/idle,1.0000,0,,19.3800\r\n");

        $this->assertEqualsWithDelta(0.071, pt_ledger_spent($this->path), 1e-9);
        $this->assertEqualsWithDelta(0.021, pt_ledger_spent($this->path, 'more_pets_1/guinea_pig/'), 1e-9);
        $this->assertEqualsWithDelta(0.0, pt_ledger_spent($this->path, 'more_pets_1/snake/'), 1e-9);
        $this->assertEqualsWithDelta(0.0, pt_ledger_spent($this->path . '-missing'), 1e-9);
    }

    public function test_append_writes_pixellab_py_columns_with_crlf(): void
    {
        pt_ledger_append($this->path, 'pipeline-idle', 'more_pets_1/guinea_pig/idle/job-1', [20.0, 3], [19.99, 3], [0.012, 0]);
        pt_ledger_append($this->path, 'pipeline-walk', 'more_pets_1/guinea_pig/walk/job-2', [19.99, 3], [19.99, 2], null);

        $lines = explode("\r\n", (string) file_get_contents($this->path));
        $this->assertCount(4, $lines);
        $this->assertSame(rtrim(self::HEADER), $lines[0]);
        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d,pipeline-idle,more_pets_1\/guinea_pig\/idle\/job-1,0\.0100,0,0\.0120 usd \+ 0 gen,19\.9900$/',
            $lines[1]
        );
        $this->assertMatchesRegularExpression('/^[^,]+,pipeline-walk,more_pets_1\/guinea_pig\/walk\/job-2,0\.0000,1,,19\.9900$/', $lines[2]);
        $this->assertSame('', $lines[3]);
        $this->assertStringNotContainsString("\n", str_replace("\r\n", '', (string) file_get_contents($this->path)));

        $this->assertTrue(pt_ledger_has($this->path, 'more_pets_1/guinea_pig/idle/job-1'));
        $this->assertFalse(pt_ledger_has($this->path, 'more_pets_1/guinea_pig/idle/job-9'));
        $this->assertEqualsWithDelta(0.012, pt_ledger_spent($this->path), 1e-9);
    }
}
