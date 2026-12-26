<?php
declare(strict_types=1);

/**
 * Emails the admin, once a year on the first run on or after September 1, a checklist of the year-end filing specs to check against the desktop app (read-me/Cron-jobs.md).
 *
 * Schedule: daily.
 *   10 8 * * * /usr/bin/php /home/argorobots/public_html/cron/year_end_forms_reminder.php
 *
 * Flags:
 *   --dry-run   Work out whether it would send and record it on the Crons page; send and record nothing.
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
$runId = cron_run_start($pdo, 'year_end_forms_reminder');

try {
    $year = year_end_forms_due_year(new DateTimeImmutable('today'));
    if ($year === null) {
        cron_metric_set('in_window', 0);
        cron_run_finish($pdo, $runId, 'ok');
        exit(0);
    }
    cron_metric_set('in_window', 1);

    $key = 'year_end_forms:' . $year;
    if (owner_reminder_sent_at($pdo, $key) !== null) {
        cron_metric_set('already_sent', 1);
        cron_run_finish($pdo, $runId, 'ok');
        exit(0);
    }

    if ($dryRun) {
        cron_run_finish($pdo, $runId, 'ok', '[DRY RUN] Would send the year-end forms checklist for tax year ' . $year);
        exit(0);
    }

    if (!owner_reminders_can_send()) {
        cron_metric_set('not_production', 1);
        cron_run_finish($pdo, $runId, 'ok', 'Not production, nothing sent. The checklist for tax year ' . $year . ' is due.');
        exit(0);
    }

    // SSA names each year's PDFs by the tax year's last two digits, and CRA names its specs by the year the returns are filed in.
    $yy = sprintf('%02d', $year % 100);
    $filingYear = $year + 1;
    $link = static fn(string $url, string $text): string => '<a href="' . htmlspecialchars($url) . '">' . htmlspecialchars($text) . '</a>';
    $craBase = 'https://www.canada.ca/en/revenue-agency/services/e-services/filing-information-returns-electronically-t4-t5-other-types-returns-overview/';

    $body = '
    <p>Time to check the year-end filing specs for <strong>tax year ' . $year . '</strong>, filed in
    January ' . $filingYear . '. Each agency revises its format for the new year, and a file built to
    last year\'s can be rejected. The files named below are in the desktop repository.</p>

    <h2>1. SSA EFW2 and EFW2C (W-2 and W-2c electronic files)</h2>
    <ul>
        <li>' . $link('https://www.ssa.gov/employer/EFW2&EFW2C.htm', 'Specifications for Filing Forms W-2 and W-2c') . '</li>
        <li>This year\'s PDFs, once published: ' . $link('https://www.ssa.gov/employer/efw/' . $yy . 'efw2.pdf', $yy . 'efw2.pdf') . ' and '
            . $link('https://www.ssa.gov/employer/efw/' . $yy . 'efw2c.pdf', $yy . 'efw2c.pdf') . '</li>
        <li>App: <code>ArgoBooks.Core/Services/Payroll/Us/Efw2/Efw2Writer.cs</code> and <code>Efw2cWriter.cs</code>.
            Compare record layouts and positions, and update the tax year their class comments name.</li>
    </ul>

    <h2>2. CRA T4 and T4A XML schema</h2>
    <ul>
        <li>' . $link($craBase . 'xml-specs.html', 'CRA XML specifications') . ' and '
            . $link($craBase . 'whats-new-' . $filingYear . '.html', 'What\'s new for ' . $filingYear) . '</li>
        <li>Look for the T619 ' . $filingYear . ' and T4 / T4A ' . $filingYear . ' versions and the new schema zip.</li>
        <li>App: <code>ArgoBooks.Core/Services/Payroll/T4XmlWriter.cs</code>, <code>T4AXmlWriter.cs</code> and
            <code>PayrollXml.cs</code>; replace the schemas in <code>ArgoBooks.Tests/Schemas/Cra/</code> so
            <code>T4XmlSchemaTests</code> and <code>T4AXmlSchemaTests</code> check against the new ones.</li>
    </ul>

    <h2>3. Revenu Québec RL-1</h2>
    <ul>
        <li>' . $link('https://www.revenuquebec.ca/en/online-services/forms-and-publications/current-details/rl-1.g-v/', 'RL-1.G-V, Guide to Filing the RL-1 Slip') . '</li>
        <li>' . $link('https://www.revenuquebec.ca/en/partners/product-developers/fields-of-activity/rl-slips-and-information-slips/', 'RL slips: information for product developers') . '</li>
        <li>App: <code>ArgoBooks.Core/Services/Payroll/Rl1Service.cs</code> and <code>Rl1PdfRenderer.cs</code>,
            which produce worksheets rather than a filable RL-1. Check the box mapping against the new guide.</li>
    </ul>

    <h2>4. IRS 941, 940, 944, W-2 and W-3</h2>
    <ul>
        <li>' . $link('https://www.irs.gov/forms-pubs/about-form-941', 'Form 941') . ', '
            . $link('https://www.irs.gov/forms-pubs/about-form-940', 'Form 940') . ', '
            . $link('https://www.irs.gov/forms-pubs/about-form-944', 'Form 944') . ', '
            . $link('https://www.irs.gov/forms-pubs/about-form-w-2', 'Form W-2') . ', '
            . $link('https://www.irs.gov/forms-pubs/about-form-w-3', 'Form W-3') . '</li>
        <li>' . $link('https://www.irs.gov/draft-tax-forms', 'IRS draft tax forms') . ', where next year\'s revisions appear first.</li>
        <li>App: <code>ArgoBooks.Core/Services/Payroll/Us/UsFormFigures.cs</code> for the 941, 944 and 940
            worksheets, and <code>W2PdfRenderer.cs</code> and <code>W2cPdfRenderer.cs</code> beside it.
            Check line numbers and boxes against the new revisions.</li>
    </ul>

    <p>This email comes once a year.</p>
';

    if (!send_styled_email(admin_notification_email(), 'Check the year-end forms for tax year ' . $year, $body, 'orange')) {
        error_log('year_end_forms_reminder: failed to send the checklist for tax year ' . $year);
        cron_run_finish($pdo, $runId, 'error', 'Could not send the checklist for tax year ' . $year);
        exit(1);
    }

    owner_reminder_mark($pdo, $key, 'Year-end forms checklist for tax year ' . $year);
    cron_metric_set('email_sent', 1);
    cron_run_finish($pdo, $runId, 'ok', 'Sent the checklist for tax year ' . $year);

} catch (Throwable $e) {
    error_log('year_end_forms_reminder: ' . $e->getMessage());
    cron_run_finish($pdo, $runId, 'error', $e->getMessage());
    exit(1);
}
