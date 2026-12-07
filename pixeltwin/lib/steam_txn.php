<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/http.php';
require_once __DIR__ . '/orders.php';
require_once __DIR__ . '/prices.php';
require_once __DIR__ . '/session.php';

const PIXELTWIN_ITEM_DESCRIPTION = 'Pixel Twin photo pet (3 tries)';
const PIXELTWIN_TRIES_PER_PURCHASE = 3;

/**
 * Steam's own language names mapped to the ISO 639-1 code InitTxn wants.
 */
const PIXELTWIN_STEAM_LANGUAGES = [
    'arabic' => 'ar', 'bulgarian' => 'bg', 'schinese' => 'zh', 'tchinese' => 'zh', 'czech' => 'cs',
    'danish' => 'da', 'dutch' => 'nl', 'english' => 'en', 'finnish' => 'fi', 'french' => 'fr',
    'german' => 'de', 'greek' => 'el', 'hungarian' => 'hu', 'indonesian' => 'id', 'italian' => 'it',
    'japanese' => 'ja', 'koreana' => 'ko', 'norwegian' => 'no', 'polish' => 'pl', 'portuguese' => 'pt',
    'brazilian' => 'pt', 'romanian' => 'ro', 'russian' => 'ru', 'latam' => 'es', 'spanish' => 'es',
    'swedish' => 'sv', 'thai' => 'th', 'turkish' => 'tr', 'ukrainian' => 'uk', 'vietnamese' => 'vi',
];

function pixeltwin_language_code(string $steamLanguage): string
{
    return PIXELTWIN_STEAM_LANGUAGES[strtolower(trim($steamLanguage))] ?? 'en';
}

function pixeltwin_steam_url(string $method): string
{
    return 'https://partner.steam-api.com/' . pixeltwin_config()['microtxn_interface'] . '/' . $method . '/';
}

/**
 * @return array{ok:bool, params:array, error:?string}
 */
function pixeltwin_steam_call(string $httpMethod, string $method, array $fields): array
{
    $url = pixeltwin_steam_url($method);
    if ($httpMethod === 'GET') {
        $res = pixeltwin_http('GET', $url . '?' . http_build_query($fields), [], null, 20);
    } else {
        $res = pixeltwin_http('POST', $url, ['Content-Type: application/x-www-form-urlencoded'], http_build_query($fields), 20);
    }

    if ($res['status'] !== 200) {
        error_log("pixeltwin_steam_call: $method answered HTTP " . $res['status']);
        return ['ok' => false, 'params' => [], 'error' => 'HTTP ' . $res['status']];
    }
    $decoded = json_decode($res['body'], true);
    $response = is_array($decoded) ? ($decoded['response'] ?? null) : null;
    if (!is_array($response)) {
        return ['ok' => false, 'params' => [], 'error' => 'Unreadable answer'];
    }
    if (($response['result'] ?? null) !== 'OK') {
        $desc = is_string($response['error']['errordesc'] ?? null) ? $response['error']['errordesc'] : 'Steam refused';
        error_log("pixeltwin_steam_call: $method failed: $desc");
        return ['ok' => false, 'params' => [], 'error' => $desc];
    }
    $params = $response['params'] ?? [];
    return ['ok' => true, 'params' => is_array($params) ? $params : [], 'error' => null];
}

/**
 * @return array{ok:bool, currency:?string, country:?string, status:?string}
 */
function pixeltwin_steam_user_info(string $steamId): array
{
    $cfg = pixeltwin_config();
    $r = pixeltwin_steam_call('GET', 'GetUserInfo/v2', [
        'key' => $cfg['steam_key'], 'appid' => $cfg['steam_app_id'], 'steamid' => $steamId,
    ]);
    $p = $r['params'];
    $currency = is_string($p['currency'] ?? null) && preg_match('/^[A-Za-z]{3}\z/', $p['currency']) ? strtoupper($p['currency']) : null;
    return [
        'ok' => $r['ok'],
        'currency' => $currency,
        'country' => is_string($p['country'] ?? null) ? $p['country'] : null,
        'status' => is_string($p['status'] ?? null) ? $p['status'] : null,
    ];
}

/**
 * @param int $steamOrderId the per-attempt id Steam sees as orderid
 * @return array{ok:bool, transid:?string, error:?string}
 */
function pixeltwin_init_txn(int $steamOrderId, string $steamId, string $currency, int $cents, string $language): array
{
    $cfg = pixeltwin_config();
    $r = pixeltwin_steam_call('POST', 'InitTxn/v3', [
        'key' => $cfg['steam_key'],
        'orderid' => $steamOrderId,
        'steamid' => $steamId,
        'appid' => $cfg['steam_app_id'],
        'itemcount' => 1,
        'language' => $language,
        'currency' => $currency,
        'usersession' => 'client',
        'itemid[0]' => 1,
        'qty[0]' => 1,
        'amount[0]' => $cents,
        'description[0]' => PIXELTWIN_ITEM_DESCRIPTION,
    ]);
    $transid = $r['params']['transid'] ?? null;
    if ($r['ok'] && (is_string($transid) || is_int($transid))) {
        return ['ok' => true, 'transid' => (string) $transid, 'error' => null];
    }
    return ['ok' => false, 'transid' => null, 'error' => $r['error'] ?? 'No transaction id'];
}

/**
 * @return array{ok:bool, error:?string}
 */
function pixeltwin_finalize_txn(int $steamOrderId): array
{
    $cfg = pixeltwin_config();
    $r = pixeltwin_steam_call('POST', 'FinalizeTxn/v2', [
        'key' => $cfg['steam_key'], 'orderid' => $steamOrderId, 'appid' => $cfg['steam_app_id'],
    ]);
    return ['ok' => $r['ok'], 'error' => $r['error']];
}

/**
 * Steam's word on a purchase (Init, Approved, Succeeded, Failed and so on), or null when Steam could not be asked.
 */
function pixeltwin_query_txn(int $steamOrderId): ?string
{
    $cfg = pixeltwin_config();
    $r = pixeltwin_steam_call('GET', 'QueryTxn/v3', [
        'key' => $cfg['steam_key'], 'appid' => $cfg['steam_app_id'], 'orderid' => $steamOrderId,
    ]);
    $status = $r['params']['status'] ?? null;
    return $r['ok'] && is_string($status) && $status !== '' ? $status : null;
}

/**
 * Counts as a use of the order, so a payment the cron recovers keeps its photo for another day.
 */
function pixeltwin_mark_paid(PDO $pdo, int $id, int $steamOrderId): void
{
    $pdo->prepare("UPDATE pixeltwin_orders SET status = 'paid', tries_left = ?, paid_at = NOW(), last_used_at = NOW() WHERE id = ? AND status = 'paying' AND steam_order_id = ?")
        ->execute([PIXELTWIN_TRIES_PER_PURCHASE, $id, $steamOrderId]);
}

/**
 * Asks Steam whether a paying order's money was taken, finishing an approved purchase and marking a charged one paid.
 *
 * @return string|null 'paid', 'unpaid' when Steam took nothing, or null when Steam could not tell
 */
function pixeltwin_settle_with_steam(PDO $pdo, array $order): ?string
{
    if ($order['steam_order_id'] === null) {
        return 'unpaid';
    }
    $steamOrderId = (int) $order['steam_order_id'];
    $status = pixeltwin_query_txn($steamOrderId);
    if ($status === 'Approved') {
        $status = pixeltwin_finalize_txn($steamOrderId)['ok'] ? 'Succeeded' : null;
    }
    if ($status === 'Succeeded') {
        pixeltwin_mark_paid($pdo, (int) $order['id'], $steamOrderId);
        return 'paid';
    }
    return $status === null ? null : 'unpaid';
}

function pixeltwin_purchase_error(int $status, string $message, string $code): array
{
    return ['status' => $status, 'body' => ['success' => false, 'message' => $message, 'errorCode' => $code]];
}

function pixeltwin_touch_order(PDO $pdo, int $id): void
{
    $pdo->prepare('UPDATE pixeltwin_orders SET last_used_at = NOW() WHERE id = ?')->execute([$id]);
}

/**
 * Moves a checked order to paying with a fresh random Steam order id, so only one of several simultaneous calls wins.
 * Returns the id, or null when another call already took the order.
 */
function pixeltwin_claim_for_payment(PDO $pdo, int $id): ?int
{
    for ($attempt = 0;; $attempt++) {
        $steamOrderId = random_int(1, PHP_INT_MAX);
        try {
            $stmt = $pdo->prepare("UPDATE pixeltwin_orders SET status = 'paying', steam_order_id = ? WHERE id = ? AND status = 'checked'");
            $stmt->execute([$steamOrderId, $id]);
            return $stmt->rowCount() === 1 ? $steamOrderId : null;
        } catch (PDOException $e) {
            if ($attempt >= 1 || ($e->errorInfo[1] ?? 0) !== 1062) {
                throw $e;
            }
        }
    }
}

/**
 * @return array{status:int, body:array}
 */
function pixeltwin_buy(PDO $pdo, string $steamId, int $orderId, string $steamLanguage): array
{
    $order = pixeltwin_order_for($pdo, $orderId, $steamId);
    if ($order === null) {
        return pixeltwin_purchase_error(404, 'That order was not found', 'ORDER_NOT_FOUND');
    }
    pixeltwin_touch_order($pdo, $orderId);
    if ($order['status'] !== 'checked') {
        return pixeltwin_purchase_error(409, 'That order cannot be bought right now', 'ORDER_STATE');
    }

    if (pixeltwin_dev_bypass_allowed()) {
        $pdo->prepare("UPDATE pixeltwin_orders SET status = 'paid', tries_left = ?, paid_at = NOW() WHERE id = ?")
            ->execute([PIXELTWIN_TRIES_PER_PURCHASE, $orderId]);
        return ['status' => 200, 'body' => ['success' => true, 'status' => 'paid', 'steamOrderId' => null]];
    }

    $info = pixeltwin_steam_user_info($steamId);
    if (!$info['ok']) {
        return pixeltwin_purchase_error(502, "We couldn't reach Steam. Please try again in a minute.", 'STEAM_ERROR');
    }
    if ($info['status'] === 'Locked') {
        return pixeltwin_purchase_error(403, "Your Steam account can't make purchases right now.", 'STEAM_ACCOUNT_LOCKED');
    }
    $cents = $info['currency'] === null ? null : pixeltwin_price($info['currency']);
    if ($cents === null) {
        return pixeltwin_purchase_error(409, "Purchases aren't available in your Steam currency yet.", 'CURRENCY_UNSUPPORTED');
    }

    $steamOrderId = pixeltwin_claim_for_payment($pdo, $orderId);
    if ($steamOrderId === null) {
        return pixeltwin_purchase_error(409, 'That order cannot be bought right now', 'ORDER_STATE');
    }
    $init = pixeltwin_init_txn($steamOrderId, $steamId, $info['currency'], $cents, pixeltwin_language_code($steamLanguage));
    if (!$init['ok']) {
        $pdo->prepare("UPDATE pixeltwin_orders SET status = 'checked' WHERE id = ? AND status = 'paying' AND steam_order_id = ?")
            ->execute([$orderId, $steamOrderId]);
        return pixeltwin_purchase_error(502, "Steam couldn't start the purchase. Please try again in a minute.", 'STEAM_ERROR');
    }

    $pdo->prepare("UPDATE pixeltwin_orders SET currency = ?, amount_cents = ?, steam_transid = ? WHERE id = ? AND status = 'paying' AND steam_order_id = ?")
        ->execute([$info['currency'], $cents, $init['transid'], $orderId, $steamOrderId]);
    return ['status' => 200, 'body' => ['success' => true, 'status' => 'paying', 'steamOrderId' => (string) $steamOrderId]];
}

/**
 * @return array{status:int, body:array}
 */
function pixeltwin_finalize(PDO $pdo, string $steamId, int $orderId, bool $authorized): array
{
    $order = pixeltwin_order_for($pdo, $orderId, $steamId);
    if ($order === null) {
        return pixeltwin_purchase_error(404, 'That order was not found', 'ORDER_NOT_FOUND');
    }
    pixeltwin_touch_order($pdo, $orderId);

    $state = static fn(array $row): array => ['status' => 200, 'body' => [
        'success' => true, 'status' => $row['status'], 'order' => pixeltwin_order_public($row),
    ]];

    if ($order['status'] === 'paid' || ($order['status'] === 'checked' && !$authorized)) {
        return $state($order);
    }
    if ($order['status'] !== 'paying') {
        return pixeltwin_purchase_error(409, 'That order cannot be finished right now', 'ORDER_STATE');
    }

    $steamError = pixeltwin_purchase_error(502, "Steam couldn't finish the purchase. Please try again in a minute.", 'STEAM_ERROR');
    if (!$authorized) {
        // A decline can follow a payment whose answer was lost, so Steam decides whether the order goes back to checked.
        $settled = pixeltwin_settle_with_steam($pdo, $order);
        if ($settled === null) {
            return $steamError;
        }
        if ($settled === 'unpaid') {
            $pdo->prepare("UPDATE pixeltwin_orders SET status = 'checked' WHERE id = ? AND status = 'paying' AND steam_order_id <=> ?")
                ->execute([$orderId, $order['steam_order_id']]);
        }
    } else {
        $fin = pixeltwin_finalize_txn((int) $order['steam_order_id']);
        if ($fin['ok']) {
            pixeltwin_mark_paid($pdo, $orderId, (int) $order['steam_order_id']);
        } else {
            // Steam may have taken the money even though its answer did not arrive, or a simultaneous call may have finished it.
            $current = pixeltwin_order_for($pdo, $orderId, $steamId);
            $paid = $current !== null
                && ($current['status'] === 'paid' || ($current['status'] === 'paying' && pixeltwin_settle_with_steam($pdo, $current) === 'paid'));
            if (!$paid) {
                return $steamError;
            }
        }
    }
    return $state(pixeltwin_order_for($pdo, $orderId, $steamId));
}
