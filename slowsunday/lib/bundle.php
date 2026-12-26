<?php
require_once __DIR__ . '/store.php';

/**
 * The source tag a bundle checkout was opened from, or '' when it is missing or not a tag.
 */
function slowsunday_bundle_from(mixed $from): string
{
    return is_string($from) && preg_match('/^[A-Za-z0-9_-]{1,30}\z/', $from) === 1 ? $from : '';
}

function slowsunday_bundle_checkout_params(string $from = '', string $ref = ''): array
{
    $meta = ['bundle' => SLOWSUNDAY_BUNDLE['id'], 'environment' => current_environment()];
    if ($from !== '') {
        $meta['from'] = $from;
    }
    if (slowsunday_valid_ref($ref) !== null) {
        $meta['affiliate'] = $ref;
    }
    return [
        'mode' => 'payment',
        'line_items' => [[
            'quantity' => 1,
            'price_data' => [
                'currency' => 'cad',
                'unit_amount' => SLOWSUNDAY_BUNDLE['price_cents'],
                // Stripe sells as merchant of record only for products with an eligible tax code, here downloaded games kept for good.
                'product_data' => [
                    'name' => SLOWSUNDAY_BUNDLE['name'],
                    'description' => 'All four games: ' . slowsunday_bundle_game_names() . '.',
                    'tax_code' => 'txcd_10201000',
                ],
            ],
        ]],
        'customer_creation' => 'if_required',
        // Stripe is the seller and handles sales tax and VAT, and it always shows each buyer their own currency.
        'managed_payments' => ['enabled' => true],
        'metadata' => $meta,
        'payment_intent_data' => ['metadata' => $meta],
        'success_url' => slowsunday_site_url() . '/thanks/?bundle={CHECKOUT_SESSION_ID}',
        'cancel_url' => slowsunday_site_url() . '/#bundle',
    ];
}

/**
 * Opens a Stripe Checkout page for the bundle and remembers it, so the thanks page can ask about it.
 */
function slowsunday_create_bundle_checkout(PDO $pdo, string $from = '', string $ref = ''): string
{
    $session = slowsunday_stripe_call('create', slowsunday_bundle_checkout_params($from, $ref));
    $id = $session['id'] ?? null;
    $url = $session['url'] ?? null;
    if (!is_string($id) || !is_string($url)) {
        throw new SlowSundayUnavailable('Stripe gave no Checkout page');
    }

    // A bundle is bought from the website with no copy of a game behind it, so its checkout has no install.
    $pdo->prepare("INSERT INTO slowsunday_checkouts (environment, session_id, game, install_hash) VALUES (?, ?, ?, '')")
        ->execute([current_environment(), $id, SLOWSUNDAY_BUNDLE['id']]);

    return $url;
}

/**
 * The bundle's purchases from this session, one per game, or [] before it is recorded.
 *
 * @return array<int, array>
 */
function slowsunday_bundle_purchases(PDO $pdo, string $sessionId): array
{
    $stmt = $pdo->prepare('SELECT * FROM slowsunday_purchases WHERE session_id = ? AND environment = ? AND note = ? ORDER BY id');
    $stmt->execute([$sessionId, current_environment(), slowsunday_bundle_note()]);
    return $stmt->fetchAll();
}

/**
 * Records a paid bundle session once, as one purchase of each of its games for the buyer's email, and sends one receipt, however often the webhook and bundle-status call it.
 *
 * @return int|null the first of the bundle's purchase ids, or null when the session is not a paid bundle of this store in this environment
 */
function slowsunday_record_paid_bundle(PDO $pdo, array $session): ?int
{
    $env = current_environment();
    $sessionId = $session['id'] ?? null;
    if (!is_string($sessionId) || ($session['metadata']['bundle'] ?? null) !== SLOWSUNDAY_BUNDLE['id'] || ($session['metadata']['environment'] ?? null) !== $env) {
        return null;
    }
    if (($session['payment_status'] ?? null) !== 'paid') {
        return null;
    }
    if (!slowsunday_stripe_mode_matches($session)) {
        error_log("slowsunday: ignored paid bundle session $sessionId, whose live or test mode does not match the $env server");
        return null;
    }

    $given = $session['customer_details']['email'] ?? ($session['customer_email'] ?? null);
    $email = slowsunday_normalize_email($given);
    if ($email === null) {
        error_log("slowsunday: paid bundle session $sessionId has no usable email, so no receipt is sent");
    }
    $intent = $session['payment_intent'] ?? null;
    if (is_array($intent)) {
        $intent = $intent['id'] ?? null;
    }

    $rows = [];
    $params = [];
    foreach (slowsunday_bundle_split((int) ($session['amount_total'] ?? 0)) as $gameId => $share) {
        $rows[] = '(?, ?, ?, ?, ?, ?, ?, ?)';
        array_push(
            $params,
            $env,
            $gameId,
            $email ?? (is_string($given) ? mb_substr(trim($given), 0, 255) : ''),
            $sessionId,
            is_string($intent) ? $intent : null,
            $share,
            strtoupper((string) ($session['currency'] ?? 'cad')),
            slowsunday_bundle_note()
        );
    }
    // One statement adds all four rows or, when another caller already has, none, since each session and game is unique.
    $pdo->prepare(
        'INSERT IGNORE INTO slowsunday_purchases (environment, game, email, session_id, payment_intent, amount_minor, currency, note) VALUES ' . implode(', ', $rows)
    )->execute($params);

    $purchases = slowsunday_bundle_purchases($pdo, $sessionId);
    if ($purchases === []) {
        return null;
    }
    // A database still keyed on the session alone keeps only the first row, so recording fails until its key is changed and a retry adds the rest.
    if (count($purchases) !== count(SLOWSUNDAY_BUNDLE['games'])) {
        throw new RuntimeException("bundle session $sessionId has " . count($purchases) . ' of its purchases; run the uq_ssp_session_game ALTER TABLE');
    }
    $pdo->prepare("UPDATE slowsunday_checkouts SET status = 'paid' WHERE session_id = ? AND environment = ?")->execute([$sessionId, $env]);

    if ($purchases[0]['status'] === 'paid') {
        try {
            $affiliate = slowsunday_active_affiliate($pdo, $session['metadata']['affiliate'] ?? null);
            if ($affiliate !== null) {
                slowsunday_credit_affiliate($pdo, (int) $affiliate['id'], $sessionId, SLOWSUNDAY_BUNDLE['id'], $email ?? '');
            }
        } catch (Throwable $e) {
            error_log("slowsunday affiliate: bundle session $sessionId not credited: " . $e->getMessage());
        }
    }

    if ($email !== null) {
        slowsunday_send_bundle_receipt_once($pdo, $purchases);
    }
    return (int) $purchases[0]['id'];
}

/**
 * Claims the receipt on all of the bundle's purchases before sending, and gives the claim back on failure so the next call retries.
 */
function slowsunday_send_bundle_receipt_once(PDO $pdo, array $purchases): void
{
    $sessionId = (string) $purchases[0]['session_id'];
    $env = current_environment();
    $claim = $pdo->prepare('UPDATE slowsunday_purchases SET receipt_sent_at = NOW() WHERE session_id = ? AND environment = ? AND note = ? AND receipt_sent_at IS NULL');
    $claim->execute([$sessionId, $env, slowsunday_bundle_note()]);
    if ($claim->rowCount() === 0) {
        return;
    }
    if (!slowsunday_send_bundle_receipt($purchases)) {
        $pdo->prepare('UPDATE slowsunday_purchases SET receipt_sent_at = NULL WHERE session_id = ? AND environment = ? AND note = ?')
            ->execute([$sessionId, $env, slowsunday_bundle_note()]);
    }
}

/**
 * What the thanks page shows for a bundle's Checkout Session, asking Stripe first when the webhook has not come yet.
 *
 * @return string|null waiting, paid or refunded, or null when the session is not a bundle of this environment
 */
function slowsunday_bundle_status(PDO $pdo, string $sessionId): ?string
{
    $env = current_environment();
    $purchases = slowsunday_bundle_purchases($pdo, $sessionId);
    if (count($purchases) < count(SLOWSUNDAY_BUNDLE['games'])) {
        $stmt = $pdo->prepare('SELECT status FROM slowsunday_checkouts WHERE session_id = ? AND environment = ? AND game = ?');
        $stmt->execute([$sessionId, $env, SLOWSUNDAY_BUNDLE['id']]);
        $checkout = $stmt->fetchColumn();
        if ($checkout === false) {
            return null;
        }
        if ($checkout !== 'open') {
            return 'waiting';
        }
        try {
            $session = slowsunday_stripe_call('retrieve', $sessionId);
            if (($session['payment_status'] ?? null) === 'paid') {
                slowsunday_record_paid_bundle($pdo, $session);
            } elseif (($session['status'] ?? null) === 'expired') {
                $pdo->prepare("UPDATE slowsunday_checkouts SET status = 'expired' WHERE session_id = ? AND environment = ?")->execute([$sessionId, $env]);
            }
        } catch (SlowSundayUnavailable) {
            // The page asks again in a few seconds, and the webhook records the payment meanwhile.
        }
        $purchases = slowsunday_bundle_purchases($pdo, $sessionId);
        if (count($purchases) < count(SLOWSUNDAY_BUNDLE['games'])) {
            return 'waiting';
        }
    }
    foreach ($purchases as $purchase) {
        if ($purchase['status'] === 'paid') {
            return 'paid';
        }
    }
    return 'refunded';
}
