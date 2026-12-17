<?php
declare(strict_types=1);

namespace Tests\Unit\SlowSunday;

require_once PROJECT_ROOT . '/slowsunday/lib/play.php';

final class PlayTest extends StoreTestCase
{
    private string $today;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->exec('DELETE FROM slowsunday_play_days');
        $this->pdo->exec('DELETE FROM slowsunday_play_milestones');
        $this->today = (string) $this->pdo->query('SELECT CURDATE()')->fetchColumn();
    }

    private function report(array $change = []): array
    {
        return array_merge([
            'game' => 'farmus', 'channel' => 'website', 'player' => str_repeat('a', 64), 'version' => '1.4.2',
            'start' => true, 'seconds' => 0, 'focused' => 0, 'milestones' => [],
        ], $change);
    }

    private function day(int $ago): string
    {
        return date('Y-m-d', strtotime("$this->today -$ago days"));
    }

    private function played(string $game, string $player, int $ago, int $seconds = 600, string $channel = 'website', string $env = 'sandbox'): void
    {
        $this->pdo->prepare("INSERT INTO slowsunday_play_days (environment, game, channel, player, day, seconds, focused, sessions, version) VALUES (?, ?, ?, ?, ?, ?, ?, 1, '1.0')")
            ->execute([$env, $game, $channel, str_pad($player, 64, '0'), $this->day($ago), $seconds, intdiv($seconds, 2)]);
    }

    private function reached(string $game, string $player, string $milestone, string $env = 'sandbox'): void
    {
        $this->pdo->prepare("INSERT INTO slowsunday_play_milestones (environment, game, channel, player, milestone, reached_at) VALUES (?, ?, 'website', ?, ?, NOW())")
            ->execute([$env, $game, str_pad($player, 64, '0'), $milestone]);
    }

    public function test_a_report_that_keeps_every_rule_is_accepted(): void
    {
        $this->assertNull(slowsunday_play_problem($this->report()));
        $this->assertNull(slowsunday_play_problem($this->report([
            'game' => 'pixeltwin', 'channel' => 'steam_demo', 'version' => '', 'start' => false, 'seconds' => 3600, 'focused' => 3600,
            'milestones' => array_merge(['ach:first_harvest', 'stage:03-first-vineyard', 'trial_end', 'demo_end', 'bought', 'a' . str_repeat('-', 59)], array_fill(0, 44, 'bought')),
        ])));
        $this->assertNull(slowsunday_play_problem($this->report(['version' => '2.0.1-beta+7.AbC', 'extra' => 'ignored'])));
        $this->assertNull(slowsunday_play_problem($this->report(['version' => str_repeat('9', 20)])));
        $this->assertNull(slowsunday_play_problem($this->report(['seconds' => 300.0, 'focused' => 0.0])));
    }

    public function test_a_report_that_breaks_a_rule_is_refused(): void
    {
        $broken = [
            ['game' => 'farmus maximus'], ['game' => 'Farmus'], ['game' => null], ['channel' => 'gog'], ['channel' => 'Steam'],
            ['player' => str_repeat('A', 64)], ['player' => str_repeat('a', 63)], ['player' => str_repeat('a', 64) . "\n"], ['player' => str_repeat('g', 64)],
            ['version' => str_repeat('1', 21)], ['version' => '1.0 beta'], ['version' => '1_0'], ['version' => 1.4],
            ['start' => 1], ['start' => 'true'], ['start' => null],
            ['seconds' => -1], ['seconds' => 3601], ['seconds' => 300.5], ['seconds' => '300'], ['seconds' => 1.0e20],
            ['seconds' => 100, 'focused' => 101], ['focused' => -1], ['focused' => 0.5],
            ['milestones' => 'bought'], ['milestones' => ['a' => 'bought']], ['milestones' => array_fill(0, 51, 'bought')],
            ['milestones' => ['Bought']], ['milestones' => [':bought']], ['milestones' => ['ach:first harvest']], ['milestones' => ['a' . str_repeat('b', 60)]], ['milestones' => [5]],
        ];
        foreach ($broken as $change) {
            $this->assertIsString(slowsunday_play_problem($this->report($change)), json_encode($change));
        }
        foreach (['game', 'channel', 'player', 'version', 'start', 'seconds', 'focused', 'milestones'] as $field) {
            $report = $this->report();
            unset($report[$field]);
            $this->assertIsString(slowsunday_play_problem($report), $field);
        }
    }

    public function test_reports_add_up_on_todays_row(): void
    {
        slowsunday_record_play($this->pdo, $this->report(['seconds' => 0, 'focused' => 0]));
        slowsunday_record_play($this->pdo, $this->report(['start' => false, 'seconds' => 300, 'focused' => 200]));
        slowsunday_record_play($this->pdo, $this->report(['start' => false, 'seconds' => 120, 'focused' => 120, 'version' => '1.5.0', 'channel' => 'itch']));
        slowsunday_record_play($this->pdo, $this->report(['seconds' => 30, 'focused' => 0, 'version' => '1.5.0', 'channel' => 'itch']));

        $rows = $this->pdo->query('SELECT environment, game, channel, day, seconds, focused, sessions, version FROM slowsunday_play_days')->fetchAll();
        $this->assertCount(1, $rows);
        $this->assertSame(['sandbox', 'farmus', 'itch', $this->today, 450, 320, 2, '1.5.0'], array_values($rows[0]));
    }

    public function test_a_day_never_holds_more_than_a_day_of_play(): void
    {
        for ($i = 0; $i < 25; $i++) {
            slowsunday_record_play($this->pdo, $this->report(['seconds' => 3600, 'focused' => 3600]));
        }
        $this->assertSame([86400, 86400], array_values($this->pdo->query('SELECT seconds, focused FROM slowsunday_play_days')->fetch()));
    }

    public function test_whole_floats_are_saved_as_whole_seconds(): void
    {
        slowsunday_record_play($this->pdo, $this->report(['seconds' => 300.0, 'focused' => 120.0]));
        $this->assertSame([300, 120], array_values($this->pdo->query('SELECT seconds, focused FROM slowsunday_play_days')->fetch()));
    }

    public function test_each_milestone_is_kept_once_with_when_it_first_came(): void
    {
        slowsunday_record_play($this->pdo, $this->report(['milestones' => ['ach:first_harvest', 'stage:01-start', 'ach:first_harvest']]));
        $this->pdo->exec("UPDATE slowsunday_play_milestones SET reached_at = '2026-01-01 00:00:00'");
        slowsunday_record_play($this->pdo, $this->report(['start' => false, 'milestones' => ['ach:first_harvest', 'bought']]));

        $rows = $this->pdo->query('SELECT milestone, reached_at FROM slowsunday_play_milestones ORDER BY milestone')->fetchAll();
        $this->assertSame(['ach:first_harvest', 'bought', 'stage:01-start'], array_column($rows, 'milestone'));
        $this->assertSame('2026-01-01 00:00:00', $rows[0]['reached_at']);
        $this->assertNotSame('2026-01-01 00:00:00', $rows[1]['reached_at']);
    }

    public function test_the_same_player_in_another_game_or_environment_is_kept_apart(): void
    {
        $this->played('farmus', str_repeat('a', 64), 0, 900, 'website', 'production');
        slowsunday_record_play($this->pdo, $this->report(['seconds' => 60, 'focused' => 60]));
        slowsunday_record_play($this->pdo, $this->report(['game' => 'fishus', 'seconds' => 30, 'focused' => 30]));

        $this->assertSame(900, $this->countRows("SELECT seconds FROM slowsunday_play_days WHERE environment = 'production'"));
        $this->assertSame(2, $this->countRows("SELECT COUNT(*) FROM slowsunday_play_days WHERE environment = 'sandbox'"));

        $overview = slowsunday_play_overview($this->pdo, $this->today, $this->today);
        $this->assertSame(2, $overview['all']['players']);
        $this->assertSame(90, $overview['all']['seconds']);
    }

    public function test_the_overview_counts_players_time_and_returns(): void
    {
        // a: started 20 days ago, back 10 and 2 days ago. b: new 3 days ago, back today. c: new 9 days ago, never back. d: new today.
        $this->played('farmus', 'a', 20, 100);
        $this->played('farmus', 'a', 10, 1000);
        $this->played('farmus', 'a', 2, 2000);
        $this->played('farmus', 'b', 3, 300);
        $this->played('farmus', 'b', 0, 300);
        $this->played('farmus', 'c', 9, 60);
        $this->played('fishus', 'd', 0, 7200, 'steam');
        $this->reached('farmus', 'a', 'trial_end');
        $this->reached('farmus', 'a', 'bought');
        $this->reached('farmus', 'b', 'trial_end');
        $this->reached('farmus', 'c', 'bought');
        $this->reached('farmus', 'b', 'bought', 'production');

        $o = slowsunday_play_overview($this->pdo, $this->day(29), $this->today);
        $all = $o['all'];
        $this->assertSame(4, $all['players']);
        $this->assertSame(4, $all['new_players']);
        $this->assertSame(1850, $all['median_seconds']);
        $this->assertSame(intdiv(3100 + 600 + 60 + 7200, 4), $all['average_seconds']);
        $this->assertSame(1.8, $all['average_days']);
        $this->assertSame(2, $all['came_back']);
        $this->assertSame(2, $all['week_new_players']);
        $this->assertSame(1, $all['came_back_after_a_week']);

        $farmus = $o['games']['farmus'];
        $this->assertSame([3, 2, 1, 2], [$farmus['players'], $farmus['reached_free_end'], $farmus['came_back_after_a_week'], $farmus['bought']]);
        $this->assertSame(600, $farmus['median_seconds']);
        $this->assertSame(0, $o['games']['legionus']['players']);

        $week = slowsunday_play_overview($this->pdo, $this->day(6), $this->today);
        $this->assertSame(3, $week['all']['players']);
        $this->assertSame(2, $week['all']['new_players']);
        $this->assertSame(0, $week['all']['week_new_players']);
        $this->assertSame(1, $week['games']['farmus']['bought']);
    }

    public function test_the_game_and_channel_filters_narrow_everything(): void
    {
        $this->played('farmus', 'a', 5, 100, 'steam_demo');
        $this->played('farmus', 'a', 1, 500, 'steam');
        $this->played('farmus', 'b', 1, 50, 'website');
        $this->played('mosaicus', 'c', 1, 50, 'steam');

        $steam = slowsunday_play_overview($this->pdo, $this->day(29), $this->today, 'farmus', 'steam');
        $this->assertSame(['farmus'], array_keys($steam['games']));
        $this->assertSame(1, $steam['all']['players']);
        $this->assertSame(500, $steam['all']['seconds']);
        $this->assertSame(1, $steam['all']['new_players']);

        $demo = slowsunday_play_daily($this->pdo, $this->day(6), $this->today, null, 'steam_demo');
        $this->assertCount(7, $demo);
        $this->assertSame(1, $demo[$this->day(5)]);
        $this->assertSame(0, $demo[$this->today]);

        $daily = slowsunday_play_daily($this->pdo, $this->day(6), $this->today);
        $this->assertSame(3, $daily[$this->day(1)]);
        $this->assertSame($this->day(5), slowsunday_play_first_day($this->pdo));
    }

    public function test_a_games_milestones_count_its_players_in_the_period_most_reached_first(): void
    {
        $this->played('farmus', 'a', 40);
        $this->played('farmus', 'b', 1);
        $this->played('farmus', 'c', 2);
        $this->played('fishus', 'd', 1);
        foreach (['b', 'c', 'a'] as $p) {
            $this->reached('farmus', $p, 'stage:01-first-field');
        }
        $this->reached('farmus', 'b', 'stage:02-first-vineyard');
        $this->reached('farmus', 'c', 'ach:first_harvest');
        $this->reached('farmus', 'a', 'bought');
        $this->reached('fishus', 'd', 'bought');

        $this->assertSame(
            ['stage:01-first-field' => 2, 'ach:first_harvest' => 1, 'stage:02-first-vineyard' => 1],
            slowsunday_play_milestones($this->pdo, $this->day(29), 'farmus')
        );
    }

    public function test_milestones_have_readable_names(): void
    {
        $this->assertSame('Achievement: First harvest', slowsunday_play_milestone_name('ach:first_harvest'));
        $this->assertSame('Stage 3: First vineyard', slowsunday_play_milestone_name('stage:03-first-vineyard'));
        $this->assertSame('Stage 12: Rome', slowsunday_play_milestone_name('stage:12-rome'));
        $this->assertSame('Reached the end of the free part', slowsunday_play_milestone_name('trial_end'));
        $this->assertSame('Reached the end of the demo', slowsunday_play_milestone_name('demo_end'));
        $this->assertSame('Bought', slowsunday_play_milestone_name('bought', 'farmus'));
        $this->assertSame('Bought a photo pet', slowsunday_play_milestone_name('bought', 'pixeltwin'));
        $this->assertSame('Something new', slowsunday_play_milestone_name('something-new'));
    }

    public function test_times_and_middles(): void
    {
        $this->assertSame(0, slowsunday_play_median([]));
        $this->assertSame(5, slowsunday_play_median([9, 1, 5]));
        $this->assertSame(4, slowsunday_play_median([1, 3, 5, 100]));
        $this->assertSame('45s', slowsunday_play_duration(45));
        $this->assertSame('12m', slowsunday_play_duration(12 * 60 + 59));
        $this->assertSame('2h 5m', slowsunday_play_duration(2 * 3600 + 5 * 60));
    }
}
