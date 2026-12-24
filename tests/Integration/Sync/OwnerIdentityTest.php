<?php
declare(strict_types=1);

namespace Tests\Integration\Sync;

use DateTimeImmutable;
use Tests\Helpers\DatabaseTestCase;

require_once __DIR__ . '/../../../api/sync/sync-helper.php';

/** The desktop's owner: X-Sync-Owner when sent, the license or device id as before when not, and the move of a company's rows between them. */
final class OwnerIdentityTest extends DatabaseTestCase
{
    private const HEADERS = ['HTTP_X_SYNC_OWNER', 'HTTP_X_DEVICE_ID', 'HTTP_X_LICENSE_KEY', 'HTTP_AUTHORIZATION'];
    private const TABLES = ['mobile_sync_devices', 'mobile_sync_pairings', 'mobile_sync_queue', 'mobile_sync_snapshots'];

    private array $serverBackup = [];
    private ?string $appEnvBackup = null;
    private string|false $errorLogBackup = false;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::HEADERS as $header) {
            $this->serverBackup[$header] = $_SERVER[$header] ?? null;
            unset($_SERVER[$header]);
        }
        $this->appEnvBackup = $_ENV['APP_ENV'] ?? null;
        // A malformed X-Sync-Owner is logged, and the log line has no place in the test output.
        $this->errorLogBackup = ini_set('error_log', sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'argo-sync-tests.log');
    }

    protected function tearDown(): void
    {
        foreach ($this->serverBackup as $header => $value) {
            if ($value === null) {
                unset($_SERVER[$header]);
            } else {
                $_SERVER[$header] = $value;
            }
        }
        if ($this->appEnvBackup === null) {
            unset($_ENV['APP_ENV']);
        } else {
            $_ENV['APP_ENV'] = $this->appEnvBackup;
        }
        if ($this->errorLogBackup !== false) {
            ini_set('error_log', $this->errorLogBackup);
        }
        parent::tearDown();
    }

    public function test_the_owner_hash_is_sha256_of_the_prefix_the_environment_and_the_raw_secret(): void
    {
        $secret = random_bytes(32);

        $this->assertSame(hash('sha256', 'sync-v2|sandbox|' . $secret), sync_owner_v2_hash($secret, 'sandbox'));
        $this->assertSame(hash('sha256', 'sync-v2|production|' . $secret), sync_owner_v2_hash($secret, 'production'));
        $this->assertNotSame(sync_owner_v2_hash($secret, 'sandbox'), sync_owner_v2_hash($secret, 'production'));

        $_ENV['APP_ENV'] = 'production';
        $this->assertSame(sync_owner_v2_hash($secret, 'production'), sync_owner_v2_hash($secret));
        $_ENV['APP_ENV'] = 'sandbox';
        $this->assertSame(sync_owner_v2_hash($secret, 'sandbox'), sync_owner_v2_hash($secret));
    }

    public function test_only_32_bytes_of_base64_count_as_an_owner_secret(): void
    {
        $secret = random_bytes(32);
        $_SERVER['HTTP_X_SYNC_OWNER'] = base64_encode($secret);
        $this->assertSame($secret, sync_owner_secret_from_request());

        $malformed = [
            base64_encode(random_bytes(31)),
            base64_encode(random_bytes(33)),
            'not base64 at all!',
            rtrim(strtr(base64_encode(str_repeat("\xff", 32)), '+/', '-_'), '='),
        ];
        foreach ($malformed as $value) {
            $_SERVER['HTTP_X_SYNC_OWNER'] = $value;
            $this->assertNull(sync_owner_secret_from_request(), $value);
        }

        unset($_SERVER['HTTP_X_SYNC_OWNER']);
        $this->assertNull(sync_owner_secret_from_request());
    }

    public function test_without_the_header_a_free_desktop_is_still_its_device_id(): void
    {
        $_SERVER['HTTP_X_DEVICE_ID'] = 'machine-' . bin2hex(random_bytes(4));

        $this->assertSame(hash('sha256', $_SERVER['HTTP_X_DEVICE_ID']), sync_owner_identity('company-a'));
    }

    /** Desktop 2.0.27 sends its license and device id; an entitled license still wins and still takes the device's phones with it. */
    public function test_without_the_header_an_entitled_license_works_as_before(): void
    {
        $deviceId = 'machine-' . bin2hex(random_bytes(4));
        $deviceHash = hash('sha256', $deviceId);
        $this->seedCompany('company-a', $deviceHash);

        $subscriptionId = 'SUB-SYNC-' . bin2hex(random_bytes(4));
        $this->seedSubscription($subscriptionId, (new DateTimeImmutable('+30 days'))->format('Y-m-d H:i:s'));
        $licenseKey = $this->seedRedeemedKey('device-hash-x', $subscriptionId);

        $_SERVER['HTTP_X_DEVICE_ID'] = $deviceId;
        $_SERVER['HTTP_X_LICENSE_KEY'] = $licenseKey;
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $licenseKey;

        $licenseHash = hash('sha256', $licenseKey);
        $this->assertSame($licenseHash, sync_owner_identity('company-a'));
        $this->assertSame([$licenseHash], $this->owners('mobile_sync_devices', 'company-a'));
        $this->assertSame([$licenseHash], $this->owners('mobile_sync_queue', 'company-a'));
    }

    public function test_a_malformed_header_falls_back_to_the_device_id(): void
    {
        $_SERVER['HTTP_X_SYNC_OWNER'] = base64_encode(random_bytes(16));
        $_SERVER['HTTP_X_DEVICE_ID'] = 'machine-' . bin2hex(random_bytes(4));

        $this->assertSame(hash('sha256', $_SERVER['HTTP_X_DEVICE_ID']), sync_owner_identity('company-a'));
    }

    public function test_the_owner_secret_needs_no_license_or_device_id(): void
    {
        $secret = random_bytes(32);
        $_SERVER['HTTP_X_SYNC_OWNER'] = base64_encode($secret);

        $this->assertSame(sync_owner_v2_hash($secret), sync_owner_identity('company-a'));
        $this->assertSame(sync_owner_v2_hash($secret), sync_owner_identity());
    }

    public function test_the_header_moves_that_companys_legacy_rows_and_nothing_else(): void
    {
        $deviceId = 'machine-' . bin2hex(random_bytes(4));
        $legacy = hash('sha256', $deviceId);
        $secret = random_bytes(32);
        $owner = sync_owner_v2_hash($secret);

        $this->seedCompany('company-a', $legacy);
        $this->seedCompany('company-b', $legacy);
        $this->seedCompany('company-a', 'someone-else');

        $_SERVER['HTTP_X_SYNC_OWNER'] = base64_encode($secret);
        $_SERVER['HTTP_X_DEVICE_ID'] = $deviceId;
        $this->assertSame($owner, sync_owner_identity('company-a'));

        $expected = [$owner, 'someone-else'];
        sort($expected);
        foreach (self::TABLES as $table) {
            $this->assertSame($expected, $this->owners($table, 'company-a'), $table);
            $this->assertSame([$legacy], $this->owners($table, 'company-b'), $table);
        }
    }

    public function test_without_a_company_nothing_moves(): void
    {
        $deviceId = 'machine-' . bin2hex(random_bytes(4));
        $legacy = hash('sha256', $deviceId);
        $this->seedCompany('company-a', $legacy);

        $_SERVER['HTTP_X_SYNC_OWNER'] = base64_encode(random_bytes(32));
        $_SERVER['HTTP_X_DEVICE_ID'] = $deviceId;
        sync_owner_identity();

        foreach (self::TABLES as $table) {
            $this->assertSame([$legacy], $this->owners($table, 'company-a'), $table);
        }
    }

    /** A Premium lapse used to strand the phone under the license; the key alone is enough to bring its rows over. */
    public function test_rows_under_a_lapsed_license_move_too(): void
    {
        $licenseKey = 'PREM-LAPSED-' . bin2hex(random_bytes(4));
        $legacy = hash('sha256', $licenseKey);
        $this->seedCompany('company-a', $legacy);
        $secret = random_bytes(32);

        $_SERVER['HTTP_X_SYNC_OWNER'] = base64_encode($secret);
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $licenseKey;
        sync_owner_identity('company-a');

        foreach (self::TABLES as $table) {
            $this->assertSame([sync_owner_v2_hash($secret)], $this->owners($table, 'company-a'), $table);
        }
    }

    public function test_rows_under_both_the_license_and_the_device_id_move_together(): void
    {
        $licenseKey = 'PREM-' . bin2hex(random_bytes(4));
        $deviceId = 'machine-' . bin2hex(random_bytes(4));
        $this->seedCompany('company-a', hash('sha256', $licenseKey), '2026-03-01 10:00:00');
        $this->seedCompany('company-a', hash('sha256', $deviceId), '2026-03-02 10:00:00');
        $secret = random_bytes(32);
        $owner = sync_owner_v2_hash($secret);

        $_SERVER['HTTP_X_SYNC_OWNER'] = base64_encode($secret);
        $_SERVER['HTTP_X_LICENSE_KEY'] = $licenseKey;
        $_SERVER['HTTP_X_DEVICE_ID'] = $deviceId;
        sync_owner_identity('company-a');

        $this->assertSame([$owner, $owner], $this->owners('mobile_sync_devices', 'company-a'));
        $this->assertSame([$owner, $owner], $this->owners('mobile_sync_queue', 'company-a'));
        // Only the newer of the two snapshots is left, under the owner.
        $this->assertSame([['owner_identity_hash' => $owner, 'updated_at' => '2026-03-02 10:00:00']], $this->snapshots('company-a'));
    }

    public function test_a_moved_snapshot_keeps_its_ciphertext_and_updated_at(): void
    {
        $deviceId = 'machine-' . bin2hex(random_bytes(4));
        $this->seedCompany('company-a', hash('sha256', $deviceId), '2026-01-02 03:04:05');
        $secret = random_bytes(32);

        $_SERVER['HTTP_X_SYNC_OWNER'] = base64_encode($secret);
        $_SERVER['HTTP_X_DEVICE_ID'] = $deviceId;
        sync_owner_identity('company-a');

        $stmt = $this->pdo->prepare('SELECT owner_identity_hash, ciphertext, updated_at FROM mobile_sync_snapshots WHERE company_uid = ?');
        $stmt->execute(['company-a']);
        $this->assertSame([[
            'owner_identity_hash' => sync_owner_v2_hash($secret),
            'ciphertext' => 'SNAP-' . hash('sha256', $deviceId),
            'updated_at' => '2026-01-02 03:04:05',
        ]], $stmt->fetchAll());
    }

    /** A legacy snapshot arriving later comes from an older copy of the desktop, so the owner's own upload stays. */
    public function test_the_owners_own_snapshot_wins_over_a_legacy_one(): void
    {
        $deviceId = 'machine-' . bin2hex(random_bytes(4));
        $secret = random_bytes(32);
        $owner = sync_owner_v2_hash($secret);
        $this->seedSnapshot('company-a', $owner, 'MINE', '2026-05-01 09:00:00');
        $this->seedCompany('company-a', hash('sha256', $deviceId), '2026-05-01 12:00:00');

        $_SERVER['HTTP_X_SYNC_OWNER'] = base64_encode($secret);
        $_SERVER['HTTP_X_DEVICE_ID'] = $deviceId;
        sync_owner_identity('company-a');

        $stmt = $this->pdo->prepare('SELECT owner_identity_hash, ciphertext, updated_at FROM mobile_sync_snapshots WHERE company_uid = ?');
        $stmt->execute(['company-a']);
        $this->assertSame([['owner_identity_hash' => $owner, 'ciphertext' => 'MINE', 'updated_at' => '2026-05-01 09:00:00']], $stmt->fetchAll());
    }

    /** A phone that held the dropped copy has its time, so the kept copy moves a second on and reads as new to that phone. */
    public function test_a_kept_snapshot_with_the_same_time_as_a_dropped_one_moves_a_second_on(): void
    {
        $deviceId = 'machine-' . bin2hex(random_bytes(4));
        $secret = random_bytes(32);
        $owner = sync_owner_v2_hash($secret);
        $this->seedSnapshot('company-a', $owner, 'MINE', '2026-05-01 09:00:00');
        $this->seedCompany('company-a', hash('sha256', $deviceId), '2026-05-01 09:00:00');

        $_SERVER['HTTP_X_SYNC_OWNER'] = base64_encode($secret);
        $_SERVER['HTTP_X_DEVICE_ID'] = $deviceId;
        sync_owner_identity('company-a');

        $this->assertSame([['owner_identity_hash' => $owner, 'updated_at' => '2026-05-01 09:00:01']], $this->snapshots('company-a'));
    }

    public function test_moving_a_second_time_changes_nothing(): void
    {
        $deviceId = 'machine-' . bin2hex(random_bytes(4));
        $this->seedCompany('company-a', hash('sha256', $deviceId), '2026-01-02 03:04:05');
        $_SERVER['HTTP_X_SYNC_OWNER'] = base64_encode(random_bytes(32));
        $_SERVER['HTTP_X_DEVICE_ID'] = $deviceId;

        sync_owner_identity('company-a');
        $first = $this->everything('company-a');
        sync_owner_identity('company-a');

        $this->assertSame($first, $this->everything('company-a'));
    }

    /** Production and sandbox share these tables, so the same secret is a different owner in each and neither sees the other's rows. */
    public function test_the_same_secret_in_production_is_a_different_owner(): void
    {
        $deviceId = 'machine-' . bin2hex(random_bytes(4));
        $legacy = hash('sha256', $deviceId);
        $this->seedCompany('company-a', $legacy, environment: 'production');
        $secret = random_bytes(32);
        $_SERVER['HTTP_X_SYNC_OWNER'] = base64_encode($secret);
        $_SERVER['HTTP_X_DEVICE_ID'] = $deviceId;

        // A dev build asks first, and the production rows stay where they are.
        $_ENV['APP_ENV'] = 'sandbox';
        $sandboxOwner = sync_owner_identity('company-a');
        foreach (self::TABLES as $table) {
            $this->assertSame([$legacy], $this->owners($table, 'company-a'), $table);
        }

        $_ENV['APP_ENV'] = 'production';
        $productionOwner = sync_owner_identity('company-a');

        $this->assertSame(sync_owner_v2_hash($secret, 'sandbox'), $sandboxOwner);
        $this->assertSame(sync_owner_v2_hash($secret, 'production'), $productionOwner);
        foreach (self::TABLES as $table) {
            $this->assertSame([$productionOwner], $this->owners($table, 'company-a'), $table);
            $this->assertSame(['production'], $this->environments($table, 'company-a'), $table);
        }
    }

    /** Each environment moves only its own older rows, so a company used in both keeps two separate sets. */
    public function test_each_environment_moves_only_its_own_legacy_rows(): void
    {
        $deviceId = 'machine-' . bin2hex(random_bytes(4));
        $legacy = hash('sha256', $deviceId);
        $this->seedCompany('company-a', $legacy, environment: 'production');
        $this->seedCompany('company-a', $legacy, environment: 'sandbox');
        $secret = random_bytes(32);
        $_SERVER['HTTP_X_SYNC_OWNER'] = base64_encode($secret);
        $_SERVER['HTTP_X_DEVICE_ID'] = $deviceId;

        $_ENV['APP_ENV'] = 'sandbox';
        sync_owner_identity('company-a');

        foreach (self::TABLES as $table) {
            $stmt = $this->pdo->prepare("SELECT environment, owner_identity_hash FROM $table WHERE company_uid = ? ORDER BY environment");
            $stmt->execute(['company-a']);
            $this->assertSame(
                [['environment' => 'production', 'owner_identity_hash' => $legacy], ['environment' => 'sandbox', 'owner_identity_hash' => sync_owner_v2_hash($secret, 'sandbox')]],
                $stmt->fetchAll(),
                $table
            );
        }
    }

    /** One phone with a queued item, a pairing and a snapshot for $company under $owner. */
    private function seedCompany(string $company, string $owner, ?string $snapshotUpdatedAt = null, string $environment = 'sandbox'): void
    {
        $this->pdo->prepare(
            'INSERT INTO mobile_sync_devices (environment, device_token_hash, owner_identity_hash, company_uid, device_label) VALUES (?, ?, ?, ?, ?)'
        )->execute([$environment, hash('sha256', random_bytes(16)), $owner, $company, 'Phone']);
        $deviceId = (int) $this->pdo->lastInsertId();
        $this->pdo->prepare(
            'INSERT INTO mobile_sync_queue (environment, company_uid, owner_identity_hash, from_device_id, ciphertext) VALUES (?, ?, ?, ?, ?)'
        )->execute([$environment, $company, $owner, $deviceId, 'ITEM']);
        $this->pdo->prepare(
            "INSERT INTO mobile_sync_pairings (environment, pairing_token, owner_identity_hash, company_uid, company_label, status, expires_at)
             VALUES (?, ?, ?, ?, 'Acme', 'pending', DATE_ADD(NOW(), INTERVAL 10 MINUTE))"
        )->execute([$environment, bin2hex(random_bytes(16)), $owner, $company]);
        $this->seedSnapshot($company, $owner, 'SNAP-' . $owner, $snapshotUpdatedAt, $environment);
    }

    private function seedSnapshot(string $company, string $owner, string $ciphertext, ?string $updatedAt = null, string $environment = 'sandbox'): void
    {
        $this->pdo->prepare(
            'INSERT INTO mobile_sync_snapshots (environment, company_uid, owner_identity_hash, ciphertext, updated_at) VALUES (?, ?, ?, ?, COALESCE(?, NOW()))'
        )->execute([$environment, $company, $owner, $ciphertext, $updatedAt]);
    }

    /** @return string[] The environment of each row of $table for $company, distinct and sorted. */
    private function environments(string $table, string $company): array
    {
        $stmt = $this->pdo->prepare("SELECT DISTINCT environment FROM $table WHERE company_uid = ? ORDER BY environment");
        $stmt->execute([$company]);
        return $stmt->fetchAll(\PDO::FETCH_COLUMN);
    }

    /** @return string[] The owner of each row of $table for $company, sorted. */
    private function owners(string $table, string $company): array
    {
        $stmt = $this->pdo->prepare("SELECT owner_identity_hash FROM $table WHERE company_uid = ? ORDER BY owner_identity_hash");
        $stmt->execute([$company]);
        return $stmt->fetchAll(\PDO::FETCH_COLUMN);
    }

    private function snapshots(string $company): array
    {
        $stmt = $this->pdo->prepare('SELECT owner_identity_hash, updated_at FROM mobile_sync_snapshots WHERE company_uid = ? ORDER BY id');
        $stmt->execute([$company]);
        return $stmt->fetchAll();
    }

    private function everything(string $company): array
    {
        $rows = [];
        foreach (self::TABLES as $table) {
            $stmt = $this->pdo->prepare("SELECT * FROM $table WHERE company_uid = ? ORDER BY id");
            $stmt->execute([$company]);
            $rows[$table] = $stmt->fetchAll();
        }
        return $rows;
    }
}
