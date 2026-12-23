<?php
declare(strict_types=1);

namespace Tests\Unit\SlowSunday;

require_once PROJECT_ROOT . '/slowsunday/lib/creator_finder.php';

final class CreatorFinderTest extends StoreTestCase
{
    private mixed $savedKey;
    private int $calls = 0;
    private int $searches = 0;
    private ?int $quotaOnSearch = null;
    private const NOW = 1800000000;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedKey = $_ENV['YOUTUBE_API_KEY'] ?? null;
        $_ENV['YOUTUBE_API_KEY'] = 'dummy-key';
    }

    protected function tearDown(): void
    {
        if ($this->savedKey === null) {
            unset($_ENV['YOUTUBE_API_KEY']);
        } else {
            $_ENV['YOUTUBE_API_KEY'] = $this->savedKey;
        }
        parent::tearDown();
    }

    private function http(): callable
    {
        return function (string $url): array {
            $this->calls++;
            $path = basename(parse_url($url, PHP_URL_PATH));
            if ($path !== 'search') {
                $this->assertStringNotContainsString('maxResults', $url);
            }
            if ($path === 'search') {
                $this->searches++;
                if ($this->quotaOnSearch === $this->searches) {
                    return [403, json_encode(['error' => ['errors' => [['reason' => 'quotaExceeded']], 'message' => 'quota']])];
                }
                $items = [];
                foreach (['UCsmall' => 'v1', 'UCgood' => 'v2', 'UCbig' => 'v3'] as $channel => $video) {
                    $items[] = ['id' => ['videoId' => $video], 'snippet' => ['channelId' => $channel, 'channelTitle' => $channel, 'title' => 'Cozy &amp; calm ' . $video, 'publishedAt' => '2026-12-10T10:00:00Z']];
                }
                return [200, json_encode(['items' => $items])];
            }
            if ($path === 'channels') {
                $row = fn (string $id, int $subs, string $desc = '') => [
                    'id' => $id,
                    'snippet' => ['title' => 'Chan ' . $id, 'description' => $desc, 'customUrl' => '@' . $id],
                    'statistics' => ['subscriberCount' => (string) $subs, 'hiddenSubscriberCount' => false],
                ];
                return [200, json_encode(['items' => [
                    $row('UCsmall', 500), $row('UCgood', 12000, 'Hello, mail noreply@x.com'), $row('UCbig', 80000),
                ]])];
            }
            if ($path === 'playlistItems') {
                return [200, json_encode(['items' => $this->uploads([5, 20, 40, 70, 100])])];
            }
            return [200, json_encode(['items' => [['id' => 'v2', 'snippet' => ['description' => 'Contact: Maria@Plays.tv'], 'contentDetails' => ['duration' => 'PT12M3S']]]])];
        };
    }

    /** Uploads playlist items posted the given numbers of days before NOW, newest first. */
    private function uploads(array $daysAgo): array
    {
        return array_map(fn (int $days) => ['contentDetails' => ['videoPublishedAt' => gmdate('Y-m-d\TH:i:s\Z', self::NOW - $days * 86400)]], $daysAgo);
    }

    /** Five channels in range: a studio, a trailer, a Short, one that rarely posts and one who plays games often. */
    private function mixedHttp(): callable
    {
        $videos = ['UCstudio' => ['s1', 'Cozy farm gameplay', 'PT20M'], 'UCtrailer' => ['t1', 'Harvest Hill - Official Trailer', 'PT20M'],
            'UCshort' => ['h1', 'This farm game is cute', 'PT50S'], 'UCquiet' => ['q1', 'Trying a farm game', 'PT30M'], 'UCplayer' => ['p1', 'Cozy farm game first look', 'PT25M']];
        return function (string $url) use ($videos): array {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $path = basename(parse_url($url, PHP_URL_PATH));
            if ($path === 'search') {
                $items = [];
                foreach ($videos as $channel => [$id, $title]) {
                    $items[] = ['id' => ['videoId' => $id], 'snippet' => ['channelId' => $channel, 'title' => $title, 'publishedAt' => '2027-01-10T10:00:00Z']];
                }
                return [200, json_encode(['items' => $items])];
            }
            if ($path === 'channels') {
                $items = [];
                foreach (explode(',', $query['id']) as $id) {
                    $desc = $id === 'UCstudio' ? 'We are a small indie studio making cozy games.' : 'I play indie games. Developers and publishers: keys to me@plays.tv';
                    $items[] = ['id' => $id, 'snippet' => ['title' => 'Chan ' . $id, 'description' => $desc], 'statistics' => ['subscriberCount' => '5000']];
                }
                return [200, json_encode(['items' => $items])];
            }
            if ($path === 'playlistItems') {
                return [200, json_encode(['items' => $this->uploads($query['playlistId'] === 'UUquiet' ? [10, 150, 200] : [2, 9, 16, 23, 30])])];
            }
            $items = [];
            foreach ($videos as [$id, , $duration]) {
                $items[] = ['id' => $id, 'snippet' => ['description' => ''], 'contentDetails' => ['duration' => $duration]];
            }
            return [200, json_encode(['items' => $items])];
        };
    }

    private function find(): array
    {
        return slowsunday_find_creators($this->pdo, 'farmus', $this->http(), self::NOW);
    }

    private function stored(): int
    {
        return $this->countRows('SELECT COUNT(*) FROM slowsunday_creator_candidates WHERE environment = ?', [current_environment()]);
    }

    public function test_finding_keeps_channels_in_range_with_their_email(): void
    {
        $this->assertSame(['ok' => true, 'found' => 1, 'skipped' => 2, 'cleared' => 0], $this->find());
        $rows = slowsunday_creator_candidates($this->pdo, 'farmus');
        $this->assertCount(1, $rows);
        $this->assertSame('UCgood', $rows[0]['channel_id']);
        $this->assertSame(12000, (int) $rows[0]['subscribers']);
        $this->assertSame('Maria@Plays.tv', $rows[0]['email']);
        $this->assertSame('v2', $rows[0]['video_id']);
        $this->assertSame('Cozy & calm v2', $rows[0]['video_title']);
        $this->assertSame('UCgood', $rows[0]['handle']);
    }

    public function test_finding_twice_adds_nothing_new_and_hidden_stays_hidden(): void
    {
        $this->find();
        $id = (int) slowsunday_creator_candidates($this->pdo)[0]['id'];
        $this->assertTrue(slowsunday_hide_candidate($this->pdo, $id));
        $this->assertSame(0, $this->find()['found']);
        $this->assertSame(1, $this->stored());
        $this->assertSame([], slowsunday_creator_candidates($this->pdo));
    }

    public function test_a_channel_already_on_the_list_is_skipped(): void
    {
        $this->assertTrue(slowsunday_add_creator($this->pdo, ['name' => 'Good', 'email' => 'good@plays.tv', 'channel_url' => 'https://www.youtube.com/@UCGOOD', 'game' => 'farmus'])['ok']);
        $this->assertSame(0, $this->find()['found']);
        $this->assertSame(0, $this->stored());
    }

    public function test_quota_stores_nothing(): void
    {
        $this->quotaOnSearch = 2;
        $this->assertSame(['ok' => false, 'error' => 'quota'], $this->find());
        $this->assertSame(0, $this->stored());
    }

    public function test_no_key_is_reported(): void
    {
        unset($_ENV['YOUTUBE_API_KEY']);
        $this->assertSame(['ok' => false, 'error' => 'no_key'], $this->find());
        $this->assertSame(0, $this->calls);
    }

    public function test_the_first_real_email_is_taken(): void
    {
        $this->assertSame('Maria@Plays.tv', slowsunday_finder_email('noreply@x.com and hi@example.com', 'Business: Maria@Plays.tv, other@plays.tv'));
        $this->assertNull(slowsunday_finder_email('nothing here'));
    }

    public function test_adding_a_candidate_makes_a_creator(): void
    {
        $this->find();
        $id = (int) slowsunday_creator_candidates($this->pdo)[0]['id'];
        $result = slowsunday_add_candidate($this->pdo, $id);
        $this->assertTrue($result['ok']);
        $creator = slowsunday_creator($this->pdo, $result['id']);
        $this->assertSame('maria@plays.tv', $creator['email']);
        $this->assertSame('https://www.youtube.com/@UCgood', $creator['channel_url']);
        $this->assertSame('Found by search: Cozy & calm v2', $creator['note']);
        $this->assertSame([], slowsunday_creator_candidates($this->pdo));
    }

    public function test_adding_without_an_email_or_with_a_bad_one_keeps_it_new(): void
    {
        $this->find();
        $this->pdo->prepare('UPDATE slowsunday_creator_candidates SET email = NULL')->execute();
        $id = (int) slowsunday_creator_candidates($this->pdo)[0]['id'];

        $none = slowsunday_add_candidate($this->pdo, $id);
        $this->assertFalse($none['ok']);
        $this->assertTrue($none['no_email']);

        $bad = slowsunday_add_candidate($this->pdo, $id, 'not an email');
        $this->assertSame('bad_email', $bad['error']);
        $this->assertCount(1, slowsunday_creator_candidates($this->pdo));

        $this->assertTrue(slowsunday_add_candidate($this->pdo, $id, 'me@plays.tv')['ok']);
        $this->assertCount(0, slowsunday_creator_candidates($this->pdo));
    }

    public function test_finding_removes_new_candidates_older_than_30_days_but_keeps_hidden_ones(): void
    {
        $old = $this->pdo->prepare(
            "INSERT INTO slowsunday_creator_candidates (environment, channel_id, title, subscribers, game, video_id, video_title, status, found_at)
             VALUES (?, ?, 'Old', 5000, 'farmus', 'vx', 'Old video', ?, NOW() - INTERVAL 40 DAY)"
        );
        $old->execute([current_environment(), 'UColdnew', 'new']);
        $old->execute([current_environment(), 'UColdhidden', 'hidden']);

        $this->find();

        $ids = $this->pdo->prepare('SELECT channel_id FROM slowsunday_creator_candidates WHERE environment = ? ORDER BY channel_id');
        $ids->execute([current_environment()]);
        $this->assertSame(['UCgood', 'UColdhidden'], $ids->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function test_studios_trailers_shorts_and_quiet_channels_are_left_out(): void
    {
        $this->assertSame(['ok' => true, 'found' => 1, 'skipped' => 4, 'cleared' => 0], slowsunday_find_creators($this->pdo, 'farmus', $this->mixedHttp(), self::NOW));
        $this->assertSame(['UCplayer'], array_column(slowsunday_creator_candidates($this->pdo), 'channel_id'));
    }

    public function test_waiting_studios_are_hidden_and_other_misfits_dropped(): void
    {
        $insert = $this->pdo->prepare(
            "INSERT INTO slowsunday_creator_candidates (environment, channel_id, title, subscribers, game, video_id, video_title, status)
             VALUES (?, ?, ?, 5000, 'farmus', ?, ?, 'new')"
        );
        foreach (['UCstudio' => 's1', 'UCshort' => 'h1', 'UCquiet' => 'q1', 'UCplayer' => 'p1'] as $channel => $video) {
            $insert->execute([current_environment(), $channel, 'Chan ' . $channel, $video, 'A farm game']);
        }
        $insert->execute([current_environment(), 'UCtrailer', 'Chan UCtrailer', 't1', 'Harvest Hill - Official Trailer']);

        $this->assertSame(4, slowsunday_find_creators($this->pdo, 'farmus', $this->mixedHttp(), self::NOW)['cleared']);
        $rows = $this->pdo->prepare('SELECT channel_id, status FROM slowsunday_creator_candidates WHERE environment = ? ORDER BY channel_id');
        $rows->execute([current_environment()]);
        $this->assertSame(['UCplayer' => 'new', 'UCstudio' => 'hidden'], $rows->fetchAll(\PDO::FETCH_KEY_PAIR));
    }

    public function test_legionus_searches_include_the_survivors_streamers(): void
    {
        $this->assertCount(4, SLOWSUNDAY_FINDER_QUERIES['legionus']);
        foreach (['megabonk', 'vampire survivors like', 'survivors like roguelite'] as $query) {
            $this->assertContains($query, SLOWSUNDAY_FINDER_QUERIES['legionus']);
        }
    }

    public function test_history_searches_mark_their_channels_and_the_mark_carries_over(): void
    {
        $queries = [];
        $http = function (string $url) use (&$queries): array {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $path = basename(parse_url($url, PHP_URL_PATH));
            if ($path === 'search') {
                $queries[] = $query['q'];
                $history = in_array($query['q'], SLOWSUNDAY_FINDER_HISTORY_QUERIES['legionus'], true);
                // The gaming channel also turns up in a history search, and keeps the mark of the search that found it first.
                $items = [['id' => ['videoId' => 'g1'], 'snippet' => ['channelId' => 'UCgamer', 'title' => 'Legion run', 'publishedAt' => '2027-01-10T10:00:00Z']]];
                if ($history) {
                    array_unshift($items, ['id' => ['videoId' => 'h1'], 'snippet' => ['channelId' => 'UChistorian', 'title' => 'How the legion marched', 'publishedAt' => '2027-01-10T10:00:00Z']]);
                }
                return [200, json_encode(['items' => $items])];
            }
            if ($path === 'channels') {
                $items = [];
                foreach (explode(',', $query['id']) as $id) {
                    $items[] = ['id' => $id, 'snippet' => ['title' => 'Chan ' . $id, 'description' => 'Contact: ' . strtolower($id) . '@mail.tv'], 'statistics' => ['subscriberCount' => '5000']];
                }
                return [200, json_encode(['items' => $items])];
            }
            if ($path === 'playlistItems') {
                return [200, json_encode(['items' => $this->uploads([2, 9, 16])])];
            }
            return [200, json_encode(['items' => [
                ['id' => 'g1', 'snippet' => ['description' => ''], 'contentDetails' => ['duration' => 'PT20M']],
                ['id' => 'h1', 'snippet' => ['description' => ''], 'contentDetails' => ['duration' => 'PT20M']],
            ]])];
        };

        $this->assertSame(2, slowsunday_find_creators($this->pdo, 'legionus', $http, self::NOW)['found']);
        $this->assertSame(array_merge(SLOWSUNDAY_FINDER_QUERIES['legionus'], SLOWSUNDAY_FINDER_HISTORY_QUERIES['legionus']), $queries);
        $rows = array_column(slowsunday_creator_candidates($this->pdo, 'legionus'), null, 'channel_id');
        $this->assertSame('games', $rows['UCgamer']['audience']);
        $this->assertSame('history', $rows['UChistorian']['audience']);

        $added = slowsunday_add_candidate($this->pdo, (int) $rows['UChistorian']['id']);
        $this->assertTrue($added['ok']);
        $this->assertSame('history', slowsunday_creator($this->pdo, $added['id'])['audience']);
        $gamer = slowsunday_add_candidate($this->pdo, (int) $rows['UCgamer']['id']);
        $this->assertSame('games', slowsunday_creator($this->pdo, $gamer['id'])['audience']);
    }

    public function test_study_searches_find_streamers_for_the_strip_games_only(): void
    {
        $queries = [];
        $http = function (string $url) use (&$queries): array {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $path = basename(parse_url($url, PHP_URL_PATH));
            if ($path === 'search') {
                $queries[] = $query['q'];
                return [200, json_encode(['items' => [['id' => ['videoId' => 's1'], 'snippet' => ['channelId' => 'UCstudy', 'title' => '4 hour study with me', 'publishedAt' => '2027-01-10T10:00:00Z']]]])];
            }
            if ($path === 'channels') {
                return [200, json_encode(['items' => [['id' => 'UCstudy', 'snippet' => ['title' => 'Quiet Desk', 'description' => 'Business: desk@mail.tv'], 'statistics' => ['subscriberCount' => '20000']]]])];
            }
            if ($path === 'playlistItems') {
                return [200, json_encode(['items' => $this->uploads([1, 4, 8])])];
            }
            return [200, json_encode(['items' => [['id' => 's1', 'snippet' => ['description' => ''], 'contentDetails' => ['duration' => 'PT4H']]]])];
        };

        $this->assertSame(['ok' => false, 'error' => 'game_not_for_audience'], slowsunday_find_creators($this->pdo, 'legionus', $http, self::NOW, 'study'));
        $this->assertSame([], $queries);

        $this->assertSame(1, slowsunday_find_creators($this->pdo, 'fishus', $http, self::NOW, 'study')['found']);
        $this->assertSame(SLOWSUNDAY_FINDER_STUDY_QUERIES, $queries);
        $row = slowsunday_creator_candidates($this->pdo, 'fishus')[0];
        $this->assertSame('study', $row['audience']);
        $added = slowsunday_add_candidate($this->pdo, (int) $row['id']);
        $this->assertSame('study', slowsunday_creator($this->pdo, $added['id'])['audience']);
    }

    public function test_studios_and_video_lengths_are_read(): void
    {
        $this->assertTrue(slowsunday_finder_is_studio('Pixel Forge Studios', ''));
        $this->assertTrue(slowsunday_finder_is_studio('Pixel Forge', 'Wishlist our new game on Steam!'));
        $this->assertTrue(slowsunday_finder_is_studio('Pixel Forge', "We're a tiny two person developer from Oslo."));
        $this->assertFalse(slowsunday_finder_is_studio('Cozy Kat', 'I play cozy games. Developers and publishers: send keys to kat@plays.tv. Join our gaming community!'));
        $this->assertSame(3723, slowsunday_finder_seconds('PT1H2M3S'));
        $this->assertSame(45, slowsunday_finder_seconds('PT45S'));
        $this->assertNull(slowsunday_finder_seconds('P0D'));
        $this->assertNull(slowsunday_finder_seconds('soon'));
        $this->assertTrue(slowsunday_finder_is_promo('Our game - Announcement Teaser', 900));
        $this->assertFalse(slowsunday_finder_is_promo('Is this the best survivors-like?', null));
    }
}
