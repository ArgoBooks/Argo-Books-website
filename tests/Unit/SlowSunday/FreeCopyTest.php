<?php
declare(strict_types=1);

namespace Tests\Unit\SlowSunday;

require_once PROJECT_ROOT . '/slowsunday/lib/free_copies.php';

final class FreeCopyTest extends StoreTestCase
{
    private const EMAIL = 'fan@example.com';

    public function test_a_free_copy_unlocks_through_restore(): void
    {
        $this->assertSame('given', slowsunday_give_free_copy($this->pdo, self::EMAIL, 'mosaicus', 'review', 'hand'));
        $code = slowsunday_issue_restore_code($this->pdo, self::EMAIL);
        $install = $this->install();

        $this->assertSame('owned', slowsunday_restore($this->pdo, self::EMAIL, $code, slowsunday_game('mosaicus'), $install));
        $this->assertTrue(slowsunday_install_owns($this->pdo, 'mosaicus', slowsunday_install_hash($install)));
    }

    public function test_giving_a_copy_already_owned_changes_nothing(): void
    {
        $this->assertSame('given', slowsunday_give_free_copy($this->pdo, self::EMAIL, 'mosaicus', '', 'hand'));
        $this->assertSame('owned', slowsunday_give_free_copy($this->pdo, self::EMAIL, 'mosaicus', '', 'hand'));
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM slowsunday_purchases WHERE email = ? AND kind = 'free'", [self::EMAIL]));

        slowsunday_record_paid_session($this->pdo, $this->payAtStripe('fishus', $this->install(), self::EMAIL));
        $this->assertSame('owned', slowsunday_give_free_copy($this->pdo, self::EMAIL, 'fishus', '', 'hand'));
    }

    public function test_revoking_locks_the_copy(): void
    {
        slowsunday_give_free_copy($this->pdo, self::EMAIL, 'mosaicus', 'x', 'creator');
        $code = slowsunday_issue_restore_code($this->pdo, self::EMAIL);
        $install = $this->install();
        slowsunday_restore($this->pdo, self::EMAIL, $code, slowsunday_game('mosaicus'), $install);

        $id = (int) slowsunday_free_copies($this->pdo)[0]['id'];
        $this->assertTrue(slowsunday_revoke_free_copy($this->pdo, $id));
        $this->assertFalse(slowsunday_install_owns($this->pdo, 'mosaicus', slowsunday_install_hash($install)));
        $this->assertSame([], slowsunday_purchases_for_email($this->pdo, self::EMAIL));
    }

    public function test_a_free_copy_never_gets_a_receipt_and_lists_as_free(): void
    {
        slowsunday_give_free_copy($this->pdo, self::EMAIL, 'mosaicus', 'x', 'hand');
        $this->assertCount(0, $this->mails);

        $purchase = slowsunday_purchases_for_email($this->pdo, self::EMAIL)[0];
        $lines = slowsunday_receipt_lines($purchase, slowsunday_game('mosaicus'));
        $this->assertSame('Free copy', $lines['Paid']);
        $this->assertArrayNotHasKey('Payment reference', $lines);
    }

    public function test_the_free_copy_email_lists_each_game_and_how_to_unlock(): void
    {
        $this->assertTrue(slowsunday_send_free_copies(self::EMAIL, ['farmus', 'legionus']));

        $this->assertCount(1, $this->mails);
        $this->assertSame('Your free copies of Slow Sunday games', $this->mails[0]['subject']);
        $text = $this->mails[0]['text'];
        $this->assertStringContainsString('Farmus Maximus', $text);
        $this->assertStringContainsString('Legionus Maximus', $text);
        $this->assertStringContainsString('/download/farmus/windows', $text);
        $this->assertStringContainsString('Restore purchase', $text);
    }

    public function test_a_bad_address_is_refused(): void
    {
        $this->assertSame('bad_email', slowsunday_give_free_copy($this->pdo, 'not an email', 'mosaicus', '', 'hand'));
    }
}
