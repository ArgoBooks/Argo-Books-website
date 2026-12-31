<?php
declare(strict_types=1);

// Gives sharers their Refer a friend months: a month is earned once a friend's first payment has gone the hold period without a refund, then it moves a paying sharer's next payment back or extends the free Premium of a sharer on the Free plan.
// Daily at 5:20 AM: 20 5 * * * /usr/bin/php /home/argorobots/public_html/cron/refer_friend_months.php

set_time_limit(300);

if (php_sapi_name() !== 'cli' && !empty($_SERVER['REMOTE_ADDR'])) {
    http_response_code(403);
    exit('CLI only');
}

require_once __DIR__ . '/../refer_friend.php';
require_once __DIR__ . '/lib/run_tracker.php';

if (!$pdo instanceof PDO) {
    error_log('refer_friend_months: no database connection, so no free months were given');
    exit(1);
}

$dryRun = in_array('--dry-run', $argv ?? [], true);
$runId = cron_run_start($pdo, 'refer_friend_months');

try {
    $env = current_environment();
    if ($dryRun) {
        $due = $pdo->prepare(
            'SELECT COUNT(*) FROM refer_friends f
              WHERE f.environment = ? AND f.earned_at IS NULL AND f.refused IS NULL
                AND ' . refer_first_paid_sql('f') . ' <= NOW() - INTERVAL ? DAY'
        );
        $due->execute([$env, affiliate_hold_days()]);
        cron_metric_set('months_due', (int) $due->fetchColumn());
    } else {
        $earned = refer_earn_months($pdo);
        cron_metric_incr('months_earned', $earned['earned']);
        cron_metric_incr('refused_self', $earned['self']);
    }

    $waitingByLink = $pdo->prepare(
        'SELECT link_id, COUNT(*) AS months FROM refer_friends
          WHERE environment = ? AND earned_at IS NOT NULL AND refused IS NULL AND applied_at IS NULL
          GROUP BY link_id'
    );
    $waitingByLink->execute([$env]);
    $failed = 0;
    foreach ($waitingByLink->fetchAll(PDO::FETCH_ASSOC) as $waiting) {
        if ($dryRun) {
            cron_metric_incr('months_to_give', (int) $waiting['months']);
            continue;
        }
        $link = refer_link_by_id($pdo, (int) $waiting['link_id']);
        if ($link === null) {
            continue;
        }
        try {
            $result = refer_apply_months($pdo, $link);
            if ($result === 'stripe') {
                cron_metric_incr('months_moved', (int) $waiting['months']);
            } elseif ($result === 'free') {
                cron_metric_incr('months_premium_on', (int) $waiting['months']);
            }
        } catch (Throwable $e) {
            $failed++;
            cron_metric_incr('links_failed');
            error_log('refer_friend_months: link ' . $link['id'] . ' failed: ' . $e->getMessage());
        }
    }

    $left = $pdo->prepare('SELECT COUNT(*) FROM refer_friends WHERE environment = ? AND earned_at IS NOT NULL AND refused IS NULL AND applied_at IS NULL');
    $left->execute([$env]);
    cron_metric_set('months_waiting', (int) $left->fetchColumn());

    if ($failed > 0) {
        cron_run_finish($pdo, $runId, 'error', $failed . ' sharers could not be given their months; error_log has the reason.');
    } else {
        cron_run_finish($pdo, $runId, 'ok', $dryRun ? 'Dry run: nothing was changed.' : null);
    }
} catch (Throwable $e) {
    error_log('refer_friend_months: ' . $e->getMessage());
    cron_run_finish($pdo, $runId, 'error', $e->getMessage());
    exit(1);
}
