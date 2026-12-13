<?php
require_once __DIR__ . '/steam_txn.php';
require_once __DIR__ . '/../../slowsunday/lib/stripe.php';
require_once __DIR__ . '/../../slowsunday/lib/games.php';
require_once __DIR__ . '/../../slowsunday/lib/store.php';
require_once __DIR__ . '/../../rate_limit_helper.php';

const PIXELTWIN_WEB_PRICE_CENTS = 299;

function pixeltwin_web_checkout_params(int $orderId): array
{
    $meta = ['pixeltwin_order' => (string) $orderId, 'environment' => current_environment()];
    return [
        'mode' => 'payment',
        'line_items' => [[
            'quantity' => 1,
            'price_data' => [
                'currency' => 'cad',
                'unit_amount' => PIXELTWIN_WEB_PRICE_CENTS,
                // Stripe sells as merchant of record only for products with an eligible tax code, here a digital item delivered at once.
                'product_data' => ['name' => PIXELTWIN_ITEM_DESCRIPTION, 'tax_code' => 'txcd_10201000'],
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
    if ($stmt->rowCount() === 1) {
        return true;
    }

    $check = $pdo->prepare("SELECT 1 FROM pixeltwin_orders WHERE id = ? AND environment = ? AND paid_at IS NOT NULL AND stripe_session_id = ?");
    $check->execute([(int) $orderId, current_environment(), $sessionId]);
    return $check->fetchColumn() !== false;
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
    ]];
}

function pixeltwin_buy_web(PDO $pdo, string $player, int $orderId): array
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

    try {
        $created = slowsunday_stripe_call('create', pixeltwin_web_checkout_params($orderId));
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
        return pixeltwin_buy_web($pdo, $player, (int) $order['id']);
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
