<?php
declare(strict_types=1);

namespace Tests\Unit\SlowSunday;

require_once PROJECT_ROOT . '/pixeltwin/lib/gifts.php';

final class RestoreCodeTest extends StoreTestCase
{
    private const EMAIL = 'player@example.test';

    private function buy(string $gameId): void
    {
        slowsunday_record_paid_session($this->pdo, $this->payAtStripe($gameId, $this->install(), self::EMAIL));
        $this->mails = [];
    }

    public function test_codes_are_six_digits(): void
    {
        for ($i = 0; $i < 50; $i++) {
            $this->assertMatchesRegularExpression('/^\d{6}$/', slowsunday_generate_code());
        }
    }

    public function test_no_code_for_an_email_that_bought_nothing(): void
    {
        $this->assertNull(slowsunday_issue_restore_code($this->pdo, 'stranger@example.test'));
        $this->assertCount(0, $this->mails);
        $this->assertSame(0, $this->countRows('SELECT COUNT(*) FROM slowsunday_restore_codes WHERE email = ?', ['stranger@example.test']));
    }

    public function test_the_code_is_emailed_and_only_its_hash_kept(): void
    {
        $this->buy('fishus');
        $code = slowsunday_issue_restore_code($this->pdo, self::EMAIL);

        $this->assertCount(1, $this->mails);
        $this->assertStringContainsString($code, $this->mails[0]['text']);
        $this->assertSame(0, $this->countRows('SELECT COUNT(*) FROM slowsunday_restore_codes WHERE code_hash = ?', [$code]));
        $this->assertSame(1, $this->countRows('SELECT COUNT(*) FROM slowsunday_restore_codes WHERE email = ? AND expires_at > NOW() + INTERVAL 14 MINUTE', [self::EMAIL]));
    }

    public function test_the_right_code_unlocks_a_new_copy_once(): void
    {
        $this->buy('fishus');
        $code = slowsunday_issue_restore_code($this->pdo, self::EMAIL);
        $install = $this->install();
        $game = slowsunday_game('fishus');

        $this->assertSame('owned', slowsunday_restore($this->pdo, self::EMAIL, $code, $game, $install));
        $this->assertTrue(slowsunday_status($this->pdo, $game, $install));
        $this->assertSame('wrong_code', slowsunday_restore($this->pdo, self::EMAIL, $code, $game, $this->install()));
    }

    public function test_a_right_code_for_a_game_never_bought_is_not_owned_and_stays_usable(): void
    {
        $this->buy('fishus');
        $code = slowsunday_issue_restore_code($this->pdo, self::EMAIL);

        $this->assertSame('not_owned', slowsunday_restore($this->pdo, self::EMAIL, $code, slowsunday_game('farmus'), $this->install()));
        $this->assertSame('owned', slowsunday_restore($this->pdo, self::EMAIL, $code, slowsunday_game('fishus'), $this->install()));
    }

    public function test_five_wrong_tries_use_up_the_code(): void
    {
        $this->buy('fishus');
        $code = slowsunday_issue_restore_code($this->pdo, self::EMAIL);
        $wrong = $code === '000000' ? '000001' : '000000';
        $game = slowsunday_game('fishus');

        for ($i = 0; $i < 5; $i++) {
            $this->assertSame('wrong_code', slowsunday_restore($this->pdo, self::EMAIL, $wrong, $game, $this->install()));
        }
        $this->assertSame('wrong_code', slowsunday_restore($this->pdo, self::EMAIL, $code, $game, $this->install()));
    }

    public function test_four_wrong_tries_still_leave_the_right_code_working(): void
    {
        $this->buy('fishus');
        $code = slowsunday_issue_restore_code($this->pdo, self::EMAIL);
        $wrong = $code === '000000' ? '000001' : '000000';
        $game = slowsunday_game('fishus');

        for ($i = 0; $i < 4; $i++) {
            slowsunday_restore($this->pdo, self::EMAIL, $wrong, $game, $this->install());
        }
        $this->assertSame('owned', slowsunday_restore($this->pdo, self::EMAIL, $code, $game, $this->install()));
    }

    public function test_the_right_code_spends_a_try_too(): void
    {
        $this->buy('fishus');
        $code = slowsunday_issue_restore_code($this->pdo, self::EMAIL);
        $wrong = $code === '000000' ? '000001' : '000000';

        for ($i = 0; $i < 4; $i++) {
            slowsunday_restore($this->pdo, self::EMAIL, $wrong, slowsunday_game('fishus'), $this->install());
        }
        $this->assertSame('not_owned', slowsunday_restore($this->pdo, self::EMAIL, $code, slowsunday_game('farmus'), $this->install()));
        $this->assertSame('wrong_code', slowsunday_restore($this->pdo, self::EMAIL, $code, slowsunday_game('fishus'), $this->install()));
    }

    public function test_an_expired_code_is_wrong(): void
    {
        $this->buy('fishus');
        $code = slowsunday_issue_restore_code($this->pdo, self::EMAIL);
        $this->pdo->prepare('UPDATE slowsunday_restore_codes SET expires_at = NOW() - INTERVAL 1 SECOND WHERE email = ?')->execute([self::EMAIL]);

        $this->assertSame('wrong_code', slowsunday_restore($this->pdo, self::EMAIL, $code, slowsunday_game('fishus'), $this->install()));
    }

    public function test_a_new_code_replaces_the_old_one(): void
    {
        $this->buy('fishus');
        $old = slowsunday_issue_restore_code($this->pdo, self::EMAIL);
        do {
            $new = slowsunday_issue_restore_code($this->pdo, self::EMAIL);
        } while ($new === $old);
        $game = slowsunday_game('fishus');

        $this->assertSame('wrong_code', slowsunday_restore($this->pdo, self::EMAIL, $old, $game, $this->install()));
        $this->assertSame('owned', slowsunday_restore($this->pdo, self::EMAIL, $new, $game, $this->install()));
    }

    public function test_a_code_belongs_to_its_email(): void
    {
        $this->buy('fishus');
        slowsunday_record_paid_session($this->pdo, $this->payAtStripe('fishus', $this->install(), 'other@example.test'));
        $code = slowsunday_issue_restore_code($this->pdo, self::EMAIL);

        $this->assertSame('wrong_code', slowsunday_restore($this->pdo, 'other@example.test', $code, slowsunday_game('fishus'), $this->install()));
    }

    public function test_links_list_every_game_the_email_owns(): void
    {
        $this->buy('fishus');
        $this->buy('mosaicus');

        $this->assertTrue(slowsunday_send_links(self::EMAIL, slowsunday_purchases_for_email($this->pdo, self::EMAIL)));
        $this->assertCount(1, $this->mails);
        foreach (['/download/fishus/windows', '/download/fishus/mac', '/download/mosaicus/windows', '/download/mosaicus/mac', '9.99 CAD', '4.99 CAD'] as $needle) {
            $this->assertStringContainsString($needle, $this->mails[0]['text']);
        }
    }

    public function test_a_failed_code_email_is_logged_by_its_kind_and_domain_without_the_code_or_address(): void
    {
        slowsunday_send_restore_code(self::EMAIL, '481516');
        slowsunday_send_creator_code_email(self::EMAIL, '481516');
        pixeltwin_send_recovery_code(self::EMAIL, '481516');
        pixeltwin_send_gift_email(['email' => self::EMAIL, 'code' => 'ABCDEFGHJKLM', 'pets' => 1]);

        $this->assertCount(4, $this->mails);
        foreach ($this->mails as $mail) {
            $note = slowsunday_mail_failure_note((string) ($mail['opts']['kind'] ?? 'Slow Sunday'), $mail['to'], 'SMTP is down');
            $this->assertNotSame('Slow Sunday', $mail['opts']['kind'] ?? 'Slow Sunday', $mail['subject']);
            $this->assertStringContainsString('@example.test', $note);
            $this->assertStringNotContainsString('player@', $note);
            $this->assertStringNotContainsString('481516', $note);
            $this->assertStringNotContainsString('ABCD', $note);
        }
    }
}
