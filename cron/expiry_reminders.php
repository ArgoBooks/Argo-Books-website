<?php
declare(strict_types=1);

/**
 * Emails the admin 30 days and again 7 days before each date in config/expiry_reminders.php, once each (read-me/Cron-jobs.md).
 *
 * Schedule: daily.
 *   15 8 * * * /usr/bin/php /home/argorobots/public_html/cron/expiry_reminders.php
 *
 * Flags:
 *   --dry-run   Work out what would be sent and record it on the Crons page; send and record nothing.
 */

// Only allow CLI, or CGI cron (no REMOTE_ADDR means not a web request).
if (php_sapi_name() !== 'cli' && !empty($_SERVER['REMOTE_ADDR'])) {
    http_response_code(403);
    die('Access denied. This script can only be run via CLI/cron.');
}

require_once __DIR__ . '/../db_connect.php';
require_once __DIR__ . '/../email_sender.php';
require_once __DIR__ . '/lib/run_tracker.php';
require_once __DIR__ . '/lib/owner_reminders.php';

global $pdo;

$dryRun = in_array('--dry-run', $argv ?? [], true);
$runId = cron_run_start($pdo, 'expiry_reminders');

try {
    $entries = require __DIR__ . '/../config/expiry_reminders.php';
    $noDate = expiry_entries_without_date($entries);
    cron_metric_set('entries', count($entries));
    cron_metric_set('no_date', $noDate);
    $noDateNote = $noDate > 0 ? $noDate . ' ' . ($noDate === 1 ? 'entry has' : 'entries have') . ' no date.' : null;

    $due = expiry_reminders_due($entries, new DateTimeImmutable('today'));
    cron_metric_set('due', count($due));

    $new = array_values(array_filter($due, static fn(array $d) => owner_reminder_sent_at($pdo, $d['key']) === null));
    cron_metric_set('already_sent', count($due) - count($new));

    if (!$new) {
        cron_run_finish($pdo, $runId, 'ok', $noDateNote);
        exit(0);
    }

    $names = implode(', ', array_map(static fn(array $d) => $d['entry']['name'] . ' (' . $d['entry']['expires'] . ')', $new));
    $summary = static fn(string $text): string => trim($text . ' ' . ($noDateNote ?? ''));

    if ($dryRun) {
        cron_run_finish($pdo, $runId, 'ok', $summary('[DRY RUN] Would send expiry reminders for ' . $names . '.'));
        exit(0);
    }

    if (!owner_reminders_can_send()) {
        cron_metric_set('not_production', 1);
        cron_run_finish($pdo, $runId, 'ok', $summary('Not production, nothing sent. Due: ' . $names . '.'));
        exit(0);
    }

    $sent = 0;
    $failed = [];
    foreach ($new as $d) {
        $entry = $d['entry'];
        $days = $d['daysLeft'];
        $when = $days < 0
            ? 'expired ' . abs($days) . ' day' . (abs($days) === 1 ? '' : 's') . ' ago'
            : ($days === 0 ? 'expires today' : 'expires in ' . $days . ' day' . ($days === 1 ? '' : 's'));

        $body = '
        <p><strong>' . htmlspecialchars($entry['name']) . '</strong> ' . $when . ', on
        <strong>' . htmlspecialchars($entry['expires']) . '</strong>.</p>

        <p>' . htmlspecialchars($entry['todo']) . '</p>

        <p>After renewing, put the new date in <code>config/expiry_reminders.php</code> on the website,
        so the next reminder comes in time.' . ($d['stage'] === '30' ? ' A last reminder comes 7 days before.' : '') . '</p>
';

        $subject = $entry['name'] . ' ' . $when;
        if (send_styled_email(admin_notification_email(), $subject, $body, $d['stage'] === '7' ? 'red' : 'orange')) {
            owner_reminder_mark($pdo, $d['key'], $subject);
            $sent++;
        } else {
            error_log('expiry_reminders: failed to send the reminder for ' . $entry['id']);
            $failed[] = $entry['name'];
        }
    }
    cron_metric_set('email_sent', $sent);

    if ($failed) {
        cron_run_finish($pdo, $runId, 'error', $summary('Could not send the reminder for ' . implode(', ', $failed) . '.'));
        exit(1);
    }
    cron_run_finish($pdo, $runId, 'ok', $summary('Sent reminders for ' . $names . '.'));

} catch (Throwable $e) {
    error_log('expiry_reminders: ' . $e->getMessage());
    cron_run_finish($pdo, $runId, 'error', $e->getMessage());
    exit(1);
}
