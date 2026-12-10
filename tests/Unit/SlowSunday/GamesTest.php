<?php
declare(strict_types=1);

namespace Tests\Unit\SlowSunday;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/slowsunday/lib/store.php';

final class GamesTest extends TestCase
{
    private mixed $savedSite;

    protected function setUp(): void
    {
        $this->savedSite = $_ENV['SLOWSUNDAY_SITE_URL'] ?? null;
        unset($_ENV['SLOWSUNDAY_SITE_URL']);
    }

    protected function tearDown(): void
    {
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
        $this->assertSame('https://github.com/Evan260/Mosaicus-Maximus/releases/latest/download/Mosaicus-Maximus-Windows.zip', $game['windows_url']);
        $this->assertSame('https://github.com/Evan260/Mosaicus-Maximus/releases/latest/download/Mosaicus-Maximus-Mac.zip', $game['mac_url']);
        $this->assertSame('https://github.com/Evan260/Mosaicus-Maximus/releases/latest/download/Mosaicus-Maximus-Linux.zip', $game['linux_url']);
        $this->assertSame('https://slowsundaygames.com/mosaicus-maximus/', $game['page_url']);

        $farmus = slowsunday_game('farmus');
        $this->assertSame('https://github.com/Evan260/farmus-maximus/releases/latest/download/Farmus-Maximus-Windows.zip', $farmus['windows_url']);
        $this->assertSame('https://slowsundaygames.com/farmus-maximus/', $farmus['page_url']);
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
