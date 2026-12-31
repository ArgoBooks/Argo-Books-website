<?php
// The partner dashboard's Overview: the two links to share, the four counts, the months, the report and checks, and the latest claims.

require_once __DIR__ . '/../lib/dashboard.php';

['pdo' => $pdo, 'partner' => $partner, 'partners' => $partners] = partner_dashboard_start();

$monthRows = partner_monthly_rows($pdo, $partner);

partner_dashboard_render('index.php', 'dashboard-overview.php', [
    'partner' => $partner,
    'partners' => $partners,
    'flash' => partner_dashboard_flash(),
    'stats' => partner_stats($pdo, $partner),
    'monthRows' => $monthRows,
    'totals' => partner_month_totals($monthRows),
    'lastSend' => partner_last_report_send($pdo, $partner),
    'latestUpload' => member_list_latest_upload($pdo, $partner),
    'recentClaims' => array_map('partner_claim_display', partner_claims($pdo, $partner, 5)),
]);
