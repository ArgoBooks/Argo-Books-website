<?php
require_once __DIR__ . '/pipeline.php';
require_once __DIR__ . '/web_txn.php';
require_once __DIR__ . '/gifts.php';

const PIXELTWIN_ORDER_IDLE_HOURS = 24;
const PIXELTWIN_POLL_GAP_SECONDS = 60;
const PIXELTWIN_START_TIMEOUT_MINUTES = 10;
const PIXELTWIN_JOB_TIMEOUT_MINUTES = 30;
const PIXELTWIN_PAYING_GIVE_UP_DAYS = 7;

/**
 * Counts one failed attempt against a running job that has gone quiet, under the same rule as a PixelLab failure.
 * The update re-checks the row, so a job another run has restarted since it was read is left alone.
 */
function pixeltwin_time_out_job(PDO $pdo, array $job): bool
{
    $stmt = $pdo->prepare(
        "UPDATE pixeltwin_jobs SET status = IF(attempts < ?, 'queued', 'failed'), error = 'Timed out'
         WHERE id = ? AND status = 'running' AND pixellab_job_id <=> ? AND updated_at = ?"
    );
    $stmt->execute([PIXELTWIN_MAX_ATTEMPTS, $job['id'], $job['pixellab_job_id'], $job['updated_at']]);
    return $stmt->rowCount() === 1;
}

/**
 * @return int how many jobs timed out
 */
function pixeltwin_time_out_stuck_jobs(PDO $pdo, array &$orderIds): int
{
    $stmt = $pdo->prepare(
        "SELECT * FROM pixeltwin_jobs
         WHERE status = 'running'
           AND ((pixellab_job_id IS NULL AND updated_at < NOW() - INTERVAL ? MINUTE) OR updated_at < NOW() - INTERVAL ? MINUTE)"
    );
    $stmt->execute([PIXELTWIN_START_TIMEOUT_MINUTES, PIXELTWIN_JOB_TIMEOUT_MINUTES]);

    $count = 0;
    foreach ($stmt->fetchAll() as $job) {
        if (pixeltwin_time_out_job($pdo, $job)) {
            $count++;
            $orderIds[(int) $job['order_id']] = true;
        }
    }
    return $count;
}

/**
 * @return string|null 'paid', 'unpaid' when the payer took nothing, or null when it could not tell; Stripe answers for a web order and Steam for the rest
 */
function pixeltwin_settle_payment(PDO $pdo, array $order): ?string
{
    if ($order['stripe_session_id'] === null) {
        return pixeltwin_settle_with_steam($pdo, $order);
    }
    // A page still open may yet be paid, so it stays undecided like an answer Stripe could not give.
    return match (pixeltwin_stripe_state($pdo, $order)) {
        'paid' => 'paid',
        'expired' => 'unpaid',
        default => null,
    };
}

/**
 * Asks Steam or Stripe about this environment's purchases left unfinished for a day, so one whose answer was lost is paid and not dropped.
 *
 * @return array{recovered:int, unconfirmed:int, expired:int}
 */
function pixeltwin_settle_idle_payments(PDO $pdo): array
{
    $stmt = $pdo->prepare(
        "SELECT *, last_used_at < NOW() - INTERVAL ? DAY AS abandoned FROM pixeltwin_orders
         WHERE environment = ? AND status = 'paying' AND last_used_at < NOW() - INTERVAL ? HOUR ORDER BY id"
    );
    $stmt->execute([PIXELTWIN_PAYING_GIVE_UP_DAYS, current_environment(), PIXELTWIN_ORDER_IDLE_HOURS]);
    $expire = $pdo->prepare(
        "UPDATE pixeltwin_orders SET status = 'expired', " . PIXELTWIN_CLEAR_PET_TEXT . " WHERE id = ? AND environment = ? AND status = 'paying' AND steam_order_id <=> ? AND stripe_session_id <=> ?"
    );

    $counts = ['recovered' => 0, 'unconfirmed' => 0, 'expired' => 0];
    foreach ($stmt->fetchAll() as $order) {
        $settled = pixeltwin_settle_payment($pdo, $order);
        if ($settled === 'paid') {
            $counts['recovered']++;
            continue;
        }
        if ($settled === null) {
            if ((int) $order['abandoned'] !== 1) {
                $counts['unconfirmed']++;
                error_log('pixeltwin cron: the payer could not say whether order ' . $order['id'] . ' was paid');
                continue;
            }
            error_log('pixeltwin cron: giving up on order ' . $order['id'] . ' after the payer could not confirm its payment for a week');
        }
        $expire->execute([$order['id'], current_environment(), $order['steam_order_id'], $order['stripe_session_id']]);
        $counts['expired'] += $expire->rowCount();
    }
    return $counts;
}

/**
 * Expires unpaid orders left for a day, wiping their pet text, and clears this environment's photos left for a day; the order stays.
 *
 * @return array{expired:int, photos_deleted:int}
 */
function pixeltwin_expire_idle_orders(PDO $pdo): array
{
    // Another environment's purchase is settled by its own cron, except a sandbox one, where no money moves.
    $expire = $pdo->prepare(
        "UPDATE pixeltwin_orders SET status = 'expired', " . PIXELTWIN_CLEAR_PET_TEXT . "
         WHERE (status = 'checked' OR (status = 'paying' AND environment <> ? AND environment <> 'production'))
           AND last_used_at < NOW() - INTERVAL ? HOUR"
    );
    $expire->execute([current_environment(), PIXELTWIN_ORDER_IDLE_HOURS]);
    $expired = $expire->rowCount();

    // Each environment's photos live on its own server's disk, so only this one's can be deleted here.
    $idle = $pdo->prepare("SELECT id, photo_file FROM pixeltwin_orders WHERE environment = ? AND photo_file IS NOT NULL AND last_used_at < NOW() - INTERVAL ? HOUR");
    $idle->execute([current_environment(), PIXELTWIN_ORDER_IDLE_HOURS]);
    $clear = $pdo->prepare('UPDATE pixeltwin_orders SET photo_file = NULL WHERE id = ? AND photo_file = ? AND last_used_at < NOW() - INTERVAL ? HOUR');

    $deleted = 0;
    foreach ($idle->fetchAll() as $order) {
        $clear->execute([$order['id'], $order['photo_file'], PIXELTWIN_ORDER_IDLE_HOURS]);
        if ($clear->rowCount() === 1) {
            pixeltwin_photo_delete($order['photo_file']);
            $deleted++;
        }
    }
    return ['expired' => $expired, 'photos_deleted' => $deleted];
}

/**
 * Removes the clip folders of delivered orders after a day and of expired orders at once.
 * It walks the folders on disk, so the work follows what is stored and not the whole order history.
 */
function pixeltwin_delete_finished_folders(PDO $pdo): int
{
    $root = pixeltwin_config()['storage_dir'];
    $find = $pdo->prepare('SELECT status, last_used_at < NOW() - INTERVAL ? HOUR AS idle FROM pixeltwin_orders WHERE id = ? AND environment = ?');

    $deleted = 0;
    foreach (glob($root . '/[0-9]*', GLOB_ONLYDIR) ?: [] as $dir) {
        $find->execute([PIXELTWIN_ORDER_IDLE_HOURS, basename($dir), current_environment()]);
        $order = $find->fetch();
        if ($order && ($order['status'] === 'expired' || ($order['status'] === 'delivered' && (int) $order['idle'] === 1))) {
            pixeltwin_delete_dir($dir);
            $deleted++;
        }
    }
    return $deleted;
}

/**
 * Advances this environment's orders in progress that no player has polled for a minute, and collects clips still running for a failed or delivered order.
 *
 * @return array{advanced:int, failed:int}
 */
function pixeltwin_advance_idle_orders(PDO $pdo): array
{
    $stmt = $pdo->prepare(
        "SELECT o.id FROM pixeltwin_orders o
         WHERE o.environment = ? AND o.last_used_at < NOW() - INTERVAL ? SECOND
           AND (o.status IN ('drawing','animating')
                OR (o.status IN ('failed','delivered') AND EXISTS (SELECT 1 FROM pixeltwin_jobs j WHERE j.order_id = o.id AND j.status = 'running')))
         ORDER BY o.id"
    );
    $stmt->execute([current_environment(), PIXELTWIN_POLL_GAP_SECONDS]);

    $advanced = 0;
    $failed = 0;
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $id) {
        try {
            pixeltwin_advance($pdo, (int) $id);
            $advanced++;
        } catch (Throwable $e) {
            $failed++;
            error_log('pixeltwin cron: order ' . $id . ' could not advance: ' . $e->getMessage());
        }
    }
    return ['advanced' => $advanced, 'failed' => $failed];
}

/**
 * One cron pass; time-outs and checked-order expiry cover every environment, and advancing, payments and the disk only this one.
 *
 * @return array{advanced:int, photos_deleted:int, expired:int, folders_deleted:int, jobs_timed_out:int, advance_failed:int, payments_recovered:int, payments_unconfirmed:int, gifts_recovered:int, gifts_checked:int}
 */
function pixeltwin_cron_run(PDO $pdo): array
{
    // Polling comes first so a job that finished late is collected before the timeout can fail it.
    $advance = pixeltwin_advance_idle_orders($pdo);

    $timedOutOrders = [];
    $timedOut = pixeltwin_time_out_stuck_jobs($pdo, $timedOutOrders);
    foreach (array_keys($timedOutOrders) as $orderId) {
        try {
            pixeltwin_advance($pdo, $orderId);
        } catch (Throwable $e) {
            $advance['failed']++;
            error_log('pixeltwin cron: order ' . $orderId . ' could not advance after a timeout: ' . $e->getMessage());
        }
    }

    $payments = pixeltwin_settle_idle_payments($pdo);
    $gifts = pixeltwin_settle_open_gifts($pdo);
    $idle = pixeltwin_expire_idle_orders($pdo);

    return [
        'advanced' => $advance['advanced'],
        'photos_deleted' => $idle['photos_deleted'],
        'expired' => $idle['expired'] + $payments['expired'],
        'folders_deleted' => pixeltwin_delete_finished_folders($pdo),
        'jobs_timed_out' => $timedOut,
        'advance_failed' => $advance['failed'],
        'payments_recovered' => $payments['recovered'],
        'payments_unconfirmed' => $payments['unconfirmed'],
        'gifts_recovered' => $gifts['recovered'],
        'gifts_checked' => $gifts['checked'],
    ];
}
