<?php
declare(strict_types=1);

/**
 * Deletes catch-up bookkeeping jobs past their expiry date, with everything read from their files, so the promised removal happens even when nobody starts a job.
 *
 * Schedule: daily at 3:15 AM.
 *   15 3 * * * /usr/bin/php /home/argorobots/public_html/cron/catchup_purge.php
 */

set_time_limit(300);

if (php_sapi_name() !== 'cli' && !empty($_SERVER['REMOTE_ADDR'])) {
    http_response_code(403);
    exit('CLI only');
}

require_once __DIR__ . '/../catch-up-bookkeeping/lib/jobs.php';
require_once __DIR__ . '/lib/run_tracker.php';

if (!$pdo instanceof PDO) {
    error_log('catchup_purge: no database connection, so nothing was purged');
    exit(1);
}

$runId = cron_run_start($pdo, 'catchup_purge');

try {
    $startedAt = (string) $pdo->query('SELECT NOW()')->fetchColumn();
    $left = 0;
    // The dev host shares this database, so its sandbox jobs are purged here as well.
    foreach (['production', 'sandbox'] as $environment) {
        for ($batch = 0; $batch < 200; $batch++) {
            $removed = cu_purge_expired_batch($pdo, $environment, 500);
            cron_metric_incr('jobs_removed', $removed['jobs']);
            cron_metric_incr('files_removed', $removed['files']);
            if ($removed['jobs'] < 500) {
                break;
            }
        }
        $count = $pdo->prepare('SELECT COUNT(*) FROM catchup_jobs WHERE environment = ? AND expires_at <= ?');
        $count->execute([$environment, $startedAt]);
        $left += (int) $count->fetchColumn();
    }
    cron_metric_set('expired_left', $left);
    cron_run_finish($pdo, $runId, $left === 0 ? 'ok' : 'error', $left === 0 ? null : $left . ' expired jobs could not be deleted.');
} catch (Throwable $e) {
    error_log('catchup_purge: ' . $e->getMessage());
    cron_run_finish($pdo, $runId, 'error', $e->getMessage());
    exit(1);
}
