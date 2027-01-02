<?php
// Downloads a partner's report: one finished month, or every month, as CSV or PDF.

require_once __DIR__ . '/../lib/dashboard.php';

['pdo' => $pdo, 'partner' => $partner, 'partners' => $partners] = partner_dashboard_start();

$month = (string) ($_GET['month'] ?? '');
$format = ($_GET['format'] ?? '') === 'pdf' ? 'pdf' : 'csv';

if ($month === 'all') {
    $monthRows = partner_monthly_rows($pdo, $partner);
    $bytes = $format === 'pdf' ? partner_all_months_pdf($partner, $monthRows) : partner_all_months_csv($partner, $monthRows);
} elseif (partner_report_month_valid($partner, $month)) {
    $report = partner_month_report($pdo, $partner, $month);
    $bytes = $format === 'pdf'
        ? partner_month_report_pdf($partner, $report['month'], $report['totals'], $report['members'], $report['claims'])
        : $report['csv'];
} else {
    partner_dashboard_redirect(partner_dashboard_link('reports.php', $partner, $partners), null, 'That month has no report yet. Each month has one once it is over.');
}

partner_dashboard_send_file($bytes, partner_report_filename($partner, $month, $format), $format === 'pdf' ? 'application/pdf' : 'text/csv; charset=UTF-8');
