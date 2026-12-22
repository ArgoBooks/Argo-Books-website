<?php
declare(strict_types=1);

namespace Tests\Integration\License;

use Tests\Helpers\DatabaseTestCase;

final class ValidatePlanTierTest extends DatabaseTestCase
{
    private const DEVICE = 'device-plan-tier-001';

    public function testStripeKeyReportsPremium(): void
    {
        $subscriptionId = 'PREM-TEST-STRP-' . strtoupper(bin2hex(random_bytes(4)));
        $this->pdo->prepare(
            "INSERT INTO premium_subscriptions
             (subscription_id, email, billing_cycle, amount, currency, start_date, end_date, status, payment_method,
              stripe_subscription_id, auto_renew, environment)
             VALUES (?, 'owner@example.test', 'monthly', 15.00, 'CAD', NOW(), DATE_ADD(NOW(), INTERVAL 20 DAY), 'active', 'stripe', ?, 1, ?)"
        )->execute([$subscriptionId, 'sub_test_' . bin2hex(random_bytes(6)), current_environment()]);
        $key = $this->seedRedeemedKey(self::DEVICE, $subscriptionId);

        $result = validate_license($key, self::DEVICE);

        $this->assertTrue($result['success'], json_encode($result));
        $this->assertSame('valid', $result['status']);
        $this->assertSame('premium', $result['plan']);
    }
}
