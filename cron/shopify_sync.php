<?php
declare(strict_types=1);

/** Keeps each Shopify store's orders, backfill, payouts and plan current, purges stores uninstalled over 30 days ago and tidies old ids and codes. */

// Schedule: every 15 minutes.
//   */15 * * * * /usr/bin/php /home/argorobots/public_html/cron/shopify_sync.php

if (php_sapi_name() !== 'cli' && !empty($_SERVER['REMOTE_ADDR'])) {
    http_response_code(403);
    exit('CLI only');
}

require_once __DIR__ . '/../db_connect.php';
require_once __DIR__ . '/../shopify/lib/orders.php';
require_once __DIR__ . '/../shopify/lib/backfill.php';
require_once __DIR__ . '/../shopify/lib/payouts.php';
require_once __DIR__ . '/../shopify/lib/webhooks.php';
require_once __DIR__ . '/../shopify/lib/billing.php';
require_once __DIR__ . '/lib/run_tracker.php';

const SHOPIFY_SYNC_DRAIN_ROUNDS = 10;
const SHOPIFY_SYNC_PURGE_DAYS = 30;
const SHOPIFY_SYNC_WEBHOOK_ID_DAYS = 7;
const SHOPIFY_SYNC_ACCESS_LOG_DAYS = 365;
// One minute short of the schedule, so a store read late in one run is still due in the next.
const SHOPIFY_SYNC_PAYOUT_MINUTES = 14;
// Reads already started can run past the deadline, so ten minutes leaves room before the next run; the test runner sets it lower.
if (!defined('SHOPIFY_SYNC_BUDGET_SECONDS')) {
    define('SHOPIFY_SYNC_BUDGET_SECONDS', 600);
}

/**
 * Bring one store up to date, counting what it did; returns ok, failed, revoked (Shopify refused its token with 401), reopen or client_refused (Shopify refused this server's client secret).
 */
function shopify_sync_shop(PDO $pdo, int $shopId, float $deadline): string
{
    $failed = false;
    $deferred = false;
    $step = static function (string $name, callable $work) use ($shopId, &$failed): void {
        try {
            $work();
        } catch (ShopifyReauthNeeded | ShopifyClientRefused $e) {
            throw $e;
        } catch (Throwable $e) {
            error_log('shopify_sync: ' . $name . ' for shop ' . $shopId . ' failed: ' . $e->getMessage());
            $failed = true;
        }
    };

    try {
        $step('order refresh', static function () use ($pdo, $shopId, $deadline, &$deferred): void {
            for ($round = 0; $round < SHOPIFY_SYNC_DRAIN_ROUNDS; $round++) {
                $failures = null;
                $read = shopify_queue_drain($pdo, $shopId, 50, $failures);
                cron_metric_incr('orders_refreshed', $read);
                cron_metric_incr('order_reads_failed', $failures['failed']);
                cron_metric_incr('order_reads_dropped', $failures['dropped']);
                if ($read < 50) {
                    return;
                }
                if (microtime(true) >= $deadline) {
                    $deferred = true;
                    return;
                }
            }
        });

        $step('backfill', static function () use ($pdo, $shopId, $deadline): void {
            $outcome = shopify_backfill_finish($pdo, $shopId);
            if ($outcome === 'idle') {
                $outcome = shopify_backfill_page_through($pdo, $shopId, $deadline);
            }
            $metric = ['done' => 'backfills_finished', 'failed' => 'backfills_failed', 'retry' => 'backfill_retries'][$outcome] ?? null;
            if ($metric !== null) {
                cron_metric_incr($metric);
            }
        });

        // Starts the backfill an earlier start date, newly approved full order history or a failed first read still owes.
        $step('backfill catch-up', static function () use ($pdo, $shopId): void {
            $shop = shopify_shop($pdo, $shopId);
            if ($shop !== null && shopify_backfill_catch_up($pdo, $shop, new DateTimeImmutable('now')) === 'started') {
                cron_metric_incr('backfills_started');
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
    } catch (ShopifyClientRefused $e) {
        error_log('shopify_sync: shop ' . $shopId . ': ' . $e->getMessage());
        return 'client_refused';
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
 * @param list<int> $revoked
 */
function shopify_sync_apply_revoked(PDO $pdo, array $revoked, bool $tokenRenewed, int &$failedShops): ?string
{
    if ($revoked === []) {
        return null;
    }

    $trusted = $tokenRenewed;
    if (!$trusted && count($revoked) === 1) {
        $trusted = shopify_sync_probe_token($pdo, $revoked) === true;
    }
    if (!$trusted) {
        $refused = count($revoked) === 1 ? '1 store refused its token' : count($revoked) . ' stores refused their tokens';
        error_log('shopify_sync: ' . $refused . ' and no renewal worked; check SHOPIFY_API_KEY and SHOPIFY_API_SECRET. No store was marked uninstalled.');
        cron_metric_incr('shops_need_reopen', count($revoked));
        return $refused . ' and no renewal worked; check the Shopify app settings in .env.';
    }

    foreach ($revoked as $shopId) {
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
 * Read again the plan of each store whose billing cycle ends within the hour, so a renewal moves its Premium end date and a cancellation ends it; returns the plan checks tried and the ones that failed, leaving out those the time budget deferred.
 */
function shopify_sync_plans(PDO $pdo, float $deadline): array
{
    $tried = 0;
    $failed = 0;
    $stmt = $pdo->prepare(
        'SELECT id FROM shopify_shops
         WHERE environment = ? AND uninstalled_at IS NULL AND plan_cycle_end_at < DATE_ADD(NOW(), INTERVAL 1 HOUR)
         ORDER BY plan_cycle_end_at, id'
    );
    $stmt->execute([current_environment()]);

    foreach (array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)) as $shopId) {
        if (microtime(true) >= $deadline) {
            cron_metric_incr('plans_deferred');
            continue;
        }
        $tried++;
        try {
            shopify_plan_sync($pdo, $shopId);
            cron_metric_incr('plans_rechecked');
        } catch (Throwable $e) {
            error_log('shopify_sync: plan check for shop ' . $shopId . ' failed: ' . $e->getMessage());
            cron_metric_incr('shop_errors');
            $failed++;
        }
    }
    return [$tried, $failed];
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
 * Delete webhook ids past Shopify's retry window, pairing codes that expired over a day ago and access log rows over a year old.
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

    $log = $pdo->prepare('DELETE FROM shopify_data_access_log WHERE environment = ? AND accessed_at < DATE_SUB(NOW(), INTERVAL ' . SHOPIFY_SYNC_ACCESS_LOG_DAYS . ' DAY)');
    $log->execute([$env]);
    cron_metric_incr('access_log_deleted', $log->rowCount());
}

global $pdo;

// The dev host runs this cron too and cron_runs has no environment column, so each environment records its runs under its own name.
$cronName = current_environment() === 'production' ? 'shopify_sync' : 'shopify_sync_sandbox';

// A second run would read the same stores' queues and payouts again while the first is still reading them.
$lockFile = __DIR__ . '/logs/shopify_sync.lock';
if (!is_dir(__DIR__ . '/logs')) {
    @mkdir(__DIR__ . '/logs', 0755, true);
}
$lockHandle = fopen($lockFile, 'c');
if ($lockHandle === false || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
    // A run still going is not an error, but a lock that cannot be opened stops every run, so it is one.
    $skipNote = $lockHandle === false ? "cannot open $lockFile (check permissions)" : 'Skipped: a previous run still holds the lock.';
    cron_run_finish($pdo, cron_run_start($pdo, $cronName), $lockHandle === false ? 'error' : 'ok', $skipNote);
    return;
}

$runId = cron_run_start($pdo, $cronName);
$deadline = microtime(true) + SHOPIFY_SYNC_BUDGET_SECONDS;

try {
    foreach (['shops_checked', 'orders_refreshed', 'order_reads_failed', 'order_reads_dropped', 'backfills_finished', 'backfills_started', 'payouts_new', 'payouts_updated', 'plans_rechecked', 'plans_deferred', 'shops_purged', 'shop_errors'] as $metric) {
        cron_metric_set($metric, 0);
    }

    // Plans go first because a renewal read late lets a paying store's Premium lapse, and each takes one short call.
    [$plansTried, $plansFailed] = shopify_sync_plans($pdo, $deadline);

    // Stores read longest ago go first, so the ones a run's time budget left out are read first by the next.
    $shops = $pdo->prepare('SELECT id FROM shopify_shops WHERE environment = ? AND uninstalled_at IS NULL ORDER BY payouts_checked_at IS NOT NULL, payouts_checked_at, id');
    $shops->execute([current_environment()]);
    $shopIds = array_map('intval', $shops->fetchAll(PDO::FETCH_COLUMN));

    $tokenState = $pdo->prepare('SELECT access_token_enc FROM shopify_shops WHERE id = ? AND environment = ?');
    $failedShops = 0;
    $checkedShops = 0;
    $revoked = [];
    $tokenRenewed = false;
    $clientRefused = false;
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
            $revoked[] = $shopId;
        } elseif ($outcome === 'reopen') {
            cron_metric_incr('shops_need_reopen');
        } elseif ($outcome === 'failed' || $outcome === 'client_refused') {
            $clientRefused = $clientRefused || $outcome === 'client_refused';
            $failedShops++;
            cron_metric_incr('shop_errors');
        }
    }

    $note = shopify_sync_apply_revoked($pdo, $revoked, $tokenRenewed, $failedShops);
    shopify_sync_purge($pdo);
    shopify_sync_tidy($pdo);

    $everyShopFailed = $checkedShops > 0 && $failedShops === $checkedShops;
    $note ??= $everyShopFailed ? 'Every store failed; see the error log.' : null;
    if ($clientRefused) {
        $note = trim(($note ?? '') . ' Shopify refused the app\'s client id or secret; check SHOPIFY_API_KEY and SHOPIFY_API_SECRET.');
    }
    // The store reads use each store's own token, so they keep working while a bad Partner API setting stops every plan renewal.
    if ($plansTried > 0 && $plansFailed === $plansTried) {
        $note = trim(($note ?? '') . ' Every plan check failed; check SHOPIFY_PARTNER_TOKEN and SHOPIFY_APP_GID.');
    }
    cron_run_finish($pdo, $runId, $note === null ? 'ok' : 'error', $note);
} catch (Throwable $e) {
    error_log('shopify_sync failed: ' . $e->getMessage());
    cron_run_finish($pdo, $runId, 'error', substr($e->getMessage(), 0, 500));
} finally {
    flock($lockHandle, LOCK_UN);
    fclose($lockHandle);
}
