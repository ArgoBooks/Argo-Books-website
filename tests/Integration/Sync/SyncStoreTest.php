<?php
declare(strict_types=1);

namespace Tests\Integration\Sync;

use Tests\Helpers\DatabaseTestCase;

require_once __DIR__ . '/../../../api/sync/sync-helper.php';

final class SyncStoreTest extends DatabaseTestCase
{
    /** The test database runs on local time, hours from UTC, so a time passed through unconverted would be hours out here. */
    public function test_snapshot_times_come_back_as_true_utc(): void
    {
        $this->pdo->prepare('INSERT INTO mobile_sync_snapshots (environment, company_uid, owner_identity_hash, ciphertext, updated_at) VALUES (\'sandbox\', ?, ?, ?, NOW())')
            ->execute(['company-1', 'owner-1', 'SNAP']);
        $utcNow = strtotime((string) $this->pdo->query("SELECT DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-%dT%H:%i:%sZ')")->fetchColumn());

        $snapshot = sync_read_snapshot('company-1', 'owner-1');

        $this->assertEqualsWithDelta($utcNow, $snapshot['updated_at'], 2);
        $this->assertEqualsWithDelta($utcNow, $snapshot['server_now'], 2);
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', sync_utc($snapshot['updated_at']));
    }

    public function test_the_ciphertext_is_left_out_only_when_the_caller_has_that_copy(): void
    {
        $updatedAt = sync_store_snapshot('company-1', 'owner-1', 'SNAP');

        $same = sync_read_snapshot('company-1', 'owner-1', $updatedAt);
        $this->assertTrue($same['found']);
        $this->assertTrue($same['unchanged']);
        $this->assertNull($same['ciphertext']);
        $this->assertSame($updatedAt, $same['updated_at']);

        foreach ([null, $updatedAt - 1, $updatedAt + 1] as $known) {
            $other = sync_read_snapshot('company-1', 'owner-1', $known);
            $this->assertFalse($other['unchanged']);
            $this->assertSame('SNAP', $other['ciphertext']);
        }
    }

    public function test_a_missing_snapshot_still_reports_the_queue_and_the_clock(): void
    {
        $this->queueItem('company-1', 'owner-1');
        $this->queueItem('company-1', 'owner-1');
        $this->queueItem('company-1', 'owner-2');

        $snapshot = sync_read_snapshot('company-1', 'owner-1');

        $this->assertFalse($snapshot['found']);
        $this->assertNull($snapshot['updated_at']);
        $this->assertSame(2, $snapshot['queue_count']);
        $this->assertEqualsWithDelta(sync_db_now(), $snapshot['server_now'], 2);
    }

    /** A phone that read the first of two uploads made in one second must not be told it already has the second. */
    public function test_each_upload_gets_a_later_time_even_within_one_second(): void
    {
        $first = sync_store_snapshot('company-1', 'owner-1', 'A');
        $second = sync_store_snapshot('company-1', 'owner-1', 'B');
        $third = sync_store_snapshot('company-1', 'owner-1', 'C');

        $this->assertGreaterThan($first, $second);
        $this->assertGreaterThan($second, $third);
        $read = sync_read_snapshot('company-1', 'owner-1', $second);
        $this->assertFalse($read['unchanged']);
        $this->assertSame('C', $read['ciphertext']);
    }

    /** The owner can move between the phone's sign-in check and its write, and the item must follow the phone. */
    public function test_a_push_files_under_the_owner_the_phone_has_when_it_is_written(): void
    {
        $deviceId = $this->device('company-1', 'owner-old');
        $this->pdo->prepare('UPDATE mobile_sync_devices SET owner_identity_hash = ? WHERE id = ?')->execute(['owner-new', $deviceId]);

        $id = sync_queue_push($deviceId, 'OP');

        $stmt = $this->pdo->prepare('SELECT company_uid, owner_identity_hash, from_device_id, ciphertext FROM mobile_sync_queue WHERE id = ?');
        $stmt->execute([$id]);
        $this->assertSame(['company_uid' => 'company-1', 'owner_identity_hash' => 'owner-new', 'from_device_id' => $deviceId, 'ciphertext' => 'OP'], $stmt->fetch());
    }

    public function test_a_push_from_a_phone_unpaired_a_moment_earlier_is_refused(): void
    {
        $deviceId = $this->device('company-1', 'owner-1');
        $this->pdo->prepare('DELETE FROM mobile_sync_devices WHERE id = ?')->execute([$deviceId]);

        $this->assertNull(sync_queue_push($deviceId, 'OP'));
        $this->assertSame(0, sync_queue_count('company-1', 'owner-1'));
    }

    public function test_redeeming_returns_the_new_phones_id_and_works_once(): void
    {
        $pairing = create_pairing_token('owner-1', 'company-1', 'Acme Co');

        $device = redeem_pairing_token($pairing['token'], 'Pixel 8');

        $this->assertIsArray($device);
        $this->assertSame('company-1', $device['company_uid']);
        $this->assertSame('Acme Co', $device['company_label']);
        $stmt = $this->pdo->prepare('SELECT id, owner_identity_hash, company_uid, device_label FROM mobile_sync_devices WHERE device_token_hash = ?');
        $stmt->execute([hash('sha256', $device['device_token'])]);
        $this->assertSame(['id' => $device['device_id'], 'owner_identity_hash' => 'owner-1', 'company_uid' => 'company-1', 'device_label' => 'Pixel 8'], $stmt->fetch());

        $this->assertNull(redeem_pairing_token($pairing['token'], 'Galaxy S23'));
        $this->assertSame('redeemed', get_pairing_status($pairing['token'], 'owner-1')['status']);
    }

    public function test_claiming_returns_the_new_phones_id(): void
    {
        $pairing = create_pairing_token('owner-1', 'company-1', 'Acme Co');

        $claim = claim_pairing_code($pairing['short_code'], 'ZmFrZS1wdWJsaWMta2V5', 'Pixel 8');

        $stmt = $this->pdo->prepare('SELECT id FROM mobile_sync_devices WHERE device_token_hash = ?');
        $stmt->execute([hash('sha256', $claim['device_token'])]);
        $this->assertSame($claim['device_id'], (int) $stmt->fetchColumn());
    }

    public function test_pulling_after_an_id_skips_what_the_desktop_already_has(): void
    {
        $ids = [];
        foreach (['A', 'B', 'C'] as $letter) {
            $ids[] = $this->queueItem('company-1', 'owner-1', 1, $letter);
        }

        $this->assertSame(['B', 'C'], array_column(sync_pull_queue('company-1', 'owner-1', SYNC_PULL_BYTE_BUDGET, $ids[0]), 'ciphertext'));
        $this->assertSame([], sync_pull_queue('company-1', 'owner-1', SYNC_PULL_BYTE_BUDGET, $ids[2]));
        $this->assertSame(2, sync_queue_count('company-1', 'owner-1', $ids[0]));
        $this->assertSame(3, sync_queue_count('company-1', 'owner-1'));
    }

    public function test_times_are_written_as_utc_with_z_and_read_back_with_or_without_a_zone(): void
    {
        $this->assertSame('2026-12-23T07:05:09Z', sync_utc(1798009509));
        $this->assertNull(sync_utc(null));

        $this->assertSame(1798009509, sync_parse_utc('2026-12-23T07:05:09Z'));
        $this->assertSame(1798009509, sync_parse_utc('2026-12-23T07:05:09.0000000Z'));
        $this->assertSame(1798009509, sync_parse_utc('2026-12-23T01:05:09-06:00'));
        $this->assertSame(1798009509, sync_parse_utc('2026-12-23 07:05:09'));
        $this->assertNull(sync_parse_utc(''));
        $this->assertNull(sync_parse_utc('not a time'));
        $this->assertNull(sync_parse_utc(1798009509));
        $this->assertNull(sync_parse_utc(null));
    }

    public function test_the_push_limit_is_the_smaller_of_post_max_size_and_10_mib(): void
    {
        $postMax = sync_post_max_bytes();

        $this->assertSame($postMax > 0 ? min($postMax, 10485760) : 10485760, sync_push_limit_bytes());
    }

    private function device(string $company, string $owner): int
    {
        $this->pdo->prepare(
            'INSERT INTO mobile_sync_devices (environment, device_token_hash, owner_identity_hash, company_uid, device_label) VALUES (\'sandbox\', ?, ?, ?, ?)'
        )->execute([hash('sha256', random_bytes(16)), $owner, $company, 'Phone']);
        return (int) $this->pdo->lastInsertId();
    }

    private function queueItem(string $company, string $owner, int $deviceId = 1, string $ciphertext = 'ITEM'): int
    {
        $this->pdo->prepare(
            'INSERT INTO mobile_sync_queue (environment, company_uid, owner_identity_hash, from_device_id, ciphertext) VALUES (\'sandbox\', ?, ?, ?, ?)'
        )->execute([$company, $owner, $deviceId, $ciphertext]);
        return (int) $this->pdo->lastInsertId();
    }
}
