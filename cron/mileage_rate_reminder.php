<?php
declare(strict_types=1);

/**
 * Emails the admin when any country's latest mileage rate period in resources/downloads/mileage/mileage.json ends within 30 days or has ended (read-me/Cron-jobs.md).
 *
 * Schedule: daily.
 *   5 8 * * * /usr/bin/php /home/argorobots/public_html/cron/mileage_rate_reminder.php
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
$runId = cron_run_start($pdo, 'mileage_rate_reminder');

try {
    $rateFile = __DIR__ . '/../resources/downloads/mileage/mileage.json';
    $filePresent = is_file($rateFile);
    cron_metric_set('file_present', $filePresent ? 1 : 0);

    $data = $filePresent ? json_decode((string) file_get_contents($rateFile), true) : null;
    if (!is_array($data)) {
        $problem = $filePresent ? 'mileage.json on the server will not parse' : 'There is no mileage.json on the server';
        error_log('mileage_rate_reminder: ' . $problem);
        cron_run_finish($pdo, $runId, 'error', $problem . ', so no period ends could be read.');
        exit(1);
    }

    cron_metric_set('countries_checked', count(mileage_latest_period_ends($data)));

    $due = mileage_periods_due($data, new DateTimeImmutable('today'));
    cron_metric_set('countries_due', count($due));

    $new = array_values(array_filter($due, static fn(array $d) => owner_reminder_sent_at($pdo, $d['key']) === null));
    cron_metric_set('already_sent', count($due) - count($new));

    if (!$new) {
        cron_run_finish($pdo, $runId, 'ok', $due ? 'Every country due was in an earlier email.' : null);
        exit(0);
    }

    $codes = implode(', ', array_map(static fn(array $d) => $d['country'] . ' ' . $d['ends'], $new));

    if ($dryRun) {
        cron_run_finish($pdo, $runId, 'ok', '[DRY RUN] Would send a mileage reminder for ' . $codes);
        exit(0);
    }

    if (!owner_reminders_can_send()) {
        cron_metric_set('not_production', 1);
        cron_run_finish($pdo, $runId, 'ok', 'Not production, nothing sent. Due: ' . $codes);
        exit(0);
    }

    $rows = '';
    foreach ($due as $d) {
        $when = $d['daysLeft'] < 0
            ? 'ended ' . abs($d['daysLeft']) . ' day' . (abs($d['daysLeft']) === 1 ? '' : 's') . ' ago'
            : ($d['daysLeft'] === 0 ? 'ends today' : 'ends in ' . $d['daysLeft'] . ' day' . ($d['daysLeft'] === 1 ? '' : 's'));
        $rows .= '<li><strong>' . htmlspecialchars($d['name']) . '</strong>: latest period runs to '
               . htmlspecialchars($d['ends']) . ', ' . $when . '</li>';
    }

    $subject = count($due) === 1
        ? 'Mileage rates for ' . $due[0]['name'] . ' run out on ' . $due[0]['ends']
        : 'Mileage rates for ' . count($due) . ' countries run out soon';

    $body = '
    <p>The mileage rates in <code>mileage.json</code> run out soon for these countries. After a
    country\'s last period ends, the app has no rate to price a trip there with.</p>
    <ul>' . $rows . '</ul>

    <p>Full instructions are in <code>docs/MileageRateUpdates.md</code> in the desktop repository,
    and the file\'s <code>sources</code> list says where each country\'s rate comes from.</p>

    <p>Rough steps:</p>
    <ol>
        <li>Look up each country\'s rate for the next period. When it has not changed, extend the
            period\'s <code>to</code> date or add a period with the same rate.</li>
        <li>Leave past periods alone, raise <code>revision</code> by one and set
            <code>reviewedOn</code> to today: the app only takes a higher revision.</li>
        <li>Upload it to <code>resources/downloads/mileage/</code> on this server, and commit the same
            file to <code>ArgoBooks.Core/Resources/Mileage/</code> in the desktop repository.</li>
    </ol>

    <p>Each country is mentioned once per period end, so adding a later period is what stops it
    coming back.</p>
';

    if (!send_styled_email(admin_notification_email(), $subject, $body, 'orange')) {
        error_log('mileage_rate_reminder: failed to send the reminder for ' . $codes);
        cron_run_finish($pdo, $runId, 'error', 'Could not send the reminder for ' . $codes);
        exit(1);
    }

    foreach ($due as $d) {
        owner_reminder_mark($pdo, $d['key'], 'Mileage period for ' . $d['country'] . ' ends ' . $d['ends']);
    }
    cron_metric_set('email_sent', 1);
    cron_run_finish($pdo, $runId, 'ok', 'Sent reminder for ' . $codes);

} catch (Throwable $e) {
    error_log('mileage_rate_reminder: ' . $e->getMessage());
    cron_run_finish($pdo, $runId, 'error', $e->getMessage());
    exit(1);
}
