<?php
declare(strict_types=1);

/** Keeps each Shopify store's orders, backfill and payouts current, purges stores uninstalled over 30 days ago and tidies old ids and codes. */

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
// Ten minutes leaves the run time to finish before the next one starts; the test runner sets it lower.
if (!defined('SHOPIFY_SYNC_BUDGET_SECONDS')) {
    define('SHOPIFY_SYNC_BUDGET_SECONDS', 600);
}

/**
 * Bring one store up to date, counting what it did; returns ok, failed, revoked (Shopify refused its token with 401) or reopen.
 */
function shopify_sync_shop(PDO $pdo, int $shopId, float $deadline): string
{
    $failed = false;
    $deferred = false;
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
        $step('order refresh', static function () use ($pdo, $shopId, $deadline, &$deferred): void {
            for ($round = 0; $round < SHOPIFY_SYNC_DRAIN_ROUNDS; $round++) {
                $read = shopify_queue_drain($pdo, $shopId);
                cron_metric_incr('orders_refreshed', $read);
                if ($read < 50) {
                    return;
                }
                if (microtime(true) >= $deadline) {
                    $deferred = true;
                    return;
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

        $step('payouts', static function () use ($pdo, $shopId, $deadline, &$deferred): void {
            $stmt = $pdo->prepare(
                'SELECT payouts_checked_at IS NULL OR payouts_checked_at < DATE_SUB(NOW(), INTERVAL ' . SHOPIFY_SYNC_PAYOUT_MINUTES . ' MINUTE) AS due, NOW() AS now
                 FROM shopify_shops WHERE id = ? AND environment = ?'
            );
            $stmt->execute([$shopId, current_environment()]);
            $due = $stmt->fetch();
            if ($due === false || (int) $due['due'] !== 1) {
                return;
            }
            $counts = shopify_payouts_refresh($pdo, $shopId, $deadline);
            cron_metric_incr('payouts_new', $counts['new']);
            cron_metric_incr('payouts_updated', $counts['updated']);

            $checked = $pdo->prepare('SELECT payouts_checked_at >= ? FROM shopify_shops WHERE id = ? AND environment = ?');
            $checked->execute([$due['now'], $shopId, current_environment()]);
            if ((int) $checked->fetchColumn() !== 1) {
                $deferred = true;
            }
        });
    } catch (ShopifyTokenRevoked $e) {
        error_log('shopify_sync: shop ' . $shopId . ' refused its token with 401: ' . $e->getMessage());
        return 'revoked';
    } catch (ShopifyReauthNeeded $e) {
        error_log('shopify_sync: shop ' . $shopId . ' needs the merchant to open the app again: ' . $e->getMessage());
        return 'reopen';
    }

    if ($deferred) {
        cron_metric_incr('shops_deferred');
    }
    return $failed ? 'failed' : 'ok';
}

/**
 * Renew the token of one other installed store, to tell a store that uninstalled from a fault in this server's own app settings.
 *
 * @param list<int> $exclude
 * @return ?bool True when Shopify renewed it, false when it refused, null when no other store has a token to renew.
 */
function shopify_sync_probe_token(PDO $pdo, array $exclude): ?bool
{
    $stmt = $pdo->prepare(
        'SELECT id FROM shopify_shops
         WHERE environment = ? AND uninstalled_at IS NULL AND refresh_token_enc IS NOT NULL AND refresh_expires_at > NOW()
         ORDER BY id'
    );
    $stmt->execute([current_environment()]);
    $candidates = array_values(array_diff(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)), $exclude));
    if ($candidates === []) {
        return null;
    }

    $probeId = $candidates[0];
    $pdo->prepare('UPDATE shopify_shops SET access_expires_at = NOW() WHERE id = ? AND environment = ?')
        ->execute([$probeId, current_environment()]);
    try {
        shopify_access_token($pdo, $probeId);
        return true;
    } catch (Throwable $e) {
        error_log('shopify_sync: token probe on shop ' . $probeId . ' failed: ' . $e->getMessage());
        return false;
    }
}

/**
 * Mark the stores whose token Shopify refused as uninstalled, unless the refusals look like a fault in this server's settings; returns a note for the run, or null.
 *
 * @param array<int, bool> $revoked Shop id => whether its tokens were stored within the last hour.
 */
function shopify_sync_apply_revoked(PDO $pdo, array $revoked, bool $tokenRenewed, int &$failedShops): ?string
{
    if ($revoked === []) {
        return null;
    }

    $trusted = $tokenRenewed;
    if (!$trusted && count($revoked) === 1) {
        $probe = shopify_sync_probe_token($pdo, array_keys($revoked));
        $trusted = $probe !== false;
    }
    if (!$trusted) {
        error_log('shopify_sync: ' . count($revoked) . ' stores refused their tokens and no renewal worked; check SHOPIFY_API_KEY and SHOPIFY_API_SECRET. No store was marked uninstalled.');
        cron_metric_incr('shops_need_reopen', count($revoked));
        return count($revoked) . ' stores refused their tokens and no renewal worked; check the Shopify app settings in .env.';
    }

    foreach ($revoked as $shopId => $recent) {
        if ($recent) {
            // A token exchange whose answer never reached the server retires the stored tokens while the merchant is using the app.
            error_log('shopify_sync: shop ' . $shopId . ' refused tokens stored within the hour, so it is not marked uninstalled');
            cron_metric_incr('shops_need_reopen');
            continue;
        }
        try {
            // Shopify revokes every token on uninstall, so a store whose app/uninstalled webhook was lost is ended here and purged after 30 days.
            shopify_shop_uninstalled($pdo, $shopId);
            cron_metric_incr('shops_uninstalled');
        } catch (Throwable $e) {
            error_log('shopify_sync: marking shop ' . $shopId . ' uninstalled failed: ' . $e->getMessage());
            cron_metric_incr('shop_errors');
            $failedShops++;
        }
    }
    return null;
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
$deadline = microtime(true) + SHOPIFY_SYNC_BUDGET_SECONDS;

try {
    foreach (['shops_checked', 'orders_refreshed', 'backfills_finished', 'payouts_new', 'payouts_updated', 'shops_purged', 'shop_errors'] as $metric) {
        cron_metric_set($metric, 0);
    }

    $shops = $pdo->prepare('SELECT id FROM shopify_shops WHERE environment = ? AND uninstalled_at IS NULL ORDER BY id');
    $shops->execute([current_environment()]);
    $shopIds = array_map('intval', $shops->fetchAll(PDO::FETCH_COLUMN));

    $tokenState = $pdo->prepare('SELECT access_token_enc, access_expires_at > NOW() AS recent FROM shopify_shops WHERE id = ? AND environment = ?');
    $failedShops = 0;
    $checkedShops = 0;
    $revoked = [];
    $tokenRenewed = false;
    foreach ($shopIds as $shopId) {
        if (microtime(true) >= $deadline) {
            cron_metric_incr('shops_deferred');
            continue;
        }
        $checkedShops++;
        cron_metric_incr('shops_checked');

        $tokenState->execute([$shopId, current_environment()]);
        $before = $tokenState->fetch();
        $outcome = shopify_sync_shop($pdo, $shopId, $deadline);
        $tokenState->execute([$shopId, current_environment()]);
        $after = $tokenState->fetch();
        if ($before !== false && $after !== false && $after['access_token_enc'] !== null && $after['access_token_enc'] !== $before['access_token_enc']) {
            $tokenRenewed = true;
        }

        if ($outcome === 'revoked') {
            $revoked[$shopId] = $before !== false && (int) $before['recent'] === 1;
        } elseif ($outcome === 'reopen') {
            cron_metric_incr('shops_need_reopen');
        } elseif ($outcome === 'failed') {
            $failedShops++;
            cron_metric_incr('shop_errors');
        }
    }

    $note = shopify_sync_apply_revoked($pdo, $revoked, $tokenRenewed, $failedShops);

    shopify_sync_purge($pdo);
    shopify_sync_tidy($pdo);

    $everyShopFailed = $checkedShops > 0 && $failedShops === $checkedShops;
    $status = $everyShopFailed || $note !== null ? 'error' : 'ok';
    cron_run_finish($pdo, $runId, $status, $note ?? ($everyShopFailed ? 'Every store failed; see the error log.' : null));
} catch (Throwable $e) {
    error_log('shopify_sync failed: ' . $e->getMessage());
    cron_run_finish($pdo, $runId, 'error', substr($e->getMessage(), 0, 500));
} finally {
    flock($lockHandle, LOCK_UN);
    fclose($lockHandle);
}
