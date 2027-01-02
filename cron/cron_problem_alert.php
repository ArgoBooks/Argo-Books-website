<?php
declare(strict_types=1);

/**
 * Emails the admin one list of every cron problem in cron_runs, and nothing when all is well (read-me/Cron-jobs.md).
 *
 * Schedule: daily.
 *   0 11 * * * /usr/bin/php /home/argorobots/public_html/cron/cron_problem_alert.php
 *
 * Flags:
 *   --dry-run   Work out the problem list and record it on the Crons page; send and record nothing.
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

const CRON_ALERT_RESEND_DAYS = 3;

$dryRun = in_array('--dry-run', $argv ?? [], true);
$runId = cron_run_start($pdo, 'cron_problem_alert');

try {
    $config = require __DIR__ . '/../config/crons.php';
    cron_metric_set('crons_checked', count($config));

    // The database clock is the one cron_runs was stamped with, so ages are measured against it.
    $now = new DateTimeImmutable((string) $pdo->query('SELECT NOW()')->fetchColumn());

    // The same latest-run query as the admin Crons page, so a skip never hides a run that failed or hung.
    $latest = [];
    $stmt = $pdo->prepare("SELECT t1.cron_name, t1.status, t1.started_at, t1.error_message
        FROM cron_runs t1
        INNER JOIN (SELECT cron_name, MAX(id) AS max_id FROM cron_runs
                    WHERE NOT (status = 'ok' AND error_message LIKE 'Skipped:%') AND id <> ?
                    GROUP BY cron_name) t2
          ON t1.id = t2.max_id");
    $stmt->execute([$runId]);
    foreach ($stmt->fetchAll() as $row) {
        $latest[$row['cron_name']] = $row;
    }

    $stmt = $pdo->prepare('SELECT cron_name, MAX(started_at) AS last_started FROM cron_runs WHERE id <> ? GROUP BY cron_name');
    $stmt->execute([$runId]);
    $lastStarted = array_column($stmt->fetchAll(), 'last_started', 'cron_name');
    // This run is itself the proof that the alert is running, so only its earlier errors can be reported.
    $lastStarted['cron_problem_alert'] = $now->format('Y-m-d H:i:s');

    $stmt = $pdo->prepare("SELECT cron_name, started_at FROM cron_runs
        WHERE status = 'running' AND id <> ? AND started_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)");
    $stmt->execute([$runId]);
    $running = $stmt->fetchAll();

    $problems = cron_problems($config, $latest, $lastStarted, $running, $now);
    $count = static fn(array $kinds): int => count(array_filter($problems, static fn(array $p) => in_array($p['kind'], $kinds, true)));
    cron_metric_set('problems', count($problems));
    cron_metric_set('errors', $count(['error']));
    cron_metric_set('overdue', $count(['overdue', 'never']));
    cron_metric_set('stuck', $count(['stuck']));

    if (!$problems) {
        cron_run_finish($pdo, $runId, 'ok');
        exit(0);
    }

    $names = implode(', ', array_unique(array_column($problems, 'cron')));
    $key = 'cron_alert:' . cron_problems_fingerprint($problems);

    if (!owner_reminder_due_again(owner_reminder_sent_at($pdo, $key), $now, CRON_ALERT_RESEND_DAYS)) {
        cron_metric_set('already_sent', 1);
        cron_run_finish($pdo, $runId, 'ok', 'Same problems as an email in the last ' . CRON_ALERT_RESEND_DAYS . ' days: ' . $names);
        exit(0);
    }

    if ($dryRun) {
        cron_run_finish($pdo, $runId, 'ok', '[DRY RUN] Would send a cron alert for ' . $names);
        exit(0);
    }

    if (!owner_reminders_can_send()) {
        cron_metric_set('not_production', 1);
        cron_run_finish($pdo, $runId, 'ok', 'Not production, nothing sent. Problems: ' . $names);
        exit(0);
    }

    $kindLabels = ['error' => 'Failed', 'overdue' => 'Overdue', 'never' => 'Never ran', 'stuck' => 'Never finished'];
    $rows = '';
    foreach ($problems as $p) {
        $rows .= '<li><strong>' . htmlspecialchars($p['label']) . '</strong> (' . htmlspecialchars($kindLabels[$p['kind']]) . '): '
               . htmlspecialchars($p['detail']) . '</li>';
    }

    $body = '
    <p>' . (count($problems) === 1 ? 'One cron needs' : count($problems) . ' cron problems need') . ' a look.</p>
    <ul>' . $rows . '</ul>

    <p>Each cron\'s last run detail is on the ' . '<a href="' . htmlspecialchars(site_url()) . '/admin/crons/">admin Crons page</a>, and the
    schedule of each is in <code>read-me/Cron-jobs.md</code>. A cron that never ran or is overdue usually
    has a missing or wrong line in cPanel &gt; Cron Jobs.</p>

    <p>The same list is not sent again for ' . CRON_ALERT_RESEND_DAYS . ' days; a change to it is sent at once.</p>
';

    $subject = count($problems) === 1
        ? 'Cron problem: ' . $problems[0]['label']
        : count($problems) . ' cron problems';

    if (!send_styled_email(admin_notification_email(), $subject, $body, 'red')) {
        error_log('cron_problem_alert: failed to send the alert for ' . $names);
        cron_run_finish($pdo, $runId, 'error', 'Could not send the alert for ' . $names);
        exit(1);
    }

    owner_reminder_mark($pdo, $key, 'Cron alert: ' . $names);
    $pdo->prepare("DELETE FROM owner_reminders_sent WHERE reminder_key LIKE 'cron\\_alert:%' AND sent_at < DATE_SUB(NOW(), INTERVAL 30 DAY)")->execute();
    cron_metric_set('email_sent', 1);
    cron_run_finish($pdo, $runId, 'ok', 'Sent an alert for ' . $names);

} catch (Throwable $e) {
    error_log('cron_problem_alert: ' . $e->getMessage());
    cron_run_finish($pdo, $runId, 'error', $e->getMessage());
    exit(1);
}
