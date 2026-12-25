<?php
require_once __DIR__ . '/store.php';

const SLOWSUNDAY_AFFILIATE_DEFAULT_PERCENT = 50;

/**
 * The share of a sale an affiliate earns, 50 unless SLOWSUNDAY_AFFILIATE_PERCENT in .env says otherwise.
 */
function slowsunday_affiliate_percent(): int
{
    $percent = $_ENV['SLOWSUNDAY_AFFILIATE_PERCENT'] ?? null;
    if (!is_numeric($percent)) {
        return SLOWSUNDAY_AFFILIATE_DEFAULT_PERCENT;
    }
    return max(0, min(100, (int) $percent));
}

/**
 * What one sale of a game or of the bundle earns in CAD cents, from its list price, or 0 for anything else.
 */
function slowsunday_commission_cents(string $product): int
{
    $price = $product === SLOWSUNDAY_BUNDLE['id'] ? SLOWSUNDAY_BUNDLE['price_cents'] : (SLOWSUNDAY_GAMES[$product]['price_cents'] ?? 0);
    return (int) round($price * slowsunday_affiliate_percent() / 100);
}

/**
 * A code no other affiliate has, made from the name's letters and digits.
 */
function slowsunday_affiliate_code_for(PDO $pdo, string $name): string
{
    // Cut to 20 of the 24 characters a code may have, so a number still fits on the end.
    $base = substr((string) preg_replace('/[^a-z0-9]+/', '', strtolower($name)), 0, 20);
    if (strlen($base) < 2) {
        $base = 'creator';
    }
    $stmt = $pdo->prepare('SELECT 1 FROM slowsunday_affiliates WHERE environment = ? AND code = ?');
    $code = $base;
    for ($n = 2; ; $n++) {
        $stmt->execute([current_environment(), $code]);
        if ($stmt->fetchColumn() === false) {
            return $code;
        }
        $code = $base . $n;
    }
}

/**
 * The code when it looks like an affiliate code, else null.
 */
function slowsunday_valid_ref(mixed $code): ?string
{
    return is_string($code) && preg_match('/^[a-z0-9]{2,24}\z/', $code) === 1 ? $code : null;
}

function slowsunday_active_affiliate(PDO $pdo, mixed $code): ?array
{
    $code = slowsunday_valid_ref($code);
    if ($code === null) {
        return null;
    }
    $stmt = $pdo->prepare("SELECT * FROM slowsunday_affiliates WHERE environment = ? AND code = ? AND status = 'active'");
    $stmt->execute([current_environment(), $code]);
    return $stmt->fetch() ?: null;
}

/**
 * Adds an affiliate, or gives back the one already on that email, unchanged.
 *
 * @param array{name:string, email:string, channel_url?:?string, pitch?:?string, creator_id?:?int} $fields
 * @param string $status pending, active or declined
 */
function slowsunday_add_affiliate(PDO $pdo, array $fields, string $status): array
{
    $email = slowsunday_normalize_email($fields['email'] ?? null);
    if ($email === null) {
        throw new InvalidArgumentException('An affiliate needs a valid email address');
    }
    $env = current_environment();
    $find = $pdo->prepare('SELECT * FROM slowsunday_affiliates WHERE environment = ? AND email = ?');
    $find->execute([$env, $email]);
    $existing = $find->fetch();
    if ($existing) {
        return $existing;
    }

    $name = mb_substr(trim((string) ($fields['name'] ?? '')), 0, 120);
    $pdo->prepare(
        "INSERT INTO slowsunday_affiliates (environment, code, name, email, channel_url, pitch, creator_id, status, approved_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, IF(? = 'active', NOW(), NULL))"
    )->execute([
        $env,
        slowsunday_affiliate_code_for($pdo, $name),
        $name,
        $email,
        $fields['channel_url'] ?? null,
        $fields['pitch'] ?? null,
        $fields['creator_id'] ?? null,
        $status,
        $status,
    ]);
    $find->execute([$env, $email]);
    return $find->fetch();
}

/**
 * Records what a sale earns the affiliate, once per Checkout Session, and nothing when they bought it themselves.
 */
function slowsunday_credit_affiliate(PDO $pdo, int $affiliateId, string $sessionId, string $product, string $buyerEmail): void
{
    $env = current_environment();
    $stmt = $pdo->prepare('SELECT email, paypal_email FROM slowsunday_affiliates WHERE id = ? AND environment = ?');
    $stmt->execute([$affiliateId, $env]);
    $affiliate = $stmt->fetch();
    $amount = slowsunday_commission_cents($product);
    if (!$affiliate || $amount <= 0) {
        return;
    }
    $buyer = slowsunday_normalize_email($buyerEmail);
    if ($buyer !== null && ($buyer === $affiliate['email'] || $buyer === slowsunday_normalize_email($affiliate['paypal_email']))) {
        return;
    }
    $pdo->prepare('INSERT IGNORE INTO slowsunday_commissions (environment, affiliate_id, session_id, product, amount_cents) VALUES (?, ?, ?, ?, ?)')
        ->execute([$env, $affiliateId, $sessionId, $product, $amount]);
}

/**
 * Cancels the unpaid commissions of refunded sessions; one already paid out stays paid.
 *
 * @param string[] $sessionIds
 * @return int how many were cancelled
 */
function slowsunday_void_commissions(PDO $pdo, array $sessionIds): int
{
    if ($sessionIds === []) {
        return 0;
    }
    $marks = implode(', ', array_fill(0, count($sessionIds), '?'));
    $stmt = $pdo->prepare("UPDATE slowsunday_commissions SET status = 'void' WHERE environment = ? AND status = 'earned' AND session_id IN ($marks)");
    $stmt->execute([current_environment(), ...array_values($sessionIds)]);
    return $stmt->rowCount();
}

function slowsunday_affiliate_link(array $affiliate, string $path = '/'): string
{
    return slowsunday_site_url() . $path . '?ref=' . rawurlencode($affiliate['code']);
}
