<?php
// The Reports tab: every month's report to download and every claim, a page at a time.

require_once __DIR__ . '/../lib/dashboard.php';

['pdo' => $pdo, 'partner' => $partner, 'partners' => $partners] = partner_dashboard_start();

const PARTNER_CLAIMS_PER_PAGE = 50;

$stmt = $pdo->prepare('SELECT COUNT(*) FROM partner_claims WHERE partner_id = ? AND environment = ?');
$stmt->execute([(int) $partner['id'], current_environment()]);
$claimCount = (int) $stmt->fetchColumn();
$pages = max(1, (int) ceil($claimCount / PARTNER_CLAIMS_PER_PAGE));
$page = min($pages, max(1, (int) ($_GET['page'] ?? 1)));
$monthRows = partner_monthly_rows($pdo, $partner);

partner_dashboard_render('reports.php', 'dashboard-reports.php', [
    'partner' => $partner,
    'partners' => $partners,
    'flash' => partner_dashboard_flash(),
    'monthRows' => $monthRows,
    'totals' => partner_month_totals($monthRows),
    'recentClaims' => array_map('partner_claim_display', partner_claims($pdo, $partner, PARTNER_CLAIMS_PER_PAGE, ($page - 1) * PARTNER_CLAIMS_PER_PAGE)),
    'claimCount' => $claimCount,
    'page' => $page,
    'pages' => $pages,
]);
