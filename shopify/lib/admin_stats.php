<?php
require_once __DIR__ . '/backfill.php';
require_once __DIR__ . '/billing.php';

/** The period pills of the admin page, as the number of days each looks back; null is all time. */
const SHOPIFY_ADMIN_RANGES = ['7d' => 7, '30d' => 30, 'all' => null];

/**
 * Counts for the admin page: stores with the app installed now, installs and uninstalls in the range, plans, trials and the monthly revenue Shopify bills.
 *
 * @return array{installed: int, installs_in_range: int, uninstalls_in_range: int, paired: int, by_plan: array<string, int>, in_trial: int, monthly_usd: float, recent: list<array>}
 */
function shopify_admin_stats(PDO $pdo, string $range): array
{
    $env = current_environment();
    $days = array_key_exists($range, SHOPIFY_ADMIN_RANGES) ? SHOPIFY_ADMIN_RANGES[$range] : SHOPIFY_ADMIN_RANGES['30d'];
    $sinceSql = $days === null ? "'1970-01-01 00:00:00'" : 'DATE_SUB(NOW(), INTERVAL ' . (int) $days . ' DAY)';

    $stmt = $pdo->prepare(
        'SELECT COUNT(*) AS installed,
                COALESCE(SUM(trial_ends_at IS NOT NULL AND trial_ends_at > NOW()), 0) AS in_trial,
                COALESCE(SUM(plan_handle = ? AND NOT (trial_ends_at IS NOT NULL AND trial_ends_at > NOW())), 0) AS premium_paid,
                COALESCE(SUM(plan_handle = ? AND NOT (trial_ends_at IS NOT NULL AND trial_ends_at > NOW())), 0) AS payroll_paid
         FROM shopify_shops WHERE environment = ? AND uninstalled_at IS NULL'
    );
    $stmt->execute(['premium', 'premium-payroll', $env]);
    $totals = $stmt->fetch();

    $stmt = $pdo->prepare('SELECT plan_handle, COUNT(*) AS shops FROM shopify_shops WHERE environment = ? AND uninstalled_at IS NULL GROUP BY plan_handle');
    $stmt->execute([$env]);
    $byPlan = [];
    foreach ($stmt->fetchAll() as $row) {
        $byPlan[$row['plan_handle']] = (int) $row['shops'];
    }

    $stmt = $pdo->prepare(
        'SELECT COALESCE(SUM(installed_at >= ' . $sinceSql . '), 0) AS installs, COALESCE(SUM(uninstalled_at IS NOT NULL AND uninstalled_at >= ' . $sinceSql . '), 0) AS uninstalls
         FROM shopify_shops WHERE environment = ?'
    );
    $stmt->execute([$env]);
    $moves = $stmt->fetch();

    $stmt = $pdo->prepare(
        'SELECT COUNT(DISTINCT c.shop_id) FROM shopify_connections c
         JOIN shopify_shops s ON s.id = c.shop_id AND s.environment = c.environment
         WHERE c.environment = ? AND c.ended_at IS NULL AND s.uninstalled_at IS NULL'
    );
    $stmt->execute([$env]);

    $recent = $pdo->prepare(
        'SELECT s.id, s.shop_name, s.shop_domain, s.plan_handle, s.installed_at, s.uninstalled_at,
                EXISTS (SELECT 1 FROM shopify_connections c WHERE c.shop_id = s.id AND c.environment = s.environment AND c.ended_at IS NULL) AS paired
         FROM shopify_shops s WHERE s.environment = ? AND s.installed_at >= ' . $sinceSql . ' ORDER BY s.installed_at DESC, s.id DESC LIMIT 20'
    );
    $recent->execute([$env]);

    return [
        'installed' => (int) $totals['installed'],
        'installs_in_range' => (int) $moves['installs'],
        'uninstalls_in_range' => (int) $moves['uninstalls'],
        'paired' => (int) $stmt->fetchColumn(),
        'by_plan' => $byPlan,
        'in_trial' => (int) $totals['in_trial'],
        'monthly_usd' => (float) $totals['premium_paid'] * (float) SHOPIFY_PLAN_PRICES['premium']
            + (float) $totals['payroll_paid'] * (float) SHOPIFY_PLAN_PRICES['premium_payroll'],
        'recent' => $recent->fetchAll(),
    ];
}

/**
 * Installed stores whose order read failed, with how often it was started again; those at the retry limit are left alone by the cron.
 *
 * @return list<array>
 */
function shopify_admin_capped_shops(PDO $pdo): array
{
    $stmt = $pdo->prepare(
        "SELECT id, shop_name, shop_domain, bulk_status, bulk_retries, bulk_from, bulk_started_at
         FROM shopify_shops
         WHERE environment = ? AND uninstalled_at IS NULL AND bulk_status = 'failed' AND bulk_retries >= ?
         ORDER BY bulk_started_at DESC"
    );
    $stmt->execute([current_environment(), SHOPIFY_BACKFILL_MAX_RETRIES]);
    return $stmt->fetchAll();
}

/**
 * Give a store's failed order read a fresh set of tries and start it now; returns the catch-up outcome, missing for an unknown store, or reauth when Shopify needs the merchant to open the app.
 */
function shopify_admin_read_orders_again(PDO $pdo, int $shopId, DateTimeImmutable $now): string
{
    $stmt = $pdo->prepare(
        "UPDATE shopify_shops SET bulk_retries = 0, bulk_failures = 0, bulk_status = NULL
         WHERE id = ? AND environment = ? AND uninstalled_at IS NULL AND bulk_status = 'failed'"
    );
    $stmt->execute([$shopId, current_environment()]);
    $shop = shopify_shop($pdo, $shopId);
    if ($stmt->rowCount() === 0 || $shop === null) {
        return 'missing';
    }

    try {
        return shopify_backfill_catch_up($pdo, $shop, $now);
    } catch (ShopifyReauthNeeded $e) {
        return 'reauth';
    }
}
