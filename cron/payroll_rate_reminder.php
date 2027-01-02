<?php
declare(strict_types=1);

/**
 * payroll_rate_reminder.php
 *
 * Emails the admin that CRA's and the US payroll tables are about to change, so a new rate
 * file for each country can be prepared and uploaded before it takes effect. Both countries
 * run in every window and each has its own email and its own dedupe key.
 *
 * CRA publishes twice a year, effective January 1 and July 1. The app refuses to calculate a
 * pay run when it holds no edition covering that pay date, and never falls back to the
 * previous one, so a missed deadline does not produce wrong deductions: it stops payroll
 * working at all until a new file ships. That is a loud failure rather than a silent one, but it still lands on every
 * customer at once, on a date fixed by CRA, which is what this reminder exists to prevent.
 *
 * Sent from the 10th to the 20th of December and June, roughly two weeks of lead time. Sends
 * once per window, tracked in cron_runs, so a daily schedule does not produce eleven emails.
 *
 * From the 10th of every month it also reads the US edition in force, and emails once that
 * month while it still holds carried-forward states or local files or anything else incomplete.
 *
 * Also from the 10th of every month it checks resources/downloads/sales-tax/ and emails once that
 * month when a country's rules file is missing or unreadable, or its review date is near or past.
 *
 * Always sent. There is no preference to disable it: the whole point is that it arrives in a
 * month when payroll is not on anyone's mind.
 *
 * Schedule: daily.
 *   0 8 * * * /usr/bin/php /home/argorobots/public_html/cron/payroll_rate_reminder.php
 */

// Only allow CLI, or CGI cron (no REMOTE_ADDR means not a web request).
if (php_sapi_name() !== 'cli' && !empty($_SERVER['REMOTE_ADDR'])) {
    http_response_code(403);
    die('Access denied. This script can only be run via CLI/cron.');
}

require_once __DIR__ . '/../db_connect.php';
require_once __DIR__ . '/../email_sender.php';
require_once __DIR__ . '/lib/run_tracker.php';
require_once __DIR__ . '/lib/payroll_us_check.php';
require_once __DIR__ . '/lib/sales_tax_rules_check.php';

global $pdo;

$runId = cron_run_start($pdo, 'payroll_rate_reminder');

$summaries = [];
$failed    = [];

try {

$month = (int) date('n');
$day   = (int) date('j');
$year  = (int) date('Y');

$to = $pdo->query('SELECT notification_email FROM admin_notification_prefs WHERE id = 1')->fetchColumn();
if (!$to) {
    $to = 'contact@argorobots.com';
}

// One email per stage per window. Checking cron_runs rather than adding a table keeps the state where every other cron already keeps it, and a re-run on the same day cannot send twice.
$alreadySent = function (string $key, bool $countErrors = false) use ($pdo): bool {
    $already = $pdo->prepare("
        SELECT COUNT(*) FROM cron_runs
        WHERE cron_name = 'payroll_rate_reminder'
          AND status IN ('ok'" . ($countErrors ? ", 'error'" : '') . ")
          AND error_message LIKE ?
          AND started_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    ");
    $already->execute(['%' . $key . '%']);
    return (int) $already->fetchColumn() > 0;
};

$finish = function () use ($pdo, $runId, &$summaries, &$failed): void {
    if ($failed) {
        cron_run_finish($pdo, $runId, 'error', implode('; ', array_merge($failed, $summaries)));
        exit(1);
    }
    cron_run_finish($pdo, $runId, 'ok', $summaries ? implode('; ', $summaries) : null);
    exit(0);
};

$usProblemsHtml = fn (array $problems): string => implode('', array_map(
    fn ($problem) => '<p><strong>' . htmlspecialchars($problem) . '</strong></p>',
    $problems
));

$usSteps = fn (string $edition): string => '
    <p>Full instructions are in <code>docs/UsPayrollRateUpdates.md</code> in the desktop repository.</p>

    <p>Rough steps:</p>
    <ol>
        <li>Enter each carried-forward state\'s new rules from its source and remove its
            <code>carriedForward</code> flag. A state whose new rules are not out yet keeps it.</li>
        <li>Update the figures the local builders hold in their code (Alabama, Colorado, Delaware,
            Indiana, Kentucky, Maryland, Missouri, Oregon and West Virginia) and New York\'s
            hand-entered tables, then regenerate each local file with
            <code>dotnet run --project tools/ArgoBooks.UsPayrollRates -- local {ST} --sources ... --edition ' . htmlspecialchars($edition) . '</code>.</li>
        <li>If ' . htmlspecialchars($edition) . ' is already uploaded, raise <code>revision</code> in its
            <code>edition.json</code>, or installs that already hold it never fetch the correction.</li>
        <li>Rebuild the edition with
            <code>dotnet run --project tools/ArgoBooks.UsPayrollRates -- build ' . htmlspecialchars($edition) . ' --website ...</code>.</li>
        <li>Upload <code>' . htmlspecialchars($edition) . '.json.gz</code> to
            <code>resources/downloads/payroll/us/</code> on this server. Existing installs fetch
            it from there. The app validates it and ignores anything that fails, so check it
            first: a rejected file is silent.</li>
        <li>Also commit it to <code>ArgoBooks.Core/Resources/Payroll/Us/</code>, so a fresh
            install has it offline.</li>
    </ol>

    <p>This email stops once the file on the server is for the right edition and year, holds
    every state, and has no state or local file carried forward.</p>
';

// United States, the edition in force: a state carried into it can publish its new rules after the changeover, so it is read every month.
$live         = $year . ($month <= 6 ? '-01' : '-07');
$liveCheck    = payroll_us_missing(__DIR__ . '/../resources/downloads/payroll/us/' . $live . '.json.gz');
$liveProblems = payroll_us_problems($liveCheck, $live);

cron_metric_set('us_states_carried', count($liveCheck['carried']));
cron_metric_set('us_local_carried', count($liveCheck['localCarried']));

if ($day >= 10 && $liveProblems) {
    // The month in this key gives one email a month for as long as the edition stays incomplete.
    $liveKey = 'monthly reminder for US ' . $live . ' in ' . date('Y-m');

    if ($alreadySent('Sent ' . $liveKey, true)) {
        cron_metric_set('us_live_already_sent', 1);
    } else {
        $liveBody = '
        <p>The US payroll rates in force now, edition <strong>' . htmlspecialchars($live) . '</strong>,
        are not finished. Pay runs use the file as it is, so a state or local tax still on last
        half-year\'s rules is withheld at the old figures until the file is corrected.</p>
    ' . $usProblemsHtml($liveProblems) . $usSteps($live);

        $liveSent = send_styled_email($to, 'USA payroll rates for ' . $live . ' still need updating', $liveBody, 'orange');
        cron_metric_set('us_live_email_sent', $liveSent ? 1 : 0);

        if ($liveSent) {
            // This wording IS the dedupe key above, matched case for case. Keep "Sent monthly reminder for US <fileId> in <YYYY-MM>" intact.
            $summaries[] = 'Sent ' . $liveKey;
        } else {
            error_log('payroll_rate_reminder: failed to send monthly reminder for US edition ' . $live);
            $failed[] = 'Could not send monthly reminder for US ' . $live;
        }
    }
}

// Sales tax rules: checked every month because each country carries its own review date.
// A failure here is recorded and must not stop the payroll emails below.
try {
    $stToday  = new DateTimeImmutable('today');
    $stStatus = sales_tax_rules_status(__DIR__ . '/../resources/downloads/sales-tax', $stToday);

    cron_metric_set('st_files', $stStatus['files']);
    cron_metric_set('st_review_due', count($stStatus['reviewDue']));
    cron_metric_set('st_missing', count($stStatus['missing']) + count($stStatus['unreadable']));

    $stCodes = array_unique(array_merge(
        $stStatus['missing'],
        $stStatus['unreadable'],
        array_column($stStatus['reviewDue'], 'code')
    ));

    if ($day >= 10 && $stCodes) {
        // This wording IS the dedupe key: "Sent sales tax reminder for <YYYY-MM>" allows one email a month.
        $stKey = 'sales tax reminder for ' . date('Y-m');

        if ($alreadySent('Sent ' . $stKey, true)) {
            cron_metric_set('st_already_sent', 1);
        } else {
            $stItems = '';
            foreach ($stStatus['reviewDue'] as $due) {
                $stItems .= '<li><strong>' . htmlspecialchars($due['code']) . '</strong> ' . htmlspecialchars($due['name'])
                          . ': review by ' . htmlspecialchars($due['reviewBy']) . '</li>';
            }
            foreach ($stStatus['missing'] as $code) {
                $stItems .= '<li><strong>' . htmlspecialchars($code) . '</strong>: ' . htmlspecialchars($code) . '.json.gz is not on the server</li>';
            }
            foreach ($stStatus['unreadable'] as $code) {
                $stItems .= '<li><strong>' . htmlspecialchars($code) . '</strong>: ' . htmlspecialchars($code) . '.json.gz will not open</li>';
            }

            $stBody = '
            <p>These countries\' sales tax rules need attention.</p>
            <ul>' . $stItems . '</ul>

            <p>Rough steps:</p>
            <ol>
                <li>Update the sources and <code>rules.json</code> per <code>docs/SalesTaxRuleUpdates.md</code>
                    in the desktop repository.</li>
                <li>Raise <code>revision</code>, or installs that already hold the file never fetch the correction.</li>
                <li>Run <code>dotnet run --project tools/ArgoBooks.SalesTaxRules -- build all --website C:\laragon\www\argo-books-website\resources\downloads\sales-tax</code>.</li>
                <li>Upload the changed <code>{CC}.json.gz</code> files and <code>index.json</code> to
                    <code>resources/downloads/sales-tax/</code> on this server.</li>
                <li>Commit the embedded copy in the desktop repository.</li>
            </ol>

            <p>This email stops once every file is on the server and no review date is within 30 days.</p>
        ';

            $stSubject = 'Check the sales tax rules for ' . count($stCodes) . ' ' . (count($stCodes) === 1 ? 'country' : 'countries');
            $stSent = send_styled_email($to, $stSubject, $stBody, 'orange');
            cron_metric_set('st_email_sent', $stSent ? 1 : 0);

            if ($stSent) {
                $summaries[] = 'Sent ' . $stKey;
            } else {
                error_log('payroll_rate_reminder: failed to send sales tax reminder for ' . date('Y-m'));
                $failed[] = 'Could not send sales tax reminder for ' . date('Y-m');
            }
        }
    }
} catch (Throwable $e) {
    error_log('payroll_rate_reminder: sales tax check failed: ' . $e->getMessage());
    cron_metric_set('st_failed', 1);
    $failed[] = 'Sales tax check failed: ' . $e->getMessage();
}

// December warns about the January edition, June about July's.
if ($month === 12) {
    $edition       = ($year + 1) . '-01';
    $effectiveDate = 'January 1, ' . ($year + 1);
} elseif ($month === 6) {
    $edition       = $year . '-07';
    $effectiveDate = 'July 1, ' . $year;
} else {
    cron_metric_set('in_window', 0);
    $finish();
}

// Two windows for two messages: CRA publishes about a month before an edition takes effect, so by the 10th the numbers exist.
if ($day >= 10 && $day <= 20) {
    $stage = 'prepare';
} elseif ($day >= ($month === 12 ? 29 : 28)) {
    $stage = 'final';
} else {
    cron_metric_set('in_window', 0);
    $finish();
}

cron_metric_set('in_window', 1);

$daysLeft     = (int) ceil((strtotime($effectiveDate) - time()) / 86400);
$safeEdition  = htmlspecialchars($edition);
$safeEffective = htmlspecialchars($effectiveDate);
$color        = $stage === 'final' ? 'red' : 'orange';

// Canada.
// The whole point of the reminder is to get this file onto the server, so if it is already there the job is done and there is nothing worth saying.
$rateFile    = __DIR__ . '/../resources/downloads/payroll/' . $edition . '.json';
$filePresent = is_file($rateFile);

cron_metric_set('file_present', $filePresent ? 1 : 0);

if ($filePresent) {
    $summaries[] = $edition . ' is already uploaded, nothing to remind about';
} elseif ($alreadySent('Sent ' . $stage . ' reminder for ' . $edition, true)) {
    cron_metric_set('already_sent', 1);
} else {
    $steps = '
    <p>Full instructions, including where to get the numbers and how to verify them, are in
    <code>docs/PayrollRateUpdates.md</code> in the desktop repository.</p>

    <p>Rough steps:</p>
    <ol>
        <li>Get the new figures from CRA\'s T4127 guide and the CPP, CPP2 and EI rate pages.
            CRA publishes an edition about a month before it takes effect, so they are already
            out.</li>
        <li>Check every derived maximum reproduces from its own rate.</li>
        <li>Build <code>' . $safeEdition . '.json</code> and check it against CRA\'s calculator.</li>
        <li>Upload it to <code>resources/downloads/payroll/</code> on this server. Existing
            installs fetch it from there, so this is the step that reaches customers without a
            release. The app validates it and ignores anything that fails, so check it first:
            a rejected file is silent.</li>
        <li>Also commit it to <code>ArgoBooks.Core/Resources/Payroll/</code>, so a fresh install
            has it offline rather than needing to reach the server before it can run payroll.</li>
    </ol>

    <p>This email stops once <code>' . $safeEdition . '.json</code> is on the server. If you get
    the three day warning, the upload has not happened.</p>
';

    if ($stage === 'final') {
        $subject = 'Payroll rates change in ' . $daysLeft . ' day' . ($daysLeft === 1 ? '' : 's')
                 . ' and ' . $edition . ' is not uploaded';

        $body = '
        <p><strong>' . $safeEdition . '.json is still not on the server</strong>, and CRA\'s new
        payroll deduction tables take effect on <strong>' . $safeEffective . '</strong>.</p>

        <p>On that date every customer\'s payroll stops. The app refuses to calculate a pay run
        when it holds no edition covering that pay date, rather than falling back to the old
        rates, so nothing wrong gets calculated, but nobody can run payroll at all until the
        file is up.</p>
    ' . $steps;
    } else {
        $subject = 'Payroll rates change on ' . $effectiveDate;

        $body = '
        <p>CRA\'s payroll deduction tables change on <strong>' . $safeEffective . '</strong>.
        A new rate file needs to be prepared and uploaded before then.</p>

        <p>Without the new file, any pay run on or after that date will refuse to calculate. Argo
        Books never falls back to the previous edition, so nothing incorrect is produced, but
        payroll stops working for every customer until the new file ships.</p>

        <p><strong>Edition to prepare:</strong> ' . $safeEdition . '</p>
    ' . $steps;
    }

    $sent = send_styled_email($to, $subject, $body, $color);
    cron_metric_set('email_sent', $sent ? 1 : 0);

    if ($sent) {
        // This wording IS the dedupe key above, matched case for case. Keep the phrase "Sent <stage> reminder for <edition>" intact or the same email sends every day of the window.
        $summaries[] = 'Sent ' . $stage . ' reminder for ' . $edition . ', effective ' . $effectiveDate;
    } else {
        error_log('payroll_rate_reminder: failed to send ' . $stage . ' reminder for edition ' . $edition);
        $failed[] = 'Could not send ' . $stage . ' reminder for ' . $edition;
    }
}

// United States.
$usFile     = __DIR__ . '/../resources/downloads/payroll/us/' . $edition . '.json.gz';
$usCheck    = payroll_us_missing($usFile);
$usProblems = payroll_us_problems($usCheck, $edition);

cron_metric_set('us_file_present', $usCheck['present'] ? 1 : 0);
cron_metric_set('us_states_missing', count($usCheck['missing']));

if (!$usProblems) {
    $summaries[] = 'US ' . $edition . ' is complete, nothing to remind about';
} elseif ($alreadySent('Sent ' . $stage . ' reminder for US ' . $edition, true)) {
    cron_metric_set('us_already_sent', 1);
} else {
    $gap = $usProblemsHtml($usProblems);

    if ($stage === 'final') {
        $usSubject = 'USA payroll rates change in ' . $daysLeft . ' day' . ($daysLeft === 1 ? '' : 's')
                   . ' and ' . $edition . ' is not complete';
        $usBody = '
        <p>The US payroll rates for <strong>' . $safeEffective . '</strong> are not finished.</p>
        <p>On that date a pay run is refused for any employee whose state the edition lacks,
        and nothing is calculated from the old rates.</p>
    ' . $gap . $usSteps($edition);
    } else {
        $usSubject = 'Update the USA payroll rates before ' . $effectiveDate;
        $usBody = '
        <p>The US payroll rates change on <strong>' . $safeEffective . '</strong>. A new rate
        file needs to be prepared and uploaded before then.</p>
        <p><strong>Edition to prepare:</strong> ' . $safeEdition . '</p>
    ' . $gap . $usSteps($edition);
    }

    $usSent = send_styled_email($to, $usSubject, $usBody, $color);
    cron_metric_set('us_email_sent', $usSent ? 1 : 0);

    if ($usSent) {
        // This wording IS the dedupe key above, matched case for case. Keep the phrase "Sent <stage> reminder for US <fileId>" intact.
        $summaries[] = 'Sent ' . $stage . ' reminder for US ' . $edition . ', effective ' . $effectiveDate;
    } else {
        error_log('payroll_rate_reminder: failed to send ' . $stage . ' reminder for US edition ' . $edition);
        $failed[] = 'Could not send ' . $stage . ' reminder for US ' . $edition;
    }
}

$finish();

} catch (Throwable $e) {
    error_log('payroll_rate_reminder: ' . $e->getMessage());
    // The summaries carry the Sent lines the once-a-month guards read, so an email already sent is not repeated tomorrow.
    cron_run_finish($pdo, $runId, 'error', implode('; ', array_merge([$e->getMessage()], $summaries)));
    exit(1);
}
