<?php
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/../../smtp_mailer.php';

const SALLA_PAIRING_ALPHABET = '23456789ABCDEFGHJKMNPQRSTVWXYZ';
const SALLA_PAIRING_CODE_LENGTH = 6;
// The code reaches the merchant by email, so it lasts long enough to be read later in the day.
const SALLA_PAIRING_CODE_HOURS = 72;
const SALLA_PAIRING_CREATE_TRIES = 5;
const SALLA_CONNECTION_END_REASONS = ['replaced', 'disconnected', 'uninstalled'];
// Salla issues its ZATCA invoice when an order is completed, so an order is a sale for the books from then on.
const SALLA_SOLD_STATUSES = ['completed', 'delivered', 'restoring', 'restored'];

/**
 * The store's row by Salla's merchant id, or null when it never installed the app.
 */
function salla_store_by_merchant(PDO $pdo, int $merchantId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM salla_stores WHERE merchant_id = ? AND environment = ?');
    $stmt->execute([$merchantId, current_environment()]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

/**
 * Record an install or update from app.store.authorize with its tokens, and return the store's id.
 */
function salla_store_authorize(PDO $pdo, int $merchantId, array $tokens): int
{
    $env = current_environment();
    // MySQL applies these in order, so uninstalled_at is cleared last and a reinstall starts its import afresh.
    $pdo->prepare(
        'INSERT INTO salla_stores (environment, merchant_id, import_from, installed_at, created_at)
         VALUES (?, ?, DATE_FORMAT(UTC_TIMESTAMP(), \'%Y-%m-01\'), UTC_TIMESTAMP(), UTC_TIMESTAMP())
         ON DUPLICATE KEY UPDATE
             installed_at = IF(uninstalled_at IS NULL, installed_at, UTC_TIMESTAMP()),
             import_from = IF(uninstalled_at IS NULL, import_from, DATE_FORMAT(UTC_TIMESTAMP(), \'%Y-%m-01\')),
             backfill_done = IF(uninstalled_at IS NULL, backfill_done, 0),
             backfill_page = IF(uninstalled_at IS NULL, backfill_page, 0),
             backfill_started_at = IF(uninstalled_at IS NULL, backfill_started_at, NULL),
             uninstalled_at = NULL'
    )->execute([$env, $merchantId]);
    $store = salla_store_by_merchant($pdo, $merchantId);
    if ($store === null) {
        throw new RuntimeException('The Salla store ' . $merchantId . ' was not saved.');
    }
    salla_store_tokens($pdo, (int) $store['id'], $tokens);
    return (int) $store['id'];
}

/**
 * Read the store's name, address and the owner's email from Salla into its row.
 */
function salla_store_read_facts(PDO $pdo, int $storeId): void
{
    $info = salla_get($pdo, $storeId, '/store/info')['data'] ?? [];
    $name = is_string($info['name'] ?? null) ? mb_substr($info['name'], 0, 255) : null;
    $domain = is_string($info['domain'] ?? null) ? mb_substr(preg_replace('#^https?://#', '', $info['domain']), 0, 255) : null;
    $email = is_string($info['email'] ?? null) && filter_var($info['email'], FILTER_VALIDATE_EMAIL) ? $info['email'] : null;
    $pdo->prepare('UPDATE salla_stores SET store_name = COALESCE(?, store_name), store_domain = COALESCE(?, store_domain), email = COALESCE(?, email) WHERE id = ? AND environment = ?')
        ->execute([$name, $domain, $email, $storeId, current_environment()]);
}

/**
 * Mark the store as having removed the app, forget its tokens and end its desktop connection.
 */
function salla_store_uninstall(PDO $pdo, int $storeId): void
{
    $pdo->prepare('UPDATE salla_stores SET uninstalled_at = UTC_TIMESTAMP(), access_token_enc = NULL, refresh_token_enc = NULL WHERE id = ? AND environment = ?')
        ->execute([$storeId, current_environment()]);
    salla_connection_end($pdo, $storeId, 'uninstalled');
}

/**
 * A code as the merchant typed it, upper-cased and without anything outside the code alphabet.
 */
function salla_pairing_normalize(string $raw): string
{
    return (string) preg_replace('/[^' . SALLA_PAIRING_ALPHABET . ']/', '', strtoupper($raw));
}

/**
 * A new pairing code for the store; the store's codes not yet claimed stop working.
 *
 * @return array{code: string, display: string}
 */
function salla_pairing_code_create(PDO $pdo, int $storeId): array
{
    $env = current_environment();
    $pdo->prepare('DELETE FROM salla_pairing_codes WHERE store_id = ? AND environment = ? AND claimed_at IS NULL')->execute([$storeId, $env]);
    $insert = $pdo->prepare(
        'INSERT INTO salla_pairing_codes (environment, store_id, code, expires_at, created_at)
         VALUES (?, ?, ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL ' . SALLA_PAIRING_CODE_HOURS . ' HOUR), UTC_TIMESTAMP())'
    );
    for ($try = 1; ; $try++) {
        $code = '';
        for ($i = 0; $i < SALLA_PAIRING_CODE_LENGTH; $i++) {
            $code .= SALLA_PAIRING_ALPHABET[random_int(0, strlen(SALLA_PAIRING_ALPHABET) - 1)];
        }
        try {
            $insert->execute([$env, $storeId, $code]);
            break;
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) !== 1062 || $try >= SALLA_PAIRING_CREATE_TRIES) {
                throw $e;
            }
        }
    }
    return ['code' => $code, 'display' => substr($code, 0, 3) . '-' . substr($code, 3)];
}

/**
 * Make a new code and email it to the store's owner; returns whether the email went.
 */
function salla_pairing_code_send(PDO $pdo, int $storeId): bool
{
    $store = salla_store($pdo, $storeId);
    if ($store === null || $store['email'] === null) {
        error_log('salla pairing: store ' . $storeId . ' has no email to send its code to');
        return false;
    }
    $code = salla_pairing_code_create($pdo, $storeId);
    $name = htmlspecialchars((string) ($store['store_name'] ?? 'your store'), ENT_QUOTES, 'UTF-8');
    $display = htmlspecialchars($code['display'], ENT_QUOTES, 'UTF-8');
    $html = '<p>Thanks for installing Argo Books on ' . $name . '.</p>'
        . '<p>To bring your Salla orders into your books, open Argo Books on your computer, go to <strong>Settings</strong>, then <strong>Integrations</strong>, then <strong>Salla</strong>, and type this code:</p>'
        . '<p style="font-size:24px;font-weight:bold;letter-spacing:3px">' . $display . '</p>'
        . '<p>The code works for ' . SALLA_PAIRING_CODE_HOURS . ' hours. For a new one, open the Argo Books app in your Salla dashboard and save its settings.</p>';
    $sent = argo_send_html_email((string) $store['email'], 'Your Argo Books code for Salla', $html, [
        'textBody' => 'Your Argo Books code for Salla is ' . $code['display'] . '. Type it in Argo Books under Settings, Integrations, Salla. It works for ' . SALLA_PAIRING_CODE_HOURS . ' hours.',
    ]);
    if (!$sent['success']) {
        error_log('salla pairing: the code email to store ' . $storeId . ' failed: ' . ($sent['error'] ?? ''));
    }
    return $sent['success'];
}

/**
 * Pair the desktop holding a code with the code's store, ending the store's earlier connection; null for a code that is unknown, expired, used or of a store that removed the app.
 *
 * @param array{owner_identity_hash: string, company_uid: string, company_label: string, device_id: string, app_version: ?string} $desktop
 * @return ?array{connection_id: int, token: string, store: array}
 */
function salla_pairing_claim(PDO $pdo, string $rawCode, array $desktop): ?array
{
    $code = salla_pairing_normalize($rawCode);
    if (strlen($code) !== SALLA_PAIRING_CODE_LENGTH) {
        return null;
    }
    $ownerHash = (string) ($desktop['owner_identity_hash'] ?? '');
    $companyUid = trim((string) ($desktop['company_uid'] ?? ''));
    $deviceId = (string) ($desktop['device_id'] ?? '');
    if (preg_match('/^[0-9a-f]{64}$/D', $ownerHash) !== 1 || $companyUid === '' || strlen($companyUid) > 64 || $deviceId === '' || strlen($deviceId) > 255) {
        throw new InvalidArgumentException('A pairing needs the desktop\'s identity hash, company uid and device id.');
    }
    $appVersion = $desktop['app_version'] ?? null;
    $appVersion = is_string($appVersion) && $appVersion !== '' ? substr($appVersion, 0, 20) : null;
    $env = current_environment();

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'SELECT id, store_id, claimed_at IS NULL AND expires_at > UTC_TIMESTAMP() AS usable FROM salla_pairing_codes WHERE code = ? AND environment = ? FOR UPDATE'
        );
        $stmt->execute([$code, $env]);
        $row = $stmt->fetch();
        $store = false;
        if ($row !== false && (int) $row['usable'] === 1) {
            $stmt = $pdo->prepare('SELECT * FROM salla_stores WHERE id = ? AND environment = ? FOR UPDATE');
            $stmt->execute([(int) $row['store_id'], $env]);
            $store = $stmt->fetch();
        }
        if ($store === false || $store['uninstalled_at'] !== null) {
            $pdo->commit();
            return null;
        }
        $storeId = (int) $store['id'];
        salla_connection_end($pdo, $storeId, 'replaced');

        $token = 'slc_' . bin2hex(random_bytes(24));
        $pdo->prepare(
            'INSERT INTO salla_connections (environment, store_id, token_hash, owner_identity_hash, company_uid, company_label, device_id, app_version, last_seen_at, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())'
        )->execute([
            $env, $storeId, hash('sha256', $token), $ownerHash, $companyUid,
            mb_substr(trim((string) ($desktop['company_label'] ?? '')), 0, 255), $deviceId, $appVersion,
        ]);
        $connectionId = (int) $pdo->lastInsertId();
        $pdo->prepare('UPDATE salla_pairing_codes SET claimed_at = UTC_TIMESTAMP(), connection_id = ? WHERE id = ? AND environment = ?')
            ->execute([$connectionId, (int) $row['id'], $env]);
        $pdo->commit();
        return ['connection_id' => $connectionId, 'token' => $token, 'store' => $store];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * End the store's live desktop connection, or only $connectionId when given, and return how many ended.
 */
function salla_connection_end(PDO $pdo, int $storeId, string $reason, ?int $connectionId = null): int
{
    if (!in_array($reason, SALLA_CONNECTION_END_REASONS, true)) {
        throw new InvalidArgumentException('Unknown reason for ending a Salla connection: ' . $reason);
    }
    $sql = 'UPDATE salla_connections SET ended_at = UTC_TIMESTAMP(), ended_reason = ? WHERE store_id = ? AND environment = ? AND ended_at IS NULL';
    $params = [$reason, $storeId, current_environment()];
    if ($connectionId !== null) {
        $sql .= ' AND id = ?';
        $params[] = $connectionId;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->rowCount();
}

/**
 * Add or update an order in the store's index from an order Salla sent or listed; an order already imported keeps its claim.
 */
function salla_order_index(PDO $pdo, int $storeId, array $order): void
{
    $id = $order['id'] ?? null;
    if (!is_scalar($id) || (string) $id === '') {
        return;
    }
    $status = $order['status']['slug'] ?? (is_string($order['status'] ?? null) ? $order['status'] : '');
    $when = salla_local_time($order['date'] ?? null) ?? gmdate('Y-m-d\TH:i:s');
    $pdo->prepare(
        'INSERT INTO salla_orders (environment, store_id, order_id, reference_id, order_date, status_slug, counts, total, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())
         ON DUPLICATE KEY UPDATE reference_id = VALUES(reference_id), order_date = VALUES(order_date), status_slug = VALUES(status_slug),
             counts = VALUES(counts), total = VALUES(total), updated_at = UTC_TIMESTAMP()'
    )->execute([
        current_environment(), $storeId, substr((string) $id, 0, 32), substr((string) ($order['reference_id'] ?? $id), 0, 40),
        str_replace('T', ' ', $when), substr((string) $status, 0, 40), in_array($status, SALLA_SOLD_STATUSES, true) ? 1 : 0,
        salla_minor($order['amounts']['total'] ?? $order['total'] ?? 0),
    ]);
}

/**
 * Record a refund Salla announced with order.refunded, once; the key is the order and the refunded total so a repeat of the event adds nothing.
 */
function salla_refund_index(PDO $pdo, int $storeId, array $order): void
{
    $id = $order['id'] ?? null;
    $refunded = salla_minor($order['payment_actions']['refund_action']['refund_amount'] ?? $order['refund_amount'] ?? $order['amounts']['total'] ?? 0);
    if (!is_scalar($id) || (string) $id === '' || $refunded <= 0) {
        return;
    }
    $env = current_environment();
    // Salla gives the total refunded so far, so this refund is what the earlier ones don't cover.
    $stmt = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM salla_refunds WHERE store_id = ? AND order_id = ? AND environment = ?');
    $stmt->execute([$storeId, (string) $id, $env]);
    $amount = $refunded - (int) $stmt->fetchColumn();
    if ($amount <= 0) {
        return;
    }
    $pdo->prepare(
        'INSERT IGNORE INTO salla_refunds (environment, store_id, refund_key, order_id, reference_id, amount, refunded_at, created_at)
         VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())'
    )->execute([$env, $storeId, substr((string) $id, 0, 32) . ':' . $refunded, substr((string) $id, 0, 32), substr((string) ($order['reference_id'] ?? $id), 0, 40), $amount]);
}
