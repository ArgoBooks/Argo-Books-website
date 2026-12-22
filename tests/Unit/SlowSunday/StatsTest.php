<?php
declare(strict_types=1);

namespace Tests\Unit\SlowSunday;

require_once PROJECT_ROOT . '/slowsunday/lib/stats.php';

final class StatsTest extends StoreTestCase
{
    private const PHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1';

    public function test_the_source_is_the_tag_then_the_site_that_sent_the_visit(): void
    {
        $this->assertSame('tiktok', slowsunday_stats_source(' TikTok ', 'https://www.youtube.com/'));
        $this->assertSame('youtube', slowsunday_stats_source('not a tag!', 'https://www.youtube.com/'));
        $this->assertSame('youtube', slowsunday_stats_source(null, 'https://m.youtube.com/watch?v=1'));
        $this->assertSame('instagram', slowsunday_stats_source(null, 'https://l.instagram.com/?u=x'));
        $this->assertSame('google', slowsunday_stats_source(null, 'https://www.google.co.uk/'));
        $this->assertSame('internal', slowsunday_stats_source(null, 'https://slowsundaygames.com/farmus-maximus/'));
        $this->assertSame('someblog.example', slowsunday_stats_source(null, 'https://www.someblog.example/post'));
        $this->assertSame('nottiktok.com', slowsunday_stats_source(null, 'https://nottiktok.com/'));
        $this->assertSame('direct', slowsunday_stats_source(null, ''));
        $this->assertSame('direct', slowsunday_stats_source(null, 'not an address'));
        $this->assertSame('direct', slowsunday_stats_source(['x'], ['y']));
    }

    public function test_the_device_comes_from_the_browser(): void
    {
        $this->assertSame('phone', slowsunday_stats_device(self::PHONE));
        $this->assertSame('phone', slowsunday_stats_device('Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 Chrome/131.0 Mobile Safari/537.36'));
        $this->assertSame('tablet', slowsunday_stats_device('Mozilla/5.0 (Linux; Android 14; SM-X710) AppleWebKit/537.36 Chrome/131.0 Safari/537.36'));
        $this->assertSame('tablet', slowsunday_stats_device('Mozilla/5.0 (iPad; CPU OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148'));
        $this->assertSame('computer', slowsunday_stats_device('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131.0 Safari/537.36'));
        $this->assertSame('computer', slowsunday_stats_device('Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) AppleWebKit/605.1.15 Version/18.0 Safari/605.1.15'));
    }

    public function test_only_the_sites_own_addresses_are_kept_as_pages(): void
    {
        $this->assertSame('/', slowsunday_stats_page('/'));
        $this->assertSame('/farmus-maximus/', slowsunday_stats_page('/Farmus-Maximus/index.html'));
        $this->assertSame('/support.html', slowsunday_stats_page('/support.html'));
        $this->assertNull(slowsunday_stats_page('/a/../b'));
        $this->assertNull(slowsunday_stats_page('https://example.com/'));
        $this->assertNull(slowsunday_stats_page('/' . str_repeat('a', 80)));
        $this->assertNull(slowsunday_stats_page('/<script>'));
        $this->assertNull(slowsunday_stats_page(5));
    }

    public function test_the_country_comes_from_the_time_zone(): void
    {
        $this->assertSame('CA', slowsunday_stats_country('America/Toronto'));
        $this->assertSame('IN', slowsunday_stats_country('Asia/Calcutta'));
        $this->assertSame('IN', slowsunday_stats_country('Asia/Kolkata'));
        $this->assertNull(slowsunday_stats_country('UTC'));
        $this->assertNull(slowsunday_stats_country('Mars/Olympus'));
        $this->assertNull(slowsunday_stats_country(null));
    }

    public function test_a_visitor_keeps_one_code_for_the_day(): void
    {
        $a = slowsunday_stats_visitor($this->pdo, '203.0.113.5', self::PHONE);
        $this->assertSame($a, slowsunday_stats_visitor($this->pdo, '203.0.113.5', self::PHONE));
        $this->assertNotSame($a, slowsunday_stats_visitor($this->pdo, '203.0.113.6', self::PHONE));
        $this->assertNotSame($a, slowsunday_stats_visitor($this->pdo, '203.0.113.5', 'Another browser'));
        $this->assertStringNotContainsString('203.0.113.5', $a);
    }

    public function test_a_new_day_brings_a_new_salt_and_deletes_the_old_one(): void
    {
        $this->pdo->exec('DELETE FROM slowsunday_visitor_salts');
        $this->pdo->prepare('INSERT INTO slowsunday_visitor_salts (day, salt) VALUES (?, ?)')->execute([date('Y-m-d', strtotime('-1 day')), str_repeat('ab', 32)]);

        $code = slowsunday_stats_visitor($this->pdo, '203.0.113.5', self::PHONE);

        $this->assertSame(0, $this->countRows('SELECT COUNT(*) FROM slowsunday_visitor_salts WHERE day < ?', [date('Y-m-d')]));
        $this->assertSame(1, $this->countRows('SELECT COUNT(*) FROM slowsunday_visitor_salts'));
        $this->assertNotSame(hash_hmac('sha256', '203.0.113.5|' . self::PHONE, str_repeat('ab', 32)), $code);
    }

    public function test_only_the_first_page_of_the_day_is_a_landing_with_a_source_and_country(): void
    {
        $visitor = str_repeat('a', 64);
        slowsunday_record_visit($this->pdo, $visitor, '/', 'youtube', 'phone', 'CA');
        slowsunday_record_visit($this->pdo, $visitor, '/farmus-maximus/', 'internal', 'phone', 'CA');

        $rows = $this->pdo->query("SELECT page, source, country, landing, environment FROM slowsunday_visits WHERE visitor = '$visitor' ORDER BY id")->fetchAll();
        $this->assertSame(['/', 'youtube', 'CA', 1, 'sandbox'], array_values($rows[0]));
        $this->assertSame(['/farmus-maximus/', 'internal', null, 0, 'sandbox'], array_values($rows[1]));

        $other = str_repeat('b', 64);
        slowsunday_record_visit($this->pdo, $other, '/fishus-maximus/', 'internal', 'computer', null);
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM slowsunday_visits WHERE visitor = ? AND source = 'direct' AND landing = 1", [$other]));
    }

    public function test_a_visit_in_production_does_not_make_a_sandbox_visit_a_return(): void
    {
        $visitor = str_repeat('c', 64);
        $this->pdo->prepare("INSERT INTO slowsunday_visits (environment, visitor, page, source, device, landing) VALUES ('production', ?, '/', 'direct', 'phone', 1)")->execute([$visitor]);

        slowsunday_record_visit($this->pdo, $visitor, '/', 'tiktok', 'phone', null);

        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM slowsunday_visits WHERE environment = 'sandbox' AND visitor = ? AND landing = 1", [$visitor]));
    }

    public function test_a_download_takes_the_source_of_that_days_landing(): void
    {
        $visitor = str_repeat('d', 64);
        slowsunday_record_visit($this->pdo, $visitor, '/', 'tiktok', 'phone', 'GB');
        slowsunday_record_visit($this->pdo, $visitor, '/farmus-maximus/', 'internal', 'phone', 'GB');
        slowsunday_record_download($this->pdo, 'farmus', 'windows', $visitor);

        $row = $this->pdo->query("SELECT game, os, source, device, country, environment FROM slowsunday_downloads WHERE visitor = '$visitor'")->fetch();
        $this->assertSame(['farmus', 'windows', 'tiktok', 'phone', 'GB', 'sandbox'], array_values($row));
    }

    public function test_a_download_without_a_page_view_is_not_counted(): void
    {
        $stranger = str_repeat('e', 64);
        slowsunday_record_download($this->pdo, 'pixeltwin', 'mac', $stranger);

        $this->assertSame(0, $this->countRows('SELECT COUNT(*) FROM slowsunday_downloads WHERE visitor = ?', [$stranger]));
    }

    public function test_a_download_from_an_itch_page_counts_without_a_page_view(): void
    {
        $player = str_repeat('f', 64);
        slowsunday_record_download($this->pdo, 'legionus', 'windows', $player, 'https://slow-sunday-games.itch.io/legionus-maximus', 'computer');

        $row = $this->pdo->query("SELECT game, source, device, country FROM slowsunday_downloads WHERE visitor = '$player'")->fetch();
        $this->assertSame(['legionus', 'itch', 'computer', null], array_values($row));
    }

    public function test_a_copy_counts_as_one_player_and_its_last_start_moves(): void
    {
        $hash = hash('sha256', $this->install());
        slowsunday_record_player($this->pdo, 'farmus', $hash);
        $this->pdo->prepare("UPDATE slowsunday_players SET first_seen = '2026-01-01 00:00:00', last_seen = '2026-01-02 00:00:00' WHERE install_hash = ?")->execute([$hash]);

        slowsunday_record_player($this->pdo, 'farmus', $hash);
        slowsunday_record_player($this->pdo, 'fishus', $hash);

        $this->assertSame(2, $this->countRows('SELECT COUNT(*) FROM slowsunday_players WHERE install_hash = ?', [$hash]));
        $row = $this->pdo->query("SELECT first_seen, last_seen >= CURDATE() AS today FROM slowsunday_players WHERE game = 'farmus' AND install_hash = '$hash'")->fetch();
        $this->assertSame('2026-01-01 00:00:00', $row['first_seen']);
        $this->assertSame(1, (int) $row['today']);
    }

    public function test_bots_and_excluded_addresses_are_not_counted(): void
    {
        $saved = $_ENV['EXCLUDED_TRACKING_IPS'] ?? null;
        $_ENV['EXCLUDED_TRACKING_IPS'] = '198.51.100.7';
        try {
            $this->assertTrue(slowsunday_stats_trackable('203.0.113.5', self::PHONE));
            $this->assertFalse(slowsunday_stats_trackable('198.51.100.7', self::PHONE));
            $this->assertFalse(slowsunday_stats_trackable('203.0.113.5', 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'));
            $this->assertFalse(slowsunday_stats_trackable('203.0.113.5', ''));
        } finally {
            if ($saved === null) {
                unset($_ENV['EXCLUDED_TRACKING_IPS']);
            } else {
                $_ENV['EXCLUDED_TRACKING_IPS'] = $saved;
            }
        }
    }
}
