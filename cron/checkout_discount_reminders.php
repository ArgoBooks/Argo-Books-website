<?php
declare(strict_types=1);

/**
 * Emails a buyer who started Premium with a checkout code's free months a week before their first payment (read-me/Cron-jobs.md).
 *
 * Schedule: daily. Each run covers first payments due between six and seven days from now, so a missed day skips that day's reminders.
 *   35 8 * * * /usr/bin/php /home/argorobots/public_html/cron/checkout_discount_reminders.php
 *
 * Flags:
 *   --dry-run   Work out who would get a reminder and record that on the Crons page; send and record nothing.
 */

// Only allow CLI, or CGI cron (no REMOTE_ADDR means not a web request).
if (php_sapi_name() !== 'cli' && !empty($_SERVER['REMOTE_ADDR'])) {
    http_response_code(403);
    die('Access denied. This script can only be run via CLI/cron.');
}

require_once __DIR__ . '/../db_connect.php';
require_once __DIR__ . '/../checkout_discounts.php';
require_once __DIR__ . '/../partners/lib/partner_mail.php';
require_once __DIR__ . '/lib/run_tracker.php';

global $pdo;

$dryRun = in_array('--dry-run', $argv ?? [], true);

// Two runs at once could both send a reminder before either marks it sent.
$lockFile = __DIR__ . '/logs/checkout_discount_reminders.lock';
$lockHandle = @fopen($lockFile, 'c');
if ($lockHandle === false || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
    $skipNote = $lockHandle === false ? "cannot open $lockFile (check permissions)" : 'Skipped: a previous run still holds the lock.';
    cron_run_finish($pdo, cron_run_start($pdo, 'checkout_discount_reminders'), $lockHandle === false ? 'error' : 'ok', $skipNote);
    exit(0);
}

$runId = cron_run_start($pdo, 'checkout_discount_reminders');

try {
    $due = checkout_discount_due_reminders($pdo);
    cron_metric_set('due', count($due));

    if ($dryRun) {
        cron_run_finish($pdo, $runId, 'ok', '[DRY RUN] Would send ' . count($due) . ' reminder' . (count($due) === 1 ? '' : 's') . '.');
        exit(0);
    }

    $failed = 0;
    foreach ($due as $use) {
        $email = trim((string) ($use['email'] ?? ''));
        if ($email === '') {
            cron_metric_incr('no_email');
            checkout_discount_mark_reminded($pdo, $use);
            continue;
        }
        [$subject, $html] = checkout_discount_reminder_email($use);
        if (partner_mail($email, $subject, $html)) {
            checkout_discount_mark_reminded($pdo, $use);
            cron_metric_incr('sent');
        } else {
            $failed++;
            cron_metric_incr('send_failed');
            error_log("checkout_discount_reminders: the reminder for use {$use['id']} did not send");
        }
    }

    cron_run_finish($pdo, $runId, $failed > 0 ? 'error' : 'ok', $failed > 0 ? "$failed reminder" . ($failed === 1 ? '' : 's') . ' did not send. The reason is in the error log.' : null);
    exit($failed > 0 ? 1 : 0);
} catch (Throwable $e) {
    error_log('checkout_discount_reminders: ' . $e->getMessage());
    cron_run_finish($pdo, $runId, 'error', $e->getMessage());
    exit(1);
}
