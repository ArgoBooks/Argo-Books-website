<?php
declare(strict_types=1);

namespace Tests\Unit\SlowSunday;

require_once PROJECT_ROOT . '/slowsunday/lib/affiliates.php';
require_once PROJECT_ROOT . '/slowsunday/lib/bundle.php';

final class AffiliateSaleTest extends StoreTestCase
{
    private const BUY_PAGE = 'https://slowsundaygames.com/api/slowsunday/buy.php?c=';

    private mixed $savedSiteUrl;
    private array $savedServer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedSiteUrl = $_ENV['SLOWSUNDAY_SITE_URL'] ?? null;
        unset($_ENV['SLOWSUNDAY_SITE_URL']);
        $this->savedServer = $_SERVER;
        unset($_SERVER['HTTP_HOST'], $_SERVER['HTTPS'], $_SERVER['HTTP_X_FORWARDED_PROTO']);
    }

    protected function tearDown(): void
    {
        if ($this->savedSiteUrl !== null) {
            $_ENV['SLOWSUNDAY_SITE_URL'] = $this->savedSiteUrl;
        }
        $_SERVER = $this->savedServer;
        parent::tearDown();
    }

    private function affiliate(string $name = 'Bob', string $status = 'active'): array
    {
        return slowsunday_add_affiliate($this->pdo, ['name' => $name, 'email' => strtolower($name) . '@example.test'], $status);
    }

    private function checkout(string $gameId = 'legionus'): string
    {
        $url = slowsunday_create_checkout($this->pdo, slowsunday_game($gameId), $this->install());
        $this->assertStringStartsWith(self::BUY_PAGE, $url);
        return substr($url, strlen(self::BUY_PAGE));
    }

    private function row(string $token): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM slowsunday_checkouts WHERE buy_token = ?');
        $stmt->execute([$token]);
        return $stmt->fetch();
    }

    private function commissions(string $sessionId): array
    {
        $stmt = $this->pdo->prepare('SELECT affiliate_id, product, amount_cents, status FROM slowsunday_commissions WHERE session_id = ?');
        $stmt->execute([$sessionId]);
        return $stmt->fetchAll();
    }

    private function payBundle(string $ref): array
    {
        $url = slowsunday_create_bundle_checkout($this->pdo, '', $ref);
        $id = substr($url, strrpos($url, '/') + 1);
        $this->sessions[$id] = array_merge($this->sessions[$id], [
            'status' => 'complete',
            'payment_status' => 'paid',
            'customer_details' => ['email' => 'buyer@example.test'],
            'payment_intent' => 'pi_test_' . bin2hex(random_bytes(6)),
        ]);
        return $this->sessions[$id];
    }

    public function test_checkout_answers_the_buy_link_and_buy_forwards_to_stripe(): void
    {
        $bob = $this->affiliate();
        slowsunday_stripe_fake(fn (string $op, mixed $arg): array => ['id' => 'cs_test_buy', 'url' => 'https://checkout.stripe.test/x']);

        $token = $this->checkout();

        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}\z/', $token);
        $this->assertSame('https://checkout.stripe.test/x', slowsunday_open_buy($this->pdo, $token, 'bob'));
        $this->assertEquals($bob['id'], $this->row($token)['affiliate_id']);
    }

    public function test_the_first_creator_to_reach_the_buy_page_keeps_the_sale(): void
    {
        $bob = $this->affiliate();
        $this->affiliate('Amy');
        $token = $this->checkout();

        slowsunday_open_buy($this->pdo, $token, 'bob');
        $this->assertNotNull(slowsunday_open_buy($this->pdo, $token, 'amy'));
        $this->assertEquals($bob['id'], $this->row($token)['affiliate_id']);
    }

    public function test_buy_ignores_unknown_bad_and_pending_codes(): void
    {
        $this->affiliate('Pat', 'pending');
        $token = $this->checkout();
        $url = $this->row($token)['stripe_url'];

        foreach (['nobody', '<x>', 'pat', ['bob'], null] as $cookie) {
            $this->assertSame($url, slowsunday_open_buy($this->pdo, $token, $cookie));
        }
        $this->assertNull($this->row($token)['affiliate_id']);
    }

    public function test_buy_refuses_unknown_paid_and_other_environment_tokens(): void
    {
        $this->affiliate();
        $this->assertNull(slowsunday_open_buy($this->pdo, 'nope', 'bob'));
        $this->assertNull(slowsunday_open_buy($this->pdo, str_repeat('0', 32), 'bob'));

        $token = $this->checkout();
        $_ENV['APP_ENV'] = 'production';
        $this->assertNull(slowsunday_open_buy($this->pdo, $token, null));
        $_ENV['APP_ENV'] = 'sandbox';

        $this->pdo->prepare("UPDATE slowsunday_checkouts SET status = 'paid' WHERE buy_token = ?")->execute([$token]);
        $this->assertNull(slowsunday_open_buy($this->pdo, $token, 'bob'));
        $this->assertNull($this->row($token)['affiliate_id']);
    }

    public function test_an_old_buy_link_is_refused(): void
    {
        $this->affiliate();
        $token = $this->checkout();
        $this->pdo->prepare('UPDATE slowsunday_checkouts SET created_at = NOW() - INTERVAL 25 HOUR WHERE buy_token = ?')->execute([$token]);

        $this->assertNull(slowsunday_open_buy($this->pdo, $token, 'bob'));
        $this->assertNull($this->row($token)['affiliate_id']);
    }

    public function test_the_buy_link_follows_the_request_host_and_scheme(): void
    {
        $path = '/api/slowsunday/buy.php?c=abc';
        $this->assertSame('https://slowsundaygames.com' . $path, slowsunday_buy_link('abc'));

        $_SERVER['HTTP_HOST'] = 'argo-books-website.test';
        $this->assertSame('http://argo-books-website.test' . $path, slowsunday_buy_link('abc'));
        $_SERVER['HTTPS'] = 'on';
        $this->assertSame('https://argo-books-website.test' . $path, slowsunday_buy_link('abc'));
        $_SERVER['HTTPS'] = 'off';
        $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
        $this->assertSame('https://argo-books-website.test' . $path, slowsunday_buy_link('abc'));
    }

    public function test_paid_session_with_a_creator_makes_one_commission(): void
    {
        $bob = $this->affiliate();
        $token = $this->checkout();
        slowsunday_open_buy($this->pdo, $token, 'bob');
        $id = $this->row($token)['session_id'];
        $session = array_merge($this->sessions[$id], ['status' => 'complete', 'payment_status' => 'paid', 'customer_details' => ['email' => 'buyer@example.test']]);

        slowsunday_record_paid_session($this->pdo, $session);
        slowsunday_record_paid_session($this->pdo, $session);

        $rows = $this->commissions($id);
        $this->assertCount(1, $rows);
        $this->assertEquals($bob['id'], $rows[0]['affiliate_id']);
        $this->assertSame('legionus', $rows[0]['product']);
        $this->assertEquals(650, $rows[0]['amount_cents']);
    }

    public function test_paid_session_without_a_creator_makes_none(): void
    {
        $session = $this->payAtStripe('legionus', $this->install());

        $this->assertNotNull(slowsunday_record_paid_session($this->pdo, $session));
        $this->assertSame([], $this->commissions($session['id']));
    }

    public function test_bundle_with_affiliate_metadata_makes_one_commission_of_1250(): void
    {
        $bob = $this->affiliate();
        $session = $this->payBundle('bob');
        $this->assertSame('bob', $session['metadata']['affiliate']);

        slowsunday_record_paid_bundle($this->pdo, $session);
        slowsunday_record_paid_bundle($this->pdo, $session);

        $rows = $this->commissions($session['id']);
        $this->assertCount(1, $rows);
        $this->assertEquals($bob['id'], $rows[0]['affiliate_id']);
        $this->assertSame('maximus', $rows[0]['product']);
        $this->assertEquals(1250, $rows[0]['amount_cents']);
    }

    public function test_a_bundle_ref_that_is_no_code_is_left_out(): void
    {
        $session = $this->payBundle('<x>');

        $this->assertArrayNotHasKey('affiliate', $session['metadata']);
        $this->assertNotNull(slowsunday_record_paid_bundle($this->pdo, $session));
        $this->assertSame([], $this->commissions($session['id']));
    }

    public function test_refund_voids_an_unpaid_commission(): void
    {
        $this->affiliate();
        $session = $this->payBundle('bob');
        slowsunday_record_paid_bundle($this->pdo, $session);

        slowsunday_record_refund($this->pdo, ['payment_intent' => $session['payment_intent'], 'livemode' => false, 'refunded' => true]);
        slowsunday_record_paid_bundle($this->pdo, $session);

        $this->assertSame(['void'], array_column($this->commissions($session['id']), 'status'));
    }

    public function test_a_refunded_sale_recorded_again_earns_nothing(): void
    {
        $this->affiliate();
        $session = $this->payBundle('bob');
        slowsunday_record_paid_bundle($this->pdo, $session);
        slowsunday_record_refund($this->pdo, ['payment_intent' => $session['payment_intent'], 'livemode' => false, 'refunded' => true]);
        $this->pdo->prepare('DELETE FROM slowsunday_commissions WHERE session_id = ?')->execute([$session['id']]);

        slowsunday_record_paid_bundle($this->pdo, $session);

        $this->assertSame([], $this->commissions($session['id']));
    }

    public function test_the_download_link_carries_a_valid_ref(): void
    {
        $this->assertTrue(slowsunday_send_download_link('player@example.test', 'farmus', 'bob'));
        $this->assertStringContainsString('?from=emailed&ref=bob', $this->mails[0]['text']);
        $this->assertStringContainsString('?from=emailed&amp;ref=bob', $this->mails[0]['html']);

        $this->assertTrue(slowsunday_send_download_link('player@example.test', 'farmus', '<x>'));
        $this->assertStringNotContainsString('ref=', $this->mails[1]['text']);
    }

    public function test_a_lost_dispute_voids_an_unpaid_commission_and_locks_all_four_games(): void
    {
        $this->affiliate();
        $session = $this->payBundle('bob');
        slowsunday_record_paid_bundle($this->pdo, $session);

        $this->assertTrue(slowsunday_record_lost_dispute($this->pdo, $this->disputeOf($session, 'lost')));

        $this->assertSame(['void'], array_column($this->commissions($session['id']), 'status'));
        $this->assertSame('refunded', slowsunday_bundle_status($this->pdo, $session['id']));
    }

    public function test_a_commission_already_paid_out_stays_paid_after_a_lost_dispute(): void
    {
        $this->affiliate();
        $session = $this->payBundle('bob');
        slowsunday_record_paid_bundle($this->pdo, $session);
        $this->pdo->prepare("UPDATE slowsunday_commissions SET status = 'paid' WHERE session_id = ?")->execute([$session['id']]);

        slowsunday_record_lost_dispute($this->pdo, $this->disputeOf($session, 'lost'));

        $this->assertSame(['paid'], array_column($this->commissions($session['id']), 'status'));
    }
}
