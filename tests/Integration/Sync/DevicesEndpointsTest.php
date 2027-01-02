<?php
declare(strict_types=1);

namespace Tests\Integration\Sync;

use Tests\Helpers\DatabaseTestCase;

require_once __DIR__ . '/../../../api/sync/sync-helper.php';

final class DevicesEndpointsTest extends DatabaseTestCase
{
    private function addDevice(string $company, string $owner, string $label): int
    {
        $this->pdo->prepare(
            'INSERT INTO mobile_sync_devices (environment, device_token_hash, owner_identity_hash, company_uid, device_label) VALUES (\'sandbox\', ?,?,?,?)'
        )->execute([hash('sha256', bin2hex(random_bytes(8))), $owner, $company, $label]);
        return (int) $this->pdo->lastInsertId();
    }

    private function queueItem(string $company, string $owner, int $deviceId): int
    {
        $this->pdo->prepare('INSERT INTO mobile_sync_queue (environment, company_uid, owner_identity_hash, from_device_id, ciphertext) VALUES (\'sandbox\', ?,?,?,?)')
            ->execute([$company, $owner, $deviceId, 'ITEM']);
        return (int) $this->pdo->lastInsertId();
    }

    private function snapshotCount(string $company): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM mobile_sync_snapshots WHERE company_uid = ?');
        $stmt->execute([$company]);
        return (int) $stmt->fetchColumn();
    }

    /** Receipts a phone sent before it was unpaired are still the desktop's to book. */
    public function test_revoking_the_last_device_keeps_its_queue_and_the_snapshot_until_the_queue_is_empty(): void
    {
        $owner = 'owner-1';
        $company = 'company-1';
        $id = $this->addDevice($company, $owner, 'Pixel 8');
        $this->pdo->prepare('INSERT INTO mobile_sync_snapshots (environment, company_uid, owner_identity_hash, ciphertext) VALUES (\'sandbox\', ?,?,?)')
            ->execute([$company, $owner, 'BLOB']);
        $itemId = $this->queueItem($company, $owner, $id);

        $this->assertSame(['remaining_devices' => 0, 'queue_count' => 1], sync_revoke_device($company, $owner, $id));
        $this->assertSame(1, sync_queue_count($company, $owner));
        $this->assertSame(1, $this->snapshotCount($company));

        $this->pdo->prepare('DELETE FROM mobile_sync_queue WHERE id = ?')->execute([$itemId]);
        $this->assertSame(['remaining_devices' => 0, 'queue_count' => 0], sync_revoke_device($company, $owner, $id));
        $this->assertSame(0, $this->snapshotCount($company));
    }

    /** The phone was unpaired while it still had items waiting, and the desktop books them afterwards. */
    public function test_booking_the_last_waiting_item_after_the_last_phone_left_deletes_the_snapshot_and_receiver(): void
    {
        $owner = 'owner-1';
        $company = 'company-1';
        $id = $this->addDevice($company, $owner, 'Pixel 8');
        $this->pdo->prepare('INSERT INTO mobile_sync_snapshots (environment, company_uid, owner_identity_hash, ciphertext) VALUES (\'sandbox\', ?,?,?)')
            ->execute([$company, $owner, 'BLOB']);
        sync_receiver_if_none($company, $owner, ['key' => str_repeat('a', 64), 'label' => 'LABEL']);
        $first = $this->queueItem($company, $owner, $id);
        $second = $this->queueItem($company, $owner, $id);
        sync_revoke_device($company, $owner, $id);

        $this->assertSame(1, sync_ack_queue($company, $owner, [$first]));
        $this->assertSame(1, $this->snapshotCount($company), 'an item still waits');

        $this->assertSame(1, sync_ack_queue($company, $owner, [$second]));
        $this->assertSame(0, $this->snapshotCount($company));
        $this->assertNull(sync_read_receiver($company, $owner));
    }

    public function test_booking_items_while_a_phone_is_paired_keeps_the_snapshot(): void
    {
        $owner = 'owner-1';
        $company = 'company-1';
        $id = $this->addDevice($company, $owner, 'Pixel 8');
        $this->pdo->prepare('INSERT INTO mobile_sync_snapshots (environment, company_uid, owner_identity_hash, ciphertext) VALUES (\'sandbox\', ?,?,?)')
            ->execute([$company, $owner, 'BLOB']);
        $item = $this->queueItem($company, $owner, $id);

        $this->assertSame(1, sync_ack_queue($company, $owner, [$item]));
        $this->assertSame(1, $this->snapshotCount($company));
    }

    public function test_revoking_one_of_two_devices_keeps_snapshot_and_both_queues(): void
    {
        $owner = 'owner-1';
        $company = 'company-1';
        $a = $this->addDevice($company, $owner, 'Pixel 8');
        $b = $this->addDevice($company, $owner, 'Galaxy S23');
        $this->queueItem($company, $owner, $a);
        $this->queueItem($company, $owner, $b);
        $this->pdo->prepare('INSERT INTO mobile_sync_snapshots (environment, company_uid, owner_identity_hash, ciphertext) VALUES (\'sandbox\', ?,?,?)')
            ->execute([$company, $owner, 'BLOB']);

        $this->assertSame(['remaining_devices' => 1, 'queue_count' => 2], sync_revoke_device($company, $owner, $a));
        $this->assertSame(1, $this->snapshotCount($company));
    }

    public function test_revoking_is_scoped_to_the_owner_and_company(): void
    {
        $id = $this->addDevice('company-1', 'owner-1', 'Pixel 8');

        $this->assertSame(['remaining_devices' => 0, 'queue_count' => 0], sync_revoke_device('company-1', 'owner-2', $id));
        $this->assertSame(['remaining_devices' => 0, 'queue_count' => 0], sync_revoke_device('company-2', 'owner-1', $id));

        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM mobile_sync_devices WHERE id = ?');
        $stmt->execute([$id]);
        $this->assertSame(1, (int) $stmt->fetchColumn());
    }
}
