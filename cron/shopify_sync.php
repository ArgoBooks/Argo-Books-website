<?php
declare(strict_types=1);

/**
 * Keeps each Shopify store's data current: reads again the orders the webhooks queued, finishes a backfill whose webhook did not arrive,
 * reads new payouts, deletes the data of stores uninstalled over 30 days ago, and deletes old webhook ids and expired pairing codes.
 */

// Schedule: every 15 minutes.
//   */15 * * * * /usr/bin/php /home/argorobots/public_html/cron/shopify_sync.php

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once __DIR__ . '/../db_connect.php';
require_once __DIR__ . '/../shopify/lib/orders.php';
require_once __DIR__ . '/../shopify/lib/backfill.php';
require_once __DIR__ . '/../shopify/lib/payouts.php';
require_once __DIR__ . '/../shopify/lib/webhooks.php';
require_once __DIR__ . '/lib/run_tracker.php';

const SHOPIFY_SYNC_DRAIN_ROUNDS = 10;
const SHOPIFY_SYNC_PURGE_DAYS = 30;
const SHOPIFY_SYNC_WEBHOOK_ID_DAYS = 7;
// One minute short of the schedule, so a store read late in one run is still due in the next.
const SHOPIFY_SYNC_PAYOUT_MINUTES = 14;

/**
 * Bring one store up to date, counting what it did; returns false when any step failed.
 */
function shopify_sync_shop(PDO $pdo, int $shopId): bool
{
    $failed = false;
    $step = static function (string $name, callable $work) use ($shopId, &$failed): void {
        try {
            $work();
        } catch (ShopifyReauthNeeded $e) {
            throw $e;
        } catch (Throwable $e) {
            error_log('shopify_sync: ' . $name . ' for shop ' . $shopId . ' failed: ' . $e->getMessage());
            $failed = true;
        }
    };

    try {
        $step('order refresh', static function () use ($pdo, $shopId): void {
            for ($round = 0; $round < SHOPIFY_SYNC_DRAIN_ROUNDS; $round++) {
                $read = shopify_queue_drain($pdo, $shopId);
                cron_metric_incr('orders_refreshed', $read);
                if ($read < 50) {
                    break;
                }
            }
        });

        $step('backfill', static function () use ($pdo, $shopId): void {
            $outcome = shopify_backfill_finish($pdo, $shopId);
            $metric = ['done' => 'backfills_finished', 'failed' => 'backfills_failed', 'retry' => 'backfill_retries'][$outcome] ?? null;
            if ($metric !== null) {
                cron_metric_incr($metric);
            }
        });

        $step('payouts', static function () use ($pdo, $shopId): void {
            $stmt = $pdo->prepare(
                'SELECT payouts_checked_at IS NULL OR payouts_checked_at < DATE_SUB(NOW(), INTERVAL ' . SHOPIFY_SYNC_PAYOUT_MINUTES . ' MINUTE)
                 FROM shopify_shops WHERE id = ? AND environment = ?'
            );
            $stmt->execute([$shopId, current_environment()]);
            if ((int) $stmt->fetchColumn() !== 1) {
                return;
            }
            $counts = shopify_payouts_refresh($pdo, $shopId);
            cron_metric_incr('payouts_new', $counts['new']);
            cron_metric_incr('payouts_updated', $counts['updated']);
        });
    } catch (ShopifyTokenRevoked $e) {
        // Shopify revokes every token on uninstall, so a store whose app/uninstalled webhook was lost is ended here and purged after 30 days.
        error_log('shopify_sync: shop ' . $shopId . ' refused its token, marking it uninstalled: ' . $e->getMessage());
        shopify_shop_uninstalled($pdo, $shopId);
        cron_metric_incr('shops_uninstalled');
        return true;
    } catch (ShopifyReauthNeeded $e) {
        error_log('shopify_sync: shop ' . $shopId . ' needs the merchant to open the app again: ' . $e->getMessage());
        cron_metric_incr('shops_need_reopen');
        return true;
    }

    return !$failed;
}

/**
 * Delete every row of the stores uninstalled more than 30 days ago, for a store whose shop/redact never came.
 */
function shopify_sync_purge(PDO $pdo): void
{
    $stmt = $pdo->prepare(
        'SELECT id, shop_domain FROM shopify_shops
         WHERE environment = ? AND uninstalled_at < DATE_SUB(NOW(), INTERVAL ' . SHOPIFY_SYNC_PURGE_DAYS . ' DAY) ORDER BY id'
    );
    $stmt->execute([current_environment()]);

    foreach ($stmt->fetchAll() as $shop) {
        try {
            shopify_shop_redact($pdo, (string) $shop['shop_domain']);
            if (shopify_shop($pdo, (int) $shop['id']) === null) {
                cron_metric_incr('shops_purged');
            } else {
                error_log('shopify_sync: purge of ' . $shop['shop_domain'] . ' skipped, the shop is installed again');
            }
        } catch (Throwable $e) {
            error_log('shopify_sync: purge of ' . $shop['shop_domain'] . ' failed: ' . $e->getMessage());
            cron_metric_incr('shop_errors');
        }
    }
}

/**
 * Delete webhook ids past Shopify's retry window and pairing codes that expired over a day ago.
 */
function shopify_sync_tidy(PDO $pdo): void
{
    $env = current_environment();

    $seen = $pdo->prepare('DELETE FROM shopify_webhook_seen WHERE environment = ? AND received_at < DATE_SUB(NOW(), INTERVAL ' . SHOPIFY_SYNC_WEBHOOK_ID_DAYS . ' DAY)');
    $seen->execute([$env]);
    cron_metric_incr('webhook_ids_deleted', $seen->rowCount());

    $codes = $pdo->prepare('DELETE FROM shopify_pairing_codes WHERE environment = ? AND expires_at < DATE_SUB(NOW(), INTERVAL 1 DAY)');
    $codes->execute([$env]);
    cron_metric_incr('pairing_codes_deleted', $codes->rowCount());
}

global $pdo;

// Overlapping runs would read the same stores twice and race over their tokens.
$lockFile = __DIR__ . '/logs/shopify_sync.lock';
$lockHandle = fopen($lockFile, 'c');
if ($lockHandle === false || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
    // A run still going is not an error, but a lock that cannot be opened stops every run, so it is one.
    $skipNote = $lockHandle === false ? "cannot open $lockFile (check permissions)" : 'Skipped: a previous run still holds the lock.';
    cron_run_finish($pdo, cron_run_start($pdo, 'shopify_sync'), $lockHandle === false ? 'error' : 'ok', $skipNote);
    return;
}

$runId = cron_run_start($pdo, 'shopify_sync');

try {
    foreach (['shops_checked', 'orders_refreshed', 'backfills_finished', 'payouts_new', 'payouts_updated', 'shops_purged', 'shop_errors'] as $metric) {
        cron_metric_set($metric, 0);
    }

    $shops = $pdo->prepare('SELECT id FROM shopify_shops WHERE environment = ? AND uninstalled_at IS NULL ORDER BY id');
    $shops->execute([current_environment()]);
    $shopIds = array_map('intval', $shops->fetchAll(PDO::FETCH_COLUMN));

    $failedShops = 0;
    foreach ($shopIds as $shopId) {
        cron_metric_incr('shops_checked');
        if (!shopify_sync_shop($pdo, $shopId)) {
            $failedShops++;
            cron_metric_incr('shop_errors');
        }
    }

    shopify_sync_purge($pdo);
    shopify_sync_tidy($pdo);

    $everyShopFailed = $shopIds !== [] && $failedShops === count($shopIds);
    cron_run_finish(
        $pdo,
        $runId,
        $everyShopFailed ? 'error' : 'ok',
        $everyShopFailed ? 'Every store failed; see the error log.' : null
    );
} catch (Throwable $e) {
    error_log('shopify_sync failed: ' . $e->getMessage());
    cron_run_finish($pdo, $runId, 'error', substr($e->getMessage(), 0, 500));
} finally {
    flock($lockHandle, LOCK_UN);
    fclose($lockHandle);
}
