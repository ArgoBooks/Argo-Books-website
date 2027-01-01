<?php
// The Square and Qonto feed connections: the website holds each business's tokens and passes the desktop's reads through (read-me/Bank-and-sales-feeds.md).
// Callers load db_connect.php first, usually through api/portal/portal-helper.php.

require_once __DIR__ . '/switch.php';
require_once __DIR__ . '/http.php';
require_once __DIR__ . '/square.php';
require_once __DIR__ . '/qonto.php';
require_once __DIR__ . '/reads.php';

const FEEDS_PROVIDERS = ['square', 'qonto'];
const FEEDS_PENDING_SECONDS = 1800;
const FEEDS_REFRESH_MARGIN_SECONDS = 300;
const FEEDS_ENDED_STATUSES = ['revoked', 'expired', 'disconnected'];

function feeds_provider_name(string $provider): string
{
    return match ($provider) {
        'square' => 'Square',
        'qonto' => 'Qonto',
        'wise' => 'Wise',
        default => ucfirst($provider),
    };
}

/**
 * This environment's credentials and addresses for a provider: sandbox on the dev site, live on production.
 */
function feeds_config(string $provider): array
{
    $live = current_environment() === 'production';
    $read = static fn (string $key): string => trim((string) ($_ENV[$key] ?? ''));

    if ($provider === 'square') {
        $prefix = $live ? 'SQUARE_FEED_LIVE_' : 'SQUARE_FEED_SANDBOX_';
        $host = $live ? 'https://connect.squareup.com' : 'https://connect.squareupsandbox.com';
        return [
            'client_id' => $read($prefix . 'APP_ID'),
            'client_secret' => $read($prefix . 'APP_SECRET'),
            'webhook_key' => $read($prefix . 'WEBHOOK_SIGNATURE_KEY'),
            'staging_token' => '',
            'authorize_url' => $host . '/oauth2/authorize',
            'token_url' => $host . '/oauth2/token',
            'revoke_url' => $host . '/oauth2/revoke',
            'api_base' => $host,
        ];
    }

    $prefix = $live ? 'QONTO_FEED_LIVE_' : 'QONTO_FEED_SANDBOX_';
    $oauthHost = $live ? 'https://oauth.qonto.com' : 'https://oauth-sandbox.staging.qonto.co';
    return [
        'client_id' => $read($prefix . 'CLIENT_ID'),
        'client_secret' => $read($prefix . 'CLIENT_SECRET'),
        'webhook_key' => '',
        'staging_token' => $live ? '' : $read('QONTO_FEED_SANDBOX_STAGING_TOKEN'),
        'authorize_url' => $oauthHost . '/oauth2/auth',
        'token_url' => $oauthHost . '/oauth2/token',
        'revoke_url' => '',
        'api_base' => $live ? 'https://thirdparty.qonto.com' : 'https://thirdparty-sandbox.staging.qonto.co',
    ];
}

/** Whether this environment has the provider's client id and secret, and for Qonto's sandbox its staging token. */
function feeds_configured(string $provider): bool
{
    if (!in_array($provider, FEEDS_PROVIDERS, true)) {
        return false;
    }
    $config = feeds_config($provider);
    if ($config['client_id'] === '' || $config['client_secret'] === '') {
        return false;
    }
    return $provider !== 'qonto' || current_environment() === 'production' || $config['staging_token'] !== '';
}

function feeds_redirect_uri(string $provider): string
{
    return site_url('/api/feeds/' . $provider . '/callback.php');
}

/** A token the desktop holds: the prefix, then 48 hex characters. */
function feeds_new_token(string $prefix): string
{
    return $prefix . bin2hex(random_bytes(24));
}

/**
 * Run $work in one transaction, joining the caller's when one is already open, and return what it returns.
 */
function feeds_atomically(PDO $pdo, callable $work): mixed
{
    if ($pdo->inTransaction()) {
        return $work();
    }
    $pdo->beginTransaction();
    try {
        $result = $work();
        $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/**
 * The SELECT every lookup starts from, with the time left on each token worked out by MySQL so PHP's clock never has to agree with it.
 */
function feeds_select_sql(): string
{
    return 'SELECT *,
                   TIMESTAMPDIFF(SECOND, NOW(), access_expires_at) AS access_seconds_left,
                   TIMESTAMPDIFF(SECOND, NOW(), refresh_expires_at) AS refresh_seconds_left,
                   TIMESTAMPDIFF(SECOND, created_at, NOW()) AS age_seconds
            FROM feed_connections';
}

function feeds_row(PDO $pdo, int $id, bool $forUpdate = false): ?array
{
    $stmt = $pdo->prepare(feeds_select_sql() . ' WHERE id = ? AND environment = ?' . ($forUpdate ? ' FOR UPDATE' : ''));
    $stmt->execute([$id, current_environment()]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

function feeds_row_by_poll_token(PDO $pdo, string $pollToken): ?array
{
    if (preg_match('/^fp_[0-9a-f]{48}$/D', $pollToken) !== 1) {
        return null;
    }
    $stmt = $pdo->prepare(feeds_select_sql() . ' WHERE poll_token_hash = ? AND environment = ?');
    $stmt->execute([hash('sha256', $pollToken), current_environment()]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

function feeds_row_by_connection_token(PDO $pdo, string $connectionToken): ?array
{
    if (preg_match('/^fc_[0-9a-f]{48}$/D', $connectionToken) !== 1) {
        return null;
    }
    $stmt = $pdo->prepare(feeds_select_sql() . ' WHERE connection_token_hash = ? AND environment = ?');
    $stmt->execute([hash('sha256', $connectionToken), current_environment()]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

/**
 * Start a sign-in: a pending row, and the provider page and poll token the desktop gets.
 *
 * @return array{authorize_url: string, poll_token: string, expires_in: int}
 */
function feeds_start(PDO $pdo, string $provider, ?string $deviceHash): array
{
    $state = bin2hex(random_bytes(32));
    $pollToken = feeds_new_token('fp_');
    $pdo->prepare(
        "INSERT INTO feed_connections (environment, provider, status, state_hash, poll_token_hash, device_hash)
         VALUES (?, ?, 'pending', ?, ?, ?)"
    )->execute([current_environment(), $provider, hash('sha256', $state), hash('sha256', $pollToken), $deviceHash]);

    $config = feeds_config($provider);
    return [
        'authorize_url' => $provider === 'square' ? feeds_square_authorize_url($config, $state) : feeds_qonto_authorize_url($config, $state),
        'poll_token' => $pollToken,
        'expires_in' => FEEDS_PENDING_SECONDS,
    ];
}

/**
 * Finish the sign-in the provider sent the browser back from, and say whether the business is now connected.
 */
function feeds_callback(PDO $pdo, string $provider, array $query): bool
{
    $state = is_string($query['state'] ?? null) ? $query['state'] : '';
    if (preg_match('/^[0-9a-f]{64}$/D', $state) !== 1) {
        return false;
    }

    // The row stays locked through the token exchange, so a second load of the same page waits and then finds it connected.
    return feeds_atomically($pdo, static function () use ($pdo, $provider, $query, $state): bool {
        $stmt = $pdo->prepare(feeds_select_sql() . ' WHERE state_hash = ? AND provider = ? AND environment = ? FOR UPDATE');
        $stmt->execute([hash('sha256', $state), $provider, current_environment()]);
        $row = $stmt->fetch();
        if ($row === false) {
            return false;
        }
        if ($row['status'] !== 'pending') {
            return $row['connection_token_hash'] !== null;
        }

        $id = (int) $row['id'];
        if ((int) $row['age_seconds'] >= FEEDS_PENDING_SECONDS) {
            feeds_set_pending_outcome($pdo, $id, 'expired', null);
            return false;
        }
        $error = $query['error'] ?? null;
        if (is_string($error) && $error !== '') {
            feeds_set_pending_outcome($pdo, $id, 'denied', substr($error, 0, 64));
            return false;
        }
        $code = is_string($query['code'] ?? null) ? $query['code'] : '';
        if ($code === '' || strlen($code) > 2048) {
            feeds_set_pending_outcome($pdo, $id, 'denied', 'missing_code');
            return false;
        }

        $config = feeds_config($provider);
        try {
            $tokens = $provider === 'square'
                ? feeds_square_token($config, ['grant_type' => 'authorization_code', 'code' => $code])
                : feeds_qonto_token($config, ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => feeds_redirect_uri('qonto')]);
        } catch (FeedsProviderError $e) {
            error_log("feeds: $provider code exchange for connection $id failed: " . $e->getMessage());
            feeds_set_pending_outcome($pdo, $id, 'denied', 'exchange_failed');
            return false;
        }

        $account = $provider === 'square'
            ? feeds_square_account($config, $tokens['access_token'])
            : feeds_qonto_account($config, $tokens['access_token']);
        $webhook = $provider === 'qonto' ? feeds_qonto_create_webhook($config, $tokens['access_token']) : null;
        $connectionToken = feeds_new_token('fc_');

        $pdo->prepare(
            "UPDATE feed_connections
             SET status = 'connected', error_code = NULL,
                 connection_token_hash = ?, connection_token_enc = ?,
                 access_token_enc = ?, refresh_token_enc = ?,
                 access_expires_at = DATE_ADD(NOW(), INTERVAL ? SECOND),
                 refresh_expires_at = IF(? = 0, NULL, DATE_ADD(NOW(), INTERVAL ? SECOND)),
                 token_refreshed_at = NOW(), scopes = ?, account_id = ?, account_name = ?,
                 provider_webhook_id = ?, webhook_secret_enc = ?
             WHERE id = ? AND environment = ?"
        )->execute([
            hash('sha256', $connectionToken),
            portal_encrypt($connectionToken),
            portal_encrypt($tokens['access_token']),
            portal_encrypt($tokens['refresh_token']),
            $tokens['expires_in'],
            (int) ($tokens['refresh_expires_in'] ?? 0),
            (int) ($tokens['refresh_expires_in'] ?? 0),
            substr($tokens['scopes'], 0, 255),
            $account['id'] ?? $tokens['account_id'],
            $account['name'] !== null ? mb_substr($account['name'], 0, 255) : null,
            $webhook['id'] ?? null,
            $webhook !== null ? portal_encrypt($webhook['secret']) : null,
            $id,
            current_environment(),
        ]);
        return true;
    });
}

/** End a pending sign-in as denied, cancelled or expired. */
function feeds_set_pending_outcome(PDO $pdo, int $id, string $status, ?string $errorCode): void
{
    $pdo->prepare(
        "UPDATE feed_connections SET status = ?, error_code = COALESCE(?, error_code)
         WHERE id = ? AND environment = ? AND status = 'pending'"
    )->execute([$status, $errorCode, $id, current_environment()]);
}

/**
 * What status.php tells the polling desktop; the connection token is in the first connected answer only, and is then wiped from the row.
 *
 * @return array{status: string, connection_token?: string}
 */
function feeds_poll_status(PDO $pdo, int $id): array
{
    return feeds_atomically($pdo, static function () use ($pdo, $id): array {
        $row = feeds_row($pdo, $id, true);
        if ($row === null) {
            return ['status' => 'expired'];
        }
        // A connection that later ended was still connected as far as this sign-in goes; read.php reports the rest.
        if ($row['connection_token_hash'] !== null) {
            $answer = ['status' => 'connected'];
            if ($row['connection_token_enc'] !== null) {
                $answer['connection_token'] = portal_decrypt($row['connection_token_enc']);
                $pdo->prepare(
                    'UPDATE feed_connections SET connection_token_enc = NULL, connection_token_claimed_at = NOW() WHERE id = ? AND environment = ?'
                )->execute([$id, current_environment()]);
            }
            return $answer;
        }
        if ($row['status'] === 'pending' && (int) $row['age_seconds'] >= FEEDS_PENDING_SECONDS) {
            feeds_set_pending_outcome($pdo, $id, 'expired', null);
            return ['status' => 'expired'];
        }
        return ['status' => in_array($row['status'], ['pending', 'denied', 'cancelled'], true) ? $row['status'] : 'expired'];
    });
}

function feeds_cancel(PDO $pdo, int $id): void
{
    feeds_set_pending_outcome($pdo, $id, 'cancelled', null);
}

/** Mark pending sign-ins older than 30 minutes expired, returning how many. */
function feeds_expire_pending(PDO $pdo): int
{
    $stmt = $pdo->prepare(
        "UPDATE feed_connections SET status = 'expired'
         WHERE environment = ? AND status = 'pending' AND created_at < DATE_SUB(NOW(), INTERVAL " . FEEDS_PENDING_SECONDS . ' SECOND)'
    );
    $stmt->execute([current_environment()]);
    return $stmt->rowCount();
}

/**
 * End a connected row as revoked, expired or disconnected and wipe its tokens; false when it had already ended.
 */
function feeds_end(PDO $pdo, int $id, string $status): bool
{
    if (!in_array($status, FEEDS_ENDED_STATUSES, true)) {
        throw new InvalidArgumentException("not an ended status: $status");
    }
    $stmt = $pdo->prepare(
        "UPDATE feed_connections
         SET status = ?, ended_reason = ?, ended_at = NOW(),
             access_token_enc = NULL, refresh_token_enc = NULL, connection_token_enc = NULL, webhook_secret_enc = NULL,
             access_expires_at = NULL, refresh_expires_at = NULL
         WHERE id = ? AND environment = ? AND status = 'connected'"
    );
    $stmt->execute([$status, $status, $id, current_environment()]);
    return $stmt->rowCount() === 1;
}

/** The reason an ended row gives the desktop. */
function feeds_ended_reason(array $row): string
{
    return in_array($row['status'], FEEDS_ENDED_STATUSES, true) ? $row['status'] : 'disconnected';
}

/**
 * Renew a connection's access token under a row lock, since Qonto's refresh tokens work once and a second use ends the whole consent.
 * With $seenRefreshedAt the caller renews only if nobody has since it read the row; without it, only when the token runs out within five minutes.
 *
 * @return array{outcome: string, token: ?string, reason: ?string, error: ?FeedsProviderError}
 *   outcome is refreshed, current (someone else renewed, or no renewal was due), failed (token is the old one while it still works) or ended (reason set)
 */
function feeds_refresh(PDO $pdo, int $id, ?string $seenRefreshedAt = null, bool $accessRefused = false): array
{
    $result = static fn (string $outcome, ?string $token = null, ?string $reason = null, ?FeedsProviderError $error = null): array =>
        ['outcome' => $outcome, 'token' => $token, 'reason' => $reason, 'error' => $error];

    return feeds_atomically($pdo, static function () use ($pdo, $id, $seenRefreshedAt, $accessRefused, $result): array {
        $row = feeds_row($pdo, $id, true);
        if ($row === null || $row['status'] !== 'connected') {
            return $result('ended', null, $row === null ? 'disconnected' : feeds_ended_reason($row));
        }

        $current = $row['access_token_enc'] !== null ? portal_decrypt($row['access_token_enc']) : null;
        $stillValid = $current !== null && !$accessRefused && (int) $row['access_seconds_left'] > 0;
        $due = $seenRefreshedAt !== null
            ? (string) $row['token_refreshed_at'] === $seenRefreshedAt
            : (int) $row['access_seconds_left'] <= FEEDS_REFRESH_MARGIN_SECONDS;
        if (!$due && $current !== null) {
            return $result('current', $current);
        }

        $provider = $row['provider'];
        if ($row['refresh_token_enc'] === null || ($row['refresh_seconds_left'] !== null && (int) $row['refresh_seconds_left'] <= 0)) {
            $status = $provider === 'qonto' ? 'expired' : 'revoked';
            feeds_end($pdo, $id, $status);
            return $result('ended', null, $status);
        }

        $config = feeds_config($provider);
        $grant = ['grant_type' => 'refresh_token', 'refresh_token' => portal_decrypt($row['refresh_token_enc'])];
        try {
            $tokens = $provider === 'square' ? feeds_square_token($config, $grant) : feeds_qonto_token($config, $grant);
        } catch (FeedsProviderError $e) {
            error_log("feeds: $provider token renewal for connection $id failed: " . $e->getMessage());
            $refused = $e->httpStatus >= 400 && $e->httpStatus < 500 && $e->httpStatus !== 429;
            if ($refused && $provider === 'qonto' && $e->providerCode === 'invalid_grant') {
                feeds_end($pdo, $id, 'expired');
                return $result('ended', null, 'expired');
            }
            // A wrong client secret in .env is refused too, so a Square connection ends only once its own access token is refused as well.
            if ($refused && $provider === 'square' && ($accessRefused || !$stillValid || feeds_square_access_refused($config, (string) $current))) {
                feeds_end($pdo, $id, 'revoked');
                return $result('ended', null, 'revoked');
            }
            return $result('failed', $stillValid ? $current : null, null, $e);
        }

        $pdo->prepare(
            'UPDATE feed_connections
             SET access_token_enc = ?, refresh_token_enc = ?,
                 access_expires_at = DATE_ADD(NOW(), INTERVAL ? SECOND),
                 refresh_expires_at = IF(? = 0, refresh_expires_at, DATE_ADD(NOW(), INTERVAL ? SECOND)),
                 token_refreshed_at = NOW()
             WHERE id = ? AND environment = ?'
        )->execute([
            portal_encrypt($tokens['access_token']),
            portal_encrypt($tokens['refresh_token']),
            $tokens['expires_in'],
            (int) ($tokens['refresh_expires_in'] ?? 0),
            (int) ($tokens['refresh_expires_in'] ?? 0),
            $id,
            current_environment(),
        ]);
        return $result('refreshed', $tokens['access_token']);
    });
}

/** Whether Square refuses this access token outright, which a revoked authorization does and a misconfigured client secret does not. */
function feeds_square_access_refused(array $config, string $accessToken): bool
{
    return $accessToken === '' || feeds_square_call($config, $accessToken, 'GET', '/v2/merchants/me')['status'] === 401;
}

/**
 * The access token to read with, renewed first when it runs out within five minutes, or when $accessRefused because the provider just refused it.
 *
 * @throws FeedsConnectionEnded|FeedsProviderError
 */
function feeds_access_token(PDO $pdo, array $row, bool $accessRefused = false): string
{
    if (!$accessRefused && $row['access_token_enc'] !== null && (int) $row['access_seconds_left'] > FEEDS_REFRESH_MARGIN_SECONDS) {
        return portal_decrypt($row['access_token_enc']);
    }

    $renewal = feeds_refresh($pdo, (int) $row['id'], $accessRefused ? (string) $row['token_refreshed_at'] : null, $accessRefused);
    if ($renewal['outcome'] === 'ended') {
        throw new FeedsConnectionEnded($renewal['reason']);
    }
    if ($renewal['token'] !== null) {
        return $renewal['token'];
    }
    throw $renewal['error'] ?? new FeedsProviderError(0, 'The access token could not be renewed.');
}

/**
 * Run one read for the desktop and return the provider's JSON body exactly as it came.
 *
 * @throws FeedsBadRequest|FeedsConnectionEnded|FeedsProviderError
 */
function feeds_read(PDO $pdo, array $row, string $op, array $params): string
{
    $provider = $row['provider'];
    $request = feeds_read_request($provider, $op, $params);
    $config = feeds_config($provider);
    $call = static fn (string $token): array => $provider === 'square'
        ? feeds_square_call($config, $token, $request['method'], $request['path'], $request['json'])
        : feeds_qonto_call($config, $token, $request['method'], $request['path'], $request['json']);

    $response = $call(feeds_access_token($pdo, $row));
    if ($response['status'] === 401) {
        $response = $call(feeds_access_token($pdo, $row, true));
        if ($response['status'] === 401) {
            feeds_end($pdo, (int) $row['id'], 'revoked');
            throw new FeedsConnectionEnded('revoked');
        }
    }
    feeds_expect_ok($response, feeds_provider_name($provider) . ' ' . $op);

    $pdo->prepare('UPDATE feed_connections SET last_read_at = NOW() WHERE id = ? AND environment = ?')
        ->execute([(int) $row['id'], current_environment()]);
    return $response['raw'];
}

/**
 * Revoke at the provider, then wipe the tokens and mark the row disconnected; a provider that fails is logged and the row still ends.
 */
function feeds_disconnect(PDO $pdo, array $row): void
{
    if ($row['status'] !== 'connected') {
        return;
    }
    $id = (int) $row['id'];
    $provider = $row['provider'];
    $config = feeds_config($provider);

    try {
        $token = feeds_access_token($pdo, $row);
        if ($provider === 'square') {
            // Revoking the whole authorization would cut off another company file connected to the same Square account.
            $others = $pdo->prepare(
                "SELECT COUNT(*) FROM feed_connections
                 WHERE environment = ? AND provider = 'square' AND account_id = ? AND status = 'connected' AND id <> ?"
            );
            $others->execute([current_environment(), (string) $row['account_id'], $id]);
            feeds_square_revoke($config, $token, (int) $others->fetchColumn() > 0);
        } else {
            if ($row['provider_webhook_id'] !== null) {
                try {
                    feeds_qonto_delete_webhook($config, $token, (string) $row['provider_webhook_id']);
                } catch (FeedsProviderError $e) {
                    error_log("feeds: deleting Qonto webhook for connection $id failed: " . $e->getMessage());
                }
            }
            feeds_qonto_revoke($config, $token);
        }
    } catch (FeedsConnectionEnded) {
        return;
    } catch (Throwable $e) {
        error_log("feeds: revoking $provider connection $id at the provider failed: " . $e->getMessage());
    }

    feeds_end($pdo, $id, 'disconnected');
}

/** End every connected Square row for the merchant that removed Argo Books; returns how many ended. */
function feeds_square_revoked(PDO $pdo, string $merchantId): int
{
    $stmt = $pdo->prepare(
        "SELECT id FROM feed_connections WHERE environment = ? AND provider = 'square' AND account_id = ? AND status = 'connected'"
    );
    $stmt->execute([current_environment(), $merchantId]);
    $ended = 0;
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $id) {
        $ended += feeds_end($pdo, (int) $id, 'revoked') ? 1 : 0;
    }
    return $ended;
}

function feeds_row_by_qonto_subscription(PDO $pdo, string $subscriptionId): ?array
{
    $stmt = $pdo->prepare(feeds_select_sql() . " WHERE provider = 'qonto' AND provider_webhook_id = ? AND environment = ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$subscriptionId, current_environment()]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}
