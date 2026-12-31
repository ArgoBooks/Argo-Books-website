<?php
declare(strict_types=1);

namespace Tests\Integration\Partners;

use Tests\Helpers\IntegrationTestCase;

require_once PROJECT_ROOT . '/partners/lib/key_orders.php';

/**
 * A bulk key order from Stripe's checkout to its keys, and a refund turning the unentered ones off.
 * key_order_fulfil() opens its own transaction, so rows are cleaned up by hand.
 */
final class KeyOrderFulfilTest extends IntegrationTestCase
{
    /** @var list<array{0: string, 1: mixed}> */
    private array $stripeCalls = [];
    private int $userId;

    protected function setUp(): void
    {
        parent::setUp();
        $suffix = bin2hex(random_bytes(4));
        $this->pdo->prepare("INSERT INTO community_users (username, email, password_hash, role, email_verified, created_at) VALUES (?, ?, 'fake_hash', 'user', 1, NOW())")
            ->execute(["keyorder_{$suffix}", "keyorder_{$suffix}@example.test"]);
        $this->userId = (int) $this->pdo->lastInsertId();
        premium_stripe_fake(function (string $op, mixed $arg): ?array {
            $this->stripeCalls[] = [$op, $arg];
            return $op === 'checkout.create' ? ['id' => 'cs_test_keys_' . bin2hex(random_bytes(4)), 'url' => 'https://checkout.stripe.com/c/pay/keys'] : null;
        });
    }

    protected function tearDown(): void
    {
        premium_stripe_fake(null);
        $keys = $this->pdo->prepare('SELECT ok.subscription_key FROM key_order_keys ok JOIN key_orders o ON o.id = ok.order_id WHERE o.user_id = ?');
        $keys->execute([$this->userId]);
        $keys = $keys->fetchAll(\PDO::FETCH_COLUMN);
        if ($keys !== []) {
            $in = implode(',', array_fill(0, count($keys), '?'));
            $this->pdo->prepare("DELETE FROM premium_subscription_keys WHERE subscription_key IN ($in)")->execute($keys);
        }
        $this->pdo->prepare('DELETE FROM key_orders WHERE user_id = ?')->execute([$this->userId]);
        $this->pdo->prepare('DELETE FROM community_users WHERE id = ?')->execute([$this->userId]);
        parent::tearDown();
    }

    private function startOrder(int $quantity): array
    {
        $url = key_order_start($this->pdo, $this->userId, 'buyer@example.test', 'Test Centre', $quantity, null);
        $this->assertSame('https://checkout.stripe.com/c/pay/keys', $url);
        $stmt = $this->pdo->prepare('SELECT * FROM key_orders WHERE user_id = ? ORDER BY id DESC LIMIT 1');
        $stmt->execute([$this->userId]);
        return $stmt->fetch();
    }

    private function paidSession(array $order, array $extra = []): array
    {
        return $extra + [
            'id' => $order['stripe_session_id'],
            'livemode' => current_environment() === 'production',
            'mode' => 'payment',
            'status' => 'complete',
            'payment_status' => 'paid',
            'payment_intent' => 'pi_test_' . $order['id'],
            'metadata' => [
                'argo_product' => 'premium_keys',
                'argo_key_order' => (string) $order['id'],
                'argo_user_id' => (string) $this->userId,
                'environment' => current_environment(),
            ],
        ];
    }

    private function keyRows(int $orderId): array
    {
        $stmt = $this->pdo->prepare('
            SELECT k.*, (k.redeem_by BETWEEN NOW() + INTERVAL 2 YEAR - INTERVAL 1 MINUTE AND NOW() + INTERVAL 2 YEAR + INTERVAL 1 MINUTE) AS two_years
            FROM key_order_keys ok JOIN premium_subscription_keys k ON k.subscription_key = ok.subscription_key WHERE ok.order_id = ?
        ');
        $stmt->execute([$orderId]);
        return $stmt->fetchAll();
    }

    public function testStartingAnOrderOpensItAtThePriceForItsSize(): void
    {
        $order = $this->startOrder(25);

        $this->assertSame('open', $order['status']);
        $this->assertEquals(135.0, (float) $order['unit_price']);
        $this->assertEquals(3375.0, (float) $order['total']);
        $this->assertStringStartsWith('cs_test_keys_', $order['stripe_session_id']);
        [$op, $params] = $this->stripeCalls[0];
        $this->assertSame('checkout.create', $op);
        $this->assertSame((string) $order['id'], $params['metadata']['argo_key_order']);
        $this->assertSame(25, $params['line_items'][0]['quantity']);
    }

    public function testAPaidOrderMakesItsKeysOnceHoweverOftenItIsReported(): void
    {
        $order = $this->startOrder(3);
        $session = $this->paidSession($order);

        $first = key_order_fulfil($this->pdo, $session);
        $second = key_order_fulfil($this->pdo, $session);

        $this->assertSame('paid', $first['status']);
        $this->assertSame('paid', $second['status']);
        $this->assertSame('pi_test_' . $order['id'], $first['stripe_payment_intent']);
        $keys = $this->keyRows((int) $order['id']);
        $this->assertCount(3, $keys);
        foreach ($keys as $key) {
            $this->assertSame(12, (int) $key['duration_months']);
            $this->assertSame('premium', $key['plan_tier']);
            $this->assertNull($key['email']);
            $this->assertNull($key['redeemed_at']);
            $this->assertSame(1, (int) $key['two_years']);
        }
    }

    public function testASessionThatIsNotAPaidKeyOrderMakesNoKeys(): void
    {
        $order = $this->startOrder(2);

        $this->assertNull(key_order_fulfil($this->pdo, $this->paidSession($order, ['payment_status' => 'unpaid'])));
        $this->assertNull(key_order_fulfil($this->pdo, $this->paidSession($order, ['id' => 'cs_test_someone_else'])));
        $other = $this->paidSession($order);
        $other['metadata']['environment'] = current_environment() === 'production' ? 'sandbox' : 'production';
        $this->assertNull(key_order_fulfil($this->pdo, $other));
        $this->assertSame([], $this->keyRows((int) $order['id']));
    }

    public function testAFullRefundTurnsOffTheKeysNobodyHasEntered(): void
    {
        $order = $this->startOrder(2);
        key_order_fulfil($this->pdo, $this->paidSession($order));
        [$used, $unused] = array_column($this->keyRows((int) $order['id']), 'subscription_key');
        $this->pdo->prepare("UPDATE premium_subscription_keys SET redeemed_at = NOW(), device_id = 'device-test' WHERE subscription_key = ?")->execute([$used]);

        key_order_record_refund($this->pdo, [
            'livemode' => current_environment() === 'production',
            'payment_intent' => 'pi_test_' . $order['id'],
            'amount' => 30000,
            'amount_refunded' => 30000,
        ]);

        $disabled = [];
        foreach ($this->keyRows((int) $order['id']) as $key) {
            $disabled[$key['subscription_key']] = $key['disabled_at'] !== null;
        }
        $this->assertSame([$used => false, $unused => true], $disabled);
        $this->assertSame('refunded', key_order_by_id($this->pdo, (int) $order['id'])['status']);
    }
}
