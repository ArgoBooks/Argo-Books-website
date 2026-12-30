<?php
require_once __DIR__ . '/web_txn.php';
require_once __DIR__ . '/recovery.php';
require_once __DIR__ . '/../../slowsunday/lib/mail.php';

// No 0, O, 1 or I, so a code read aloud or copied by hand cannot be mistyped between them.
const PIXELTWIN_GIFT_ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
const PIXELTWIN_GIFT_CODE_LENGTH = 12;
const PIXELTWIN_GIFT_SIZES = [1, PIXELTWIN_PACK_SIZE];
const PIXELTWIN_GIFT_OPEN_DAYS = 2;
// A Stripe Checkout page closes 24 hours after it opens; the extra hour lets the last checks see Stripe's own answer.
const PIXELTWIN_GIFT_CHECKOUT_HOURS = 25;
const PIXELTWIN_GIFT_CHECKS_PER_RUN = 50;

function pixeltwin_gift_price_cents(int $pets): int
{
    return $pets === PIXELTWIN_PACK_SIZE ? PIXELTWIN_WEB_PACK_CENTS : PIXELTWIN_WEB_PRICE_CENTS;
}

function pixeltwin_gift_checkout_params(int $giftId, int $pets): array
{
    $meta = ['pixeltwin_gift' => (string) $giftId, 'environment' => current_environment()];
    return [
        'mode' => 'payment',
        'line_items' => [[
            'quantity' => 1,
            'price_data' => [
                'currency' => 'cad',
                'unit_amount' => pixeltwin_gift_price_cents($pets),
                // Stripe sells as merchant of record only for products with an eligible tax code, here a digital item delivered at once.
                'product_data' => [
                    'name' => $pets === 1 ? 'Pixel Twin photo pet gift (3 tries)' : 'Pixel Twin photo pet gift, pack of 3 (3 tries each)',
                    'tax_code' => 'txcd_10201000',
                ],
            ],
        ]],
        'customer_creation' => 'if_required',
        // Stripe is the seller and handles sales tax and VAT, and it always shows each buyer their own currency.
        'managed_payments' => ['enabled' => true],
        'metadata' => $meta,
        'payment_intent_data' => ['metadata' => $meta],
        'success_url' => slowsunday_site_url() . '/thanks/gift/?session={CHECKOUT_SESSION_ID}',
        'cancel_url' => slowsunday_site_url() . '/pixel-twin/',
    ];
}

/**
 * Opens a Stripe Checkout page for a gift of one or three photo pets and returns its address.
 */
function pixeltwin_create_gift_checkout(PDO $pdo, int $pets): string
{
    $pdo->prepare('INSERT INTO pixeltwin_gifts (environment, pets) VALUES (?, ?)')->execute([current_environment(), $pets]);
    $giftId = (int) $pdo->lastInsertId();
    try {
        $session = slowsunday_stripe_call('create', pixeltwin_gift_checkout_params($giftId, $pets));
    } catch (SlowSundayUnavailable $e) {
        $pdo->prepare("UPDATE pixeltwin_gifts SET status = 'expired' WHERE id = ?")->execute([$giftId]);
        throw $e;
    }
    $id = $session['id'] ?? null;
    $url = $session['url'] ?? null;
    if (!is_string($id) || !is_string($url)) {
        $pdo->prepare("UPDATE pixeltwin_gifts SET status = 'expired' WHERE id = ?")->execute([$giftId]);
        throw new SlowSundayUnavailable('Stripe gave no Checkout page');
    }
    $pdo->prepare('UPDATE pixeltwin_gifts SET stripe_session_id = ? WHERE id = ?')->execute([$id, $giftId]);
    return $url;
}

function pixeltwin_new_gift_code(): string
{
    $code = '';
    for ($i = 0; $i < PIXELTWIN_GIFT_CODE_LENGTH; $i++) {
        $code .= PIXELTWIN_GIFT_ALPHABET[random_int(0, strlen(PIXELTWIN_GIFT_ALPHABET) - 1)];
    }
    return $code;
}

function pixeltwin_format_gift_code(string $code): string
{
    return implode('-', str_split($code, 4));
}

/**
 * The code as stored, without dashes or spaces and in capitals, or null when it cannot be a gift code.
 */
function pixeltwin_normalize_gift_code(mixed $code): ?string
{
    if (!is_string($code)) {
        return null;
    }
    $code = strtoupper(preg_replace('/[\s\-]+/', '', $code));
    $letters = preg_quote(PIXELTWIN_GIFT_ALPHABET, '/');
    return preg_match('/^[' . $letters . ']{' . PIXELTWIN_GIFT_CODE_LENGTH . '}\z/', $code) === 1 ? $code : null;
}

/**
 * Records a paid gift once, gives it its code and emails the code to the buyer, however often the webhook, the thanks page and the cron call it.
 *
 * @return array|null the gift, or null when the session is not a paid gift of this environment
 */
function pixeltwin_record_gift_payment(PDO $pdo, array $session): ?array
{
    $meta = $session['metadata'] ?? [];
    $sessionId = $session['id'] ?? null;
    $giftId = $meta['pixeltwin_gift'] ?? null;
    if (($meta['environment'] ?? null) !== current_environment()
        || ($session['payment_status'] ?? null) !== 'paid'
        || !slowsunday_stripe_mode_matches($session)
        || !is_string($sessionId) || !is_string($giftId) || !ctype_digit($giftId)) {
        return null;
    }

    $email = slowsunday_normalize_email($session['customer_details']['email'] ?? null);
    $currency = is_string($session['currency'] ?? null) && preg_match('/^[A-Za-z]{3}\z/', $session['currency']) ? strtoupper($session['currency']) : null;
    $amount = is_int($session['amount_total'] ?? null) ? $session['amount_total'] : null;

    $pay = $pdo->prepare(
        "UPDATE pixeltwin_gifts SET status = 'paid', code = ?, email = ?, currency = ?, amount_cents = ?, paid_at = NOW()
         WHERE id = ? AND environment = ? AND status IN ('open','expired') AND stripe_session_id = ?"
    );
    for ($attempt = 0; $attempt < 5; $attempt++) {
        try {
            $pay->execute([pixeltwin_new_gift_code(), $email, $currency, $amount, (int) $giftId, current_environment(), $sessionId]);
            break;
        } catch (PDOException $e) {
            // A new code that matches an old one breaks the unique key, so the payment is recorded with another.
            if (($e->errorInfo[1] ?? null) !== 1062) {
                throw $e;
            }
        }
    }

    $gift = pixeltwin_gift_by_session($pdo, $sessionId);
    if ($gift === null || $gift['status'] !== 'paid') {
        return null;
    }
    pixeltwin_send_gift_email_once($pdo, $gift);
    return $gift;
}

function pixeltwin_gift_by_session(PDO $pdo, string $sessionId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM pixeltwin_gifts WHERE stripe_session_id = ? AND environment = ?');
    $stmt->execute([$sessionId, current_environment()]);
    $gift = $stmt->fetch();
    return $gift === false ? null : $gift;
}

/**
 * Claims the email before sending so two callers cannot both send, and gives the claim back on failure so the next call retries.
 */
function pixeltwin_send_gift_email_once(PDO $pdo, array $gift): void
{
    if ($gift['email'] === null || $gift['code'] === null) {
        return;
    }
    $claim = $pdo->prepare('UPDATE pixeltwin_gifts SET email_sent_at = NOW() WHERE id = ? AND email_sent_at IS NULL');
    $claim->execute([$gift['id']]);
    if ($claim->rowCount() !== 1) {
        return;
    }
    if (!pixeltwin_send_gift_email($gift)) {
        $pdo->prepare('UPDATE pixeltwin_gifts SET email_sent_at = NULL WHERE id = ?')->execute([$gift['id']]);
    }
}

function pixeltwin_send_gift_email(array $gift): bool
{
    $code = pixeltwin_format_gift_code((string) $gift['code']);
    $what = (int) $gift['pets'] === 1 ? 'a photo pet' : 'three photo pets';
    $page = slowsunday_site_url() . '/pixel-twin/';
    $how = 'Send this code to your friend. They download Pixel Twin for free from ' . $page
        . ', open Make a pet, choose Have a gift code? and type it in. Each photo pet comes with three tries.';

    $html = slowsunday_mail_html(
        '<p>Thank you for giving ' . $what . ' in Pixel Twin! Here is the gift code:</p>'
        . '<p style="font-size:28px;letter-spacing:4px;font-weight:bold;margin:16px 0;">' . slowsunday_h($code) . '</p>'
        . '<p>Send this code to your friend. They download Pixel Twin for free from <a href="' . slowsunday_h($page) . '" style="color:#8a5a2b;">'
        . slowsunday_h(preg_replace('#^https?://#', '', $page)) . '</a>, open Make a pet, choose <strong>Have a gift code?</strong> and type it in. Each photo pet comes with three tries.</p>'
        . '<p>Stripe has emailed your receipt. If anything is not right, just reply to this email.</p>'
    );
    $text = "Thank you for giving $what in Pixel Twin! Here is the gift code:\n\n$code\n\n$how\n\n"
        . "Stripe has emailed your receipt. If anything is not right, just reply to this email.\n\nSlow Sunday Games\n" . slowsunday_site_url() . "\n";

    return slowsunday_send_mail((string) $gift['email'], 'Your Pixel Twin gift code: ' . $code, $html, $text, ['kind' => 'gift code']);
}

/**
 * What the thanks page shows for a Checkout Session: the gift once it is paid, asking Stripe first when the webhook has not come yet.
 *
 * @return array{status:string, code?:string, pets?:int}|null null when the session is not a gift of this environment
 */
function pixeltwin_gift_for_thanks(PDO $pdo, string $sessionId): ?array
{
    $gift = pixeltwin_gift_by_session($pdo, $sessionId);
    if ($gift === null) {
        return null;
    }
    if ($gift['status'] !== 'paid') {
        try {
            $gift = pixeltwin_record_gift_payment($pdo, slowsunday_stripe_call('retrieve', $sessionId)) ?? $gift;
        } catch (SlowSundayUnavailable) {
            // The page asks again in a few seconds, and the webhook records the payment meanwhile.
        }
    }
    if ($gift['status'] !== 'paid') {
        return ['status' => 'waiting'];
    }
    if ($gift['refunded_at'] !== null) {
        return ['status' => 'refunded'];
    }
    return ['status' => 'paid', 'code' => pixeltwin_format_gift_code((string) $gift['code']), 'pets' => (int) $gift['pets']];
}

/**
 * A full refund cancels a gift not yet used, takes back the pets not made from it, and ends the unused tries of those that were.
 */
function pixeltwin_record_gift_refund(PDO $pdo, array $charge): void
{
    $meta = $charge['metadata'] ?? [];
    $giftId = $meta['pixeltwin_gift'] ?? null;
    if (($meta['environment'] ?? null) !== current_environment()
        || ($charge['refunded'] ?? false) !== true
        || !slowsunday_stripe_mode_matches($charge)
        || !is_string($giftId) || !ctype_digit($giftId)) {
        return;
    }
    $env = current_environment();
    $pdo->prepare('UPDATE pixeltwin_gifts SET refunded_at = COALESCE(refunded_at, NOW()) WHERE id = ? AND environment = ?')
        ->execute([(int) $giftId, $env]);
    $pdo->prepare('UPDATE pixeltwin_credits SET refunded_at = COALESCE(refunded_at, NOW()) WHERE gift_id = ? AND environment = ? AND used_by_order_id IS NULL')
        ->execute([(int) $giftId, $env]);
    $pdo->prepare(
        "UPDATE pixeltwin_orders o JOIN pixeltwin_credits c ON c.used_by_order_id = o.id
         SET o.tries_left = 0, o.refunded_at = COALESCE(o.refunded_at, NOW()), o.error_code = IF(o.status = 'paid', NULL, o.error_code)
         WHERE c.gift_id = ? AND c.environment = ?"
    )->execute([(int) $giftId, $env]);
}

/**
 * Adds a gift to this website player's photo pets, or brings a gift already added elsewhere over to this computer.
 *
 * @return array{result:string, pets:array, moved:int} result is added, already, moved, wrong or cancelled
 */
function pixeltwin_redeem_gift(PDO $pdo, string $player, string $code): array
{
    $env = current_environment();
    $answer = ['result' => 'wrong', 'pets' => [], 'moved' => 0];
    $own = !$pdo->inTransaction();
    $own && $pdo->beginTransaction();
    try {
        // Locking the gift stops two computers typing the same code at once from both adding it.
        $find = $pdo->prepare("SELECT * FROM pixeltwin_gifts WHERE environment = ? AND code = ? AND status = 'paid' FOR UPDATE");
        $find->execute([$env, $code]);
        $gift = $find->fetch();
        if ($gift === false) {
            $own && $pdo->commit();
            return $answer;
        }
        $giftId = (int) $gift['id'];
        if ($gift['refunded_at'] !== null) {
            $answer['result'] = 'cancelled';
        } elseif ($gift['redeemed_by'] === null) {
            $pdo->prepare('UPDATE pixeltwin_gifts SET redeemed_by = ?, redeemed_at = NOW() WHERE id = ?')->execute([$player, $giftId]);
            $grant = $pdo->prepare('INSERT IGNORE INTO pixeltwin_credits (environment, steam_id, email, gift_id, slot) VALUES (?, ?, NULL, ?, ?)');
            for ($slot = 0; $slot < (int) $gift['pets']; $slot++) {
                $grant->execute([$env, $player, $giftId, $slot]);
            }
            $answer['result'] = 'added';
        } elseif ($gift['redeemed_by'] === $player) {
            $answer['result'] = 'already';
        } else {
            // The gift carries no email, so typing its code again is how its pets follow the player to a new computer.
            $pdo->prepare('UPDATE pixeltwin_gifts SET redeemed_by = ? WHERE id = ?')->execute([$player, $giftId]);
            $pdo->prepare('UPDATE pixeltwin_credits SET steam_id = ? WHERE gift_id = ? AND environment = ? AND used_by_order_id IS NULL AND refunded_at IS NULL')
                ->execute([$player, $giftId, $env]);
            $move = $pdo->prepare(
                'UPDATE pixeltwin_orders o JOIN pixeltwin_credits c ON c.used_by_order_id = o.id SET o.steam_id = ?
                 WHERE c.gift_id = ? AND c.environment = ? AND o.environment = ? AND ' . PIXELTWIN_MOVABLE_ORDERS
            );
            $move->execute([$player, $giftId, $env, $env]);
            $answer['moved'] = $move->rowCount();
            $kept = $pdo->prepare(
                "SELECT o.id FROM pixeltwin_orders o JOIN pixeltwin_credits c ON c.used_by_order_id = o.id
                 WHERE c.gift_id = ? AND c.environment = ? AND o.environment = ? AND o.status = 'delivered' ORDER BY o.id"
            );
            $kept->execute([$giftId, $env, $env]);
            $answer['pets'] = pixeltwin_kept_pets_of($kept->fetchAll(PDO::FETCH_COLUMN));
            $answer['result'] = 'moved';
        }
        $own && $pdo->commit();
        return $answer;
    } catch (Throwable $e) {
        $own && $pdo->inTransaction() && $pdo->rollBack();
        throw $e;
    }
}

/**
 * Asks Stripe about gift checkouts the webhook has not settled, oldest first and a capped number a run, so a code is still made and emailed when the webhook never arrives.
 *
 * @return array{recovered:int, expired:int, checked:int}
 */
function pixeltwin_settle_open_gifts(PDO $pdo): array
{
    $counts = ['recovered' => 0, 'expired' => 0, 'checked' => 0];
    $env = current_environment();
    $stale = $pdo->prepare("UPDATE pixeltwin_gifts SET status = 'expired' WHERE environment = ? AND status = 'open' AND stripe_session_id IS NULL AND created_at < NOW() - INTERVAL 1 HOUR");
    $stale->execute([$env]);
    $counts['expired'] += $stale->rowCount();

    // Stripe has closed these pages, and a payment made before it did is still recorded by the webhook or the thanks page, which accept an expired gift.
    $closed = $pdo->prepare("UPDATE pixeltwin_gifts SET status = 'expired' WHERE environment = ? AND status = 'open' AND created_at < NOW() - INTERVAL ? HOUR");
    $closed->execute([$env, PIXELTWIN_GIFT_CHECKOUT_HOURS]);
    $counts['expired'] += $closed->rowCount();

    $open = $pdo->prepare(
        "SELECT stripe_session_id FROM pixeltwin_gifts
         WHERE environment = ? AND status = 'open' AND stripe_session_id IS NOT NULL AND created_at < NOW() - INTERVAL 5 MINUTE
         ORDER BY created_at, id LIMIT " . PIXELTWIN_GIFT_CHECKS_PER_RUN
    );
    $open->execute([$env]);
    foreach ($open->fetchAll(PDO::FETCH_COLUMN) as $sessionId) {
        $counts['checked']++;
        try {
            $session = slowsunday_stripe_call('retrieve', $sessionId);
        } catch (SlowSundayUnavailable) {
            error_log("pixeltwin cron: Stripe could not say whether gift checkout $sessionId was paid");
            continue;
        }
        if (pixeltwin_record_gift_payment($pdo, $session) !== null) {
            $counts['recovered']++;
        } elseif (($session['status'] ?? null) === 'expired') {
            $pdo->prepare("UPDATE pixeltwin_gifts SET status = 'expired' WHERE stripe_session_id = ? AND environment = ? AND status = 'open'")
                ->execute([$sessionId, $env]);
            $counts['expired']++;
        }
    }

    // A paid gift whose email failed is sent again, the way the store's webhook retries a receipt.
    $unsent = $pdo->prepare("SELECT * FROM pixeltwin_gifts WHERE environment = ? AND status = 'paid' AND email_sent_at IS NULL AND email IS NOT NULL AND refunded_at IS NULL AND paid_at > NOW() - INTERVAL ? DAY");
    $unsent->execute([$env, PIXELTWIN_GIFT_OPEN_DAYS]);
    foreach ($unsent->fetchAll() as $gift) {
        pixeltwin_send_gift_email_once($pdo, $gift);
    }
    return $counts;
}
