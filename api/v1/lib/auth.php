<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../premium_entitlement.php';
require_once __DIR__ . '/../../../premium_trial.php';

/**
 * Authentication for /v1.
 *
 * One credential type: a merchant-issued secret key, created by the account
 * owner in Argo Books Settings and handed to a developer. There is no OAuth and
 * no test/live split. The secret is never stored, only its SHA-256, so a
 * database leak does not hand anyone a working key.
 */

/** Failed authentications allowed from one address before it is shut out. */

/** Window for that count, in seconds. */

/** Pull the presented secret from either accepted header, or '' if absent. */
function api_presented_secret(): string
{
    if (!empty($_SERVER['HTTP_X_API_KEY'])) {
        return trim((string) $_SERVER['HTTP_X_API_KEY']);
    }

    // .htaccess copies the Authorization header into HTTP_AUTHORIZATION for us,
    // because PHP-FPM strips it otherwise.
    $header = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if ($header !== '' && preg_match('/^Bearer\s+(\S+)$/i', trim($header), $m)) {
        return $m[1];
    }

    return '';
}

/**
 * Resolve the caller, or emit 401 and stop.
 *
 * Returns ['key_id','key_scopes','is_desktop','account_id','account_public_id','company_uid'].
 */
function api_authenticate(): array
{
    global $pdo;

    // A request that fails to authenticate has no key to count against, so without an IP bucket an attacker gets unlimited key lookups. Only failures count.
    $ip = get_client_ip();
    if (rate_limit_exceeded('api_auth_failure', $ip, 'apiauth')) {
        header('Retry-After: ' . rate_limit_window('api_auth_failure'));
        api_error(
            429,
            'rate_limit_error',
            'rate_limit_exceeded',
            'Too many failed authentication attempts from this address. Try again later.'
        );
    }

    $secret = api_presented_secret();
    if ($secret === '') {
        api_error(
            401,
            'authentication_error',
            'missing_api_key',
            'No API key provided. Send it as "Authorization: Bearer ab_..." or in the X-Api-Key header.'
        );
    }

    // Reject anything not shaped like one of our keys before touching the
    // database, so a scanner spraying random bearer tokens costs us nothing.
    if (!preg_match('/^ab_[0-9a-f]{48}$/', $secret)) {
        rate_limit_record('api_auth_failure', $ip, 'apiauth');
        api_error(401, 'authentication_error', 'invalid_api_key', 'The API key provided is not valid.');
    }

    $stmt = $pdo->prepare(
        'SELECT k.id AS key_id, k.scopes, k.label, k.revoked_at, k.last_used_at,
                a.id AS account_id, a.public_id AS account_public_id,
                a.company_uid, a.is_active,
                s.status AS subscription_status, ' . premium_entitlement_columns('s.') . ',
                s.environment AS subscription_environment, s.payment_method,
                t.id AS trial_id
           FROM api_keys k
           JOIN api_accounts a ON a.id = k.account_id
           LEFT JOIN premium_subscriptions s ON s.subscription_id = a.subscription_id
           LEFT JOIN premium_trials t ON t.device_hash = a.owner_identity_hash AND t.environment = ? AND t.ends_at > NOW()
          WHERE k.key_hash = ?
          LIMIT 1'
    );
    $stmt->execute([current_environment(), hash('sha256', $secret)]);
    $row = $stmt->fetch();

    if (!$row) {
        rate_limit_record('api_auth_failure', $ip, 'apiauth');
        api_error(401, 'authentication_error', 'invalid_api_key', 'The API key provided is not valid.');
    }
    if ($row['revoked_at'] !== null) {
        // A revoked key is one we issued rather than a guess, and the bucket holds no key, so counting it would lock an address out over one stale integration.
        api_error(401, 'authentication_error', 'api_key_revoked', 'This API key has been revoked by the account owner.');
    }
    if ((int) $row['is_active'] !== 1) {
        api_error(403, 'invalid_request_error', 'account_inactive', 'The Argo Books account behind this key is not active.');
    }
    // Checked on every request rather than only when the key was made, or a key minted during a paid month would keep working after the subscription ended.
    $premium = $row['subscription_status'] !== null
        && premium_subscription_entitled($row)
        && ($row['subscription_environment'] === current_environment() || $row['payment_method'] === 'free_key');
    if (!$premium && $row['trial_id'] === null) {
        api_error(403, 'invalid_request_error', 'premium_required', 'The API is part of Argo Books Premium, and the account behind this key does not have it. The merchant needs to upgrade or renew.');
    }

    api_touch_key_usage((int) $row['key_id'], $row['last_used_at']);

    return [
        'key_id'            => (int) $row['key_id'],
        'key_scopes'        => array_map('trim', explode(',', (string) $row['scopes'])),
        'is_desktop'        => $row['label'] === API_DESKTOP_KEY_LABEL,
        'account_id'        => (int) $row['account_id'],
        'account_public_id' => (string) $row['account_public_id'],
        'company_uid'       => (string) $row['company_uid'],
    ];
}

/**
 * Record that a key was used, at most once a minute.
 *
 * Writing on every request would put a row update in front of every read, which
 * is a lot of write load to buy a timestamp nobody reads more precisely than
 * "roughly when". Throttling keeps the signal and drops the cost.
 */
function api_touch_key_usage(int $keyId, ?string $lastUsedAt): void
{
    global $pdo;

    if ($lastUsedAt !== null && (time() - (int) strtotime($lastUsedAt)) < 60) {
        return;
    }
    try {
        $pdo->prepare('UPDATE api_keys SET last_used_at = NOW() WHERE id = ?')->execute([$keyId]);
    } catch (PDOException $e) {
        // A failed usage stamp must never fail the caller's request.
        error_log('api/v1: last_used_at update failed for key ' . $keyId . ': ' . $e->getMessage());
    }
}

/** The label Argo Books gives the key it mints for itself, which only the merchant's app can set. */
const API_DESKTOP_KEY_LABEL = 'Argo Books desktop';

/** Importing, reverting and rejecting are the merchant's decisions, so only the key Argo Books uses for itself may make them. */
function api_require_desktop_key(array $auth): void
{
    if (empty($auth['is_desktop'])) {
        api_error(
            403,
            'invalid_request_error',
            'insufficient_scope',
            'Only the merchant can import, revert or reject objects, from Argo Books itself.'
        );
    }
}

/** Enforce a scope, or emit 403 and stop. */
function api_require_scope(array $auth, string $scope): void
{
    if (!in_array($scope, $auth['key_scopes'], true)) {
        api_error(
            403,
            'invalid_request_error',
            'insufficient_scope',
            "This API key does not have the '$scope' scope."
        );
    }
}
