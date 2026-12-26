<?php
// AppSumo Licensing: each AppSumo license unlocks one Argo Books Premium key, kept in step with the license's webhook events.

require_once __DIR__ . '/../db_connect.php';
require_once __DIR__ . '/../license_functions.php';
require_once __DIR__ . '/appsumo_limits.php';

const APPSUMO_TOKEN_URL = 'https://appsumo.com/openid/token/';
const APPSUMO_OAUTH_LICENSE_URL = 'https://appsumo.com/openid/license_key/';
const APPSUMO_LICENSING_API_URL = 'https://api.licensing.appsumo.com/v2/';
const APPSUMO_MAX_CLOCK_SKEW_MS = 300000;
const APPSUMO_KEY_BATCH = 'AppSumo';
const APPSUMO_TEST_KEY_BATCH = 'AppSumo test';
const APPSUMO_DISABLED_REASON = 'AppSumo license deactivated';

function appsumo_config(string $name): string
{
    return trim((string) ($_ENV[$name] ?? ''));
}

/** Must match the OAuth redirect URL saved in the AppSumo Partner Portal exactly. */
function appsumo_redirect_uri(): string
{
    $uri = appsumo_config('APPSUMO_REDIRECT_URI');
    return $uri !== '' ? $uri : 'https://argorobots.com/appsumo/';
}

function appsumo_signature_matches(string $privateKey, string $timestamp, string $rawBody, string $signature): bool
{
    if ($privateKey === '' || $signature === '') {
        return false;
    }
    return hash_equals(hash_hmac('sha256', $timestamp . $rawBody, $privateKey), strtolower(trim($signature)));
}

/** A delivery older or newer than five minutes is a replay or a forgery, since AppSumo signs every retry with the current time. */
function appsumo_timestamp_fresh(string $timestamp, ?int $nowMs = null): bool
{
    if (!ctype_digit($timestamp)) {
        return false;
    }
    $nowMs ??= (int) floor(microtime(true) * 1000);
    return abs($nowMs - (int) $timestamp) <= APPSUMO_MAX_CLOCK_SKEW_MS;
}

/** Order among events created in the same millisecond, or null for events that never change the license. */
function appsumo_event_rank(string $event): ?int
{
    return match ($event) {
        'purchase' => 0,
        'activate', 'upgrade', 'downgrade', 'migrate' => 1,
        'deactivate' => 2,
        default => null,
    };
}

/** AppSumo can deliver events out of order, so only an event at least as new as the last one applied may change the license. */
function appsumo_event_is_current(int $createdAt, int $rank, ?int $lastCreatedAt, ?int $lastRank): bool
{
    if ($lastCreatedAt === null) {
        return true;
    }
    return $createdAt > $lastCreatedAt || ($createdAt === $lastCreatedAt && $rank >= (int) $lastRank);
}

/** Lifetime Premium keys start unredeemed, like reseller keys, and are redeemed in the app with Enter a Key. */
function appsumo_mint_key(PDO $pdo, string $licenseKey, bool $test): string
{
    $insert = $pdo->prepare("
        INSERT INTO premium_subscription_keys (subscription_key, duration_months, plan_tier, notes, batch_label)
        VALUES (?, 0, 'premium_payroll_ca', ?, ?)
    ");
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $key = generate_license_key();
        try {
            $insert->execute([$key, 'AppSumo license ' . $licenseKey, $test ? APPSUMO_TEST_KEY_BATCH : APPSUMO_KEY_BATCH]);
            return $key;
        } catch (PDOException $e) {
            if ($e->getCode() !== '23000') {
                throw $e;
            }
        }
    }
    throw new RuntimeException('Could not create a unique Premium key.');
}

function appsumo_disable_key(PDO $pdo, string $subscriptionKey): void
{
    $pdo->prepare("
        UPDATE premium_subscription_keys
        SET disabled_at = NOW(), disabled_reason = ?
        WHERE subscription_key = ? AND disabled_at IS NULL
    ")->execute([APPSUMO_DISABLED_REASON, $subscriptionKey]);

    // Every Premium check reads the subscription status, so ending it ends Premium wherever the key is in use.
    $pdo->prepare("
        UPDATE premium_subscriptions s
        JOIN premium_subscription_keys k ON k.subscription_id = s.subscription_id
        SET s.status = 'expired'
        WHERE k.subscription_key = ? AND s.payment_method = 'free_key'
    ")->execute([$subscriptionKey]);
}

/** Only undoes a deactivation that came from AppSumo, never a key an admin turned off by hand. */
function appsumo_enable_key(PDO $pdo, string $subscriptionKey): void
{
    $stmt = $pdo->prepare("
        UPDATE premium_subscription_keys
        SET disabled_at = NULL, disabled_reason = NULL
        WHERE subscription_key = ? AND disabled_reason = ?
    ");
    $stmt->execute([$subscriptionKey, APPSUMO_DISABLED_REASON]);
    if ($stmt->rowCount() === 0) {
        return;
    }
    $pdo->prepare("
        UPDATE premium_subscriptions s
        JOIN premium_subscription_keys k ON k.subscription_id = s.subscription_id
        SET s.status = 'active'
        WHERE k.subscription_key = ? AND s.payment_method = 'free_key' AND s.status = 'expired'
    ")->execute([$subscriptionKey]);
}

/**
 * Applies one verified webhook event. Repeats and events older than the last one applied are recorded and skipped.
 *
 * @throws InvalidArgumentException when the payload is missing a field every event carries
 */
function appsumo_apply_event(PDO $pdo, array $payload): void
{
    $licenseKey = is_string($payload['license_key'] ?? null) ? trim($payload['license_key']) : '';
    $event = is_string($payload['event'] ?? null) ? trim($payload['event']) : '';
    $createdAt = $payload['created_at'] ?? null;
    if ($licenseKey === '' || strlen($licenseKey) > 64 || $event === '' || !is_numeric($createdAt)) {
        throw new InvalidArgumentException('Webhook payload needs license_key, event and created_at.');
    }
    $createdAt = (int) $createdAt;

    $pdo->beginTransaction();
    try {
        $log = $pdo->prepare("
            INSERT IGNORE INTO appsumo_license_events (license_key, event, event_created_at, payload)
            VALUES (?, ?, ?, ?)
        ");
        $log->execute([$licenseKey, $event, $createdAt, json_encode($payload)]);
        $rank = appsumo_event_rank($event);
        if ($log->rowCount() === 0 || $rank === null) {
            $pdo->commit();
            return;
        }

        $find = $pdo->prepare("SELECT * FROM appsumo_licenses WHERE license_key = ? FOR UPDATE");
        $find->execute([$licenseKey]);
        $row = $find->fetch(PDO::FETCH_ASSOC) ?: null;

        if ($row && !appsumo_event_is_current(
            $createdAt,
            $rank,
            $row['last_event_created_at'] !== null ? (int) $row['last_event_created_at'] : null,
            $row['last_event_rank'] !== null ? (int) $row['last_event_rank'] : null
        )) {
            $pdo->commit();
            return;
        }

        $test = !empty($payload['test']);
        $tier = isset($payload['tier']) && is_numeric($payload['tier']) ? max(1, (int) $payload['tier']) : (int) ($row['tier'] ?? 1);
        $planName = is_string($payload['partner_plan_name'] ?? null) ? mb_substr($payload['partner_plan_name'], 0, 200) : ($row['partner_plan_name'] ?? null);
        $status = in_array($payload['license_status'] ?? null, ['inactive', 'active', 'deactivated'], true)
            ? $payload['license_status']
            : ($event === 'deactivate' ? 'deactivated' : ($event === 'purchase' ? 'inactive' : 'active'));

        $subscriptionKey = $row['subscription_key'] ?? null;
        $previousKey = is_string($payload['prev_license_key'] ?? null) ? trim($payload['prev_license_key']) : '';

        // An upgrade or downgrade issues a new license, and the buyer keeps the Premium key they already entered in the app.
        if ($subscriptionKey === null && $previousKey !== '' && $previousKey !== $licenseKey) {
            $find->execute([$previousKey]);
            $previous = $find->fetch(PDO::FETCH_ASSOC);
            if ($previous && $previous['subscription_key'] !== null) {
                $subscriptionKey = $previous['subscription_key'];
                $pdo->prepare("
                    UPDATE appsumo_licenses
                    SET subscription_key = NULL, status = 'deactivated', replaced_by = ?
                    WHERE license_key = ?
                ")->execute([$licenseKey, $previousKey]);
            }
        }

        if ($subscriptionKey === null && $status !== 'deactivated') {
            $subscriptionKey = appsumo_mint_key($pdo, $licenseKey, $test);
        }

        $pdo->prepare("
            INSERT INTO appsumo_licenses
                (license_key, subscription_key, tier, partner_plan_name, status, is_test, last_event, last_event_created_at, last_event_rank)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                subscription_key = VALUES(subscription_key),
                tier = VALUES(tier),
                partner_plan_name = VALUES(partner_plan_name),
                status = VALUES(status),
                is_test = VALUES(is_test),
                last_event = VALUES(last_event),
                last_event_created_at = VALUES(last_event_created_at),
                last_event_rank = VALUES(last_event_rank)
        ")->execute([$licenseKey, $subscriptionKey, $tier, $planName, $status, $test ? 1 : 0, $event, $createdAt, $rank]);

        if ($subscriptionKey !== null) {
            if ($status === 'deactivated') {
                appsumo_disable_key($pdo, $subscriptionKey);
            } else {
                appsumo_enable_key($pdo, $subscriptionKey);
            }
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/** @return array{status:int, body:array} */
function appsumo_http(string $method, string $url, ?array $form = null, array $headers = []): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => array_merge(['Accept: application/json'], $headers),
    ]);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($form ?? []));
    }
    $response = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);

    if ($response === false) {
        throw new RuntimeException("AppSumo request failed: $error");
    }
    $body = json_decode((string) $response, true);
    return ['status' => $status, 'body' => is_array($body) ? $body : []];
}

/** Trades the single-use code from the redirect for an access token, plus an ID token that may carry the buyer's email. */
function appsumo_exchange_code(string $code): array
{
    $result = appsumo_http('POST', APPSUMO_TOKEN_URL, [
        'client_id' => appsumo_config('APPSUMO_CLIENT_ID'),
        'client_secret' => appsumo_config('APPSUMO_CLIENT_SECRET'),
        'redirect_uri' => appsumo_redirect_uri(),
        'code' => $code,
        'grant_type' => 'authorization_code',
    ]);
    if ($result['status'] !== 200 || empty($result['body']['access_token'])) {
        throw new RuntimeException('AppSumo token exchange failed with HTTP ' . $result['status'] . ': ' . ($result['body']['error'] ?? 'no error given'));
    }
    return $result['body'];
}

function appsumo_fetch_oauth_license_key(string $accessToken): string
{
    $result = appsumo_http('GET', APPSUMO_OAUTH_LICENSE_URL . '?' . http_build_query(['access_token' => $accessToken]));
    $licenseKey = $result['body']['license_key'] ?? '';
    if ($result['status'] !== 200 || !is_string($licenseKey) || $licenseKey === '') {
        throw new RuntimeException('AppSumo license lookup failed with HTTP ' . $result['status']);
    }
    return $licenseKey;
}

/** The license as AppSumo has it now, for a buyer who redeems before its purchase webhook has been processed. */
function appsumo_fetch_license(string $licenseKey): ?array
{
    $result = appsumo_http(
        'GET',
        APPSUMO_LICENSING_API_URL . 'licenses/' . rawurlencode($licenseKey),
        null,
        ['X-AppSumo-Licensing-Key: ' . appsumo_config('APPSUMO_PRIVATE_KEY')]
    );
    return $result['status'] === 200 && !empty($result['body']['license_key']) ? $result['body'] : null;
}

/** The email claim from an ID token received straight from AppSumo's token endpoint over TLS, or '' when it has none. */
function appsumo_email_from_id_token(string $idToken): string
{
    $parts = explode('.', $idToken);
    if (count($parts) !== 3) {
        return '';
    }
    $claims = json_decode((string) base64_decode(strtr($parts[1], '-_', '+/')), true);
    $email = is_array($claims) && is_string($claims['email'] ?? null) ? trim($claims['email']) : '';
    return filter_var($email, FILTER_VALIDATE_EMAIL) ? strtolower($email) : '';
}

/**
 * The buyer's license row with its Premium key, creating both from the Licensing API when the webhook has not arrived yet.
 *
 * @return array|null Null when AppSumo does not know the license either
 */
function appsumo_license_for_redemption(PDO $pdo, string $licenseKey): ?array
{
    $find = $pdo->prepare("SELECT * FROM appsumo_licenses WHERE license_key = ?");
    $find->execute([$licenseKey]);
    $row = $find->fetch(PDO::FETCH_ASSOC);
    if ($row && ($row['subscription_key'] !== null || $row['status'] === 'deactivated')) {
        return $row;
    }

    $license = appsumo_fetch_license($licenseKey);
    if ($license === null) {
        return $row ?: null;
    }

    $pdo->beginTransaction();
    try {
        $lock = $pdo->prepare("SELECT * FROM appsumo_licenses WHERE license_key = ? FOR UPDATE");
        $lock->execute([$licenseKey]);
        $row = $lock->fetch(PDO::FETCH_ASSOC);
        if (!$row || $row['subscription_key'] === null) {
            $status = in_array($license['status'] ?? null, ['inactive', 'active', 'deactivated'], true) ? $license['status'] : 'active';
            $subscriptionKey = $status === 'deactivated' ? null : appsumo_mint_key($pdo, $licenseKey, false);
            // No event columns are set, so the webhook events that follow still apply in full.
            $pdo->prepare("
                INSERT INTO appsumo_licenses (license_key, subscription_key, tier, partner_plan_name, status)
                VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE subscription_key = COALESCE(subscription_key, VALUES(subscription_key))
            ")->execute([
                $licenseKey,
                $subscriptionKey,
                max(1, (int) ($license['tier'] ?? 1)),
                is_string($license['partner_plan_name'] ?? null) ? mb_substr($license['partner_plan_name'], 0, 200) : null,
                $status,
            ]);
            $lock->execute([$licenseKey]);
            $row = $lock->fetch(PDO::FETCH_ASSOC);
        }
        $pdo->commit();
        return $row ?: null;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/** Keeps the buyer's email for support and receipts, only when the key has none yet. */
function appsumo_record_buyer_email(PDO $pdo, string $subscriptionKey, string $email): void
{
    if ($email === '') {
        return;
    }
    $pdo->prepare("
        UPDATE premium_subscription_keys
        SET customer_email = ?, customer_email_captured_at = NOW(), customer_email_source = 'appsumo'
        WHERE subscription_key = ? AND (customer_email IS NULL OR customer_email = '')
    ")->execute([$email, $subscriptionKey]);
}
