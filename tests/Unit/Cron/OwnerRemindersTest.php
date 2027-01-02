<?php
declare(strict_types=1);

namespace Tests\Unit\Cron;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../cron/lib/owner_reminders.php';

/** The date rules that decide when an owner reminder goes out. */
final class OwnerRemindersTest extends TestCase
{
    private function day(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date);
    }

    private function mileage(): array
    {
        return [
            'canada'       => [['from' => '2026-01-01', 'to' => '2026-12-31'], ['from' => '2027-01-01', 'to' => '2027-12-31']],
            'unitedStates' => [['from' => '2026-07-01', 'to' => '2026-12-31'], ['from' => '2026-01-01', 'to' => '2026-06-30']],
            'countries'    => [
                ['country' => 'GB', 'unit' => 'miles', 'yearStart' => '04-06', 'periods' => [['from' => '2026-04-06', 'to' => '2027-04-05']]],
                ['country' => 'NZ', 'unit' => 'km', 'periods' => [
                    ['from' => '2025-04-01', 'to' => '2027-01-20', 'fuel' => 'petrol'],
                    ['from' => '2025-04-01', 'to' => '2027-01-20', 'fuel' => 'diesel'],
                ]],
                ['country' => 'ZA', 'unit' => 'km', 'periods' => [['from' => '2025-03-01', 'to' => '2026-02-28']]],
            ],
            'bandedCountries' => [
                ['country' => 'IE', 'unit' => 'km', 'periods' => [['from' => '2022-09-01', 'to' => '2027-12-31', 'sizes' => []]]],
            ],
        ];
    }

    public function test_the_latest_period_is_the_one_ending_last_whatever_the_order(): void
    {
        $ends = mileage_latest_period_ends($this->mileage());

        $this->assertSame(['CA' => '2027-12-31', 'US' => '2026-12-31', 'GB' => '2027-04-05', 'NZ' => '2027-01-20', 'ZA' => '2026-02-28', 'IE' => '2027-12-31'], $ends);
    }

    public function test_countries_ending_within_30_days_or_already_ended_are_due_soonest_first(): void
    {
        $due = mileage_periods_due($this->mileage(), $this->day('2026-12-26'));

        $this->assertSame(['ZA', 'US', 'NZ'], array_column($due, 'country'));
        $this->assertSame([-301, 5, 25], array_column($due, 'daysLeft'));
        $this->assertSame('mileage:US:2026-12-31', $due[1]['key']);
    }

    public function test_a_period_ending_31_days_out_is_not_due_yet(): void
    {
        $data = ['countries' => [['country' => 'GB', 'periods' => [['from' => '2026-04-06', 'to' => '2027-04-05']]]]];

        $this->assertSame([], mileage_periods_due($data, $this->day('2027-03-05')));
        $this->assertCount(1, mileage_periods_due($data, $this->day('2027-03-06')));
    }

    public function test_the_year_end_checklist_is_due_from_september_to_december(): void
    {
        $this->assertNull(year_end_forms_due_year($this->day('2027-08-31')));
        $this->assertSame(2027, year_end_forms_due_year($this->day('2027-09-01')));
        $this->assertSame(2026, year_end_forms_due_year($this->day('2026-12-26')));
        $this->assertNull(year_end_forms_due_year($this->day('2027-01-02')));
    }

    public function test_expiry_reminders_come_30_and_7_days_before(): void
    {
        $this->assertNull(expiry_reminder_stage('2027-02-01', $this->day('2027-01-01')));
        $this->assertSame('30', expiry_reminder_stage('2027-02-01', $this->day('2027-01-02')));
        $this->assertSame('30', expiry_reminder_stage('2027-02-01', $this->day('2027-01-24')));
        $this->assertSame('7', expiry_reminder_stage('2027-02-01', $this->day('2027-01-25')));
        $this->assertSame('7', expiry_reminder_stage('2027-02-01', $this->day('2027-02-03')));
    }

    public function test_entries_without_a_date_are_skipped_and_counted(): void
    {
        $entries = [
            ['id' => 'cert', 'name' => 'Cert', 'expires' => '2027-02-01', 'todo' => 'Renew'],
            ['id' => 'domain', 'name' => 'Domain', 'expires' => '2027-04-05', 'todo' => 'Renew'],
            ['id' => 'membership', 'name' => 'Membership', 'expires' => null, 'todo' => 'Renew'],
        ];

        $due = expiry_reminders_due($entries, $this->day('2027-01-28'));

        $this->assertSame(['expiry:cert:2027-02-01:7'], array_column($due, 'key'));
        $this->assertSame(1, expiry_entries_without_date($entries));
    }

    public function test_a_renewed_date_gives_new_reminder_keys(): void
    {
        $before = expiry_reminders_due([['id' => 'cert', 'name' => 'Cert', 'expires' => '2027-02-01']], $this->day('2027-01-10'));
        $after  = expiry_reminders_due([['id' => 'cert', 'name' => 'Cert', 'expires' => '2032-02-01']], $this->day('2032-01-10'));

        $this->assertNotSame($before[0]['key'], $after[0]['key']);
    }

    private function config(): array
    {
        return [
            'daily'  => ['label' => 'Daily', 'expected_interval_hours' => 48],
            'minute' => ['label' => 'Minute', 'expected_interval_hours' => 1],
            'new'    => ['label' => 'New', 'expected_interval_hours' => 48],
        ];
    }

    public function test_healthy_crons_report_nothing(): void
    {
        $now = $this->day('2027-01-10 12:00:00');
        $latest = [
            'daily'  => ['status' => 'ok', 'started_at' => '2027-01-10 08:00:00', 'error_message' => null],
            'minute' => ['status' => 'ok', 'started_at' => '2027-01-10 11:59:00', 'error_message' => null],
            'new'    => ['status' => 'ok', 'started_at' => '2027-01-09 08:00:00', 'error_message' => null],
        ];
        $started = array_map(static fn(array $r) => $r['started_at'], $latest);

        $this->assertSame([], cron_problems($this->config(), $latest, $started, [], $now));
    }

    public function test_errors_overdue_never_run_and_stuck_runs_are_reported(): void
    {
        $now = $this->day('2027-01-10 12:00:00');
        $latest = [
            'daily'  => ['status' => 'error', 'started_at' => '2027-01-10 08:00:00', 'error_message' => 'SMTP refused'],
            'minute' => ['status' => 'ok', 'started_at' => '2027-01-10 10:30:00', 'error_message' => null],
        ];
        $started = ['daily' => '2027-01-10 08:00:00', 'minute' => '2027-01-10 10:30:00'];
        $running = [
            ['cron_name' => 'minute', 'started_at' => '2027-01-10 09:00:00'],
            ['cron_name' => 'minute', 'started_at' => '2027-01-10 11:45:00'],
        ];

        $problems = cron_problems($this->config(), $latest, $started, $running, $now);
        $kinds = array_map(static fn(array $p) => $p['cron'] . ':' . $p['kind'], $problems);

        $this->assertSame(['daily:error', 'minute:overdue', 'minute:stuck', 'new:never'], $kinds);
        $this->assertStringContainsString('SMTP refused', $problems[0]['detail']);
    }

    public function test_a_daily_cron_is_overdue_only_after_its_interval(): void
    {
        $config = ['daily' => ['label' => 'Daily', 'expected_interval_hours' => 48]];
        $latest = ['daily' => ['status' => 'ok', 'started_at' => '2027-01-08 08:00:00', 'error_message' => null]];

        $this->assertSame([], cron_problems($config, $latest, ['daily' => '2027-01-08 08:00:00'], [], $this->day('2027-01-10 08:00:00')));
        $this->assertCount(1, cron_problems($config, $latest, ['daily' => '2027-01-08 08:00:00'], [], $this->day('2027-01-10 08:01:00')));
    }

    public function test_a_hung_run_stops_being_reported_two_days_after_it_was_due_to_finish(): void
    {
        $config = ['daily' => ['label' => 'Daily', 'expected_interval_hours' => 48]];
        $latest = ['daily' => ['status' => 'ok', 'started_at' => '2027-01-10 08:00:00', 'error_message' => null]];
        $running = [['cron_name' => 'daily', 'started_at' => '2027-01-07 08:00:00']];

        $within = cron_problems($config, $latest, ['daily' => '2027-01-10 08:00:00'], $running, $this->day('2027-01-10 09:00:00'));
        $after  = cron_problems($config, $latest, ['daily' => '2027-01-10 08:00:00'], $running, $this->day('2027-01-11 09:00:00'));

        $this->assertSame(['stuck'], array_column($within, 'kind'));
        $this->assertSame([], $after);
    }

    public function test_the_fingerprint_ignores_order_and_detail_but_not_kind(): void
    {
        $a = [['cron' => 'x', 'kind' => 'error', 'detail' => 'one'], ['cron' => 'y', 'kind' => 'overdue', 'detail' => '5 hours']];
        $b = [['cron' => 'y', 'kind' => 'overdue', 'detail' => '9 hours'], ['cron' => 'x', 'kind' => 'error', 'detail' => 'two']];
        $c = [['cron' => 'x', 'kind' => 'stuck', 'detail' => 'one'], ['cron' => 'y', 'kind' => 'overdue', 'detail' => '5 hours']];

        $this->assertSame(cron_problems_fingerprint($a), cron_problems_fingerprint($b));
        $this->assertNotSame(cron_problems_fingerprint($a), cron_problems_fingerprint($c));
    }

    public function test_an_unchanged_alert_waits_three_days(): void
    {
        $now = $this->day('2027-01-10 11:00:00');

        $this->assertTrue(owner_reminder_due_again(null, $now, 3));
        $this->assertFalse(owner_reminder_due_again('2027-01-07 11:00:01', $now, 3));
        $this->assertTrue(owner_reminder_due_again('2027-01-07 11:00:00', $now, 3));
    }
}
