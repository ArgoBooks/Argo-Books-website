<?php
declare(strict_types=1);

/**
 * Keeps Pixel Twin orders moving and cleans up after them.
 *
 * Polls PixelLab for orders no player is watching, times out jobs that have gone quiet,
 * asks Steam about purchases left unfinished, asks Stripe about photo pet gifts the webhook missed, expires unpaid orders left for a day
 * and deletes the photos and clip folders that are due.
 * The photo deletion is a promise made to players, so a run that cannot happen is reported
 * through cron_runs like any other failure.
 *
 */

// Schedule: every 5 minutes.
//   */5 * * * * /usr/bin/php /home/argorobots/public_html/cron/pixeltwin.php

if (php_sapi_name() !== 'cli' && !empty($_SERVER['REMOTE_ADDR'])) {
    http_response_code(403);
    exit('CLI only');
}

require_once __DIR__ . '/../db_connect.php';
require_once __DIR__ . '/../pixeltwin/lib/cron.php';
require_once __DIR__ . '/lib/run_tracker.php';

global $pdo;

// Overlapping runs would poll the same jobs twice.
$lockFile = __DIR__ . '/logs/pixeltwin.lock';
$lockHandle = fopen($lockFile, 'c');
if ($lockHandle === false || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
    // A run still going is not an error, but a lock that cannot be opened stops every run, so it is one.
    $skipNote = $lockHandle === false ? "cannot open $lockFile (check permissions)" : 'Skipped: a previous run still holds the lock.';
    cron_run_finish($pdo, cron_run_start($pdo, 'pixeltwin'), $lockHandle === false ? 'error' : 'ok', $skipNote);
    exit(0);
}

$runId = cron_run_start($pdo, 'pixeltwin');

try {
    $counts = pixeltwin_cron_run($pdo);
    foreach ($counts as $name => $value) {
        cron_metric_set($name, $value);
    }
    cron_run_finish(
        $pdo,
        $runId,
        'ok',
        sprintf(
            '%d advanced, %d timed out, %d payments recovered, %d expired, %d photos and %d folders deleted',
            $counts['advanced'], $counts['jobs_timed_out'], $counts['payments_recovered'], $counts['expired'], $counts['photos_deleted'], $counts['folders_deleted']
        )
    );
} catch (Throwable $e) {
    error_log('pixeltwin cron failed: ' . $e->getMessage());
    cron_run_finish($pdo, $runId, 'error', substr($e->getMessage(), 0, 500));
} finally {
    flock($lockHandle, LOCK_UN);
    fclose($lockHandle);
}
