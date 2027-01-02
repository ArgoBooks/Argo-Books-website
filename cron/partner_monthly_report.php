<?php
declare(strict_types=1);

/**
 * Emails each live partner's report contact last month's visits, claims, installs and paying members, with the totals since launch and the month's CSV (read-me/Cron-jobs.md).
 *
 * Schedule: daily. It sends on the 1st, and a report that could not go out is tried again on each of the next six days.
 *   20 8 * * * /usr/bin/php /home/argorobots/public_html/cron/partner_monthly_report.php
 *
 * Flags:
 *   --dry-run   Work out which reports would go and record that on the Crons page; send and record nothing.
 */

// Only allow CLI, or CGI cron (no REMOTE_ADDR means not a web request).
if (php_sapi_name() !== 'cli' && !empty($_SERVER['REMOTE_ADDR'])) {
    http_response_code(403);
    die('Access denied. This script can only be run via CLI/cron.');
}

require_once __DIR__ . '/../db_connect.php';
require_once __DIR__ . '/../partners/lib/reports.php';
require_once __DIR__ . '/lib/run_tracker.php';

global $pdo;

/** The days of the month a report for last month may still go out. */
const PARTNER_REPORT_LAST_DAY = 7;

$dryRun = in_array('--dry-run', $argv ?? [], true);

// Two runs at once could both reserve and send the same partner's report before either records it.
$lockFile = __DIR__ . '/logs/partner_monthly_report.lock';
$lockHandle = @fopen($lockFile, 'c');
if ($lockHandle === false || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
    $skipNote = $lockHandle === false ? "cannot open $lockFile (check permissions)" : 'Skipped: a previous run still holds the lock.';
    cron_run_finish($pdo, cron_run_start($pdo, 'partner_monthly_report'), $lockHandle === false ? 'error' : 'ok', $skipNote);
    exit(0);
}

$runId = cron_run_start($pdo, 'partner_monthly_report');

try {
    if ((int) date('j') > PARTNER_REPORT_LAST_DAY) {
        cron_metric_set('outside_window', 1);
        cron_run_finish($pdo, $runId, 'ok', 'Reports go out from the 1st to the ' . PARTNER_REPORT_LAST_DAY . 'th, so nothing to do today.');
        exit(0);
    }

    $month = date('Y-m', strtotime('first day of last month'));
    $monthStart = $month . '-01';
    $monthEnd = date('Y-m-d', strtotime($monthStart . ' +1 month'));

    $stmt = $pdo->prepare("
        SELECT * FROM partners
        WHERE environment = ? AND status = 'live' AND report_enabled = 1 AND report_email IS NOT NULL AND report_email <> ''
        ORDER BY id
    ");
    $stmt->execute([current_environment()]);
    $partners = $stmt->fetchAll(PDO::FETCH_ASSOC);
    cron_metric_set('partners_checked', count($partners));

    $sent = $pdo->prepare('SELECT 1 FROM partner_report_sends WHERE partner_id = ? AND report_month = ?');
    $reserve = $pdo->prepare('INSERT IGNORE INTO partner_report_sends (partner_id, report_month, sent_to, sent_at) VALUES (?, ?, ?, NOW())');
    $release = $pdo->prepare('DELETE FROM partner_report_sends WHERE partner_id = ? AND report_month = ?');
    $wouldSend = [];
    $failures = [];

    foreach ($partners as $partner) {
        // A partner that went live after the month ended has nothing to report for it.
        if (partner_since($partner) >= $monthEnd) {
            cron_metric_incr('not_live_yet');
            continue;
        }
        $sent->execute([(int) $partner['id'], $monthStart]);
        if ($sent->fetchColumn()) {
            cron_metric_incr('already_sent');
            continue;
        }
        if ($dryRun) {
            $wouldSend[] = $partner['slug'];
            cron_metric_incr('would_send');
            continue;
        }

        $reserve->execute([(int) $partner['id'], $monthStart, $partner['report_email']]);
        if ($reserve->rowCount() === 0) {
            cron_metric_incr('already_sent');
            continue;
        }

        $report = partner_month_report($pdo, $partner, $month);
        [$subject, $html] = partner_report_email($partner, $report['month'], $report['totals'], $report['members'], $report['csv_name']);
        $ok = partner_mail($partner['report_email'], $subject, $html, [
            'toName' => (string) $partner['report_name'],
            'attachments' => [['data' => $report['csv'], 'name' => $report['csv_name'], 'mime' => 'text/csv']],
        ]);
        if ($ok) {
            cron_metric_incr('reports_sent');
        } else {
            // Releasing the row lets tomorrow's run try again, up to the 7th.
            $release->execute([(int) $partner['id'], $monthStart]);
            cron_metric_incr('send_failed');
            $failures[] = $partner['slug'];
            error_log("partner_monthly_report: the $month report for partner {$partner['id']} did not send");
        }
    }

    if ($dryRun) {
        cron_run_finish($pdo, $runId, 'ok', $wouldSend === [] ? '[DRY RUN] No reports due.' : '[DRY RUN] Would send the ' . $month . ' report to ' . implode(', ', $wouldSend));
        exit(0);
    }
    if ($failures !== []) {
        cron_run_finish($pdo, $runId, 'error', 'Could not send the ' . $month . ' report to ' . implode(', ', $failures) . '. The next run tries again.');
        exit(1);
    }
    cron_run_finish($pdo, $runId, 'ok');
} catch (Throwable $e) {
    error_log('partner_monthly_report: ' . $e->getMessage());
    cron_run_finish($pdo, $runId, 'error', $e->getMessage());
    exit(1);
}
