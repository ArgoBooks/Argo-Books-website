<?php
declare(strict_types=1);

namespace Tests\Unit\Cron;

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../cron/lib/payroll_us_check.php';

final class PayrollUsCheckTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/payroll_us_check_' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $f) {
            unlink($f);
        }
        rmdir($this->dir);
    }

    private function codes(): array
    {
        return payroll_us_expected_states();
    }

    private function write(array $edition): string
    {
        $path = $this->dir . '/US-2027-01.json.gz';
        file_put_contents($path, gzencode(json_encode($edition)));
        return $path;
    }

    private function edition(array $omit = [], array $carried = [], bool $federal = true, array $localCarried = []): array
    {
        $states = [];
        foreach ($this->codes() as $code) {
            if (in_array($code, $omit, true)) {
                continue;
            }
            $states[$code] = [['state' => $code, 'carriedForward' => in_array($code, $carried, true)]];
        }
        return [
            'editionId'           => 'US-2027-01',
            'federal'             => $federal ? ['year' => 2027, 'socialSecurityRate' => 0.062] : new \stdClass(),
            'deductions'          => ['year' => 2027],
            'states'              => $states,
            'localCarriedForward' => $localCarried,
        ];
    }

    public function test_expected_set_is_the_fifty_states_and_dc(): void
    {
        $this->assertCount(51, $this->codes());
        $this->assertContains('DC', $this->codes());
        $this->assertContains('WY', $this->codes());
    }

    public function test_complete_file_misses_nothing(): void
    {
        $r = payroll_us_missing($this->write($this->edition()));
        $this->assertTrue($r['present']);
        $this->assertSame([], $r['missing']);
        $this->assertSame([], $r['carried']);
        $this->assertTrue($r['federal']);
    }

    public function test_states_left_out_are_listed_in_order(): void
    {
        $r = payroll_us_missing($this->write($this->edition(['WY', 'DC', 'CA'])));
        $this->assertSame(['CA', 'DC', 'WY'], $r['missing']);
    }

    public function test_a_state_with_no_versions_counts_as_missing(): void
    {
        $e = $this->edition();
        $e['states']['TX'] = [];
        $this->assertSame(['TX'], payroll_us_missing($this->write($e))['missing']);
    }

    public function test_carried_forward_states_are_listed(): void
    {
        $r = payroll_us_missing($this->write($this->edition([], ['OH', 'AL'])));
        $this->assertSame([], $r['missing']);
        $this->assertSame(['AL', 'OH'], $r['carried']);
    }

    public function test_empty_federal_section_is_reported(): void
    {
        $r = payroll_us_missing($this->write($this->edition([], [], false)));
        $this->assertFalse($r['federal']);
    }

    public function test_absent_file_is_not_present(): void
    {
        $r = payroll_us_missing($this->dir . '/nope.json.gz');
        $this->assertFalse($r['present']);
        $this->assertFalse($r['federal']);
        $this->assertSame([], $r['missing']);
    }

    public function test_corrupt_file_is_not_present(): void
    {
        $path = $this->dir . '/bad.json.gz';
        file_put_contents($path, 'not gzip at all');
        $this->assertFalse(payroll_us_missing($path)['present']);
    }

    public function test_state_names_are_spelled_out(): void
    {
        $this->assertSame('Kansas, Ohio and District of Columbia', payroll_us_state_list(['KS', 'OH', 'DC']));
        $this->assertSame('Ohio', payroll_us_state_list(['OH']));
    }

    public function test_carried_forward_local_files_are_listed(): void
    {
        $r = payroll_us_missing($this->write($this->edition([], [], true, ['PA', 'MD'])));
        $this->assertSame(['MD', 'PA'], $r['localCarried']);
    }

    public function test_a_complete_file_has_no_problems(): void
    {
        $this->assertSame([], payroll_us_problems(payroll_us_missing($this->write($this->edition())), '2027-01'));
    }

    public function test_an_absent_file_has_only_that_problem(): void
    {
        $problems = payroll_us_problems(payroll_us_missing($this->dir . '/nope.json.gz'), '2027-01');
        $this->assertSame(['2027-01.json.gz is not on the server.'], $problems);
    }

    public function test_a_file_holding_another_edition_is_a_problem(): void
    {
        $e = $this->edition();
        $e['editionId'] = 'US-2026-07';
        $problems = payroll_us_problems(payroll_us_missing($this->write($e)), '2027-01');
        $this->assertSame(['The file says it is edition US-2026-07, not US-2027-01.'], $problems);
    }

    public function test_figures_for_another_year_are_a_problem(): void
    {
        $e = $this->edition();
        $e['federal']['year'] = 2026;
        unset($e['deductions']['year']);
        $problems = payroll_us_problems(payroll_us_missing($this->write($e)), '2027-01');
        $this->assertSame(['Its federal figures are for 2026, not 2027.', 'Its deduction limits have no year, and should be for 2027.'], $problems);
    }

    public function test_missing_and_carried_forward_states_and_local_files_are_problems(): void
    {
        $r = payroll_us_missing($this->write($this->edition(['TX'], ['OH'], true, ['PA'])));
        $this->assertSame([
            'Missing states: Texas.',
            'Still using last half-year\'s rules: Ohio. Their new rules need entering.',
            'Local taxes still using last half-year\'s rates: Pennsylvania. Their local files need regenerating with the new figures.',
        ], payroll_us_problems($r, '2027-01'));
    }
}
