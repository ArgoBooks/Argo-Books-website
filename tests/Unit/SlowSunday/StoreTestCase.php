<?php
declare(strict_types=1);

namespace Tests\Unit\SlowSunday;

use Tests\Helpers\DatabaseTestCase;

require_once PROJECT_ROOT . '/slowsunday/lib/restore.php';
require_once PROJECT_ROOT . '/slowsunday/lib/refunds.php';

/**
 * Runs in sandbox with Stripe and email replaced by stand-ins that record every call.
 */
abstract class StoreTestCase extends DatabaseTestCase
{
    /** @var array<int, array{to:string, subject:string, html:string, text:string, opts:array}> */
    protected array $mails = [];
    protected bool $mailWorks = true;
    /** @var array<string, array> Checkout Sessions Stripe knows, by id. */
    protected array $sessions = [];
    /** @var array<string, array> Charges Stripe knows, by id. */
    protected array $charges = [];
    protected bool $stripeDown = false;
    protected int $retrieves = 0;
    private mixed $savedAppEnv;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedAppEnv = $_ENV['APP_ENV'] ?? null;
        $_ENV['APP_ENV'] = 'sandbox';

        slowsunday_mail_fake(function (string $to, string $subject, string $html, string $text, array $opts = []): bool {
            if (!$this->mailWorks) {
                return false;
            }
            $this->mails[] = compact('to', 'subject', 'html', 'text', 'opts');
            return true;
        });

        slowsunday_stripe_fake(function (string $op, mixed $arg): ?array {
            if ($this->stripeDown) {
                return null;
            }
            if ($op === 'create') {
                $id = 'cs_test_' . bin2hex(random_bytes(8));
                $this->sessions[$id] = [
                    'id' => $id, 'status' => 'open', 'payment_status' => 'unpaid', 'livemode' => false, 'metadata' => $arg['metadata'],
                    'amount_total' => $arg['line_items'][0]['price_data']['unit_amount'], 'currency' => 'cad',
                ];
                return ['id' => $id, 'url' => 'https://checkout.stripe.com/c/pay/' . $id];
            }
            if ($op === 'charge') {
                return $this->charges[$arg] ?? null;
            }
            $this->retrieves++;
            return $this->sessions[$arg] ?? null;
        });
    }

    protected function tearDown(): void
    {
        slowsunday_mail_fake(null);
        slowsunday_stripe_fake(null);
        if ($this->savedAppEnv === null) {
            unset($_ENV['APP_ENV']);
        } else {
            $_ENV['APP_ENV'] = $this->savedAppEnv;
        }
        parent::tearDown();
    }

    protected function install(): string
    {
        return bin2hex(random_bytes(32));
    }

    /**
     * Opens a checkout for the install and has the buyer pay it at Stripe.
     */
    protected function payAtStripe(string $gameId, string $install, string $email = 'Player@Example.test'): array
    {
        $url = slowsunday_create_checkout($this->pdo, slowsunday_game($gameId), $install);
        $id = $this->sessionBehind($url);
        $this->sessions[$id] = array_merge($this->sessions[$id], [
            'status' => 'complete',
            'payment_status' => 'paid',
            'customer_details' => ['email' => $email],
            'payment_intent' => 'pi_test_' . bin2hex(random_bytes(6)),
        ]);
        return $this->sessions[$id];
    }

    /**
     * The Stripe session id behind the buy link a game's checkout answers.
     */
    protected function sessionBehind(string $buyUrl): string
    {
        $stmt = $this->pdo->prepare('SELECT session_id FROM slowsunday_checkouts WHERE buy_token = ?');
        $stmt->execute([substr($buyUrl, strrpos($buyUrl, '=') + 1)]);
        return (string) $stmt->fetchColumn();
    }

    /**
     * A dispute of the paid session's charge, as the charge.dispute.closed event gives it, with the charge Stripe answers for it.
     */
    protected function disputeOf(array $session, string $status, bool $livemode = false): array
    {
        $chargeId = 'ch_test_' . bin2hex(random_bytes(6));
        $this->charges[$chargeId] = [
            'id' => $chargeId, 'object' => 'charge', 'payment_intent' => $session['payment_intent'], 'livemode' => false,
            'refunded' => false, 'disputed' => true, 'metadata' => $session['metadata'],
        ];
        return ['id' => 'dp_test_' . bin2hex(random_bytes(6)), 'object' => 'dispute', 'charge' => $chargeId, 'payment_intent' => $session['payment_intent'], 'status' => $status, 'livemode' => $livemode];
    }

    /**
     * A second database connection, standing in for another request running at the same time.
     */
    protected function otherConnection(): \PDO
    {
        return new \PDO(
            "mysql:host={$_ENV['DB_HOST']};dbname={$_ENV['DB_NAME']};charset=utf8mb4",
            $_ENV['DB_USERNAME'],
            $_ENV['DB_PASSWORD'],
            [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
        );
    }

    protected function countRows(string $sql, array $params = []): int
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }
}
