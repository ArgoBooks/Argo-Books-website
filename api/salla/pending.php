<?php
// What the paired desktop can bring in from Salla: the counts alone, or a page of orders read from Salla now and the refunds after them.

require_once __DIR__ . '/../portal/portal-helper.php';
require_once __DIR__ . '/../../salla/lib/desktop_api.php';

set_portal_headers();
require_method(['GET']);
header('Cache-Control: no-store');

$pdo = salla_desktop_pdo();
['store' => $store] = salla_desktop_auth($pdo);
$storeId = (int) $store['id'];
$cursor = is_string($_GET['cursor'] ?? null) ? $_GET['cursor'] : '';
if ($cursor !== '' && !ctype_digit($cursor)) {
    send_error_response(400, 'That page of orders is no longer available. Start the sync again.', 'INVALID_CURSOR');
}

try {
    if ($cursor === '') {
        salla_backfill($pdo, $store);
    }
    $counts = $cursor === '' || !empty($_GET['count_only']) ? salla_pending_counts($pdo, $store) : null;
    if (!empty($_GET['count_only'])) {
        send_json_response(200, ['success' => true, 'counts' => $counts]);
    }
    $page = salla_pending_page($pdo, $store, $cursor, (int) ($_GET['limit'] ?? SALLA_PENDING_PAGE_MAX));
} catch (SallaReauthNeeded $e) {
    error_log('salla desktop: store ' . $storeId . ' needs a new install: ' . $e->getMessage());
    salla_store_uninstall($pdo, $storeId);
    send_error_response(410, 'Argo Books was removed from your Salla store.', 'STORE_UNINSTALLED');
} catch (SallaUnavailable $e) {
    error_log('salla desktop: pending for store ' . $storeId . ' failed: ' . $e->getMessage());
    send_error_response(503, "Salla didn't answer. Try again in a few minutes.", 'SALLA_UNAVAILABLE');
}

send_json_response(200, [
    'success' => true,
    'orders' => $page['orders'],
    'refunds' => $page['refunds'],
    'counts' => $counts,
    'has_more' => $page['has_more'],
    'next_cursor' => $page['next_cursor'],
]);
