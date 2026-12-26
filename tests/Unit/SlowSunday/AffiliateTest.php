<?php
declare(strict_types=1);

namespace Tests\Unit\SlowSunday;

require_once PROJECT_ROOT . '/slowsunday/lib/affiliates.php';

class AffiliateTest extends StoreTestCase
{
    private mixed $savedPercent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedPercent = $_ENV['SLOWSUNDAY_AFFILIATE_PERCENT'] ?? null;
        unset($_ENV['SLOWSUNDAY_AFFILIATE_PERCENT']);
    }

    protected function tearDown(): void
    {
        if ($this->savedPercent === null) {
            unset($_ENV['SLOWSUNDAY_AFFILIATE_PERCENT']);
        } else {
            $_ENV['SLOWSUNDAY_AFFILIATE_PERCENT'] = $this->savedPercent;
        }
        parent::tearDown();
    }

    public function test_commission_is_half_the_list_price_rounded_up(): void
    {
        $this->assertSame(250, slowsunday_commission_cents('farmus'));
        $this->assertSame(500, slowsunday_commission_cents('fishus'));
        $this->assertSame(650, slowsunday_commission_cents('legionus'));
        $this->assertSame(1250, slowsunday_commission_cents('maximus'));
        $this->assertSame(0, slowsunday_commission_cents('pixeltwin'));
    }

    public function test_percent_defaults_to_half_and_stays_within_range(): void
    {
        $this->assertSame(50, slowsunday_affiliate_percent());
        foreach (['30' => 30, '150' => 100, '-5' => 0, 'half' => 50, '' => 50] as $set => $expected) {
            $_ENV['SLOWSUNDAY_AFFILIATE_PERCENT'] = (string) $set;
            $this->assertSame($expected, slowsunday_affiliate_percent(), "set to '$set'");
        }
    }

    public function test_codes_come_from_the_name_and_never_repeat(): void
    {
        $this->assertSame('cozycorner', slowsunday_affiliate_code_for($this->pdo, 'Cozy Corner!'));
        slowsunday_add_affiliate($this->pdo, ['name' => 'Cozy Corner', 'email' => 'a@x.com'], 'active');
        $this->assertSame('cozycorner2', slowsunday_affiliate_code_for($this->pdo, 'Cozy Corner'));
        $this->assertSame('creator', slowsunday_affiliate_code_for($this->pdo, '???'));
    }

    public function test_a_long_name_is_cut_so_a_number_still_fits(): void
    {
        $name = 'The Extremely Long Cozy Gaming Channel';
        $first = slowsunday_add_affiliate($this->pdo, ['name' => $name, 'email' => 'l1@x.com'], 'active');
        $second = slowsunday_add_affiliate($this->pdo, ['name' => $name, 'email' => 'l2@x.com'], 'active');
        $this->assertSame('theextremelylongcozy', $first['code']);
        $this->assertSame('theextremelylongcozy2', $second['code']);
        $this->assertSame($second['code'], slowsunday_valid_ref($second['code']));
    }

    public function test_a_one_letter_name_gets_the_stand_in_code(): void
    {
        $this->assertSame('creator', slowsunday_affiliate_code_for($this->pdo, 'A'));
        $this->assertSame('creator', slowsunday_affiliate_code_for($this->pdo, '!!x'));
    }

    public function test_a_ref_is_two_to_twenty_four_characters(): void
    {
        $this->assertNull(slowsunday_valid_ref('a'));
        $this->assertNull(slowsunday_valid_ref(str_repeat('a', 25)));
        $this->assertSame('ab', slowsunday_valid_ref('ab'));
        $this->assertSame(str_repeat('a', 24), slowsunday_valid_ref(str_repeat('a', 24)));
    }

    public function test_an_email_joins_only_once(): void
    {
        $first = slowsunday_add_affiliate($this->pdo, ['name' => 'Ann', 'email' => 'Ann@X.com'], 'pending');
        $again = slowsunday_add_affiliate($this->pdo, ['name' => 'Other', 'email' => ' ann@x.com'], 'active');
        $this->assertSame($first, $again);
        $this->assertSame('ann@x.com', $first['email']);
    }

    public function test_one_commission_per_session_and_none_for_self_purchase(): void
    {
        $a = slowsunday_add_affiliate($this->pdo, ['name' => 'Bob', 'email' => 'bob@x.com'], 'active');
        slowsunday_credit_affiliate($this->pdo, (int) $a['id'], 'cs_1', 'legionus', 'buyer@x.com');
        slowsunday_credit_affiliate($this->pdo, (int) $a['id'], 'cs_1', 'legionus', 'buyer@x.com');
        slowsunday_credit_affiliate($this->pdo, (int) $a['id'], 'cs_2', 'farmus', 'Bob@x.com');
        $this->assertSame(1, $this->countRows('SELECT COUNT(*) FROM slowsunday_commissions'));
    }

    public function test_only_active_affiliates_are_found_by_code(): void
    {
        slowsunday_add_affiliate($this->pdo, ['name' => 'Pend', 'email' => 'p@x.com'], 'pending');
        slowsunday_add_affiliate($this->pdo, ['name' => 'Act', 'email' => 'q@x.com'], 'active');
        $this->assertNull(slowsunday_active_affiliate($this->pdo, 'pend'));
        $this->assertNull(slowsunday_active_affiliate($this->pdo, 'BAD CODE'));
        $this->assertSame('q@x.com', slowsunday_active_affiliate($this->pdo, 'act')['email']);
    }

    public function test_void_leaves_paid_commissions_alone(): void
    {
        $a = slowsunday_add_affiliate($this->pdo, ['name' => 'Cat', 'email' => 'cat@x.com'], 'active');
        slowsunday_credit_affiliate($this->pdo, (int) $a['id'], 'cs_earned', 'farmus', 'buyer@x.com');
        slowsunday_credit_affiliate($this->pdo, (int) $a['id'], 'cs_paid', 'fishus', 'buyer@x.com');
        $this->pdo->exec("UPDATE slowsunday_commissions SET status = 'paid' WHERE session_id = 'cs_paid'");

        $this->assertSame(1, slowsunday_void_commissions($this->pdo, ['cs_earned', 'cs_paid']));

        $status = $this->pdo->query('SELECT session_id, status FROM slowsunday_commissions')->fetchAll(\PDO::FETCH_KEY_PAIR);
        $this->assertSame('void', $status['cs_earned']);
        $this->assertSame('paid', $status['cs_paid']);
        $this->assertSame(0, slowsunday_void_commissions($this->pdo, []));
    }

    public function test_the_link_carries_the_code(): void
    {
        $affiliate = ['code' => 'cozycorner'];
        $this->assertSame(slowsunday_site_url() . '/?ref=cozycorner', slowsunday_affiliate_link($affiliate));
        $this->assertSame(slowsunday_site_url() . '/legionus-maximus/?ref=cozycorner', slowsunday_affiliate_link($affiliate, '/legionus-maximus/'));
    }

    public function test_only_an_active_creators_link_sets_the_cookie(): void
    {
        $saved = $_SERVER;
        $_SERVER['HTTPS'] = 'on';
        slowsunday_add_affiliate($this->pdo, ['name' => 'Live', 'email' => 'live@x.com'], 'active');
        slowsunday_add_affiliate($this->pdo, ['name' => 'Waiting', 'email' => 'wait@x.com'], 'pending');
        $header = 'Set-Cookie: ssg_ref=live; Max-Age=2592000; Path=/; Secure; SameSite=Lax; HttpOnly';

        $this->assertSame($header, slowsunday_ref_cookie_header($this->pdo, 'ref-live'));
        $this->assertSame($header, slowsunday_ref_cookie_header($this->pdo, 'emailed', 'live'));
        foreach (['ref-nobody', 'ref-waiting', 'live', 'youtube', null] as $from) {
            $this->assertNull(slowsunday_ref_cookie_header($this->pdo, $from, 'live'), var_export($from, true));
        }
        $this->assertSame('live', slowsunday_active_ref($this->pdo, 'nobody', 'live'));
        $this->assertSame('', slowsunday_active_ref($this->pdo, null, 'waiting'));

        unset($_SERVER['HTTPS'], $_SERVER['HTTP_X_FORWARDED_PROTO']);
        $this->assertStringNotContainsString('Secure', slowsunday_ref_cookie_header($this->pdo, 'ref-live'));
        $_SERVER = $saved;
    }
}
