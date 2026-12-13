<?php
declare(strict_types=1);

namespace Tests\Unit\PixelTwin;

use Tests\Helpers\DatabaseTestCase;

require_once PROJECT_ROOT . '/pixeltwin/lib/web_txn.php';

final class WebPurchaseTest extends DatabaseTestCase
{
    private const STEAM_ID = '76561198000000042';
    private const WEB_POLL_EVERY = 3;

    private mixed $savedAppEnv;
    private string $player;
    /** @var array<string, array> Checkout Sessions Stripe knows, by id. */
    private array $sessions = [];
    private array $creates = [];
    private array $expires = [];
    private bool $stripeDown = false;
    private ?\Closure $duringCreate = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedAppEnv = $_ENV['APP_ENV'] ?? null;
        $_ENV['APP_ENV'] = 'sandbox';
        $this->player = hash('sha256', 'web-player-key');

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
                if ($this->duringCreate !== null) {
                    ($this->duringCreate)();
                }
                return ['id' => $id, 'url' => $this->sessions[$id]['url']];
            }
            if ($op === 'expire') {
                $this->expires[] = $arg;
                $session = $this->sessions[$arg] ?? null;
                if ($session === null || $session['status'] !== 'open') {
                    return null;
                }
                $this->sessions[$arg]['status'] = 'expired';
                return $this->sessions[$arg];
            }
            return $this->sessions[$arg] ?? null;
        });
    }

    protected function tearDown(): void
    {
        slowsunday_stripe_fake(null);
        if ($this->savedAppEnv === null) {
            unset($_ENV['APP_ENV']);
        } else {
            $_ENV['APP_ENV'] = $this->savedAppEnv;
        }
        parent::tearDown();
    }

    private function makeOrder(string $player, string $status = 'checked'): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO pixeltwin_orders (environment, steam_id, status, species, short_name, description, last_used_at)
             VALUES ('sandbox', ?, ?, 'dog', 'brown dog', 'A brown dog.', '2020-01-01 00:00:00')"
        );
        $stmt->execute([$player, $status]);
        return (int) $this->pdo->lastInsertId();
    }

    private function row(int $id): array
    {
        return $this->pdo->query('SELECT * FROM pixeltwin_orders WHERE id = ' . $id)->fetch();
    }

    private function pay(string $sessionId, string $email = 'Buyer@Example.test'): void
    {
        $this->sessions[$sessionId] = array_merge($this->sessions[$sessionId], [
            'status' => 'complete', 'payment_status' => 'paid', 'customer_details' => ['email' => $email],
        ]);
    }

    private function sessionIdOf(array $buy): string
    {
        return substr($buy['body']['checkoutUrl'], strrpos($buy['body']['checkoutUrl'], '/') + 1);
    }

    public function test_buy_opens_a_checkout_page_for_the_order(): void
    {
        $id = $this->makeOrder($this->player);
        $r = pixeltwin_buy_web($this->pdo, $this->player, $id);

        $this->assertSame(200, $r['status']);
        $this->assertSame('paying', $r['body']['status']);
        $sessionId = $this->sessionIdOf($r);
        $this->assertSame($this->sessions[$sessionId]['url'], $r['body']['checkoutUrl']);
        $row = $this->row($id);
        $this->assertSame('paying', $row['status']);
        $this->assertSame($sessionId, $row['stripe_session_id']);

        $params = $this->creates[0];
        $item = $params['line_items'][0]['price_data'];
        $this->assertSame(299, $item['unit_amount']);
        $this->assertSame('cad', $item['currency']);
        $this->assertSame('Pixel Twin photo pet (3 tries)', $item['product_data']['name']);
        $this->assertSame('txcd_10201000', $item['product_data']['tax_code']);
        $this->assertSame((string) $id, $params['metadata']['pixeltwin_order']);
        $this->assertSame((string) $id, $params['payment_intent_data']['metadata']['pixeltwin_order']);
    }

    private function credits(string $player): int
    {
        return pixeltwin_web_credits($this->pdo, $player);
    }

    private function paidPack(string $email = 'Buyer@Example.test'): int
    {
        $id = $this->makeOrder($this->player);
        $sessionId = $this->sessionIdOf(pixeltwin_buy_web($this->pdo, $this->player, $id, true));
        $this->pay($sessionId, $email);
        $this->assertTrue(pixeltwin_record_stripe_payment($this->pdo, $this->sessions[$sessionId]));
        return $id;
    }

    public function test_a_pack_opens_a_checkout_page_for_three_pets(): void
    {
        $id = $this->makeOrder($this->player);
        $r = pixeltwin_buy_web($this->pdo, $this->player, $id, true);

        $this->assertSame('paying', $r['body']['status']);
        $params = $this->creates[0];
        $item = $params['line_items'][0]['price_data'];
        $this->assertSame(699, $item['unit_amount']);
        $this->assertSame('cad', $item['currency']);
        $this->assertSame('Pixel Twin photo pets, pack of 3 (3 tries each)', $item['product_data']['name']);
        $this->assertSame('txcd_10201000', $item['product_data']['tax_code']);
        $this->assertSame('3', $params['metadata']['pixeltwin_pack']);
        $this->assertSame('3', $params['payment_intent_data']['metadata']['pixeltwin_pack']);
        $this->assertArrayNotHasKey('pixeltwin_pack', pixeltwin_web_checkout_params($id)['metadata']);
    }

    public function test_a_paid_pack_leaves_two_pets_to_make(): void
    {
        $id = $this->paidPack();

        $row = $this->row($id);
        $this->assertSame('paid', $row['status']);
        $this->assertSame(3, (int) $row['tries_left']);
        $this->assertSame(699, (int) $row['amount_cents']);
        $this->assertSame(2, $this->credits($this->player));
        $state = pixeltwin_web_state($this->pdo, $this->player, $id);
        $this->assertSame(2, $state['body']['credits']);

        $sessionId = $row['stripe_session_id'];
        $this->assertTrue(pixeltwin_record_stripe_payment($this->pdo, $this->sessions[$sessionId]));
        $this->assertSame(2, $this->credits($this->player), 'recording the payment again adds no pets');
    }

    public function test_a_single_pet_leaves_none_to_make(): void
    {
        $id = $this->makeOrder($this->player);
        $sessionId = $this->sessionIdOf(pixeltwin_buy_web($this->pdo, $this->player, $id));
        $this->pay($sessionId);
        $this->assertTrue(pixeltwin_record_stripe_payment($this->pdo, $this->sessions[$sessionId]));

        $this->assertSame(0, $this->credits($this->player));
        $this->assertSame(0, pixeltwin_web_state($this->pdo, $this->player, $id)['body']['credits']);
    }

    public function test_the_next_photos_are_paid_from_the_pack_without_a_payment_page(): void
    {
        $this->paidPack();
        $second = $this->makeOrder($this->player);
        $third = $this->makeOrder($this->player);
        $fourth = $this->makeOrder($this->player);

        $r = pixeltwin_buy_web($this->pdo, $this->player, $second);
        $this->assertSame(200, $r['status']);
        $this->assertSame('paid', $r['body']['status']);
        $this->assertSame(3, $r['body']['order']['triesLeft']);
        $this->assertSame(1, $r['body']['credits']);
        $row = $this->row($second);
        $this->assertSame('buyer@example.test', $row['email'], 'the pet comes back with the email the pack was paid with');
        $this->assertNull($row['amount_cents']);
        $this->assertNull($row['stripe_session_id']);

        $this->assertSame(0, pixeltwin_buy_web($this->pdo, $this->player, $third, true)['body']['credits'], 'a pet left over is used even when a pack is asked for');
        $this->assertCount(1, $this->creates);

        $r = pixeltwin_buy_web($this->pdo, $this->player, $fourth);
        $this->assertSame('paying', $r['body']['status']);
        $this->assertCount(2, $this->creates);
    }

    public function test_a_pack_belongs_to_the_player_who_bought_it(): void
    {
        $this->paidPack();
        $other = hash('sha256', 'other-web-player');
        $id = $this->makeOrder($other);

        $r = pixeltwin_buy_web($this->pdo, $other, $id);

        $this->assertSame('paying', $r['body']['status']);
        $this->assertSame(2, $this->credits($this->player));
    }

    public function test_a_refunded_pack_takes_back_the_pets_not_yet_made(): void
    {
        $pack = $this->paidPack();
        $made = $this->makeOrder($this->player);
        pixeltwin_buy_web($this->pdo, $this->player, $made);
        $this->pdo->exec("UPDATE pixeltwin_orders SET status = 'drawn', tries_left = 2 WHERE id = $made");
        $single = $this->makeOrder($this->player);
        $this->pdo->exec("UPDATE pixeltwin_orders SET status = 'paid', tries_left = 3 WHERE id = $single");

        pixeltwin_record_stripe_refund($this->pdo, [
            'refunded' => true, 'livemode' => false,
            'metadata' => ['pixeltwin_order' => (string) $pack, 'environment' => 'sandbox', 'pixeltwin_pack' => '3'],
        ]);

        $this->assertSame(0, $this->credits($this->player));
        $this->assertSame(0, (int) $this->row($pack)['tries_left']);
        $this->assertSame(0, (int) $this->row($made)['tries_left'], 'a pet made from the pack keeps its drawing but not its tries');
        $this->assertSame('drawn', $this->row($made)['status']);
        $this->assertSame(3, (int) $this->row($single)['tries_left'], 'a pet bought on its own is untouched');
        $next = $this->makeOrder($this->player);
        $this->assertSame('paying', pixeltwin_buy_web($this->pdo, $this->player, $next)['body']['status']);
    }

    public function test_buying_again_reuses_the_open_page(): void
    {
        $id = $this->makeOrder($this->player);
        $first = pixeltwin_buy_web($this->pdo, $this->player, $id);
        $second = pixeltwin_buy_web($this->pdo, $this->player, $id);

        $this->assertSame(200, $second['status']);
        $this->assertSame($first['body']['checkoutUrl'], $second['body']['checkoutUrl']);
        $this->assertCount(1, $this->creates);
    }

    public function test_buying_after_the_page_expired_opens_a_new_one(): void
    {
        $id = $this->makeOrder($this->player);
        $first = pixeltwin_buy_web($this->pdo, $this->player, $id);
        $this->sessions[$this->sessionIdOf($first)]['status'] = 'expired';

        $second = pixeltwin_buy_web($this->pdo, $this->player, $id);

        $this->assertSame(200, $second['status']);
        $this->assertSame('paying', $second['body']['status']);
        $this->assertNotSame($first['body']['checkoutUrl'], $second['body']['checkoutUrl']);
        $this->assertCount(2, $this->creates);
        $this->assertSame($this->sessionIdOf($second), $this->row($id)['stripe_session_id']);
    }

    public function test_buying_after_paying_answers_paid(): void
    {
        $id = $this->makeOrder($this->player);
        $first = pixeltwin_buy_web($this->pdo, $this->player, $id);
        $this->pay($this->sessionIdOf($first));

        $r = pixeltwin_buy_web($this->pdo, $this->player, $id);

        $this->assertSame(200, $r['status']);
        $this->assertSame('paid', $r['body']['status']);
        $this->assertSame($id, $r['body']['order']['id']);
        $this->assertSame(3, $r['body']['order']['triesLeft']);
        $this->assertSame('paid', $this->row($id)['status']);
    }

    public function test_a_session_from_the_wrong_mode_or_environment_is_ignored(): void
    {
        foreach ([['livemode', true], ['metadata', ['pixeltwin_order' => '0', 'environment' => 'production']]] as [$key, $value]) {
            $id = $this->makeOrder($this->player);
            $sessionId = $this->sessionIdOf(pixeltwin_buy_web($this->pdo, $this->player, $id));
            $this->pay($sessionId);
            $session = $this->sessions[$sessionId];
            $session[$key] = $key === 'metadata' ? ['pixeltwin_order' => (string) $id, 'environment' => 'production'] : $value;

            $this->assertFalse(pixeltwin_record_stripe_payment($this->pdo, $session));
            $this->assertSame('paying', $this->row($id)['status']);
        }
    }

    public function test_a_full_refund_ends_the_unused_tries(): void
    {
        $id = $this->makeOrder($this->player);
        $sessionId = $this->sessionIdOf(pixeltwin_buy_web($this->pdo, $this->player, $id));
        $this->pay($sessionId);
        $this->assertTrue(pixeltwin_record_stripe_payment($this->pdo, $this->sessions[$sessionId]));
        $this->pdo->exec("UPDATE pixeltwin_orders SET error_code = 'draw_failed' WHERE id = $id");
        $charge = [
            'refunded' => false, 'livemode' => false, 'payment_intent' => 'pi_test_1',
            'metadata' => ['pixeltwin_order' => (string) $id, 'environment' => 'sandbox'],
        ];

        pixeltwin_record_stripe_refund($this->pdo, $charge);
        $this->assertSame(3, (int) $this->row($id)['tries_left'], 'a partial refund keeps the tries');
        $this->assertNull($this->row($id)['refunded_at'], 'a partial refund is not a refunded sale');
        pixeltwin_record_stripe_refund($this->pdo, ['refunded' => true, 'livemode' => true] + $charge);
        $this->assertSame(3, (int) $this->row($id)['tries_left'], 'a live charge does not touch a sandbox order');
        pixeltwin_record_stripe_refund($this->pdo, ['refunded' => true] + $charge);

        $row = $this->row($id);
        $this->assertSame(0, (int) $row['tries_left']);
        $this->assertNull($row['error_code']);
        $this->assertSame('paid', $row['status']);
        $this->assertNotNull($row['refunded_at']);

        $this->pdo->exec("UPDATE pixeltwin_orders SET refunded_at = '2026-01-01 00:00:00' WHERE id = $id");
        pixeltwin_record_stripe_refund($this->pdo, ['refunded' => true] + $charge);
        $this->assertSame('2026-01-01 00:00:00', $this->row($id)['refunded_at'], 'a repeated refund keeps the first date');
    }

    public function test_recording_twice_is_harmless(): void
    {
        $id = $this->makeOrder($this->player);
        $sessionId = $this->sessionIdOf(pixeltwin_buy_web($this->pdo, $this->player, $id));
        $this->pay($sessionId);

        $this->assertTrue(pixeltwin_record_stripe_payment($this->pdo, $this->sessions[$sessionId]));
        $this->pdo->exec("UPDATE pixeltwin_orders SET tries_left = 1 WHERE id = $id");
        $this->assertTrue(pixeltwin_record_stripe_payment($this->pdo, $this->sessions[$sessionId]));
        $this->assertSame(1, (int) $this->row($id)['tries_left']);

        $this->pdo->exec("UPDATE pixeltwin_orders SET status = 'drawing' WHERE id = $id");
        $this->assertTrue(pixeltwin_record_stripe_payment($this->pdo, $this->sessions[$sessionId]));
        $this->assertSame('drawing', $this->row($id)['status']);
    }

    public function test_an_email_too_long_for_the_column_is_treated_as_missing(): void
    {
        $id = $this->makeOrder($this->player);
        $sessionId = $this->sessionIdOf(pixeltwin_buy_web($this->pdo, $this->player, $id));
        $long = str_repeat('a', 59) . '@' . implode('.', array_fill(0, 3, str_repeat('b', 63))) . '.com';
        $this->assertSame(255, strlen($long));
        $this->pay($sessionId, $long);

        $this->assertTrue(pixeltwin_record_stripe_payment($this->pdo, $this->sessions[$sessionId]));
        $this->assertNull($this->row($id)['email']);
    }

    public function test_an_accented_email_is_kept_the_way_recovery_looks_it_up(): void
    {
        $id = $this->makeOrder($this->player);
        $sessionId = $this->sessionIdOf(pixeltwin_buy_web($this->pdo, $this->player, $id));
        $this->pay($sessionId, ' Jöhn@Bücher.de ');

        $this->assertTrue(pixeltwin_record_stripe_payment($this->pdo, $this->sessions[$sessionId]));
        $this->assertSame('jöhn@bücher.de', $this->row($id)['email']);
        $this->assertSame(slowsunday_normalize_email('JÖHN@BÜCHER.DE'), $this->row($id)['email']);
    }

    public function test_waiting_finalize_marks_a_paid_session_paid(): void
    {
        $id = $this->makeOrder($this->player);
        $buy = pixeltwin_buy_web($this->pdo, $this->player, $id);
        $this->pay($this->sessionIdOf($buy));

        $r = pixeltwin_finalize_web($this->pdo, $this->player, $id, true);

        $this->assertSame(200, $r['status']);
        $this->assertSame('paid', $r['body']['status']);
        $this->assertSame(3, $r['body']['order']['triesLeft']);
        $row = $this->row($id);
        $this->assertSame('paid', $row['status']);
        $this->assertSame(3, (int) $row['tries_left']);
        $this->assertSame('buyer@example.test', $row['email']);
        $this->assertSame('CAD', $row['currency']);
        $this->assertSame(299, (int) $row['amount_cents']);
        $this->assertNotNull($row['paid_at']);
    }

    public function test_waiting_finalize_leaves_an_open_page_paying(): void
    {
        $id = $this->makeOrder($this->player);
        pixeltwin_buy_web($this->pdo, $this->player, $id);

        $r = pixeltwin_finalize_web($this->pdo, $this->player, $id, true);

        $this->assertSame(200, $r['status']);
        $this->assertSame('paying', $r['body']['status']);
        $this->assertSame('paying', $this->row($id)['status']);
        $this->assertSame([], $this->expires);
    }

    public function test_giving_up_expires_the_page_and_frees_the_order(): void
    {
        $id = $this->makeOrder($this->player);
        $buy = pixeltwin_buy_web($this->pdo, $this->player, $id);
        $sessionId = $this->sessionIdOf($buy);

        $r = pixeltwin_finalize_web($this->pdo, $this->player, $id, false);

        $this->assertSame(200, $r['status']);
        $this->assertSame('checked', $r['body']['status']);
        $this->assertSame([$sessionId], $this->expires);
        $this->assertSame('expired', $this->sessions[$sessionId]['status']);
        $this->assertSame('checked', $this->row($id)['status']);
    }

    public function test_giving_up_after_the_payment_went_through_keeps_it_paid(): void
    {
        $id = $this->makeOrder($this->player);
        $buy = pixeltwin_buy_web($this->pdo, $this->player, $id);
        $sessionId = $this->sessionIdOf($buy);
        // The buyer pays between the check and the expire call, so Stripe refuses to expire a complete session.
        $retrieves = 0;
        $inner = $GLOBALS['slowsunday_stripe_fake'];
        slowsunday_stripe_fake(function (string $op, mixed $arg) use (&$retrieves, $inner, $sessionId): ?array {
            if ($op === 'retrieve' && ++$retrieves === 2) {
                $this->pay($sessionId);
            }
            if ($op === 'expire') {
                $this->pay($sessionId);
            }
            return $inner($op, $arg);
        });

        $r = pixeltwin_finalize_web($this->pdo, $this->player, $id, false);

        $this->assertSame(200, $r['status']);
        $this->assertSame('paid', $r['body']['status']);
        $this->assertSame('paid', $this->row($id)['status']);
        $this->assertSame(3, (int) $this->row($id)['tries_left']);
    }

    public function test_stripe_down_answers_stripe_error(): void
    {
        $id = $this->makeOrder($this->player);
        $this->stripeDown = true;
        $r = pixeltwin_buy_web($this->pdo, $this->player, $id);
        $this->assertSame(502, $r['status']);
        $this->assertSame('STRIPE_ERROR', $r['body']['errorCode']);
        $this->assertSame("We couldn't open the payment page. Please try again in a minute.", $r['body']['message']);
        $this->assertSame('checked', $this->row($id)['status']);

        $this->stripeDown = false;
        pixeltwin_buy_web($this->pdo, $this->player, $id);
        $this->stripeDown = true;

        foreach ([true, false] as $authorized) {
            $f = pixeltwin_finalize_web($this->pdo, $this->player, $id, $authorized);
            $this->assertSame(502, $f['status']);
            $this->assertSame('STRIPE_ERROR', $f['body']['errorCode']);
            $this->assertSame("We couldn't reach the payment page. Please try again in a minute.", $f['body']['message']);
            $this->assertSame('paying', $this->row($id)['status']);
        }
    }

    public function test_another_buy_winning_the_order_returns_its_page(): void
    {
        $id = $this->makeOrder($this->player);
        $this->duringCreate = function () use ($id): void {
            $this->sessions['cs_test_winner'] = [
                'id' => 'cs_test_winner', 'status' => 'open', 'payment_status' => 'unpaid', 'livemode' => false,
                'metadata' => ['pixeltwin_order' => (string) $id, 'environment' => 'sandbox'],
                'url' => 'https://checkout.stripe.com/c/pay/cs_test_winner',
            ];
            $this->pdo->prepare("UPDATE pixeltwin_orders SET status = 'paying', stripe_session_id = 'cs_test_winner' WHERE id = ?")->execute([$id]);
        };

        $r = pixeltwin_buy_web($this->pdo, $this->player, $id);

        $this->assertSame(200, $r['status']);
        $this->assertSame('https://checkout.stripe.com/c/pay/cs_test_winner', $r['body']['checkoutUrl']);
        $this->assertCount(1, $this->expires);
        $this->assertNotSame('cs_test_winner', $this->expires[0]);
        $this->assertSame('cs_test_winner', $this->row($id)['stripe_session_id']);
    }

    public function test_steam_and_web_players_cannot_use_each_others_orders(): void
    {
        $steamOrder = $this->makeOrder(self::STEAM_ID);
        $webOrder = $this->makeOrder($this->player);

        $r = pixeltwin_buy_web($this->pdo, $this->player, $steamOrder);
        $this->assertSame(404, $r['status']);
        $this->assertSame(404, pixeltwin_finalize_web($this->pdo, $this->player, $steamOrder, true)['status']);
        $this->assertSame(404, pixeltwin_buy_web($this->pdo, self::STEAM_ID, $webOrder)['status']);
        $this->assertSame([], $this->creates);
    }

    public function test_a_buyer_waiting_thirty_minutes_stays_within_the_poll_budget(): void
    {
        $poll = rate_limit('pixeltwin_poll_steam');
        $this->assertGreaterThanOrEqual($poll['window'] / self::WEB_POLL_EVERY, $poll['max']);

        $ip = '192.0.2.' . random_int(1, 254);
        $refused = 0;
        for ($i = 0; $i < 600; $i++) {
            $refused += pixeltwin_finalize_limit_hit($this->player, true, $ip) === null ? 0 : 1;
        }
        $this->assertSame(0, $refused);
        $this->assertNull(pixeltwin_finalize_limit_hit($this->player, false, $ip));
    }

    public function test_cancelling_and_steam_finalize_still_count_against_the_buy_limit(): void
    {
        $max = rate_limit('pixeltwin_buy_steam')['max'];
        foreach ([[self::STEAM_ID, true], [$this->player, false]] as [$player, $authorized]) {
            $ip = '192.0.2.' . random_int(1, 254);
            for ($i = 0; $i < $max; $i++) {
                $this->assertNull(pixeltwin_finalize_limit_hit($player, $authorized, $ip));
            }
            $this->assertSame('pixeltwin_buy_steam', pixeltwin_finalize_limit_hit($player, $authorized, $ip));
        }
    }
}
