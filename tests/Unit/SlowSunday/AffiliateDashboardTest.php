<?php
declare(strict_types=1);

namespace Tests\Unit\SlowSunday;

require_once PROJECT_ROOT . '/slowsunday/lib/affiliates.php';

class AffiliateDashboardTest extends StoreTestCase
{
    private function affiliate(string $name, string $status = 'active'): array
    {
        return slowsunday_add_affiliate($this->pdo, ['name' => $name, 'email' => strtolower($name) . '@example.test'], $status);
    }

    private function mailedCode(): string
    {
        $this->assertSame(1, preg_match('/\b\d{6}\b/', $this->mails[count($this->mails) - 1]['text'], $m));
        return $m[0];
    }

    private function visit(string $source, int $daysOld = 0, int $landing = 1): void
    {
        $this->pdo->prepare(
            "INSERT INTO slowsunday_visits (environment, visitor, page, source, device, landing, created_at)
             VALUES ('sandbox', ?, '/', ?, 'computer', ?, NOW() - INTERVAL ? DAY)"
        )->execute([bin2hex(random_bytes(32)), $source, $landing, $daysOld]);
    }

    private function download(string $source, int $daysOld = 0): void
    {
        $this->pdo->prepare(
            "INSERT INTO slowsunday_downloads (environment, game, os, visitor, source, device, created_at)
             VALUES ('sandbox', 'farmus', 'windows', ?, ?, 'computer', NOW() - INTERVAL ? DAY)"
        )->execute([bin2hex(random_bytes(32)), $source, $daysOld]);
    }

    private function commission(array $affiliate, int $cents, int $daysOld, string $status = 'earned', string $product = 'farmus'): void
    {
        $this->pdo->prepare(
            "INSERT INTO slowsunday_commissions (environment, affiliate_id, session_id, product, amount_cents, status, created_at)
             VALUES ('sandbox', ?, ?, ?, ?, ?, NOW() - INTERVAL ? DAY)"
        )->execute([$affiliate['id'], 'cs_test_' . bin2hex(random_bytes(8)), $product, $cents, $status, $daysOld]);
    }

    public function test_a_code_reaches_an_active_affiliate_and_signs_them_in_once(): void
    {
        $affiliate = $this->affiliate('Ada');
        slowsunday_send_creator_code($this->pdo, ' Ada@Example.test ');

        $this->assertCount(1, $this->mails);
        $this->assertSame('ada@example.test', $this->mails[0]['to']);
        $this->assertSame('Your Slow Sunday Games sign-in code', $this->mails[0]['subject']);
        $this->assertStringContainsString('15 minutes', $this->mails[0]['text']);

        $code = $this->mailedCode();
        $this->assertNull(slowsunday_creator_sign_in($this->pdo, 'ada@example.test', $code === '000000' ? '111111' : '000000'));
        $this->assertSame((int) $affiliate['id'], slowsunday_creator_sign_in($this->pdo, 'Ada@example.test', $code));
        $this->assertNull(slowsunday_creator_sign_in($this->pdo, 'ada@example.test', $code));
    }

    public function test_a_pending_or_unknown_email_gets_no_code(): void
    {
        $this->affiliate('Pia', 'pending');
        $this->affiliate('Dan', 'declined');
        foreach (['pia@example.test', 'dan@example.test', 'nobody@example.test', 'not an email'] as $email) {
            slowsunday_send_creator_code($this->pdo, $email);
        }
        $this->assertSame([], $this->mails);
        $this->assertSame(0, $this->countRows("SELECT COUNT(*) FROM slowsunday_restore_codes WHERE scope = 'creator' AND email LIKE '%@example.test'"));
    }

    public function test_a_store_code_does_not_sign_a_creator_in(): void
    {
        $this->affiliate('Ada');
        $code = slowsunday_new_code($this->pdo, 'ada@example.test', 'games');
        $this->assertNull(slowsunday_creator_sign_in($this->pdo, 'ada@example.test', $code));
    }

    public function test_an_affiliate_switched_off_cannot_sign_in_or_stay_signed_in(): void
    {
        $affiliate = $this->affiliate('Ada');
        slowsunday_send_creator_code($this->pdo, 'ada@example.test');
        $this->assertNotNull(slowsunday_creator_affiliate($this->pdo, (int) $affiliate['id']));
        $this->pdo->prepare("UPDATE slowsunday_affiliates SET status = 'declined' WHERE id = ?")->execute([$affiliate['id']]);

        $this->assertNull(slowsunday_creator_affiliate($this->pdo, (int) $affiliate['id']));
        $this->assertNull(slowsunday_creator_sign_in($this->pdo, 'ada@example.test', $this->mailedCode()));
    }

    public function test_stats_count_only_this_affiliates_visits_downloads_and_commissions(): void
    {
        $ada = $this->affiliate('Ada');
        $bob = $this->affiliate('Bob');
        $this->visit('ref-ada');
        $this->visit('ref-ada', 20);
        $this->visit('ref-ada', 90);
        $this->visit('ref-ada', 0, 0);
        $this->visit('ref-bob');
        $this->visit('youtube');
        $this->download('ref-ada');
        $this->download('ref-ada', 20);
        $this->download('ref-bob');
        $this->commission($ada, 250, 0);
        $this->commission($ada, 500, 20, 'paid');
        $this->commission($ada, 650, 90);
        $this->commission($ada, 999, 0, 'void');
        $this->commission($bob, 111, 0);

        $this->assertSame(['clicks' => 1, 'downloads' => 1, 'sales' => 1, 'earned' => 250], slowsunday_affiliate_stats($this->pdo, $ada, 7));
        $this->assertSame(['clicks' => 2, 'downloads' => 2, 'sales' => 2, 'earned' => 750], slowsunday_affiliate_stats($this->pdo, $ada, 30));
        $this->assertSame(['clicks' => 3, 'downloads' => 2, 'sales' => 3, 'earned' => 1400], slowsunday_affiliate_stats($this->pdo, $ada, 0));
    }

    public function test_sales_show_the_product_and_state_and_never_the_buyer(): void
    {
        $ada = $this->affiliate('Ada');
        slowsunday_credit_affiliate($this->pdo, (int) $ada['id'], 'cs_new', 'maximus', 'secretbuyer@example.test');
        $this->commission($ada, 250, 40, 'earned', 'farmus');
        $this->commission($ada, 500, 50, 'paid', 'fishus');
        $this->commission($ada, 650, 60, 'void', 'legionus');

        $sales = slowsunday_affiliate_sales($this->pdo, (int) $ada['id']);

        $this->assertSame(['The Maximus Bundle', 'Farmus Maximus', 'Fishus Maximus', 'Legionus Maximus'], array_column($sales, 'product'));
        $this->assertSame(['pending', 'payable', 'paid', 'void'], array_column($sales, 'state'));
        $this->assertSame(['date', 'product', 'amount_cents', 'state'], array_keys($sales[0]));
        $this->assertStringNotContainsString('@', (string) json_encode($sales));
        $this->assertCount(2, slowsunday_affiliate_sales($this->pdo, (int) $ada['id'], 2));
    }

    public function test_a_malformed_paypal_address_is_refused(): void
    {
        $id = (int) $this->affiliate('Ada')['id'];
        foreach (['nope', 'a@', '', null, ['a@x.com']] as $bad) {
            $this->assertFalse(slowsunday_set_paypal($this->pdo, $id, $bad));
        }
        $this->assertNull(slowsunday_creator_affiliate($this->pdo, $id)['paypal_email']);

        $this->assertTrue(slowsunday_set_paypal($this->pdo, $id, ' Pay@Example.test '));
        $this->assertSame('pay@example.test', slowsunday_creator_affiliate($this->pdo, $id)['paypal_email']);
    }

    public function test_a_days_worth_of_wrong_codes_burns_the_live_code_and_stops_new_ones(): void
    {
        $this->affiliate('Ada');
        $limit = rate_limit_max('slowsunday_creator_signin_email');
        $code = '';
        for ($i = 0; $i < $limit; $i++) {
            // A fresh code before the last wrong one shows the limit burns a code that still has tries left.
            if ($i % SLOWSUNDAY_CODE_TRIES === 0 || $i === $limit - 1) {
                slowsunday_send_creator_code($this->pdo, 'ada@example.test');
                $code = $this->mailedCode();
            }
            $this->assertFalse(slowsunday_creator_sign_in_locked('ada@example.test'));
            $this->assertNull(slowsunday_creator_sign_in($this->pdo, 'ada@example.test', $code === '000000' ? '111111' : '000000'));
        }

        $this->assertTrue(slowsunday_creator_sign_in_locked('Ada@Example.test'));
        $this->assertNull(slowsunday_creator_sign_in($this->pdo, 'ada@example.test', $code));
        $this->assertSame(0, $this->countRows("SELECT COUNT(*) FROM slowsunday_restore_codes WHERE scope = 'creator' AND email = 'ada@example.test' AND used_at IS NULL"));

        $sent = count($this->mails);
        slowsunday_send_creator_code($this->pdo, 'ada@example.test');
        $this->assertCount($sent, $this->mails);
    }

    public function test_a_right_code_does_not_count_against_the_days_limit(): void
    {
        $affiliate = $this->affiliate('Ada');
        for ($i = 0; $i < rate_limit_max('slowsunday_creator_signin_email'); $i++) {
            slowsunday_send_creator_code($this->pdo, 'ada@example.test');
            $this->assertSame((int) $affiliate['id'], slowsunday_creator_sign_in($this->pdo, 'ada@example.test', $this->mailedCode()));
        }
        $this->assertFalse(slowsunday_creator_sign_in_locked('ada@example.test'));
    }

    public function test_a_new_paypal_email_is_told_to_the_creator_at_their_sign_in_address(): void
    {
        $id = (int) $this->affiliate('Ada')['id'];
        $this->assertTrue(slowsunday_set_paypal($this->pdo, $id, 'first@example.test'));
        $this->assertTrue(slowsunday_set_paypal($this->pdo, $id, 'other@example.test'));
        $this->assertTrue(slowsunday_set_paypal($this->pdo, $id, 'Other@Example.test'));

        $this->assertCount(2, $this->mails);
        $this->assertSame(['ada@example.test', 'ada@example.test'], array_column($this->mails, 'to'));
        $this->assertSame('Your Slow Sunday Games payout email was changed', $this->mails[1]['subject']);
        foreach ([$this->mails[1]['text'], $this->mails[1]['html']] as $body) {
            $this->assertStringContainsString('from first@example.test to other@example.test', $body);
            $this->assertStringContainsString('reply to this email', $body);
        }
        $this->assertStringContainsString('was set to first@example.test', $this->mails[0]['text']);
    }

    public function test_a_paypal_email_saved_while_the_notice_fails_is_still_saved(): void
    {
        $id = (int) $this->affiliate('Ada')['id'];
        $this->mailWorks = false;
        $this->assertTrue(slowsunday_set_paypal($this->pdo, $id, 'pay@example.test'));
        $this->assertSame('pay@example.test', slowsunday_creator_affiliate($this->pdo, $id)['paypal_email']);
    }
}
