<?php
declare(strict_types=1);

/**
 * onboarding_emails.php
 *
 * Sends each onboarding subscriber the step of the series that is due (read-me/Cron-jobs.md).
 *
 * Schedule: daily at 10:00 AM.
 *   0 10 * * * /usr/bin/php /home/argorobots/public_html/cron/onboarding_emails.php
 *
 * Flags:
 *   --dry-run   Work out what would be sent and record it on the Crons page; send and log nothing.
 */

set_time_limit(300);

// CLI/cron only (a web request has REMOTE_ADDR; cron/CLI does not).
if (php_sapi_name() !== 'cli' && !empty($_SERVER['REMOTE_ADDR'])) {
    http_response_code(403);
    die('Access denied. This script can only be run via CLI/cron.');
}

require_once __DIR__ . '/../vendor/autoload.php';
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/..');
$dotenv->load();

require_once __DIR__ . '/../db_connect.php';
require_once __DIR__ . '/lib/onboarding_helpers.php';
require_once __DIR__ . '/lib/run_tracker.php';

global $pdo;

// Keeps one run well inside Resend's rate limits and the script's time budget; anyone left over is first in line tomorrow.
const ONBOARDING_RUN_CAP = 200;

$dryRun = in_array('--dry-run', $argv ?? [], true);

/** Records a failure that happens before the run proper can start, then stops. */
function onboarding_abort(PDO $pdo, string $message): never
{
    error_log('onboarding_emails: ' . $message);
    try {
        cron_run_finish($pdo, cron_run_start($pdo, 'onboarding_emails'), 'error', $message);
    } catch (Throwable $e) {
        error_log('onboarding_emails: could not record the failure: ' . $e->getMessage());
    }
    exit(1);
}

$lockDir = __DIR__ . '/logs';
if (!is_dir($lockDir) && !@mkdir($lockDir, 0755, true) && !is_dir($lockDir)) {
    onboarding_abort($pdo, "cannot create $lockDir (check permissions)");
}
$lockFile = $lockDir . '/onboarding_emails.lock';
$lock = fopen($lockFile, 'c');
if ($lock === false) {
    onboarding_abort($pdo, "cannot open $lockFile (check permissions)");
}
if (!flock($lock, LOCK_EX | LOCK_NB)) {
    cron_run_finish($pdo, cron_run_start($pdo, 'onboarding_emails'), 'ok', 'Skipped: a previous run still holds the lock.');
    exit(0);
}

$logFile = $lockDir . '/onboarding_emails_' . date('Y-m-d') . '.log';
$logLine = static function (string $msg) use ($logFile): void {
    @file_put_contents($logFile, '[' . date('H:i:s') . '] ' . $msg . "\n", FILE_APPEND);
};

$runId = cron_run_start($pdo, 'onboarding_emails');
$environment = current_environment();
$sent = 0;
$wouldSend = [];
$stopped = 0;
$skipped = 0;
$failed = 0;

try {
    $candidates = onboarding_candidates($pdo, $environment);
    cron_metric_incr('subscribers_checked', count($candidates));

    foreach ($candidates as $sub) {
        if ($sent + array_sum($wouldSend) >= ONBOARDING_RUN_CAP) {
            $logLine('Run cap of ' . ONBOARDING_RUN_CAP . ' reached; the rest wait for the next run.');
            break;
        }

        $email = (string) $sub['email'];
        $due = onboarding_due_step((int) $sub['days_since'], onboarding_sent_steps($pdo, $email));
        if ($due['step'] === null) {
            continue;
        }
        $step = $due['step'];

        if (onboarding_has_premium($pdo, $email, $environment)) {
            $stopped++;
            if (!$dryRun) {
                mark_marketing_sent($email, ONBOARDING_STOPPED_CONTEXT, (int) $sub['id']);
                cron_metric_incr('series_stopped');
            }
            $logLine(($dryRun ? 'DRY RUN would stop ' : 'Stopped ') . "subscriber {$sub['id']}: the address has Premium.");
            continue;
        }

        // Read again at send time, so someone who unsubscribed since the list was read is not sent anything.
        if (!should_send_marketing_email($email, 'onboarding')) {
            $stopped++;
            if (!$dryRun) {
                cron_metric_incr('series_stopped');
            }
            continue;
        }

        if ($dryRun) {
            $wouldSend[$step] = ($wouldSend[$step] ?? 0) + 1;
            $skipped += count($due['passed_over']);
            $logLine("DRY RUN would send $step to subscriber {$sub['id']} (day {$sub['days_since']}, country " . ($sub['country'] ?: 'none') . ')');
            continue;
        }

        $ok = false;
        try {
            $ok = onboarding_send($sub, $step);
        } catch (Throwable $e) {
            error_log("onboarding_emails: send of $step to subscriber {$sub['id']} failed: " . $e->getMessage());
        }

        if ($ok) {
            $sent++;
            cron_metric_incr('emails_sent');
            cron_metric_incr($step . '_sent');
            if ($due['passed_over']) {
                $skipped += count($due['passed_over']);
                cron_metric_incr('steps_skipped', count($due['passed_over']));
            }
            $logLine("Sent $step to subscriber {$sub['id']} (day {$sub['days_since']})");
        } else {
            $failed++;
            cron_metric_incr('emails_failed');
            $logLine("FAILED $step to subscriber {$sub['id']}");
        }
    }

    if ($dryRun) {
        $parts = [];
        foreach ($wouldSend as $step => $n) {
            $parts[] = "$step $n";
        }
        $summary = '[DRY RUN] Would send ' . array_sum($wouldSend) . ($parts ? ' (' . implode(', ', $parts) . ')' : '')
            . ", stop $stopped, skip $skipped. Nothing was sent.";
    } else {
        $summary = "Sent $sent, stopped $stopped, skipped $skipped, failed $failed.";
    }
    $logLine($summary);

    cron_run_finish($pdo, $runId, 'ok', $summary);
} catch (Throwable $e) {
    error_log('onboarding_emails cron error: ' . $e->getMessage());
    $logLine('ERROR: ' . $e->getMessage());
    cron_run_finish($pdo, $runId, 'error', $e->getMessage());
} finally {
    flock($lock, LOCK_UN);
    fclose($lock);
}
