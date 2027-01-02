<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/http.php';
require_once __DIR__ . '/shops.php';
require_once __DIR__ . '/graphql.php';

/** The Premium tier each paid plan handle unlocks. */
const SHOPIFY_PLAN_TIERS = ['premium' => 'premium', 'premium-payroll' => 'premium_payroll'];
/** The monthly price in US dollars of each tier, as Shopify bills it. */
const SHOPIFY_PLAN_PRICES = ['premium' => '11.00', 'premium_payroll' => '22.00'];
const SHOPIFY_PLAN_CACHE_SECONDS = 300;

/**
 * The shop's active subscription to this app as the Partner API reports it, or null when it has none.
 *
 * @throws ShopifyApiError when Shopify answers with errors
 */
function shopify_active_subscription(string $shopGid): ?array
{
    $appGid = shopify_config()['app_gid'];
    if ($appGid === '') {
        throw new RuntimeException('SHOPIFY_APP_GID must be set.');
    }

    $data = shopify_partner_graphql(
        'query ($appId: ID!, $shopId: ID!) {
            activeSubscription(appId: $appId, shopId: $shopId) {
                trialEndsAt
                cancelAtEndOfCycle
                currentBillingCycle { startTime endTime }
                items {
                    handle
                    price {
                        ... on FlatRatePrice { amount }
                        ... on TieredPrice { tiers { amount amountPerUnit } }
                    }
                }
                pendingUpdate { items { handle } }
            }
        }',
        ['appId' => $appGid, 'shopId' => $shopGid]
    );

    // An answer without the field is not an answer that the shop has no plan, so it must not end a paid one.
    if (!array_key_exists('activeSubscription', $data)) {
        throw new ShopifyApiError('Shopify Partner API answered without activeSubscription; check SHOPIFY_APP_GID.');
    }
    $subscription = $data['activeSubscription'];
    return is_array($subscription) ? $subscription : null;
}

/**
 * The store addresses, from SHOPIFY_NO_CHARGE_SHOPS, that keep a paid plan approved at no charge, such as Shopify's App Store review store.
 *
 * @return list<string>
 */
function shopify_no_charge_shops(): array
{
    $shops = array_map(static fn (string $s): string => strtolower(trim($s)), explode(',', (string) env('SHOPIFY_NO_CHARGE_SHOPS', '')));
    return array_values(array_filter($shops, static fn (string $s): bool => $s !== ''));
}

/**
 * Whether a subscription item's recurring price reads as an amount above zero; a price in any other shape counts as no charge.
 */
function shopify_item_is_charged(array $item): bool
{
    $price = $item['price'] ?? null;
    if (!is_array($price)) {
        return false;
    }
    $positive = static fn (mixed $amount): bool => is_numeric($amount) && (float) $amount > 0.0;
    if (array_key_exists('amount', $price)) {
        return $positive($price['amount']);
    }
    foreach (is_array($price['tiers'] ?? null) ? $price['tiers'] : [] as $tier) {
        if (is_array($tier) && ($positive($tier['amount'] ?? null) || $positive($tier['amountPerUnit'] ?? null))) {
            return true;
        }
    }
    return false;
}

/**
 * The plan a subscription gives: its handle, the Premium tier it unlocks (null on free), when the paid time ends and whether it stops then.
 *
 * @param ?string $shopDomain the store, which keeps a paid plan at no charge only on sandbox or when listed in SHOPIFY_NO_CHARGE_SHOPS
 * @param ?bool $partnerDevelopment Shop.plan.partnerDevelopment as last read, null while it has not been read
 * @return array{handle: string, tier: ?string, ends_at: ?string, trial_ends_at: ?string, cancel_at_end: bool}
 */
function shopify_plan_from_subscription(?array $subscription, ?string $shopDomain = null, ?bool $partnerDevelopment = null): array
{
    $chargeChecked = current_environment() === 'production'
        && !in_array(strtolower((string) $shopDomain), shopify_no_charge_shops(), true);
    $handles = [];
    foreach (is_array($subscription['items'] ?? null) ? $subscription['items'] : [] as $item) {
        if (!is_array($item) || !is_string($item['handle'] ?? null)) {
            continue;
        }
        // Shopify lets any Partner's development store approve a paid plan at no charge and keep it, so only a known paying store on a charged plan unlocks Premium.
        if ($chargeChecked && isset(SHOPIFY_PLAN_TIERS[$item['handle']]) && ($partnerDevelopment !== false || !shopify_item_is_charged($item))) {
            $why = $partnerDevelopment === true ? 'is a development store' : ($partnerDevelopment === null ? 'is not known to be a paying store' : 'has no charge on it');
            error_log('shopify billing: ' . ($shopDomain ?? 'a shop') . ' has plan ' . $item['handle'] . ' but ' . $why . ', treated as free');
            continue;
        }
        $handles[] = $item['handle'];
    }
    $handle = in_array('premium-payroll', $handles, true) ? 'premium-payroll' : (in_array('premium', $handles, true) ? 'premium' : 'free');

    if ($handle === 'free') {
        return ['handle' => 'free', 'tier' => null, 'ends_at' => null, 'trial_ends_at' => null, 'cancel_at_end' => false];
    }

    $trialEndsAt = is_string($subscription['trialEndsAt'] ?? null) ? $subscription['trialEndsAt'] : null;
    $cycleEnd = $subscription['currentBillingCycle']['endTime'] ?? null;

    // A change to the free plan waits for the end of the cycle, so until then the paid plan runs out like a cancelled one.
    $pending = $subscription['pendingUpdate'] ?? null;
    $pendingPaid = false;
    foreach (is_array($pending['items'] ?? null) ? $pending['items'] : [] as $item) {
        if (is_array($item) && isset(SHOPIFY_PLAN_TIERS[$item['handle'] ?? ''])) {
            $pendingPaid = true;
        }
    }
    $endsPaid = is_array($pending) && !$pendingPaid;

    return [
        'handle' => $handle,
        'tier' => SHOPIFY_PLAN_TIERS[$handle],
        'ends_at' => is_string($cycleEnd) ? $cycleEnd : $trialEndsAt,
        'trial_ends_at' => $trialEndsAt,
        'cancel_at_end' => ($subscription['cancelAtEndOfCycle'] ?? false) === true || $endsPaid,
    ];
}

/**
 * A Shopify time as a Unix time, or null when it is missing or unreadable.
 */
function shopify_plan_timestamp(?string $iso): ?int
{
    if ($iso === null || $iso === '') {
        return null;
    }
    try {
        return (new DateTimeImmutable($iso))->getTimestamp();
    } catch (Exception $e) {
        error_log('shopify billing: unreadable time ' . $iso);
        return null;
    }
}

/**
 * Mirror the shop's plan into its Premium row and key, creating them the first time the shop pays.
 *
 * $readStartedAt is when the plan was read, on the database's clock; a read that started before the stored one is dropped and false is returned.
 */
function shopify_plan_apply(PDO $pdo, int $shopId, array $plan, ?string $readStartedAt = null): bool
{
    $env = current_environment();
    $tier = $plan['tier'] ?? null;
    if ($tier !== null && !isset(SHOPIFY_PLAN_PRICES[$tier])) {
        throw new InvalidArgumentException('Unknown Premium tier ' . $tier);
    }
    // FROM_UNIXTIME gives the time on the database's own clock, which end_date is compared against.
    $endsAt = shopify_plan_timestamp($plan['ends_at'] ?? null);
    $trialEndsAt = shopify_plan_timestamp($plan['trial_ends_at'] ?? null);
    $cancelAtEnd = !empty($plan['cancel_at_end']);

    $ownTransaction = !$pdo->inTransaction();
    if ($ownTransaction) {
        $pdo->beginTransaction();
    }
    try {
        // Locking the shop row makes two deliveries of the same webhook create one Premium row between them.
        $lock = $pdo->prepare(
            'SELECT uninstalled_at IS NOT NULL AS uninstalled, COALESCE(plan_checked_at IS NULL OR COALESCE(?, NOW()) >= plan_checked_at, 1) AS newer
             FROM shopify_shops WHERE id = ? AND environment = ? FOR UPDATE'
        );
        $lock->execute([$readStartedAt, $shopId, $env]);
        $shop = $lock->fetch();
        if ($shop === false) {
            throw new RuntimeException('Unknown Shopify shop ' . $shopId);
        }
        if ((int) $shop['newer'] !== 1) {
            if ($ownTransaction) {
                $pdo->commit();
            }
            return false;
        }
        // A read that saw the plan before an uninstall must not bring back the Premium the uninstall ended.
        if ((int) $shop['uninstalled'] === 1) {
            $plan = shopify_plan_from_subscription(null);
            $tier = null;
            $endsAt = null;
            $trialEndsAt = null;
            $cancelAtEnd = false;
        }

        $stmt = $pdo->prepare('SELECT subscription_id FROM premium_subscriptions WHERE shopify_shop_id = ? AND environment = ? FOR UPDATE');
        $stmt->execute([$shopId, $env]);
        $subscriptionId = $stmt->fetchColumn();
        $subscriptionId = $subscriptionId === false ? null : (string) $subscriptionId;

        if ($tier !== null) {
            if ($endsAt === null) {
                error_log('shopify billing: paid plan for shop ' . $shopId . ' has no cycle or trial end, using a month');
            }
            $status = $cancelAtEnd ? 'cancelled' : 'active';
            $autoRenew = $cancelAtEnd ? 0 : 1;

            if ($subscriptionId === null) {
                $subscriptionId = shopify_plan_create_premium($pdo, $shopId, $tier, $endsAt, $status, $autoRenew);
            } else {
                $pdo->prepare(
                    'UPDATE premium_subscriptions
                     SET plan_tier = ?, amount = ?, end_date = COALESCE(FROM_UNIXTIME(?), DATE_ADD(NOW(), INTERVAL 1 MONTH)), status = ?, auto_renew = ?
                     WHERE subscription_id = ? AND environment = ?'
                )->execute([$tier, SHOPIFY_PLAN_PRICES[$tier], $endsAt, $status, $autoRenew, $subscriptionId, $env]);
            }
        } elseif ($subscriptionId !== null) {
            $pdo->prepare(
                "UPDATE premium_subscriptions SET status = 'expired', auto_renew = 0, end_date = LEAST(end_date, NOW())
                 WHERE subscription_id = ? AND environment = ?"
            )->execute([$subscriptionId, $env]);
        }

        $pdo->prepare(
            'UPDATE shopify_shops
             SET plan_handle = ?, plan_cycle_end_at = FROM_UNIXTIME(?), trial_ends_at = FROM_UNIXTIME(?), cancel_at_cycle_end = ?, subscription_id = ?,
                 plan_checked_at = COALESCE(?, NOW())
             WHERE id = ? AND environment = ?'
        )->execute([(string) $plan['handle'], $tier === null ? null : $endsAt, $trialEndsAt, $cancelAtEnd ? 1 : 0, $subscriptionId, $readStartedAt, $shopId, $env]);

        if ($ownTransaction) {
            $pdo->commit();
        }
        return true;
    } catch (Throwable $e) {
        if ($ownTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Create the shop's Premium row and its licence key, bound to the paired desktop when there is one; returns the subscription id, which is also the key.
 */
function shopify_plan_create_premium(PDO $pdo, int $shopId, string $tier, ?int $endsAt, string $status, int $autoRenew): string
{
    // license_functions.php starts a PHP session when it loads, so it is loaded only when a key is made.
    require_once __DIR__ . '/../../license_functions.php';

    $env = current_environment();
    $key = generate_license_key('premium');

    $pdo->prepare(
        "INSERT INTO premium_subscriptions
         (subscription_id, email, billing_cycle, amount, currency, start_date, end_date, status, payment_method, auto_renew, plan_tier, shopify_shop_id, environment)
         VALUES (?, NULL, 'monthly', ?, 'USD', NOW(), COALESCE(FROM_UNIXTIME(?), DATE_ADD(NOW(), INTERVAL 1 MONTH)), ?, 'shopify', ?, ?, ?, ?)"
    )->execute([$key, SHOPIFY_PLAN_PRICES[$tier], $endsAt, $status, $autoRenew, $tier, $shopId, $env]);

    $connection = $pdo->prepare(
        'SELECT device_id FROM shopify_connections WHERE shop_id = ? AND environment = ? AND ended_at IS NULL ORDER BY id DESC LIMIT 1'
    );
    $connection->execute([$shopId, $env]);
    $deviceId = $connection->fetchColumn();

    if ($deviceId === false) {
        $pdo->prepare(
            "INSERT INTO premium_subscription_keys (subscription_key, subscription_id, duration_months, plan_tier, notes, created_at)
             VALUES (?, ?, 1, ?, 'Shopify plan', NOW())"
        )->execute([$key, $key, $tier]);
    } else {
        $pdo->prepare(
            "INSERT INTO premium_subscription_keys (subscription_key, subscription_id, duration_months, plan_tier, notes, device_id, redeemed_at, created_at)
             VALUES (?, ?, 1, ?, 'Shopify plan', ?, NOW(), NOW())"
        )->execute([$key, $key, $tier, (string) $deviceId]);
    }

    return $key;
}

/**
 * Read the shop's plan from the Partner API now and apply it.
 *
 * @throws RuntimeException when the shop is unknown, has no gid yet, or the Partner API fails
 */
function shopify_plan_sync(PDO $pdo, int $shopId): array
{
    $shop = shopify_shop($pdo, $shopId);
    if ($shop === null) {
        throw new RuntimeException('Unknown Shopify shop ' . $shopId);
    }
    if ((string) $shop['shop_gid'] === '') {
        throw new RuntimeException('Shopify shop ' . $shopId . ' has no shop gid yet');
    }

    $startedAt = (string) $pdo->query('SELECT NOW()')->fetchColumn();
    $development = $shop['partner_development'] ?? null;
    $plan = shopify_plan_from_subscription(
        shopify_active_subscription((string) $shop['shop_gid']),
        (string) $shop['shop_domain'],
        $development === null ? null : (int) $development === 1
    );
    if (shopify_plan_apply($pdo, $shopId, $plan, $startedAt)) {
        return $plan;
    }
    return shopify_plan_stored(shopify_plan_row($pdo, $shopId) ?? []);
}

/**
 * The shop's plan, read again from the Partner API when forced or last read over five minutes ago; a failed read keeps the stored plan.
 *
 * @return array{handle: string, tier: ?string, ends_at: ?string, trial_ends_at: ?string, cancel_at_end: bool}
 */
function shopify_plan_refresh(PDO $pdo, int $shopId, bool $force = false): array
{
    $shop = shopify_plan_row($pdo, $shopId);
    if ($shop === null) {
        return shopify_plan_from_subscription(null);
    }

    // A shop without a gid has not finished its first token exchange, so there is nothing to ask the Partner API about yet.
    if ((!$force && (int) $shop['plan_fresh'] === 1) || (string) $shop['shop_gid'] === '') {
        return shopify_plan_stored($shop);
    }

    try {
        return shopify_plan_sync($pdo, $shopId);
    } catch (Throwable $e) {
        error_log('shopify billing: plan refresh for shop ' . $shopId . ' failed, keeping the stored plan: ' . $e->getMessage());
        return shopify_plan_stored($shop);
    }
}

/**
 * The shop's stored plan columns, as shopify_plan_stored() reads them, or null for an unknown shop.
 */
function shopify_plan_row(PDO $pdo, int $shopId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT shop_gid, plan_handle, cancel_at_cycle_end,
                UNIX_TIMESTAMP(plan_cycle_end_at) AS cycle_end_ts, UNIX_TIMESTAMP(trial_ends_at) AS trial_end_ts,
                COALESCE(plan_checked_at > DATE_SUB(NOW(), INTERVAL ' . SHOPIFY_PLAN_CACHE_SECONDS . ' SECOND), 0) AS plan_fresh
         FROM shopify_shops WHERE id = ? AND environment = ?'
    );
    $stmt->execute([$shopId, current_environment()]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

/**
 * The plan as last stored on the shop, in the shape shopify_plan_from_subscription() gives.
 */
function shopify_plan_stored(array $shop): array
{
    $iso = static fn ($ts): ?string => $ts === null ? null : gmdate('Y-m-d\TH:i:s\Z', (int) $ts);
    $handle = (string) ($shop['plan_handle'] ?? 'free');
    $tier = SHOPIFY_PLAN_TIERS[$handle] ?? null;

    return [
        'handle' => $tier === null ? 'free' : $handle,
        'tier' => $tier,
        'ends_at' => $tier === null ? null : ($iso($shop['cycle_end_ts']) ?? $iso($shop['trial_end_ts'])),
        'trial_ends_at' => $tier === null ? null : $iso($shop['trial_end_ts']),
        'cancel_at_end' => $tier !== null && (int) $shop['cancel_at_cycle_end'] === 1,
    ];
}

/**
 * The page in the Shopify admin where the merchant picks or changes the app's plan.
 */
function shopify_plans_url(array $shop): string
{
    $store = preg_replace('/\.myshopify\.com$/D', '', (string) $shop['shop_domain']);
    return 'https://admin.shopify.com/store/' . rawurlencode((string) $store)
        . '/charges/' . rawurlencode(shopify_config()['app_handle']) . '/pricing_plans';
}
