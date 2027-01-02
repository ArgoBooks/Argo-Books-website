<?php
declare(strict_types=1);

namespace Tests\Integration\Premium;

use Tests\Helpers\IntegrationTestCase;

require_once PROJECT_ROOT . '/premium_stripe.php';

/**
 * Premium bought through Stripe: the checkout it starts, the rows a paid checkout creates, and what renewals, plan changes, cancellations and refunds do to them.
 * The functions under test open their own transactions, so rows are cleaned up by hand.
 */
final class StripePremiumTest extends IntegrationTestCase
{
    /** @var array<int, array{0: string, 1: mixed}> */
    private array $stripeCalls = [];
    /** @var array<int, array{0: string, 1: array}> */
    private array $mails = [];
    /** @var array<string, array> */
    private array $stripeSubscriptions = [];
    private array $invoicePayments = [];
    private int $userId;
    private string $email;
    private ?int $affiliateUserId = null;
    private ?string $savedTrialDays = null;
    private bool $ratesSet = false;
    private array|false $savedRates = false;

    protected function setUp(): void
    {
        parent::setUp();
        $suffix = bin2hex(random_bytes(4));
        $this->email = "premium_{$suffix}@example.test";
        $this->pdo->prepare(
            "INSERT INTO community_users (username, email, password_hash, role, email_verified, created_at)
             VALUES (?, ?, 'fake_hash', 'user', 1, NOW())"
        )->execute(["premium_test_{$suffix}", $this->email]);
        $this->userId = (int) $this->pdo->lastInsertId();

        premium_stripe_fake(function (string $op, mixed $arg): ?array {
            $this->stripeCalls[] = [$op, $arg];
            return match ($op) {
                'price.for' => ['id' => "price_{$arg['plan']}_{$arg['cycle']}"],
                'portal.create' => ['id' => 'bps_test_1', 'url' => 'https://billing.stripe.com/p/session/test_1'],
                'checkout.create' => ['id' => 'cs_test_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_1'],
                'subscription.retrieve' => $this->stripeSubscriptions[$arg] ?? null,
                'invoice_payments.for_payment_intent' => ['data' => $this->invoicePayments[$arg] ?? []],
                default => ['id' => is_string($arg) ? $arg : 'ok'],
            };
        });
        premium_mail_fake(function (string $function, array $args): bool {
            $this->mails[] = [$function, $args];
            return true;
        });
    }

    protected function tearDown(): void
    {
        premium_stripe_fake(null);
        premium_mail_fake(null);

        $keys = $this->pdo->prepare('SELECT subscription_id FROM premium_subscriptions WHERE user_id = ?');
        $keys->execute([$this->userId]);
        $keys = $keys->fetchAll(\PDO::FETCH_COLUMN);
        if ($keys !== []) {
            $in = implode(',', array_fill(0, count($keys), '?'));
            foreach (['premium_subscription_payments', 'referral_events', 'premium_subscription_keys', 'premium_subscriptions'] as $table) {
                $column = $table === 'premium_subscription_keys' ? 'subscription_key' : 'subscription_id';
                $this->pdo->prepare("DELETE FROM $table WHERE $column IN ($in)")->execute($keys);
            }
        }
        $this->pdo->prepare('DELETE FROM community_users WHERE id = ?')->execute([$this->userId]);
        if ($this->affiliateUserId !== null) {
            $this->pdo->prepare('DELETE FROM affiliates WHERE user_id = ?')->execute([$this->affiliateUserId]);
            $this->pdo->prepare('DELETE FROM community_users WHERE id = ?')->execute([$this->affiliateUserId]);
        }
        if ($this->ratesSet) {
            if ($this->savedRates === false) {
                $this->pdo->exec('DELETE FROM exchange_rates WHERE rate_date = CURDATE()');
            } else {
                $this->pdo->prepare('REPLACE INTO exchange_rates (rate_date, rates, source) VALUES (CURDATE(), ?, ?)')
                    ->execute([$this->savedRates['rates'], $this->savedRates['source']]);
            }
        }
        if ($this->savedTrialDays === null) {
            unset($_ENV['AFFILIATE_CUSTOMER_TRIAL_DAYS']);
        } else {
            $_ENV['AFFILIATE_CUSTOMER_TRIAL_DAYS'] = $this->savedTrialDays;
        }
        parent::tearDown();
    }

    private function stripeSubscription(string $id, string $interval = 'month', int $unitAmount = 1500, array $extra = [], string $product = 'argo_books_premium'): array
    {
        return $extra + [
            'id' => $id,
            'object' => 'subscription',
            'livemode' => false,
            'status' => 'active',
            'cancel_at_period_end' => false,
            'cancel_at' => null,
            'ended_at' => null,
            'items' => ['data' => [[
                'id' => "si_$id",
                'current_period_end' => strtotime('+1 month'),
                'price' => ['product' => $product, 'unit_amount' => $unitAmount, 'recurring' => ['interval' => $interval]],
            ]]],
            'latest_invoice' => ['id' => "in_first_$id", 'total_excluding_tax' => $unitAmount, 'total' => $unitAmount, 'amount_paid' => $unitAmount, 'currency' => 'cad'],
        ];
    }

    private function checkoutSession(string $subscriptionId, array $metadata = []): array
    {
        return [
            'id' => 'cs_test_' . $subscriptionId,
            'livemode' => false,
            'mode' => 'subscription',
            'status' => 'complete',
            'payment_status' => 'paid',
            'subscription' => $subscriptionId,
            'customer' => 'cus_test_1',
            'client_reference_id' => (string) $this->userId,
            'metadata' => $metadata + [
                'argo_product' => 'premium',
                'argo_user_id' => (string) $this->userId,
                'environment' => current_environment(),
                'billing_cycle' => 'monthly',
                'argo_plan' => 'premium',
            ],
        ];
    }

    private function buy(string $subscriptionId, string $interval = 'month', int $unitAmount = 1500, string $product = 'argo_books_premium'): array
    {
        $this->stripeSubscriptions[$subscriptionId] = $this->stripeSubscription($subscriptionId, $interval, $unitAmount, product: $product);
        $row = premium_fulfil_checkout($this->pdo, $this->checkoutSession($subscriptionId));
        $this->assertNotNull($row);
        return $row;
    }

    private function row(string $licenseKey): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM premium_subscriptions WHERE subscription_id = ?');
        $stmt->execute([$licenseKey]);
        return $stmt->fetch(\PDO::FETCH_ASSOC);
    }

    private function payments(string $licenseKey): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM premium_subscription_payments WHERE subscription_id = ? ORDER BY id');
        $stmt->execute([$licenseKey]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    private function mailNames(): array
    {
        return array_column($this->mails, 0);
    }

    private function entitled(string $licenseKey): bool
    {
        $stmt = $this->pdo->prepare('SELECT ' . premium_entitlement_columns() . ' FROM premium_subscriptions WHERE subscription_id = ?');
        $stmt->execute([$licenseKey]);
        return premium_subscription_entitled($stmt->fetch(\PDO::FETCH_ASSOC));
    }

    public function test_checkout_goes_to_stripe_with_managed_payments_and_the_price_before_tax(): void
    {
        $url = premium_start_checkout($this->pdo, $this->userId, $this->email, 'yearly', ['visitor_id' => 'v1', 'source_code' => null, 'ip' => '203.0.113.5']);

        $this->assertSame('https://checkout.stripe.com/c/pay/cs_test_1', $url);
        $params = array_values(array_filter($this->stripeCalls, fn($call) => $call[0] === 'checkout.create'))[0][1];
        $this->assertSame('subscription', $params['mode']);
        $this->assertSame(['enabled' => true], $params['managed_payments']);
        $this->assertSame([['price' => 'price_premium_yearly', 'quantity' => 1]], $params['line_items']);
        $this->assertSame($this->email, $params['customer_email']);
        $this->assertSame('yearly', $params['metadata']['billing_cycle']);
        $this->assertSame('203.0.113.5', $params['subscription_data']['metadata']['buyer_ip']);
        $this->assertArrayNotHasKey('source_code', $params['metadata']);
        $this->assertStringContainsString('session_id={CHECKOUT_SESSION_ID}', $params['success_url']);
    }

    public function test_checkout_for_payroll_uses_the_payroll_price_and_records_the_plan(): void
    {
        premium_start_checkout($this->pdo, $this->userId, $this->email, 'monthly', [], 'premium_payroll');

        $params = $this->checkoutParams();
        $this->assertSame([['price' => 'price_premium_payroll_monthly', 'quantity' => 1]], $params['line_items']);
        $this->assertSame('premium_payroll', $params['metadata']['argo_plan']);
        $this->assertSame('premium_payroll', $params['subscription_data']['metadata']['argo_plan']);
    }

    /** An approved affiliate in this environment whose link the tests check out through; returns its source code. */
    private function approvedAffiliate(): string
    {
        $suffix = bin2hex(random_bytes(4));
        $this->pdo->prepare(
            "INSERT INTO community_users (username, email, password_hash, role, email_verified, created_at)
             VALUES (?, ?, 'fake_hash', 'user', 1, NOW())"
        )->execute(["affiliate_test_{$suffix}", "affiliate_{$suffix}@example.test"]);
        $this->affiliateUserId = (int) $this->pdo->lastInsertId();
        $code = "aff-test-{$suffix}";
        $this->pdo->prepare("INSERT INTO affiliates (user_id, source_code, status, environment) VALUES (?, ?, 'approved', ?)")
            ->execute([$this->affiliateUserId, $code, current_environment()]);
        return $code;
    }

    private function checkoutParams(): array
    {
        $calls = array_values(array_filter($this->stripeCalls, fn($call) => $call[0] === 'checkout.create'));
        return end($calls)[1];
    }

    public function test_a_new_customer_from_an_approved_affiliate_gets_the_free_trial(): void
    {
        $this->savedTrialDays = $_ENV['AFFILIATE_CUSTOMER_TRIAL_DAYS'] ?? null;
        $_ENV['AFFILIATE_CUSTOMER_TRIAL_DAYS'] = '30';
        $code = $this->approvedAffiliate();

        premium_start_checkout($this->pdo, $this->userId, $this->email, 'monthly', ['source_code' => $code]);
        $this->assertSame(30, $this->checkoutParams()['subscription_data']['trial_period_days']);

        premium_start_checkout($this->pdo, $this->userId, $this->email, 'monthly', ['source_code' => 'some-ad-campaign']);
        $this->assertArrayNotHasKey('trial_period_days', $this->checkoutParams()['subscription_data']);

        premium_start_checkout($this->pdo, $this->affiliateUserId, 'self@example.test', 'monthly', ['source_code' => $code]);
        $this->assertArrayNotHasKey('trial_period_days', $this->checkoutParams()['subscription_data']);

        $this->buy('sub_had_premium');
        premium_start_checkout($this->pdo, $this->userId, $this->email, 'monthly', ['source_code' => $code]);
        $this->assertArrayNotHasKey('trial_period_days', $this->checkoutParams()['subscription_data']);
    }

    public function test_a_trial_records_no_payment_and_its_first_charge_counts_as_the_first_payment(): void
    {
        $this->stripeSubscriptions['sub_trial'] = $this->stripeSubscription('sub_trial', extra: [
            'status' => 'trialing',
            'latest_invoice' => ['id' => 'in_trial_start', 'total_excluding_tax' => 0, 'currency' => 'cad'],
        ]);
        $row = premium_fulfil_checkout($this->pdo, ['payment_status' => 'no_payment_required'] + $this->checkoutSession('sub_trial'));
        $this->assertNotNull($row);
        $this->assertSame([], $this->payments($row['subscription_id']));
        $this->assertTrue($this->entitled($row['subscription_id']));

        premium_record_invoice_paid($this->pdo, [
            'id' => 'in_after_trial',
            'livemode' => false,
            'billing_reason' => 'subscription_cycle',
            'total_excluding_tax' => 1500,
            'total' => 1695,
            'amount_paid' => 1695,
            'currency' => 'cad',
            'parent' => ['subscription_details' => ['subscription' => 'sub_trial']],
            'lines' => ['data' => [['period' => ['end' => strtotime('+2 months')]]]],
        ]);

        $payments = $this->payments($row['subscription_id']);
        $this->assertCount(1, $payments);
        $this->assertSame('initial', $payments[0]['payment_type']);
        $this->assertSame('15.00', $payments[0]['amount']);
    }

    public function test_a_plan_switch_that_ends_a_trial_counts_as_the_first_payment_and_sets_the_new_period(): void
    {
        $this->stripeSubscriptions['sub_trial_switch'] = $this->stripeSubscription('sub_trial_switch', extra: [
            'status' => 'trialing',
            'latest_invoice' => ['id' => 'in_trial_switch_start', 'total_excluding_tax' => 0, 'currency' => 'cad'],
        ]);
        $row = premium_fulfil_checkout($this->pdo, ['payment_status' => 'no_payment_required'] + $this->checkoutSession('sub_trial_switch'));
        $this->assertNotNull($row);
        $this->pdo->prepare('UPDATE premium_subscriptions SET end_date = NOW() + INTERVAL 60 DAY WHERE id = ?')->execute([$row['id']]);
        $newPeriodEnd = strtotime('+30 days');

        premium_record_invoice_paid($this->pdo, [
            'id' => 'in_trial_switch',
            'livemode' => false,
            'billing_reason' => 'subscription_update',
            'total_excluding_tax' => 3000,
            'total' => 3390,
            'amount_paid' => 3390,
            'currency' => 'cad',
            'parent' => ['subscription_details' => ['subscription' => 'sub_trial_switch']],
            'lines' => ['data' => [['amount' => 3000, 'period' => ['end' => $newPeriodEnd]]]],
        ]);

        $payments = $this->payments($row['subscription_id']);
        $this->assertCount(1, $payments);
        $this->assertSame('initial', $payments[0]['payment_type']);
        $this->assertSame('30.00', $payments[0]['amount']);
        $end = $this->pdo->prepare('SELECT UNIX_TIMESTAMP(end_date) FROM premium_subscriptions WHERE id = ?');
        $end->execute([$row['id']]);
        $this->assertSame($newPeriodEnd, (int) $end->fetchColumn());
    }

    public function test_a_returning_customer_whose_first_invoice_is_paid_from_credit_records_no_payment(): void
    {
        $this->stripeSubscriptions['sub_first_credit'] = $this->stripeSubscription('sub_first_credit', extra: [
            'latest_invoice' => ['id' => 'in_first_credit', 'total_excluding_tax' => 1500, 'total' => 1500, 'amount_paid' => 0, 'currency' => 'cad'],
        ]);
        $row = premium_fulfil_checkout($this->pdo, $this->checkoutSession('sub_first_credit'));
        $this->assertNotNull($row);
        $this->assertSame([], $this->payments($row['subscription_id']));
        $this->assertTrue($this->entitled($row['subscription_id']));
    }

    public function test_a_renewal_paid_from_customer_credit_records_no_payment_but_moves_the_end_date(): void
    {
        $row = $this->buy('sub_credit');
        $nextEnd = strtotime('+2 months');

        premium_record_invoice_paid($this->pdo, [
            'id' => 'in_from_credit',
            'livemode' => false,
            'billing_reason' => 'subscription_cycle',
            'total_excluding_tax' => 1500,
            'total' => 1695,
            'amount_paid' => 0,
            'currency' => 'cad',
            'parent' => ['subscription_details' => ['subscription' => 'sub_credit']],
            'lines' => ['data' => [['period' => ['end' => $nextEnd]]]],
        ]);

        $this->assertCount(1, $this->payments($row['subscription_id']));
        $end = $this->pdo->prepare('SELECT UNIX_TIMESTAMP(end_date) FROM premium_subscriptions WHERE id = ?');
        $end->execute([$row['id']]);
        $this->assertSame($nextEnd, (int) $end->fetchColumn());
    }

    public function test_a_renewal_partly_paid_from_customer_credit_records_the_collected_share_before_tax(): void
    {
        $row = $this->buy('sub_part_credit');

        premium_record_invoice_paid($this->pdo, [
            'id' => 'in_part_credit',
            'livemode' => false,
            'billing_reason' => 'subscription_cycle',
            'total_excluding_tax' => 1500,
            'total' => 1695,
            'amount_paid' => 1000,
            'currency' => 'cad',
            'parent' => ['subscription_details' => ['subscription' => 'sub_part_credit']],
            'lines' => ['data' => [['period' => ['end' => strtotime('+2 months')]]]],
        ]);

        $payments = $this->payments($row['subscription_id']);
        $this->assertCount(2, $payments);
        $this->assertSame('renewal', $payments[1]['payment_type']);
        $this->assertSame('8.85', $payments[1]['amount']);
    }

    public function test_a_returning_customer_checks_out_as_the_same_stripe_customer(): void
    {
        $this->buy('sub_returning');

        premium_start_checkout($this->pdo, $this->userId, $this->email, 'monthly', []);

        $params = array_values(array_filter($this->stripeCalls, fn($call) => $call[0] === 'checkout.create'))[0][1];
        $this->assertSame('cus_test_1', $params['customer']);
        $this->assertArrayNotHasKey('customer_email', $params);
    }

    public function test_a_paid_checkout_creates_the_key_its_payment_and_its_redeemable_row(): void
    {
        $row = $this->buy('sub_paid', 'year', 15000);

        $this->assertMatchesRegularExpression('/^PREM-[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}$/', $row['subscription_id']);
        $this->assertSame('yearly', $row['billing_cycle']);
        $this->assertSame('150.00', $row['amount']);
        $this->assertSame('active', $row['status']);
        $this->assertSame('stripe', $row['payment_method']);
        $this->assertSame('cus_test_1', $row['stripe_customer_id']);
        $this->assertTrue($this->entitled($row['subscription_id']));

        $payments = $this->payments($row['subscription_id']);
        $this->assertCount(1, $payments);
        $this->assertSame('150.00', $payments[0]['amount']);
        $this->assertSame('initial', $payments[0]['payment_type']);
        $this->assertSame('in_first_sub_paid', $payments[0]['transaction_id']);

        $key = $this->pdo->prepare('SELECT * FROM premium_subscription_keys WHERE subscription_key = ?');
        $key->execute([$row['subscription_id']]);
        $key = $key->fetch(\PDO::FETCH_ASSOC);
        $this->assertSame(12, (int) $key['duration_months']);
        $this->assertNull($key['device_id']);

        $this->assertSame(['send_premium_welcome_email', 'send_premium_new_customer_admin_notification'], $this->mailNames());
    }

    public function test_a_paid_payroll_checkout_creates_a_payroll_row_and_key(): void
    {
        $row = $this->buy('sub_payroll', 'month', 3000, 'argo_books_premium_payroll');

        $this->assertSame('premium_payroll', $row['plan_tier']);
        $this->assertSame('30.00', $row['amount']);
        $key = $this->pdo->prepare('SELECT plan_tier FROM premium_subscription_keys WHERE subscription_key = ?');
        $key->execute([$row['subscription_id']]);
        $this->assertSame('premium_payroll', $key->fetchColumn());
        $welcome = array_values(array_filter($this->mails, fn($mail) => $mail[0] === 'send_premium_welcome_email'))[0][1];
        $this->assertSame('premium_payroll', $welcome[4]);
    }

    public function test_the_success_page_and_stripes_notice_create_only_one_key(): void
    {
        $first = $this->buy('sub_twice');
        $second = premium_fulfil_checkout($this->pdo, $this->checkoutSession('sub_twice'));

        $this->assertSame($first['subscription_id'], $second['subscription_id']);
        $this->assertCount(1, $this->payments($first['subscription_id']));
        $this->assertCount(2, $this->mails);
    }

    public function test_a_checkout_for_another_environment_or_not_yet_paid_is_ignored(): void
    {
        $this->stripeSubscriptions['sub_other'] = $this->stripeSubscription('sub_other');
        $other = current_environment() === 'production' ? 'sandbox' : 'production';

        $this->assertNull(premium_fulfil_checkout($this->pdo, $this->checkoutSession('sub_other', ['environment' => $other])));
        $this->assertNull(premium_fulfil_checkout($this->pdo, ['livemode' => true] + $this->checkoutSession('sub_other')));
        $this->assertNull(premium_fulfil_checkout($this->pdo, ['payment_status' => 'unpaid'] + $this->checkoutSession('sub_other')));
        $this->assertNull(premium_fulfil_checkout($this->pdo, $this->checkoutSession('sub_other', ['argo_product' => 'game'])));
        $this->assertSame([], $this->mails);
    }

    public function test_a_paid_renewal_records_the_payment_once_and_moves_the_end_date(): void
    {
        $row = $this->buy('sub_renew');
        $nextEnd = strtotime('+2 months');
        $invoice = [
            'id' => 'in_renewal_1',
            'livemode' => false,
            'billing_reason' => 'subscription_cycle',
            'total_excluding_tax' => 1500,
            'total' => 1695,
            'amount_paid' => 1695,
            'currency' => 'cad',
            'parent' => ['subscription_details' => ['subscription' => 'sub_renew']],
            'lines' => ['data' => [['period' => ['end' => $nextEnd]]]],
        ];

        premium_record_invoice_paid($this->pdo, $invoice);
        premium_record_invoice_paid($this->pdo, $invoice);

        $payments = $this->payments($row['subscription_id']);
        $this->assertCount(2, $payments);
        $this->assertSame('renewal', $payments[1]['payment_type']);
        $end = $this->pdo->prepare('SELECT UNIX_TIMESTAMP(end_date) FROM premium_subscriptions WHERE id = ?');
        $end->execute([$row['id']]);
        $this->assertSame($nextEnd, (int) $end->fetchColumn());
    }

    public function test_the_first_invoice_is_left_to_the_checkout(): void
    {
        $row = $this->buy('sub_first');

        premium_record_invoice_paid($this->pdo, [
            'id' => 'in_other_first',
            'livemode' => false,
            'billing_reason' => 'subscription_create',
            'total_excluding_tax' => 1500,
            'total' => 1695,
            'amount_paid' => 1695,
            'parent' => ['subscription_details' => ['subscription' => 'sub_first']],
            'lines' => ['data' => [['period' => ['end' => strtotime('+1 month')]]]],
        ]);

        $this->assertCount(1, $this->payments($row['subscription_id']));
    }

    public function test_a_declined_renewal_keeps_premium_for_the_grace_days_and_a_late_payment_restores_it(): void
    {
        $row = $this->buy('sub_declined');
        $this->pdo->prepare('UPDATE premium_subscriptions SET end_date = NOW() - INTERVAL 1 DAY WHERE id = ?')->execute([$row['id']]);

        premium_sync_subscription($this->pdo, $this->stripeSubscription('sub_declined', extra: ['status' => 'past_due']));

        $this->assertSame('past_due', $this->row($row['subscription_id'])['status']);
        $this->assertTrue($this->entitled($row['subscription_id']));

        $this->pdo->prepare('UPDATE premium_subscriptions SET end_date = NOW() - INTERVAL 5 DAY WHERE id = ?')->execute([$row['id']]);
        $this->assertFalse($this->entitled($row['subscription_id']));
        $stmt = $this->pdo->prepare('SELECT ' . premium_entitlement_columns() . ' FROM premium_subscriptions WHERE id = ?');
        $stmt->execute([$row['id']]);
        $this->assertFalse(premium_subscription_may_expire($stmt->fetch(\PDO::FETCH_ASSOC)));

        premium_record_invoice_paid($this->pdo, [
            'id' => 'in_late',
            'livemode' => false,
            'billing_reason' => 'subscription_cycle',
            'total_excluding_tax' => 1500,
            'total' => 1695,
            'amount_paid' => 1695,
            'currency' => 'cad',
            'parent' => ['subscription_details' => ['subscription' => 'sub_declined']],
            'lines' => ['data' => [['period' => ['end' => strtotime('+25 days')]]]],
        ]);

        $this->assertSame('active', $this->row($row['subscription_id'])['status']);
        $this->assertTrue($this->entitled($row['subscription_id']));
    }

    public function test_cancelling_keeps_premium_to_the_end_and_renewing_again_turns_it_back_on(): void
    {
        $row = $this->buy('sub_cancel');
        $this->mails = [];

        premium_sync_subscription($this->pdo, $this->stripeSubscription('sub_cancel', extra: ['cancel_at_period_end' => true]));

        $after = $this->row($row['subscription_id']);
        $this->assertSame('cancelled', $after['status']);
        $this->assertSame(0, (int) $after['auto_renew']);
        $this->assertTrue($this->entitled($row['subscription_id']));
        $this->assertSame(['send_premium_subscription_cancelled_email', 'send_premium_subscription_cancelled_admin_notification'], $this->mailNames());

        $this->mails = [];
        premium_sync_subscription($this->pdo, $this->stripeSubscription('sub_cancel'));

        $this->assertSame('active', $this->row($row['subscription_id'])['status']);
        $this->assertNull($this->row($row['subscription_id'])['cancelled_at']);
        $this->assertSame(['send_premium_subscription_reactivated_email'], $this->mailNames());
    }

    public function test_a_cancelled_subscription_that_runs_out_expires_quietly(): void
    {
        $row = $this->buy('sub_runs_out');
        premium_sync_subscription($this->pdo, $this->stripeSubscription('sub_runs_out', extra: ['cancel_at_period_end' => true]));
        $this->mails = [];

        premium_sync_subscription($this->pdo, $this->stripeSubscription('sub_runs_out', extra: ['status' => 'canceled', 'ended_at' => time()]));

        $this->assertSame('expired', $this->row($row['subscription_id'])['status']);
        $this->assertFalse($this->entitled($row['subscription_id']));
        $this->assertSame([], $this->mails);
    }

    public function test_switching_to_yearly_updates_the_plan_and_the_paid_period(): void
    {
        $row = $this->buy('sub_switch');

        premium_sync_subscription($this->pdo, $this->stripeSubscription('sub_switch', 'year', 15000));
        premium_record_invoice_paid($this->pdo, [
            'id' => 'in_switch',
            'livemode' => false,
            'billing_reason' => 'subscription_update',
            'total_excluding_tax' => 13700,
            'total' => 15481,
            'amount_paid' => 15481,
            'currency' => 'cad',
            'parent' => ['subscription_details' => ['subscription' => 'sub_switch']],
            'lines' => ['data' => [['period' => ['end' => strtotime('+1 year')]]]],
        ]);

        $after = $this->row($row['subscription_id']);
        $this->assertSame('yearly', $after['billing_cycle']);
        $this->assertSame('150.00', $after['amount']);
        $this->assertSame('cycle_change', $this->payments($row['subscription_id'])[1]['payment_type']);
        $this->assertGreaterThan(strtotime('+11 months'), strtotime($after['end_date']));
    }

    public function test_switching_to_monthly_moves_the_paid_period_back_to_the_new_month(): void
    {
        $row = $this->buy('sub_down', 'year', 15000);
        $this->pdo->prepare('UPDATE premium_subscriptions SET end_date = NOW() + INTERVAL 11 MONTH WHERE subscription_id = ?')
            ->execute([$row['subscription_id']]);
        $monthEnd = strtotime('+1 month');

        premium_sync_subscription($this->pdo, $this->stripeSubscription('sub_down', 'month', 1500));
        premium_record_invoice_paid($this->pdo, [
            'id' => 'in_down',
            'livemode' => false,
            'billing_reason' => 'subscription_update',
            'total_excluding_tax' => -12250,
            'total' => -13843,
            'amount_paid' => 0,
            'currency' => 'cad',
            'parent' => ['subscription_details' => ['subscription' => 'sub_down']],
            'lines' => ['data' => [
                ['amount' => -13750, 'period' => ['end' => strtotime('+11 months')]],
                ['amount' => 1500, 'period' => ['end' => $monthEnd]],
            ]],
        ]);

        $stmt = $this->pdo->prepare('SELECT billing_cycle, UNIX_TIMESTAMP(end_date) FROM premium_subscriptions WHERE subscription_id = ?');
        $stmt->execute([$row['subscription_id']]);
        [$cycle, $endDate] = $stmt->fetch(\PDO::FETCH_NUM);
        $this->assertSame('monthly', $cycle);
        $this->assertSame($monthEnd, (int) $endDate);
        $this->assertCount(1, $this->payments($row['subscription_id']));
    }

    public function test_switching_to_payroll_moves_the_tier_whichever_notice_comes_first(): void
    {
        $invoiceFirst = $this->buy('sub_invoice_first');
        $updateFirst = $this->buy('sub_update_first');
        $periodEnd = strtotime('+1 month +3 days');
        $invoice = fn(string $id) => [
            'id' => "in_payroll_$id",
            'livemode' => false,
            'billing_reason' => 'subscription_update',
            'total_excluding_tax' => 1500,
            'total' => 1695,
            'amount_paid' => 1695,
            'currency' => 'cad',
            'parent' => ['subscription_details' => ['subscription' => $id]],
            'lines' => ['data' => [
                ['amount' => -1500, 'period' => ['end' => strtotime('+1 month')]],
                ['amount' => 3000, 'period' => ['end' => $periodEnd]],
            ]],
        ];

        premium_record_invoice_paid($this->pdo, $invoice('sub_invoice_first'));
        premium_sync_subscription($this->pdo, $this->stripeSubscription('sub_invoice_first', 'month', 3000, product: 'argo_books_premium_payroll'));

        premium_sync_subscription($this->pdo, $this->stripeSubscription('sub_update_first', 'month', 3000, product: 'argo_books_premium_payroll'));
        premium_record_invoice_paid($this->pdo, $invoice('sub_update_first'));

        foreach ([$invoiceFirst, $updateFirst] as $before) {
            $stmt = $this->pdo->prepare('SELECT plan_tier, amount, UNIX_TIMESTAMP(end_date) AS end_at FROM premium_subscriptions WHERE id = ?');
            $stmt->execute([$before['id']]);
            $after = $stmt->fetch(\PDO::FETCH_ASSOC);
            $this->assertSame('premium_payroll', $after['plan_tier']);
            $this->assertSame('30.00', $after['amount']);
            $this->assertSame($periodEnd, (int) $after['end_at']);
        }
    }

    public function test_a_checkout_opened_before_the_payroll_plan_keeps_canadian_payroll(): void
    {
        $this->stripeSubscriptions['sub_old_page'] = $this->stripeSubscription('sub_old_page');
        $session = $this->checkoutSession('sub_old_page');
        unset($session['metadata']['argo_plan']);

        $row = premium_fulfil_checkout($this->pdo, $session);

        $this->assertSame('premium_payroll_ca', $row['plan_tier']);
        $key = $this->pdo->prepare('SELECT plan_tier FROM premium_subscription_keys WHERE subscription_key = ?');
        $key->execute([$row['subscription_id']]);
        $this->assertSame('premium_payroll_ca', $key->fetchColumn());
    }

    public function test_switching_back_to_premium_locks_payroll(): void
    {
        $row = $this->buy('sub_payroll_back', 'month', 3000, 'argo_books_premium_payroll');

        premium_sync_subscription($this->pdo, $this->stripeSubscription('sub_payroll_back'));

        $this->assertSame('premium', $this->row($row['subscription_id'])['plan_tier']);
    }

    public function test_a_canadian_payroll_row_keeps_its_tier_on_the_premium_price(): void
    {
        $row = $this->buy('sub_canadian');
        $this->pdo->prepare("UPDATE premium_subscriptions SET plan_tier = 'premium_payroll_ca' WHERE id = ?")->execute([$row['id']]);

        premium_sync_subscription($this->pdo, $this->stripeSubscription('sub_canadian', 'year', 15000));

        $this->assertSame('premium_payroll_ca', $this->row($row['subscription_id'])['plan_tier']);
        $this->assertSame('yearly', $this->row($row['subscription_id'])['billing_cycle']);
    }

    public function test_a_canadian_payroll_row_keeps_canadian_payroll_after_adding_us_payroll_and_moving_back(): void
    {
        $row = $this->buy('sub_round_trip');
        $this->pdo->prepare("UPDATE premium_subscriptions SET plan_tier = 'premium_payroll_ca' WHERE id = ?")->execute([$row['id']]);
        $this->pdo->prepare("UPDATE premium_subscription_keys SET plan_tier = 'premium_payroll_ca' WHERE subscription_key = ?")->execute([$row['subscription_id']]);

        premium_sync_subscription($this->pdo, $this->stripeSubscription('sub_round_trip', 'month', 3000, product: 'argo_books_premium_payroll'));
        $this->assertSame('premium_payroll', $this->row($row['subscription_id'])['plan_tier']);

        premium_sync_subscription($this->pdo, $this->stripeSubscription('sub_round_trip'));
        $this->assertSame('premium_payroll_ca', $this->row($row['subscription_id'])['plan_tier']);
    }

    public function test_a_late_notice_is_synced_from_the_subscription_stripe_holds_now(): void
    {
        $row = $this->buy('sub_late_notice', 'month', 3000, 'argo_books_premium_payroll');
        $stale = $this->stripeSubscription('sub_late_notice');

        premium_sync_latest_subscription($this->pdo, $stale);

        $this->assertContains(['subscription.retrieve', 'sub_late_notice'], $this->stripeCalls);
        $this->assertSame('premium_payroll', $this->row($row['subscription_id'])['plan_tier']);
    }

    public function test_a_notice_is_synced_from_its_own_copy_when_stripe_cannot_be_reached(): void
    {
        $row = $this->buy('sub_notice_only', 'month', 3000, 'argo_books_premium_payroll');
        premium_stripe_fake(fn(string $op, mixed $arg): ?array => null);

        premium_sync_latest_subscription($this->pdo, $this->stripeSubscription('sub_notice_only'));

        $this->assertSame('premium', $this->row($row['subscription_id'])['plan_tier']);
    }

    private function portalCalls(): array
    {
        return array_values(array_map(fn($call) => $call[1], array_filter($this->stripeCalls, fn($call) => $call[0] === 'portal.create')));
    }

    public function test_add_payroll_opens_the_billing_page_at_the_confirm_step(): void
    {
        $row = $this->buy('sub_add_payroll', 'year', 15000);

        $url = premium_billing_portal_url($row, 'premium_payroll');

        $this->assertSame('https://billing.stripe.com/p/session/test_1', $url);
        $this->assertSame(
            ['subscription' => 'sub_add_payroll', 'item' => 'si_sub_add_payroll', 'plan' => 'premium_payroll', 'cycle' => 'yearly'],
            $this->portalCalls()[0]['switch']
        );
        $this->assertSame('cus_test_1', $this->portalCalls()[0]['customer']);
    }

    public function test_add_payroll_falls_back_to_the_plain_billing_page(): void
    {
        $row = $this->buy('sub_add_fallback');
        $portalCalls = 0;
        premium_stripe_fake(function (string $op, mixed $arg) use (&$portalCalls): ?array {
            $this->stripeCalls[] = [$op, $arg];
            return match ($op) {
                'subscription.retrieve' => $this->stripeSubscriptions[$arg] ?? null,
                'portal.create' => ++$portalCalls === 1 ? null : ['id' => 'bps_plain', 'url' => 'https://billing.stripe.com/p/session/plain'],
                default => ['id' => 'ok'],
            };
        });

        $url = premium_billing_portal_url($row, 'premium_payroll');

        $this->assertSame('https://billing.stripe.com/p/session/plain', $url);
        $calls = $this->portalCalls();
        $this->assertCount(2, $calls);
        $this->assertArrayHasKey('switch', $calls[0]);
        $this->assertArrayNotHasKey('switch', $calls[1]);
    }

    public function test_the_billing_page_is_told_the_price_the_subscription_is_on(): void
    {
        $row = $this->buy('sub_older_price');
        $this->stripeSubscriptions['sub_older_price']['items']['data'][0]['price']['id'] = 'price_older_monthly';

        premium_billing_portal_url($row);

        $this->assertSame(
            ['id' => 'price_older_monthly', 'product' => 'argo_books_premium', 'interval' => 'month'],
            $this->portalCalls()[0]['current_price']
        );
    }

    public function test_only_a_stripe_premium_row_can_add_payroll(): void
    {
        $row = $this->buy('sub_can_add');

        $this->assertTrue(premium_can_add_payroll($row));
        $this->assertTrue(premium_can_add_payroll(['plan_tier' => 'premium_payroll_ca'] + $row));
        $this->assertTrue(premium_can_add_payroll(['status' => 'cancelled'] + $row));
        $this->assertFalse(premium_can_add_payroll(['plan_tier' => 'premium_payroll'] + $row));
        $this->assertFalse(premium_can_add_payroll(['status' => 'expired'] + $row));
        $this->assertFalse(premium_can_add_payroll(['payment_method' => 'shopify'] + $row));
        $this->assertFalse(premium_can_add_payroll(['stripe_customer_id' => null] + $row));
    }

    public function test_a_full_refund_ends_premium_now_and_cancels_the_stripe_subscription(): void
    {
        $row = $this->buy('sub_refund');
        $this->invoicePayments['pi_refund'] = [['invoice' => 'in_first_sub_refund']];

        premium_record_refund($this->pdo, ['livemode' => false, 'amount' => 1695, 'amount_refunded' => 1695, 'payment_intent' => 'pi_refund']);

        $this->assertSame('refunded', $this->payments($row['subscription_id'])[0]['status']);
        $this->assertSame('expired', $this->row($row['subscription_id'])['status']);
        $this->assertFalse($this->entitled($row['subscription_id']));
        $this->assertContains(['subscription.cancel', 'sub_refund'], $this->stripeCalls);
    }

    public function test_a_partial_refund_changes_nothing(): void
    {
        $row = $this->buy('sub_partial');
        $this->invoicePayments['pi_partial'] = [['invoice' => 'in_first_sub_partial']];

        premium_record_refund($this->pdo, ['livemode' => false, 'amount' => 1695, 'amount_refunded' => 500, 'payment_intent' => 'pi_partial']);

        $this->assertSame('completed', $this->payments($row['subscription_id'])[0]['status']);
        $this->assertSame('active', $this->row($row['subscription_id'])['status']);
    }

    public function test_deleting_the_account_stops_the_stripe_renewal(): void
    {
        $row = $this->buy('sub_purge');

        $result = purge_pending_account($this->pdo, $this->userId);

        $this->assertTrue($result['success']);
        $this->assertContains(['subscription.cancel_at_period_end', 'sub_purge'], $this->stripeCalls);
        $this->assertSame('cancelled', $this->row($row['subscription_id'])['status']);
    }

    public function test_an_account_is_kept_when_stripe_cannot_stop_its_renewal(): void
    {
        $this->buy('sub_purge_fails');
        premium_stripe_fake(fn(string $op, mixed $arg): ?array => null);

        $result = purge_pending_account($this->pdo, $this->userId);

        $this->assertFalse($result['success']);
        $exists = $this->pdo->prepare('SELECT COUNT(*) FROM community_users WHERE id = ?');
        $exists->execute([$this->userId]);
        $this->assertSame(1, (int) $exists->fetchColumn());
    }

    /** Today's rates against the US dollar: one Canadian dollar buys 85 / 1.37 rupees. */
    private function useRates(): void
    {
        if (!$this->ratesSet) {
            $this->savedRates = $this->pdo->query('SELECT rates, source FROM exchange_rates WHERE rate_date = CURDATE()')->fetch(\PDO::FETCH_ASSOC);
        }
        $this->ratesSet = true;
        $this->pdo->prepare("REPLACE INTO exchange_rates (rate_date, rates, source) VALUES (CURDATE(), ?, 'openexchangerates')")
            ->execute([json_encode(['USD' => 1, 'CAD' => 1.37, 'INR' => 85, 'EUR' => 0.92, 'JPY' => 150])]);
    }

    /** A subscription Stripe bills in rupees from the CAD price's INR option, with its first invoice paid and GST inside the total. */
    private function rupeeSubscription(string $id, string $interval = 'month', int $rupees = 39900, string $product = 'argo_books_premium'): array
    {
        $subscription = $this->stripeSubscription($id, $interval, $interval === 'year' ? 15000 : 1500, product: $product);
        $subscription['currency'] = 'inr';
        $subscription['items']['data'][0]['price']['currency'] = 'cad';
        $subscription['items']['data'][0]['price']['currency_options'] = [
            'cad' => ['unit_amount' => $interval === 'year' ? 15000 : 1500, 'tax_behavior' => 'exclusive'],
            'inr' => ['unit_amount' => $rupees, 'tax_behavior' => 'inclusive'],
        ];
        $subscription['latest_invoice'] = ['id' => "in_first_$id", 'total_excluding_tax' => (int) round($rupees / 1.18), 'total' => $rupees, 'amount_paid' => $rupees, 'currency' => 'inr'];
        return $subscription;
    }

    private function buyInRupees(string $subscriptionId): array
    {
        $this->useRates();
        $this->stripeSubscriptions[$subscriptionId] = $this->rupeeSubscription($subscriptionId);
        $row = premium_fulfil_checkout($this->pdo, $this->checkoutSession($subscriptionId));
        $this->assertNotNull($row);
        return $row;
    }

    /** The checkouts started so far, each with the price group its price was asked for. */
    private function checkouts(): array
    {
        $checkouts = [];
        $group = null;
        foreach ($this->stripeCalls as [$op, $arg]) {
            if ($op === 'price.for') {
                $group = $arg['group'] ?? null;
            } elseif ($op === 'checkout.create') {
                $checkouts[] = ['group' => $group, 'params' => $arg];
            }
        }
        return $checkouts;
    }

    public function test_a_checkout_charges_the_buyers_own_price_in_its_currency(): void
    {
        foreach (['IN', 'US', 'DE', 'JP'] as $country) {
            premium_start_checkout($this->pdo, $this->userId, $this->email, 'monthly', ['country' => $country]);
        }

        $checkouts = $this->checkouts();
        $this->assertSame(['inr_399_3999_799_7999_incl', 'inr'], [$checkouts[0]['group'], $checkouts[0]['params']['currency']]);
        $this->assertSame(['usd_12_120_24_240_excl', 'usd'], [$checkouts[1]['group'], $checkouts[1]['params']['currency']]);
        $this->assertSame(['eur_9_90_incl', 'eur'], [$checkouts[2]['group'], $checkouts[2]['params']['currency']]);
        $this->assertSame(['jpy_980_9800_incl', 'jpy'], [$checkouts[3]['group'], $checkouts[3]['params']['currency']]);
        $this->assertSame('eur_9_90_incl', $checkouts[2]['params']['metadata']['argo_price_group']);
        $this->assertSame('DE', $checkouts[2]['params']['subscription_data']['metadata']['argo_country']);
    }

    public function test_a_checkout_without_a_price_of_its_own_leaves_the_currency_to_stripe(): void
    {
        premium_start_checkout($this->pdo, $this->userId, $this->email, 'monthly', ['country' => 'HK']);
        premium_start_checkout($this->pdo, $this->userId, $this->email, 'monthly', ['country' => 'CA']);
        premium_start_checkout($this->pdo, $this->userId, $this->email, 'monthly', []);

        foreach ($this->checkouts() as $checkout) {
            $this->assertSame('cad', $checkout['group']);
            $this->assertArrayNotHasKey('currency', $checkout['params']);
        }
    }

    public function test_payroll_is_charged_in_each_payroll_countrys_own_currency(): void
    {
        foreach (['US', 'ZA', 'SG', 'IN', 'IE'] as $country) {
            premium_start_checkout($this->pdo, $this->userId, $this->email, 'yearly', ['country' => $country], 'premium_payroll');
        }
        premium_start_checkout($this->pdo, $this->userId, $this->email, 'yearly', [], 'premium_payroll');

        $checkouts = $this->checkouts();
        $this->assertSame(['usd_12_120_24_240_excl', 'usd'], [$checkouts[0]['group'], $checkouts[0]['params']['currency']]);
        $this->assertSame(['zar_99_990_199_1990_incl', 'zar'], [$checkouts[1]['group'], $checkouts[1]['params']['currency']]);
        $this->assertSame(['sgd_12_120_24_240_incl', 'sgd'], [$checkouts[2]['group'], $checkouts[2]['params']['currency']]);
        $this->assertSame(['inr_399_3999_799_7999_incl', 'inr'], [$checkouts[3]['group'], $checkouts[3]['params']['currency']]);
        $this->assertSame(['eur_10_100_20_200_incl', 'eur'], [$checkouts[4]['group'], $checkouts[4]['params']['currency']]);
        $this->assertSame('cad', $checkouts[5]['group']);
        $this->assertArrayNotHasKey('currency', $checkouts[5]['params']);
    }

    public function test_payroll_is_bought_at_the_cad_price_outside_the_payroll_countries(): void
    {
        foreach (['MX', 'DE', 'PR', 'GH'] as $country) {
            premium_start_checkout($this->pdo, $this->userId, $this->email, 'monthly', ['country' => $country], 'premium_payroll');
        }

        $checkouts = $this->checkouts();
        $this->assertCount(4, $checkouts);
        foreach ($checkouts as $checkout) {
            $this->assertSame('cad', $checkout['group']);
            $this->assertArrayNotHasKey('currency', $checkout['params']);
            $this->assertSame('premium_payroll', $checkout['params']['metadata']['argo_plan']);
        }
        $this->assertSame('MX', $checkouts[0]['params']['metadata']['argo_country']);
    }

    public function test_premium_cannot_be_bought_from_a_country_stripe_does_not_sell_to(): void
    {
        foreach (['CN', 'RU', 'ir'] as $country) {
            try {
                premium_start_checkout($this->pdo, $this->userId, $this->email, 'monthly', ['country' => $country]);
                $this->fail("a checkout started from $country");
            } catch (\PremiumNotSoldThere) {
            }
        }
        $this->assertSame([], $this->checkouts());
    }

    public function test_a_customer_billed_in_one_currency_is_only_reused_for_the_same_currency(): void
    {
        $this->useRates();
        $this->stripeSubscriptions['sub_eur_first'] = $this->localSubscription('sub_eur_first', 'eur', 900, 756, 'eur_9_90_incl');
        premium_fulfil_checkout($this->pdo, $this->checkoutSession('sub_eur_first'));

        premium_start_checkout($this->pdo, $this->userId, $this->email, 'monthly', ['country' => 'AT']);
        premium_start_checkout($this->pdo, $this->userId, $this->email, 'monthly', ['country' => 'FR']);
        premium_start_checkout($this->pdo, $this->userId, $this->email, 'monthly', ['country' => 'US']);
        premium_start_checkout($this->pdo, $this->userId, $this->email, 'monthly', ['country' => 'CA']);

        $checkouts = $this->checkouts();
        $this->assertSame('cus_test_1', $checkouts[0]['params']['customer']);
        $this->assertSame('cus_test_1', $checkouts[1]['params']['customer']);
        $this->assertSame('eur_7_70_incl', $checkouts[1]['group']);
        $this->assertArrayNotHasKey('customer', $checkouts[2]['params']);
        $this->assertArrayNotHasKey('customer', $checkouts[3]['params']);
    }

    /** A subscription Stripe bills in $currency from a group price's currency option, with its first invoice paid and the tax inside the total. */
    private function localSubscription(string $id, string $currency, int $amount, int $beforeTax, string $group, string $interval = 'month', string $product = 'argo_books_premium'): array
    {
        $subscription = $this->stripeSubscription($id, $interval, $interval === 'year' ? 15000 : 1500, product: $product);
        $subscription['currency'] = $currency;
        $subscription['items']['data'][0]['price']['id'] = "price_$group";
        $subscription['items']['data'][0]['price']['currency'] = 'cad';
        $subscription['items']['data'][0]['price']['metadata'] = ['argo_price_group' => $group];
        $subscription['items']['data'][0]['price']['currency_options'] = [
            'cad' => ['unit_amount' => $interval === 'year' ? 15000 : 1500, 'tax_behavior' => 'exclusive'],
            $currency => ['unit_amount' => $amount, 'tax_behavior' => 'inclusive'],
        ];
        $subscription['latest_invoice'] = ['id' => "in_first_$id", 'total_excluding_tax' => $beforeTax, 'total' => $amount, 'amount_paid' => $amount, 'currency' => $currency];
        return $subscription;
    }

    public function test_a_paid_checkout_in_a_zero_decimal_currency_stores_whole_yen(): void
    {
        $this->useRates();
        $this->stripeSubscriptions['sub_jpy'] = $this->localSubscription('sub_jpy', 'jpy', 980, 891, 'jpy_980_9800_incl');

        $row = premium_fulfil_checkout($this->pdo, $this->checkoutSession('sub_jpy'));

        // 891 yen before the 10% consumption tax is 8.14 CAD at 150 / 1.37 yen a dollar.
        $this->assertSame('891.00', $row['charged_amount']);
        $this->assertSame('JPY', $row['charged_currency']);
        $this->assertSame('8.14', $row['amount']);
        $this->assertSame('CAD', $row['currency']);
        $this->assertSame('891.00', $this->payments($row['subscription_id'])[0]['charged_amount']);
    }

    public function test_a_paid_checkout_in_euros_stores_the_cad_value_and_the_euros_charged(): void
    {
        $this->useRates();
        $this->stripeSubscriptions['sub_eur'] = $this->localSubscription('sub_eur', 'eur', 900, 756, 'eur_9_90_incl');

        $row = premium_fulfil_checkout($this->pdo, $this->checkoutSession('sub_eur'));

        // 7.56 euros before VAT is 11.26 CAD at 0.92 / 1.37 euros a dollar.
        $this->assertSame('7.56', $row['charged_amount']);
        $this->assertSame('EUR', $row['charged_currency']);
        $this->assertSame('11.26', $row['amount']);
    }

    public function test_a_subscription_records_the_price_group_of_its_stripe_price(): void
    {
        $this->useRates();
        $this->stripeSubscriptions['sub_eur_group'] = $this->localSubscription('sub_eur_group', 'eur', 900, 756, 'eur_9_90_incl');
        $row = premium_fulfil_checkout($this->pdo, $this->checkoutSession('sub_eur_group'));
        $this->assertSame('eur_9_90_incl', $row['price_group']);
        $this->assertNull($this->buy('sub_cad_group')['price_group']);

        $subscription = $this->stripeSubscriptions['sub_eur_group'];
        $subscription['items']['data'][0]['price']['metadata'] = ['argo_price_group' => 'eur_7_70_incl'];
        $subscription['items']['data'][0]['price']['currency_options']['eur']['unit_amount'] = 700;
        premium_sync_subscription($this->pdo, $subscription);

        $this->assertSame('eur_7_70_incl', $this->row($row['subscription_id'])['price_group']);
    }

    public function test_the_billing_page_offers_the_subscribers_own_price_group(): void
    {
        $this->useRates();
        $this->stripeSubscriptions['sub_eur_portal'] = $this->localSubscription('sub_eur_portal', 'eur', 900, 756, 'eur_9_90_incl');
        $row = premium_fulfil_checkout($this->pdo, $this->checkoutSession('sub_eur_portal'));

        premium_billing_portal_url($row, null, 'DE');

        $call = $this->portalCalls()[0];
        $this->assertSame('eur_9_90_incl', $call['premium_group']);
        $this->assertSame('eur_10_100_20_200_incl', $call['payroll_group']);
        $this->assertTrue($call['plan_switching']);
        $this->assertTrue(premium_can_add_payroll($row, 'DE'));
    }

    public function test_a_payroll_subscriber_moves_down_to_their_own_countrys_premium_price(): void
    {
        $this->useRates();
        $subscription = $this->localSubscription('sub_gh_payroll', 'usd', 2400, 2400, 'usd_12_120_24_240_excl', product: 'argo_books_premium_payroll');
        $subscription['metadata'] = ['argo_country' => 'GH'];
        $this->stripeSubscriptions['sub_gh_payroll'] = $subscription;
        $row = premium_fulfil_checkout($this->pdo, $this->checkoutSession('sub_gh_payroll'));

        premium_billing_portal_url($row, null, 'GH');

        $call = $this->portalCalls()[0];
        $this->assertSame('usd_5_50_incl', $call['premium_group']);
        $this->assertSame('usd_12_120_24_240_excl', $call['payroll_group']);
        $this->assertSame('argo_books_premium_payroll', $call['current_price']['product']);
    }

    public function test_a_dollar_subscriber_in_the_us_can_add_payroll_at_the_us_payroll_price(): void
    {
        $this->useRates();
        $subscription = $this->localSubscription('sub_usd_portal', 'usd', 1200, 1200, 'usd_12_120_24_240_excl');
        $subscription['metadata'] = ['argo_country' => 'US'];
        $this->stripeSubscriptions['sub_usd_portal'] = $subscription;
        $row = premium_fulfil_checkout($this->pdo, $this->checkoutSession('sub_usd_portal'));

        $this->assertTrue(premium_can_add_payroll($row, 'US'));
        $this->assertTrue(premium_can_add_payroll($row));
        $this->assertTrue(premium_can_add_payroll($row, 'PR'));
        premium_billing_portal_url($row, 'premium_payroll', 'US');

        $call = $this->portalCalls()[0];
        $this->assertSame('usd_12_120_24_240_excl', $call['premium_group']);
        $this->assertSame('usd_12_120_24_240_excl', $call['payroll_group']);
        $this->assertSame('premium_payroll', $call['switch']['plan']);
    }

    public function test_a_cad_subscriber_can_add_payroll_from_anywhere_premium_is_sold(): void
    {
        $row = $this->buy('sub_cad_where');

        $this->assertTrue(premium_can_add_payroll($row, 'CA'));
        $this->assertTrue(premium_can_add_payroll($row, 'MX'));
        premium_billing_portal_url($row, 'premium_payroll', 'MX');

        $call = $this->portalCalls()[0];
        $this->assertSame('cad', $call['premium_group']);
        $this->assertSame('cad', $call['payroll_group']);
        $this->assertSame('premium_payroll', $call['switch']['plan']);
    }

    public function test_a_subscriber_in_a_country_premium_is_not_sold_in_cannot_change_plan(): void
    {
        $row = $this->buy('sub_cad_unsold');

        $this->assertFalse(premium_can_add_payroll($row, 'RU'));
        premium_billing_portal_url($row, 'premium_payroll', 'RU');
        $call = $this->portalCalls()[0];
        $this->assertFalse($call['plan_switching']);
        $this->assertArrayNotHasKey('switch', $call);

        $rupees = $this->buyInRupees('sub_inr_unsold');
        $this->assertTrue(premium_changes_by_checkout($rupees, 'IN'));
        $this->assertFalse(premium_changes_by_checkout($rupees, 'CN'));
        try {
            premium_start_checkout($this->pdo, $this->userId, $this->email, 'yearly', ['country' => 'CN'], 'premium', $rupees);
            $this->fail('a plan change started from China');
        } catch (\PremiumNotSoldThere) {
        }
    }

    public function test_a_billing_page_for_a_cad_subscriber_uses_the_cad_prices(): void
    {
        $row = $this->buy('sub_cad_portal');

        premium_billing_portal_url($row);

        $this->assertSame('cad', $this->portalCalls()[0]['premium_group']);
        $this->assertSame('cad', $this->portalCalls()[0]['payroll_group']);
    }

    public function test_a_past_cad_buyer_now_in_india_checks_out_as_a_new_stripe_customer(): void
    {
        $this->buy('sub_cad_before_india');

        premium_start_checkout($this->pdo, $this->userId, $this->email, 'monthly', ['country' => 'IN']);

        $params = $this->checkoutParams();
        $this->assertSame('inr', $params['currency']);
        $this->assertArrayNotHasKey('customer', $params);
        $this->assertSame($this->email, $params['customer_email']);
    }

    public function test_an_ended_rupee_subscriber_buying_from_outside_india_checks_out_as_a_new_stripe_customer(): void
    {
        $this->buyInRupees('sub_inr_before_us');

        premium_start_checkout($this->pdo, $this->userId, $this->email, 'monthly', ['country' => 'HK']);

        $params = $this->checkoutParams();
        $this->assertArrayNotHasKey('currency', $params);
        $this->assertArrayNotHasKey('customer', $params);
        $this->assertSame($this->email, $params['customer_email']);
    }

    public function test_a_returning_rupee_subscriber_in_india_checks_out_as_the_same_stripe_customer(): void
    {
        $this->buyInRupees('sub_inr_again');

        premium_start_checkout($this->pdo, $this->userId, $this->email, 'monthly', ['country' => 'IN']);

        $this->assertSame('cus_test_1', $this->checkoutParams()['customer']);
    }

    public function test_a_paid_rupee_checkout_stores_the_cad_value_and_the_rupees_charged(): void
    {
        $row = $this->buyInRupees('sub_inr_paid');

        // 399 rupees with 18% GST inside it is 338.14 before tax, 5.45 CAD at 85 / 1.37 rupees a dollar.
        $this->assertSame('5.45', $row['amount']);
        $this->assertSame('CAD', $row['currency']);
        $this->assertSame('338.14', $row['charged_amount']);
        $this->assertSame('INR', $row['charged_currency']);
        $payment = $this->payments($row['subscription_id'])[0];
        $this->assertSame('initial', $payment['payment_type']);
        $this->assertSame('5.45', $payment['amount']);
        $this->assertSame('CAD', $payment['currency']);
        $this->assertSame('338.14', $payment['charged_amount']);
        $this->assertSame('INR', $payment['charged_currency']);
    }

    public function test_a_rupee_renewal_records_the_rupees_collected_before_gst(): void
    {
        $row = $this->buyInRupees('sub_inr_renew');

        premium_record_invoice_paid($this->pdo, [
            'id' => 'in_inr_renewal',
            'livemode' => false,
            'billing_reason' => 'subscription_cycle',
            'total_excluding_tax' => 33814,
            'total' => 39900,
            'amount_paid' => 39900,
            'currency' => 'inr',
            'parent' => ['subscription_details' => ['subscription' => 'sub_inr_renew']],
            'lines' => ['data' => [['period' => ['end' => strtotime('+2 months')]]]],
        ]);

        $renewal = $this->payments($row['subscription_id'])[1];
        $this->assertSame('renewal', $renewal['payment_type']);
        $this->assertSame('5.45', $renewal['amount']);
        $this->assertSame('338.14', $renewal['charged_amount']);
        $this->assertSame('INR', $renewal['charged_currency']);
    }

    public function test_a_rupee_subscription_keeps_its_rupee_price_through_a_sync(): void
    {
        $row = $this->buyInRupees('sub_inr_sync');
        $subscription = $this->stripeSubscriptions['sub_inr_sync'];
        $subscription['cancel_at_period_end'] = true;

        premium_sync_subscription($this->pdo, $subscription);

        $synced = $this->row($row['subscription_id']);
        $this->assertSame('cancelled', $synced['status']);
        $this->assertSame('5.45', $synced['amount']);
        $this->assertSame('338.14', $synced['charged_amount']);
        $this->assertSame('INR', $synced['charged_currency']);
    }

    public function test_a_sync_without_the_latest_invoice_keeps_the_rupee_price_before_tax(): void
    {
        $row = $this->buyInRupees('sub_inr_notice');
        $notice = $this->stripeSubscriptions['sub_inr_notice'];
        $notice['latest_invoice'] = 'in_first_sub_inr_notice';

        premium_sync_subscription($this->pdo, $notice);

        $synced = $this->row($row['subscription_id']);
        $this->assertSame('5.45', $synced['amount']);
        $this->assertSame('338.14', $synced['charged_amount']);
    }

    /** Today's rates with no rupee rate in them. */
    private function dropRupeeRate(): void
    {
        $this->pdo->prepare("REPLACE INTO exchange_rates (rate_date, rates, source) VALUES (CURDATE(), ?, 'openexchangerates')")
            ->execute([json_encode(['USD' => 1, 'CAD' => 1.37])]);
    }

    public function test_a_rupee_sync_without_a_rupee_rate_keeps_the_cad_amount(): void
    {
        $row = $this->buyInRupees('sub_inr_norate');
        $this->dropRupeeRate();
        $subscription = $this->stripeSubscriptions['sub_inr_norate'];
        $subscription['cancel_at_period_end'] = true;

        premium_sync_subscription($this->pdo, $subscription);

        $synced = $this->row($row['subscription_id']);
        $this->assertSame('5.45', $synced['amount']);
        $this->assertSame('338.14', $synced['charged_amount']);
    }

    public function test_a_rupee_renewal_without_a_rupee_rate_uses_the_subscription_rate(): void
    {
        $row = $this->buyInRupees('sub_inr_norate_renew');
        $this->dropRupeeRate();

        premium_record_invoice_paid($this->pdo, [
            'id' => 'in_inr_norate_renewal',
            'livemode' => false,
            'billing_reason' => 'subscription_cycle',
            'total_excluding_tax' => 33814,
            'total' => 39900,
            'amount_paid' => 39900,
            'currency' => 'inr',
            'parent' => ['subscription_details' => ['subscription' => 'sub_inr_norate_renew']],
            'lines' => ['data' => [['period' => ['end' => strtotime('+2 months')]]]],
        ]);

        $this->assertSame('5.45', $this->payments($row['subscription_id'])[1]['amount']);
    }

    public function test_a_rupee_subscriber_changes_plan_through_a_new_checkout_in_rupees(): void
    {
        $row = $this->buyInRupees('sub_inr_change');

        premium_start_checkout($this->pdo, $this->userId, $this->email, 'yearly', ['country' => 'US'], 'premium_payroll', $row);

        $params = $this->checkoutParams();
        $this->assertSame('inr', $params['currency']);
        $this->assertSame([['price' => 'price_premium_payroll_yearly', 'quantity' => 1]], $params['line_items']);
        $this->assertSame($row['subscription_id'], $params['metadata']['argo_replaces']);
        $this->assertSame('sub_inr_change', $params['metadata']['argo_replaces_subscription']);
        $this->assertSame('cus_test_1', $params['customer']);
        $this->assertArrayNotHasKey('trial_period_days', $params['subscription_data']);
    }

    public function test_a_paid_plan_change_moves_the_key_to_the_new_subscription_and_ends_the_old_one(): void
    {
        $row = $this->buyInRupees('sub_inr_old');
        $this->stripeSubscriptions['sub_inr_new'] = $this->rupeeSubscription('sub_inr_new', 'year', 799900, 'argo_books_premium_payroll');
        $session = $this->checkoutSession('sub_inr_new', ['argo_replaces' => $row['subscription_id'], 'argo_replaces_subscription' => 'sub_inr_old']);

        $moved = premium_fulfil_checkout($this->pdo, $session);
        $again = premium_fulfil_checkout($this->pdo, $session);

        $this->assertSame($row['subscription_id'], $moved['subscription_id']);
        $this->assertSame($moved['id'], $again['id']);
        $this->assertSame('sub_inr_new', $moved['stripe_subscription_id']);
        $this->assertSame('premium_payroll', $moved['plan_tier']);
        $this->assertSame('yearly', $moved['billing_cycle']);
        $this->assertSame('6778.81', $moved['charged_amount']);
        $this->assertSame('active', $moved['status']);
        $rows = $this->pdo->prepare('SELECT COUNT(*) FROM premium_subscriptions WHERE user_id = ?');
        $rows->execute([$this->userId]);
        $this->assertSame(1, (int) $rows->fetchColumn());
        $this->assertSame(['initial', 'cycle_change'], array_column($this->payments($row['subscription_id']), 'payment_type'));
        $ended = array_values(array_filter($this->stripeCalls, fn($call) => $call[0] === 'subscription.end_replaced'));
        $this->assertCount(2, $ended);
        $this->assertSame(['id' => 'sub_inr_old', 'replaced_by' => 'sub_inr_new'], $ended[0][1]);
        $this->assertSame(1, count(array_keys($this->mailNames(), 'send_premium_welcome_email')));
    }

    /** A paid plan change from sub_inr_old to sub_inr_new, with the old subscription's first invoice findable from its payment intent pi_old. */
    private function changedPlan(): array
    {
        $row = $this->buyInRupees('sub_inr_old');
        $this->stripeSubscriptions['sub_inr_new'] = $this->rupeeSubscription('sub_inr_new', 'year', 799900, 'argo_books_premium_payroll');
        premium_fulfil_checkout($this->pdo, $this->checkoutSession('sub_inr_new', ['argo_replaces' => $row['subscription_id'], 'argo_replaces_subscription' => 'sub_inr_old']));
        $this->invoicePayments['pi_old'] = [['invoice' => $this->stripeSubscriptions['sub_inr_old']['latest_invoice']
            + ['parent' => ['subscription_details' => ['subscription' => 'sub_inr_old']]]]];
        return $row;
    }

    public function test_the_plan_change_refund_leaves_the_old_payment_at_what_was_kept(): void
    {
        $row = $this->changedPlan();

        premium_record_refund($this->pdo, ['livemode' => false, 'amount' => 39900, 'amount_refunded' => 13300, 'payment_intent' => 'pi_old']);
        premium_record_refund($this->pdo, ['livemode' => false, 'amount' => 39900, 'amount_refunded' => 13300, 'payment_intent' => 'pi_old']);

        $first = $this->payments($row['subscription_id'])[0];
        $this->assertSame('completed', $first['status']);
        $this->assertSame('225.43', $first['charged_amount']);
        $this->assertSame('3.63', $first['amount']);
        $this->assertSame('active', $this->row($row['subscription_id'])['status']);
    }

    public function test_a_full_refund_of_a_replaced_subscription_keeps_the_license_on_its_new_one(): void
    {
        $row = $this->changedPlan();

        premium_record_refund($this->pdo, ['livemode' => false, 'amount' => 39900, 'amount_refunded' => 39900, 'payment_intent' => 'pi_old']);

        $this->assertSame('refunded', $this->payments($row['subscription_id'])[0]['status']);
        $moved = $this->row($row['subscription_id']);
        $this->assertSame('active', $moved['status']);
        $this->assertTrue($this->entitled($row['subscription_id']));
        $this->assertNotContains(['subscription.cancel', 'sub_inr_new'], $this->stripeCalls);
    }

    public function test_a_second_paid_plan_change_for_the_same_subscription_is_ended_and_refunded(): void
    {
        $row = $this->changedPlan();
        $this->stripeSubscriptions['sub_inr_dup'] = $this->rupeeSubscription('sub_inr_dup');

        $result = premium_fulfil_checkout($this->pdo, $this->checkoutSession('sub_inr_dup', ['argo_replaces' => $row['subscription_id'], 'argo_replaces_subscription' => 'sub_inr_old']));

        $this->assertSame($row['subscription_id'], $result['subscription_id']);
        $this->assertSame('sub_inr_new', $result['stripe_subscription_id']);
        $rows = $this->pdo->prepare('SELECT COUNT(*) FROM premium_subscriptions WHERE user_id = ?');
        $rows->execute([$this->userId]);
        $this->assertSame(1, (int) $rows->fetchColumn());
        $this->assertSame(1, count(array_keys($this->mailNames(), 'send_premium_welcome_email')));
        $this->assertContains(['subscription.end_replaced', ['id' => 'sub_inr_dup', 'replaced_by' => 'sub_inr_new']], $this->stripeCalls);
        $this->assertCount(2, $this->payments($row['subscription_id']));
    }

    public function test_a_plan_change_whose_row_is_gone_gets_a_new_key(): void
    {
        $this->useRates();
        $this->stripeSubscriptions['sub_inr_orphan'] = $this->rupeeSubscription('sub_inr_orphan');

        $row = premium_fulfil_checkout($this->pdo, $this->checkoutSession('sub_inr_orphan', ['argo_replaces' => 'PREM-NO-SUCH-KEY', 'argo_replaces_subscription' => 'sub_gone']));

        $this->assertNotSame('PREM-NO-SUCH-KEY', $row['subscription_id']);
        $this->assertSame('sub_inr_orphan', $row['stripe_subscription_id']);
    }

    public function test_a_rupee_subscriber_cannot_switch_plans_on_the_billing_page(): void
    {
        $row = $this->buyInRupees('sub_inr_portal');

        $this->assertFalse(premium_can_add_payroll($row));
        $this->assertTrue(premium_changes_by_checkout($row));
        $this->assertFalse(premium_changes_by_checkout(['status' => 'past_due'] + $row));
        premium_billing_portal_url($row, 'premium_payroll');
        $calls = $this->portalCalls();
        $this->assertCount(1, $calls);
        $this->assertFalse($calls[0]['plan_switching']);
        $this->assertArrayNotHasKey('switch', $calls[0]);
    }
}
