<?php
// Razorpay partner OAuth, tokens, API calls and signatures, shared by every portal file and cron that talks to Razorpay.

require_once __DIR__ . '/../../db_connect.php';

const RAZORPAY_AUTH_BASE = 'https://auth.razorpay.com';
const RAZORPAY_API_BASE = 'https://api.razorpay.com/v1';

/** The token refresh cron renews access tokens this many days before they run out. */
const RAZORPAY_REFRESH_WITHIN_DAYS = 15;

/** Codes stored in razorpay_connect_error, which Argo Books turns into a message for the owner. */
const RAZORPAY_ERROR_ACCESS_DENIED = 'access_denied';
const RAZORPAY_ERROR_MERCHANT_REJECTED = 'merchant_rejected';
const RAZORPAY_ERROR_DISCONNECTED = 'disconnected';
const RAZORPAY_ERROR_FAILED = 'failed';

const RAZORPAY_COMPANY_COLUMNS = 'id, company_name, company_logo_url, environment, is_active, locked,
    razorpay_account_id, razorpay_public_token, razorpay_access_token, razorpay_refresh_token,
    razorpay_token_expires_at, razorpay_mode, razorpay_connect_error';

/** A failed call to Razorpay, with the HTTP status and Razorpay's own error code when it sent one. */
class RazorpayException extends RuntimeException
{
    public int $httpStatus;
    public ?string $razorpayCode;
    public ?array $body;

    public function __construct(string $message, int $httpStatus = 0, ?string $razorpayCode = null, ?array $body = null)
    {
        parent::__construct($message, $httpStatus);
        $this->httpStatus = $httpStatus;
        $this->razorpayCode = $razorpayCode;
        $this->body = $body;
    }
}

/** Whether Razorpay is switched on for this site, from RAZORPAY_ENABLED in .env. */
function razorpay_enabled(): bool
{
    return filter_var(env('RAZORPAY_ENABLED', 'false'), FILTER_VALIDATE_BOOLEAN);
}

/** Test mode for sandbox and live mode for production, because each mode has its own OAuth client; this site's environment unless one is given. */
function razorpay_mode(?string $environment = null): string
{
    return ($environment ?? current_environment()) === 'production' ? 'live' : 'test';
}

/** The mode of the company's own environment, so a cron on one site uses the right client for the other site's companies, as Stripe and Square do. */
function razorpay_company_mode(array $company): string
{
    return razorpay_mode($company['environment'] ?? null);
}

function razorpay_setting(string $name, ?string $mode = null): string
{
    $prefix = ($mode ?? razorpay_mode()) === 'live' ? 'RAZORPAY_LIVE_' : 'RAZORPAY_TEST_';
    return trim((string) env($prefix . $name, ''));
}

function razorpay_client_id(?string $mode = null): string
{
    return razorpay_setting('CLIENT_ID', $mode);
}

function razorpay_client_secret(?string $mode = null): string
{
    return razorpay_setting('CLIENT_SECRET', $mode);
}

function razorpay_webhook_secret(): string
{
    return razorpay_setting('WEBHOOK_SECRET');
}

/** Whether connect, checkout and the cron can run: switched on and given the OAuth client for this mode. */
function razorpay_configured(): bool
{
    return razorpay_enabled() && razorpay_client_id() !== '' && razorpay_client_secret() !== '';
}

function razorpay_redirect_uri(): string
{
    return rtrim((string) env('SITE_URL', 'https://argorobots.com'), '/') . '/api/portal/connect/callback/razorpay';
}

/** Replaces the HTTP call to Razorpay with a callable for tests; null puts curl back. */
function razorpay_set_transport(?callable $transport): void
{
    $GLOBALS['razorpay_transport'] = $transport;
}

/** One HTTP call to Razorpay returning ['status' => int, 'body' => ?array]; a test transport gets ($method, $url, $headers, $json) and returns the same. */
function razorpay_http(string $method, string $url, array $headers = [], ?array $json = null): array
{
    $transport = $GLOBALS['razorpay_transport'] ?? null;
    if (is_callable($transport)) {
        $response = $transport($method, $url, $headers, $json);
        return ['status' => (int) ($response['status'] ?? 0), 'body' => is_array($response['body'] ?? null) ? $response['body'] : null];
    }

    $headerLines = ['Accept: application/json'];
    foreach ($headers as $name => $value) {
        $headerLines[] = $name . ': ' . $value;
    }
    $options = [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30,
    ];
    if ($json !== null) {
        $headerLines[] = 'Content-Type: application/json';
        $options[CURLOPT_POSTFIELDS] = json_encode($json);
    }
    $options[CURLOPT_HTTPHEADER] = $headerLines;

    $ch = curl_init($url);
    curl_setopt_array($ch, $options);
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);

    if ($raw === false) {
        throw new RazorpayException('Could not reach Razorpay: ' . $curlError);
    }
    $body = json_decode((string) $raw, true);
    return ['status' => $status, 'body' => is_array($body) ? $body : null];
}

/** The exception for a failed response, from either the API's error object or the OAuth server's error fields. */
function razorpay_error(array $response, string $what): RazorpayException
{
    $body = is_array($response['body'] ?? null) ? $response['body'] : [];
    $error = $body['error'] ?? null;
    if (is_array($error)) {
        $code = isset($error['code']) ? (string) $error['code'] : null;
        $description = (string) ($error['description'] ?? 'no description');
    } else {
        $code = is_string($error) ? $error : null;
        $description = (string) ($body['error_description'] ?? $body['message'] ?? 'no description');
    }
    $status = (int) ($response['status'] ?? 0);
    return new RazorpayException("$what failed ($status): $description", $status, $code, $body ?: null);
}

function razorpay_authorize_url(string $state): string
{
    return RAZORPAY_AUTH_BASE . '/authorize?' . http_build_query([
        'client_id' => razorpay_client_id(),
        'response_type' => 'code',
        'redirect_uri' => razorpay_redirect_uri(),
        'scope' => 'read_write',
        'state' => $state,
    ], '', '&', PHP_QUERY_RFC3986);
}

/** Exchanges the code from the callback for the business's tokens and account id. */
function razorpay_exchange_code(string $code): array
{
    $response = razorpay_http('POST', RAZORPAY_AUTH_BASE . '/token', [], [
        'client_id' => razorpay_client_id(),
        'client_secret' => razorpay_client_secret(),
        'grant_type' => 'authorization_code',
        'redirect_uri' => razorpay_redirect_uri(),
        'code' => $code,
        'mode' => razorpay_mode(),
    ]);
    $tokens = razorpay_tokens_from($response, 'Razorpay token exchange');
    if ($tokens['razorpay_account_id'] === null) {
        throw new RazorpayException('Razorpay token exchange returned no account id.', (int) $response['status']);
    }
    return $tokens;
}

/** A new token pair; Razorpay retires the old refresh token as soon as this succeeds. */
function razorpay_refresh_tokens(string $refreshToken, ?string $mode = null): array
{
    $response = razorpay_http('POST', RAZORPAY_AUTH_BASE . '/token', [], [
        'client_id' => razorpay_client_id($mode),
        'client_secret' => razorpay_client_secret($mode),
        'grant_type' => 'refresh_token',
        'refresh_token' => $refreshToken,
    ]);
    return razorpay_tokens_from($response, 'Razorpay token refresh');
}

function razorpay_tokens_from(array $response, string $what): array
{
    $body = $response['body'] ?? [];
    $ok = $response['status'] >= 200 && $response['status'] < 300;
    if (!$ok || empty($body['access_token']) || empty($body['refresh_token']) || empty($body['public_token'])) {
        throw razorpay_error($response, $what);
    }
    return [
        'access_token' => (string) $body['access_token'],
        'refresh_token' => (string) $body['refresh_token'],
        'public_token' => (string) $body['public_token'],
        'expires_in' => (int) ($body['expires_in'] ?? 0),
        'razorpay_account_id' => !empty($body['razorpay_account_id']) ? (string) $body['razorpay_account_id'] : null,
    ];
}

function razorpay_revoke(string $token, string $tokenTypeHint = 'access_token'): bool
{
    $response = razorpay_http('POST', RAZORPAY_AUTH_BASE . '/revoke', [], [
        'client_id' => razorpay_client_id(),
        'client_secret' => razorpay_client_secret(),
        'token_type_hint' => $tokenTypeHint,
        'token' => $token,
    ]);
    return $response['status'] >= 200 && $response['status'] < 300;
}

/** The code to record for an error sent back to the callback; Razorpay's own docs spell one of them "merchant _rejected". */
function razorpay_callback_error_code(string $error): string
{
    $normalised = strtolower((string) preg_replace('/\s+/', '', $error));
    return in_array($normalised, [RAZORPAY_ERROR_ACCESS_DENIED, RAZORPAY_ERROR_MERCHANT_REJECTED], true)
        ? $normalised
        : RAZORPAY_ERROR_FAILED;
}

function razorpay_company(PDO $pdo, int $companyId): ?array
{
    $stmt = $pdo->prepare('SELECT ' . RAZORPAY_COMPANY_COLUMNS . ' FROM portal_companies WHERE id = ? LIMIT 1');
    $stmt->execute([$companyId]);
    return $stmt->fetch() ?: null;
}

/** Every company in this site's environment connected to the Razorpay account a webhook names; one account can serve several companies. */
function razorpay_companies_by_account(PDO $pdo, string $accountId): array
{
    $stmt = $pdo->prepare(
        'SELECT ' . RAZORPAY_COMPANY_COLUMNS . ' FROM portal_companies
         WHERE razorpay_account_id = ? AND environment = ?'
    );
    $stmt->execute([$accountId, current_environment()]);
    return $stmt->fetchAll();
}

/** Connected in the mode of the company's environment, so a company connected in test mode is never charged in live mode. */
function razorpay_is_connected(array $company): bool
{
    return !empty($company['razorpay_account_id']) && ($company['razorpay_mode'] ?? null) === razorpay_company_mode($company);
}

function razorpay_save_connection(PDO $pdo, int $companyId, array $tokens, ?string $mode = null): void
{
    $expiresAt = $tokens['expires_in'] > 0 ? date('Y-m-d H:i:s', time() + $tokens['expires_in']) : null;
    $stmt = $pdo->prepare(
        'UPDATE portal_companies
         SET razorpay_account_id = COALESCE(?, razorpay_account_id),
             razorpay_public_token = ?,
             razorpay_access_token = ?,
             razorpay_refresh_token = ?,
             razorpay_token_expires_at = ?,
             razorpay_mode = ?,
             razorpay_connect_error = NULL,
             updated_at = NOW()
         WHERE id = ?'
    );
    $stmt->execute([
        $tokens['razorpay_account_id'] ?? null,
        $tokens['public_token'],
        portal_encrypt($tokens['access_token']),
        portal_encrypt($tokens['refresh_token']),
        $expiresAt,
        $mode ?? razorpay_mode(),
        $companyId,
    ]);
}

/** Forgets the company's Razorpay tokens, keeping a code when Razorpay ended the connection rather than the owner. */
function razorpay_clear_connection(PDO $pdo, int $companyId, ?string $errorCode = null): void
{
    $stmt = $pdo->prepare(
        'UPDATE portal_companies
         SET razorpay_account_id = NULL, razorpay_public_token = NULL,
             razorpay_access_token = NULL, razorpay_refresh_token = NULL,
             razorpay_token_expires_at = NULL, razorpay_mode = NULL,
             razorpay_connect_error = ?, updated_at = NOW()
         WHERE id = ?'
    );
    $stmt->execute([$errorCode, $companyId]);
}

function razorpay_set_connect_error(PDO $pdo, int $companyId, ?string $errorCode): void
{
    $stmt = $pdo->prepare('UPDATE portal_companies SET razorpay_connect_error = ?, updated_at = NOW() WHERE id = ?');
    $stmt->execute([$errorCode, $companyId]);
}

/** The Razorpay part of the connectedProviders block that status and disconnect send to Argo Books. */
function razorpay_connected_provider_fields(array $company): array
{
    $connected = razorpay_enabled() && razorpay_is_connected($company);
    return [
        'razorpayConnected' => $connected,
        'razorpayAccountId' => $connected ? (string) $company['razorpay_account_id'] : null,
        'razorpayError' => $connected ? null : ($company['razorpay_connect_error'] ?? null),
    ];
}

/** Refreshes under a lock, since two refreshes at once leave one holding a retired refresh token; returns refreshed, failed, disconnected or not_connected. */
function razorpay_refresh_company(PDO $pdo, int $companyId): string
{
    $lockName = 'razorpay_refresh_' . $companyId;
    $lock = $pdo->prepare('SELECT GET_LOCK(?, 10)');
    $lock->execute([$lockName]);
    if ((int) $lock->fetchColumn() !== 1) {
        error_log("Razorpay refresh: could not lock company $companyId");
        return 'failed';
    }

    try {
        $company = razorpay_company($pdo, $companyId);
        if (!$company || !razorpay_is_connected($company) || empty($company['razorpay_refresh_token'])) {
            return 'not_connected';
        }

        $mode = razorpay_company_mode($company);
        try {
            $tokens = razorpay_refresh_tokens(portal_decrypt($company['razorpay_refresh_token']), $mode);
        } catch (RazorpayException $e) {
            error_log("Razorpay refresh for company $companyId: " . $e->getMessage());
            $expiresAt = !empty($company['razorpay_token_expires_at']) ? strtotime($company['razorpay_token_expires_at']) : false;
            $refused = $e->httpStatus >= 400 && $e->httpStatus < 500 && $e->httpStatus !== 429;
            // Only a refusal after the access token has run out ends the connection, so a wrong client secret in .env cannot disconnect every business at once.
            if ($refused && $expiresAt !== false && $expiresAt <= time()) {
                razorpay_clear_connection($pdo, $companyId, RAZORPAY_ERROR_DISCONNECTED);
                return 'disconnected';
            }
            return 'failed';
        }

        razorpay_save_connection($pdo, $companyId, $tokens, $mode);
        return 'refreshed';
    } finally {
        $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
    }
}

/** The company's access token, refreshed first when it has run out. */
function razorpay_access_token(PDO $pdo, array $company): string
{
    if (!razorpay_is_connected($company) || empty($company['razorpay_access_token'])) {
        throw new RazorpayException('Razorpay is not connected for this business.', 0, 'NOT_CONNECTED');
    }

    $expiresAt = !empty($company['razorpay_token_expires_at']) ? strtotime($company['razorpay_token_expires_at']) : false;
    if ($expiresAt !== false && $expiresAt <= time() + 60) {
        $result = razorpay_refresh_company($pdo, (int) $company['id']);
        $company = razorpay_company($pdo, (int) $company['id']) ?? [];
        if ($result !== 'refreshed' || empty($company['razorpay_access_token'])) {
            throw new RazorpayException('Razorpay access has run out for this business.', 0, 'TOKEN_EXPIRED');
        }
    }

    return portal_decrypt($company['razorpay_access_token']);
}

/** Calls the Razorpay API for the company and returns the decoded body, throwing RazorpayException on anything but a 2xx. */
function razorpay_api(PDO $pdo, array $company, string $method, string $path, ?array $body = null): array
{
    $token = razorpay_access_token($pdo, $company);
    $response = razorpay_http($method, RAZORPAY_API_BASE . $path, ['Authorization' => 'Bearer ' . $token], $body);
    if ($response['status'] < 200 || $response['status'] >= 300 || !is_array($response['body'])) {
        throw razorpay_error($response, "Razorpay $method $path");
    }
    return $response['body'];
}

/** Checkout's signature: an HMAC of the server's own order id and the payment id, keyed with the OAuth client secret. */
function razorpay_payment_signature_valid(string $orderId, string $paymentId, string $signature): bool
{
    $secret = razorpay_client_secret();
    if ($secret === '' || $orderId === '' || $paymentId === '' || $signature === '') {
        return false;
    }
    return hash_equals(hash_hmac('sha256', $orderId . '|' . $paymentId, $secret), trim($signature));
}

/** X-Razorpay-Signature: an HMAC of the raw request body, keyed with the application's webhook secret. */
function razorpay_webhook_signature_valid(string $rawBody, string $signature): bool
{
    $secret = razorpay_webhook_secret();
    if ($secret === '' || $signature === '') {
        return false;
    }
    return hash_equals(hash_hmac('sha256', $rawBody, $secret), trim($signature));
}
