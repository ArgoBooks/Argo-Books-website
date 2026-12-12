<?php
declare(strict_types=1);

namespace Tests\Unit\PixelTwin;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/pixeltwin/lib/config.php';
require_once PROJECT_ROOT . '/pixeltwin/lib/http.php';
require_once PROJECT_ROOT . '/pixeltwin/lib/session.php';

final class SessionTest extends TestCase
{
    private const STEAM_ID = '76561198000000042';
    private const KEYS = ['APP_ENV', 'PIXELTWIN_SESSION_SECRET', 'PIXELTWIN_DEV_BYPASS', 'PIXELTWIN_STEAM_WEB_API_KEY', 'PIXELTWIN_STEAM_APP_ID', 'PIXELTWIN_SANDBOX_STEAM_IDS'];

    private array $savedEnv = [];
    private mixed $savedAddr;

    protected function setUp(): void
    {
        foreach (self::KEYS as $k) {
            $this->savedEnv[$k] = $_ENV[$k] ?? null;
        }
        $this->savedAddr = $_SERVER['REMOTE_ADDR'] ?? null;
        $_ENV['PIXELTWIN_SESSION_SECRET'] = str_repeat('s3cret-', 6);
        $_ENV['PIXELTWIN_STEAM_WEB_API_KEY'] = 'test-key';
        $_ENV['PIXELTWIN_STEAM_APP_ID'] = '480';
        $_ENV['APP_ENV'] = 'sandbox';
        $_ENV['PIXELTWIN_SANDBOX_STEAM_IDS'] = self::STEAM_ID;
        unset($_ENV['PIXELTWIN_DEV_BYPASS']);
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    }

    protected function tearDown(): void
    {
        pixeltwin_http_fake(null);
        foreach ($this->savedEnv as $k => $v) {
            if ($v === null) {
                unset($_ENV[$k]);
            } else {
                $_ENV[$k] = $v;
            }
        }
        if ($this->savedAddr === null) {
            unset($_SERVER['REMOTE_ADDR']);
        } else {
            $_SERVER['REMOTE_ADDR'] = $this->savedAddr;
        }
    }

    private function fakeSteam(array $payload, int $status = 200): void
    {
        pixeltwin_http_fake(static fn($m, $u, $h, $b) => ['status' => $status, 'body' => json_encode($payload)]);
    }

    public function test_session_round_trip(): void
    {
        $token = pixeltwin_issue_session(self::STEAM_ID);
        $this->assertSame(self::STEAM_ID, pixeltwin_session_player($token));
    }

    public function test_tampered_session_rejected(): void
    {
        [$id, $exp, $mac] = explode('.', pixeltwin_issue_session(self::STEAM_ID));
        $this->assertNull(pixeltwin_session_player("76561198000000043.$exp.$mac"));
        $this->assertNull(pixeltwin_session_player("$id." . ($exp + 999) . ".$mac"));
        $this->assertNull(pixeltwin_session_player("$id.$exp." . strrev($mac)));
        $this->assertNull(pixeltwin_session_player('garbage'));
    }

    public function test_expired_session_rejected(): void
    {
        $exp = time() - 10;
        $mac = hash_hmac('sha256', self::STEAM_ID . '.' . $exp, pixeltwin_config()['session_secret']);
        $this->assertNull(pixeltwin_session_player(self::STEAM_ID . ".$exp.$mac"));
    }

    public function test_dev_session_refused_in_production(): void
    {
        $token = pixeltwin_issue_session('76561190000000001');
        $this->assertSame('76561190000000001', pixeltwin_session_player($token));
        $_ENV['APP_ENV'] = 'production';
        $this->assertNull(pixeltwin_session_player($token));
        $this->expectException(\RuntimeException::class);
        pixeltwin_issue_session('76561190000000001');
    }

    public function test_empty_or_short_secret_refuses(): void
    {
        $_ENV['PIXELTWIN_SESSION_SECRET'] = 'short';
        $this->assertNull(pixeltwin_session_player('76561198000000042.9999999999.abc'));
        $this->expectException(\RuntimeException::class);
        pixeltwin_issue_session(self::STEAM_ID);
    }

    public function test_verify_ticket_reads_steamid_from_fake_steam(): void
    {
        $seen = null;
        pixeltwin_http_fake(function ($m, $u) use (&$seen) {
            $seen = [$m, $u];
            return ['status' => 200, 'body' => json_encode(['response' => ['params' => [
                'result' => 'OK', 'steamid' => self::STEAM_ID, 'ownersteamid' => self::STEAM_ID,
                'vacbanned' => false, 'publisherbanned' => false,
            ]]])];
        });
        $this->assertSame(self::STEAM_ID, pixeltwin_verify_ticket('0A1b2C'));
        $this->assertSame('GET', $seen[0]);
        $this->assertStringContainsString('ISteamUserAuth/AuthenticateUserTicket/v1/', $seen[1]);
        $this->assertStringContainsString('ticket=0A1b2C', $seen[1]);
        $this->assertStringContainsString('identity=pixeltwin', $seen[1]);
    }

    public function test_verify_ticket_rejects_publisher_banned(): void
    {
        $this->fakeSteam(['response' => ['params' => [
            'result' => 'OK', 'steamid' => self::STEAM_ID, 'publisherbanned' => true,
        ]]]);
        $this->assertNull(pixeltwin_verify_ticket('0A1b2C'));
    }

    public function test_verify_ticket_rejects_failures_and_non_hex(): void
    {
        $this->fakeSteam(['response' => ['error' => ['errorcode' => 101]]]);
        $this->assertNull(pixeltwin_verify_ticket('0A1b2C'));
        $this->fakeSteam(['response' => ['params' => ['result' => 'Fail', 'steamid' => self::STEAM_ID, 'publisherbanned' => false]]]);
        $this->assertNull(pixeltwin_verify_ticket('0A1b2C'));
        $this->fakeSteam([], 500);
        $this->assertNull(pixeltwin_verify_ticket('0A1b2C'));
        $called = false;
        pixeltwin_http_fake(function () use (&$called) { $called = true; return ['status' => 200, 'body' => '{}']; });
        $this->assertNull(pixeltwin_verify_ticket('zz&x=1'));
        $this->assertFalse($called);
    }

    public function test_dev_bypass_refused_in_production_and_remote(): void
    {
        $_ENV['PIXELTWIN_DEV_BYPASS'] = '1';
        $this->assertTrue(pixeltwin_dev_bypass_allowed());
        $this->assertSame('76561190000000001', pixeltwin_verify_ticket('dev'));

        $_SERVER['REMOTE_ADDR'] = '::1';
        $this->assertTrue(pixeltwin_dev_bypass_allowed());

        $_ENV['APP_ENV'] = 'production';
        $this->assertFalse(pixeltwin_dev_bypass_allowed());
        $_ENV['APP_ENV'] = 'sandbox';

        $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
        $this->assertFalse(pixeltwin_dev_bypass_allowed());
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';

        $_ENV['PIXELTWIN_DEV_BYPASS'] = 'true';
        $this->assertFalse(pixeltwin_dev_bypass_allowed());
        unset($_ENV['PIXELTWIN_DEV_BYPASS']);
        $this->assertFalse(pixeltwin_dev_bypass_allowed());

        $this->fakeSteam(['response' => ['error' => ['errorcode' => 101]]]);
        $this->assertNull(pixeltwin_verify_ticket('dev'));
    }

    private function steamVouchesFor(string $steamId): void
    {
        $this->fakeSteam(['response' => ['params' => ['result' => 'OK', 'steamid' => $steamId, 'publisherbanned' => false]]]);
    }

    public function test_sandbox_accepts_only_listed_steam_ids(): void
    {
        $stranger = '76561198000000077';
        $this->steamVouchesFor($stranger);
        $this->assertNull(pixeltwin_verify_ticket('0A1b2C'));

        $_ENV['PIXELTWIN_SANDBOX_STEAM_IDS'] = ' 76561198000000099 , ' . $stranger . ' ';
        $this->assertSame($stranger, pixeltwin_verify_ticket('0A1b2C'));
        $token = pixeltwin_issue_session($stranger);

        unset($_ENV['PIXELTWIN_SANDBOX_STEAM_IDS']);
        $this->assertNull(pixeltwin_verify_ticket('0A1b2C'));
        $this->assertNull(pixeltwin_session_player($token));

        $_ENV['APP_ENV'] = 'production';
        $this->assertSame($stranger, pixeltwin_verify_ticket('0A1b2C'));
        $this->assertSame($stranger, pixeltwin_session_player($token));

        $_ENV['APP_ENV'] = 'sandbox';
        $this->expectException(\RuntimeException::class);
        pixeltwin_issue_session($stranger);
    }

    public function test_dev_id_needs_no_listing_in_sandbox(): void
    {
        unset($_ENV['PIXELTWIN_SANDBOX_STEAM_IDS']);
        $_ENV['PIXELTWIN_DEV_BYPASS'] = '1';
        $this->assertSame('76561190000000001', pixeltwin_verify_ticket('dev'));
        $token = pixeltwin_issue_session('76561190000000001');
        $this->assertSame('76561190000000001', pixeltwin_session_player($token));
    }

    public function test_a_web_key_signs_in_as_its_hash(): void
    {
        $_ENV['APP_ENV'] = 'production';
        $key = str_repeat('ab', 32);
        $player = pixeltwin_web_player($key);
        $this->assertSame(hash('sha256', $key), $player);
        $this->assertSame($player, pixeltwin_session_player(pixeltwin_issue_session($player)));
    }

    public function test_malformed_web_keys_are_refused(): void
    {
        $_ENV['APP_ENV'] = 'production';
        $this->assertNull(pixeltwin_web_player(str_repeat('a', 63)));
        $this->assertNull(pixeltwin_web_player(str_repeat('a', 65)));
        $this->assertNull(pixeltwin_web_player(str_repeat('AB', 32)));
        $this->assertNull(pixeltwin_web_player('not a key'));
    }

    public function test_sandbox_takes_web_players_only_where_the_dev_bypass_is_allowed(): void
    {
        $key = str_repeat('cd', 32);
        $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
        $this->assertNull(pixeltwin_web_player($key));
        $_ENV['PIXELTWIN_DEV_BYPASS'] = '1';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $this->assertSame(hash('sha256', $key), pixeltwin_web_player($key));
    }

    public function test_a_forged_session_for_a_web_player_is_refused(): void
    {
        $_ENV['APP_ENV'] = 'production';
        $player = hash('sha256', 'x');
        $exp = time() + 600;
        $mac = hash_hmac('sha256', "$player.$exp", str_repeat('other-secret-', 4));
        $this->assertNull(pixeltwin_session_player("$player.$exp.$mac"));
    }
}
