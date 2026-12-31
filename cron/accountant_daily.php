<?php
declare(strict_types=1);

// Argo accountants, daily: deletes copies and changes files past their 14 days and unfinished uploads, and updates verified accountants' levels. Pass --dry-run to only count.
// Schedule: 30 3 * * * /usr/bin/php /home/argorobots/public_html/cron/accountant_daily.php

if (php_sapi_name() !== 'cli' && !empty($_SERVER['REMOTE_ADDR'])) {
    http_response_code(403);
    exit('CLI only');
}

require_once __DIR__ . '/../db_connect.php';
require_once __DIR__ . '/lib/run_tracker.php';

$runId = cron_run_start($pdo, 'accountant_daily');
$dryRun = in_array('--dry-run', $argv ?? [], true);

try {
    require_once __DIR__ . '/../accountant_functions.php';
    require_once __DIR__ . '/../accountant_transfers.php';

    $cleanup = accountant_transfer_cleanup($dryRun);
    cron_metric_set('files_deleted', $cleanup['deleted']);
    cron_metric_set('uploads_abandoned', $cleanup['abandoned']);
    cron_metric_set('orphans_deleted', $cleanup['orphans']);
    cron_metric_set('mb_freed', (int) round($cleanup['bytes'] / 1048576));

    $held = (int) $pdo->query("SELECT COUNT(*) FROM accountant_transfers WHERE state = 'ready'")->fetchColumn();
    cron_metric_set('files_held', $held);

    $changed = 0;
    $checked = 0;
    $appEnv = $_ENV['APP_ENV'] ?? null;
    // Levels are counted with the environment-filtered helpers, so each environment's accountants are refreshed with it set as current.
    foreach (['production', 'sandbox'] as $environment) {
        $_ENV['APP_ENV'] = $environment;
        $stmt = $pdo->prepare("SELECT * FROM affiliates WHERE kind = 'accountant' AND status = 'approved' AND environment = ?");
        $stmt->execute([$environment]);
        foreach ($stmt->fetchAll() as $affiliate) {
            $checked++;
            $paying = accountant_counts($affiliate)['clients_on_premium'];
            $level = accountant_level_for($paying, true);
            if ($level !== $affiliate['level']) {
                $changed++;
                if (!$dryRun) {
                    accountant_refresh_level($affiliate, $paying);
                }
            }
        }
    }
    $_ENV['APP_ENV'] = $appEnv;
    cron_metric_set('accountants_checked', $checked);
    cron_metric_set('levels_changed', $changed);
    if ($dryRun) {
        cron_metric_set('mode', 'dry run');
    }

    cron_run_finish($pdo, $runId, 'ok', sprintf(
        '%s%d files deleted, %d unfinished uploads, %d orphans, %d levels changed',
        $dryRun ? 'Dry run: ' : '', $cleanup['deleted'], $cleanup['abandoned'], $cleanup['orphans'], $changed
    ));
} catch (Throwable $e) {
    error_log('accountant_daily failed: ' . $e->getMessage());
    cron_run_finish($pdo, $runId, 'error', substr($e->getMessage(), 0, 400));
    exit(1);
}
