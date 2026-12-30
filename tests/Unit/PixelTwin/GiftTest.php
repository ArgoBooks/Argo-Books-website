<?php
declare(strict_types=1);

namespace Tests\Unit\PixelTwin;

use Tests\Helpers\DatabaseTestCase;

require_once PROJECT_ROOT . '/pixeltwin/lib/gifts.php';

final class GiftTest extends DatabaseTestCase
{
    private mixed $savedAppEnv;
    private string $friend;
    private string $buyer;
    /** @var array<string, array> Checkout Sessions Stripe knows, by id. */
    private array $sessions = [];
    private array $creates = [];
    private array $mails = [];
    private bool $stripeDown = false;
    private bool $mailDown = false;
    private int $retrieves = 0;
    /** @var array<string, array> Charges Stripe knows, by id. */
    private array $charges = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedAppEnv = $_ENV['APP_ENV'] ?? null;
        $_ENV['APP_ENV'] = 'sandbox';
        $this->friend = hash('sha256', 'friend-key');
        $this->buyer = hash('sha256', 'buyer-key');

        slowsunday_stripe_fake(function (string $op, mixed $arg): ?array {
            if ($this->stripeDown) {
                return null;
            }
            if ($op === 'create') {
                $this->creates[] = $arg;
                $id = 'cs_test_' . bin2hex(random_bytes(8));
                $this->sessions[$id] = [
                    'id' => $id, 'status' => 'open', 'payment_status' => 'unpaid', 'livemode' => false,
                    'metadata' => $arg['metadata'], 'url' => 'https://checkout.stripe.com/c/pay/' . $id,
                    'amount_total' => $arg['line_items'][0]['price_data']['unit_amount'], 'currency' => 'cad',
                ];
                return ['id' => $id, 'url' => $this->sessions[$id]['url']];
            }
            if ($op === 'charge') {
                return $this->charges[$arg] ?? null;
            }
            $this->retrieves++;
            return $this->sessions[$arg] ?? null;
        });
        slowsunday_mail_fake(function (string $to, string $subject, string $html, string $text): bool {
            $this->mails[] = compact('to', 'subject', 'html', 'text');
            return !$this->mailDown;
        });
    }

    protected function tearDown(): void
    {
        slowsunday_stripe_fake(null);
        slowsunday_mail_fake(null);
        if ($this->savedAppEnv === null) {
            unset($_ENV['APP_ENV']);
        } else {
            $_ENV['APP_ENV'] = $this->savedAppEnv;
        }
        parent::tearDown();
    }

    /** Opens a gift checkout and returns its Checkout Session id. */
    private function open(int $pets = 1): string
    {
        $url = pixeltwin_create_gift_checkout($this->pdo, $pets);
        return substr($url, strrpos($url, '/') + 1);
    }

    private function pay(string $sessionId, string $email = 'Giver@Example.test'): array
    {
        $this->sessions[$sessionId] = array_merge($this->sessions[$sessionId], [
            'status' => 'complete', 'payment_status' => 'paid', 'customer_details' => ['email' => $email],
        ]);
        return $this->sessions[$sessionId];
    }

    /** Opens, pays and records a gift, and returns its code as typed. */
    private function paidCode(int $pets = 1): string
    {
        $gift = pixeltwin_record_gift_payment($this->pdo, $this->pay($this->open($pets)));
        return pixeltwin_format_gift_code($gift['code']);
    }

    private function gift(string $sessionId): array
    {
        return pixeltwin_gift_by_session($this->pdo, $sessionId);
    }

    private function refund(string $sessionId): void
    {
        pixeltwin_record_gift_refund($this->pdo, [
            'refunded' => true, 'livemode' => false, 'metadata' => $this->sessions[$sessionId]['metadata'],
        ]);
    }

    private function makeOrder(string $player, string $status = 'checked'): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO pixeltwin_orders (environment, steam_id, status, species, short_name, description, last_used_at)
             VALUES ('sandbox', ?, ?, 'dog', 'brown dog', 'A brown dog.', NOW())"
        );
        $stmt->execute([$player, $status]);
        return (int) $this->pdo->lastInsertId();
    }

    private function order(int $id): array
    {
        return $this->pdo->query('SELECT * FROM pixeltwin_orders WHERE id = ' . $id)->fetch();
    }

    public function test_a_gift_opens_a_checkout_page_at_the_photo_pet_prices(): void
    {
        $one = $this->open(1);
        $three = $this->open(3);

        $this->assertSame(299, $this->creates[0]['line_items'][0]['price_data']['unit_amount']);
        $this->assertSame(699, $this->creates[1]['line_items'][0]['price_data']['unit_amount']);
        $this->assertSame('cad', $this->creates[0]['line_items'][0]['price_data']['currency']);
        $this->assertSame('sandbox', $this->creates[0]['metadata']['environment']);
        $this->assertSame((string) $this->gift($one)['id'], $this->creates[0]['metadata']['pixeltwin_gift']);
        $this->assertSame($this->creates[0]['metadata'], $this->creates[0]['payment_intent_data']['metadata']);
        $this->assertStringEndsWith('/thanks/gift/?session={CHECKOUT_SESSION_ID}', $this->creates[0]['success_url']);
        $this->assertSame('open', $this->gift($one)['status']);
        $this->assertSame(3, (int) $this->gift($three)['pets']);
        $this->assertNull($this->gift($one)['code']);
    }

    public function test_stripe_down_leaves_no_open_gift(): void
    {
        $this->stripeDown = true;
        try {
            pixeltwin_create_gift_checkout($this->pdo, 1);
            $this->fail('Stripe was down');
        } catch (\SlowSundayUnavailable) {
        }
        $open = $this->pdo->query("SELECT COUNT(*) FROM pixeltwin_gifts WHERE status = 'open' AND stripe_session_id IS NULL")->fetchColumn();
        $this->assertSame(0, (int) $open);
    }

    public function test_a_paid_gift_gets_one_code_and_one_email_however_often_it_is_recorded(): void
    {
        $session = $this->pay($this->open(3));
        $first = pixeltwin_record_gift_payment($this->pdo, $session);
        $second = pixeltwin_record_gift_payment($this->pdo, $session);

        $this->assertSame('paid', $first['status']);
        $this->assertMatchesRegularExpression('/^[23456789ABCDEFGHJKLMNPQRSTUVWXYZ]{12}$/', $first['code']);
        $this->assertSame($first['code'], $second['code']);
        $this->assertSame('giver@example.test', $first['email']);
        $this->assertSame(699, (int) $first['amount_cents']);
        $this->assertCount(1, $this->mails);
        $this->assertSame('giver@example.test', $this->mails[0]['to']);
        $this->assertStringContainsString(pixeltwin_format_gift_code($first['code']), $this->mails[0]['text']);
        $this->assertStringContainsString('three photo pets', $this->mails[0]['text']);
        $this->assertStringContainsString('/pixel-twin/', $this->mails[0]['text']);
    }

    public function test_a_failed_email_is_sent_again_by_the_cron(): void
    {
        $this->mailDown = true;
        $sessionId = $this->open();
        pixeltwin_record_gift_payment($this->pdo, $this->pay($sessionId));
        $this->assertNull($this->gift($sessionId)['email_sent_at']);

        $this->mailDown = false;
        pixeltwin_settle_open_gifts($this->pdo);
        $this->assertNotNull($this->gift($sessionId)['email_sent_at']);
        $this->assertCount(2, $this->mails);
    }

    public function test_a_session_from_the_wrong_mode_or_environment_makes_no_code(): void
    {
        $sessionId = $this->open();
        $paid = $this->pay($sessionId);
        $this->assertNull(pixeltwin_record_gift_payment($this->pdo, ['livemode' => true] + $paid));
        $this->assertNull(pixeltwin_record_gift_payment($this->pdo, array_replace_recursive($paid, ['metadata' => ['environment' => 'production']])));
        $this->assertNull(pixeltwin_record_gift_payment($this->pdo, ['payment_status' => 'unpaid'] + $paid));
        $this->assertNull($this->gift($sessionId)['code']);
    }

    public function test_the_thanks_page_asks_stripe_and_shows_the_code(): void
    {
        $sessionId = $this->open(3);
        $this->assertSame(['status' => 'waiting'], pixeltwin_gift_for_thanks($this->pdo, $sessionId));

        $this->pay($sessionId);
        $shown = pixeltwin_gift_for_thanks($this->pdo, $sessionId);
        $this->assertSame('paid', $shown['status']);
        $this->assertSame(3, $shown['pets']);
        $this->assertSame(pixeltwin_format_gift_code($this->gift($sessionId)['code']), $shown['code']);
        $this->assertNull(pixeltwin_gift_for_thanks($this->pdo, 'cs_test_unknown'));
    }

    public function test_the_thanks_page_waits_while_stripe_is_down(): void
    {
        $sessionId = $this->open();
        $this->pay($sessionId);
        $this->stripeDown = true;
        $this->assertSame(['status' => 'waiting'], pixeltwin_gift_for_thanks($this->pdo, $sessionId));
    }

    public function test_the_cron_gives_a_code_to_a_gift_the_webhook_missed(): void
    {
        $sessionId = $this->open();
        $this->pay($sessionId);
        $this->pdo->prepare('UPDATE pixeltwin_gifts SET created_at = NOW() - INTERVAL 10 MINUTE WHERE stripe_session_id = ?')->execute([$sessionId]);

        $counts = pixeltwin_settle_open_gifts($this->pdo);
        $this->assertSame(1, $counts['recovered']);
        $this->assertSame('paid', $this->gift($sessionId)['status']);
        $this->assertNotNull($this->gift($sessionId)['code']);
    }

    public function test_the_cron_expires_a_gift_checkout_left_unpaid(): void
    {
        $sessionId = $this->open();
        $this->sessions[$sessionId]['status'] = 'expired';
        $this->pdo->prepare('UPDATE pixeltwin_gifts SET created_at = NOW() - INTERVAL 1 DAY WHERE stripe_session_id = ?')->execute([$sessionId]);

        pixeltwin_settle_open_gifts($this->pdo);
        $this->assertSame('expired', $this->gift($sessionId)['status']);
    }

    public function test_the_cron_asks_stripe_about_a_capped_number_of_gift_checkouts_oldest_first(): void
    {
        $ids = [];
        for ($i = 0; $i <= PIXELTWIN_GIFT_CHECKS_PER_RUN; $i++) {
            $ids[] = $this->open();
        }
        // The first gift opened is made the newest, and each one after it a minute older.
        foreach ($ids as $i => $sessionId) {
            $this->pdo->prepare('UPDATE pixeltwin_gifts SET created_at = NOW() - INTERVAL ? MINUTE WHERE stripe_session_id = ?')->execute([10 + $i, $sessionId]);
            $this->sessions[$sessionId]['status'] = 'expired';
        }
        $newest = $ids[0];
        $this->sessions[$newest]['status'] = 'open';
        $this->pay($newest);

        $first = pixeltwin_settle_open_gifts($this->pdo);
        $this->assertSame(PIXELTWIN_GIFT_CHECKS_PER_RUN, $first['checked']);
        $this->assertSame(PIXELTWIN_GIFT_CHECKS_PER_RUN, $this->retrieves);
        $this->assertSame(PIXELTWIN_GIFT_CHECKS_PER_RUN, $first['expired']);
        $this->assertSame('open', $this->gift($newest)['status']);

        $second = pixeltwin_settle_open_gifts($this->pdo);
        $this->assertSame(1, $second['checked']);
        $this->assertSame(1, $second['recovered']);
        $this->assertSame('paid', $this->gift($newest)['status']);
    }

    public function test_the_cron_expires_a_gift_checkout_past_its_stripe_page_lifetime_without_asking(): void
    {
        $sessionId = $this->open();
        $this->pdo->prepare('UPDATE pixeltwin_gifts SET created_at = NOW() - INTERVAL 26 HOUR WHERE stripe_session_id = ?')->execute([$sessionId]);

        $counts = pixeltwin_settle_open_gifts($this->pdo);
        $this->assertSame(0, $this->retrieves);
        $this->assertSame(0, $counts['checked']);
        $this->assertSame('expired', $this->gift($sessionId)['status']);

        $this->assertNotNull(pixeltwin_record_gift_payment($this->pdo, $this->pay($sessionId)));
        $this->assertSame('paid', $this->gift($sessionId)['status']);
    }

    public function test_a_code_is_typed_in_any_case_with_or_without_dashes(): void
    {
        $this->assertSame('ABCD2345WXYZ', pixeltwin_normalize_gift_code(' abcd-2345 wxyz '));
        $this->assertNull(pixeltwin_normalize_gift_code('ABCD-2345-WXY'));
        $this->assertNull(pixeltwin_normalize_gift_code('ABCD-2345-WXY0'));
        $this->assertNull(pixeltwin_normalize_gift_code(12345));
    }

    public function test_redeeming_adds_one_pet_per_gifted_pet(): void
    {
        $code = $this->paidCode(3);
        $r = pixeltwin_redeem_gift($this->pdo, $this->friend, pixeltwin_normalize_gift_code($code));

        $this->assertSame('added', $r['result']);
        $this->assertSame(3, pixeltwin_web_credits($this->pdo, $this->friend));
        $emails = $this->pdo->query("SELECT COUNT(*) FROM pixeltwin_credits WHERE email IS NOT NULL AND steam_id = '{$this->friend}'")->fetchColumn();
        $this->assertSame(0, (int) $emails, "the buyer's email never follows the gift");
    }

    public function test_a_gifted_pet_pays_for_the_next_photo(): void
    {
        $code = $this->paidCode(1);
        pixeltwin_redeem_gift($this->pdo, $this->friend, pixeltwin_normalize_gift_code($code));
        $orderId = $this->makeOrder($this->friend);
        $pages = count($this->creates);

        $r = pixeltwin_buy_web($this->pdo, $this->friend, $orderId);
        $this->assertSame('paid', $r['body']['status']);
        $this->assertSame(0, $r['body']['credits']);
        $this->assertSame(PIXELTWIN_TRIES_PER_PURCHASE, (int) $this->order($orderId)['tries_left']);
        $this->assertNull($this->order($orderId)['email']);
        $this->assertCount($pages, $this->creates, 'no payment page opens');
    }

    public function test_a_wrong_code_adds_nothing(): void
    {
        $this->paidCode(1);
        $r = pixeltwin_redeem_gift($this->pdo, $this->friend, 'ABCDEFGHJKLM');
        $this->assertSame('wrong', $r['result']);
        $this->assertSame(0, pixeltwin_web_credits($this->pdo, $this->friend));
    }

    public function test_a_code_typed_twice_on_one_computer_adds_once(): void
    {
        $code = pixeltwin_normalize_gift_code($this->paidCode(3));
        pixeltwin_redeem_gift($this->pdo, $this->friend, $code);
        $again = pixeltwin_redeem_gift($this->pdo, $this->friend, $code);

        $this->assertSame('already', $again['result']);
        $this->assertSame(3, pixeltwin_web_credits($this->pdo, $this->friend));
    }

    public function test_a_code_typed_on_a_new_computer_brings_the_gift_along(): void
    {
        $code = pixeltwin_normalize_gift_code($this->paidCode(3));
        $newComputer = hash('sha256', 'friend-new-computer');
        pixeltwin_redeem_gift($this->pdo, $this->friend, $code);
        $inProgress = $this->makeOrder($this->friend);
        pixeltwin_buy_web($this->pdo, $this->friend, $inProgress);

        $r = pixeltwin_redeem_gift($this->pdo, $newComputer, $code);
        $this->assertSame('moved', $r['result']);
        $this->assertSame(1, $r['moved']);
        $this->assertSame($newComputer, $this->order($inProgress)['steam_id']);
        $this->assertSame(2, pixeltwin_web_credits($this->pdo, $newComputer));
        $this->assertSame(0, pixeltwin_web_credits($this->pdo, $this->friend));
    }

    public function test_a_code_from_the_other_environment_is_wrong_here(): void
    {
        $code = pixeltwin_normalize_gift_code($this->paidCode(1));
        $this->pdo->exec("UPDATE pixeltwin_gifts SET environment = 'production' WHERE code = '$code'");
        $this->assertSame('wrong', pixeltwin_redeem_gift($this->pdo, $this->friend, $code)['result']);
    }

    public function test_a_refunded_gift_not_yet_used_is_cancelled(): void
    {
        $sessionId = $this->open();
        $code = pixeltwin_record_gift_payment($this->pdo, $this->pay($sessionId))['code'];
        $this->refund($sessionId);

        $this->assertSame('cancelled', pixeltwin_redeem_gift($this->pdo, $this->friend, $code)['result']);
        $this->assertSame(0, pixeltwin_web_credits($this->pdo, $this->friend));
        $this->assertSame(['status' => 'refunded'], pixeltwin_gift_for_thanks($this->pdo, $sessionId));
    }

    public function test_a_refunded_gift_takes_back_the_pets_not_made_and_ends_unused_tries(): void
    {
        $sessionId = $this->open(3);
        $code = pixeltwin_record_gift_payment($this->pdo, $this->pay($sessionId))['code'];
        pixeltwin_redeem_gift($this->pdo, $this->friend, $code);
        $made = $this->makeOrder($this->friend);
        pixeltwin_buy_web($this->pdo, $this->friend, $made);

        $this->refund($sessionId);
        $this->assertSame(0, pixeltwin_web_credits($this->pdo, $this->friend));
        $this->assertSame(0, (int) $this->order($made)['tries_left']);
        $this->assertNotNull($this->order($made)['refunded_at']);
    }

    public function test_a_lost_dispute_cancels_a_gift_like_a_full_refund(): void
    {
        require_once PROJECT_ROOT . '/slowsunday/lib/refunds.php';
        $sessionId = $this->open();
        $code = pixeltwin_record_gift_payment($this->pdo, $this->pay($sessionId))['code'];
        $this->charges['ch_test_gift'] = ['id' => 'ch_test_gift', 'livemode' => false, 'refunded' => false, 'metadata' => $this->sessions[$sessionId]['metadata']];

        $this->assertFalse(slowsunday_record_lost_dispute($this->pdo, ['charge' => 'ch_test_gift', 'status' => 'under_review', 'livemode' => false]));
        $this->assertSame(['status' => 'paid', 'code' => pixeltwin_format_gift_code($code), 'pets' => 1], pixeltwin_gift_for_thanks($this->pdo, $sessionId));

        $this->assertTrue(slowsunday_record_lost_dispute($this->pdo, ['charge' => 'ch_test_gift', 'status' => 'lost', 'livemode' => false]));
        $this->assertSame('cancelled', pixeltwin_redeem_gift($this->pdo, $this->friend, $code)['result']);
        $this->assertSame(['status' => 'refunded'], pixeltwin_gift_for_thanks($this->pdo, $sessionId));
    }

    public function test_a_partial_refund_changes_nothing(): void
    {
        $sessionId = $this->open();
        $code = pixeltwin_record_gift_payment($this->pdo, $this->pay($sessionId))['code'];
        pixeltwin_record_gift_refund($this->pdo, ['refunded' => false, 'livemode' => false, 'metadata' => $this->sessions[$sessionId]['metadata']]);
        $this->assertSame('added', pixeltwin_redeem_gift($this->pdo, $this->friend, $code)['result']);
    }

    public function test_restoring_by_the_buyers_email_never_moves_the_friends_gift(): void
    {
        require_once PROJECT_ROOT . '/pixeltwin/lib/recovery.php';
        $code = pixeltwin_normalize_gift_code($this->paidCode(3));
        pixeltwin_redeem_gift($this->pdo, $this->friend, $code);

        $this->assertFalse(pixeltwin_has_pets_to_recover($this->pdo, 'giver@example.test'));
        $this->pdo->prepare('UPDATE pixeltwin_credits SET steam_id = ? WHERE environment = ? AND email = ?')
            ->execute([$this->buyer, 'sandbox', 'giver@example.test']);
        $this->assertSame(3, pixeltwin_web_credits($this->pdo, $this->friend));
    }
}
