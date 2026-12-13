<?php
declare(strict_types=1);

namespace Tests\Unit\PixelTwin;

use Tests\Helpers\DatabaseTestCase;

require_once PROJECT_ROOT . '/pixeltwin/lib/recovery.php';
require_once PROJECT_ROOT . '/pixeltwin/lib/cron.php';

final class RecoveryTest extends DatabaseTestCase
{
    private const STEAM_ID = '76561198000000042';
    private const EMAIL = 'me@example.com';

    private mixed $savedAppEnv;
    private string $player;
    private string $newPlayer;
    private array $orderIds = [];
    /** @var array<int, array{to:string, subject:string, html:string, text:string}> */
    private array $mails = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedAppEnv = $_ENV['APP_ENV'] ?? null;
        $_ENV['APP_ENV'] = 'sandbox';
        $this->player = hash('sha256', 'old-computer');
        $this->newPlayer = hash('sha256', 'new-computer');
        slowsunday_mail_fake(function (string $to, string $subject, string $html, string $text): bool {
            $this->mails[] = compact('to', 'subject', 'html', 'text');
            return true;
        });
    }

    protected function tearDown(): void
    {
        slowsunday_mail_fake(null);
        foreach ($this->orderIds as $id) {
            pixeltwin_delete_dir(pixeltwin_order_dir($id));
            if (is_file(pixeltwin_kept_path($id))) {
                unlink(pixeltwin_kept_path($id));
            }
        }
        if ($this->savedAppEnv === null) {
            unset($_ENV['APP_ENV']);
        } else {
            $_ENV['APP_ENV'] = $this->savedAppEnv;
        }
        parent::tearDown();
    }

    private function makeOrder(string $player, string $status, ?string $email = self::EMAIL, bool $withFiles = false, string $environment = 'sandbox'): int
    {
        $this->pdo->prepare(
            "INSERT INTO pixeltwin_orders (environment, steam_id, status, species, short_name, description, email, last_used_at)
             VALUES (?, ?, ?, 'dog', 'brown dog', 'A brown dog.', ?, '2020-01-01 00:00:00')"
        )->execute([$environment, $player, $status, $email]);
        $id = (int) $this->pdo->lastInsertId();
        $this->orderIds[] = $id;
        if ($withFiles) {
            pixeltwin_write_file(pixeltwin_order_dir($id) . '/east.png', "east-$id");
            foreach (pixeltwin_clip_plan('dog', 'brown dog') as $clip) {
                foreach ([0, 1] as $i) {
                    pixeltwin_write_file(pixeltwin_order_dir($id) . '/' . $clip['kind'] . '/frame_0' . $i . '.png', $clip['kind'] . "-$id-$i");
                }
            }
        }
        return $id;
    }

    private function row(int $id): array
    {
        return pixeltwin_order_row($this->pdo, $id);
    }

    private function deliveredPet(string $email = self::EMAIL): int
    {
        $id = $this->makeOrder($this->player, 'delivered', $email);
        pixeltwin_write_file(pixeltwin_kept_path($id), json_encode(['species' => 'dog', 'character' => "east-$id", 'clips' => ['idle' => ["idle-$id"]]]));
        return $id;
    }

    private function triesOf(string $scope): int
    {
        $stmt = $this->pdo->prepare("SELECT tries FROM slowsunday_restore_codes WHERE environment = 'sandbox' AND email = ? AND scope = ? ORDER BY id DESC LIMIT 1");
        $stmt->execute([self::EMAIL, $scope]);
        return (int) $stmt->fetchColumn();
    }

    public function test_delivering_a_website_pet_keeps_its_pixel_art(): void
    {
        $id = $this->makeOrder($this->player, 'ready', self::EMAIL, true);

        $this->assertSame(200, pixeltwin_deliver($this->pdo, $this->row($id))['status']);

        $kept = json_decode((string) file_get_contents(pixeltwin_kept_path($id)), true);
        $this->assertSame(['species', 'character', 'clips'], array_keys($kept));
        $this->assertSame('dog', $kept['species']);
        $this->assertSame(base64_encode("east-$id"), $kept['character']);
        $this->assertCount(count(pixeltwin_clip_plan('dog', 'brown dog')), $kept['clips']);
        $this->assertSame([base64_encode("idle-$id-0"), base64_encode("idle-$id-1")], $kept['clips']['idle']);
        $this->assertStringNotContainsString('brown dog', (string) file_get_contents(pixeltwin_kept_path($id)));
        $this->assertDirectoryDoesNotExist(pixeltwin_order_dir($id));
    }

    public function test_a_second_delivery_that_loses_the_race_leaves_the_kept_pet_alone(): void
    {
        $id = $this->makeOrder($this->player, 'ready', self::EMAIL, true);
        $stale = $this->row($id);
        pixeltwin_deliver($this->pdo, $stale);
        $before = (string) file_get_contents(pixeltwin_kept_path($id));

        $this->assertSame(409, pixeltwin_deliver($this->pdo, $stale)['status']);

        $this->assertSame($before, (string) file_get_contents(pixeltwin_kept_path($id)));
        $this->assertSame([], glob(dirname(pixeltwin_kept_path($id)) . '/*.tmp'));
    }

    public function test_delivering_a_steam_pet_keeps_nothing(): void
    {
        $id = $this->makeOrder(self::STEAM_ID, 'ready', null, true);

        $this->assertSame(200, pixeltwin_deliver($this->pdo, $this->row($id))['status']);

        $this->assertFileDoesNotExist(pixeltwin_kept_path($id));
    }

    public function test_the_cron_leaves_kept_pets_alone(): void
    {
        $id = $this->deliveredPet();

        pixeltwin_delete_finished_folders($this->pdo);

        $this->assertFileExists(pixeltwin_kept_path($id));
    }

    public function test_a_code_goes_only_to_an_email_with_pets(): void
    {
        $this->deliveredPet();

        $code = pixeltwin_issue_recovery_code($this->pdo, self::EMAIL);

        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $code);
        $this->assertCount(1, $this->mails);
        $this->assertSame(self::EMAIL, $this->mails[0]['to']);
        $this->assertSame('Your Pixel Twin code: ' . $code, $this->mails[0]['subject']);
        $this->assertStringContainsString('Here is your code to get your photo pets back:', $this->mails[0]['text']);
        $this->assertStringContainsString('Type it into Pixel Twin within 15 minutes. If you did not ask for it, you can ignore this email.', $this->mails[0]['text']);
        $this->assertStringContainsString($code, $this->mails[0]['html']);

        $this->assertNull(pixeltwin_issue_recovery_code($this->pdo, 'other@example.com'));
        $this->assertCount(1, $this->mails);
    }

    public function test_a_code_goes_to_an_email_whose_only_pet_is_unfinished(): void
    {
        $paid = $this->makeOrder($this->player, 'paid');

        $code = pixeltwin_issue_recovery_code($this->pdo, self::EMAIL);

        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $code);
        $this->assertCount(1, $this->mails);
        $this->assertSame(['pets' => [], 'moved' => 1], pixeltwin_recover($this->pdo, self::EMAIL, $code, $this->newPlayer));
        $this->assertSame($this->newPlayer, $this->row($paid)['steam_id']);
    }

    public function test_no_code_for_orders_that_were_never_paid_or_belong_elsewhere(): void
    {
        $this->makeOrder($this->player, 'checked');
        $this->makeOrder($this->player, 'paying');
        $drawFailed = $this->makeOrder($this->player, 'failed');
        $this->pdo->prepare("UPDATE pixeltwin_orders SET error_code = 'draw_failed' WHERE id = ?")->execute([$drawFailed]);
        $this->makeOrder($this->player, 'delivered');
        $this->makeOrder($this->player, 'paid', 'other@example.com');
        $this->makeOrder($this->player, 'paid', self::EMAIL, false, 'production');

        $this->assertNull(pixeltwin_issue_recovery_code($this->pdo, self::EMAIL));
        $this->assertSame([], $this->mails);
    }

    public function test_recovery_moves_only_this_emails_orders_in_this_environment(): void
    {
        $mine = $this->makeOrder($this->player, 'drawing');
        $otherEmail = $this->makeOrder($this->player, 'drawing', 'other@example.com');
        $otherEnvironment = $this->makeOrder($this->player, 'drawing', self::EMAIL, false, 'production');
        $code = pixeltwin_issue_recovery_code($this->pdo, self::EMAIL);

        $this->assertSame(1, pixeltwin_recover($this->pdo, self::EMAIL, $code, $this->newPlayer)['moved']);

        $this->assertSame($this->newPlayer, $this->row($mine)['steam_id']);
        $this->assertSame($this->player, $this->row($otherEmail)['steam_id']);
        $this->assertSame($this->player, $this->row($otherEnvironment)['steam_id']);
    }

    public function test_recovery_matches_the_email_however_it_is_typed(): void
    {
        $id = $this->deliveredPet();
        $typed = slowsunday_normalize_email(' Me@Example.com ');

        $this->assertNotNull(pixeltwin_issue_recovery_code($this->pdo, $typed));
        $this->assertSame([$id], array_column(pixeltwin_kept_pets($this->pdo, $typed), 'id'));
    }

    public function test_a_right_code_returns_every_kept_pet_once(): void
    {
        $first = $this->deliveredPet();
        $second = $this->deliveredPet();
        $code = pixeltwin_issue_recovery_code($this->pdo, self::EMAIL);

        $recovered = pixeltwin_recover($this->pdo, self::EMAIL, $code, $this->newPlayer);
        $pets = $recovered['pets'];

        $this->assertSame(0, $recovered['moved']);
        $this->assertSame([$first, $second], array_column($pets, 'id'));
        $this->assertSame('dog', $pets[0]['species']);
        $this->assertSame("east-$first", $pets[0]['character']);
        $this->assertSame(['idle' => ["idle-$first"]], $pets[0]['clips']);
        $this->assertNull(pixeltwin_recover($this->pdo, self::EMAIL, $code, $this->newPlayer));
    }

    private function packCredits(string $player, string $email, int $used = 0): int
    {
        $pack = $this->makeOrder($player, 'delivered', $email);
        foreach ([1, 2] as $slot) {
            $this->pdo->prepare("INSERT INTO pixeltwin_credits (environment, steam_id, email, pack_order_id, slot, used_by_order_id) VALUES ('sandbox', ?, ?, ?, ?, ?)")
                ->execute([$player, $email, $pack, $slot, $slot <= $used ? 9000000 + $pack * 10 + $slot : null]);
        }
        return $pack;
    }

    private function creditsOf(string $player): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM pixeltwin_credits WHERE steam_id = ? AND used_by_order_id IS NULL AND refunded_at IS NULL');
        $stmt->execute([$player]);
        return (int) $stmt->fetchColumn();
    }

    public function test_recovery_moves_the_pets_left_from_a_pack(): void
    {
        $this->packCredits($this->player, self::EMAIL, 1);
        $this->packCredits($this->player, 'other@example.com');
        $code = pixeltwin_issue_recovery_code($this->pdo, self::EMAIL);

        pixeltwin_recover($this->pdo, self::EMAIL, $code, $this->newPlayer);

        $this->assertSame(1, $this->creditsOf($this->newPlayer));
        $this->assertSame(2, $this->creditsOf($this->player), 'another email keeps its pets');
        $used = $this->pdo->query("SELECT steam_id FROM pixeltwin_credits WHERE used_by_order_id IS NOT NULL")->fetchColumn();
        $this->assertSame($this->player, $used, 'a spent pet stays where it was');
    }

    public function test_a_code_goes_to_an_email_whose_only_pets_are_left_in_a_pack(): void
    {
        $pack = $this->packCredits($this->player, self::EMAIL);
        $this->pdo->prepare("UPDATE pixeltwin_orders SET status = 'expired' WHERE id = ?")->execute([$pack]);

        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) pixeltwin_issue_recovery_code($this->pdo, self::EMAIL));
        $this->pdo->exec('UPDATE pixeltwin_credits SET refunded_at = NOW()');
        $this->assertNull(pixeltwin_issue_recovery_code($this->pdo, self::EMAIL), 'refunded pets do not count');
    }

    public function test_a_wrong_code_returns_nothing_and_uses_a_try(): void
    {
        $this->deliveredPet();
        $code = pixeltwin_issue_recovery_code($this->pdo, self::EMAIL);
        $wrong = $code === '000000' ? '000001' : '000000';

        $this->assertNull(pixeltwin_recover($this->pdo, self::EMAIL, $wrong, $this->newPlayer));
        $this->assertSame(1, $this->triesOf('pixeltwin'));
    }

    public function test_recovery_moves_unfinished_paid_orders_to_this_computer(): void
    {
        $this->deliveredPet();
        $drawing = $this->makeOrder($this->player, 'drawing');
        $animateFailed = $this->makeOrder($this->player, 'failed');
        $this->pdo->prepare("UPDATE pixeltwin_orders SET error_code = 'animate_failed' WHERE id = ?")->execute([$animateFailed]);
        $drawFailed = $this->makeOrder($this->player, 'failed');
        $this->pdo->prepare("UPDATE pixeltwin_orders SET error_code = 'draw_failed' WHERE id = ?")->execute([$drawFailed]);
        $checked = $this->makeOrder($this->player, 'checked');
        $code = pixeltwin_issue_recovery_code($this->pdo, self::EMAIL);

        $this->assertSame(2, pixeltwin_recover($this->pdo, self::EMAIL, $code, $this->newPlayer)['moved']);

        $this->assertSame($this->newPlayer, $this->row($drawing)['steam_id']);
        $this->assertSame($this->newPlayer, $this->row($animateFailed)['steam_id']);
        $this->assertSame($this->player, $this->row($drawFailed)['steam_id']);
        $this->assertSame($this->player, $this->row($checked)['steam_id']);
    }

    public function test_pet_codes_and_game_codes_do_not_replace_each_other(): void
    {
        $this->deliveredPet();
        $games = slowsunday_new_code($this->pdo, self::EMAIL, 'games');
        $pets = slowsunday_new_code($this->pdo, self::EMAIL, 'pixeltwin');

        $this->assertNotNull(slowsunday_check_restore_code($this->pdo, self::EMAIL, $games));
        $this->assertNotNull(slowsunday_check_restore_code($this->pdo, self::EMAIL, $pets, 'pixeltwin'));
        $this->assertNull(slowsunday_check_restore_code($this->pdo, self::EMAIL, $pets));
    }
}
