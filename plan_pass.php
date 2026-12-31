<?php
// Plan passes: a company's plan and paid-through date signed with Argo's Ed25519 key, so an accountant's app can honour a client's Premium without going online.

const PLAN_PASS_VERSION = 1;

/** base64url without padding, which is what the app's reader expects. */
function plan_pass_b64url(string $bytes): string
{
    return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
}

function plan_pass_b64url_decode(string $text): string|false
{
    $padded = strtr($text, '-_', '+/');
    return base64_decode($padded . str_repeat('=', (4 - strlen($padded) % 4) % 4), true);
}

/** The signing key from PLAN_PASS_SIGNING_KEY: base64 of a 64-byte libsodium secret key or its 32-byte seed; null when unset. */
function plan_pass_secret_key(?string $configured = null): ?string
{
    $configured ??= (string) ($_ENV['PLAN_PASS_SIGNING_KEY'] ?? getenv('PLAN_PASS_SIGNING_KEY') ?: '');
    $raw = base64_decode(trim($configured), true);
    if ($raw === false || !function_exists('sodium_crypto_sign_detached')) {
        return null;
    }
    if (strlen($raw) === SODIUM_CRYPTO_SIGN_SEEDBYTES) {
        return sodium_crypto_sign_secretkey(sodium_crypto_sign_seed_keypair($raw));
    }
    return strlen($raw) === SODIUM_CRYPTO_SIGN_SECRETKEYBYTES ? $raw : null;
}

/** The public key the app checks passes with, as base64, for the read-me's set-up steps. */
function plan_pass_public_key(?string $secretKey = null): ?string
{
    $secretKey ??= plan_pass_secret_key();
    return $secretKey === null ? null : base64_encode(sodium_crypto_sign_publickey_from_secretkey($secretKey));
}

/** The day a pass runs out: the paid-through date plus the grace days, as YYYY-MM-DD. */
function plan_pass_valid_until(string $paidThrough, int $graceDays = 14): string
{
    return gmdate('Y-m-d', strtotime($paidThrough . ' UTC') + $graceDays * 86400);
}

/** A signed pass, base64url(payload JSON) "." base64url(signature), or null when no signing key is set. */
function plan_pass_sign(string $companyId, string $plan, string $validUntil, ?string $secretKey = null, ?int $now = null): ?string
{
    $secretKey ??= plan_pass_secret_key();
    if ($secretKey === null || $companyId === '') {
        return null;
    }
    $payload = json_encode([
        'v' => PLAN_PASS_VERSION,
        'companyId' => $companyId,
        'plan' => $plan,
        'validUntil' => $validUntil,
        'issuedAt' => gmdate('Y-m-d\TH:i:s\Z', $now ?? time()),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    return plan_pass_b64url($payload) . '.' . plan_pass_b64url(sodium_crypto_sign_detached($payload, $secretKey));
}

/** The payload of a pass signed by the key, or null when the pass is not one; the tests and the admin use it. */
function plan_pass_read(string $pass, string $publicKeyBase64): ?array
{
    $parts = explode('.', trim($pass));
    $publicKey = base64_decode($publicKeyBase64, true);
    if (count($parts) !== 2 || $publicKey === false || strlen($publicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
        return null;
    }
    $payload = plan_pass_b64url_decode($parts[0]);
    $signature = plan_pass_b64url_decode($parts[1]);
    if ($payload === false || $signature === false || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES
        || !sodium_crypto_sign_verify_detached($signature, $payload, $publicKey)) {
        return null;
    }
    $data = json_decode($payload, true);
    return is_array($data) ? $data : null;
}
