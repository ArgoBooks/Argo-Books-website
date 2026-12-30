<?php
declare(strict_types=1);

namespace Tests\Integration\Sync;

use Tests\Helpers\DatabaseTestCase;

require_once __DIR__ . '/../../../api/sync/sync-helper.php';
require_once __DIR__ . '/../../../cron/lib/sync_retention_helpers.php';

final class SyncRetentionTest extends DatabaseTestCase
{
    private const OWNER = 'retention-owner';

    private function device(string $company, string $environment = 'sandbox'): void
    {
        $this->pdo->prepare('INSERT INTO mobile_sync_devices (environment, device_token_hash, owner_identity_hash, company_uid) VALUES (?, ?, ?, ?)')
            ->execute([$environment, hash('sha256', bin2hex(random_bytes(8))), self::OWNER, $company]);
    }

    private function item(string $company, int $daysOld, string $environment = 'sandbox'): void
    {
        $this->pdo->prepare('INSERT INTO mobile_sync_queue (environment, company_uid, owner_identity_hash, from_device_id, ciphertext, created_at) VALUES (?, ?, ?, 1, ?, NOW() - INTERVAL ? DAY)')
            ->execute([$environment, $company, self::OWNER, 'ITEM', $daysOld]);
    }

    private function snapshot(string $company, int $daysOld, string $environment = 'sandbox'): void
    {
        $this->pdo->prepare('INSERT INTO mobile_sync_snapshots (environment, company_uid, owner_identity_hash, ciphertext, updated_at) VALUES (?, ?, ?, ?, NOW() - INTERVAL ? DAY)')
            ->execute([$environment, $company, self::OWNER, 'BLOB', $daysOld]);
    }

    private function receiver(string $company, int $daysOld, ?int $pulledDaysAgo = null, string $environment = 'sandbox'): void
    {
        $this->pdo->prepare(
            'INSERT INTO mobile_sync_receivers (environment, owner_identity_hash, company_uid, receiver_key, receiver_label, claimed_at, last_pull_at)
             VALUES (?, ?, ?, ?, ?, NOW() - INTERVAL ? DAY, IF(? IS NULL, NULL, NOW() - INTERVAL ? DAY))'
        )->execute([$environment, self::OWNER, $company, str_repeat('a', 64), 'LABEL', $daysOld, $pulledDaysAgo, $pulledDaysAgo]);
    }

    private function pairing(string $company): void
    {
        $this->pdo->prepare('INSERT INTO mobile_sync_pairings (environment, pairing_token, owner_identity_hash, company_uid, expires_at) VALUES (\'sandbox\', ?, ?, ?, NOW() + INTERVAL 10 MINUTE)')
            ->execute([bin2hex(random_bytes(16)), self::OWNER, $company]);
    }

    private function count(string $table, string $company, string $environment = 'sandbox'): int
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM $table WHERE environment = ? AND owner_identity_hash = ? AND company_uid = ?");
        $stmt->execute([$environment, self::OWNER, $company]);
        return (int) $stmt->fetchColumn();
    }

    public function test_old_items_of_a_company_with_no_phone_are_deleted(): void
    {
        $this->item('retention-unpaired', 91);
        $this->item('retention-unpaired', 89);
        $this->device('retention-paired');
        $this->item('retention-paired', 400);

        sync_retention_purge($this->pdo);

        $this->assertSame(1, $this->count('mobile_sync_queue', 'retention-unpaired'), 'an item under 90 days old still waits for the computer');
        $this->assertSame(1, $this->count('mobile_sync_queue', 'retention-paired'), 'a paired phone keeps every item waiting');
    }

    public function test_an_unused_snapshot_and_receiver_go_after_seven_days(): void
    {
        $this->snapshot('retention-idle', 8);
        $this->receiver('retention-idle', 30, 8);
        $this->snapshot('retention-recent', 6);
        $this->receiver('retention-recent', 30, 6);

        sync_retention_purge($this->pdo);

        $this->assertSame(0, $this->count('mobile_sync_snapshots', 'retention-idle'));
        $this->assertSame(0, $this->count('mobile_sync_receivers', 'retention-idle'));
        $this->assertSame(1, $this->count('mobile_sync_snapshots', 'retention-recent'));
        $this->assertSame(1, $this->count('mobile_sync_receivers', 'retention-recent'));
    }

    public function test_a_snapshot_with_a_phone_an_item_or_a_pairing_in_use_is_kept(): void
    {
        foreach (['retention-phone', 'retention-waiting', 'retention-pairing'] as $company) {
            $this->snapshot($company, 30);
            $this->receiver($company, 30);
        }
        $this->device('retention-phone');
        $this->item('retention-waiting', 1);
        $this->pairing('retention-pairing');

        sync_retention_purge($this->pdo);

        foreach (['retention-phone', 'retention-waiting', 'retention-pairing'] as $company) {
            $this->assertSame(1, $this->count('mobile_sync_snapshots', $company), $company);
            $this->assertSame(1, $this->count('mobile_sync_receivers', $company), $company);
        }
    }

    public function test_a_phone_in_the_other_environment_does_not_keep_a_company(): void
    {
        $this->device('retention-split', 'production');
        $this->snapshot('retention-split', 30);
        $this->item('retention-split', 91);

        [$items, $snapshots] = sync_retention_purge($this->pdo);

        $this->assertGreaterThan(0, $items);
        $this->assertGreaterThan(0, $snapshots);
        $this->assertSame(0, $this->count('mobile_sync_queue', 'retention-split'));
        $this->assertSame(0, $this->count('mobile_sync_snapshots', 'retention-split'));
    }

    public function test_the_last_old_item_going_frees_the_snapshot_in_the_same_run(): void
    {
        $this->snapshot('retention-last', 30);
        $this->item('retention-last', 91);

        sync_retention_purge($this->pdo);

        $this->assertSame(0, $this->count('mobile_sync_snapshots', 'retention-last'));
    }
}
