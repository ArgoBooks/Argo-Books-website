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

    public function test_a_free_copy_never_gets_a_receipt_and_lists_as_free(): void
    {
        slowsunday_give_free_copy($this->pdo, self::EMAIL, 'mosaicus', 'x', 'hand');
        $this->assertCount(0, $this->mails);

        $purchase = slowsunday_purchases_for_email($this->pdo, self::EMAIL)[0];
        $lines = slowsunday_receipt_lines($purchase, slowsunday_game('mosaicus'));
        $this->assertSame('Free copy', $lines['Paid']);
        $this->assertArrayNotHasKey('Payment reference', $lines);
    }

    public function test_a_bad_address_is_refused(): void
    {
        $this->assertSame('bad_email', slowsunday_give_free_copy($this->pdo, 'not an email', 'mosaicus', '', 'hand'));
    }
}
