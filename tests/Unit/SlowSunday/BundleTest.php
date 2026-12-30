<?php
declare(strict_types=1);

namespace Tests\Unit\SlowSunday;

require_once PROJECT_ROOT . '/slowsunday/lib/bundle.php';

final class BundleTest extends StoreTestCase
{
    private array $created = [];

    protected function setUp(): void
    {
        parent::setUp();
        // The base stand-in keeps the Checkout Session, and this copy keeps the parameters it was opened with.
        $base = $GLOBALS['slowsunday_stripe_fake'];
        slowsunday_stripe_fake(function (string $op, mixed $arg) use ($base): ?array {
            if ($op === 'create') {
                $this->created[] = $arg;
            }
            return $base($op, $arg);
        });
    }

    /**
     * Opens a bundle checkout and has the buyer pay it at Stripe.
     */
    private function payBundle(string $email = 'Buyer@Example.test', int $amount = 2499, string $currency = 'cad'): array
    {
        $url = slowsunday_create_bundle_checkout($this->pdo, 'tiktok');
        $id = substr($url, strrpos($url, '/') + 1);
        $this->sessions[$id] = array_merge($this->sessions[$id], [
            'status' => 'complete',
            'payment_status' => 'paid',
            'customer_details' => ['email' => $email],
            'payment_intent' => 'pi_test_' . bin2hex(random_bytes(6)),
            'amount_total' => $amount,
            'currency' => $currency,
        ]);
        return $this->sessions[$id];
    }

    private function rows(string $sessionId): array
    {
        $stmt = $this->pdo->prepare('SELECT game, amount_minor, currency, status, kind, email FROM slowsunday_purchases WHERE session_id = ? ORDER BY id');
        $stmt->execute([$sessionId]);
        return $stmt->fetchAll();
    }

    public function test_the_checkout_sells_the_bundle_at_its_price_and_remembers_the_session(): void
    {
        $url = slowsunday_create_bundle_checkout($this->pdo, 'tiktok');
        $params = $this->created[0];
        $item = $params['line_items'][0]['price_data'];

        $this->assertSame('payment', $params['mode']);
        $this->assertSame(2499, $item['unit_amount']);
        $this->assertSame('cad', $item['currency']);
        $this->assertSame('The Maximus Bundle', $item['product_data']['name']);
        $this->assertSame('All four games: Farmus Maximus, Fishus Maximus, Mosaicus Maximus and Legionus Maximus.', $item['product_data']['description']);
        $this->assertSame('txcd_10201000', $item['product_data']['tax_code']);
        $this->assertSame('if_required', $params['customer_creation']);
        $this->assertSame(['enabled' => true], $params['managed_payments']);
        $this->assertSame(['bundle' => 'maximus', 'environment' => 'sandbox', 'from' => 'tiktok'], $params['metadata']);
        $this->assertSame($params['metadata'], $params['payment_intent_data']['metadata']);
        $this->assertSame(slowsunday_site_url() . '/thanks/?bundle={CHECKOUT_SESSION_ID}', $params['success_url']);
        $this->assertSame(slowsunday_site_url() . '/#bundle', $params['cancel_url']);

        $id = substr($url, strrpos($url, '/') + 1);
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM slowsunday_checkouts WHERE session_id = ? AND game = 'maximus' AND status = 'open'", [$id]));
        $this->assertSame('waiting', slowsunday_bundle_status($this->pdo, $id));
    }

    public function test_a_from_that_is_not_a_tag_is_left_out(): void
    {
        $this->assertSame('', slowsunday_bundle_from('<script>'));
        $this->assertSame('', slowsunday_bundle_from(str_repeat('a', 31)));
        $this->assertSame('', slowsunday_bundle_from(['x']));
        $this->assertSame('home-page_2', slowsunday_bundle_from('home-page_2'));
        slowsunday_create_bundle_checkout($this->pdo);
        $this->assertArrayNotHasKey('from', $this->created[0]['metadata']);
    }

    public function test_the_bundle_price_is_less_than_the_four_games(): void
    {
        $list = array_sum(array_column(slowsunday_bundle_games(), 'price_cents'));
        $this->assertSame(3296, $list);
        $this->assertSame(2499, SLOWSUNDAY_BUNDLE['price_cents']);
        $this->assertSame(array_keys(SLOWSUNDAY_GAMES), SLOWSUNDAY_BUNDLE['games']);
    }

    public function test_the_amount_splits_by_list_price_with_the_remainder_on_the_last(): void
    {
        $this->assertSame(['farmus' => 378, 'fishus' => 757, 'mosaicus' => 378, 'legionus' => 986], slowsunday_bundle_split(2499));
        foreach ([0, 1, 7, 1823, 2499, 28350, 999999] as $amount) {
            $shares = slowsunday_bundle_split($amount);
            $this->assertSame($amount, array_sum($shares));
            $this->assertSame(SLOWSUNDAY_BUNDLE['games'], array_keys($shares));
        }
    }

    public function test_a_paid_bundle_is_recorded_once_as_four_purchases_with_one_receipt(): void
    {
        $session = $this->payBundle();

        $first = slowsunday_record_paid_bundle($this->pdo, $session);
        $this->assertSame('paid', slowsunday_bundle_status($this->pdo, $session['id']));
        $again = slowsunday_record_paid_bundle($this->pdo, $session);

        $this->assertNotNull($first);
        $this->assertSame($first, $again);
        $rows = $this->rows($session['id']);
        $this->assertSame(['farmus', 'fishus', 'mosaicus', 'legionus'], array_column($rows, 'game'));
        $this->assertSame([378, 757, 378, 986], array_map('intval', array_column($rows, 'amount_minor')));
        $this->assertSame(['paid'], array_values(array_unique(array_column($rows, 'status'))));
        $this->assertSame(['sale'], array_values(array_unique(array_column($rows, 'kind'))));
        $this->assertSame(['buyer@example.test'], array_values(array_unique(array_column($rows, 'email'))));
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM slowsunday_checkouts WHERE session_id = ? AND status = 'paid'", [$session['id']]));
        $this->assertFalse(slowsunday_receipt_pending($this->pdo, $first));

        $this->assertCount(1, $this->mails);
        $mail = $this->mails[0];
        $this->assertSame('buyer@example.test', $mail['to']);
        $this->assertSame('Your Maximus Bundle', $mail['subject']);
        foreach ([$mail['text'], $mail['html']] as $body) {
            $this->assertStringContainsString('24.99 CAD', $body);
            $this->assertStringContainsString($session['payment_intent'], $body);
            $this->assertStringContainsString('Restore purchase', $body);
            foreach (SLOWSUNDAY_BUNDLE['games'] as $id) {
                $this->assertStringContainsString(SLOWSUNDAY_GAMES[$id]['name'], $body);
                $this->assertStringContainsString("/download/$id/windows", $body);
                $this->assertStringContainsString("/download/$id/mac", $body);
                $this->assertStringContainsString("/download/$id/linux", $body);
            }
        }
    }

    public function test_bundle_status_asks_stripe_and_records_before_the_webhook(): void
    {
        $session = $this->payBundle('buyer@example.test', 1823, 'usd');

        $this->assertSame('paid', slowsunday_bundle_status($this->pdo, $session['id']));
        slowsunday_record_paid_bundle($this->pdo, $session);

        $this->assertCount(1, $this->mails);
        $this->assertCount(4, $this->rows($session['id']));
        $this->assertSame(1823, $this->countRows('SELECT SUM(amount_minor) FROM slowsunday_purchases WHERE session_id = ?', [$session['id']]));
        $this->assertStringContainsString('18.23 USD', $this->mails[0]['text']);
    }

    public function test_bundle_status_waits_while_stripe_cannot_be_asked_and_knows_only_bundles(): void
    {
        $session = $this->payBundle();
        $this->stripeDown = true;
        $this->assertSame('waiting', slowsunday_bundle_status($this->pdo, $session['id']));
        $this->stripeDown = false;

        $game = $this->payAtStripe('fishus', $this->install());
        $this->assertNull(slowsunday_bundle_status($this->pdo, $game['id']));
        $this->assertNull(slowsunday_bundle_status($this->pdo, 'cs_test_unknown'));
        $this->assertNull(slowsunday_record_paid_bundle($this->pdo, $game));
        $this->assertNull(slowsunday_record_paid_session($this->pdo, $session));
    }

    public function test_an_expired_bundle_checkout_is_marked_and_no_longer_asked_about(): void
    {
        $url = slowsunday_create_bundle_checkout($this->pdo);
        $id = substr($url, strrpos($url, '/') + 1);
        $this->sessions[$id]['status'] = 'expired';

        $this->assertSame('waiting', slowsunday_bundle_status($this->pdo, $id));
        $asked = $this->retrieves;
        $this->assertSame('waiting', slowsunday_bundle_status($this->pdo, $id));
        $this->assertSame($asked, $this->retrieves);
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM slowsunday_checkouts WHERE session_id = ? AND status = 'expired'", [$id]));
    }

    public function test_a_bundle_from_the_other_environment_or_unpaid_is_ignored(): void
    {
        $session = $this->payBundle();

        $other = $session;
        $other['metadata']['environment'] = 'production';
        $unpaid = $session;
        $unpaid['payment_status'] = 'unpaid';
        $live = $session;
        $live['livemode'] = true;
        foreach ([$other, $unpaid, $live] as $wrong) {
            $this->assertNull(slowsunday_record_paid_bundle($this->pdo, $wrong));
        }
        $this->assertSame([], $this->rows($session['id']));
        $this->assertCount(0, $this->mails);
    }

    public function test_a_receipt_that_failed_to_send_goes_out_on_the_next_call(): void
    {
        $session = $this->payBundle();

        $this->mailWorks = false;
        $id = slowsunday_record_paid_bundle($this->pdo, $session);
        $this->assertTrue(slowsunday_receipt_pending($this->pdo, $id));

        $this->mailWorks = true;
        slowsunday_record_paid_bundle($this->pdo, $session);
        slowsunday_record_paid_bundle($this->pdo, $session);
        $this->assertCount(1, $this->mails);
        $this->assertSame(4, $this->countRows('SELECT COUNT(*) FROM slowsunday_purchases WHERE session_id = ? AND receipt_sent_at IS NOT NULL', [$session['id']]));
    }

    public function test_a_bundle_receipt_still_being_sent_reads_as_owed_on_all_four(): void
    {
        $session = $this->payBundle();
        $this->mailWorks = false;
        $id = slowsunday_record_paid_bundle($this->pdo, $session);

        $sentWhileSending = null;
        slowsunday_mail_fake(function () use (&$sentWhileSending, $session): bool {
            $sentWhileSending = $this->countRows('SELECT COUNT(*) FROM slowsunday_purchases WHERE session_id = ? AND receipt_sent_at IS NOT NULL', [$session['id']]);
            return false;
        });
        slowsunday_record_paid_bundle($this->pdo, $session);

        $this->assertSame(0, $sentWhileSending);
        $this->assertTrue(slowsunday_receipt_pending($this->pdo, $id));
    }

    public function test_a_full_refund_marks_all_four_and_a_partial_one_none(): void
    {
        $session = $this->payBundle();
        slowsunday_record_paid_bundle($this->pdo, $session);

        $this->assertSame(0, slowsunday_record_refund($this->pdo, ['payment_intent' => $session['payment_intent'], 'livemode' => false, 'refunded' => false, 'amount_refunded' => 500]));
        $this->assertSame('paid', slowsunday_bundle_status($this->pdo, $session['id']));

        $this->assertSame(4, slowsunday_record_refund($this->pdo, ['payment_intent' => $session['payment_intent'], 'livemode' => false, 'refunded' => true]));
        $this->assertSame(['refunded'], array_values(array_unique(array_column($this->rows($session['id']), 'status'))));
        $this->assertSame('refunded', slowsunday_bundle_status($this->pdo, $session['id']));
        $this->assertSame([], slowsunday_purchases_for_email($this->pdo, 'buyer@example.test'));
    }

    public function test_restore_unlocks_every_game_of_the_bundle(): void
    {
        slowsunday_record_paid_bundle($this->pdo, $this->payBundle());
        $install = $this->install();

        foreach (SLOWSUNDAY_BUNDLE['games'] as $id) {
            $game = slowsunday_game($id);
            $this->assertFalse(slowsunday_status($this->pdo, $game, $install));
            $code = slowsunday_issue_restore_code($this->pdo, 'buyer@example.test');
            $this->assertSame('owned', slowsunday_restore($this->pdo, 'buyer@example.test', $code, $game, $install));
            $this->assertTrue(slowsunday_status($this->pdo, $game, $install));
        }
    }

    public function test_the_links_email_lists_each_game_as_its_share_of_the_bundle(): void
    {
        slowsunday_record_paid_bundle($this->pdo, $this->payBundle());
        $this->mails = [];

        $this->assertTrue(slowsunday_send_links('buyer@example.test', slowsunday_purchases_for_email($this->pdo, 'buyer@example.test')));
        $text = $this->mails[0]['text'];
        $this->assertStringContainsString('Paid: 9.86 CAD, its share of The Maximus Bundle', $text);
        foreach (SLOWSUNDAY_BUNDLE['games'] as $id) {
            $this->assertStringContainsString("/download/$id/windows", $text);
        }
    }

    public function test_a_single_game_sale_still_records_once_beside_a_bundle(): void
    {
        slowsunday_record_paid_bundle($this->pdo, $this->payBundle());
        $install = $this->install();
        $session = $this->payAtStripe('fishus', $install, 'buyer@example.test');

        $first = slowsunday_record_paid_session($this->pdo, $session);
        $this->assertSame($first, slowsunday_record_paid_session($this->pdo, $session));
        $this->assertSame(1, $this->countRows('SELECT COUNT(*) FROM slowsunday_purchases WHERE session_id = ?', [$session['id']]));
        $this->assertTrue(slowsunday_status($this->pdo, slowsunday_game('fishus'), $install));
    }
}
