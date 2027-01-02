<?php
declare(strict_types=1);

namespace Tests\Integration\Sync;

use Tests\Helpers\DatabaseTestCase;

require_once PROJECT_ROOT . '/api/receipt/scan_quota.php';

/** A phone's receipt reads count against the plan of the desktop that receives its company, so reinstalling the phone never resets the allowance. */
final class PhoneScanQuotaTest extends DatabaseTestCase
{
    private const OWNER = 'owner-hash-phone-scan';
    private const COMPANY = 'company-phone-scan';

    public function test_an_unknown_token_is_nobody(): void
    {
        $this->assertNull(receipt_scan_quota_identity_for_phone($this->pdo, 'no-such-token'));
    }

    public function test_a_free_desktop_shares_its_device_counter_with_the_phone(): void
    {
        $desktopHash = hash('sha256', 'desktop-machine');
        $this->seedReceiver(null, $desktopHash);

        $identity = receipt_scan_quota_identity_for_phone($this->pdo, $this->seedPhone('token-1'));

        $this->assertSame('free', $identity['tier']);
        $this->assertSame(receipt_scan_quota_identity($this->pdo, '', $desktopHash)['identifier'], $identity['identifier']);
    }

    public function test_a_premium_desktop_gives_the_phone_its_allowance(): void
    {
        $this->seedSubscription('PREM-PHONE-SCAN-SUB', (new \DateTime('+30 days'))->format('Y-m-d H:i:s'));
        $this->pdo->prepare("UPDATE premium_subscriptions SET environment = 'sandbox' WHERE subscription_id = ?")->execute(['PREM-PHONE-SCAN-SUB']);
        $key = $this->seedRedeemedKey('desktop-machine', 'PREM-PHONE-SCAN-SUB');
        $this->seedReceiver($key, hash('sha256', 'desktop-machine'));

        $identity = receipt_scan_quota_identity_for_phone($this->pdo, $this->seedPhone('token-1'));

        $this->assertSame('premium', $identity['tier']);
        $this->assertSame($key, $identity['identifier']);
    }

    public function test_a_lapsed_license_falls_back_to_the_desktops_free_counter(): void
    {
        $desktopHash = hash('sha256', 'desktop-machine');
        $this->seedReceiver('PREM-NOT-A-REAL-KEY', $desktopHash);

        $identity = receipt_scan_quota_identity_for_phone($this->pdo, $this->seedPhone('token-1'));

        $this->assertSame('free', $identity['tier']);
        $this->assertSame('device_' . $desktopHash, $identity['identifier']);
    }

    public function test_before_any_desktop_receives_the_company_keeps_one_counter_across_reinstalls(): void
    {
        $first = receipt_scan_quota_identity_for_phone($this->pdo, $this->seedPhone('token-1'));
        $reinstalled = receipt_scan_quota_identity_for_phone($this->pdo, $this->seedPhone('token-2'));

        $this->assertSame('free', $first['tier']);
        $this->assertSame($first['identifier'], $reinstalled['identifier']);
    }

    public function test_a_phone_from_the_other_environment_is_nobody(): void
    {
        $this->assertNull(receipt_scan_quota_identity_for_phone($this->pdo, $this->seedPhone('token-1', 'production')));
    }

    private function seedPhone(string $token, string $environment = 'sandbox'): string
    {
        $this->pdo->prepare(
            'INSERT INTO mobile_sync_devices (environment, device_token_hash, owner_identity_hash, company_uid, device_label) VALUES (?, ?, ?, ?, ?)'
        )->execute([$environment, hash('sha256', $token), self::OWNER, self::COMPANY, 'Phone']);
        return $token;
    }

    private function seedReceiver(?string $licenseKey, ?string $desktopHash): void
    {
        $this->pdo->prepare(
            "INSERT INTO mobile_sync_receivers (environment, owner_identity_hash, company_uid, receiver_key, receiver_label, license_key_enc, desktop_device_hash)
             VALUES ('sandbox', ?, ?, ?, 'LABEL', ?, ?)"
        )->execute([self::OWNER, self::COMPANY, str_repeat('a', 64), $licenseKey === null ? null : portal_encrypt($licenseKey), $desktopHash]);
    }
}
