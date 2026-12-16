<?php
declare(strict_types=1);

/**
 * Emails the admin each December and June to check the CRA and IRS mileage rates the desktop app reads from resources/downloads/mileage/mileage.json.
 *
 * Schedule: daily.
 *   5 8 * * * /usr/bin/php /home/argorobots/public_html/cron/mileage_rate_reminder.php
 */

// Only allow CLI, or CGI cron (no REMOTE_ADDR means not a web request).
if (php_sapi_name() !== 'cli' && !empty($_SERVER['REMOTE_ADDR'])) {
    http_response_code(403);
    die('Access denied. This script can only be run via CLI/cron.');
}

require_once __DIR__ . '/../db_connect.php';
require_once __DIR__ . '/../email_sender.php';
require_once __DIR__ . '/lib/run_tracker.php';

global $pdo;

$runId = cron_run_start($pdo, 'mileage_rate_reminder');

try {

$month = (int) date('n');
$day   = (int) date('j');

if (($month !== 12 && $month !== 6) || $day < 10 || $day > 20) {
    cron_metric_set('in_window', 0);
    cron_run_finish($pdo, $runId, 'ok');
    exit(0);
}

cron_metric_set('in_window', 1);

$window     = date('Y-m');
$monthStart = date('Y-m-01');

// The reminder exists to get the file checked, so a reviewedOn date inside this month means the job is done.
$rateFile    = __DIR__ . '/../resources/downloads/mileage/mileage.json';
$filePresent = is_file($rateFile);
$reviewedOn  = null;

if ($filePresent) {
    $data = json_decode((string) file_get_contents($rateFile), true);
    if (is_array($data) && isset($data['reviewedOn']) && is_string($data['reviewedOn'])) {
        $reviewedOn = substr($data['reviewedOn'], 0, 10);
    }
}

cron_metric_set('file_present', $filePresent ? 1 : 0);

if ($reviewedOn !== null && $reviewedOn >= $monthStart) {
    cron_metric_set('reviewed', 1);
    cron_run_finish($pdo, $runId, 'ok', 'mileage.json was reviewed on ' . $reviewedOn . ', nothing to remind about');
    exit(0);
}

cron_metric_set('reviewed', 0);

// One email per window, found by its summary line in cron_runs, so a daily schedule does not send eleven.
$already = $pdo->prepare("
    SELECT COUNT(*) FROM cron_runs
    WHERE cron_name = 'mileage_rate_reminder'
      AND status = 'ok'
      AND error_message LIKE ?
      AND started_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
");
$already->execute(['%reminder for ' . $window . '%']);

if ((int) $already->fetchColumn() > 0) {
    cron_metric_set('already_sent', 1);
    cron_run_finish($pdo, $runId, 'ok');
    exit(0);
}

$to = $pdo->query('SELECT notification_email FROM admin_notification_prefs WHERE id = 1')->fetchColumn();
if (!$to) {
    $to = 'contact@argorobots.com';
}

$status = $filePresent
    ? '<p>The file on the server was last reviewed on <strong>' . htmlspecialchars($reviewedOn ?? 'an unknown date') . '</strong>.</p>'
    : '<p><strong>There is no mileage.json on the server yet</strong>, so every install is using the copy built into it.</p>';

$subject = 'Check the mileage rates';
$body = '
    <p>Time for the twice-yearly check of the mileage rates. Argo Books prices each trip at the
    CRA\'s automobile allowance rate for Canadian companies and the IRS standard mileage rate for
    US ones, so a rate that changed would otherwise pay staff back the wrong amount.</p>
    ' . $status . '

    <p>Full instructions are in <code>docs/MileageRateUpdates.md</code> in the desktop repository.</p>

    <p>Rough steps:</p>
    <ol>
        <li>The IRS announces the next year\'s rate in December, and the Department of Finance
            announces the CRA\'s new rates around the same time. Also check for a mid-year IRS change.</li>
        <li>Check the CRA\'s "Automobile and motor vehicle allowances" page for the new year\'s
            first-5,000-km and after-5,000-km rates.</li>
        <li>Add a period for any new rate and leave the past periods alone. Either way, raise
            <code>revision</code> by one and set <code>reviewedOn</code> to today: the app only takes
            a higher revision.</li>
        <li>Upload it to <code>resources/downloads/mileage/</code> on this server, and commit the same
            file to <code>ArgoBooks.Core/Resources/Mileage/</code> in the desktop repository.</li>
    </ol>

    <p>This email stops once the file on the server has a <code>reviewedOn</code> date this month.</p>
';

$sent = send_styled_email($to, $subject, $body, 'orange');

cron_metric_set('email_sent', $sent ? 1 : 0);

if (!$sent) {
    error_log('mileage_rate_reminder: failed to send the reminder for ' . $window);
    cron_run_finish($pdo, $runId, 'error', 'Could not send the reminder for ' . $window);
    exit(1);
}

// This wording is the dedupe key above, so keep "reminder for <year-month>" intact.
cron_run_finish($pdo, $runId, 'ok', 'Sent reminder for ' . $window);

} catch (Throwable $e) {
    error_log('mileage_rate_reminder: ' . $e->getMessage());
    cron_run_finish($pdo, $runId, 'error', $e->getMessage());
    exit(1);
}
