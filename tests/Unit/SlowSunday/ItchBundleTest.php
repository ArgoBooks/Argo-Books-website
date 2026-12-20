<?php
declare(strict_types=1);

namespace Tests\Unit\SlowSunday;

require_once PROJECT_ROOT . '/slowsunday/lib/itch_bundle.php';

final class ItchBundleTest extends StoreTestCase
{
    private const EMAIL = 'fan@example.com';
    private const KEY = 'YWKse5jeAeuZ8w3a5qO2b2PId1sChw2B9b637w6z';

    /** @var array<int, int> itch game ids asked about, in order */
    private array $asked = [];
    private mixed $savedItchKey;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedItchKey = $_ENV['ITCH_API_KEY'] ?? null;
    }

    protected function tearDown(): void
    {
        if ($this->savedItchKey === null) {
            unset($_ENV['ITCH_API_KEY']);
        } else {
            $_ENV['ITCH_API_KEY'] = $this->savedItchKey;
        }
        parent::tearDown();
    }

    /** An itch.io that knows KEY as a key for one game, or is down when $game is null and $down is set. */
    private function itch(?string $game, bool $down = false): callable
    {
        return function (int $itchId, string $key) use ($game, $down): ?bool {
            $this->asked[] = $itchId;
            if ($down) {
                return null;
            }
            return $game !== null && $key === self::KEY && $itchId === SLOWSUNDAY_ITCH_GAMES[$game]['itch_id'];
        };
    }

    private function link(string $slug, string $user = 'slow-sunday-games'): string
    {
        return "https://$user.itch.io/$slug/download/" . self::KEY;
    }

    public function test_a_bundle_link_gives_a_copy_that_unlocks_through_restore(): void
    {
        $redeem = slowsunday_redeem_itch_key($this->pdo, $this->link('fishus-maximus'), 'Fan@Example.com', $this->itch('fishus'));

        $this->assertSame(['result' => 'given', 'game' => 'fishus', 'emailed' => true], $redeem);
        $this->assertSame([SLOWSUNDAY_ITCH_GAMES['fishus']['itch_id']], $this->asked);
        $this->assertSame('itch bundle: YWKse5je', slowsunday_purchases_for_email($this->pdo, self::EMAIL)[0]['note']);
        $this->assertCount(1, $this->mails);
        $this->assertStringContainsString('Restore purchase', $this->mails[0]['text']);

        $code = slowsunday_issue_restore_code($this->pdo, self::EMAIL);
        $this->assertSame('owned', slowsunday_restore($this->pdo, self::EMAIL, $code, slowsunday_game('fishus'), $this->install()));
    }

    public function test_a_bare_key_finds_its_game(): void
    {
        $redeem = slowsunday_redeem_itch_key($this->pdo, '  ' . self::KEY . ' ', self::EMAIL, $this->itch('legionus'));

        $this->assertSame('given', $redeem['result']);
        $this->assertSame('legionus', $redeem['game']);
    }

    public function test_a_key_unlocks_only_once(): void
    {
        slowsunday_redeem_itch_key($this->pdo, $this->link('farmus-maximus'), self::EMAIL, $this->itch('farmus'));

        $again = slowsunday_redeem_itch_key($this->pdo, self::KEY, 'friend@example.com', $this->itch('farmus'));
        $this->assertSame('redeemed', $again['result']);
        $this->assertSame([], slowsunday_purchases_for_email($this->pdo, 'friend@example.com'));

        $this->assertSame('owned', slowsunday_redeem_itch_key($this->pdo, self::KEY, self::EMAIL, $this->itch('farmus'))['result']);
        $this->assertCount(1, slowsunday_purchases_for_email($this->pdo, self::EMAIL));
    }

    public function test_an_owner_keeps_the_key_unused(): void
    {
        slowsunday_record_paid_session($this->pdo, $this->payAtStripe('mosaicus', $this->install(), self::EMAIL));
        $this->mails = [];

        $this->assertSame('owned', slowsunday_redeem_itch_key($this->pdo, self::KEY, self::EMAIL, $this->itch('mosaicus'))['result']);
        $this->assertCount(0, $this->mails);
        $this->assertSame('given', slowsunday_redeem_itch_key($this->pdo, self::KEY, 'friend@example.com', $this->itch('mosaicus'))['result']);
    }

    public function test_bad_keys_and_other_games_are_refused(): void
    {
        $this->assertSame('bad_key', slowsunday_redeem_itch_key($this->pdo, 'hello', self::EMAIL, $this->itch('farmus'))['result']);
        $this->assertSame('bad_key', slowsunday_redeem_itch_key($this->pdo, $this->link('farmus-maximus'), self::EMAIL, $this->itch(null))['result']);
        $this->assertCount(4, $this->asked);
        $this->assertSame('wrong_game', slowsunday_redeem_itch_key($this->pdo, $this->link('farmus-maximus', 'someone-else'), self::EMAIL, $this->itch('farmus'))['result']);
        $this->assertSame('wrong_game', slowsunday_redeem_itch_key($this->pdo, $this->link('other-game'), self::EMAIL, $this->itch('farmus'))['result']);
        $this->assertSame('bad_email', slowsunday_redeem_itch_key($this->pdo, self::KEY, 'not an email', $this->itch('farmus'))['result']);
        $this->assertSame([], slowsunday_purchases_for_email($this->pdo, self::EMAIL));
    }

    public function test_itch_down_or_not_set_up_gives_nothing(): void
    {
        $this->assertSame('unavailable', slowsunday_redeem_itch_key($this->pdo, self::KEY, self::EMAIL, $this->itch(null, true))['result']);

        $_ENV['ITCH_API_KEY'] = '';
        $this->assertSame('unconfigured', slowsunday_redeem_itch_key($this->pdo, self::KEY, self::EMAIL)['result']);
        $this->assertSame([], slowsunday_purchases_for_email($this->pdo, self::EMAIL));
    }
}
