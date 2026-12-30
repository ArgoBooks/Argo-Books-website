<?php
declare(strict_types=1);

namespace Tests\Unit\SlowSunday;

use SlowSundayUnavailable;

final class PurchaseTest extends StoreTestCase
{
    public function test_checkout_keeps_only_the_hash_of_the_install(): void
    {
        $install = $this->install();
        $url = slowsunday_create_checkout($this->pdo, slowsunday_game('fishus'), $install);

        $this->assertStringStartsWith(slowsunday_site_url() . '/api/slowsunday/buy.php?c=', $url);
        $stmt = $this->pdo->prepare('SELECT * FROM slowsunday_checkouts WHERE session_id = ?');
        $stmt->execute([$this->sessionBehind($url)]);
        $row = $stmt->fetch();
        $this->assertSame('fishus', $row['game']);
        $this->assertSame('sandbox', $row['environment']);
        $this->assertSame('open', $row['status']);
        $this->assertSame(hash('sha256', $install), $row['install_hash']);
    }

    public function test_checkout_without_stripe_is_unavailable(): void
    {
        $this->stripeDown = true;
        $this->expectException(SlowSundayUnavailable::class);
        slowsunday_create_checkout($this->pdo, slowsunday_game('fishus'), $this->install());
    }

    public function test_the_same_paid_session_twice_makes_one_purchase_and_one_receipt(): void
    {
        $install = $this->install();
        $session = $this->payAtStripe('mosaicus', $install);

        $first = slowsunday_record_paid_session($this->pdo, $session);
        $second = slowsunday_record_paid_session($this->pdo, $session);

        $this->assertNotNull($first);
        $this->assertSame($first, $second);
        $this->assertSame(1, $this->countRows('SELECT COUNT(*) FROM slowsunday_purchases WHERE session_id = ?', [$session['id']]));
        $this->assertSame(1, $this->countRows('SELECT COUNT(*) FROM slowsunday_unlocks WHERE purchase_id = ?', [$first]));
        $this->assertCount(1, $this->mails);
        $this->assertSame('player@example.test', $this->mails[0]['to']);
        $this->assertTrue(slowsunday_install_owns($this->pdo, 'mosaicus', slowsunday_install_hash($install)));
    }

    public function test_status_counts_a_payment_before_the_webhook_and_the_webhook_sends_nothing_more(): void
    {
        $install = $this->install();
        $session = $this->payAtStripe('farmus', $install);

        $this->assertTrue(slowsunday_status($this->pdo, slowsunday_game('farmus'), $install));
        slowsunday_record_paid_session($this->pdo, $session);

        $this->assertCount(1, $this->mails);
        $this->assertSame(1, $this->countRows('SELECT COUNT(*) FROM slowsunday_purchases WHERE session_id = ?', [$session['id']]));
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM slowsunday_checkouts WHERE session_id = ? AND status = 'paid'", [$session['id']]));
    }

    public function test_status_stops_asking_stripe_once_paid(): void
    {
        $install = $this->install();
        $this->payAtStripe('farmus', $install);
        slowsunday_status($this->pdo, slowsunday_game('farmus'), $install);
        $asked = $this->retrieves;

        $this->assertTrue(slowsunday_status($this->pdo, slowsunday_game('farmus'), $install));
        $this->assertSame($asked, $this->retrieves);
    }

    public function test_an_unpaid_checkout_is_not_owned_and_another_copy_owns_nothing(): void
    {
        $install = $this->install();
        slowsunday_create_checkout($this->pdo, slowsunday_game('fishus'), $install);
        $this->assertFalse(slowsunday_status($this->pdo, slowsunday_game('fishus'), $install));

        $this->payAtStripe('legionus', $install);
        $this->assertFalse(slowsunday_status($this->pdo, slowsunday_game('legionus'), $this->install()));
        $this->assertFalse(slowsunday_status($this->pdo, slowsunday_game('fishus'), $install));
        $this->assertCount(0, $this->mails);
    }

    public function test_an_expired_checkout_is_marked_and_no_longer_asked_about(): void
    {
        $install = $this->install();
        $url = slowsunday_create_checkout($this->pdo, slowsunday_game('fishus'), $install);
        $id = $this->sessionBehind($url);
        $this->sessions[$id]['status'] = 'expired';

        $this->assertFalse(slowsunday_status($this->pdo, slowsunday_game('fishus'), $install));
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM slowsunday_checkouts WHERE session_id = ? AND status = 'expired'", [$id]));
    }

    public function test_a_checkout_older_than_a_day_is_not_asked_about(): void
    {
        $install = $this->install();
        $session = $this->payAtStripe('fishus', $install);
        $this->pdo->prepare('UPDATE slowsunday_checkouts SET created_at = NOW() - INTERVAL 25 HOUR WHERE session_id = ?')->execute([$session['id']]);

        $this->assertFalse(slowsunday_status($this->pdo, slowsunday_game('fishus'), $install));
        $this->assertSame(0, $this->retrieves);
    }

    public function test_status_is_unavailable_rather_than_not_owned_when_stripe_cannot_be_asked(): void
    {
        $install = $this->install();
        $this->payAtStripe('fishus', $install);
        $this->stripeDown = true;

        $this->expectException(SlowSundayUnavailable::class);
        slowsunday_status($this->pdo, slowsunday_game('fishus'), $install);
    }

    public function test_a_session_from_the_other_environment_or_unpaid_is_ignored(): void
    {
        $session = $this->payAtStripe('fishus', $this->install());

        $other = $session;
        $other['metadata']['environment'] = 'production';
        $this->assertNull(slowsunday_record_paid_session($this->pdo, $other));

        $unpaid = $session;
        $unpaid['payment_status'] = 'unpaid';
        $this->assertNull(slowsunday_record_paid_session($this->pdo, $unpaid));

        $live = $session;
        $live['livemode'] = true;
        $this->assertNull(slowsunday_record_paid_session($this->pdo, $live));

        $this->assertSame(0, $this->countRows('SELECT COUNT(*) FROM slowsunday_purchases WHERE session_id = ?', [$session['id']]));
        $this->assertCount(0, $this->mails);
    }

    public function test_a_paid_session_with_an_unusable_email_still_unlocks_without_a_receipt(): void
    {
        $install = $this->install();
        $session = $this->payAtStripe('fishus', $install, 'Not An Address');

        $id = slowsunday_record_paid_session($this->pdo, $session);

        $this->assertNotNull($id);
        $this->assertTrue(slowsunday_status($this->pdo, slowsunday_game('fishus'), $install));
        $this->assertSame(1, $this->countRows('SELECT COUNT(*) FROM slowsunday_purchases WHERE id = ? AND email = ?', [$id, 'Not An Address']));
        $this->assertCount(0, $this->mails);
        $this->assertFalse(slowsunday_receipt_pending($this->pdo, $id));
    }

    public function test_a_buyer_with_an_accented_email_gets_the_receipt(): void
    {
        $id = slowsunday_record_paid_session($this->pdo, $this->payAtStripe('fishus', $this->install(), 'José@Example.com'));

        $this->assertCount(1, $this->mails);
        $this->assertSame('josé@example.com', $this->mails[0]['to']);
        $this->assertFalse(slowsunday_receipt_pending($this->pdo, $id));
    }

    public function test_a_receipt_that_failed_to_send_goes_out_on_the_next_call(): void
    {
        $session = $this->payAtStripe('fishus', $this->install());

        $this->mailWorks = false;
        $id = slowsunday_record_paid_session($this->pdo, $session);
        $this->assertTrue(slowsunday_receipt_pending($this->pdo, $id));

        $this->mailWorks = true;
        slowsunday_record_paid_session($this->pdo, $session);
        slowsunday_record_paid_session($this->pdo, $session);
        $this->assertCount(1, $this->mails);
    }

    public function test_a_receipt_still_being_sent_reads_as_owed_so_the_webhook_asks_stripe_to_retry(): void
    {
        $session = $this->payAtStripe('fishus', $this->install());
        $this->mailWorks = false;
        $id = slowsunday_record_paid_session($this->pdo, $session);

        $owedWhileSending = null;
        slowsunday_mail_fake(function () use (&$owedWhileSending, $id): bool {
            $owedWhileSending = slowsunday_receipt_pending($this->pdo, $id);
            return false;
        });
        slowsunday_record_paid_session($this->pdo, $session);

        $this->assertTrue($owedWhileSending);
        $this->assertTrue(slowsunday_receipt_pending($this->pdo, $id));
    }

    public function test_a_receipt_another_call_is_sending_is_not_sent_twice_and_goes_out_after_it_fails(): void
    {
        $session = $this->payAtStripe('fishus', $this->install());
        $this->mailWorks = false;
        $id = slowsunday_record_paid_session($this->pdo, $session);
        $this->mailWorks = true;

        $other = $this->otherConnection();
        $this->assertSame('1', (string) $other->query("SELECT GET_LOCK('slowsunday_receipt_$id', 0)")->fetchColumn());
        try {
            slowsunday_record_paid_session($this->pdo, $session);
            $this->assertCount(0, $this->mails);
            $this->assertTrue(slowsunday_receipt_pending($this->pdo, $id));
        } finally {
            $other->query("SELECT RELEASE_LOCK('slowsunday_receipt_$id')")->fetchColumn();
        }

        slowsunday_record_paid_session($this->pdo, $session);
        $this->assertCount(1, $this->mails);
        $this->assertFalse(slowsunday_receipt_pending($this->pdo, $id));
    }

    public function test_the_receipt_gives_what_was_paid_and_how_to_restore(): void
    {
        $session = $this->payAtStripe('mosaicus', $this->install());
        $session['amount_total'] = 362;
        $session['currency'] = 'usd';
        slowsunday_record_paid_session($this->pdo, $session);

        $mail = $this->mails[0];
        // The receipt dates the purchase by the database's clock, which can already be on another day than PHP's.
        $createdAt = $this->pdo->query('SELECT created_at FROM slowsunday_purchases ORDER BY id DESC LIMIT 1')->fetchColumn();
        $this->assertSame('Your copy of Mosaicus Maximus', $mail['subject']);
        foreach ([$mail['text'], $mail['html']] as $body) {
            $this->assertStringContainsString('3.62 USD', $body);
            $this->assertStringContainsString($session['payment_intent'], $body);
            $this->assertStringContainsString(date('F j, Y', strtotime((string) $createdAt)), $body);
            $this->assertStringContainsString('Restore purchase', $body);
            $this->assertStringContainsString('/download/mosaicus/windows', $body);
            $this->assertStringContainsString('/download/mosaicus/mac', $body);
            $this->assertStringContainsString('/download/mosaicus/linux', $body);
        }
    }

    public function test_a_full_refund_locks_every_copy_and_a_partial_one_does_not(): void
    {
        $install = $this->install();
        $session = $this->payAtStripe('legionus', $install);
        slowsunday_record_paid_session($this->pdo, $session);
        $game = slowsunday_game('legionus');

        $this->assertSame(0, slowsunday_record_refund($this->pdo, ['payment_intent' => $session['payment_intent'], 'livemode' => false, 'refunded' => false, 'amount_refunded' => 100]));
        $this->assertSame(0, slowsunday_record_refund($this->pdo, ['payment_intent' => $session['payment_intent'], 'livemode' => true, 'refunded' => true]));
        $this->assertTrue(slowsunday_status($this->pdo, $game, $install));

        $this->assertSame(1, slowsunday_record_refund($this->pdo, ['payment_intent' => $session['payment_intent'], 'livemode' => false, 'refunded' => true]));
        $this->assertFalse(slowsunday_status($this->pdo, $game, $install));
        $this->assertSame([], slowsunday_purchases_for_email($this->pdo, 'player@example.test'));
    }

    public function test_a_lost_dispute_locks_every_copy_the_purchase_unlocked_however_often_it_comes(): void
    {
        $install = $this->install();
        $session = $this->payAtStripe('fishus', $install);
        slowsunday_record_paid_session($this->pdo, $session);
        $dispute = $this->disputeOf($session, 'lost');

        $this->assertTrue(slowsunday_record_lost_dispute($this->pdo, $dispute));
        $this->assertTrue(slowsunday_record_lost_dispute($this->pdo, $dispute));
        $this->assertFalse(slowsunday_status($this->pdo, slowsunday_game('fishus'), $install));
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM slowsunday_purchases WHERE session_id = ? AND status = 'refunded' AND refunded_at IS NOT NULL", [$session['id']]));
    }

    public function test_a_dispute_still_open_won_or_only_a_warning_changes_nothing(): void
    {
        $install = $this->install();
        $session = $this->payAtStripe('fishus', $install);
        slowsunday_record_paid_session($this->pdo, $session);

        foreach (['warning_needs_response', 'warning_under_review', 'warning_closed', 'needs_response', 'under_review', 'won'] as $status) {
            $this->assertFalse(slowsunday_record_lost_dispute($this->pdo, $this->disputeOf($session, $status)));
        }
        $this->assertTrue(slowsunday_status($this->pdo, slowsunday_game('fishus'), $install));
    }

    public function test_a_lost_dispute_from_the_other_mode_changes_nothing(): void
    {
        $install = $this->install();
        $session = $this->payAtStripe('fishus', $install);
        slowsunday_record_paid_session($this->pdo, $session);

        $this->assertFalse(slowsunday_record_lost_dispute($this->pdo, $this->disputeOf($session, 'lost', true)));
        $dispute = $this->disputeOf($session, 'lost');
        $this->charges[$dispute['charge']]['livemode'] = true;
        slowsunday_record_lost_dispute($this->pdo, $dispute);

        $this->assertTrue(slowsunday_status($this->pdo, slowsunday_game('fishus'), $install));
    }

    public function test_a_lost_dispute_whose_charge_stripe_cannot_give_is_left_for_the_webhook_retry(): void
    {
        $install = $this->install();
        $session = $this->payAtStripe('fishus', $install);
        slowsunday_record_paid_session($this->pdo, $session);
        $dispute = $this->disputeOf($session, 'lost');
        unset($this->charges[$dispute['charge']]);

        try {
            slowsunday_record_lost_dispute($this->pdo, $dispute);
            $this->fail('A charge Stripe could not give must fail the webhook so Stripe retries it.');
        } catch (SlowSundayUnavailable) {
        }
        $this->assertTrue(slowsunday_status($this->pdo, slowsunday_game('fishus'), $install));
    }
}
