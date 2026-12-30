<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/shops.php';
require_once __DIR__ . '/orders.php';
require_once __DIR__ . '/backfill.php';
require_once __DIR__ . '/billing.php';
require_once __DIR__ . '/../../smtp_mailer.php';

const SHOPIFY_ORDER_GID_PREFIX = 'gid://shopify/Order/';
// The app has no address for the merchant, so support receives a customer's data and sends it on to the store.
const SHOPIFY_DATA_REQUEST_EMAIL = 'support@argorobots.com';
// Shopify sends shop/redact 48 hours after an uninstall; the extra hour allows for its delivery time.
const SHOPIFY_REDACT_UNINSTALL_GAP_SECONDS = 49 * 3600;
// Each read after a webhook keeps a PHP worker busy, so a webhook reads only a few queued orders and leaves the rest to the cron.
const SHOPIFY_WEBHOOK_DRAIN_MAX = 10;

/**
 * Whether the X-Shopify-Hmac-Sha256 header is the base64 HMAC-SHA256 of the raw body under the app's secret.
 */
function shopify_webhook_verified(string $rawBody, string $hmacHeader, string $secret): bool
{
    if ($secret === '' || $hmacHeader === '') {
        return false;
    }
    $expected = base64_encode(hash_hmac('sha256', $rawBody, $secret, true));
    return hash_equals($expected, $hmacHeader);
}

/**
 * Record a webhook id, returning false when it was already recorded.
 */
function shopify_webhook_first_time(PDO $pdo, string $webhookId, string $topic, string $shopDomain): bool
{
    try {
        $pdo->prepare(
            'INSERT INTO shopify_webhook_seen (webhook_id, environment, topic, shop_domain, received_at) VALUES (?, ?, ?, ?, NOW())'
        )->execute([$webhookId, current_environment(), $topic, $shopDomain]);
        return true;
    } catch (PDOException $e) {
        if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
            return false;
        }
        throw $e;
    }
}

/**
 * Whether a webhook id has already been handled.
 */
function shopify_webhook_already_seen(PDO $pdo, string $webhookId): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM shopify_webhook_seen WHERE webhook_id = ? AND environment = ?');
    $stmt->execute([$webhookId, current_environment()]);
    return $stmt->fetchColumn() !== false;
}

/**
 * Handle a delivery unless its id was already handled, returning false for a duplicate.
 *
 * The id is recorded only after the handler succeeds, so a delivery that fails or times out part way is handled again on Shopify's retry.
 */
function shopify_webhook_process(PDO $pdo, string $topic, string $shopDomain, string $webhookId, array $payload, ?int $triggeredAt = null): bool
{
    if (shopify_webhook_already_seen($pdo, $webhookId)) {
        return false;
    }
    shopify_webhook_dispatch($pdo, $topic, $shopDomain, $payload, $triggeredAt);
    shopify_webhook_first_time($pdo, $webhookId, $topic, $shopDomain);
    return true;
}

/**
 * The X-Shopify-Triggered-At header as a Unix time, or null when it is missing or unreadable.
 */
function shopify_webhook_time(string $header): ?int
{
    // Shopify sends up to nine digits of fractional seconds, more than PHP's date parser reads.
    if (preg_match('/^(\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2})(?:\.\d+)?(Z|[+-]\d{2}:\d{2})$/D', trim($header), $m) !== 1) {
        return null;
    }
    $time = DateTimeImmutable::createFromFormat('Y-m-d\TH:i:sP', $m[1] . ($m[2] === 'Z' ? '+00:00' : $m[2]));
    return $time === false ? null : $time->getTimestamp();
}

/**
 * Handle one verified webhook; $triggeredAt is when Shopify created it, from X-Shopify-Triggered-At.
 */
function shopify_webhook_dispatch(PDO $pdo, string $topic, string $shopDomain, array $payload, ?int $triggeredAt = null): void
{
    switch ($topic) {
        case 'customers/data_request':
            $orderIds = is_array($payload['orders_requested'] ?? null) ? $payload['orders_requested'] : [];
            shopify_customers_data_request($pdo, $shopDomain, $orderIds, $payload['data_request']['id'] ?? null);
            return;
        case 'customers/redact':
            $orderIds = is_array($payload['orders_to_redact'] ?? null) ? $payload['orders_to_redact'] : [];
            shopify_customers_redact($pdo, $shopDomain, $orderIds);
            return;
        case 'shop/redact':
            shopify_shop_redact($pdo, $shopDomain, $triggeredAt);
            return;
    }

    $shop = shopify_shop_by_domain($pdo, $shopDomain);
    if ($shop === null) {
        return;
    }
    $shopId = (int) $shop['id'];

    switch ($topic) {
        case 'app/uninstalled':
            shopify_shop_uninstalled($pdo, $shopId, $triggeredAt);
            return;
        case 'orders/create':
        case 'orders/updated':
        case 'orders/paid':
        case 'orders/cancelled':
            $gid = $payload['admin_graphql_api_id'] ?? null;
            if (!is_string($gid) || !str_starts_with($gid, SHOPIFY_ORDER_GID_PREFIX)) {
                error_log('shopify webhook: ' . $topic . ' for ' . $shopDomain . ' has no order gid');
                return;
            }
            if ($shop['uninstalled_at'] === null) {
                shopify_queue_order($pdo, $shopId, $gid);
            }
            return;
        case 'refunds/create':
        case 'order_transactions/create':
            // These payloads carry the refund's or transaction's own gid, and the index is refreshed by reading the whole order.
            $orderId = shopify_webhook_positive_id($payload['order_id'] ?? null);
            if ($orderId === null) {
                error_log('shopify webhook: ' . $topic . ' for ' . $shopDomain . ' has no order_id');
                return;
            }
            if ($shop['uninstalled_at'] === null) {
                shopify_queue_order($pdo, $shopId, SHOPIFY_ORDER_GID_PREFIX . $orderId);
            }
            return;
        case 'bulk_operations/finish':
            // Reading the results can take longer than Shopify waits for an answer, so it runs after the response.
            return;
        case 'app_subscriptions/update':
            if ($shop['uninstalled_at'] !== null) {
                return;
            }
            if ((string) $shop['shop_gid'] === '') {
                // The session reads the plan once the first token exchange has stored the gid.
                error_log('shopify webhook: app_subscriptions/update for ' . $shopDomain . ' before the shop gid is known, left to the next app open');
                return;
            }
            // A plan that cannot be read fails the delivery, so Shopify sends it again.
            shopify_plan_sync($pdo, $shopId);
            return;
        default:
            error_log('shopify webhook: unhandled topic ' . $topic . ' for ' . $shopDomain);
    }
}

/**
 * Work done after the response has gone back to Shopify, so it never counts against Shopify's five-second limit.
 */
function shopify_webhook_after_response(PDO $pdo, string $topic, string $shopDomain): void
{
    $shop = shopify_shop_by_domain($pdo, $shopDomain);
    if ($shop === null || $shop['uninstalled_at'] !== null) {
        return;
    }
    $shopId = (int) $shop['id'];

    if ($topic === 'bulk_operations/finish') {
        try {
            // An earlier start date chosen while this backfill ran is read as soon as it is done.
            if (shopify_backfill_finish($pdo, $shopId) === 'done') {
                shopify_backfill_catch_up($pdo, shopify_shop($pdo, $shopId) ?? $shop, new DateTimeImmutable('now'));
            }
        } catch (Throwable $e) {
            error_log('shopify webhook: backfill finish for ' . $shopDomain . ' failed: ' . $e->getMessage());
        }
    }

    $lockName = shopify_drain_lock_name($shopId);
    $lock = $pdo->prepare('SELECT GET_LOCK(?, 0)');
    $lock->execute([$lockName]);
    if ((int) $lock->fetchColumn() !== 1) {
        // Another worker is already reading this shop's queue, and a second one would only wait on Shopify's rate limit beside it.
        return;
    }
    try {
        shopify_queue_drain($pdo, $shopId, SHOPIFY_WEBHOOK_DRAIN_MAX);
    } finally {
        $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
    }
}

/**
 * The name of the lock a webhook holds while it reads a shop's queued orders.
 */
function shopify_drain_lock_name(int $shopId): string
{
    return 'shopify_drain_' . current_environment() . '_' . $shopId;
}

/**
 * Queue an order to be read again from Shopify; an order already waiting keeps its place.
 */
function shopify_queue_order(PDO $pdo, int $shopId, string $orderGid, bool $fromBackfill = false): void
{
    // Clearing the token tells a drain reading the order now that it changed again, so that drain leaves the row queued.
    $pdo->prepare(
        'INSERT INTO shopify_refresh_queue (environment, shop_id, gid, from_backfill, queued_at) VALUES (?, ?, ?, ?, NOW())
         ON DUPLICATE KEY UPDATE claim_token = NULL, attempts = 0, from_backfill = LEAST(from_backfill, VALUES(from_backfill))'
    )->execute([current_environment(), $shopId, $orderGid, $fromBackfill ? 1 : 0]);
}

/**
 * Whether an uninstall Shopify created at $triggeredAt came before the shop's last token exchange, so it belongs to an earlier install.
 */
function shopify_uninstall_predates_exchange(?int $exchangedAt, ?int $triggeredAt): bool
{
    return $exchangedAt !== null && $triggeredAt !== null && $exchangedAt > $triggeredAt;
}

/**
 * End everything the app holds open for a shop that has uninstalled it.
 *
 * $triggeredAt is when Shopify created the app/uninstalled webhook; a shop whose tokens were exchanged since then has been installed again and is kept.
 */
function shopify_shop_uninstalled(PDO $pdo, int $shopId, ?int $triggeredAt = null): void
{
    $env = current_environment();
    shopify_webhook_atomically($pdo, static function () use ($pdo, $shopId, $triggeredAt, $env): void {
        $stmt = $pdo->prepare('SELECT UNIX_TIMESTAMP(token_exchanged_at) FROM shopify_shops WHERE id = ? AND environment = ? FOR UPDATE');
        $stmt->execute([$shopId, $env]);
        $exchangedAt = $stmt->fetchColumn();
        if (shopify_uninstall_predates_exchange($exchangedAt === false || $exchangedAt === null ? null : (int) $exchangedAt, $triggeredAt)) {
            error_log('shopify webhook: app/uninstalled for shop ' . $shopId . ' skipped, its tokens were exchanged after the uninstall');
            return;
        }

        // The plan goes back to free so a reinstalled store has no paid access until its plan is read again.
        $pdo->prepare(
            "UPDATE shopify_shops
             SET access_token_enc = NULL, access_expires_at = NULL, refresh_token_enc = NULL, refresh_expires_at = NULL,
                 uninstalled_at = COALESCE(uninstalled_at, NOW()),
                 plan_handle = 'free', plan_cycle_end_at = NULL, trial_ends_at = NULL, cancel_at_cycle_end = 0, plan_checked_at = NULL
             WHERE id = ? AND environment = ?"
        )->execute([$shopId, $env]);

        $pdo->prepare(
            "UPDATE shopify_connections SET ended_at = NOW(), ended_reason = 'uninstalled'
             WHERE shop_id = ? AND environment = ? AND ended_at IS NULL"
        )->execute([$shopId, $env]);

        $pdo->prepare(
            "UPDATE premium_subscriptions SET status = 'expired', end_date = LEAST(end_date, NOW()), auto_renew = 0
             WHERE shopify_shop_id = ? AND environment = ?"
        )->execute([$shopId, $env]);
    });
}

/**
 * Delete every row the app holds for a shop, keeping its Premium row without the email or the link to the shop.
 *
 * $requestedAt is when Shopify created the request; a shop installed since then, or marked installed and possibly live, is kept.
 */
function shopify_shop_redact(PDO $pdo, string $shopDomain, ?int $requestedAt = null): void
{
    $env = current_environment();

    shopify_webhook_atomically($pdo, static function () use ($pdo, $shopDomain, $requestedAt, $env): void {
        $stmt = $pdo->prepare(
            'SELECT id, uninstalled_at IS NULL AS installed, UNIX_TIMESTAMP(installed_at) AS installed_ts, refresh_token_enc IS NULL AS tokenless
             FROM shopify_shops WHERE shop_domain = ? AND environment = ? FOR UPDATE'
        );
        $stmt->execute([$shopDomain, $env]);
        $shop = $stmt->fetch();

        if ($shop !== false) {
            $reinstalled = $requestedAt === null
                ? (int) $shop['installed'] === 1
                : $shop['installed_ts'] !== null && (int) $shop['installed_ts'] >= $requestedAt;
            if ($reinstalled) {
                error_log('shopify webhook: shop/redact for ' . $shopDomain . ' skipped, the shop has been installed again');
                return;
            }
            if ((int) $shop['installed'] === 1) {
                // An uninstall loses its tokens within the hour and comes 48 hours before shop/redact, so anything else may be a live reinstall.
                $lostUninstall = (int) $shop['tokenless'] === 1 && $shop['installed_ts'] !== null
                    && (int) $shop['installed_ts'] < $requestedAt - SHOPIFY_REDACT_UNINSTALL_GAP_SECONDS;
                if (!$lostUninstall) {
                    error_log('shopify webhook: shop/redact for ' . $shopDomain . ' skipped, the shop is marked installed and may be live');
                    return;
                }
                error_log('shopify webhook: shop/redact for ' . $shopDomain . ' found the shop still marked installed with no tokens, ending it first');
                shopify_shop_uninstalled($pdo, (int) $shop['id']);
            }
        }

        $pdo->prepare('DELETE FROM shopify_webhook_seen WHERE shop_domain = ? AND environment = ?')
            ->execute([$shopDomain, $env]);
        if ($shop === false) {
            return;
        }
        $shopId = (int) $shop['id'];

        $tables = [
            'shopify_order_taxes', 'shopify_refunds', 'shopify_orders', 'shopify_payouts', 'shopify_import_batches',
            'shopify_pairing_codes', 'shopify_connections', 'shopify_refresh_queue', 'shopify_books_summaries',
            'shopify_redacted_orders',
        ];
        foreach ($tables as $table) {
            $pdo->prepare('DELETE FROM ' . $table . ' WHERE shop_id = ? AND environment = ?')->execute([$shopId, $env]);
        }

        $pdo->prepare(
            'UPDATE premium_subscriptions SET email = NULL, shopify_shop_id = NULL WHERE shopify_shop_id = ? AND environment = ?'
        )->execute([$shopId, $env]);

        $pdo->prepare('DELETE FROM shopify_shops WHERE id = ? AND environment = ?')->execute([$shopId, $env]);
    });
}

/**
 * Clear the destination country and region of the listed orders, given as Shopify's numeric order ids.
 */
function shopify_customers_redact(PDO $pdo, string $shopDomain, array $orderIds): void
{
    $shop = shopify_shop_by_domain($pdo, $shopDomain);
    if ($shop === null) {
        return;
    }

    $gids = shopify_webhook_order_gids($orderIds);
    if ($gids === []) {
        return;
    }

    $shopId = (int) $shop['id'];
    $env = current_environment();
    shopify_webhook_atomically($pdo, static function () use ($pdo, $shopId, $env, $gids): void {
        // The list also covers orders not indexed yet, so a later first read never stores their place.
        $remember = $pdo->prepare(
            'INSERT INTO shopify_redacted_orders (environment, shop_id, order_gid, redacted_at) VALUES (?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE redacted_at = redacted_at'
        );
        foreach ($gids as $gid) {
            $remember->execute([$env, $shopId, $gid]);
        }

        $placeholders = implode(', ', array_fill(0, count($gids), '?'));
        $pdo->prepare(
            'UPDATE shopify_orders SET country = NULL, region = NULL
             WHERE shop_id = ? AND environment = ? AND order_gid IN (' . $placeholders . ')'
        )->execute(array_merge([$shopId, $env], $gids));
    });
}

/**
 * Email support the destination country and region the index holds for the listed orders, given as Shopify's numeric order ids, to send on to the merchant; the app keeps no customer name, email or phone.
 *
 * @throws RuntimeException when the email cannot be sent, so Shopify sends the request again
 */
function shopify_customers_data_request(PDO $pdo, string $shopDomain, array $orderIds, mixed $requestId = null): void
{
    $shop = shopify_shop_by_domain($pdo, $shopDomain);
    $gids = shopify_webhook_order_gids($orderIds);
    $orders = [];
    if ($shop !== null && $gids !== []) {
        $placeholders = implode(', ', array_fill(0, count($gids), '?'));
        $stmt = $pdo->prepare(
            'SELECT name, order_gid, country, region FROM shopify_orders
             WHERE shop_id = ? AND environment = ? AND order_gid IN (' . $placeholders . ') AND (country IS NOT NULL OR region IS NOT NULL)
             ORDER BY processed_at, id'
        );
        $stmt->execute(array_merge([(int) $shop['id'], current_environment()], $gids));
        $orders = $stmt->fetchAll();
    }
    if ($orders === []) {
        error_log('shopify webhook: customers/data_request for ' . $shopDomain . ', no customer data held');
        return;
    }

    $h = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    $request = is_scalar($requestId) && (string) $requestId !== '' ? ' (request ' . $h($requestId) . ')' : '';
    $rows = '';
    foreach ($orders as $order) {
        $name = (string) ($order['name'] ?? '') !== '' ? $order['name'] : substr((string) $order['order_gid'], strlen(SHOPIFY_ORDER_GID_PREFIX));
        $rows .= '<tr><td>' . $h($name) . '</td><td>' . $h($order['country'] ?? '') . '</td><td>' . $h($order['region'] ?? '') . '</td></tr>';
    }
    $html = '<p>Shopify sent a customer data request for ' . $h($shopDomain) . $request . '. Send the store owner the details below within 30 days of the request.'
        . ' The app holds nothing else about this customer: no name, email, phone or street address.</p>'
        . '<table cellpadding="6" border="1" style="border-collapse:collapse;"><tr><th>Order</th><th>Country</th><th>Region</th></tr>' . $rows . '</table>';

    if (!shopify_send_mail(SHOPIFY_DATA_REQUEST_EMAIL, 'Shopify customer data request for ' . $shopDomain, $html)) {
        throw new RuntimeException('The customers/data_request email for ' . $shopDomain . ' could not be sent');
    }
}

/**
 * Install (or with null remove) a stand-in for sending, called as fn(string $to, string $subject, string $html) and returning whether it sent.
 */
function shopify_mail_fake(?callable $fn = null): void
{
    $GLOBALS['shopify_mail_fake'] = $fn;
}

/**
 * Send an email through the site's mail relay, falling back to mail() only when no relay is set up, and return whether it went.
 */
function shopify_send_mail(string $to, string $subject, string $html): bool
{
    $fake = $GLOBALS['shopify_mail_fake'] ?? null;
    if ($fake !== null) {
        return (bool) $fake($to, $subject, $html);
    }

    $result = argo_send_html_email($to, $subject, $html);
    if (!$result['success']) {
        error_log('shopify: email "' . $subject . '" failed: ' . ($result['error'] ?? 'unknown'));
    }
    return $result['success'];
}

/**
 * The order gids of a payload's list of Shopify numeric order ids, leaving out anything that is not one.
 *
 * @return list<string>
 */
function shopify_webhook_order_gids(array $orderIds): array
{
    $gids = [];
    foreach ($orderIds as $orderId) {
        $id = shopify_webhook_positive_id($orderId);
        if ($id !== null) {
            $gids[] = SHOPIFY_ORDER_GID_PREFIX . $id;
        }
    }
    return $gids;
}

/**
 * A Shopify numeric id from a payload, as digits, or null when the value is not one.
 */
function shopify_webhook_positive_id(mixed $value): ?string
{
    if (is_int($value) && $value > 0) {
        return (string) $value;
    }
    if (is_string($value) && preg_match('/^[1-9][0-9]{0,19}$/D', $value) === 1) {
        return $value;
    }
    return null;
}

/**
 * Run the writes in one transaction, joining the caller's when one is already open.
 */
function shopify_webhook_atomically(PDO $pdo, callable $writes): void
{
    if ($pdo->inTransaction()) {
        $writes();
        return;
    }

    $pdo->beginTransaction();
    try {
        $writes();
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}
