<?php
require_once __DIR__ . '/steam_txn.php';
require_once __DIR__ . '/../../slowsunday/lib/stripe.php';
require_once __DIR__ . '/../../slowsunday/lib/games.php';
require_once __DIR__ . '/../../slowsunday/lib/store.php';
require_once __DIR__ . '/../../rate_limit_helper.php';

const PIXELTWIN_WEB_PRICE_CENTS = 299;
const PIXELTWIN_WEB_PACK_CENTS = 699;
const PIXELTWIN_PACK_SIZE = 3;
const PIXELTWIN_PACK_DESCRIPTION = 'Pixel Twin photo pets, pack of 3 (3 tries each)';

function pixeltwin_web_checkout_params(int $orderId, bool $pack = false): array
{
    $meta = ['pixeltwin_order' => (string) $orderId, 'environment' => current_environment()];
    if ($pack) {
        $meta['pixeltwin_pack'] = (string) PIXELTWIN_PACK_SIZE;
    }
    return [
        'mode' => 'payment',
        'line_items' => [[
            'quantity' => 1,
            'price_data' => [
                'currency' => 'cad',
                'unit_amount' => $pack ? PIXELTWIN_WEB_PACK_CENTS : PIXELTWIN_WEB_PRICE_CENTS,
                // Stripe sells as merchant of record only for products with an eligible tax code, here a digital item delivered at once.
                'product_data' => ['name' => $pack ? PIXELTWIN_PACK_DESCRIPTION : PIXELTWIN_ITEM_DESCRIPTION, 'tax_code' => 'txcd_10201000'],
            ],
        ]],
        'customer_creation' => 'if_required',
        // Stripe is the seller and handles sales tax and VAT, and it always shows each buyer their own currency.
        'managed_payments' => ['enabled' => true],
        'metadata' => $meta,
        'payment_intent_data' => ['metadata' => $meta],
        'success_url' => slowsunday_site_url() . '/thanks/pet/',
        'cancel_url' => slowsunday_site_url() . '/pixel-twin/',
    ];
}

// True when this session's order is paid by it, including an order that has moved on since.
function pixeltwin_record_stripe_payment(PDO $pdo, array $session): bool
{
    $meta = $session['metadata'] ?? [];
    $sessionId = $session['id'] ?? null;
    $orderId = $meta['pixeltwin_order'] ?? null;
    if (($meta['environment'] ?? null) !== current_environment()
        || ($session['payment_status'] ?? null) !== 'paid'
        || !slowsunday_stripe_mode_matches($session)
        || !is_string($sessionId) || !is_string($orderId) || !ctype_digit($orderId)) {
        return false;
    }

    $email = slowsunday_normalize_email($session['customer_details']['email'] ?? null);
    if ($email === null) {
        error_log("pixeltwin: paid session $sessionId has no usable email");
    }
    $currency = is_string($session['currency'] ?? null) && preg_match('/^[A-Za-z]{3}\z/', $session['currency']) ? strtoupper($session['currency']) : null;
    $amount = is_int($session['amount_total'] ?? null) ? $session['amount_total'] : null;

    $stmt = $pdo->prepare(
        "UPDATE pixeltwin_orders SET status = 'paid', tries_left = ?, paid_at = NOW(), last_used_at = NOW(), email = ?, currency = ?, amount_cents = ?
         WHERE id = ? AND environment = ? AND status = 'paying' AND stripe_session_id = ?"
    );
    $stmt->execute([PIXELTWIN_TRIES_PER_PURCHASE, $email, $currency, $amount, (int) $orderId, current_environment(), $sessionId]);
    $paid = $stmt->rowCount() === 1;
    if (!$paid) {
        $check = $pdo->prepare("SELECT 1 FROM pixeltwin_orders WHERE id = ? AND environment = ? AND paid_at IS NOT NULL AND stripe_session_id = ?");
        $check->execute([(int) $orderId, current_environment(), $sessionId]);
        $paid = $check->fetchColumn() !== false;
    }
    if ($paid && ($meta['pixeltwin_pack'] ?? null) === (string) PIXELTWIN_PACK_SIZE) {
        pixeltwin_grant_pack_credits($pdo, (int) $orderId);
    }
    return $paid;
}

// The order that paid for a pack is its first pet, so the pack leaves one credit for each of the others.
function pixeltwin_grant_pack_credits(PDO $pdo, int $orderId): void
{
    $grant = $pdo->prepare(
        'INSERT IGNORE INTO pixeltwin_credits (environment, steam_id, email, pack_order_id, slot)
         SELECT environment, steam_id, email, id, ? FROM pixeltwin_orders WHERE id = ? AND environment = ?'
    );
    for ($slot = 1; $slot < PIXELTWIN_PACK_SIZE; $slot++) {
        $grant->execute([$slot, $orderId, current_environment()]);
    }
}

/** The photo pets this website player has left to make from the packs they bought. */
function pixeltwin_web_credits(PDO $pdo, string $player): int
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM pixeltwin_credits WHERE environment = ? AND steam_id = ? AND used_by_order_id IS NULL AND refunded_at IS NULL');
    $stmt->execute([current_environment(), $player]);
    return (int) $stmt->fetchColumn();
}

// True when a pet left from a pack paid for the order, which then needs no payment page.
function pixeltwin_spend_credit(PDO $pdo, string $player, int $orderId): bool
{
    $own = !$pdo->inTransaction();
    $own && $pdo->beginTransaction();
    try {
        // Locking the credit stops two orders bought at once from both spending it.
        $find = $pdo->prepare(
            'SELECT id, email FROM pixeltwin_credits WHERE environment = ? AND steam_id = ? AND used_by_order_id IS NULL AND refunded_at IS NULL ORDER BY id LIMIT 1 FOR UPDATE'
        );
        $find->execute([current_environment(), $player]);
        $credit = $find->fetch();
        $spent = false;
        if ($credit !== false) {
            $pay = $pdo->prepare(
                "UPDATE pixeltwin_orders SET status = 'paid', tries_left = ?, paid_at = NOW(), last_used_at = NOW(), email = ?
                 WHERE id = ? AND environment = ? AND steam_id = ? AND status = 'checked'"
            );
            $pay->execute([PIXELTWIN_TRIES_PER_PURCHASE, $credit['email'], $orderId, current_environment(), $player]);
            if ($pay->rowCount() === 1) {
                $pdo->prepare('UPDATE pixeltwin_credits SET used_by_order_id = ?, used_at = NOW() WHERE id = ?')->execute([$orderId, $credit['id']]);
                $spent = true;
            }
        }
        $own && $pdo->commit();
        return $spent;
    } catch (Throwable $e) {
        $own && $pdo->inTransaction() && $pdo->rollBack();
        throw $e;
    }
}

// A full refund ends the order's unused tries, and a pet already drawn or kept stays the player's.
function pixeltwin_record_stripe_refund(PDO $pdo, array $charge): void
{
    $meta = $charge['metadata'] ?? [];
    $orderId = $meta['pixeltwin_order'] ?? null;
    if (($meta['environment'] ?? null) !== current_environment()
        || ($charge['refunded'] ?? false) !== true
        || !slowsunday_stripe_mode_matches($charge)
        || !is_string($orderId) || !ctype_digit($orderId)) {
        return;
    }
    // A paid order loses its failed-draw note too, so the game stops asking the player to try again.
    $pdo->prepare("UPDATE pixeltwin_orders SET tries_left = 0, refunded_at = COALESCE(refunded_at, NOW()), error_code = IF(status = 'paid', NULL, error_code) WHERE id = ? AND environment = ?")
        ->execute([(int) $orderId, current_environment()]);
    // A refunded pack takes back the pets not made yet, and the unused tries of the ones made from it.
    $pdo->prepare('UPDATE pixeltwin_credits SET refunded_at = COALESCE(refunded_at, NOW()) WHERE pack_order_id = ? AND environment = ? AND used_by_order_id IS NULL')
        ->execute([(int) $orderId, current_environment()]);
    $pdo->prepare(
        "UPDATE pixeltwin_orders o JOIN pixeltwin_credits c ON c.used_by_order_id = o.id
         SET o.tries_left = 0, o.refunded_at = COALESCE(o.refunded_at, NOW()), o.error_code = IF(o.status = 'paid', NULL, o.error_code)
         WHERE c.pack_order_id = ? AND c.environment = ?"
    )->execute([(int) $orderId, current_environment()]);
}

// Null when the order has no Checkout Session or Stripe could not be asked.
function pixeltwin_stripe_session(array $order): ?array
{
    if (!is_string($order['stripe_session_id'] ?? null) || $order['stripe_session_id'] === '') {
        return null;
    }
    try {
        return slowsunday_stripe_call('retrieve', $order['stripe_session_id']);
    } catch (SlowSundayUnavailable) {
        return null;
    }
}

// 'paid' once recorded, 'open', 'expired', or null when Stripe could not tell.
function pixeltwin_stripe_state(PDO $pdo, array $order): ?string
{
    return pixeltwin_state_of_session($pdo, pixeltwin_stripe_session($order));
}

function pixeltwin_state_of_session(PDO $pdo, ?array $session): ?string
{
    if ($session === null) {
        return null;
    }
    if (($session['payment_status'] ?? null) === 'paid') {
        return pixeltwin_record_stripe_payment($pdo, $session) ? 'paid' : null;
    }
    return match ($session['status'] ?? null) {
        'expired' => 'expired',
        'open', 'complete' => 'open',
        default => null,
    };
}

function pixeltwin_free_web_order(PDO $pdo, array $order): void
{
    $pdo->prepare("UPDATE pixeltwin_orders SET status = 'checked', stripe_session_id = NULL WHERE id = ? AND environment = ? AND status = 'paying' AND stripe_session_id <=> ?")
        ->execute([(int) $order['id'], current_environment(), $order['stripe_session_id']]);
}

function pixeltwin_web_state(PDO $pdo, string $player, int $orderId): array
{
    $row = pixeltwin_order_for($pdo, $orderId, $player);
    return ['status' => 200, 'body' => [
        'success' => true, 'status' => $row['status'], 'order' => pixeltwin_order_public($row),
        'credits' => pixeltwin_web_credits($pdo, $player),
    ]];
}

function pixeltwin_buy_web(PDO $pdo, string $player, int $orderId, bool $pack = false): array
{
    $stripeError = pixeltwin_purchase_error(502, "We couldn't open the payment page. Please try again in a minute.", 'STRIPE_ERROR');
    $order = pixeltwin_order_for($pdo, $orderId, $player);
    if ($order === null) {
        return pixeltwin_purchase_error(404, 'That order was not found', 'ORDER_NOT_FOUND');
    }
    pixeltwin_touch_order($pdo, $orderId);

    if ($order['status'] === 'paid') {
        return pixeltwin_web_state($pdo, $player, $orderId);
    }
    if ($order['status'] === 'paying') {
        return pixeltwin_resume_web_payment($pdo, $player, $order) ?? $stripeError;
    }
    if ($order['status'] !== 'checked') {
        return pixeltwin_purchase_error(409, 'That order cannot be bought right now', 'ORDER_STATE');
    }
    if (pixeltwin_spend_credit($pdo, $player, $orderId)) {
        return pixeltwin_web_state($pdo, $player, $orderId);
    }

    try {
        $created = slowsunday_stripe_call('create', pixeltwin_web_checkout_params($orderId, $pack));
    } catch (SlowSundayUnavailable) {
        return $stripeError;
    }
    $sessionId = $created['id'] ?? null;
    $url = $created['url'] ?? null;
    if (!is_string($sessionId) || !is_string($url)) {
        return $stripeError;
    }

    $claim = $pdo->prepare("UPDATE pixeltwin_orders SET status = 'paying', stripe_session_id = ? WHERE id = ? AND environment = ? AND status = 'checked'");
    $claim->execute([$sessionId, $orderId, current_environment()]);
    if ($claim->rowCount() === 1) {
        return ['status' => 200, 'body' => ['success' => true, 'status' => 'paying', 'checkoutUrl' => $url]];
    }

    // Another call took the order first, so this extra page is closed and the winner's page is returned.
    try {
        slowsunday_stripe_call('expire', $sessionId);
    } catch (SlowSundayUnavailable) {
        error_log("pixeltwin: could not expire the extra Checkout Session $sessionId");
    }
    $current = pixeltwin_order_for($pdo, $orderId, $player);
    if ($current === null || $current['status'] === 'checked') {
        return pixeltwin_purchase_error(409, 'That order cannot be bought right now', 'ORDER_STATE');
    }
    if ($current['status'] === 'paid') {
        return pixeltwin_web_state($pdo, $player, $orderId);
    }
    return pixeltwin_resume_web_payment($pdo, $player, $current) ?? $stripeError;
}

// Null when Stripe could not tell, else the answer for an order that already has a Checkout page.
function pixeltwin_resume_web_payment(PDO $pdo, string $player, array $order): ?array
{
    $session = pixeltwin_stripe_session($order);
    $state = pixeltwin_state_of_session($pdo, $session);
    if ($state === 'paid') {
        return pixeltwin_web_state($pdo, $player, (int) $order['id']);
    }
    if ($state === 'open' && is_string($session['url'] ?? null)) {
        return ['status' => 200, 'body' => ['success' => true, 'status' => 'paying', 'checkoutUrl' => $session['url']]];
    }
    if ($state === 'expired') {
        pixeltwin_free_web_order($pdo, $order);
        return pixeltwin_buy_web($pdo, $player, (int) $order['id'], ($session['metadata']['pixeltwin_pack'] ?? null) !== null);
    }
    return null;
}

// The website copy asks finalize every few seconds while the buyer pays, so those asks share the status polling budget.
function pixeltwin_finalize_limit_hit(string $player, mixed $authorized, string $ip): ?string
{
    $limits = pixeltwin_is_web_player($player) && $authorized === true
        ? ['pixeltwin_poll_steam' => $player]
        : ['pixeltwin_buy_steam' => $player, 'pixeltwin_buy_ip' => $ip];
    foreach ($limits as $name => $who) {
        if (rate_limit_hit($name, $who)) {
            return $name;
        }
    }
    return null;
}

function pixeltwin_finalize_web(PDO $pdo, string $player, int $orderId, bool $authorized): array
{
    $order = pixeltwin_order_for($pdo, $orderId, $player);
    if ($order === null) {
        return pixeltwin_purchase_error(404, 'That order was not found', 'ORDER_NOT_FOUND');
    }
    pixeltwin_touch_order($pdo, $orderId);

    if ($order['status'] === 'paid' || ($order['status'] === 'checked' && !$authorized)) {
        return pixeltwin_web_state($pdo, $player, $orderId);
    }
    if ($order['status'] !== 'paying') {
        return pixeltwin_purchase_error(409, 'That order cannot be finished right now', 'ORDER_STATE');
    }

    $stripeError = pixeltwin_purchase_error(502, "We couldn't reach the payment page. Please try again in a minute.", 'STRIPE_ERROR');
    $state = pixeltwin_stripe_state($pdo, $order);
    if ($state === null) {
        return $stripeError;
    }
    if ($state === 'expired' || ($state === 'open' && !$authorized)) {
        if ($state === 'open') {
            try {
                slowsunday_stripe_call('expire', $order['stripe_session_id']);
            } catch (SlowSundayUnavailable) {
                // The buyer may have paid just now, which makes the session complete and impossible to expire.
                return pixeltwin_stripe_state($pdo, $order) === 'paid' ? pixeltwin_web_state($pdo, $player, $orderId) : $stripeError;
            }
        }
        pixeltwin_free_web_order($pdo, $order);
    }
    return pixeltwin_web_state($pdo, $player, $orderId);
}
