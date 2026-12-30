<?php
require_once __DIR__ . '/../../db_connect.php';
require_once __DIR__ . '/games.php';
require_once __DIR__ . '/stripe.php';
require_once __DIR__ . '/mail.php';
require_once __DIR__ . '/affiliates.php';

function slowsunday_valid_install(mixed $install): bool
{
    return is_string($install) && preg_match('/^[0-9a-f]{64}\z/', $install) === 1;
}

function slowsunday_install_hash(string $install): string
{
    return hash('sha256', $install);
}

/**
 * The address lowercased and trimmed, or null when it is not an email address.
 */
function slowsunday_normalize_email(mixed $email): ?string
{
    if (!is_string($email)) {
        return null;
    }
    $email = mb_strtolower(trim($email), 'UTF-8');
    $at = strrpos($email, '@');
    if ($at === false || strlen($email) > 254) {
        return null;
    }
    $domain = substr($email, $at + 1);
    // PHP checks only ASCII domains, so an accented one such as bücher.de is checked in its ASCII form.
    if (preg_match('/[^\x00-\x7F]/', $domain) === 1 && function_exists('idn_to_ascii')) {
        $domain = idn_to_ascii($domain, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
        if ($domain === false) {
            return null;
        }
    }
    $ascii = substr($email, 0, $at + 1) . $domain;
    return filter_var($ascii, FILTER_VALIDATE_EMAIL, FILTER_FLAG_EMAIL_UNICODE) === false ? null : $email;
}

function slowsunday_checkout_params(array $game): array
{
    $env = current_environment();
    return [
        'mode' => 'payment',
        'line_items' => [[
            'quantity' => 1,
            'price_data' => [
                'currency' => 'cad',
                'unit_amount' => $game['price_cents'],
                // Stripe sells as merchant of record only for products with an eligible tax code, here a downloaded game kept for good.
                'product_data' => ['name' => $game['name'], 'tax_code' => 'txcd_10201000'],
            ],
        ]],
        'customer_creation' => 'if_required',
        // Stripe is the seller and handles sales tax and VAT, and it always shows each buyer their own currency.
        'managed_payments' => ['enabled' => true],
        'metadata' => ['game' => $game['id'], 'environment' => $env],
        'payment_intent_data' => ['metadata' => ['game' => $game['id'], 'environment' => $env]],
        'success_url' => slowsunday_site_url() . '/thanks/?game=' . rawurlencode($game['id']),
        'cancel_url' => $game['page_url'],
    ];
}

/**
 * Opens a Stripe Checkout page for this copy of the game, remembers which copy it belongs to, and answers the buy link that leads there.
 */
function slowsunday_create_checkout(PDO $pdo, array $game, string $install): string
{
    $session = slowsunday_stripe_call('create', slowsunday_checkout_params($game));
    $id = $session['id'] ?? null;
    $url = $session['url'] ?? null;
    if (!is_string($id) || !is_string($url)) {
        throw new SlowSundayUnavailable('Stripe gave no Checkout page');
    }

    // A game has no browser cookies, so the buyer passes through the website, where a creator's link may have left one.
    $token = bin2hex(random_bytes(16));
    $pdo->prepare('INSERT INTO slowsunday_checkouts (environment, session_id, game, install_hash, buy_token, stripe_url) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([current_environment(), $id, $game['id'], slowsunday_install_hash($install), $token, $url]);

    return slowsunday_buy_link($token);
}

/**
 * The buy link on the host the game's request came to, so it reaches the server that holds the checkout.
 */
function slowsunday_buy_link(string $token): string
{
    $base = slowsunday_site_url();
    $host = $_SERVER['HTTP_HOST'] ?? '';
    // The Host header is the caller's to choose, so only the store's own hosts go into a link.
    $name = strtolower((string) preg_replace('/:\d+\z/', '', $host));
    $ours = ['slowsundaygames.com', 'dev.argorobots.com', 'argorobots.com', 'localhost', parse_url($base, PHP_URL_HOST)];
    if (in_array($name, $ours, true) || preg_match('/^[a-z0-9.-]+\.test\z/', $name) === 1) {
        $base = (slowsunday_request_is_https() ? 'https://' : 'http://') . $host;
    }
    return $base . '/api/slowsunday/buy.php?c=' . $token;
}

function slowsunday_request_is_https(): bool
{
    return !in_array($_SERVER['HTTPS'] ?? '', ['', 'off'], true) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

/**
 * The Stripe page an open checkout's buy link leads to, crediting the creator in the cookie when no creator has it yet.
 */
function slowsunday_open_buy(PDO $pdo, string $token, mixed $refCookie): ?string
{
    if (preg_match('/^[0-9a-f]{32}\z/', $token) !== 1) {
        return null;
    }
    // A Stripe Checkout page lasts 24 hours, and an abandoned checkout can stay marked open for good.
    $stmt = $pdo->prepare(
        "SELECT id, stripe_url, affiliate_id FROM slowsunday_checkouts
         WHERE buy_token = ? AND environment = ? AND status = 'open' AND created_at > NOW() - INTERVAL 1 DAY"
    );
    $stmt->execute([$token, current_environment()]);
    $checkout = $stmt->fetch();
    if (!$checkout || $checkout['stripe_url'] === null) {
        return null;
    }

    if ($checkout['affiliate_id'] === null) {
        try {
            $affiliate = slowsunday_active_affiliate($pdo, $refCookie);
            if ($affiliate !== null) {
                $pdo->prepare('UPDATE slowsunday_checkouts SET affiliate_id = ? WHERE id = ? AND affiliate_id IS NULL')
                    ->execute([$affiliate['id'], $checkout['id']]);
            }
        } catch (Throwable $e) {
            error_log('slowsunday affiliate: buy link ' . $checkout['id'] . ' not attributed: ' . $e->getMessage());
        }
    }
    return $checkout['stripe_url'];
}

function slowsunday_install_owns(PDO $pdo, string $gameId, string $installHash): bool
{
    $stmt = $pdo->prepare(
        "SELECT 1 FROM slowsunday_unlocks u
         JOIN slowsunday_purchases p ON p.id = u.purchase_id
         WHERE u.install_hash = ? AND u.environment = ? AND p.environment = ? AND p.game = ? AND p.status = 'paid'
         LIMIT 1"
    );
    $env = current_environment();
    $stmt->execute([$installHash, $env, $env, $gameId]);
    return $stmt->fetchColumn() !== false;
}

/**
 * Whether this copy owns the game, asking Stripe about its open checkouts first so a payment counts before the webhook arrives.
 */
function slowsunday_status(PDO $pdo, array $game, string $install): bool
{
    $hash = slowsunday_install_hash($install);
    $stmt = $pdo->prepare(
        "SELECT session_id FROM slowsunday_checkouts
         WHERE environment = ? AND install_hash = ? AND game = ? AND status = 'open' AND created_at > NOW() - INTERVAL 1 DAY
         ORDER BY id DESC LIMIT 5"
    );
    $stmt->execute([current_environment(), $hash, $game['id']]);
    $sessionIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $stripeFailed = false;
    foreach ($sessionIds as $sessionId) {
        try {
            $session = slowsunday_stripe_call('retrieve', $sessionId);
        } catch (SlowSundayUnavailable $e) {
            $stripeFailed = true;
            continue;
        }
        if (($session['payment_status'] ?? null) === 'paid') {
            slowsunday_record_paid_session($pdo, $session);
        } elseif (($session['status'] ?? null) === 'expired') {
            $pdo->prepare("UPDATE slowsunday_checkouts SET status = 'expired' WHERE session_id = ? AND environment = ?")
                ->execute([$sessionId, current_environment()]);
        }
    }

    $owned = slowsunday_install_owns($pdo, $game['id'], $hash);
    if (!$owned && $stripeFailed) {
        // Saying "not owned" while a payment may be waiting at Stripe would lock a copy that was paid for.
        throw new SlowSundayUnavailable('Stripe could not be asked about an open checkout');
    }
    return $owned;
}

/**
 * Records a paid Checkout Session once, links it to the copy that opened it and sends the receipt, however often the webhook and status call it.
 *
 * @return int|null the purchase id, or null when the session is not a paid sale of this store in this environment
 */
function slowsunday_record_paid_session(PDO $pdo, array $session): ?int
{
    $env = current_environment();
    $sessionId = $session['id'] ?? null;
    $game = slowsunday_game($session['metadata']['game'] ?? null);
    if (!is_string($sessionId) || $game === null || ($session['metadata']['environment'] ?? null) !== $env) {
        return null;
    }
    if (($session['payment_status'] ?? null) !== 'paid') {
        return null;
    }
    if (!slowsunday_stripe_mode_matches($session)) {
        error_log("slowsunday: ignored paid session $sessionId, whose live or test mode does not match the $env server");
        return null;
    }

    $given = $session['customer_details']['email'] ?? ($session['customer_email'] ?? null);
    $email = slowsunday_normalize_email($given);
    if ($email === null) {
        // The buyer paid, so the copy unlocks anyway, and the address Stripe gave is kept for support to find.
        error_log("slowsunday: paid session $sessionId has no usable email, so no receipt is sent");
    }

    $intent = $session['payment_intent'] ?? null;
    if (is_array($intent)) {
        $intent = $intent['id'] ?? null;
    }

    $pdo->prepare(
        'INSERT IGNORE INTO slowsunday_purchases (environment, game, email, session_id, payment_intent, amount_minor, currency)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $env,
        $game['id'],
        $email ?? (is_string($given) ? mb_substr(trim($given), 0, 255) : ''),
        $sessionId,
        is_string($intent) ? $intent : null,
        (int) ($session['amount_total'] ?? 0),
        strtoupper((string) ($session['currency'] ?? 'cad')),
    ]);

    $stmt = $pdo->prepare('SELECT * FROM slowsunday_purchases WHERE session_id = ? AND game = ? AND environment = ?');
    $stmt->execute([$sessionId, $game['id'], $env]);
    $purchase = $stmt->fetch();
    if ($purchase === false) {
        return null;
    }

    $stmt = $pdo->prepare('SELECT install_hash, affiliate_id FROM slowsunday_checkouts WHERE session_id = ? AND environment = ?');
    $stmt->execute([$sessionId, $env]);
    $checkout = $stmt->fetch();
    if ($checkout !== false) {
        slowsunday_link_install($pdo, (int) $purchase['id'], (string) $checkout['install_hash']);
        $pdo->prepare("UPDATE slowsunday_checkouts SET status = 'paid' WHERE session_id = ? AND environment = ?")
            ->execute([$sessionId, $env]);
    }

    if ($checkout !== false && $checkout['affiliate_id'] !== null && $purchase['status'] === 'paid') {
        try {
            slowsunday_credit_affiliate($pdo, (int) $checkout['affiliate_id'], $sessionId, $game['id'], $email ?? '');
        } catch (Throwable $e) {
            error_log("slowsunday affiliate: session $sessionId not credited: " . $e->getMessage());
        }
    }

    if ($email !== null) {
        slowsunday_send_receipt_once($pdo, $purchase, $game);
    }

    return (int) $purchase['id'];
}

/**
 * Whether the purchase still owes its buyer a receipt that can be sent.
 */
function slowsunday_receipt_pending(PDO $pdo, int $purchaseId): bool
{
    $stmt = $pdo->prepare('SELECT email, receipt_sent_at FROM slowsunday_purchases WHERE id = ? AND environment = ?');
    $stmt->execute([$purchaseId, current_environment()]);
    $row = $stmt->fetch();
    return $row !== false && $row['receipt_sent_at'] === null && slowsunday_normalize_email($row['email']) !== null;
}

function slowsunday_link_install(PDO $pdo, int $purchaseId, string $installHash): void
{
    $pdo->prepare('INSERT IGNORE INTO slowsunday_unlocks (environment, purchase_id, install_hash) VALUES (?, ?, ?)')
        ->execute([current_environment(), $purchaseId, $installHash]);
}

/**
 * Runs $send while holding the purchase's receipt lock, or skips it while another call is sending, whose receipt still reads as owed until it has gone.
 */
function slowsunday_with_receipt_lock(PDO $pdo, int $purchaseId, callable $send): void
{
    $name = 'slowsunday_receipt_' . $purchaseId;
    $lock = $pdo->prepare('SELECT GET_LOCK(?, 0)');
    $lock->execute([$name]);
    if ((int) $lock->fetchColumn() !== 1) {
        return;
    }
    try {
        $send();
    } finally {
        $release = $pdo->prepare('SELECT RELEASE_LOCK(?)');
        $release->execute([$name]);
        $release->fetchColumn();
    }
}

/**
 * Sends the receipt once and marks it sent only after it has gone, so a failed send is retried by the next call or the webhook's retry.
 */
function slowsunday_send_receipt_once(PDO $pdo, array $purchase, array $game): void
{
    slowsunday_with_receipt_lock($pdo, (int) $purchase['id'], function () use ($pdo, $purchase, $game): void {
        if (!slowsunday_receipt_pending($pdo, (int) $purchase['id']) || !slowsunday_send_receipt($purchase, $game)) {
            return;
        }
        $pdo->prepare('UPDATE slowsunday_purchases SET receipt_sent_at = NOW() WHERE id = ? AND environment = ? AND receipt_sent_at IS NULL')
            ->execute([$purchase['id'], current_environment()]);
    });
}

/**
 * Marks the purchases behind a fully refunded charge as refunded, which locks every copy they unlocked.
 *
 * @return int how many purchases changed
 */
function slowsunday_record_refund(PDO $pdo, array $charge): int
{
    $intent = $charge['payment_intent'] ?? null;
    if (is_array($intent)) {
        $intent = $intent['id'] ?? null;
    }
    if (!is_string($intent) || $intent === '' || !slowsunday_stripe_mode_matches($charge)) {
        return 0;
    }
    if (($charge['refunded'] ?? false) !== true) {
        // A partial refund is a goodwill gesture, so the player keeps the game.
        return 0;
    }

    $stmt = $pdo->prepare(
        "UPDATE slowsunday_purchases SET status = 'refunded', refunded_at = NOW()
         WHERE payment_intent = ? AND environment = ? AND status = 'paid'"
    );
    $stmt->execute([$intent, current_environment()]);
    $changed = $stmt->rowCount();

    // Every refunded session is voided, not only the newly marked ones, so Stripe's retry finishes a void that failed.
    $stmt = $pdo->prepare("SELECT DISTINCT session_id FROM slowsunday_purchases WHERE payment_intent = ? AND environment = ? AND status = 'refunded'");
    $stmt->execute([$intent, current_environment()]);
    slowsunday_void_commissions($pdo, $stmt->fetchAll(PDO::FETCH_COLUMN));

    return $changed;
}

/**
 * Every paid, unrefunded purchase by this email, oldest first.
 */
function slowsunday_purchases_for_email(PDO $pdo, string $email): array
{
    $stmt = $pdo->prepare(
        "SELECT * FROM slowsunday_purchases WHERE email = ? AND environment = ? AND status = 'paid' ORDER BY id"
    );
    $stmt->execute([$email, current_environment()]);
    return $stmt->fetchAll();
}
