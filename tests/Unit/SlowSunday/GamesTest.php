<?php
declare(strict_types=1);

namespace Tests\Unit\SlowSunday;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/slowsunday/lib/store.php';

final class GamesTest extends TestCase
{
    private mixed $savedSite;
    private array $scratch = [];

    protected function setUp(): void
    {
        $this->savedSite = $_ENV['SLOWSUNDAY_SITE_URL'] ?? null;
        unset($_ENV['SLOWSUNDAY_SITE_URL']);
    }

    protected function tearDown(): void
    {
        foreach ($this->scratch as $dir) {
            array_map('unlink', glob($dir . '/*') ?: []);
            rmdir($dir);
        }
        if ($this->savedSite === null) {
            unset($_ENV['SLOWSUNDAY_SITE_URL']);
        } else {
            $_ENV['SLOWSUNDAY_SITE_URL'] = $this->savedSite;
        }
    }

    public function test_the_four_games_and_their_cad_prices(): void
    {
        $this->assertSame(['farmus', 'fishus', 'mosaicus', 'legionus'], array_keys(SLOWSUNDAY_GAMES));
        $this->assertSame('CA$4.99', slowsunday_price_label(slowsunday_game('farmus')));
        $this->assertSame('CA$9.99', slowsunday_price_label(slowsunday_game('fishus')));
        $this->assertSame('CA$4.99', slowsunday_price_label(slowsunday_game('mosaicus')));
        $this->assertSame('CA$12.99', slowsunday_price_label(slowsunday_game('legionus')));
    }

    public function test_downloads_and_page_follow_the_game_name(): void
    {
        $game = slowsunday_game('mosaicus');
        $this->assertSame('Mosaicus Maximus', $game['name']);
        $this->assertSame('https://slowsundaygames.com/download/mosaicus/windows', $game['windows_url']);
        $this->assertSame('https://slowsundaygames.com/download/mosaicus/mac', $game['mac_url']);
        $this->assertSame('https://slowsundaygames.com/download/mosaicus/linux', $game['linux_url']);
        $this->assertSame('https://slowsundaygames.com/mosaicus-maximus/', $game['page_url']);

        $farmus = slowsunday_game('farmus');
        $this->assertSame('https://slowsundaygames.com/download/farmus/windows', $farmus['windows_url']);
        $this->assertSame('https://slowsundaygames.com/farmus-maximus/', $farmus['page_url']);
    }

    public function test_a_download_leads_to_the_newest_version_for_that_computer(): void
    {
        $dir = $this->versionFile('farmus', [
            'game' => 'farmus',
            'version' => '1.0.1',
            'files' => [
                'windows' => ['url' => 'https://slowsundaygames.com/downloads/farmus/1.0.1/Farmus-Maximus-1.0.1-Windows.zip'],
                'macos' => ['url' => 'https://slowsundaygames.com/downloads/farmus/1.0.1/Farmus-Maximus-1.0.1-Mac.zip'],
                'linux' => ['url' => 'https://slowsundaygames.com/downloads/farmus/1.0.1/Farmus-Maximus-1.0.1-Linux.tar.gz'],
            ],
        ]);
        $this->assertSame('https://slowsundaygames.com/downloads/farmus/1.0.1/Farmus-Maximus-1.0.1-Windows.zip', slowsunday_download_url('farmus', 'windows', $dir));
        $this->assertSame('https://slowsundaygames.com/downloads/farmus/1.0.1/Farmus-Maximus-1.0.1-Mac.zip', slowsunday_download_url('farmus', 'mac', $dir));
        $this->assertSame('https://slowsundaygames.com/downloads/farmus/1.0.1/Farmus-Maximus-1.0.1-Linux.tar.gz', slowsunday_download_url('farmus', 'linux', $dir));
        $this->assertNull(slowsunday_download_url('farmus', 'macos', $dir));
        $this->assertNull(slowsunday_download_url('farmus', null, $dir));
        $this->assertNull(slowsunday_download_url('fishus', 'windows', $dir));
    }

    public function test_a_windows_download_gives_the_setup_when_the_version_has_one(): void
    {
        $dir = $this->versionFile('farmus', [
            'game' => 'farmus',
            'version' => '1.0.1',
            'files' => [
                'windows' => ['url' => 'https://slowsundaygames.com/downloads/farmus/1.0.1/Farmus-Maximus-1.0.1-Windows.zip'],
                'macos' => ['url' => 'https://slowsundaygames.com/downloads/farmus/1.0.1/Farmus-Maximus-1.0.1-Mac.zip'],
            ],
            'installers' => [
                'windows' => ['url' => 'https://slowsundaygames.com/downloads/farmus/1.0.1/Farmus-Maximus-1.0.1-Setup.exe'],
            ],
        ]);
        $this->assertSame('https://slowsundaygames.com/downloads/farmus/1.0.1/Farmus-Maximus-1.0.1-Setup.exe', slowsunday_download_url('farmus', 'windows', $dir));
        $this->assertSame('https://slowsundaygames.com/downloads/farmus/1.0.1/Farmus-Maximus-1.0.1-Mac.zip', slowsunday_download_url('farmus', 'mac', $dir));

        $elsewhere = $this->versionFile('farmus', [
            'game' => 'farmus',
            'files' => ['windows' => ['url' => 'https://slowsundaygames.com/downloads/farmus/1.0.1/Farmus-Maximus-1.0.1-Windows.zip']],
            'installers' => ['windows' => ['url' => 'https://example.com/downloads/farmus/1.0.1/Setup.exe']],
        ]);
        $this->assertNull(slowsunday_download_url('farmus', 'windows', $elsewhere));
    }

    public function test_pixel_twin_is_a_free_download_the_store_never_sells(): void
    {
        $dir = $this->versionFile('pixeltwin', [
            'game' => 'pixeltwin',
            'version' => '1.0.0',
            'files' => [
                'windows' => ['url' => 'https://slowsundaygames.com/downloads/pixeltwin/1.0.0/Pixel-Twin-1.0.0-Windows.zip'],
                'macos' => ['url' => 'https://slowsundaygames.com/downloads/pixeltwin/1.0.0/Pixel-Twin-1.0.0-Mac.zip'],
            ],
        ]);
        $this->assertTrue(slowsunday_downloadable('pixeltwin'));
        $this->assertNull(slowsunday_game('pixeltwin'));
        $this->assertSame('https://slowsundaygames.com/downloads/pixeltwin/1.0.0/Pixel-Twin-1.0.0-Windows.zip', slowsunday_download_url('pixeltwin', 'windows', $dir));
        $this->assertSame('https://slowsundaygames.com/downloads/pixeltwin/1.0.0/Pixel-Twin-1.0.0-Mac.zip', slowsunday_download_url('pixeltwin', 'mac', $dir));
        $this->assertNull(slowsunday_download_url('pixeltwin', 'linux', $dir));
        $this->assertFalse(slowsunday_downloadable('pixel-twin'));
        $this->assertFalse(slowsunday_downloadable(null));
    }

    public function test_a_download_is_refused_from_a_wrong_or_missing_version_file(): void
    {
        $file = fn (string $url): array => ['game' => 'farmus', 'files' => ['windows' => ['url' => $url]]];
        $this->assertNull(slowsunday_download_url('farmus', 'windows', $this->versionFile('farmus', $file('https://example.com/downloads/farmus/1.0.1/x.zip'))));
        $this->assertNull(slowsunday_download_url('farmus', 'windows', $this->versionFile('farmus', $file('https://slowsundaygames.com/downloads/fishus/1.0.1/x.zip'))));
        $this->assertNull(slowsunday_download_url('farmus', 'windows', $this->versionFile('farmus', $file('https://slowsundaygames.com/downloads/farmus/1.0.1/../../x.zip'))));
        $this->assertNull(slowsunday_download_url('farmus', 'windows', $this->versionFile('farmus', ['game' => 'fishus'] + $file('https://slowsundaygames.com/downloads/farmus/1.0.1/x.zip'))));
        $this->assertNull(slowsunday_download_url('farmus', 'windows', $this->versionFile('farmus', ['game' => 'farmus', 'files' => []])));
        $this->assertNull(slowsunday_download_url('farmus', 'windows', sys_get_temp_dir() . '/no-such-folder-' . bin2hex(random_bytes(4))));
    }

    /** A scratch folder holding <game>.json, removed after the test. */
    private function versionFile(string $game, array $content): string
    {
        $dir = sys_get_temp_dir() . '/slowsunday-updates-' . bin2hex(random_bytes(6));
        mkdir($dir);
        file_put_contents($dir . '/' . $game . '.json', json_encode($content));
        $this->scratch[] = $dir;
        return $dir;
    }

    public function test_site_url_can_be_changed(): void
    {
        $_ENV['SLOWSUNDAY_SITE_URL'] = 'http://localhost/ssg/';
        $this->assertSame('http://localhost/ssg/legionus-maximus/', slowsunday_game('legionus')['page_url']);
    }

    public function test_unknown_games_are_refused(): void
    {
        $this->assertNull(slowsunday_game('pixeltwin'));
        $this->assertNull(slowsunday_game('Farmus'));
        $this->assertNull(slowsunday_game(null));
        $this->assertNull(slowsunday_game(['farmus']));
    }

    public function test_amounts_use_each_currency_decimals(): void
    {
        $this->assertSame('4.99 CAD', slowsunday_format_amount(499, 'cad'));
        $this->assertSame('560 JPY', slowsunday_format_amount(560, 'jpy'));
        $this->assertSame('1.250 KWD', slowsunday_format_amount(1250, 'kwd'));
    }

    public function test_checkout_charges_the_table_price_in_cad(): void
    {
        $params = slowsunday_checkout_params(slowsunday_game('legionus'));
        $this->assertSame('payment', $params['mode']);
        $this->assertCount(1, $params['line_items']);
        $this->assertSame('cad', $params['line_items'][0]['price_data']['currency']);
        $this->assertSame(1299, $params['line_items'][0]['price_data']['unit_amount']);
        $this->assertSame('Legionus Maximus', $params['line_items'][0]['price_data']['product_data']['name']);
        $this->assertSame('txcd_10201000', $params['line_items'][0]['price_data']['product_data']['tax_code']);
        $this->assertTrue($params['managed_payments']['enabled']);
        $this->assertArrayNotHasKey('adaptive_pricing', $params);
        $this->assertSame('legionus', $params['metadata']['game']);
        $this->assertSame(current_environment(), $params['metadata']['environment']);
        $this->assertSame('https://slowsundaygames.com/thanks/?game=legionus', $params['success_url']);
        $this->assertSame('https://slowsundaygames.com/legionus-maximus/', $params['cancel_url']);
    }
}
