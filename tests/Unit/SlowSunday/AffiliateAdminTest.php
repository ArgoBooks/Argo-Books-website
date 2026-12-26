<?php
declare(strict_types=1);

namespace Tests\Unit\SlowSunday;

require_once PROJECT_ROOT . '/slowsunday/lib/affiliates.php';

class AffiliateAdminTest extends StoreTestCase
{
    private function input(array $over = []): array
    {
        return $over + ['name' => 'Ada Plays', 'email' => 'Ada@Example.test', 'channel_url' => 'https://youtube.com/@adaplays', 'pitch' => 'I play cozy games.'];
    }

    private function applicant(): array
    {
        $this->assertSame(['ok' => true], slowsunday_apply_affiliate($this->pdo, $this->input()));
        $this->mails = [];
        return $this->pdo->query("SELECT * FROM slowsunday_affiliates WHERE email = 'ada@example.test'")->fetch();
    }

    private function commission(int $affiliateId, int $cents, int $daysOld, string $status = 'earned'): void
    {
        $this->pdo->prepare(
            "INSERT INTO slowsunday_commissions (environment, affiliate_id, session_id, product, amount_cents, status, created_at)
             VALUES ('sandbox', ?, ?, 'farmus', ?, ?, NOW() - INTERVAL ? DAY)"
        )->execute([$affiliateId, 'cs_test_' . bin2hex(random_bytes(8)), $cents, $status, $daysOld]);
    }

    public function test_applying_twice_keeps_one_pending_row_and_tells_the_owner_once(): void
    {
        $this->assertSame(['ok' => true], slowsunday_apply_affiliate($this->pdo, $this->input()));
        $this->assertSame(['ok' => true], slowsunday_apply_affiliate($this->pdo, $this->input(['name' => 'Someone Else', 'email' => 'ada@example.test'])));

        $rows = $this->pdo->query("SELECT name, status, pitch FROM slowsunday_affiliates WHERE email = 'ada@example.test'")->fetchAll();
        $this->assertSame([['name' => 'Ada Plays', 'status' => 'pending', 'pitch' => 'I play cozy games.']], $rows);
        $this->assertCount(1, $this->mails);
        $this->assertSame('hello@slowsundaygames.com', $this->mails[0]['to']);
        $this->assertSame('New creator application: Ada Plays', $this->mails[0]['subject']);
        foreach (['ada@example.test', 'https://youtube.com/@adaplays', 'I play cozy games.'] as $part) {
            $this->assertStringContainsString($part, $this->mails[0]['text']);
        }
    }

    public function test_a_bad_application_is_refused(): void
    {
        $bad = [
            ['name' => 'A'], ['name' => str_repeat('a', 121)], ['name' => ['x']],
            ['email' => 'nope'], ['channel_url' => 'http://youtube.com/@ada'], ['channel_url' => ''], ['pitch' => str_repeat('a', 501)],
        ];
        foreach ($bad as $over) {
            $this->assertFalse(slowsunday_apply_affiliate($this->pdo, $this->input($over))['ok'], json_encode($over));
        }
        $this->assertSame(0, $this->countRows('SELECT COUNT(*) FROM slowsunday_affiliates'));
        $this->assertCount(0, $this->mails);
    }

    public function test_a_long_channel_address_is_cut_to_fit(): void
    {
        slowsunday_apply_affiliate($this->pdo, $this->input(['channel_url' => 'https://example.test/' . str_repeat('a', 400)]));
        $this->assertSame(255, $this->countRows('SELECT CHAR_LENGTH(channel_url) FROM slowsunday_affiliates'));
    }

    public function test_approving_sends_one_email_and_opens_the_link(): void
    {
        $a = $this->applicant();

        $this->assertTrue(slowsunday_decide_affiliate($this->pdo, (int) $a['id'], true));
        $this->assertFalse(slowsunday_decide_affiliate($this->pdo, (int) $a['id'], true));
        $this->assertFalse(slowsunday_decide_affiliate($this->pdo, (int) $a['id'], false));

        $row = $this->pdo->query('SELECT status, approved_at FROM slowsunday_affiliates')->fetch();
        $this->assertSame('active', $row['status']);
        $this->assertNotNull($row['approved_at']);
        $this->assertCount(1, $this->mails);
        $this->assertSame('ada@example.test', $this->mails[0]['to']);
        $this->assertSame("You're in: your Slow Sunday Games link", $this->mails[0]['subject']);
        foreach ([slowsunday_affiliate_link($a), '?ref=adaplays', '50%', '30 days', 'PayPal', 'CA$20', slowsunday_site_url() . '/creators/dashboard/', "Evan\n"] as $part) {
            $this->assertStringContainsString($part, $this->mails[0]['text']);
        }
    }

    public function test_turning_down_declines_and_says_so_kindly(): void
    {
        $a = $this->applicant();

        $this->assertTrue(slowsunday_decide_affiliate($this->pdo, (int) $a['id'], false));

        $row = $this->pdo->query('SELECT status, approved_at FROM slowsunday_affiliates')->fetch();
        $this->assertSame(['status' => 'declined', 'approved_at' => null], $row);
        $this->assertCount(1, $this->mails);
        $this->assertSame('Thanks for applying to Slow Sunday Games', $this->mails[0]['subject']);
    }

    public function test_a_decision_whose_email_fails_says_so(): void
    {
        $a = $this->applicant();
        $this->mailWorks = false;

        $this->assertTrue(slowsunday_decide_affiliate($this->pdo, (int) $a['id'], true, $mailed));
        $this->assertFalse($mailed);
    }

    public function test_money_waits_30_days_and_void_never_counts(): void
    {
        $id = (int) $this->applicant()['id'];
        $this->commission($id, 500, 31);
        $this->commission($id, 300, 5);
        $this->commission($id, 900, 40, 'void');

        $this->assertSame(['pending' => 300, 'payable' => 500, 'paid' => 0, 'sales' => 2], slowsunday_affiliate_totals($this->pdo, $id));
    }

    public function test_paying_needs_20_dollars_and_moves_what_was_payable(): void
    {
        $id = (int) $this->applicant()['id'];
        $this->commission($id, 1999, 31);
        $this->commission($id, 700, 5);

        $this->assertSame(['ok' => false, 'error' => 'below_minimum'], slowsunday_mark_paid($this->pdo, $id, ''));
        $this->assertSame(0, $this->countRows('SELECT COUNT(*) FROM slowsunday_payouts'));

        $this->commission($id, 1, 31);
        $this->assertTrue(slowsunday_mark_paid($this->pdo, $id, ' PayPal 123 ')['ok']);

        $this->assertSame(['pending' => 700, 'payable' => 0, 'paid' => 2000, 'sales' => 3], slowsunday_affiliate_totals($this->pdo, $id));
        $payout = $this->pdo->query('SELECT id, amount_cents, note FROM slowsunday_payouts')->fetch();
        $this->assertSame([2000, 'PayPal 123'], [(int) $payout['amount_cents'], $payout['note']]);
        $this->assertSame(2, $this->countRows("SELECT COUNT(*) FROM slowsunday_commissions WHERE status = 'paid' AND payout_id = ?", [$payout['id']]));
    }

    public function test_paying_refuses_an_amount_that_changed_since_the_page_was_read(): void
    {
        $id = (int) $this->applicant()['id'];
        $this->commission($id, 2500, 31);

        $this->assertSame(['ok' => false, 'error' => 'changed'], slowsunday_mark_paid($this->pdo, $id, '', 2000));
        $this->assertSame(0, $this->countRows('SELECT COUNT(*) FROM slowsunday_payouts'));
    }

    public function test_the_overview_shows_clicks_and_totals(): void
    {
        $id = (int) $this->applicant()['id'];
        $this->commission($id, 500, 5);
        $visit = $this->pdo->prepare(
            "INSERT INTO slowsunday_visits (environment, visitor, page, source, device, landing, created_at)
             VALUES ('sandbox', ?, '/', ?, 'computer', ?, NOW() - INTERVAL ? DAY)"
        );
        foreach ([['a', 'ref-adaplays', 1, 1], ['a', 'ref-adaplays', 0, 1], ['b', 'ref-adaplays', 1, 40], ['c', 'ref-other', 1, 1]] as [$who, $source, $landing, $days]) {
            $visit->execute([str_repeat($who, 64), $source, $landing, $days]);
        }

        $this->assertSame(2, slowsunday_affiliate_clicks($this->pdo, 'adaplays', 0));
        $this->assertSame(1, slowsunday_affiliate_clicks($this->pdo, 'adaplays', 30));
        $row = slowsunday_affiliates_overview($this->pdo)[0];
        $this->assertSame(
            ['adaplays', 'pending', 2, 1, 500, 0, 0],
            [$row['code'], $row['status'], $row['clicks'], $row['sales'], $row['pending'], $row['payable'], $row['paid']]
        );
    }
}
