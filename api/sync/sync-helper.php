<?php
/**
 * Shared helpers for the mobile sync endpoints (api/sync/*).
 *
 * Auth model:
 *  - Desktop ("owner") authenticates with X-Sync-Owner, a 32-byte secret kept in the company file, when it
 *    sends one; otherwise with its license key (premium) or device id (free) as desktop 2.0.27 does.
 *    sync_require_owner() returns the owner hash.
 *  - Phone authenticates with a long-lived device token (X-Sync-Device-Token),
 *    issued at pairing, via sync_require_device().
 *
 * The AES key and all plaintext live only on the paired devices; this server
 * only moves opaque ciphertext.
 */

require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../portal/portal-helper.php';

// Each queued receipt carries its photo, so a pull stops here to stay inside PHP's memory and the desktop's 30-second timeout.
const SYNC_PULL_BYTE_BUDGET = 8388608;

// One phone operation, photo included, has to fit well inside a pull and PHP's memory; a smaller post_max_size lowers it further.
const SYNC_PUSH_MAX_BYTES = 10485760;

function sync_require_post(): void
{
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    if ($method === 'OPTIONS') {
        header('Access-Control-Allow-Methods: POST, OPTIONS');
        sync_respond_empty(204);
    }
    if ($method !== 'POST') {
        sync_fail(405, 'METHOD_NOT_ALLOWED', 'Method not allowed. Allowed: POST');
    }
}

function sync_require_database(): void
{
    global $pdo;
    if (!$pdo instanceof PDO) {
        header('Retry-After: 30');
        sync_fail(503, 'SERVICE_UNAVAILABLE', 'The sync server is busy. Please try again shortly.');
    }
}

/** post_max_size in bytes, or 0 when PHP sets no limit. */
function sync_post_max_bytes(): int
{
    return max(0, ini_parse_quantity((string) ini_get('post_max_size')));
}

function sync_push_limit_bytes(): int
{
    $postMax = sync_post_max_bytes();
    return $postMax > 0 ? min($postMax, SYNC_PUSH_MAX_BYTES) : SYNC_PUSH_MAX_BYTES;
}

/** The request body as an array: 413 PAYLOAD_TOO_LARGE when it is over $maxBytes or PHP dropped it for its size, 400 INVALID_JSON when it is not a JSON object. */
function sync_read_json_body(?int $maxBytes = null, bool $allowEmpty = false): array
{
    $declared = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($maxBytes !== null && $declared > $maxBytes) {
        sync_body_too_large($maxBytes);
    }

    $raw = (string) file_get_contents('php://input', false, null, 0, $maxBytes === null ? null : $maxBytes + 1);
    if ($maxBytes !== null && strlen($raw) > $maxBytes) {
        sync_body_too_large($maxBytes);
    }

    // Some PHP setups hand the script an empty body when it is over post_max_size, which must not read as a malformed request.
    $postMax = sync_post_max_bytes();
    if ($raw === '' && $postMax > 0 && $declared > $postMax) {
        sync_body_too_large($postMax);
    }
    if ($raw === '' && $allowEmpty) {
        return [];
    }

    $data = json_decode($raw, true);
    if (!is_array($data)) {
        sync_fail(400, 'INVALID_JSON', 'Invalid JSON body.');
    }
    return $data;
}

function sync_body_too_large(int $limitBytes): never
{
    sync_fail(413, 'PAYLOAD_TOO_LARGE', 'This item is larger than the sync server accepts.', ['limit_bytes' => $limitBytes]);
}

/** A trimmed string field, where an array or object reads as '' rather than the "Array" a cast would give. */
function sync_field(array $data, string $key): string
{
    $value = $data[$key] ?? '';
    return is_scalar($value) ? trim((string) $value) : '';
}

function sync_rate_limited(string $limitName): never
{
    header('Retry-After: ' . rate_limit_window($limitName));
    sync_fail(429, 'RATE_LIMITED', 'Too many requests. Please try again in ' . rate_limit_wait_phrase($limitName) . '.');
}

/** The 32 raw bytes of X-Sync-Owner, or null when the header is missing or is not 32 bytes of base64. */
function sync_owner_secret_from_request(): ?string
{
    $header = trim((string) ($_SERVER['HTTP_X_SYNC_OWNER'] ?? ''));
    if ($header === '') {
        return null;
    }
    $secret = base64_decode($header, true);
    if ($secret === false || strlen($secret) !== 32) {
        error_log('api/sync: ignoring an X-Sync-Owner header that is not 32 bytes of base64');
        return null;
    }
    return $secret;
}

/** The owner hash of a company's sync secret; the environment is part of it because production and sandbox share these tables. */
function sync_owner_v2_hash(string $secret, ?string $environment = null): string
{
    return hash('sha256', 'sync-v2|' . ($environment ?? current_environment()) . '|' . $secret);
}

/** Every owner hash desktop 2.0.27 could have filed this request's rows under: its license key, current or lapsed, and its device id. */
function sync_legacy_identity_hashes(): array
{
    $licenseKey = '';
    if (!empty($_SERVER['HTTP_X_LICENSE_KEY'])) {
        $licenseKey = (string) $_SERVER['HTTP_X_LICENSE_KEY'];
    } elseif (preg_match('/Bearer\s+(.+)/i', (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? ''), $matches)) {
        $licenseKey = $matches[1];
    }

    $hashes = [];
    if ($licenseKey !== '') {
        $hashes[] = hash('sha256', $licenseKey);
    }
    $deviceHash = authenticate_device_request();
    if ($deviceHash !== null) {
        $hashes[] = $deviceHash;
    }
    return array_values(array_unique($hashes));
}

/** The desktop owner hash: the X-Sync-Owner secret's, after this company's rows move over from the license or device identity, or else the license or device identity exactly as before. */
function sync_owner_identity(string $companyUid = ''): ?string
{
    $secret = sync_owner_secret_from_request();
    if ($secret === null) {
        return resolve_owner_identity();
    }

    $owner = sync_owner_v2_hash($secret);
    if ($companyUid !== '' && strlen($companyUid) <= 64) {
        sync_move_legacy_rows($companyUid, sync_legacy_identity_hashes(), $owner);
    }
    return $owner;
}

function sync_require_owner(string $companyUid = ''): string
{
    $owner = sync_owner_identity($companyUid);
    if ($owner === null) {
        sync_fail(401, 'UNAUTHORIZED', 'Missing or invalid sync owner, license key or device id.');
    }
    return $owner;
}

/** Moves one company's phones, pairings, queue and snapshot from the license or device identity to the owner secret's, in one transaction. */
function sync_move_legacy_rows(string $companyUid, array $legacyHashes, string $ownerHash): void
{
    global $pdo;

    $legacyHashes = array_values(array_diff(array_unique($legacyHashes), [$ownerHash]));
    if ($companyUid === '' || $legacyHashes === []) {
        return;
    }
    $in = implode(',', array_fill(0, count($legacyHashes), '?'));
    $scope = array_merge([$companyUid], $legacyHashes);

    // A plain read first, so a company with nothing left to move costs four index lookups and takes no locks.
    $waiting = $pdo->prepare(
        "SELECT EXISTS(SELECT 1 FROM mobile_sync_devices WHERE company_uid = ? AND owner_identity_hash IN ($in))
             OR EXISTS(SELECT 1 FROM mobile_sync_pairings WHERE company_uid = ? AND owner_identity_hash IN ($in))
             OR EXISTS(SELECT 1 FROM mobile_sync_queue WHERE company_uid = ? AND owner_identity_hash IN ($in))
             OR EXISTS(SELECT 1 FROM mobile_sync_snapshots WHERE company_uid = ? AND owner_identity_hash IN ($in))"
    );
    $waiting->execute(array_merge($scope, $scope, $scope, $scope));
    if (!(int) $waiting->fetchColumn()) {
        return;
    }

    $ownTransaction = !$pdo->inTransaction();
    if ($ownTransaction) {
        $pdo->beginTransaction();
    }
    try {
        // Phones move before the queue, because a push files its row under the owner its phone has at that moment.
        foreach (['mobile_sync_devices', 'mobile_sync_pairings', 'mobile_sync_queue'] as $table) {
            $pdo->prepare("UPDATE $table SET owner_identity_hash = ? WHERE company_uid = ? AND owner_identity_hash IN ($in)")
                ->execute(array_merge([$ownerHash], $scope));
        }
        sync_merge_legacy_snapshots($companyUid, $legacyHashes, $ownerHash);

        if ($ownTransaction) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($ownTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/** Leaves the owner one snapshot: its own when it has one, otherwise the newest legacy one with its updated_at kept, so phones do not download it again. */
function sync_merge_legacy_snapshots(string $companyUid, array $legacyHashes, string $ownerHash): void
{
    global $pdo;

    $in = implode(',', array_fill(0, count($legacyHashes), '?'));
    $stmt = $pdo->prepare(
        "SELECT id, owner_identity_hash, updated_at FROM mobile_sync_snapshots
         WHERE company_uid = ? AND owner_identity_hash IN (?, $in)
         ORDER BY owner_identity_hash = ? DESC, updated_at DESC, id DESC
         FOR UPDATE"
    );
    $stmt->execute(array_merge([$companyUid, $ownerHash], $legacyHashes, [$ownerHash]));
    $rows = $stmt->fetchAll();
    if ($rows === []) {
        return;
    }

    $keep = array_shift($rows);
    // A phone holding a dropped copy with the same time would otherwise be told it already has the kept one.
    $bump = in_array($keep['updated_at'], array_column($rows, 'updated_at'), true) ? 1 : 0;

    if ($rows !== []) {
        $ids = array_column($rows, 'id');
        $pdo->prepare('DELETE FROM mobile_sync_snapshots WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')')
            ->execute($ids);
    }
    if ($keep['owner_identity_hash'] !== $ownerHash || $bump === 1) {
        $pdo->prepare('UPDATE mobile_sync_snapshots SET owner_identity_hash = ?, updated_at = updated_at + INTERVAL ? SECOND WHERE id = ?')
            ->execute([$ownerHash, $bump, $keep['id']]);
    }
}

/**
 * Resolve the desktop "owner" identity hash from the request, or null.
 * Premium: sha256 license-key hash. Free: sha256 device-id hash.
 */
function resolve_owner_identity(): ?string
{
    $deviceHash = authenticate_device_request();
    $license = authenticate_license_request();
    if ($license) {
        if ($deviceHash) {
            sync_adopt_device_identity($deviceHash, $license['license_key_hash']);
        }
        return $license['license_key_hash'];
    }
    return $deviceHash ?: null;
}

/**
 * Carry a desktop's paired phones over when it starts sending a license key.
 *
 * A free desktop is known by its device id and a Premium one by its license key,
 * so entering a key changed who the desktop was. Its phones stayed under the old
 * identity, sending receipts to a queue the desktop does not read, and
 * the desktop listed no phones at all. The desktop sends both headers, so the
 * rows filed under its device id are moved to its license here.
 *
 * The snapshot is dropped, not moved. The desktop uploads a new one on every
 * sync, and moving it could collide with one already stored under the license.
 */
function sync_adopt_device_identity(string $deviceHash, string $licenseHash): void
{
    global $pdo;

    if ($deviceHash === $licenseHash) {
        return;
    }

    try {
        $stmt = $pdo->prepare('SELECT DISTINCT company_uid FROM mobile_sync_devices WHERE owner_identity_hash = ?');
        $stmt->execute([$deviceHash]);
        $companies = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if (!$companies) {
            return;
        }

        // The phones go last. They are what the lookup above finds, so a run cut
        // short part way is picked up again by the next request.
        foreach ($companies as $companyUid) {
            $pdo->prepare('UPDATE mobile_sync_queue SET owner_identity_hash = ? WHERE company_uid = ? AND owner_identity_hash = ?')
                ->execute([$licenseHash, $companyUid, $deviceHash]);
            $pdo->prepare('DELETE FROM mobile_sync_snapshots WHERE company_uid = ? AND owner_identity_hash = ?')
                ->execute([$companyUid, $deviceHash]);
        }
        $pdo->prepare('UPDATE mobile_sync_devices SET owner_identity_hash = ? WHERE owner_identity_hash = ?')
            ->execute([$licenseHash, $deviceHash]);
    } catch (PDOException $e) {
        error_log('sync: could not move paired phones to the license identity: ' . $e->getMessage());
    }
}

/**
 * Authenticate a phone by its X-Sync-Device-Token header.
 * Returns ['device_id','company_uid','owner_identity_hash'] and bumps last_seen_at, or null.
 */
function authenticate_sync_device(): ?array
{
    global $pdo;
    $token = $_SERVER['HTTP_X_SYNC_DEVICE_TOKEN'] ?? '';
    if ($token === '') {
        return null;
    }
    $tokenHash = hash('sha256', $token);
    $stmt = $pdo->prepare(
        'SELECT id, company_uid, owner_identity_hash FROM mobile_sync_devices WHERE device_token_hash = ? LIMIT 1'
    );
    $stmt->execute([$tokenHash]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    $pdo->prepare('UPDATE mobile_sync_devices SET last_seen_at = NOW() WHERE id = ?')->execute([$row['id']]);
    return [
        'device_id' => (int) $row['id'],
        'company_uid' => $row['company_uid'],
        'owner_identity_hash' => $row['owner_identity_hash'],
    ];
}

/** The calling phone, or a 401 whose DEVICE_REVOKED code means only that the server does not know its token, since the phone unpairs on that code. */
function sync_require_device(): array
{
    if ((string) ($_SERVER['HTTP_X_SYNC_DEVICE_TOKEN'] ?? '') === '') {
        sync_fail(401, 'UNAUTHORIZED', 'Missing device token.');
    }
    $device = authenticate_sync_device();
    if ($device === null) {
        sync_fail(401, 'DEVICE_REVOKED', 'This phone is no longer connected to the company. Connect it again from Argo Books on your computer.');
    }
    return $device;
}

/** A Unix time as UTC ISO-8601 with Z, the form every sync answer uses. */
function sync_utc(?int $unixTime): ?string
{
    return $unixTime === null ? null : gmdate('Y-m-d\TH:i:s\Z', $unixTime);
}

/** A time a client sent back, such as known_updated_at, as a Unix time; one without a zone counts as UTC. */
function sync_parse_utc(mixed $value): ?int
{
    if (!is_string($value) || trim($value) === '' || strlen($value) > 64) {
        return null;
    }
    try {
        return (new DateTimeImmutable(trim($value), new DateTimeZone('UTC')))->getTimestamp();
    } catch (Exception) {
        return null;
    }
}

/** The database clock as a Unix time; answers use it rather than PHP's, because the stored times come from the database. */
function sync_db_now(): int
{
    global $pdo;
    return (int) $pdo->query('SELECT UNIX_TIMESTAMP()')->fetchColumn();
}

function sync_queue_count(string $companyUid, string $ownerHash, int $afterId = 0): int
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM mobile_sync_queue WHERE company_uid = ? AND owner_identity_hash = ? AND id > ?');
    $stmt->execute([$companyUid, $ownerHash, $afterId]);
    return (int) $stmt->fetchColumn();
}

/** The stored snapshot, with the ciphertext left out when the caller already holds the copy with that updated_at. */
function sync_read_snapshot(string $companyUid, string $ownerHash, ?int $knownUpdatedAt = null): array
{
    global $pdo;

    // updated_at is stored in the database session's zone and UNIX_TIMESTAMP() reads it back in that zone, which gives true UTC wherever the database runs.
    $stmt = $pdo->prepare(
        'SELECT IF(UNIX_TIMESTAMP(updated_at) = ?, NULL, ciphertext) AS ciphertext,
                UNIX_TIMESTAMP(updated_at) AS updated_at, UNIX_TIMESTAMP() AS server_now
         FROM mobile_sync_snapshots WHERE owner_identity_hash = ? AND company_uid = ? LIMIT 1'
    );
    $stmt->execute([$knownUpdatedAt ?? -1, $ownerHash, $companyUid]);
    $row = $stmt->fetch();
    $queueCount = sync_queue_count($companyUid, $ownerHash);

    if (!$row) {
        return ['found' => false, 'unchanged' => false, 'ciphertext' => null, 'updated_at' => null, 'server_now' => sync_db_now(), 'queue_count' => $queueCount];
    }
    return [
        'found' => true,
        'unchanged' => $row['ciphertext'] === null,
        'ciphertext' => $row['ciphertext'],
        'updated_at' => (int) $row['updated_at'],
        'server_now' => (int) $row['server_now'],
        'queue_count' => $queueCount,
    ];
}

/** Stores a desktop's snapshot and returns its updated_at, which is later than the previous upload's even within one second, so a phone never takes a new snapshot for the copy it holds. */
function sync_store_snapshot(string $companyUid, string $ownerHash, string $ciphertext): int
{
    global $pdo;
    $pdo->prepare(
        'INSERT INTO mobile_sync_snapshots (company_uid, owner_identity_hash, ciphertext)
         VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE ciphertext = VALUES(ciphertext),
             updated_at = GREATEST(NOW(), COALESCE(updated_at, NOW()) + INTERVAL 1 SECOND)'
    )->execute([$companyUid, $ownerHash, $ciphertext]);

    $stmt = $pdo->prepare('SELECT UNIX_TIMESTAMP(updated_at) FROM mobile_sync_snapshots WHERE owner_identity_hash = ? AND company_uid = ?');
    $stmt->execute([$ownerHash, $companyUid]);
    return (int) $stmt->fetchColumn();
}

/** Queues one phone operation and returns its id, or null when the phone was unpaired a moment earlier. */
function sync_queue_push(int $deviceId, string $ciphertext): ?int
{
    global $pdo;
    // The company and owner are read from the phone's row as the item is written, so a phone moved to a new owner a moment earlier files under that owner.
    $stmt = $pdo->prepare(
        'INSERT INTO mobile_sync_queue (company_uid, owner_identity_hash, from_device_id, ciphertext)
         SELECT company_uid, owner_identity_hash, id, ? FROM mobile_sync_devices WHERE id = ?'
    );
    $stmt->execute([$ciphertext, $deviceId]);
    return $stmt->rowCount() === 1 ? (int) $pdo->lastInsertId() : null;
}

/**
 * The oldest queued receipts for one company after $afterId, as many as fit in the byte budget and always at least one.
 *
 * @return array<int, array{id: int, ciphertext: string}>
 */
function sync_pull_queue(string $companyUid, string $ownerHash, int $byteBudget = SYNC_PULL_BYTE_BUDGET, int $afterId = 0): array
{
    global $pdo;

    $sizes = $pdo->prepare(
        'SELECT id, LENGTH(ciphertext) AS size FROM mobile_sync_queue
         WHERE company_uid = ? AND owner_identity_hash = ? AND id > ? ORDER BY id ASC LIMIT 200'
    );
    $sizes->execute([$companyUid, $ownerHash, $afterId]);

    $ids = [];
    $total = 0;
    foreach ($sizes->fetchAll() as $row) {
        if ($ids && $total + (int) $row['size'] > $byteBudget) {
            break;
        }
        $ids[] = (int) $row['id'];
        $total += (int) $row['size'];
    }
    if (!$ids) {
        return [];
    }

    $in = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare(
        "SELECT id, ciphertext FROM mobile_sync_queue
         WHERE company_uid = ? AND owner_identity_hash = ? AND id IN ($in) ORDER BY id ASC"
    );
    $stmt->execute(array_merge([$companyUid, $ownerHash], $ids));
    return $stmt->fetchAll();
}

/** Unpairs one phone; what it sent stays queued until the desktop books it, and the snapshot goes only once no phone and no queued item is left. */
function sync_revoke_device(string $companyUid, string $ownerHash, int $deviceId): array
{
    global $pdo;

    $pdo->prepare('DELETE FROM mobile_sync_devices WHERE id = ? AND owner_identity_hash = ? AND company_uid = ?')
        ->execute([$deviceId, $ownerHash, $companyUid]);

    $pdo->prepare(
        'DELETE FROM mobile_sync_snapshots WHERE company_uid = ? AND owner_identity_hash = ?
           AND NOT EXISTS (SELECT 1 FROM mobile_sync_devices WHERE company_uid = ? AND owner_identity_hash = ?)
           AND NOT EXISTS (SELECT 1 FROM mobile_sync_queue WHERE company_uid = ? AND owner_identity_hash = ?)'
    )->execute([$companyUid, $ownerHash, $companyUid, $ownerHash, $companyUid, $ownerHash]);

    $count = $pdo->prepare('SELECT COUNT(*) FROM mobile_sync_devices WHERE company_uid = ? AND owner_identity_hash = ?');
    $count->execute([$companyUid, $ownerHash]);

    return ['remaining_devices' => (int) $count->fetchColumn(), 'queue_count' => sync_queue_count($companyUid, $ownerHash)];
}

/**
 * Generate an 8-char short code from an alphabet that excludes ambiguous
 * characters (no 0 1 I L O U), for the phone to type in manually.
 */
function generate_pairing_short_code(): string
{
    $alphabet = '23456789ABCDEFGHJKMNPQRSTVWXYZ';
    $max = strlen($alphabet) - 1;
    $code = '';
    for ($i = 0; $i < 8; $i++) {
        $code .= $alphabet[random_int(0, $max)];
    }
    return $code;
}

/**
 * Create a single-use, 10-minute pairing token for (owner, company). Opportunistically
 * GCs expired tokens. Also mints a unique short code for the manual-entry pairing flow.
 * Returns ['token' => bin2hex(random_bytes(16)), 'short_code' => string].
 */
function create_pairing_token(string $ownerHash, string $companyUid, string $companyLabel): array
{
    global $pdo;
    $pdo->prepare('DELETE FROM mobile_sync_pairings WHERE expires_at < NOW()')->execute();

    $token = bin2hex(random_bytes(16));
    $insert = $pdo->prepare(
        "INSERT INTO mobile_sync_pairings
            (pairing_token, short_code, owner_identity_hash, company_uid, company_label, status, expires_at)
         VALUES (?, ?, ?, ?, ?, 'pending', DATE_ADD(NOW(), INTERVAL 10 MINUTE))"
    );

    $attempts = 0;
    while (true) {
        $code = generate_pairing_short_code();
        try {
            $insert->execute([$token, $code, $ownerHash, $companyUid, $companyLabel]);
            break;
        } catch (\PDOException $e) {
            $attempts++;
            // MySQL duplicate-entry error code is 23000; retry with a fresh code
            // a few times in case of a short_code collision, then give up.
            if ($e->getCode() !== '23000' || $attempts >= 5) {
                throw $e;
            }
        }
    }

    return ['token' => $token, 'short_code' => $code];
}

/**
 * Validate + consume (single use) a pairing token. Returns the binding or null.
 *
 * Mutually exclusive with the short-code claim path: the UPDATE's
 * `status = 'pending'` guard means a pairing already claimed via
 * claim_pairing_code() (status='claimed') cannot be redeemed here, and
 * rowCount() === 1 is the single source of truth for "this call won the
 * redeem," mirroring claim_pairing_code()'s atomic UPDATE guard. The row is
 * kept as 'redeemed' so the desktop polling it can see the phone has paired.
 */
function consume_pairing_token(string $token): ?array
{
    global $pdo;
    $stmt = $pdo->prepare(
        "SELECT owner_identity_hash, company_uid, company_label
         FROM mobile_sync_pairings WHERE pairing_token = ? AND status = 'pending' AND expires_at > NOW() LIMIT 1"
    );
    $stmt->execute([$token]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    $redeem = $pdo->prepare(
        "UPDATE mobile_sync_pairings SET status = 'redeemed', claimed_at = NOW()
         WHERE pairing_token = ? AND status = 'pending' AND expires_at > NOW()"
    );
    $redeem->execute([$token]);
    if ($redeem->rowCount() !== 1) {
        return null;
    }
    return $row;
}

/** Redeems a QR pairing token and adds the phone in one transaction, so a failure part way leaves the code usable; null when the token is unknown, used or expired. */
function redeem_pairing_token(string $token, string $deviceLabel): ?array
{
    global $pdo;

    $ownTransaction = !$pdo->inTransaction();
    if ($ownTransaction) {
        $pdo->beginTransaction();
    }
    try {
        $binding = consume_pairing_token($token);
        if ($binding === null) {
            if ($ownTransaction) {
                $pdo->rollBack();
            }
            return null;
        }

        $deviceToken = bin2hex(random_bytes(32));
        $pdo->prepare(
            'INSERT INTO mobile_sync_devices (device_token_hash, owner_identity_hash, company_uid, device_label, last_seen_at)
             VALUES (?, ?, ?, ?, NOW())'
        )->execute([hash('sha256', $deviceToken), $binding['owner_identity_hash'], $binding['company_uid'], $deviceLabel]);
        $deviceId = (int) $pdo->lastInsertId();

        if ($ownTransaction) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($ownTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    return [
        'device_id' => $deviceId,
        'device_token' => $deviceToken,
        'company_uid' => $binding['company_uid'],
        'company_label' => $binding['company_label'],
    ];
}

/**
 * Normalize a phone-typed short code: uppercase, then strip anything outside
 * the pairing alphabet (23456789ABCDEFGHJKMNPQRSTVWXYZ) so stray dashes,
 * spaces, or a mistaken lowercase entry still match.
 */
function normalize_pairing_short_code(string $code): string
{
    return preg_replace('/[^23456789ABCDEFGHJKMNPQRSTVWXYZ]/', '', strtoupper($code)) ?? '';
}

/**
 * Claim a pending pairing by its manually-typed short code: the phone uploads
 * its public key and picks up a device token.
 *
 * Atomic against double-claims and TOCTOU races: the UPDATE's
 * `status = 'pending' AND expires_at > NOW()` guard only ever matches one
 * concurrent caller, so rowCount() === 1 is the single source of truth for
 * "this call won the claim."
 *
 * Returns ['company_uid', 'company_label', 'device_token', 'device_id'] on success, or
 * null if the code doesn't resolve to a pending, unexpired row. Unknown,
 * expired, and already-claimed codes all collapse to the same null so
 * callers can surface one generic error without leaking which codes exist.
 */
function claim_pairing_code(string $rawCode, string $phonePublicKey, string $deviceLabel): ?array
{
    global $pdo;
    $code = normalize_pairing_short_code($rawCode);
    if ($code === '') {
        return null;
    }

    $update = $pdo->prepare(
        "UPDATE mobile_sync_pairings
         SET status = 'claimed', phone_public_key = ?, device_label = ?, claimed_at = NOW()
         WHERE short_code = ? AND status = 'pending' AND expires_at > NOW()"
    );
    $update->execute([$phonePublicKey, $deviceLabel, $code]);
    if ($update->rowCount() !== 1) {
        return null;
    }

    $select = $pdo->prepare(
        'SELECT owner_identity_hash, company_uid, company_label FROM mobile_sync_pairings WHERE short_code = ? LIMIT 1'
    );
    $select->execute([$code]);
    $row = $select->fetch();
    if (!$row) {
        // Shouldn't happen: the UPDATE above just matched this exact row.
        return null;
    }

    $deviceToken = bin2hex(random_bytes(32));
    $deviceTokenHash = hash('sha256', $deviceToken);

    // The device row and the pairing's token hash have to land together, or a throw strands a claimed row that is unusable and unclaimable.
    $ownTransaction = !$pdo->inTransaction();
    if ($ownTransaction) {
        $pdo->beginTransaction();
    }
    try {
        $pdo->prepare(
            'INSERT INTO mobile_sync_devices (device_token_hash, owner_identity_hash, company_uid, device_label, last_seen_at)
             VALUES (?, ?, ?, ?, NOW())'
        )->execute([$deviceTokenHash, $row['owner_identity_hash'], $row['company_uid'], $deviceLabel]);
        $deviceId = (int) $pdo->lastInsertId();

        $pdo->prepare('UPDATE mobile_sync_pairings SET device_token_hash = ? WHERE short_code = ?')
            ->execute([$deviceTokenHash, $code]);

        if ($ownTransaction) {
            $pdo->commit();
        }
    } catch (\Throwable $e) {
        if ($ownTransaction) {
            $pdo->rollBack();
        }
        throw $e;
    }

    return [
        'company_uid' => $row['company_uid'],
        'company_label' => $row['company_label'],
        'device_token' => $deviceToken,
        'device_id' => $deviceId,
    ];
}

/**
 * Look up a pairing's status for the desktop that created it (owner-scoped:
 * matches pairing_token AND owner_identity_hash, so one owner can never poll
 * another owner's session). Returns null if no such pairing exists for this
 * owner; a pairing that exists but belongs to someone else collapses to the
 * same null, so callers surface one generic not-found.
 *
 * Always returns ['status' => ...]. Only adds 'phone_public_key' and
 * 'device_label' once status has moved past 'pending' (i.e. 'claimed' or
 * 'delivered'), so a still-pending session never exposes a null/empty key.
 */
function get_pairing_status(string $pairingToken, string $ownerHash): ?array
{
    global $pdo;
    $stmt = $pdo->prepare(
        'SELECT status, phone_public_key, device_label
         FROM mobile_sync_pairings WHERE pairing_token = ? AND owner_identity_hash = ? LIMIT 1'
    );
    $stmt->execute([$pairingToken, $ownerHash]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }

    $result = ['status' => $row['status']];
    if ($row['status'] !== 'pending') {
        $result['phone_public_key'] = $row['phone_public_key'];
        $result['device_label'] = $row['device_label'];
    }
    return $result;
}

/**
 * Desktop delivers the RSA-encrypted sync key to a pairing it created, once
 * the phone has claimed it. Owner-scoped and status-gated in a single atomic
 * UPDATE: matches pairing_token AND owner_identity_hash AND status = 'claimed'
 * AND expires_at > NOW(), so rowCount() === 1 is the only signal callers need.
 * A pairing that's still pending, already delivered, expired, or belongs to a
 * different owner all collapse to the same false, so callers surface one
 * generic error without leaking which case applied.
 */
function deliver_pairing_key(string $pairingToken, string $ownerHash, string $encryptedSyncKey): bool
{
    global $pdo;
    $update = $pdo->prepare(
        "UPDATE mobile_sync_pairings
         SET encrypted_sync_key = ?, status = 'delivered'
         WHERE pairing_token = ? AND owner_identity_hash = ? AND status = 'claimed' AND expires_at > NOW()"
    );
    $update->execute([$encryptedSyncKey, $pairingToken, $ownerHash]);
    return $update->rowCount() === 1;
}

/**
 * Phone polls for the delivered sync key using the device token it received at claim time.
 * Looked up by device_token_hash on the pairing row itself (not mobile_sync_devices), since
 * the pairing, not the device, carries the ciphertext.
 *
 * Returns null if the token doesn't resolve to any unexpired pairing (caller surfaces one
 * generic not-found, whether the token is unknown, expired, or already consumed). Returns
 * ['pending' => true] while the desktop hasn't delivered the key yet. Once delivered,
 * deletes the pairing row with a `status = 'delivered'` guard and returns
 * ['encrypted_sync_key' => ...] only when that guarded delete actually removed the row, so
 * two concurrent polls can't both consume it; the mobile_sync_devices row is untouched and
 * keeps working for snapshot/queue calls.
 */
function fetch_and_consume_pairing_key(string $deviceToken): ?array
{
    global $pdo;
    if ($deviceToken === '') {
        return null;
    }
    $tokenHash = hash('sha256', $deviceToken);
    $stmt = $pdo->prepare(
        'SELECT id, status, encrypted_sync_key FROM mobile_sync_pairings
         WHERE device_token_hash = ? AND expires_at > NOW() LIMIT 1'
    );
    $stmt->execute([$tokenHash]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }

    if ($row['status'] !== 'delivered') {
        return ['pending' => true];
    }

    // Guarded delete: only the caller whose DELETE actually removes the row
    // gets to return the ciphertext, so two concurrent polls can't both consume it.
    $delete = $pdo->prepare("DELETE FROM mobile_sync_pairings WHERE id = ? AND status = 'delivered'");
    $delete->execute([$row['id']]);
    if ($delete->rowCount() !== 1) {
        return null;
    }
    return ['encrypted_sync_key' => $row['encrypted_sync_key']];
}
