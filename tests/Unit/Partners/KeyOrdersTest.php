<?php
declare(strict_types=1);

namespace Tests\Unit\Partners;

use Tests\Helpers\DatabaseTestCase;

require_once PROJECT_ROOT . '/partners/lib/key_orders.php';

/** Bulk Premium keys: the price per key, Stripe's checkout settings, each key's state, the spreadsheet, sending a key and the date an unentered key stops working. */
final class KeyOrdersTest extends DatabaseTestCase
{
    /** @var list<array{0: string, 1: array}> */
    private array $mails = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->mails = [];
        premium_mail_fake(function (string $function, array $args): bool {
            $this->mails[] = [$function, $args];
            return true;
        });
    }

    protected function tearDown(): void
    {
        premium_mail_fake(null);
        parent::tearDown();
    }

    public function testThePricePerKeyFollowsTheOrderSize(): void
    {
        $this->assertSame(150.0, key_order_unit_price(1));
        $this->assertSame(150.0, key_order_unit_price(9));
        $this->assertSame(135.0, key_order_unit_price(10));
        $this->assertSame(135.0, key_order_unit_price(49));
        $this->assertSame(120.0, key_order_unit_price(50));
        $this->assertSame(120.0, key_order_unit_price(KEY_ORDER_MAX_QUANTITY));
    }

    public function testAQuantityFromAFormStaysInsideTheLimits(): void
    {
        $this->assertSame(1, key_order_quantity('0'));
        $this->assertSame(1, key_order_quantity('abc'));
        $this->assertSame(25, key_order_quantity('25'));
        $this->assertSame(KEY_ORDER_MAX_QUANTITY, key_order_quantity('100000'));
    }

    public function testAnOrganisationNameNeedsTwoCharacters(): void
    {
        $this->assertSame('', key_order_organisation(' A '));
        $this->assertSame('Prairie Business Advice Centre', key_order_organisation("  Prairie   Business Advice Centre "));
    }

    public function testTheCheckoutSellsTheKeysOnceWithStripeAddingTheTax(): void
    {
        $params = key_order_checkout_params(['id' => 12, 'user_id' => 7, 'quantity' => 25, 'unit_price' => 135.0], 'office@example.test');

        $this->assertSame('payment', $params['mode']);
        $this->assertSame(['enabled' => true], $params['managed_payments']);
        $this->assertSame(25, $params['line_items'][0]['quantity']);
        $this->assertSame('cad', $params['line_items'][0]['price_data']['currency']);
        $this->assertSame(13500, $params['line_items'][0]['price_data']['unit_amount']);
        $this->assertSame(PREMIUM_STRIPE_TAX_CODE, $params['line_items'][0]['price_data']['product_data']['tax_code']);
        $this->assertSame('premium_keys', $params['metadata']['argo_product']);
        $this->assertSame('12', $params['metadata']['argo_key_order']);
        $this->assertSame(current_environment(), $params['metadata']['environment']);
        $this->assertSame($params['metadata'], $params['payment_intent_data']['metadata']);
        $this->assertSame('office@example.test', $params['customer_email']);
        $this->assertStringContainsString('pricing/keys/?session_id={CHECKOUT_SESSION_ID}', $params['success_url']);
    }

    public function testEachKeyShowsWhereItStands(): void
    {
        $base = ['disabled_at' => null, 'redeemed_at' => null, 'sent_at' => null, 'ran_out' => 0, 'year_ends_at' => null];

        $this->assertSame('not_sent', key_order_key_state($base)['key']);
        $sent = key_order_key_state(['sent_at' => '2027-05-02 09:00:00'] + $base);
        $this->assertSame('sent', $sent['key']);
        $this->assertSame('Sent 2 May', $sent['label']);
        $this->assertTrue($sent['can_send']);
        $inUse = key_order_key_state(['redeemed_at' => '2027-04-18 09:00:00', 'year_ends_at' => '2028-04-18 09:00:00'] + $base);
        $this->assertSame('in_use', $inUse['key']);
        $this->assertSame('18 April 2028', $inUse['ends']);
        $this->assertFalse($inUse['can_send']);
        $this->assertSame('expired', key_order_key_state(['ran_out' => 1] + $base)['key']);
        $this->assertSame('off', key_order_key_state(['disabled_at' => '2027-06-01 00:00:00', 'sent_at' => '2027-05-02 09:00:00'] + $base)['key']);
    }

    public function testTheTableHidesAllButTheLastFourCharacters(): void
    {
        $this->assertSame('XXXX-XXXX-XXXX-XXXX-7F2Q', key_order_mask('PREM-ABCD-EFGH-JKMN-7F2Q'));
    }

    public function testTheSpreadsheetHasTheFullKeysAndNoFormulas(): void
    {
        $csv = key_order_csv([[
            'subscription_key' => 'PREM-ABCD-EFGH-JKMN-7F2Q', 'sent_to' => '=cmd@example.test', 'sent_at' => '2027-05-02 09:00:00',
            'disabled_at' => null, 'redeemed_at' => null, 'ran_out' => 0, 'year_ends_at' => null, 'redeem_by' => '2029-04-12 10:00:00',
            'order_id' => 4, 'paid_at' => '2027-04-12 10:00:00',
        ]]);

        $this->assertStringContainsString('PREM-ABCD-EFGH-JKMN-7F2Q', $csv);
        $this->assertStringContainsString("'=cmd@example.test", $csv);
        $this->assertStringContainsString('2029-04-12', $csv);
    }

    public function testAKeyGoesToTheAddressGivenAndIsRememberedForTheApp(): void
    {
        [$userId, $keyRowId, $key] = $this->paidOrderWithOneKey();

        $this->assertNull(key_order_send($this->pdo, $userId, $keyRowId, 'Member@Example.test', 'owner@example.test'));

        $this->assertCount(1, $this->mails);
        [$function, [$to, $subject, $html, $opts]] = $this->mails[0];
        $this->assertSame('partner_send_email', $function);
        $this->assertSame('member@example.test', $to);
        $this->assertStringContainsString('Test Centre', $subject);
        $this->assertStringContainsString($key, $html);
        $this->assertSame('owner@example.test', $opts['replyTo']);

        $row = $this->pdo->prepare('SELECT sent_to, sent_count FROM key_order_keys WHERE id = ?');
        $row->execute([$keyRowId]);
        $this->assertSame(['sent_to' => 'member@example.test', 'sent_count' => 1], array_map(fn($v) => is_numeric($v) ? (int) $v : $v, $row->fetch()));
        $this->assertFalse(license_key_needs_email($key));

        $this->assertNull(key_order_send($this->pdo, $userId, $keyRowId, null, 'owner@example.test'));
        $this->assertSame('member@example.test', $this->mails[1][1][0]);
    }

    public function testAnotherAccountCannotSendTheKey(): void
    {
        [, $keyRowId] = $this->paidOrderWithOneKey();
        $otherUser = $this->user('other');

        $this->assertNotNull(key_order_send($this->pdo, $otherUser, $keyRowId, 'member@example.test', ''));
        $this->assertSame([], $this->mails);
    }

    public function testAnUnenteredKeyStopsWorkingAfterItsRedeemByDate(): void
    {
        $key = $this->seedPremiumKey(12);
        $this->pdo->prepare('UPDATE premium_subscription_keys SET redeem_by = NOW() - INTERVAL 1 DAY WHERE subscription_key = ?')->execute([$key]);

        $result = validate_premium_key($key);

        $this->assertFalse($result['success']);
        $this->assertSame('redeem_by_passed', $result['status']);
    }

    public function testAKeyBeforeItsRedeemByDateStillWorks(): void
    {
        $key = $this->seedPremiumKey(12);
        $this->pdo->prepare('UPDATE premium_subscription_keys SET redeem_by = NOW() + INTERVAL 1 DAY WHERE subscription_key = ?')->execute([$key]);

        $this->assertSame('valid', validate_premium_key($key)['status']);
    }

    public function testAKeyAlreadyEnteredKeepsWorkingPastItsRedeemByDate(): void
    {
        $key = $this->seedRedeemedKey('device-test', 'sub-test-' . bin2hex(random_bytes(4)));
        $this->pdo->prepare('UPDATE premium_subscription_keys SET redeem_by = NOW() - INTERVAL 1 DAY WHERE subscription_key = ?')->execute([$key]);

        $result = validate_premium_key($key);

        $this->assertTrue($result['success']);
        $this->assertSame('redeemed', $result['status']);
    }

    private function user(string $name): int
    {
        $suffix = bin2hex(random_bytes(4));
        $this->pdo->prepare("INSERT INTO community_users (username, email, password_hash, role, email_verified, created_at) VALUES (?, ?, 'fake_hash', 'user', 1, NOW())")
            ->execute(["keys_{$name}_{$suffix}", "keys_{$name}_{$suffix}@example.test"]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @return array{0: int, 1: int, 2: string} the buyer, the key's key_order_keys id and the key */
    private function paidOrderWithOneKey(): array
    {
        $userId = $this->user('owner');
        $this->pdo->prepare("
            INSERT INTO key_orders (user_id, organisation, quantity, unit_price, total, stripe_session_id, status, paid_at, environment, created_at)
            VALUES (?, 'Test Centre', 1, 150, 150, ?, 'paid', NOW(), ?, NOW())
        ")->execute([$userId, 'cs_test_' . bin2hex(random_bytes(6)), current_environment()]);
        $orderId = (int) $this->pdo->lastInsertId();
        $key = 'PREM-TEST-' . bin2hex(random_bytes(4));
        $this->pdo->prepare("INSERT INTO premium_subscription_keys (subscription_key, duration_months, plan_tier, redeem_by) VALUES (?, 12, 'premium', NOW() + INTERVAL 2 YEAR)")
            ->execute([$key]);
        $this->pdo->prepare('INSERT INTO key_order_keys (order_id, subscription_key) VALUES (?, ?)')->execute([$orderId, $key]);
        return [$userId, (int) $this->pdo->lastInsertId(), $key];
    }
}
