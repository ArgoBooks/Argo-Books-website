<?php
declare(strict_types=1);

namespace Tests\Integration\Shopify;

use PHPUnit\Framework\TestCase;

/**
 * Pairing a desktop with a store, through pair-claim.php on a local server.
 */
final class PairingTest extends TestCase
{
    use DesktopHarness;

    private function codeRow(string $code): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM shopify_pairing_codes WHERE code = ? AND environment = ?');
        $stmt->execute([$code, current_environment()]);
        return $stmt->fetch();
    }

    private function fixedCode(string $code): void
    {
        $env = current_environment();
        $this->pdo->prepare('DELETE FROM shopify_pairing_codes WHERE code = ? AND environment = ?')->execute([$code, $env]);
        $created = shopify_pairing_code_create($this->pdo, $this->shopId);
        $this->pdo->prepare('UPDATE shopify_pairing_codes SET code = ? WHERE code = ? AND environment = ?')
            ->execute([$code, $created['code'], $env]);
    }

    public function testCodeCreateShapeAndReplacesUnclaimed(): void
    {
        $first = shopify_pairing_code_create($this->pdo, $this->shopId);
        $second = shopify_pairing_code_create($this->pdo, $this->shopId);

        $this->assertMatchesRegularExpression('/^[23456789ABCDEFGHJKMNPQRSTVWXYZ]{6}$/D', $second['code']);
        $this->assertSame(substr($second['code'], 0, 3) . '-' . substr($second['code'], 3), $second['display']);
        $this->assertNotFalse(strtotime($second['expires_at']));

        $stmt = $this->pdo->prepare('SELECT code FROM shopify_pairing_codes WHERE shop_id = ? AND environment = ?');
        $stmt->execute([$this->shopId, current_environment()]);
        $this->assertSame([$second['code']], $stmt->fetchAll(\PDO::FETCH_COLUMN));
        $this->assertSame(['paired' => false, 'company_label' => null, 'code_expired' => false], shopify_pairing_status($this->pdo, $this->shopId));
        unset($first);
    }

    public function testClaimAcceptsLowercaseWithDash(): void
    {
        $this->fixedCode('K7Q4PX');

        $response = $this->claimCode('k7q-4px', 'a7-device-raw');

        $this->assertSame(200, $response['status'], $response['body']);
        $json = $response['json'];
        $this->assertTrue($json['success']);
        $this->assertMatchesRegularExpression('/^sc_[0-9a-f]{48}$/D', $json['connection_token']);
        $this->assertSame(['domain' => $this->domain, 'name' => 'Maple Goods', 'currency' => 'CAD', 'timezone' => 'America/Toronto'], $json['shop']);
        $this->assertSame('2026-01-01', $json['import_from'], 'import_from falls back to indexed_from until Connect step 3');
        $this->assertSame('free', $json['plan']);
        $this->assertNull($json['license_key']);

        $code = $this->codeRow('K7Q4PX');
        $this->assertNotNull($code['claimed_at']);
        $connection = $this->connection((int) $code['connection_id']);
        $this->assertSame(hash('sha256', $json['connection_token']), $connection['token_hash']);
        $this->assertSame(hash('sha256', 'a7-device-raw'), $connection['owner_identity_hash']);
        $this->assertSame('a7-device-raw', $connection['device_id']);
        $this->assertSame('company-a7', $connection['company_uid']);
        $this->assertSame('Maple Goods Ltd', $connection['company_label']);
        $this->assertSame('2.0.28', $connection['app_version']);
        $this->assertNull($connection['ended_at']);

        $this->assertSame(['paired' => true, 'company_label' => 'Maple Goods Ltd', 'code_expired' => false], shopify_pairing_status($this->pdo, $this->shopId));
    }

    public function testImportFromIsNullBeforeAnything(): void
    {
        $this->setShop('indexed_from', null);
        $this->fixedCode('K7Q4PY');

        $response = $this->claimCode('K7Q4PY', 'a7-device-raw');

        $this->assertSame(200, $response['status'], $response['body']);
        $this->assertArrayHasKey('import_from', $response['json']);
        $this->assertNull($response['json']['import_from']);
    }

    public function testExpiredCodeFails(): void
    {
        $code = shopify_pairing_code_create($this->pdo, $this->shopId);
        $this->pdo->prepare('UPDATE shopify_pairing_codes SET expires_at = DATE_SUB(NOW(), INTERVAL 1 SECOND) WHERE code = ? AND environment = ?')
            ->execute([$code['code'], current_environment()]);

        $response = $this->claimCode($code['display'], 'a7-device-raw');

        $this->assertSame(400, $response['status']);
        $this->assertSame('INVALID_CODE', $response['json']['errorCode']);
        $this->assertSame("That code didn't work. Check it in Shopify or get a new one.", $response['json']['message']);
        $this->assertNull($this->codeRow($code['code'])['claimed_at']);
        $this->assertTrue(shopify_pairing_status($this->pdo, $this->shopId)['code_expired']);
    }

    public function testUsedCodeFails(): void
    {
        $code = shopify_pairing_code_create($this->pdo, $this->shopId);

        $this->assertSame(200, $this->claimCode($code['code'], 'a7-device-one')['status']);
        $again = $this->claimCode($code['code'], 'a7-device-two');

        $this->assertSame(400, $again['status']);
        $this->assertSame('INVALID_CODE', $again['json']['errorCode']);
    }

    public function testUninstalledShopCodeFails(): void
    {
        $code = shopify_pairing_code_create($this->pdo, $this->shopId);
        shopify_shop_uninstalled($this->pdo, $this->shopId);

        $this->assertSame(400, $this->claimCode($code['code'], 'a7-device-raw')['status']);
    }

    public function testNewClaimReplacesOldConnection(): void
    {
        $old = $this->claimCode(shopify_pairing_code_create($this->pdo, $this->shopId)['code'], 'a7-device-one')['json']['connection_token'];
        $new = $this->claimCode(shopify_pairing_code_create($this->pdo, $this->shopId)['code'], 'a7-device-two')['json']['connection_token'];

        $refused = $this->desktop($old, 'GET', '/api/shopify/pending.php?count_only=1');
        $this->assertSame(409, $refused['status']);
        $this->assertSame('CONNECTION_REPLACED', $refused['json']['errorCode']);

        $accepted = $this->desktop($new, 'GET', '/api/shopify/pending.php?count_only=1');
        $this->assertSame(200, $accepted['status'], $accepted['body']);

        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM shopify_connections WHERE shop_id = ? AND environment = ? AND ended_at IS NULL');
        $stmt->execute([$this->shopId, current_environment()]);
        $this->assertSame(1, (int) $stmt->fetchColumn());
    }

    public function testFailedClaimsAreRateLimited(): void
    {
        for ($i = 1; $i <= 10; $i++) {
            $this->assertSame(400, $this->claimCode('ZZZ' . sprintf('%03d', $i), 'a7-device-raw')['status'], "failure {$i}");
        }

        $eleventh = $this->claimCode('ZZZ011', 'a7-device-raw');

        $this->assertSame(429, $eleventh['status']);
        $this->assertSame('RATE_LIMITED', $eleventh['json']['errorCode']);
    }

    public function testMissingDeviceIdIs400(): void
    {
        $code = shopify_pairing_code_create($this->pdo, $this->shopId);

        $response = $this->call('POST', '/api/shopify/pair-claim.php', ['code' => $code['code'], 'company_uid' => 'company-a7', 'company_label' => 'x', 'app_version' => '2.0.28']);

        $this->assertSame(400, $response['status']);
        $this->assertNull($this->codeRow($code['code'])['claimed_at']);
    }

    public function testClaimOnPaidPlanBindsKey(): void
    {
        $this->assertTrue(shopify_plan_apply($this->pdo, $this->shopId, self::paidPlan()));
        $key = (string) $this->shop()['subscription_id'];
        $this->assertNotSame('', $key);

        $response = $this->claimCode(shopify_pairing_code_create($this->pdo, $this->shopId)['code'], 'a7-paid-device');

        $this->assertSame(200, $response['status'], $response['body']);
        $this->assertSame('premium', $response['json']['plan']);
        $this->assertSame($key, $response['json']['license_key']);

        $stmt = $this->pdo->prepare('SELECT device_id, redeemed_at FROM premium_subscription_keys WHERE subscription_key = ?');
        $stmt->execute([$key]);
        $row = $stmt->fetch();
        $this->assertSame('a7-paid-device', $row['device_id']);
        $this->assertNotNull($row['redeemed_at']);
        $this->assertSame('valid', validate_license($key, 'a7-paid-device')['status']);
    }

    public function testPairingFromAnotherComputerRebindsKey(): void
    {
        shopify_plan_apply($this->pdo, $this->shopId, self::paidPlan('premium-payroll'));
        $key = (string) $this->shop()['subscription_id'];

        $this->claimCode(shopify_pairing_code_create($this->pdo, $this->shopId)['code'], 'a7-old-computer');
        $response = $this->claimCode(shopify_pairing_code_create($this->pdo, $this->shopId)['code'], 'a7-new-computer');

        $this->assertSame('premium-payroll', $response['json']['plan']);
        $this->assertSame($key, $response['json']['license_key']);
        $this->assertSame('valid', validate_license($key, 'a7-new-computer')['status']);
        $this->assertSame('wrong_device', validate_license($key, 'a7-old-computer')['status']);
    }

    public function testDisconnectEndsConnection(): void
    {
        $pair = $this->pairInProcess();

        $response = $this->desktop($pair['token'], 'POST', '/api/shopify/disconnect.php');

        $this->assertSame(200, $response['status'], $response['body']);
        $this->assertTrue($response['json']['success']);
        $this->assertSame('disconnected', $this->connection($pair['connection_id'])['ended_reason']);
        $after = $this->desktop($pair['token'], 'GET', '/api/shopify/pending.php?count_only=1');
        $this->assertSame(409, $after['status']);
        $this->assertSame('DISCONNECTED', $after['json']['errorCode']);
    }

    public function testUnknownTokenIs401(): void
    {
        $response = $this->desktop('sc_' . str_repeat('0', 48), 'GET', '/api/shopify/pending.php?count_only=1');

        $this->assertSame(401, $response['status']);
        $this->assertSame('INVALID_CONNECTION', $response['json']['errorCode']);
    }

    public function testSuccessfulClaimDoesNotCountTowardTheLimit(): void
    {
        for ($i = 1; $i <= 9; $i++) {
            $this->assertSame(400, $this->claimCode('ZZZ' . sprintf('%03d', $i), 'a7-device-raw')['status'], "failure {$i}");
        }
        $this->assertSame(200, $this->claimCode(shopify_pairing_code_create($this->pdo, $this->shopId)['code'], 'a7-device-raw')['status']);
        $this->assertSame(400, $this->claimCode('ZZZ010', 'a7-device-raw')['status'], 'the success left room for a tenth failure');

        $this->assertSame(429, $this->claimCode('ZZZ011', 'a7-device-raw')['status']);
    }

    public function testReinstalledShopStillTellsOldConnectionItWasUninstalled(): void
    {
        $pair = $this->pairInProcess();
        shopify_shop_uninstalled($this->pdo, $this->shopId);
        shopify_shop_upsert($this->pdo, $this->domain);
        $this->assertNull($this->shop()['uninstalled_at']);

        $response = $this->desktop($pair['token'], 'GET', '/api/shopify/pending.php?count_only=1');

        $this->assertSame(410, $response['status']);
        $this->assertSame('SHOP_UNINSTALLED', $response['json']['errorCode']);
        $again = $this->claimCode(shopify_pairing_code_create($this->pdo, $this->shopId)['code'], 'a7-device-raw');
        $this->assertSame(200, $again['status'], $again['body']);
    }

    public function testPairingKeepsTheComputersStripeKey(): void
    {
        $tag = strtoupper(bin2hex(random_bytes(4)));
        $stripeSubscription = 'PREM-TEST-STRIPE-' . $tag;
        $stripeKey = 'PREM-TEST-SKEY-' . $tag;
        $this->pdo->prepare(
            "INSERT INTO premium_subscriptions (subscription_id, billing_cycle, amount, currency, start_date, end_date, status, payment_method, auto_renew, environment)
             VALUES (?, 'yearly', 150.00, 'CAD', NOW(), DATE_ADD(NOW(), INTERVAL 1 YEAR), 'active', 'stripe', 1, ?)"
        )->execute([$stripeSubscription, current_environment()]);
        $this->pdo->prepare(
            'INSERT INTO premium_subscription_keys (subscription_key, subscription_id, duration_months, device_id, redeemed_at, created_at)
             VALUES (?, ?, 12, ?, DATE_SUB(NOW(), INTERVAL 30 DAY), NOW())'
        )->execute([$stripeKey, $stripeSubscription, 'a7-stripe-computer']);
        $keyRow = function () use ($stripeKey): array {
            $stmt = $this->pdo->prepare('SELECT subscription_key, subscription_id, device_id, redeemed_at, disabled_at FROM premium_subscription_keys WHERE subscription_key = ?');
            $stmt->execute([$stripeKey]);
            return $stmt->fetch();
        };

        try {
            $before = $keyRow();
            $this->assertSame('valid', validate_license($stripeKey, 'a7-stripe-computer')['status']);
            shopify_plan_apply($this->pdo, $this->shopId, self::paidPlan());

            $response = $this->claimCode(shopify_pairing_code_create($this->pdo, $this->shopId)['code'], 'a7-stripe-computer');

            $this->assertSame(200, $response['status'], $response['body']);
            $this->assertNotSame($stripeKey, $response['json']['license_key']);
            $this->assertSame($before, $keyRow());
            $this->assertSame('valid', validate_license($stripeKey, 'a7-stripe-computer')['status']);
            $this->assertSame('valid', validate_license((string) $response['json']['license_key'], 'a7-stripe-computer')['status']);
        } finally {
            $this->pdo->prepare('DELETE FROM premium_subscription_keys WHERE subscription_key = ?')->execute([$stripeKey]);
            $this->pdo->prepare('DELETE FROM premium_subscriptions WHERE subscription_id = ?')->execute([$stripeSubscription]);
        }
    }
}
