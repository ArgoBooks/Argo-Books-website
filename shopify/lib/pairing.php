<?php
require_once __DIR__ . '/shops.php';
require_once __DIR__ . '/billing.php';

const SHOPIFY_PAIRING_ALPHABET = '23456789ABCDEFGHJKMNPQRSTVWXYZ';
const SHOPIFY_PAIRING_CODE_LENGTH = 6;
const SHOPIFY_PAIRING_CODE_MINUTES = 15;
const SHOPIFY_PAIRING_CREATE_TRIES = 5;
const SHOPIFY_CONNECTION_END_REASONS = ['replaced', 'disconnected', 'uninstalled'];

/**
 * A code as the merchant typed it, upper-cased and without anything outside the code alphabet, such as "k7q-4px" to "K7Q4PX".
 */
function shopify_pairing_normalize(string $raw): string
{
    return (string) preg_replace('/[^' . SHOPIFY_PAIRING_ALPHABET . ']/', '', strtoupper($raw));
}

/**
 * A code as the merchant sees it, such as "K7Q-4PX".
 */
function shopify_pairing_display(string $code): string
{
    return substr($code, 0, 3) . '-' . substr($code, 3);
}

/**
 * A new pairing code for the shop, good for 15 minutes; the shop's codes not yet claimed stop working.
 *
 * @return array{code: string, display: string, expires_at: string} expires_at in ISO 8601 UTC
 */
function shopify_pairing_code_create(PDO $pdo, int $shopId): array
{
    $env = current_environment();
    $pdo->prepare('DELETE FROM shopify_pairing_codes WHERE shop_id = ? AND environment = ? AND claimed_at IS NULL')
        ->execute([$shopId, $env]);

    $insert = $pdo->prepare(
        'INSERT INTO shopify_pairing_codes (environment, shop_id, code, expires_at, created_at)
         VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL ' . SHOPIFY_PAIRING_CODE_MINUTES . ' MINUTE), NOW())'
    );
    for ($try = 1; ; $try++) {
        $code = '';
        for ($i = 0; $i < SHOPIFY_PAIRING_CODE_LENGTH; $i++) {
            $code .= SHOPIFY_PAIRING_ALPHABET[random_int(0, strlen(SHOPIFY_PAIRING_ALPHABET) - 1)];
        }
        try {
            $insert->execute([$env, $shopId, $code]);
            break;
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) !== 1062 || $try >= SHOPIFY_PAIRING_CREATE_TRIES) {
                throw $e;
            }
        }
    }

    $stmt = $pdo->prepare('SELECT UNIX_TIMESTAMP(expires_at) FROM shopify_pairing_codes WHERE code = ? AND environment = ?');
    $stmt->execute([$code, $env]);

    return [
        'code' => $code,
        'display' => shopify_pairing_display($code),
        'expires_at' => gmdate('Y-m-d\TH:i:s\Z', (int) $stmt->fetchColumn()),
    ];
}

/**
 * Whether a desktop is paired with the shop, the company it holds, and whether the shop's latest unclaimed code has run out.
 *
 * @return array{paired: bool, company_label: ?string, code_expired: bool}
 */
function shopify_pairing_status(PDO $pdo, int $shopId): array
{
    $env = current_environment();
    $stmt = $pdo->prepare(
        'SELECT company_label FROM shopify_connections WHERE shop_id = ? AND environment = ? AND ended_at IS NULL ORDER BY id DESC LIMIT 1'
    );
    $stmt->execute([$shopId, $env]);
    $label = $stmt->fetchColumn();
    if ($label !== false) {
        return ['paired' => true, 'company_label' => (string) $label, 'code_expired' => false];
    }

    $stmt = $pdo->prepare(
        'SELECT expires_at <= NOW() FROM shopify_pairing_codes WHERE shop_id = ? AND environment = ? AND claimed_at IS NULL ORDER BY id DESC LIMIT 1'
    );
    $stmt->execute([$shopId, $env]);
    $expired = $stmt->fetchColumn();

    return ['paired' => false, 'company_label' => null, 'code_expired' => $expired !== false && (int) $expired === 1];
}

/**
 * Pair the desktop holding a code with the code's shop, ending the shop's earlier connection; null for a code that is unknown, expired, used or of an uninstalled shop.
 *
 * @param array{owner_identity_hash: string, company_uid: string, company_label: string, device_id: string, app_version: ?string} $desktop device_id is the raw X-Device-Id
 * @return ?array{connection_id: int, token: string, shop: array}
 */
function shopify_pairing_claim(PDO $pdo, string $rawCode, array $desktop): ?array
{
    $code = shopify_pairing_normalize($rawCode);
    if (strlen($code) !== SHOPIFY_PAIRING_CODE_LENGTH) {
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

    $ownTransaction = !$pdo->inTransaction();
    if ($ownTransaction) {
        $pdo->beginTransaction();
    }
    try {
        $stmt = $pdo->prepare(
            'SELECT id, shop_id, claimed_at IS NULL AND expires_at > NOW() AS usable FROM shopify_pairing_codes WHERE code = ? AND environment = ? FOR UPDATE'
        );
        $stmt->execute([$code, $env]);
        $row = $stmt->fetch();

        $shop = false;
        if ($row !== false && (int) $row['usable'] === 1) {
            $stmt = $pdo->prepare('SELECT * FROM shopify_shops WHERE id = ? AND environment = ? FOR UPDATE');
            $stmt->execute([(int) $row['shop_id'], $env]);
            $shop = $stmt->fetch();
        }
        if ($shop === false || $shop['uninstalled_at'] !== null) {
            if ($ownTransaction) {
                $pdo->commit();
            }
            return null;
        }
        $shopId = (int) $shop['id'];

        shopify_connection_end($pdo, $shopId, 'replaced');

        $token = 'sc_' . bin2hex(random_bytes(24));
        $pdo->prepare(
            'INSERT INTO shopify_connections (environment, shop_id, token_hash, owner_identity_hash, company_uid, company_label, device_id, app_version, last_seen_at, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())'
        )->execute([
            $env, $shopId, hash('sha256', $token), $ownerHash, $companyUid,
            mb_substr(trim((string) ($desktop['company_label'] ?? '')), 0, 255), $deviceId, $appVersion,
        ]);
        $connectionId = (int) $pdo->lastInsertId();

        $pdo->prepare('UPDATE shopify_pairing_codes SET claimed_at = NOW(), connection_id = ? WHERE id = ? AND environment = ?')
            ->execute([$connectionId, (int) $row['id'], $env]);

        if (isset(SHOPIFY_PLAN_TIERS[(string) $shop['plan_handle']])) {
            shopify_shop_key_bind($pdo, $shopId, $deviceId);
        }

        if ($ownTransaction) {
            $pdo->commit();
        }
        return ['connection_id' => $connectionId, 'token' => $token, 'shop' => $shop];
    } catch (Throwable $e) {
        if ($ownTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * End the shop's live desktop connection, or only $connectionId when given, and return how many ended.
 */
function shopify_connection_end(PDO $pdo, int $shopId, string $reason, ?int $connectionId = null): int
{
    if (!in_array($reason, SHOPIFY_CONNECTION_END_REASONS, true)) {
        throw new InvalidArgumentException('Unknown reason for ending a Shopify connection: ' . $reason);
    }
    $sql = 'UPDATE shopify_connections SET ended_at = NOW(), ended_reason = ? WHERE shop_id = ? AND environment = ? AND ended_at IS NULL';
    $params = [$reason, $shopId, current_environment()];
    if ($connectionId !== null) {
        $sql .= ' AND id = ?';
        $params[] = $connectionId;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->rowCount();
}

/**
 * Bind the shop's Premium key to a desktop, moving it off any other computer, since the key belongs to the store; returns whether it changed.
 */
function shopify_shop_key_bind(PDO $pdo, int $shopId, string $deviceId): bool
{
    $stmt = $pdo->prepare(
        'UPDATE premium_subscription_keys k
         JOIN premium_subscriptions s ON s.subscription_id = k.subscription_id AND k.subscription_key = s.subscription_id
         SET k.device_id = ?, k.redeemed_at = COALESCE(k.redeemed_at, NOW())
         WHERE s.shopify_shop_id = ? AND s.environment = ? AND (k.device_id IS NULL OR CAST(k.device_id AS BINARY) <> CAST(? AS BINARY) OR k.redeemed_at IS NULL)'
    );
    $stmt->execute([$deviceId, $shopId, current_environment(), $deviceId]);
    return $stmt->rowCount() > 0;
}
