<?php
// Premium keys bought in bulk by an organisation: the price per key, Stripe's one-time checkout, the keys a paid order makes, and sending them on.

require_once __DIR__ . '/../../premium_stripe.php';
require_once __DIR__ . '/../../rate_limit_helper.php';
require_once __DIR__ . '/partner_mail.php';
require_once __DIR__ . '/partners.php';

/** The most keys one order can buy. */
const KEY_ORDER_MAX_QUANTITY = 1000;

/** Months of Premium each key gives, from the day it is entered. */
const KEY_ORDER_MONTHS = 12;

/** Years a key that hasn't been entered stays valid after the order is paid. */
const KEY_ORDER_VALID_YEARS = 2;

/** The price per key in CAD before tax, by order size: [fewest keys, most keys or null for no limit, price]. */
function key_order_price_tiers(): array
{
    return [
        [1, 9, 150.0],
        [10, 49, 135.0],
        [50, null, 120.0],
    ];
}

/** The price per key for an order of $quantity keys. */
function key_order_unit_price(int $quantity): float
{
    foreach (key_order_price_tiers() as [$min, $max, $price]) {
        if ($quantity >= $min && ($max === null || $quantity <= $max)) {
            return $price;
        }
    }
    return key_order_price_tiers()[0][2];
}

/** A quantity from a form, kept between 1 and the most one order can buy. */
function key_order_quantity(mixed $value): int
{
    $quantity = is_numeric($value) ? (int) $value : 1;
    return max(1, min(KEY_ORDER_MAX_QUANTITY, $quantity));
}

/** An organisation name from a form, trimmed to what key_orders.organisation holds, or '' when it is too short to name anyone. */
function key_order_organisation(?string $value): string
{
    $name = trim(preg_replace('/\s+/u', ' ', (string) $value));
    return mb_strlen($name) >= 2 ? mb_substr($name, 0, 150) : '';
}

/** The organisation an account buys for: the partner it is linked to, or the name on its last order. */
function key_order_default_organisation(PDO $pdo, int $userId, ?array $partner): string
{
    if ($partner !== null) {
        return (string) $partner['name'];
    }
    $stmt = $pdo->prepare('SELECT organisation FROM key_orders WHERE user_id = ? AND environment = ? ORDER BY created_at DESC, id DESC LIMIT 1');
    $stmt->execute([$userId, current_environment()]);
    return (string) ($stmt->fetchColumn() ?: '');
}

/** The Stripe Checkout settings for an order row: one line of N keys, paid once, with Stripe as the seller that adds the tax. */
function key_order_checkout_params(array $order, string $email): array
{
    $meta = [
        'argo_product' => 'premium_keys',
        'argo_key_order' => (string) $order['id'],
        'argo_user_id' => (string) $order['user_id'],
        'environment' => current_environment(),
    ];
    $params = [
        'mode' => 'payment',
        'line_items' => [[
            'quantity' => (int) $order['quantity'],
            'price_data' => [
                'currency' => 'cad',
                'unit_amount' => premium_stripe_minor((float) $order['unit_price'], 'CAD'),
                'product_data' => [
                    'name' => 'Argo Books Premium key, 12 months',
                    'description' => 'Each key gives one person 12 months of Argo Books Premium, from the day they enter it.',
                    // Stripe sells as merchant of record only for products with an eligible tax code, the same one Premium uses.
                    'tax_code' => PREMIUM_STRIPE_TAX_CODE,
                ],
            ],
        ]],
        'customer_creation' => 'if_required',
        'managed_payments' => ['enabled' => true],
        'client_reference_id' => (string) $order['user_id'],
        'metadata' => $meta,
        'payment_intent_data' => ['metadata' => $meta],
        'success_url' => site_url('pricing/keys/') . '?session_id={CHECKOUT_SESSION_ID}',
        'cancel_url' => site_url('pricing/keys/'),
    ];
    if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $params['customer_email'] = $email;
    }
    return $params;
}

/** Opens an order and its Stripe checkout, and returns the address of Stripe's page; throws PremiumStripeUnavailable when Stripe can't be reached. */
function key_order_start(PDO $pdo, int $userId, string $email, string $organisation, int $quantity, ?int $partnerId): string
{
    $quantity = key_order_quantity($quantity);
    $unit = key_order_unit_price($quantity);
    $pdo->prepare("
        INSERT INTO key_orders (user_id, organisation, partner_id, quantity, unit_price, total, status, environment, created_at)
        VALUES (?, ?, ?, ?, ?, ?, 'open', ?, NOW())
    ")->execute([$userId, $organisation, $partnerId, $quantity, $unit, round($unit * $quantity, 2), current_environment()]);
    $orderId = (int) $pdo->lastInsertId();

    $session = premium_stripe('checkout.create', key_order_checkout_params([
        'id' => $orderId, 'user_id' => $userId, 'quantity' => $quantity, 'unit_price' => $unit,
    ], $email));
    $pdo->prepare('UPDATE key_orders SET stripe_session_id = ? WHERE id = ? AND environment = ?')
        ->execute([(string) ($session['id'] ?? ''), $orderId, current_environment()]);
    return (string) $session['url'];
}

function key_order_by_id(PDO $pdo, int $orderId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM key_orders WHERE id = ? AND environment = ? LIMIT 1');
    $stmt->execute([$orderId, current_environment()]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/**
 * Makes the keys a paid Stripe session bought and returns its order, or null when the session isn't a paid key order of this environment.
 * The success page and Stripe's notice both call it, and an order already paid is returned as it is, so its keys are made once.
 */
function key_order_fulfil(PDO $pdo, array $session): ?array
{
    $meta = $session['metadata'] ?? [];
    $orderId = $meta['argo_key_order'] ?? null;
    if (($meta['argo_product'] ?? '') !== 'premium_keys'
        || ($meta['environment'] ?? '') !== current_environment()
        || !premium_stripe_mode_matches($session)
        || ($session['mode'] ?? '') !== 'payment'
        || ($session['payment_status'] ?? '') !== 'paid'
        || !is_string($orderId) || !ctype_digit($orderId)) {
        return null;
    }

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT * FROM key_orders WHERE id = ? AND environment = ? FOR UPDATE');
        $stmt->execute([(int) $orderId, current_environment()]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($order === false || (string) $order['stripe_session_id'] !== (string) ($session['id'] ?? '')) {
            $pdo->rollBack();
            return null;
        }
        if ($order['status'] !== 'open') {
            $pdo->commit();
            return $order;
        }

        $redeemBy = (string) $pdo->query('SELECT NOW() + INTERVAL ' . KEY_ORDER_VALID_YEARS . ' YEAR')->fetchColumn();
        $note = 'Bulk key order ' . $order['id'] . ' for ' . $order['organisation'];
        $insertKey = $pdo->prepare("
            INSERT INTO premium_subscription_keys (subscription_key, email, duration_months, plan_tier, notes, redeem_by)
            VALUES (?, NULL, ?, 'premium', ?, ?)
        ");
        $insertOrderKey = $pdo->prepare('INSERT INTO key_order_keys (order_id, subscription_key) VALUES (?, ?)');
        for ($i = 0; $i < (int) $order['quantity']; $i++) {
            $key = generate_license_key('premium');
            $insertKey->execute([$key, KEY_ORDER_MONTHS, $note, $redeemBy]);
            $insertOrderKey->execute([$order['id'], $key]);
        }
        $pdo->prepare("UPDATE key_orders SET status = 'paid', paid_at = NOW(), stripe_payment_intent = ? WHERE id = ?")
            ->execute([premium_stripe_id($session['payment_intent'] ?? '') ?: null, $order['id']]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
    return key_order_by_id($pdo, (int) $orderId);
}

/** Turns off the keys of a key order Stripe refunded in full that nobody has entered yet; a key already in use keeps its year. */
function key_order_record_refund(PDO $pdo, array $charge): void
{
    $paymentIntent = premium_stripe_id($charge['payment_intent'] ?? '');
    if ($paymentIntent === '' || !premium_stripe_mode_matches($charge) || (int) ($charge['amount_refunded'] ?? 0) < (int) ($charge['amount'] ?? 1)) {
        return;
    }
    $stmt = $pdo->prepare("SELECT id FROM key_orders WHERE stripe_payment_intent = ? AND environment = ? AND status = 'paid' LIMIT 1");
    $stmt->execute([$paymentIntent, current_environment()]);
    $orderId = $stmt->fetchColumn();
    if ($orderId === false) {
        return;
    }
    $pdo->prepare("UPDATE key_orders SET status = 'refunded' WHERE id = ?")->execute([$orderId]);
    $pdo->prepare("
        UPDATE premium_subscription_keys k JOIN key_order_keys ok ON ok.subscription_key = k.subscription_key
        SET k.disabled_at = NOW(), k.disabled_reason = 'Key order refunded'
        WHERE ok.order_id = ? AND k.redeemed_at IS NULL AND k.disabled_at IS NULL
    ")->execute([$orderId]);
}

/** An account's paid and refunded orders, newest first. */
function key_orders_for_user(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare("SELECT * FROM key_orders WHERE user_id = ? AND environment = ? AND status IN ('paid', 'refunded') ORDER BY paid_at DESC, id DESC");
    $stmt->execute([$userId, current_environment()]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/** Every key an account's orders made, newest order first, with whether each is in use, when its year ends and whether it ran out unentered. */
function key_order_keys_for_user(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare("
        SELECT ok.id, ok.order_id, ok.subscription_key, ok.sent_to, ok.sent_at, ok.sent_count,
            o.organisation, o.paid_at, k.redeemed_at, k.redeem_by, k.disabled_at, s.end_date AS year_ends_at,
            (k.redeemed_at IS NULL AND k.redeem_by IS NOT NULL AND k.redeem_by <= NOW()) AS ran_out
        FROM key_order_keys ok
        JOIN key_orders o ON o.id = ok.order_id
        JOIN premium_subscription_keys k ON k.subscription_key = ok.subscription_key
        LEFT JOIN premium_subscriptions s ON s.subscription_id = k.subscription_id
        WHERE o.user_id = ? AND o.environment = ? AND o.status IN ('paid', 'refunded')
        ORDER BY o.paid_at DESC, ok.id
    ");
    $stmt->execute([$userId, current_environment()]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/** One key's row as the table shows it: ['key' => not_sent|sent|in_use|expired|off, 'label', 'pill', 'ends', 'can_send']. */
function key_order_key_state(array $row): array
{
    if ($row['disabled_at'] !== null) {
        return ['key' => 'off', 'label' => 'Turned off', 'pill' => 'pk-pill-red', 'ends' => 'Not available', 'can_send' => false];
    }
    if ($row['redeemed_at'] !== null) {
        $ends = $row['year_ends_at'] ? date('j F Y', strtotime($row['year_ends_at'])) : 'In use';
        return ['key' => 'in_use', 'label' => 'In use', 'pill' => 'pk-pill-green', 'ends' => $ends, 'can_send' => false];
    }
    if ((int) $row['ran_out'] === 1) {
        return ['key' => 'expired', 'label' => 'Expired', 'pill' => 'pk-pill-amber', 'ends' => 'Not entered in time', 'can_send' => false];
    }
    if ($row['sent_at'] !== null) {
        return ['key' => 'sent', 'label' => 'Sent ' . date('j M', strtotime($row['sent_at'])), 'pill' => 'pk-pill-blue', 'ends' => 'Starts when the key is entered', 'can_send' => true];
    }
    return ['key' => 'not_sent', 'label' => 'Not sent', 'pill' => '', 'ends' => 'Starts when the key is entered', 'can_send' => true];
}

/** A key with all but its last four characters hidden, as the table shows it. */
function key_order_mask(string $key): string
{
    return 'XXXX-XXXX-XXXX-XXXX-' . substr($key, -4);
}

/** The email that carries a bought key to the person it is for, as [subject, html]. */
function key_order_key_email(string $organisation, string $key, ?string $redeemBy): array
{
    $org = partner_e($organisation);
    $body = '<h1>12 months of Argo Books Premium</h1>'
        . "<p>{$org} has sent you a key for 12 months of Argo Books Premium. Your year starts the day you enter it.</p>"
        . '<div class="license-key">' . partner_e($key) . '</div>'
        . '<h2>Enter it in four clicks</h2>'
        . partner_key_steps_html()
        . '<p>When the 12 months end, Argo Books moves to the free plan unless you choose Premium. Nothing is charged, because we never asked for a card.</p>'
        . ($redeemBy !== null ? '<p class="text-muted">Enter the key by ' . partner_e(date('j F Y', strtotime($redeemBy))) . ', after which it stops working.</p>' : '');
    $footer = "You get this email because {$org} sent you an Argo Books Premium key. Reply to it to reach {$org}.<br>" . PARTNER_MAIL_ADDRESS;
    return ["Your Argo Books Premium key from {$organisation}", partner_email_layout('Your Premium key', $body, $footer, 'Your year of Premium starts when you enter the key.')];
}

/**
 * Sends one of an account's keys to an address, or again to the address it went to, and returns null or the reason it wasn't sent.
 * The address is kept as the key's contact email, so the app doesn't ask the person for one when they enter it.
 */
function key_order_send(PDO $pdo, int $userId, int $keyRowId, ?string $email, string $replyTo): ?string
{
    $row = null;
    foreach (key_order_keys_for_user($pdo, $userId) as $candidate) {
        if ((int) $candidate['id'] === $keyRowId) {
            $row = $candidate;
            break;
        }
    }
    if ($row === null) {
        return "That key isn't one of yours.";
    }
    if (!key_order_key_state($row)['can_send']) {
        return "That key can't be sent any more.";
    }
    $email = strtolower(trim($email ?? (string) $row['sent_to']));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
        return 'Enter a valid email address.';
    }
    if (rate_limit_hit('key_order_email', (string) $userId)) {
        return 'You have sent a lot of keys today. Please try again in ' . rate_limit_wait_phrase('key_order_email') . ', or download them as a spreadsheet.';
    }
    $redeemBy = $pdo->prepare('SELECT redeem_by FROM premium_subscription_keys WHERE subscription_key = ?');
    $redeemBy->execute([$row['subscription_key']]);
    [$subject, $html] = key_order_key_email((string) $row['organisation'], (string) $row['subscription_key'], $redeemBy->fetchColumn() ?: null);
    $opts = filter_var($replyTo, FILTER_VALIDATE_EMAIL) ? ['replyTo' => $replyTo] : [];
    if (!partner_mail($email, $subject, $html, $opts)) {
        return "The email didn't go out. Please try again in a few minutes.";
    }
    $pdo->prepare('UPDATE key_order_keys SET sent_to = ?, sent_at = NOW(), sent_count = LEAST(sent_count + 1, 255) WHERE id = ?')
        ->execute([$email, $row['id']]);
    $pdo->prepare("
        UPDATE premium_subscription_keys SET customer_email = ?, customer_email_source = 'key_order', customer_email_captured_at = NOW()
        WHERE subscription_key = ? AND redeemed_at IS NULL
    ")->execute([$email, $row['subscription_key']]);
    return null;
}

/** The keys as a spreadsheet with the full keys, for the account that bought them. */
function key_order_csv(array $rows): string
{
    $out = fopen('php://temp', 'r+');
    fputcsv($out, ['Key', 'Sent to', 'Sent on', 'Status', 'Free year ends', 'Enter by', 'Order', 'Bought on'], ',', '"', '');
    foreach ($rows as $row) {
        $state = key_order_key_state($row);
        $cells = [
            $row['subscription_key'],
            (string) $row['sent_to'],
            $row['sent_at'] ? date('Y-m-d', strtotime($row['sent_at'])) : '',
            $state['key'] === 'sent' ? 'Sent' : $state['label'],
            $state['key'] === 'in_use' ? $state['ends'] : '',
            $row['redeem_by'] && $row['redeemed_at'] === null ? date('Y-m-d', strtotime($row['redeem_by'])) : '',
            (string) $row['order_id'],
            $row['paid_at'] ? date('Y-m-d', strtotime($row['paid_at'])) : '',
        ];
        // A spreadsheet runs a cell that starts with one of these as a formula.
        $cells = array_map(fn($cell) => preg_match('/^[=+\-@\t\r]/', (string) $cell) ? "'" . $cell : (string) $cell, $cells);
        fputcsv($out, $cells, ',', '"', '');
    }
    rewind($out);
    $csv = stream_get_contents($out);
    fclose($out);
    return $csv;
}
