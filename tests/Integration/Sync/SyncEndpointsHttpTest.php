<?php
declare(strict_types=1);

namespace Tests\Integration\Sync;

use PDO;
use PHPUnit\Framework\TestCase;
use Tests\Helpers\LocalApiServer;

require_once __DIR__ . '/../../../api/sync/sync-helper.php';

/** The sync endpoints over real HTTP, called the way the desktop and the phone call them. */
final class SyncEndpointsHttpTest extends TestCase
{
    use LocalApiServer;

    private const PUSH_LIMIT = 262144;
    private const TABLES = ['mobile_sync_devices', 'mobile_sync_pairings', 'mobile_sync_queue', 'mobile_sync_snapshots'];
    private const RECEIVER_ENDPOINTS = ['queue/pull', 'queue/ack', 'snapshot/put', 'receiver/claim', 'pair/create'];

    private static string $baseUrl = '';

    private PDO $pdo;
    private string $tag = '';
    /** @var string[] */
    private array $companies = [];
    /** @var int[] */
    private array $deviceIds = [];

    public static function setUpBeforeClass(): void
    {
        // A 256K post_max_size makes the push limit testable; warnings are displayed so one leaking into an answer fails the test, all but PHP's startup warning, which production never displays.
        self::$baseUrl = self::startApiServer(__DIR__ . '/sync-router.php', [
            'post_max_size' => '256K',
            'display_errors' => '1',
            'display_startup_errors' => '0',
            'html_errors' => '1',
            'output_buffering' => '4096',
        ]);
    }

    public static function tearDownAfterClass(): void
    {
        self::stopApiServer();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo = $GLOBALS['pdo'];
        $this->tag = bin2hex(random_bytes(4));
        $this->clearAddressBuckets();
    }

    protected function tearDown(): void
    {
        if ($this->companies !== []) {
            $in = implode(',', array_fill(0, count($this->companies), '?'));
            $ids = $this->pdo->prepare("SELECT id FROM mobile_sync_devices WHERE company_uid IN ($in)");
            $ids->execute($this->companies);
            $this->deviceIds = array_merge($this->deviceIds, array_map('intval', $ids->fetchAll(PDO::FETCH_COLUMN)));
            foreach ([...self::TABLES, 'mobile_sync_receivers'] as $table) {
                $this->pdo->prepare("DELETE FROM $table WHERE company_uid IN ($in)")->execute($this->companies);
            }
        }
        foreach (array_unique($this->deviceIds) as $deviceId) {
            $this->deleteBuckets('sync_push_device', 'device:' . $deviceId);
        }
        $this->clearAddressBuckets();
        parent::tearDown();
    }

    public function test_a_v2_desktop_and_its_phone_sync_end_to_end(): void
    {
        $desktop = $this->owner(random_bytes(32));
        $company = $this->company('a');

        $phone = $this->pairPhone($desktop, $company);
        $this->assertIsInt($phone['device_id']);
        $this->assertSame($company, $phone['company_uid']);
        $token = $this->phone($phone['device_token']);

        $missing = $this->refused($this->post('snapshot/get', '{}', $token), 404, 'NO_SNAPSHOT');
        $this->assertNull($missing['updated_at']);
        $this->assertUtcNow($missing['server_now']);
        $this->assertSame(0, $missing['queue_count']);

        $put = $this->answer($this->post('snapshot/put', ['company_uid' => $company, 'ciphertext' => 'SNAPSHOT-1'], $desktop), 200);
        $this->assertUtcNow($put['updated_at']);

        $full = $this->answer($this->post('snapshot/get', '{}', $token), 200);
        $this->assertFalse($full['unchanged']);
        $this->assertSame('SNAPSHOT-1', $full['ciphertext']);
        $this->assertSame($put['updated_at'], $full['updated_at']);
        $this->assertUtcNow($full['server_now']);
        $this->assertSame(0, $full['queue_count']);

        $same = $this->answer($this->post('snapshot/get', ['known_updated_at' => $put['updated_at']], $token), 200);
        $this->assertTrue($same['unchanged']);
        $this->assertArrayNotHasKey('ciphertext', $same);
        $this->assertSame($put['updated_at'], $same['updated_at']);

        $this->assertSame('op-1', $this->answer($this->post('queue/push', ['ciphertext' => 'RECEIPT-1', 'op_id' => 'op-1'], $token), 200)['op_id']);
        $this->assertNull($this->answer($this->post('queue/push', ['ciphertext' => 'RECEIPT-2'], $token), 200)['op_id']);

        $peek = $this->answer($this->post('snapshot/peek', ['company_uid' => $company], $desktop), 200);
        $this->assertTrue($peek['found']);
        $this->assertFalse($peek['unchanged']);
        $this->assertSame('SNAPSHOT-1', $peek['ciphertext']);
        $this->assertSame($put['updated_at'], $peek['updated_at']);
        $this->assertSame(2, $peek['queue_count']);
        $peekSame = $this->answer($this->post('snapshot/peek', ['company_uid' => $company, 'known_updated_at' => $put['updated_at']], $desktop), 200);
        $this->assertTrue($peekSame['unchanged']);
        $this->assertArrayNotHasKey('ciphertext', $peekSame);

        $pull = $this->answer($this->post('queue/pull', ['company_uid' => $company], $desktop), 200);
        $this->assertSame(['RECEIPT-1', 'RECEIPT-2'], array_column($pull['items'], 'ciphertext'));
        $this->assertSame(0, $pull['remaining']);
        $this->assertSame(2, $this->answer($this->post('queue/ack', ['company_uid' => $company, 'ids' => array_column($pull['items'], 'id')], $desktop), 200)['deleted']);

        $devices = $this->answer($this->post('devices/list', ['company_uid' => $company], $desktop), 200)['devices'];
        $this->assertSame([$phone['device_id']], array_column($devices, 'id'));
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/D', $devices[0]['last_seen_at']);
        $this->assertUtcNow($devices[0]['last_seen_at_utc']);

        // Without the secret the same desktop is a different owner, so it sees none of this.
        $this->assertSame([], $this->answer($this->post('devices/list', ['company_uid' => $company], $this->legacy('desktop-' . $this->tag)), 200)['devices']);
    }

    public function test_short_code_pairing_gives_the_phone_its_id_and_the_key_once(): void
    {
        $desktop = $this->owner(random_bytes(32));
        $company = $this->company('a');
        $pairing = $this->answer($this->post('pair/create', ['company_uid' => $company, 'company_label' => 'Acme'], $desktop), 200);

        $claim = $this->answer($this->post('pair/claim', ['code' => $pairing['short_code'], 'phone_public_key' => 'cHVibGljLWtleQ==', 'device_label' => 'Pixel 8']), 200);
        $this->assertIsInt($claim['device_id']);
        $this->deviceIds[] = $claim['device_id'];
        $phone = $this->phone($claim['device_token']);

        $this->assertSame(['success' => true, 'pending' => true], $this->answer($this->post('pair/key', '{}', $phone), 200));

        $status = $this->answer($this->post('pair/status', ['pairing_token' => $pairing['pairing_token']], $desktop), 200);
        $this->assertSame('claimed', $status['status']);
        $this->assertSame('cHVibGljLWtleQ==', $status['phone_public_key']);
        $this->answer($this->post('pair/deliver', ['pairing_token' => $pairing['pairing_token'], 'encrypted_sync_key' => 'c3luYy1rZXk='], $desktop), 200);

        $this->assertSame(['success' => true, 'encrypted_sync_key' => 'c3luYy1rZXk='], $this->answer($this->post('pair/key', '{}', $phone), 200));
        $this->refused($this->post('pair/key', '{}', $phone), 404, 'NOT_FOUND');

        $devices = $this->answer($this->post('devices/list', ['company_uid' => $company], $desktop), 200)['devices'];
        $this->assertSame([$claim['device_id']], array_column($devices, 'id'));
        $this->refused($this->post('snapshot/get', '{}', $phone), 404, 'NO_SNAPSHOT');
    }

    /** Desktop 2.0.27 sends no X-Sync-Owner, and everything it does has to keep working the way it did. */
    public function test_a_desktop_without_the_owner_header_works_as_before(): void
    {
        $deviceId = 'desktop-' . $this->tag;
        $desktop = $this->legacy($deviceId);
        $company = $this->company('a');

        $phone = $this->pairPhone($desktop, $company);
        $token = $this->phone($phone['device_token']);
        $this->answer($this->post('snapshot/put', ['company_uid' => $company, 'ciphertext' => 'SNAPSHOT'], $desktop), 200);
        $this->assertSame('SNAPSHOT', $this->answer($this->post('snapshot/get', '{}', $token), 200)['ciphertext']);
        $this->answer($this->post('queue/push', ['ciphertext' => 'RECEIPT'], $token), 200);
        $this->assertSame(['RECEIPT'], array_column($this->answer($this->post('queue/pull', ['company_uid' => $company], $desktop), 200)['items'], 'ciphertext'));

        $legacyOwner = hash('sha256', $deviceId);
        $expected = array_fill_keys(self::TABLES, [$legacyOwner]);
        $this->assertSame($expected, $this->ownersOf($company));

        // A header that is not 32 bytes of base64 is ignored, never turned into a new owner.
        foreach (['not base64!', base64_encode(random_bytes(31)), base64_encode(random_bytes(33))] as $bad) {
            $devices = $this->answer($this->post('devices/list', ['company_uid' => $company], ['X-Sync-Owner' => $bad] + $desktop), 200)['devices'];
            $this->assertSame([$phone['device_id']], array_column($devices, 'id'));
        }
        $this->assertSame($expected, $this->ownersOf($company));
    }

    public function test_the_first_v2_request_moves_only_that_companys_rows_and_the_phone_carries_on(): void
    {
        $deviceId = 'desktop-' . $this->tag;
        $legacy = $this->legacy($deviceId);
        $secret = random_bytes(32);
        $v2 = $this->owner($secret, $legacy);
        $a = $this->company('a');
        $b = $this->company('b');

        $phoneA = $this->pairPhone($legacy, $a);
        $phoneB = $this->pairPhone($legacy, $b);
        $snapshotA = $this->answer($this->post('snapshot/put', ['company_uid' => $a, 'ciphertext' => 'SNAPSHOT-A'], $legacy), 200)['updated_at'];
        $this->answer($this->post('snapshot/put', ['company_uid' => $b, 'ciphertext' => 'SNAPSHOT-B'], $legacy), 200);
        $this->answer($this->post('queue/push', ['ciphertext' => 'RECEIPT-A1'], $this->phone($phoneA['device_token'])), 200);

        // Phones paired by 2.0.27 have no receiving file, so the user chooses one, and that first v2 request moves the rows.
        $this->answer($this->post('receiver/claim', ['company_uid' => $a], $v2), 200);
        $pull = $this->answer($this->post('queue/pull', ['company_uid' => $a], $v2), 200);
        $this->assertSame(['RECEIPT-A1'], array_column($pull['items'], 'ciphertext'));

        $v2Owner = sync_owner_v2_hash($secret, 'sandbox');
        $legacyOwner = hash('sha256', $deviceId);
        $this->assertSame(array_fill_keys(self::TABLES, [$v2Owner]), $this->ownersOf($a));
        $this->assertSame(
            ['mobile_sync_devices' => [$legacyOwner], 'mobile_sync_pairings' => [$legacyOwner], 'mobile_sync_queue' => [], 'mobile_sync_snapshots' => [$legacyOwner]],
            $this->ownersOf($b)
        );

        // The phone keeps its token, and the snapshot keeps its time so the phone does not download it again.
        $same = $this->answer($this->post('snapshot/get', ['known_updated_at' => $snapshotA], $this->phone($phoneA['device_token'])), 200);
        $this->assertTrue($same['unchanged']);
        $this->assertSame(1, $same['queue_count']);
        $this->answer($this->post('queue/push', ['ciphertext' => 'RECEIPT-A2'], $this->phone($phoneA['device_token'])), 200);
        $this->assertSame(2, $this->answer($this->post('snapshot/peek', ['company_uid' => $a], $v2), 200)['queue_count']);

        $this->assertSame([], $this->answer($this->post('devices/list', ['company_uid' => $a], $legacy), 200)['devices']);
        $this->assertSame([$phoneB['device_id']], array_column($this->answer($this->post('devices/list', ['company_uid' => $b], $legacy), 200)['devices'], 'id'));
    }

    /** A Premium desktop whose subscription lapsed still finds its phones, because the move does not need the license to be valid. */
    public function test_rows_under_a_lapsed_license_move_to_the_owner_secret(): void
    {
        $license = 'PREM-LAPSED-' . $this->tag;
        $company = $this->company('a');
        $token = bin2hex(random_bytes(32));
        $this->pdo->prepare('INSERT INTO mobile_sync_devices (environment, device_token_hash, owner_identity_hash, company_uid, device_label) VALUES (\'sandbox\', ?, ?, ?, ?)')
            ->execute([hash('sha256', $token), hash('sha256', $license), $company, 'Pixel 8']);
        $deviceId = (int) $this->pdo->lastInsertId();
        $desktop = $this->legacy('desktop-' . $this->tag, $license);

        $this->assertSame([], $this->answer($this->post('devices/list', ['company_uid' => $company], $desktop), 200)['devices']);

        $devices = $this->answer($this->post('devices/list', ['company_uid' => $company], $this->owner(random_bytes(32), $desktop)), 200)['devices'];
        $this->assertSame([$deviceId], array_column($devices, 'id'));
        $this->refused($this->post('snapshot/get', '{}', $this->phone($token)), 404, 'NO_SNAPSHOT');
    }

    public function test_the_same_secret_is_a_different_owner_in_production(): void
    {
        $secret = random_bytes(32);
        $sandbox = $this->owner($secret);
        $production = $this->owner($secret, ['X-Harness-Env' => 'APP_ENV=production']);
        $company = $this->company('a');

        $sandboxPhone = $this->pairPhone($sandbox, $company);
        $this->answer($this->post('snapshot/put', ['company_uid' => $company, 'ciphertext' => 'SANDBOX'], $sandbox), 200);

        $this->assertSame([], $this->answer($this->post('devices/list', ['company_uid' => $company], $production), 200)['devices']);
        $this->assertFalse($this->answer($this->post('snapshot/peek', ['company_uid' => $company], $production), 200)['found']);

        $productionPhone = $this->pairPhone($production, $company);
        $this->answer($this->post('snapshot/put', ['company_uid' => $company, 'ciphertext' => 'PRODUCTION'], $production), 200);

        $productionEnv = ['X-Harness-Env' => 'APP_ENV=production'];
        $this->assertSame('SANDBOX', $this->answer($this->post('snapshot/get', '{}', $this->phone($sandboxPhone['device_token'])), 200)['ciphertext']);
        $this->assertSame('PRODUCTION', $this->answer($this->post('snapshot/get', '{}', $this->phone($productionPhone['device_token'], $productionEnv)), 200)['ciphertext']);
        // A phone's token works only in the environment that paired it.
        $this->refused($this->post('snapshot/get', '{}', $this->phone($sandboxPhone['device_token'], $productionEnv)), 401, 'DEVICE_REVOKED');
        $this->refused($this->post('snapshot/get', '{}', $this->phone($productionPhone['device_token'])), 401, 'DEVICE_REVOKED');
        $this->assertSame([$sandboxPhone['device_id']], array_column($this->answer($this->post('devices/list', ['company_uid' => $company], $sandbox), 200)['devices'], 'id'));
        $this->assertSame([$productionPhone['device_id']], array_column($this->answer($this->post('devices/list', ['company_uid' => $company], $production), 200)['devices'], 'id'));

        $owners = $this->ownersOf($company)['mobile_sync_devices'];
        $expected = [sync_owner_v2_hash($secret, 'sandbox'), sync_owner_v2_hash($secret, 'production')];
        sort($owners);
        sort($expected);
        $this->assertSame($expected, $owners);
    }

    /** The phone unpairs itself on DEVICE_REVOKED, so only a token the server does not know may produce it. */
    public function test_only_an_unknown_or_revoked_token_answers_device_revoked(): void
    {
        foreach (['snapshot/get', 'queue/push', 'pair/key'] as $endpoint) {
            $this->refused($this->post($endpoint, ['ciphertext' => 'X']), 401, 'UNAUTHORIZED');
            $this->refused($this->post($endpoint, ['ciphertext' => 'X'], $this->phone(bin2hex(random_bytes(32)))), 401, 'DEVICE_REVOKED');
        }

        $desktop = $this->owner(random_bytes(32));
        $company = $this->company('a');
        $phone = $this->pairPhone($desktop, $company);
        $token = $this->phone($phone['device_token']);
        $this->refused($this->post('snapshot/get', '{}', $token), 404, 'NO_SNAPSHOT');
        // Owner endpoints never accept a phone's token.
        $this->refused($this->post('devices/list', ['company_uid' => $company], $token), 401, 'UNAUTHORIZED');

        $this->answer($this->post('devices/revoke', ['company_uid' => $company, 'device_id' => $phone['device_id']], $desktop), 200);
        $this->refused($this->post('snapshot/get', '{}', $token), 401, 'DEVICE_REVOKED');
        $this->refused($this->post('queue/push', ['ciphertext' => 'X'], $token), 401, 'DEVICE_REVOKED');
    }

    public function test_revoking_a_phone_keeps_what_it_already_sent(): void
    {
        $desktop = $this->owner(random_bytes(32));
        $company = $this->company('a');
        $phone = $this->pairPhone($desktop, $company);
        $this->answer($this->post('snapshot/put', ['company_uid' => $company, 'ciphertext' => 'SNAPSHOT'], $desktop), 200);
        foreach (['RECEIPT-1', 'RECEIPT-2'] as $receipt) {
            $this->answer($this->post('queue/push', ['ciphertext' => $receipt], $this->phone($phone['device_token'])), 200);
        }
        $revoke = ['company_uid' => $company, 'device_id' => $phone['device_id']];

        $this->assertSame(['success' => true, 'remaining_devices' => 0, 'queue_count' => 2], $this->answer($this->post('devices/revoke', $revoke, $desktop), 200));
        $pull = $this->answer($this->post('queue/pull', ['company_uid' => $company], $desktop), 200);
        $this->assertSame(['RECEIPT-1', 'RECEIPT-2'], array_column($pull['items'], 'ciphertext'));
        $this->assertTrue($this->answer($this->post('snapshot/peek', ['company_uid' => $company], $desktop), 200)['found']);

        $this->answer($this->post('queue/ack', ['company_uid' => $company, 'ids' => array_column($pull['items'], 'id')], $desktop), 200);
        $this->assertSame(['success' => true, 'remaining_devices' => 0, 'queue_count' => 0], $this->answer($this->post('devices/revoke', $revoke, $desktop), 200));
        $this->assertFalse($this->answer($this->post('snapshot/peek', ['company_uid' => $company], $desktop), 200)['found']);
    }

    public function test_every_refusal_is_a_json_error_with_a_code(): void
    {
        $this->refused($this->send('GET', '/api/sync/snapshot/get.php', null), 405, 'METHOD_NOT_ALLOWED');
        $preflight = $this->send('OPTIONS', '/api/sync/queue/push.php', null);
        $this->assertSame(204, $preflight['status']);
        $this->assertSame('', $preflight['raw']);

        $desktop = $this->owner(random_bytes(32));
        $company = $this->company('a');
        $this->refused($this->post('pair/create', '{not json', $desktop), 400, 'INVALID_JSON');
        $this->refused($this->post('pair/create', ['company_uid' => ''], $desktop), 400, 'INVALID_COMPANY');
        $this->refused($this->post('snapshot/put', ['company_uid' => $company, 'ciphertext' => ['not', 'a', 'string']], $desktop), 400, 'INVALID_INPUT');
        $this->refused($this->post('snapshot/peek', ['company_uid' => ''], $desktop), 400, 'INVALID_COMPANY');
        $this->refused($this->post('queue/pull', ['company_uid' => $company, 'after_id' => 'abc'], $desktop), 400, 'INVALID_INPUT');
        $this->refused($this->post('pair/status', ['pairing_token' => 'nope'], $desktop), 404, 'NOT_FOUND');
        $this->refused($this->post('pair/redeem', ['pairing_token' => 'nope']), 410, 'PAIRING_EXPIRED');
        $this->refused($this->post('pair/claim', ['code' => 'ZZZZZZZZ', 'phone_public_key' => 'a2V5']), 400, 'INVALID_CODE');
        $this->refused($this->post('devices/list', ['company_uid' => $company]), 401, 'UNAUTHORIZED');

        $phone = $this->phone($this->pairPhone($desktop, $company)['device_token']);
        $this->refused($this->post('queue/push', ['ciphertext' => 'X', 'op_id' => 'has spaces'], $phone), 400, 'INVALID_OP_ID');
        $this->refused($this->post('queue/push', ['ciphertext' => 'X', 'op_id' => str_repeat('a', 65)], $phone), 400, 'INVALID_OP_ID');
        $this->refused($this->post('queue/push', ['op_id' => 'op-1'], $phone), 400, 'INVALID_INPUT');
        $this->refused($this->post('queue/push', '[1, 2', $phone), 400, 'INVALID_JSON');
        $this->assertSame(0, $this->answer($this->post('snapshot/peek', ['company_uid' => $company], $desktop), 200)['queue_count']);
    }

    public function test_the_guard_answers_in_json_whatever_php_does(): void
    {
        $stray = $this->fault('stray-output');
        $this->assertSame(200, $stray['status']);
        $this->assertSame('{"success":true}', $stray['raw']);

        $this->refused($this->fault('exception'), 500, 'SERVER_ERROR');
        $database = $this->fault('database');
        $this->refused($database, 503, 'SERVICE_UNAVAILABLE');
        $this->assertSame('30', $database['headers']['retry-after'] ?? null);
        $this->refused($this->fault('fatal'), 500, 'SERVER_ERROR');
        $this->refused($this->fault('no-answer'), 500, 'SERVER_ERROR');
        $this->assertSame(['success' => true, 'fault' => 'none'], $this->answer($this->fault(''), 200));

        $refused = $this->fault('database-refused');
        $this->assertSame(1406, $this->refused($refused, 500, 'DATABASE_REFUSED')['db_error']);
        $this->assertArrayNotHasKey('retry-after', $refused['headers']);
        $tooLarge = $this->refused($this->fault('database-too-large'), 413, 'PAYLOAD_TOO_LARGE');
        $this->assertIsInt($tooLarge['limit_bytes']);
    }

    public function test_only_the_receiving_file_pulls_acks_and_uploads(): void
    {
        $desktop = $this->owner(random_bytes(32));
        $company = $this->company('a');
        $phone = $this->pairPhone($desktop, $company);
        $main = $this->file('main', $desktop);
        $copy = $this->file('copy', $desktop);

        // The file that paired the phone receives.
        $this->answer($this->post('snapshot/put', ['company_uid' => $company, 'ciphertext' => 'SNAPSHOT'] + $main, $desktop), 200);
        $this->answer($this->post('queue/push', ['ciphertext' => 'RECEIPT', 'op_id' => 'op-1'], $this->phone($phone['device_token'])), 200);

        foreach (['queue/pull' => [], 'queue/ack' => ['ids' => [1]], 'snapshot/put' => ['ciphertext' => 'COPY-SNAPSHOT']] as $endpoint => $body) {
            $refusal = $this->refused($this->post($endpoint, ['company_uid' => $company] + $body + $copy, $desktop), 409, 'NOT_RECEIVER');
            $this->assertSame('LABEL-main', $refusal['receiver']['label'], $endpoint);
            $this->assertFalse($refusal['receiver']['you'], $endpoint);
        }
        $this->assertSame(1, $this->answer($this->post('snapshot/peek', ['company_uid' => $company], $desktop), 200)['queue_count']);

        $peek = $this->answer($this->post('snapshot/peek', ['company_uid' => $company, 'receiver_key' => $copy['receiver_key']], $desktop), 200);
        $this->assertSame('SNAPSHOT', $peek['ciphertext']);
        $this->assertFalse($peek['receiver']['you']);
        $this->assertSame('LABEL-main', $peek['receiver']['label']);
        $this->assertNull($peek['receiver']['last_pull_at']);
        $this->assertTrue($this->answer($this->post('snapshot/peek', ['company_uid' => $company, 'receiver_key' => $main['receiver_key']], $desktop), 200)['receiver']['you']);

        $pull = $this->answer($this->post('queue/pull', ['company_uid' => $company] + $main, $desktop), 200);
        $this->assertSame(['RECEIPT'], array_column($pull['items'], 'ciphertext'));
        $this->assertUtcNow($this->answer($this->post('snapshot/get', '{}', $this->phone($phone['device_token'])), 200)['receiver']['last_pull_at']);

        $this->refused($this->post('queue/pull', ['company_uid' => $company, 'receiver_key' => 'not-hex'], $desktop), 400, 'RECEIVER_REQUIRED');
    }

    public function test_claiming_moves_receiving_once_the_old_file_has_finished(): void
    {
        $desktop = $this->owner(random_bytes(32));
        $company = $this->company('a');
        $phone = $this->phone($this->pairPhone($desktop, $company)['device_token']);
        $main = $this->file('main', $desktop);
        $copy = $this->file('copy', $desktop);
        $this->answer($this->post('queue/push', ['ciphertext' => 'RECEIPT', 'op_id' => 'op-1'], $phone), 200);
        $pull = $this->answer($this->post('queue/pull', ['company_uid' => $company] + $main, $desktop), 200);

        // The main file has taken an item and not acked it yet, so it may be booking it right now.
        $busy = $this->refused($this->post('receiver/claim', ['company_uid' => $company] + $copy, $desktop), 409, 'RECEIVER_BUSY');
        $this->assertSame('LABEL-main', $busy['receiver']['label']);

        $this->answer($this->post('queue/ack', ['company_uid' => $company, 'ids' => array_column($pull['items'], 'id')] + $main, $desktop), 200);
        $claim = $this->answer($this->post('receiver/claim', ['company_uid' => $company] + $copy, $desktop), 200);
        $this->assertSame('LABEL-main', $claim['previous']['label']);
        $this->assertNull($this->answer($this->post('receiver/claim', ['company_uid' => $company] + $copy, $desktop), 200)['previous']);

        $this->answer($this->post('queue/push', ['ciphertext' => 'RECEIPT-2', 'op_id' => 'op-2'], $phone), 200);
        $this->refused($this->post('queue/pull', ['company_uid' => $company] + $main, $desktop), 409, 'NOT_RECEIVER');
        $this->assertSame(['RECEIPT-2'], array_column($this->answer($this->post('queue/pull', ['company_uid' => $company] + $copy, $desktop), 200)['items'], 'ciphertext'));
    }

    public function test_an_item_taken_long_ago_does_not_block_a_claim(): void
    {
        $desktop = $this->owner(random_bytes(32));
        $company = $this->company('a');
        $phone = $this->phone($this->pairPhone($desktop, $company)['device_token']);
        $this->answer($this->post('queue/push', ['ciphertext' => 'RECEIPT'], $phone), 200);
        $this->answer($this->post('queue/pull', ['company_uid' => $company] + $this->file('main', $desktop), $desktop), 200);
        $this->pdo->prepare('UPDATE mobile_sync_queue SET taken_at = NOW() - INTERVAL 11 MINUTE WHERE company_uid = ?')->execute([$company]);

        $this->answer($this->post('receiver/claim', ['company_uid' => $company] + $this->file('copy', $desktop), $desktop), 200);
        $this->assertSame(['RECEIPT'], array_column($this->answer($this->post('queue/pull', ['company_uid' => $company] + $this->file('copy', $desktop), $desktop), 200)['items'], 'ciphertext'));
    }

    public function test_a_retried_push_is_stored_once_and_keeps_its_first_copy(): void
    {
        $desktop = $this->owner(random_bytes(32));
        $company = $this->company('a');
        $phone = $this->phone($this->pairPhone($desktop, $company)['device_token']);

        $this->answer($this->post('queue/push', ['ciphertext' => 'FIRST', 'op_id' => 'op-1'], $phone), 200);
        $this->assertSame('op-1', $this->answer($this->post('queue/push', ['ciphertext' => 'RETRY', 'op_id' => 'op-1'], $phone), 200)['op_id']);
        $this->answer($this->post('queue/push', ['ciphertext' => 'OTHER', 'op_id' => 'op-2'], $phone), 200);

        $pull = $this->answer($this->post('queue/pull', ['company_uid' => $company], $desktop), 200);
        $this->assertSame(['FIRST', 'OTHER'], array_column($pull['items'], 'ciphertext'));

        // Once booked and acked, the same op id is a new arrival that the desktop answers from its own record.
        $this->answer($this->post('queue/ack', ['company_uid' => $company, 'ids' => array_column($pull['items'], 'id')], $desktop), 200);
        $this->answer($this->post('queue/push', ['ciphertext' => 'LATE', 'op_id' => 'op-1'], $phone), 200);
        $this->assertSame(['LATE'], array_column($this->answer($this->post('queue/pull', ['company_uid' => $company], $desktop), 200)['items'], 'ciphertext'));
    }

    public function test_a_phone_can_unpair_itself_and_what_it_sent_stays(): void
    {
        $desktop = $this->owner(random_bytes(32));
        $company = $this->company('a');
        $phone = $this->pairPhone($desktop, $company);
        $token = $this->phone($phone['device_token']);
        $this->answer($this->post('queue/push', ['ciphertext' => 'RECEIPT'], $token), 200);

        $this->assertSame(['success' => true], $this->answer($this->post('devices/unpair', '{}', $token), 200));
        $this->refused($this->post('snapshot/get', '{}', $token), 401, 'DEVICE_REVOKED');
        $this->assertSame([], $this->answer($this->post('devices/list', ['company_uid' => $company], $desktop), 200)['devices']);
        $this->assertSame(['RECEIPT'], array_column($this->answer($this->post('queue/pull', ['company_uid' => $company], $desktop), 200)['items'], 'ciphertext'));
    }

    public function test_once_no_phone_or_item_is_left_any_file_can_claim(): void
    {
        $desktop = $this->owner(random_bytes(32));
        $company = $this->company('a');
        $phone = $this->pairPhone($desktop, $company);
        $this->answer($this->post('snapshot/put', ['company_uid' => $company, 'ciphertext' => 'SNAPSHOT'], $desktop), 200);
        $this->answer($this->post('devices/revoke', ['company_uid' => $company, 'device_id' => $phone['device_id']], $desktop), 200);

        $new = $this->file('new', $desktop);
        $this->assertNull($this->refused($this->post('snapshot/put', ['company_uid' => $company, 'ciphertext' => 'NEW'] + $new, $desktop), 409, 'NOT_RECEIVER')['receiver']);
        $this->answer($this->post('receiver/claim', ['company_uid' => $company] + $new, $desktop), 200);
        $this->answer($this->post('snapshot/put', ['company_uid' => $company, 'ciphertext' => 'NEW'] + $new, $desktop), 200);
    }

    public function test_no_file_receives_until_one_is_chosen(): void
    {
        $desktop = $this->owner(random_bytes(32));
        $company = $this->company('a');
        $phone = $this->phone($this->pairPhone($desktop, $company)['device_token']);
        $this->answer($this->post('queue/push', ['ciphertext' => 'RECEIPT', 'op_id' => 'op-1'], $phone), 200);
        $this->pdo->prepare('DELETE FROM mobile_sync_receivers WHERE company_uid = ?')->execute([$company]);

        foreach (['main', 'copy'] as $name) {
            $file = $this->file($name, $desktop);
            $this->assertNull($this->answer($this->post('snapshot/peek', ['company_uid' => $company] + $file, $desktop), 200)['receiver'], $name);
            $this->assertNull($this->refused($this->post('queue/pull', ['company_uid' => $company] + $file, $desktop), 409, 'NOT_RECEIVER')['receiver'], $name);
        }

        $this->answer($this->post('receiver/claim', ['company_uid' => $company] + $this->file('copy', $desktop), $desktop), 200);
        $this->assertSame(['RECEIPT'], array_column($this->answer($this->post('queue/pull', ['company_uid' => $company] + $this->file('copy', $desktop), $desktop), 200)['items'], 'ciphertext'));
    }

    public function test_pairing_chooses_the_pairing_file_only_when_none_receives(): void
    {
        $desktop = $this->owner(random_bytes(32));
        $company = $this->company('a');
        $this->pairPhone($desktop, $company);
        $this->answer($this->post('pair/create', ['company_uid' => $company, 'company_label' => 'Acme'] + $this->file('copy', $desktop), $desktop), 200);

        $peek = $this->answer($this->post('snapshot/peek', ['company_uid' => $company] + $this->file('main', $desktop), $desktop), 200);
        $this->assertTrue($peek['receiver']['you']);
        $this->assertSame('LABEL-main', $peek['receiver']['label']);
    }

    public function test_pulling_an_item_again_keeps_when_it_was_first_taken(): void
    {
        $desktop = $this->owner(random_bytes(32));
        $company = $this->company('a');
        $phone = $this->phone($this->pairPhone($desktop, $company)['device_token']);
        $this->answer($this->post('queue/push', ['ciphertext' => 'HELD', 'op_id' => 'op-1'], $phone), 200);
        $this->answer($this->post('queue/pull', ['company_uid' => $company], $desktop), 200);
        $this->pdo->prepare('UPDATE mobile_sync_queue SET taken_at = NOW() - INTERVAL 11 MINUTE WHERE company_uid = ?')->execute([$company]);

        // An item the receiver holds is pulled on every run, and holding it doesn't keep another file from taking over.
        $this->answer($this->post('queue/pull', ['company_uid' => $company], $desktop), 200);
        $this->answer($this->post('receiver/claim', ['company_uid' => $company] + $this->file('copy', $desktop), $desktop), 200);
        $this->assertSame(['HELD'], array_column($this->answer($this->post('queue/pull', ['company_uid' => $company] + $this->file('copy', $desktop), $desktop), 200)['items'], 'ciphertext'));
    }

    public function test_desktop_2_0_27_needs_no_receiver(): void
    {
        $desktop = $this->legacy('desktop-' . $this->tag);
        $company = $this->company('a');
        $this->answer($this->post('snapshot/put', ['company_uid' => $company, 'ciphertext' => 'SNAPSHOT'], $desktop), 200);
        $this->answer($this->post('queue/pull', ['company_uid' => $company], $desktop), 200);
        $this->refused($this->post('receiver/claim', ['company_uid' => $company], $desktop), 400, 'RECEIVER_REQUIRED');
    }

    public function test_a_push_over_the_limit_answers_413_with_the_limit_and_queues_nothing(): void
    {
        $desktop = $this->owner(random_bytes(32));
        $company = $this->company('a');
        $phone = $this->phone($this->pairPhone($desktop, $company)['device_token']);

        $tooBig = $this->refused($this->post('queue/push', ['ciphertext' => str_repeat('A', 300 * 1024), 'op_id' => 'big'], $phone), 413, 'PAYLOAD_TOO_LARGE');
        $this->assertSame(self::PUSH_LIMIT, $tooBig['limit_bytes']);

        $this->assertSame('fits', $this->answer($this->post('queue/push', ['ciphertext' => str_repeat('B', 100 * 1024), 'op_id' => 'fits'], $phone), 200)['op_id']);
        $this->assertSame(1, $this->answer($this->post('snapshot/peek', ['company_uid' => $company], $desktop), 200)['queue_count']);
    }

    /** The desktop checks its snapshot against the limit peek reports, and a larger one is refused with that limit rather than lost to post_max_size. */
    public function test_a_snapshot_over_the_limit_peek_reports_answers_413_with_that_limit(): void
    {
        $desktop = $this->owner(random_bytes(32));
        $company = $this->company('a');
        $phone = $this->phone($this->pairPhone($desktop, $company)['device_token']);
        $limit = $this->answer($this->post('snapshot/peek', ['company_uid' => $company], $desktop), 200)['snapshot_limit_bytes'];
        $this->assertSame(self::PUSH_LIMIT, $limit);

        $tooBig = $this->refused($this->post('snapshot/put', ['company_uid' => $company, 'ciphertext' => str_repeat('S', 300 * 1024)], $desktop), 413, 'PAYLOAD_TOO_LARGE');
        $this->assertSame($limit, $tooBig['limit_bytes']);

        $fits = str_repeat('S', 200 * 1024);
        $this->answer($this->post('snapshot/put', ['company_uid' => $company, 'ciphertext' => $fits], $desktop), 200);
        $this->assertSame($fits, $this->answer($this->post('snapshot/get', '{}', $phone), 200)['ciphertext']);
    }

    public function test_each_phone_has_its_own_push_allowance(): void
    {
        $desktop = $this->owner(random_bytes(32));
        $company = $this->company('a');
        $smallAllowance = ['X-Harness-Env' => 'RL_SYNC_PUSH_DEVICE_MAX=2'];
        $first = $this->phone($this->pairPhone($desktop, $company)['device_token'], $smallAllowance);
        $second = $this->phone($this->pairPhone($desktop, $company, 'Galaxy S23')['device_token'], $smallAllowance);

        $this->answer($this->post('queue/push', ['ciphertext' => 'ONE'], $first), 200);
        $this->answer($this->post('queue/push', ['ciphertext' => 'TWO'], $first), 200);
        $limited = $this->post('queue/push', ['ciphertext' => 'THREE'], $first);
        $this->refused($limited, 429, 'RATE_LIMITED');
        $this->assertSame('900', $limited['headers']['retry-after'] ?? null);

        $this->answer($this->post('queue/push', ['ciphertext' => 'FROM-THE-OTHER-PHONE'], $second), 200);
        $this->assertSame(3, $this->answer($this->post('snapshot/peek', ['company_uid' => $company], $desktop), 200)['queue_count']);
    }

    public function test_only_a_companys_first_snapshot_counts_against_the_daily_allowance(): void
    {
        $desktop = $this->owner(random_bytes(32), ['X-Harness-Env' => 'RL_SYNC_SNAPSHOT_NEW_MAX=1']);
        $first = $this->company('a');
        $second = $this->company('b');
        $this->answer($this->post('receiver/claim', ['company_uid' => $first], $desktop), 200);
        $this->answer($this->post('receiver/claim', ['company_uid' => $second], $desktop), 200);

        $this->answer($this->post('snapshot/put', ['company_uid' => $first, 'ciphertext' => 'ONE'], $desktop), 200);
        $this->answer($this->post('snapshot/put', ['company_uid' => $first, 'ciphertext' => 'TWO'], $desktop), 200);
        $limited = $this->post('snapshot/put', ['company_uid' => $second, 'ciphertext' => 'NEW'], $desktop);

        $this->refused($limited, 429, 'RATE_LIMITED');
        $this->assertSame('86400', $limited['headers']['retry-after'] ?? null);
    }

    public function test_a_full_queue_refuses_new_items_but_answers_a_retry(): void
    {
        $secret = random_bytes(32);
        $desktop = $this->owner($secret);
        $company = $this->company('a');
        $phone = $this->phone($this->pairPhone($desktop, $company)['device_token']);
        $this->answer($this->post('queue/push', ['ciphertext' => 'FIRST', 'op_id' => 'op-first'], $phone), 200);
        $insert = $this->pdo->prepare('INSERT INTO mobile_sync_queue (environment, company_uid, owner_identity_hash, from_device_id, ciphertext) VALUES (\'sandbox\', ?, ?, 1, ?)');
        for ($i = 2; $i <= SYNC_QUEUE_MAX_ITEMS; $i++) {
            $insert->execute([$company, sync_owner_v2_hash($secret, 'sandbox'), 'ITEM-' . $i]);
        }

        $full = $this->post('queue/push', ['ciphertext' => 'ONE-TOO-MANY', 'op_id' => 'op-new'], $phone);
        $this->refused($full, 429, 'QUEUE_FULL');
        $this->assertSame('3600', $full['headers']['retry-after'] ?? null);
        $this->assertSame('op-first', $this->answer($this->post('queue/push', ['ciphertext' => 'FIRST', 'op_id' => 'op-first'], $phone), 200)['op_id']);
        $this->assertSame(SYNC_QUEUE_MAX_ITEMS, sync_queue_count($company, sync_owner_v2_hash($secret, 'sandbox')));
    }

    public function test_pull_says_how_many_are_left_and_pages_with_after_id(): void
    {
        $secret = random_bytes(32);
        $desktop = $this->owner($secret);
        $company = $this->company('a');
        $insert = $this->pdo->prepare('INSERT INTO mobile_sync_queue (environment, company_uid, owner_identity_hash, from_device_id, ciphertext) VALUES (\'sandbox\', ?, ?, 1, ?)');
        for ($i = 1; $i <= 205; $i++) {
            $insert->execute([$company, sync_owner_v2_hash($secret, 'sandbox'), 'ITEM-' . $i]);
        }
        $this->answer($this->post('receiver/claim', ['company_uid' => $company], $desktop), 200);

        $first = $this->answer($this->post('queue/pull', ['company_uid' => $company], $desktop), 200);
        $this->assertCount(200, $first['items']);
        $this->assertSame(5, $first['remaining']);

        $second = $this->answer($this->post('queue/pull', ['company_uid' => $company, 'after_id' => $first['items'][199]['id']], $desktop), 200);
        $this->assertSame(array_map(fn (int $i) => 'ITEM-' . $i, range(201, 205)), array_column($second['items'], 'ciphertext'));
        $this->assertSame(0, $second['remaining']);

        $end = $this->answer($this->post('queue/pull', ['company_uid' => $company, 'after_id' => (string) $second['items'][4]['id']], $desktop), 200);
        $this->assertSame(['success' => true, 'items' => [], 'remaining' => 0], $end);

        // Without after_id the oldest come back again, as desktop 2.0.27 expects until it acks them.
        $again = $this->answer($this->post('queue/pull', ['company_uid' => $company], $desktop), 200);
        $this->assertSame($first['items'][0]['id'], $again['items'][0]['id']);
    }

    private function company(string $name): string
    {
        $uid = 'http-' . $this->tag . '-' . $name;
        $this->companies[] = $uid;
        return $uid;
    }

    /** The receiver fields one company file of the desktop with $owner headers sends. */
    private function file(string $name, array $owner): array
    {
        return ['receiver_key' => hash('sha256', $name . '|' . $owner['X-Sync-Owner']), 'receiver_label' => 'LABEL-' . $name];
    }

    private function owner(string $secret, array $headers = []): array
    {
        return ['X-Sync-Owner' => base64_encode($secret)] + $headers;
    }

    /** The headers desktop 2.0.27 sends: its device id, and its license key when it has one. */
    private function legacy(string $deviceId, ?string $license = null): array
    {
        $headers = ['X-Device-Id' => $deviceId];
        if ($license !== null) {
            $headers['Authorization'] = 'Bearer ' . $license;
            $headers['X-License-Key'] = $license;
        }
        return $headers;
    }

    private function phone(string $deviceToken, array $headers = []): array
    {
        return ['X-Sync-Device-Token' => $deviceToken] + $headers;
    }

    /** Pairs a phone by QR code and returns the redeem answer. */
    private function pairPhone(array $desktop, string $company, string $label = 'Pixel 8'): array
    {
        $pairing = $this->answer($this->post('pair/create', ['company_uid' => $company, 'company_label' => 'Acme'], $desktop), 200);
        $environment = isset($desktop['X-Harness-Env']) ? ['X-Harness-Env' => $desktop['X-Harness-Env']] : [];
        $phone = $this->answer($this->post('pair/redeem', ['pairing_token' => $pairing['pairing_token'], 'device_label' => $label], $environment), 200);
        $this->deviceIds[] = $phone['device_id'];
        return $phone;
    }

    /** @return array<string, string[]> Each table's owner hashes for one company. */
    private function ownersOf(string $company): array
    {
        $owners = [];
        foreach (self::TABLES as $table) {
            $stmt = $this->pdo->prepare("SELECT DISTINCT owner_identity_hash FROM $table WHERE company_uid = ?");
            $stmt->execute([$company]);
            $owners[$table] = $stmt->fetchAll(PDO::FETCH_COLUMN);
        }
        return $owners;
    }

    private function post(string $endpoint, array|string $body = '{}', array $headers = []): array
    {
        // A desktop on sync v2 is one company file unless a test names another.
        if (is_array($body) && isset($headers['X-Sync-Owner']) && in_array($endpoint, self::RECEIVER_ENDPOINTS, true) && !isset($body['receiver_key'])) {
            $body += $this->file('main', $headers);
        }
        return $this->send('POST', '/api/sync/' . $endpoint . '.php', is_string($body) ? $body : json_encode($body), $headers);
    }

    private function fault(string $fault): array
    {
        return $this->send('POST', '/harness/sync-fault', '{}', ['X-Harness-Fault' => $fault]);
    }

    /** @return array{status: int, headers: array<string, string>, raw: string, json: mixed} */
    private function send(string $method, string $path, ?string $body, array $headers = []): array
    {
        $lines = ['Expect:'];
        if ($body !== null) {
            $lines[] = 'Content-Type: application/json';
        }
        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }

        $ch = curl_init(self::$baseUrl . $path);
        $options = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_HTTPHEADER => $lines,
            CURLOPT_TIMEOUT => 30,
        ];
        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = $body;
        }
        curl_setopt_array($ch, $options);
        $response = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);

        $parsed = [];
        foreach (explode("\r\n", substr($response, 0, $headerSize)) as $line) {
            if (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $parsed[strtolower(trim($name))] = trim($value);
            }
        }
        $raw = substr($response, $headerSize);

        return ['status' => $status, 'headers' => $parsed, 'raw' => $raw, 'json' => json_decode($raw, true)];
    }

    /** The decoded answer, after checking its status and that the body is JSON and nothing else. */
    private function answer(array $response, int $status): array
    {
        $this->assertSame($status, $response['status'], $response['raw']);
        $this->assertStringStartsWith('application/json', $response['headers']['content-type'] ?? '', $response['raw']);
        $this->assertStringStartsWith('{', $response['raw']);
        $this->assertIsArray($response['json'], 'The body is not pure JSON: ' . $response['raw']);
        return $response['json'];
    }

    private function refused(array $response, int $status, string $errorCode): array
    {
        $json = $this->answer($response, $status);
        $this->assertFalse($json['success']);
        $this->assertSame($errorCode, $json['errorCode'] ?? null, $response['raw']);
        $this->assertIsString($json['message']);
        return $json;
    }

    /** A UTC time with Z close to the database's UTC clock, so a time left in the database's own zone fails by hours. */
    private function assertUtcNow(mixed $value): void
    {
        $this->assertIsString($value);
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/D', $value);
        $utcNow = strtotime((string) $this->pdo->query("SELECT DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-%dT%H:%i:%sZ')")->fetchColumn());
        $this->assertEqualsWithDelta($utcNow, strtotime($value), 10);
    }

    private function clearAddressBuckets(): void
    {
        foreach (['sync_push', 'sync_push_daily', 'sync_pair', 'sync_claim', 'sync_redeem', 'sync_snapshot', 'sync_snapshot_new', 'sync_receiver'] as $prefix) {
            $this->deleteBuckets($prefix, '127.0.0.1');
        }
    }

    /** Rate-limit buckets carry the environment in their key, and these tests run requests as both. */
    private function deleteBuckets(string $prefix, string $identifier): void
    {
        $keys = array_map(fn (string $environment) => $environment . ':' . $prefix . '_' . hash('sha256', $identifier), ['sandbox', 'production']);
        $this->pdo->prepare('DELETE FROM rate_limit_counters WHERE bucket_key IN (?, ?)')->execute($keys);
    }
}
