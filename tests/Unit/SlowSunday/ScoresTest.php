<?php
declare(strict_types=1);

namespace Tests\Unit\SlowSunday;

require_once PROJECT_ROOT . '/slowsunday/lib/scores.php';

final class ScoresTest extends StoreTestCase
{
    private const BOARD = 'latium:endless:easy';

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->exec('DELETE FROM slowsunday_scores');
    }

    private function post(array $change = []): array
    {
        return array_merge([
            'game' => 'legionus', 'player' => str_repeat('a', 64), 'name' => 'Marcus_7', 'board' => self::BOARD,
            'score' => 400, 'kills' => 200, 'seconds' => 600, 'vows' => ['no_shield', 'swift'], 'version' => '1.2.0', 'channel' => 'steam',
        ], $change);
    }

    private function save(array $change = []): array
    {
        $post = $this->post($change);
        $this->assertNull(slowsunday_scores_problem($post), json_encode($change));
        return slowsunday_scores_record($this->pdo, $post);
    }

    private function player(string $letter): string
    {
        return str_repeat($letter, 64);
    }

    public function test_a_post_that_keeps_every_rule_is_accepted(): void
    {
        $this->assertNull(slowsunday_scores_problem($this->post()));
        $this->assertNull(slowsunday_scores_problem($this->post(['board' => 'daily:2026-12-22', 'vows' => [], 'version' => '', 'name' => 'abc'])));
        $this->assertNull(slowsunday_scores_problem($this->post(['board' => 'gaul:decimatio:hard', 'name' => str_repeat('A', 16), 'channel' => 'steam_demo'])));
        $this->assertNull(slowsunday_scores_problem($this->post(['score' => 0, 'kills' => 0, 'seconds' => 0])));
        $this->assertNull(slowsunday_scores_problem($this->post(['score' => 3456000, 'kills' => 864000, 'seconds' => 21600])));
        $this->assertNull(slowsunday_scores_problem($this->post(['score' => 400.0, 'kills' => 200.0, 'seconds' => 600.0])));
        $this->assertNull(slowsunday_scores_problem($this->post(['extra' => 'ignored'])));
    }

    public function test_a_post_that_breaks_a_rule_is_refused_as_a_bad_request(): void
    {
        $broken = [
            ['game' => 'farmus'], ['game' => null],
            ['player' => str_repeat('A', 64)], ['player' => str_repeat('a', 63)], ['player' => str_repeat('a', 64) . "\n"],
            ['board' => 'latium:endless'], ['board' => 'Latium:endless:easy'], ['board' => 'latium:survival:easy'], ['board' => 'latium:endless:brutal'],
            ['board' => 'latium:endless:easy' . "\n"], ['board' => 'daily:2026-13-01'], ['board' => 'daily:2026-02-30'], ['board' => 'daily:26-12-22'], ['board' => 5], ['board' => str_repeat('a', 60) . ':endless:easy'],
            ['version' => str_repeat('1', 21)], ['version' => '1.0 beta'], ['version' => 1.2],
            ['channel' => 'gog'], ['channel' => null],
            ['score' => -1], ['score' => '400'], ['score' => 400.5], ['kills' => -1], ['seconds' => -1], ['score' => null], ['kills' => 1.0e20],
            ['seconds' => 21601, 'kills' => 0, 'score' => 0],
            ['kills' => 24001, 'seconds' => 600, 'score' => 0],
            ['score' => 801, 'kills' => 200],
            ['vows' => 'swift'], ['vows' => ['a' => 'swift']], ['vows' => array_fill(0, 21, 'swift')], ['vows' => ['Swift']], ['vows' => [5]], ['vows' => ['a b']],
            ['vows' => array_fill(0, 20, str_repeat('v', 30))],
        ];
        foreach ($broken as $change) {
            $problem = slowsunday_scores_problem($this->post($change));
            $this->assertSame('BAD_REQUEST', $problem['code'] ?? null, json_encode($change));
            $this->assertNotSame('', $problem['message']);
        }
        foreach (['game', 'player', 'board', 'version', 'channel', 'score', 'kills', 'seconds', 'vows'] as $field) {
            $post = $this->post();
            unset($post[$field]);
            $this->assertSame('BAD_REQUEST', slowsunday_scores_problem($post)['code'] ?? null, $field);
        }
    }

    public function test_a_refused_name_answers_name_refused(): void
    {
        $names = ['ab', str_repeat('a', 17), 'two words', 'Mårcus', 'a-b-c', "abc\n", '', null, 5, 'fuck', 'F_u_c_k_er', 'Sh1t', 'xXhitlerXx', 'BITCH', 'n1gg3r', 'big_n4zi'];
        foreach ($names as $name) {
            $this->assertSame('NAME_REFUSED', slowsunday_scores_problem($this->post(['name' => $name]))['code'] ?? null, json_encode($name));
        }
        foreach (['Marcus', 'Julia_7', 'abc', 'Scipio_Africanus', 'Class1c', 'Hello_World'] as $name) {
            $this->assertNull(slowsunday_scores_problem($this->post(['name' => $name])), $name);
        }
    }

    public function test_the_first_post_makes_a_row_and_answers_rank_of_and_best(): void
    {
        $this->assertSame(['rank' => 1, 'of' => 1, 'best' => 400], $this->save());
        $row = $this->pdo->query('SELECT * FROM slowsunday_scores')->fetch();
        $this->assertSame(['sandbox', 'legionus', self::BOARD, 'Marcus_7', 400, 200, 600, 'no_shield,swift', 'steam', '1.2.0', 0],
            [$row['environment'], $row['game'], $row['board'], $row['name'], $row['score'], $row['kills'], $row['seconds'], $row['vows'], $row['channel'], $row['version'], $row['hidden']]);
    }

    public function test_a_player_keeps_the_best_run_and_takes_the_latest_name(): void
    {
        $this->save();
        $this->assertSame(['rank' => 1, 'of' => 1, 'best' => 400], $this->save(['score' => 300, 'kills' => 100, 'seconds' => 300, 'name' => 'Marcus_8', 'vows' => [], 'channel' => 'itch', 'version' => '1.3.0']));
        $row = $this->pdo->query('SELECT * FROM slowsunday_scores')->fetch();
        $this->assertSame([400, 200, 600, 'no_shield,swift', 'steam', '1.2.0', 'Marcus_8'], [$row['score'], $row['kills'], $row['seconds'], $row['vows'], $row['channel'], $row['version'], $row['name']]);

        $this->assertSame(['rank' => 1, 'of' => 1, 'best' => 400], $this->save(['score' => 400, 'kills' => 150, 'seconds' => 200]));
        $this->assertSame(200, $this->countRows('SELECT kills FROM slowsunday_scores'));

        $this->assertSame(['rank' => 1, 'of' => 1, 'best' => 900], $this->save(['score' => 900, 'kills' => 300, 'seconds' => 900, 'vows' => ['swift'], 'channel' => 'itch', 'version' => '1.3.0']));
        $row = $this->pdo->query('SELECT * FROM slowsunday_scores')->fetch();
        $this->assertSame([900, 300, 900, 'swift', 'itch', '1.3.0'], [$row['score'], $row['kills'], $row['seconds'], $row['vows'], $row['channel'], $row['version']]);
        $this->assertSame(1, $this->countRows('SELECT COUNT(*) FROM slowsunday_scores'));
    }

    public function test_rank_and_of_count_visible_rows_with_equal_scores_sharing_a_place(): void
    {
        $this->save(['player' => $this->player('a'), 'score' => 400]);
        $this->save(['player' => $this->player('b'), 'score' => 800, 'kills' => 200]);
        $this->assertSame(['rank' => 2, 'of' => 3, 'best' => 400], $this->save(['player' => $this->player('c'), 'score' => 400]));
        $this->assertSame(['rank' => 1, 'of' => 3, 'best' => 800], $this->save(['player' => $this->player('b'), 'name' => 'Brutus', 'score' => 100]));
        $this->assertSame(['rank' => 1, 'of' => 1, 'best' => 400], $this->save(['board' => 'gaul:endless:easy']));
    }

    public function test_boards_games_and_environments_are_kept_apart(): void
    {
        $this->save(['board' => 'daily:2026-12-22', 'score' => 800]);
        $this->save(['board' => 'latium:decimatio:easy', 'score' => 600]);
        $this->pdo->prepare("INSERT INTO slowsunday_scores (environment, game, board, player, name, score) VALUES ('production', 'legionus', ?, ?, 'Livia', 4000)")->execute([self::BOARD, $this->player('p')]);
        $this->pdo->prepare("INSERT INTO slowsunday_scores (environment, game, board, player, name, score) VALUES ('sandbox', 'farmus', ?, ?, 'Livia', 4000)")->execute([self::BOARD, $this->player('f')]);

        $this->assertSame(['rank' => 1, 'of' => 1, 'best' => 400], $this->save());
        $this->assertSame(1, slowsunday_scores_count($this->pdo, 'legionus', self::BOARD));
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM slowsunday_scores WHERE environment = 'production'"));
        $this->assertSame(['Marcus_7'], array_column(slowsunday_scores_top($this->pdo, 'legionus', self::BOARD), 'name'));
    }

    public function test_hidden_rows_are_left_out_of_the_top_the_rank_and_the_count(): void
    {
        $this->save(['player' => $this->player('a'), 'name' => 'Aulus', 'score' => 800]);
        $this->save(['player' => $this->player('b'), 'name' => 'Brutus', 'score' => 600]);
        $this->save(['player' => $this->player('c'), 'name' => 'Cato', 'score' => 400]);
        $id = (int) $this->pdo->query("SELECT id FROM slowsunday_scores WHERE name = 'Aulus'")->fetchColumn();

        $this->assertTrue(slowsunday_scores_set_hidden($this->pdo, $id, true));
        $this->assertSame(['Brutus', 'Cato'], array_column(slowsunday_scores_top($this->pdo, 'legionus', self::BOARD), 'name'));
        $this->assertSame(['rank' => 1, 'of' => 2, 'best' => 600], $this->save(['player' => $this->player('b'), 'name' => 'Brutus', 'score' => 100]));

        $board = slowsunday_scores_board($this->pdo, 'legionus', self::BOARD, $this->player('c'));
        $this->assertSame(['rank' => 2, 'score' => 400], $board['you']);
        $this->assertSame(2, $board['of']);
        $this->assertNull(slowsunday_scores_board($this->pdo, 'legionus', self::BOARD, $this->player('a'))['you']);

        // The hidden player posting again changes nothing about being hidden.
        $this->save(['player' => $this->player('a'), 'name' => 'Aulus', 'score' => 900, 'kills' => 300]);
        $this->assertSame(1, $this->countRows('SELECT hidden FROM slowsunday_scores WHERE id = ' . $id));
        $this->assertSame(['Brutus', 'Cato'], array_column(slowsunday_scores_top($this->pdo, 'legionus', self::BOARD), 'name'));

        $this->assertTrue(slowsunday_scores_set_hidden($this->pdo, $id, false));
        $this->assertSame(['Aulus', 'Brutus', 'Cato'], array_column(slowsunday_scores_top($this->pdo, 'legionus', self::BOARD), 'name'));
    }

    public function test_the_admin_can_only_hide_rows_of_its_own_environment(): void
    {
        $this->pdo->prepare("INSERT INTO slowsunday_scores (environment, game, board, player, name, score) VALUES ('production', 'legionus', ?, ?, 'Livia', 40)")->execute([self::BOARD, $this->player('p')]);
        $id = (int) $this->pdo->lastInsertId();
        $this->assertFalse(slowsunday_scores_set_hidden($this->pdo, $id, true));
        $this->assertFalse(slowsunday_scores_set_hidden($this->pdo, 999999, true));
        $this->assertSame(0, $this->countRows('SELECT hidden FROM slowsunday_scores WHERE id = ' . $id));
    }

    public function test_the_board_answer_has_the_shape_the_game_reads(): void
    {
        $this->assertSame(['top' => [], 'you' => null, 'of' => 0], slowsunday_scores_board($this->pdo, 'legionus', self::BOARD, null));

        for ($i = 1; $i <= 12; $i++) {
            $this->save(['player' => str_pad((string) dechex($i), 64, '0', STR_PAD_LEFT), 'name' => 'Legate_' . $i, 'score' => $i * 100, 'kills' => $i * 50, 'seconds' => $i * 20]);
        }
        $this->save(['player' => str_pad('d', 64, '0', STR_PAD_LEFT), 'name' => 'Twin', 'score' => 700, 'kills' => 200]);

        $mine = str_pad('2', 64, '0', STR_PAD_LEFT);
        $board = slowsunday_scores_board($this->pdo, 'legionus', self::BOARD, $mine);
        $this->assertSame(['top', 'you', 'of'], array_keys($board));
        $this->assertSame(13, $board['of']);
        $this->assertCount(10, $board['top']);
        $this->assertSame(['rank', 'name', 'score', 'kills', 'seconds'], array_keys($board['top'][0]));
        $this->assertSame(['rank' => 1, 'name' => 'Legate_12', 'score' => 1200, 'kills' => 600, 'seconds' => 240], $board['top'][0]);
        $this->assertSame([1, 2, 3, 4, 5, 6, 6, 8, 9, 10], array_column($board['top'], 'rank'));
        $this->assertSame(['Legate_7', 'Twin'], [$board['top'][5]['name'], $board['top'][6]['name']]);
        $this->assertSame(['rank' => 12, 'score' => 200], $board['you']);
        $this->assertSame(['rank' => 6, 'score' => 700], slowsunday_scores_board($this->pdo, 'legionus', self::BOARD, str_pad('7', 64, '0', STR_PAD_LEFT))['you']);
        $this->assertNull(slowsunday_scores_board($this->pdo, 'legionus', self::BOARD, $this->player('e'))['you']);
        $this->assertIsInt($board['top'][0]['score']);
        $this->assertSame('{"top":[],"you":null,"of":0}', json_encode(slowsunday_scores_board($this->pdo, 'legionus', 'nowhere:endless:easy', null)));
    }

    public function test_the_admin_lists_boards_and_the_best_fifty_rows(): void
    {
        for ($i = 1; $i <= 55; $i++) {
            $this->save(['player' => str_pad((string) dechex($i), 64, '0', STR_PAD_LEFT), 'name' => 'Legate_' . $i, 'score' => $i, 'kills' => $i, 'seconds' => $i]);
        }
        $this->save(['board' => 'daily:2026-12-22']);
        $id = (int) $this->pdo->query("SELECT id FROM slowsunday_scores WHERE name = 'Legate_55'")->fetchColumn();
        slowsunday_scores_set_hidden($this->pdo, $id, true);

        $boards = array_column(slowsunday_scores_boards($this->pdo, 'legionus'), null, 'board');
        $this->assertSame(['rows' => 55, 'hidden' => 1], ['rows' => $boards[self::BOARD]['rows'], 'hidden' => $boards[self::BOARD]['hidden']]);
        $this->assertSame(1, $boards['daily:2026-12-22']['rows']);

        $rows = slowsunday_scores_admin_rows($this->pdo, 'legionus', self::BOARD);
        $this->assertCount(50, $rows);
        $this->assertSame(['Legate_55', 1], [$rows[0]['name'], (int) $rows[0]['hidden']]);
        $this->assertSame('Legate_6', $rows[49]['name']);
    }
}
