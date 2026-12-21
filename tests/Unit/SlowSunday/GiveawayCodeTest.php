<?php
declare(strict_types=1);

namespace Tests\Unit\SlowSunday;

require_once PROJECT_ROOT . '/slowsunday/lib/creators.php';

final class GiveawayCodeTest extends StoreTestCase
{
    private int $creatorId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creatorId = $this->addCreator('maker@example.com');
    }

    private function addCreator(string $email, bool $send = true, string $game = 'fishus', string $audience = 'games'): int
    {
        $id = slowsunday_add_creator($this->pdo, ['name' => 'Maker', 'email' => $email, 'game' => $game, 'audience' => $audience])['id'];
        if ($send) {
            slowsunday_draft_creator($this->pdo, $id);
            $this->assertSame(['ok' => true], slowsunday_send_creator($this->pdo, $id));
        }
        return $id;
    }

    /** @return array<int, array{code:string, installs:int, first_used:?string}> */
    private function codes(?int $creatorId = null): array
    {
        return slowsunday_giveaway_codes_by_creator($this->pdo)[$creatorId ?? $this->creatorId] ?? [];
    }

    private function code(): string
    {
        if ($this->codes() === []) {
            slowsunday_make_giveaway_codes($this->pdo, $this->creatorId);
        }
        return $this->codes()[0]['code'];
    }

    private function redeem(string $code, string $install, string $gameId = 'fishus'): array
    {
        return slowsunday_redeem_giveaway_code($this->pdo, $code, slowsunday_game($gameId), $install);
    }

    /** The creator as the admin page lists them. */
    private function listed(int $id): array
    {
        foreach (slowsunday_creators($this->pdo) as $row) {
            if ((int) $row['id'] === $id) {
                return $row;
            }
        }
        $this->fail("Creator $id is not listed");
    }

    public function test_make_codes_tops_the_creator_up_to_five(): void
    {
        $unsent = $this->addCreator('unsent@example.com', false);
        $this->assertSame(['ok' => false, 'error' => 'not_sent'], slowsunday_make_giveaway_codes($this->pdo, $unsent));
        $this->assertSame(['ok' => false, 'error' => 'not_found'], slowsunday_make_giveaway_codes($this->pdo, 999999));

        $this->assertSame(['ok' => true, 'made' => 5], slowsunday_make_giveaway_codes($this->pdo, $this->creatorId));
        $this->assertSame(['ok' => true, 'made' => 0], slowsunday_make_giveaway_codes($this->pdo, $this->creatorId));
        $codes = array_column($this->codes(), 'code');
        $this->assertCount(5, array_unique($codes));
        foreach ($codes as $code) {
            $this->assertMatchesRegularExpression('/^[ABCDEFGHJKLMNPQRSTUVWXYZ23456789]{12}$/', $code);
        }
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}$/', slowsunday_format_giveaway_code($codes[0]));
        $this->assertSame([0], array_values(array_unique(array_column($this->codes(), 'installs'))));
        $this->assertSame(5, $this->countRows("SELECT COUNT(*) FROM slowsunday_purchases WHERE kind = 'free' AND email = '' AND note = ?", ['giveaway code: #' . $this->creatorId]));
        $this->assertCount(1, slowsunday_purchases_for_email($this->pdo, 'maker@example.com'));
        $this->assertCount(5, $this->listed($this->creatorId)['codes']);

        $older = $this->addCreator('older@example.com');
        slowsunday_give_free_copy($this->pdo, 'winner@example.com', 'fishus', '#' . $older, 'giveaway');
        $this->assertSame(['ok' => true, 'made' => 4], slowsunday_make_giveaway_codes($this->pdo, $older));
        $this->assertSame(1, $this->listed($older)['winners_emailed']);
        $this->assertCount(4, $this->listed($older)['codes']);
    }

    public function test_a_code_unlocks_the_copy_and_status_says_owned(): void
    {
        $install = $this->install();
        $this->assertFalse(slowsunday_status($this->pdo, slowsunday_game('fishus'), $install));

        $this->assertSame(['result' => 'owned'], $this->redeem($this->code(), $install));

        $this->assertTrue(slowsunday_status($this->pdo, slowsunday_game('fishus'), $install));
        $this->assertFalse(slowsunday_status($this->pdo, slowsunday_game('farmus'), $install));
        $this->assertSame(1, $this->codes()[0]['installs']);
        $this->assertNotNull($this->codes()[0]['first_used']);
    }

    public function test_the_same_install_redeeming_again_is_still_owned(): void
    {
        $install = $this->install();
        $code = $this->code();
        $this->assertSame(['result' => 'owned'], $this->redeem($code, $install));
        $this->assertSame(['result' => 'owned'], $this->redeem($code, $install));
        $this->assertSame(1, $this->codes()[0]['installs']);
    }

    public function test_a_fourth_install_is_refused_while_the_first_three_keep_it(): void
    {
        $code = $this->code();
        $installs = [$this->install(), $this->install(), $this->install()];
        foreach ($installs as $install) {
            $this->assertSame(['result' => 'owned'], $this->redeem($code, $install));
        }

        $fourth = $this->install();
        $this->assertSame(['result' => 'wrong'], $this->redeem($code, $fourth));
        $this->assertFalse(slowsunday_install_owns($this->pdo, 'fishus', slowsunday_install_hash($fourth)));
        $this->assertSame(['result' => 'owned'], $this->redeem($code, $installs[0]));
        $this->assertSame(3, $this->codes()[0]['installs']);
        $this->assertSame(SLOWSUNDAY_GIVEAWAY_CODE_INSTALLS, $this->codes()[0]['max_installs']);
    }

    public function test_a_classroom_creator_gets_one_code_for_thirty_computers(): void
    {
        $teacher = $this->addCreator('teacher@example.com', true, 'mosaicus', 'classroom');
        $this->assertCount(1, $this->codes($teacher));
        $this->assertSame(['ok' => true, 'made' => 0], slowsunday_make_giveaway_codes($this->pdo, $teacher));
        $this->assertCount(1, $this->codes($teacher));
        $this->assertSame(30, $this->codes($teacher)[0]['max_installs']);

        $code = $this->codes($teacher)[0]['code'];
        $mail = end($this->mails);
        $this->assertStringContainsString('Your classroom code: ' . slowsunday_format_giveaway_code($code), $mail['text']);
        $this->assertStringContainsString('choose Redeem a code', $mail['text']);
        $this->assertStringNotContainsString('classroom code', $this->mails[0]['text']);
        for ($i = 0; $i < 30; $i++) {
            $this->assertSame(['result' => 'owned'], $this->redeem($code, $this->install(), 'mosaicus'));
        }
        $this->assertSame(['result' => 'wrong'], $this->redeem($code, $this->install(), 'mosaicus'));
        $this->assertSame(30, $this->codes($teacher)[0]['installs']);
    }

    public function test_a_code_for_another_game_names_that_game(): void
    {
        $install = $this->install();
        $this->assertSame(['result' => 'other_game', 'game' => 'fishus'], $this->redeem($this->code(), $install, 'farmus'));
        $this->assertFalse(slowsunday_install_owns($this->pdo, 'farmus', slowsunday_install_hash($install)));
        $this->assertSame(0, $this->codes()[0]['installs']);
    }

    public function test_a_wrong_code_is_refused(): void
    {
        $this->code();
        $install = $this->install();
        foreach (['ABCD-EFGH-JKLM', 'ABCD-EFGH-JKL', 'ABCD-EFGH-JKL0', '', 'not a code at all'] as $wrong) {
            $this->assertSame(['result' => 'wrong'], $this->redeem($wrong, $install));
        }
        $this->assertFalse(slowsunday_install_owns($this->pdo, 'fishus', slowsunday_install_hash($install)));
    }

    public function test_dashes_spaces_and_lower_case_are_accepted(): void
    {
        $code = $this->code();
        $typed = [
            slowsunday_format_giveaway_code($code),
            strtolower(slowsunday_format_giveaway_code($code)),
            ' ' . implode(' ', str_split(strtolower($code), 4)) . "\n",
        ];
        foreach ($typed as $text) {
            $this->assertSame(['result' => 'owned'], $this->redeem($text, $this->install()), $text);
        }
    }

    public function test_deleting_the_creator_leaves_their_codes_working(): void
    {
        $code = $this->code();
        $first = $this->install();
        $this->assertSame(['result' => 'owned'], $this->redeem($code, $first));

        $this->assertTrue(slowsunday_delete_creator($this->pdo, $this->creatorId));

        $later = $this->install();
        $this->assertSame(['result' => 'owned'], $this->redeem($code, $later));
        $this->assertTrue(slowsunday_status($this->pdo, slowsunday_game('fishus'), $first));
        $this->assertTrue(slowsunday_status($this->pdo, slowsunday_game('fishus'), $later));
    }

    public function test_codes_are_free_copies_no_email_can_restore(): void
    {
        slowsunday_make_giveaway_codes($this->pdo, $this->creatorId);
        $rows = $this->pdo->prepare("SELECT DISTINCT kind, amount_minor, email FROM slowsunday_purchases WHERE note = ?");
        $rows->execute(['giveaway code: #' . $this->creatorId]);
        $this->assertSame([['kind' => 'free', 'amount_minor' => 0, 'email' => '']], $rows->fetchAll());
        $this->assertNull(slowsunday_normalize_email(''));
    }

    public function test_codes_live_only_in_their_own_environment(): void
    {
        $code = $this->code();
        $_ENV['APP_ENV'] = 'production';
        try {
            $this->assertSame(['result' => 'wrong'], $this->redeem($code, $this->install()));
        } finally {
            $_ENV['APP_ENV'] = 'sandbox';
        }
    }
}
