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
            return [200, json_encode(['items' => [['id' => 'v2', 'snippet' => ['description' => 'Contact: Maria@Plays.tv']]]])];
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
        $this->assertSame(['ok' => true, 'found' => 1, 'skipped' => 2], $this->find());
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
}
