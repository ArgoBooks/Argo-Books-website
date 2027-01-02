<?php
// Copies and changes files sent through Argo: uploaded in chunks, kept locked for 14 days, then deleted by cron/accountant_daily.php.

require_once __DIR__ . '/accountant_functions.php';
require_once __DIR__ . '/franchise_functions.php';

/**
 * Opens an upload. The caller has already checked who is sending.
 * @param array $meta kind, company_hash, company_name, owner_name, copy_id, dividing_date, size_bytes, sha256, note, accountant_email, client_email, client_subscription_id, affiliate_id
 * @return array{transfer: array, upload_token: string}|array{error: string}
 */
function accountant_transfer_start(array $meta): array
{
    global $pdo;
    $size = (int) ($meta['size_bytes'] ?? 0);
    $sha = strtolower((string) ($meta['sha256'] ?? ''));
    $kinds = franchise_enabled() ? array_merge(['copy', 'changes'], FRANCHISE_KINDS) : ['copy', 'changes'];
    if (!in_array($meta['kind'] ?? '', $kinds, true)) {
        return ['error' => 'The kind must be copy or changes.'];
    }
    if ($size <= 0 || $size > ACCOUNTANT_TRANSFER_MAX_BYTES) {
        return ['error' => 'Files sent through Argo can be up to 500 MB.'];
    }
    if (franchise_kind($meta['kind']) && $size > FRANCHISE_TRANSFER_MAX_BYTES) {
        return ['error' => 'Franchise files sent through Argo can be up to 5 MB.'];
    }
    if (!preg_match('/^[a-f0-9]{64}$/', $sha)) {
        return ['error' => 'The file\'s SHA-256 is missing.'];
    }
    if (!accountant_company_hash_valid((string) ($meta['company_hash'] ?? ''))) {
        return ['error' => 'The company is missing.'];
    }
    $dir = accountant_transfer_dir();
    if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
        error_log('accountant_transfer_start: cannot create ' . $dir);
        return ['error' => 'Sending through Argo is not available right now. Save the file instead.'];
    }

    $publicId = bin2hex(random_bytes(16));
    $storedName = bin2hex(random_bytes(32));
    $uploadToken = bin2hex(random_bytes(24));
    $dividing = (string) ($meta['dividing_date'] ?? '');
    $dividing = preg_match('/^\d{4}-\d{2}-\d{2}$/', substr($dividing, 0, 10)) ? substr($dividing, 0, 10) : null;
    $fileName = accountant_transfer_file_name((string) ($meta['company_name'] ?? ''), $meta['kind'], date('Y-m-d'));

    $unavailable = ['error' => 'Sending franchise files through Argo is not available yet. Save the file instead.'];
    try {
        $pdo->prepare('INSERT INTO accountant_transfers (public_id, kind, affiliate_id, accountant_email, company_hash, company_name, owner_name,
                client_email, client_subscription_id, copy_id, dividing_date, file_name, stored_name, size_bytes, sha256, upload_token_hash, note, expires_at, environment)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW() + INTERVAL 1 DAY, ?)')
            ->execute([
                $publicId, $meta['kind'], $meta['affiliate_id'] ?? null, $meta['accountant_email'] ?? null, $meta['company_hash'],
                ($meta['company_name'] ?? '') ?: null, ($meta['owner_name'] ?? '') ?: null, ($meta['client_email'] ?? '') ?: null,
                ($meta['client_subscription_id'] ?? '') ?: null, ($meta['copy_id'] ?? '') ?: null, $dividing, $fileName, $storedName,
                $size, $sha, hash('sha256', $uploadToken), ($meta['note'] ?? '') ?: null, current_environment(),
            ]);
    } catch (PDOException $e) {
        if (!franchise_kind($meta['kind'])) {
            throw $e;
        }
        error_log('accountant_transfer_start: the ' . $meta['kind'] . ' kind was refused, so the franchise ALTER has not been run: ' . $e->getMessage());
        return $unavailable;
    }
    $transfer = accountant_transfer_by_public_id($publicId);
    // A database without the franchise kinds in its column stores a blank kind, which no one could list or download.
    if ($transfer === null || $transfer['kind'] !== $meta['kind']) {
        $pdo->prepare('DELETE FROM accountant_transfers WHERE public_id = ?')->execute([$publicId]);
        error_log('accountant_transfer_start: the ' . $meta['kind'] . ' kind did not stick, so the franchise ALTER has not been run.');
        return $unavailable;
    }
    return ['transfer' => $transfer, 'upload_token' => $uploadToken];
}

/** The upload a chunk or finish belongs to, when the token matches and it is still open. */
function accountant_transfer_for_upload(string $publicId, string $uploadToken): ?array
{
    $transfer = accountant_transfer_by_public_id($publicId);
    if ($transfer === null || $transfer['state'] !== 'uploading' || !hash_equals((string) $transfer['upload_token_hash'], hash('sha256', $uploadToken))) {
        return null;
    }
    return strtotime((string) $transfer['expires_at']) > time() ? $transfer : null;
}

/**
 * Appends one chunk at $offset, which must be where the last one ended so a retried chunk cannot leave a gap.
 * @return array{received_bytes: int}|array{error: string, received_bytes?: int}
 */
function accountant_transfer_append(array $transfer, int $offset, $input): array
{
    global $pdo;
    $received = (int) $transfer['received_bytes'];
    if ($offset !== $received) {
        return ['error' => 'The chunk does not start where the last one ended.', 'received_bytes' => $received];
    }
    $path = accountant_transfer_path($transfer['stored_name']) . '.part';
    $out = fopen($path, $received === 0 ? 'wb' : 'r+b');
    if ($out === false) {
        error_log('accountant_transfer_append: cannot open ' . $path);
        return ['error' => 'The upload could not be saved.'];
    }
    fseek($out, $received);
    $limit = min(ACCOUNTANT_TRANSFER_CHUNK_BYTES, (int) $transfer['size_bytes'] - $received);
    $written = 0;
    $tooLarge = false;
    while (!feof($input)) {
        $data = fread($input, 65536);
        if ($data === false || $data === '') {
            break;
        }
        if ($written + strlen($data) > $limit) {
            $tooLarge = true;
            break;
        }
        fwrite($out, $data);
        $written += strlen($data);
    }
    ftruncate($out, $tooLarge ? $received : $received + $written);
    fclose($out);
    if ($tooLarge) {
        return ['error' => 'The chunk is larger than allowed.', 'received_bytes' => $received];
    }
    $pdo->prepare('UPDATE accountant_transfers SET received_bytes = ? WHERE id = ? AND received_bytes = ?')
        ->execute([$received + $written, $transfer['id'], $received]);
    return ['received_bytes' => $received + $written];
}

/**
 * Checks the whole file against its size and hash, then opens the download for 14 days.
 * @return array{transfer: array}|array{error: string}
 */
function accountant_transfer_finish(array $transfer): array
{
    global $pdo;
    $part = accountant_transfer_path($transfer['stored_name']) . '.part';
    if ((int) $transfer['received_bytes'] !== (int) $transfer['size_bytes'] || !is_file($part) || filesize($part) !== (int) $transfer['size_bytes']) {
        return ['error' => 'The upload is not complete yet.'];
    }
    if (!hash_equals((string) $transfer['sha256'], (string) hash_file('sha256', $part))) {
        @unlink($part);
        $pdo->prepare("UPDATE accountant_transfers SET state = 'deleted', deleted_at = NOW() WHERE id = ?")->execute([$transfer['id']]);
        return ['error' => 'The file did not arrive whole. Please send it again.'];
    }
    if (franchise_kind((string) $transfer['kind']) && !franchise_file_looks_right($part, (string) $transfer['kind'])) {
        @unlink($part);
        $pdo->prepare("UPDATE accountant_transfers SET state = 'deleted', deleted_at = NOW() WHERE id = ?")->execute([$transfer['id']]);
        return ['error' => 'This is not a franchise file from Argo Books.'];
    }
    rename($part, accountant_transfer_path($transfer['stored_name']));
    $token = bin2hex(random_bytes(24));
    $pdo->prepare("UPDATE accountant_transfers SET state = 'ready', download_token = ?, completed_at = NOW(),
            expires_at = NOW() + INTERVAL " . ACCOUNTANT_TRANSFER_DAYS . " DAY WHERE id = ? AND state = 'uploading'")
        ->execute([$token, $transfer['id']]);
    return ['transfer' => accountant_transfer_by_public_id($transfer['public_id'])];
}

/** Takes a file down before it runs out, for the sender taking the books back or replacing a copy. */
function accountant_transfer_delete(array $transfer): void
{
    global $pdo;
    foreach ([accountant_transfer_path($transfer['stored_name']), accountant_transfer_path($transfer['stored_name']) . '.part'] as $path) {
        if (is_file($path)) {
            @unlink($path);
        }
    }
    $pdo->prepare("UPDATE accountant_transfers SET state = 'deleted', deleted_at = NOW(), download_token = NULL WHERE id = ?")->execute([$transfer['id']]);
}

/**
 * Deletes every file past its date and every upload left unfinished, in every environment, since an expired sandbox file is as real on disk as a production one.
 * @return array{deleted: int, abandoned: int, bytes: int, orphans: int}
 */
function accountant_transfer_cleanup(bool $dryRun = false): array
{
    global $pdo;
    $stats = ['deleted' => 0, 'abandoned' => 0, 'bytes' => 0, 'orphans' => 0];
    $stmt = $pdo->query("SELECT id, stored_name, state, size_bytes, received_bytes FROM accountant_transfers WHERE state <> 'deleted' AND expires_at <= NOW()");
    foreach ($stmt->fetchAll() as $row) {
        $stats[$row['state'] === 'uploading' ? 'abandoned' : 'deleted']++;
        $stats['bytes'] += (int) ($row['state'] === 'uploading' ? $row['received_bytes'] : $row['size_bytes']);
        if (!$dryRun) {
            accountant_transfer_delete($row);
        }
    }

    // A file with no live row is left from an interrupted request; anything older than a day goes.
    $dir = accountant_transfer_dir();
    if (is_dir($dir)) {
        $live = $pdo->query("SELECT stored_name FROM accountant_transfers WHERE state <> 'deleted'")->fetchAll(PDO::FETCH_COLUMN);
        $live = array_flip($live);
        foreach (glob($dir . '/*.{bin,part}', GLOB_BRACE) ?: [] as $path) {
            $name = preg_replace('/\.(bin|bin\.part)$/', '', basename($path));
            if (!isset($live[$name]) && filemtime($path) < time() - 86400) {
                $stats['orphans']++;
                if (!$dryRun) {
                    @unlink($path);
                }
            }
        }
    }
    return $stats;
}

/**
 * What the accountant's client list needs from the server: one entry per client company with its link, plan and latest copy and changes.
 * Field names follow the app's ClientServerStatus.
 */
function accountant_client_statuses(array $affiliate): array
{
    global $pdo;
    $env = current_environment();
    $byHash = [];

    foreach (accountant_clients($affiliate) as $client) {
        if ($client['company_hash'] === null) {
            continue;
        }
        $validUntil = $client['on_premium'] ? date('Y-m-d', strtotime($client['end_date'] . ' +' . ACCOUNTANT_PLAN_PASS_GRACE_DAYS . ' days')) : null;
        $byHash[$client['company_hash']] = [
            'company_hash' => $client['company_hash'],
            'company_name' => $client['company_name'],
            'owner_name' => $client['owner_name'],
            'linked_via' => $client['linked_via'],
            'linked_at' => accountant_iso($client['linked_at']),
            'invited_at' => null,
            'copy_sent_at' => null, 'copy_id' => null, 'copy_dividing_date' => null, 'copy_download_url' => null,
            'changes_sent_at' => null, 'changes_accepted_at' => null, 'accepted_by' => null,
            'plan' => $client['on_premium'] ? premium_plan_tier($client['plan_tier']) : null,
            'plan_valid_until' => $validUntil,
        ];
    }

    $invites = $pdo->prepare('SELECT company_hash, company_name, owner_name, sent_at FROM accountant_invites WHERE affiliate_id = ? AND environment = ? ORDER BY sent_at ASC');
    $invites->execute([$affiliate['id'], $env]);
    foreach ($invites->fetchAll() as $invite) {
        $byHash[$invite['company_hash']] ??= accountant_blank_status($invite['company_hash'], $invite['company_name'], $invite['owner_name']);
        $byHash[$invite['company_hash']]['invited_at'] = accountant_iso($invite['sent_at']);
    }

    $transfers = $pdo->prepare("SELECT * FROM accountant_transfers WHERE affiliate_id = ? AND environment = ? AND completed_at IS NOT NULL ORDER BY completed_at ASC");
    $transfers->execute([$affiliate['id'], $env]);
    foreach ($transfers->fetchAll() as $t) {
        $row = &$byHash[$t['company_hash']];
        $row ??= accountant_blank_status($t['company_hash'], $t['company_name'], $t['owner_name']);
        if ($t['kind'] === 'copy') {
            $row['copy_sent_at'] = accountant_iso($t['completed_at']);
            $row['copy_id'] = $t['copy_id'];
            $row['copy_dividing_date'] = $t['dividing_date'];
            $row['copy_download_url'] = accountant_transfer_public($t)['download_url'];
            $row['copy_transfer_id'] = $t['public_id'];
        } else {
            $row['changes_sent_at'] = accountant_iso($t['completed_at']);
            $row['changes_accepted_at'] = accountant_iso($t['accepted_at']);
            $row['accepted_by'] = $t['accepted_by'];
        }
        unset($row);
    }
    return array_values($byHash);
}

function accountant_blank_status(string $hash, ?string $name, ?string $owner): array
{
    return [
        'company_hash' => $hash, 'company_name' => $name, 'owner_name' => $owner, 'linked_via' => null, 'linked_at' => null, 'invited_at' => null,
        'copy_sent_at' => null, 'copy_id' => null, 'copy_dividing_date' => null, 'copy_download_url' => null,
        'changes_sent_at' => null, 'changes_accepted_at' => null, 'accepted_by' => null, 'plan' => null, 'plan_valid_until' => null,
    ];
}

/** A database time as ISO 8601 in UTC, which is how the app reads dates. */
function accountant_iso(?string $datetime): ?string
{
    return $datetime === null || $datetime === '' ? null : gmdate('Y-m-d\TH:i:s\Z', strtotime($datetime));
}
