<?php
declare(strict_types=1);

namespace Tests\Integration\License;

use PDO;
use PHPUnit\Framework\TestCase;

/**
 * A free computer gets Premium's features for 14 days from the first time it asks, once, and the API it
 * sets up in that time works only while the trial lasts, or after it pays.
 */
final class PremiumTrialTest extends TestCase
{
    private PDO $pdo;
    private string $deviceHash;
    private string $licenseHash;
    private string $subscriptionId;
    private array $accountIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo = $GLOBALS['pdo'];
        $this->deviceHash = hash('sha256', 'phpunit-trial-' . bin2hex(random_bytes(6)));
        $this->licenseHash = hash('sha256', 'phpunit-licence-' . bin2hex(random_bytes(6)));
        $this->subscriptionId = 'PREM-TEST-TRIAL-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        $this->pdo->prepare('DELETE FROM premium_trials WHERE device_hash = ?')->execute([$this->deviceHash]);
        foreach ($this->accountIds as $id) {
            $this->pdo->prepare('DELETE FROM api_accounts WHERE id = ?')->execute([$id]);
        }
        unset($_SERVER['HTTP_AUTHORIZATION']);
        parent::tearDown();
    }

    public function testANewComputerGetsFourteenDays(): void
    {
        premium_trial_start($this->pdo, $this->deviceHash);

        $left = premium_trial_seconds_left($this->pdo, $this->deviceHash);
        $this->assertEqualsWithDelta(14 * 86400, $left, 60);
        $this->assertTrue(premium_trial_active($this->pdo, $this->deviceHash));
    }

    public function testAComputerThatNeverHadATrialHasNone(): void
    {
        $this->assertNull(premium_trial_seconds_left($this->pdo, $this->deviceHash));
        $this->assertFalse(premium_trial_active($this->pdo, $this->deviceHash));
    }

    public function testStartingAgainDoesNotRenewAnEndedTrial(): void
    {
        premium_trial_start($this->pdo, $this->deviceHash);
        $this->endTrial();

        premium_trial_start($this->pdo, $this->deviceHash);

        $this->assertSame(0, premium_trial_seconds_left($this->pdo, $this->deviceHash));
        $this->assertFalse(premium_trial_active($this->pdo, $this->deviceHash));
    }

    public function testAComputerOnTrialGetsPremiumReceiptScans(): void
    {
        require_once PROJECT_ROOT . '/api/receipt/scan_quota.php';
        premium_trial_start($this->pdo, $this->deviceHash);

        $identity = receipt_scan_quota_identity($this->pdo, '', $this->deviceHash);
        $this->assertSame('premium', $identity['tier']);
        $this->assertSame((int) get_pricing_config()['receipt_scan_monthly_limit'], $identity['limit']);
    }

    public function testAComputerWhoseTrialEndedGetsFreeReceiptScans(): void
    {
        require_once PROJECT_ROOT . '/api/receipt/scan_quota.php';
        premium_trial_start($this->pdo, $this->deviceHash);
        $this->endTrial();

        $identity = receipt_scan_quota_identity($this->pdo, '', $this->deviceHash);
        $this->assertSame('free', $identity['tier']);
    }

    public function testAnApiKeyWorksDuringTheTrial(): void
    {
        premium_trial_start($this->pdo, $this->deviceHash);
        $secret = $this->keyFor($this->account($this->deviceHash, 'co-1', null));

        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $secret;
        $this->assertSame(end($this->accountIds), api_authenticate()['account_id']);
    }

    public function testAnApiKeyStopsWorkingWhenTheTrialEnds(): void
    {
        premium_trial_start($this->pdo, $this->deviceHash);
        $secret = $this->keyFor($this->account($this->deviceHash, 'co-1', null));
        $this->endTrial();

        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $secret;
        try {
            api_authenticate();
            $this->fail('A key was accepted after the trial behind it ended.');
        } catch (\ApiResponseSent $e) {
            $this->assertSame(403, $e->status);
            $this->assertSame('premium_required', $e->payload['error']['code']);
        }
    }

    public function testPayingMovesTheTrialApiAccountToTheLicence(): void
    {
        $accountId = $this->account($this->deviceHash, 'co-1', null);

        premium_trial_adopt_api_accounts($this->pdo, $this->deviceHash, $this->licenseHash, $this->subscriptionId);

        $row = $this->row($accountId);
        $this->assertSame($this->licenseHash, $row['owner_identity_hash']);
        $this->assertSame($this->subscriptionId, $row['subscription_id']);
    }

    public function testAnAccountTheLicenceAlreadyHasForThatCompanyIsKept(): void
    {
        $trialAccount = $this->account($this->deviceHash, 'co-1', null);
        $paidAccount = $this->account($this->licenseHash, 'co-1', 'PREM-EARLIER');

        premium_trial_adopt_api_accounts($this->pdo, $this->deviceHash, $this->licenseHash, $this->subscriptionId);

        $this->assertSame($this->deviceHash, $this->row($trialAccount)['owner_identity_hash']);
        $this->assertSame('PREM-EARLIER', $this->row($paidAccount)['subscription_id']);
    }

    private function endTrial(): void
    {
        $this->pdo->prepare('UPDATE premium_trials SET ends_at = NOW() - INTERVAL 1 MINUTE WHERE device_hash = ?')
            ->execute([$this->deviceHash]);
    }

    private function account(string $owner, string $company, ?string $subscriptionId): int
    {
        $this->pdo->prepare(
            'INSERT INTO api_accounts (public_id, owner_identity_hash, company_uid, subscription_id, display_name)
             VALUES (?, ?, ?, ?, ?)'
        )->execute([api_generate_id('acct'), $owner, $company . '-' . substr($this->deviceHash, 0, 12), $subscriptionId, 'PHPUnit Co']);
        $id = (int) $this->pdo->lastInsertId();
        $this->accountIds[] = $id;
        return $id;
    }

    private function keyFor(int $accountId): string
    {
        $secret = api_generate_secret_key();
        $this->pdo->prepare(
            'INSERT INTO api_keys (account_id, public_id, key_hash, key_hint, label, scopes) VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([$accountId, api_generate_id('key'), hash('sha256', $secret), api_key_hint($secret), 'phpunit', 'read,write']);
        return $secret;
    }

    private function row(int $accountId): array
    {
        $stmt = $this->pdo->prepare('SELECT owner_identity_hash, subscription_id FROM api_accounts WHERE id = ?');
        $stmt->execute([$accountId]);
        return $stmt->fetch();
    }
}
