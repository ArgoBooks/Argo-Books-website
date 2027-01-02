<?php
require_once __DIR__ . '/../admin_session.php';
require_once __DIR__ . '/../../db_connect.php';
require_once __DIR__ . '/../../partners/lib/partner_admin.php';
require_once __DIR__ . '/../admin-time.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: ../login.php');
    exit;
}

$env = current_environment();
$page_title = 'Partners';
$page_description = 'Partner organisations, their dashboard accounts, checkout codes, member claims, signed agreements and bulk key orders';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf_token'];

$tabs = ['partners' => 'Partners', 'users' => 'Dashboard accounts', 'codes' => 'Checkout codes', 'claims' => 'Claims', 'agreements' => 'Agreements', 'orders' => 'Key orders'];
$tab = array_key_exists($_GET['tab'] ?? '', $tabs) ? $_GET['tab'] : 'partners';
$form_errors = [];
$partner_form = null;
$discount_form = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $posted_token = $_POST['csrf_token'] ?? '';
    if (!is_string($posted_token) || !hash_equals($csrf, $posted_token)) {
        http_response_code(403);
        die('Invalid CSRF token. Reload the page and try again.');
    }
    $action = (string) ($_POST['action'] ?? '');
    $back = null;

    if ($action === 'save_partner') {
        $tab = 'partners';
        $partnerId = (int) ($_POST['partner_id'] ?? 0) ?: null;
        $existing = $partnerId !== null ? partner_by_id($pdo, $partnerId) : null;
        ['values' => $values, 'errors' => $form_errors] = partner_admin_clean_partner($_POST);
        if ($form_errors === [] && $partnerId !== null && $existing === null) {
            $form_errors[] = 'That partner no longer exists.';
        }
        if ($form_errors === []) {
            $form_errors = partner_admin_partner_conflicts($pdo, $values, $partnerId);
        }
        if ($form_errors === []) {
            $id = partner_admin_save_partner($pdo, $values, $existing);
            $_SESSION['success_message'] = $existing === null ? "Partner {$values['name']} added." : "Partner {$values['name']} saved.";
            $back = '?tab=partners&edit=' . $id;
        } else {
            $partner_form = ['id' => $partnerId] + $values;
        }
    } elseif ($action === 'link_user') {
        $error = partner_admin_link_user($pdo, (int) ($_POST['partner_id'] ?? 0), (string) ($_POST['login'] ?? ''));
        $_SESSION[$error === null ? 'success_message' : 'error_message'] = $error ?? 'Account linked. It can open the partner dashboard once signed in.';
        $back = '?tab=users';
    } elseif ($action === 'unlink_user') {
        partner_admin_unlink_user($pdo, (int) ($_POST['partner_id'] ?? 0), (int) ($_POST['user_id'] ?? 0));
        $_SESSION['success_message'] = 'Account unlinked from the partner dashboard.';
        $back = '?tab=users';
    } elseif ($action === 'save_discount') {
        $tab = 'codes';
        $discountId = (int) ($_POST['discount_id'] ?? 0) ?: null;
        ['values' => $values, 'errors' => $form_errors] = partner_admin_clean_discount($_POST);
        if ($form_errors === []) {
            $form_errors = partner_admin_discount_conflicts($pdo, $values, $discountId);
        }
        if ($form_errors === []) {
            $id = partner_admin_save_discount($pdo, $values, $discountId);
            $_SESSION['success_message'] = "Code {$values['code']} saved.";
            $back = '?tab=codes&edit_code=' . $id;
        } else {
            $discount_form = ['id' => $discountId] + $values;
        }
    } elseif ($action === 'retry_credit') {
        $claim = partner_claim_by_id($pdo, (int) ($_POST['claim_id'] ?? 0));
        $partner = $claim !== null ? partner_by_id($pdo, (int) $claim['partner_id']) : null;
        if ($claim === null || $partner === null || $claim['free_year_status'] !== 'credit_pending') {
            $_SESSION['error_message'] = 'That claim has no free year waiting to be added.';
        } elseif (partner_apply_credit($pdo, $partner, (int) $claim['id'])) {
            $_SESSION['success_message'] = 'The free year is on their subscription, and they have been emailed.';
        } else {
            $_SESSION['error_message'] = "Stripe didn't take the free year. The error log has the reason; try again later.";
        }
        $back = '?tab=claims';
    }

    if ($back !== null) {
        header('Location: index.php' . $back);
        exit;
    }
}

$status_filter = in_array($_GET['status'] ?? '', ['live', 'draft', 'ended'], true) ? $_GET['status'] : '';
$claims_partner = (int) ($_GET['claims_partner'] ?? 0);
$claims_status = in_array($_GET['claims_status'] ?? '', ['key_sent', 'credit_applied', 'credit_pending'], true) ? $_GET['claims_status'] : '';

$tables_missing = false;
$partners = $all_partners = $partner_users = $discounts = $claims = $signatures = $orders = [];
$totals = ['live' => 0, 'claims' => 0, 'pending' => 0, 'codes' => 0, 'keys' => 0];
try {
    $stmt = $pdo->prepare("
        SELECT p.*, d.code AS discount_code,
            (SELECT COUNT(*) FROM partner_claims c WHERE c.partner_id = p.id AND c.environment = p.environment) AS claims,
            (SELECT COUNT(*) FROM partner_members m WHERE m.partner_id = p.id) AS members,
            (SELECT COUNT(*) FROM partner_users u WHERE u.partner_id = p.id) AS accounts
        FROM partners p
        LEFT JOIN checkout_discounts d ON d.id = p.discount_id
        WHERE p.environment = ?
        ORDER BY FIELD(p.status, 'live', 'draft', 'ended'), p.name
    ");
    $stmt->execute([$env]);
    $all_partners = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $partners = $status_filter === '' ? $all_partners : array_values(array_filter($all_partners, fn($p) => $p['status'] === $status_filter));

    $stmt = $pdo->prepare('
        SELECT pu.partner_id, pu.user_id, pu.created_at, p.name AS partner_name, cu.username, cu.email
        FROM partner_users pu
        JOIN partners p ON p.id = pu.partner_id AND p.environment = ?
        LEFT JOIN community_users cu ON cu.id = pu.user_id
        ORDER BY p.name, cu.username
    ');
    $stmt->execute([$env]);
    $partner_users = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->prepare('
        SELECT d.*, p.name AS partner_name,
            (SELECT COUNT(DISTINCT u.user_id) FROM checkout_discount_uses u WHERE u.discount_id = d.id AND u.environment = d.environment) AS uses
        FROM checkout_discounts d
        LEFT JOIN partners p ON p.id = d.partner_id
        WHERE d.environment = ?
        ORDER BY d.active DESC, d.created_at DESC
    ');
    $stmt->execute([$env]);
    $discounts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $where = 'c.environment = ?';
    $params = [$env];
    if ($claims_partner > 0) {
        $where .= ' AND c.partner_id = ?';
        $params[] = $claims_partner;
    }
    if ($claims_status !== '') {
        $where .= ' AND c.free_year_status = ?';
        $params[] = $claims_status;
    }
    $stmt = $pdo->prepare("
        SELECT c.*, p.name AS partner_name, k.redeemed_at
        FROM partner_claims c
        JOIN partners p ON p.id = c.partner_id
        LEFT JOIN premium_subscription_keys k ON k.subscription_key = c.subscription_key
        WHERE $where
        ORDER BY c.created_at DESC, c.id DESC
        LIMIT 200
    ");
    $stmt->execute($params);
    $claims = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->prepare('
        SELECT s.*, p.name AS partner_name FROM partner_dpa_signatures s
        LEFT JOIN partners p ON p.id = s.partner_id
        WHERE s.environment = ?
        ORDER BY s.signed_at DESC LIMIT 200
    ');
    $stmt->execute([$env]);
    $signatures = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->prepare('
        SELECT o.*, cu.username, cu.email,
            (SELECT COUNT(*) FROM key_order_keys k WHERE k.order_id = o.id) AS keys_made,
            (SELECT COUNT(*) FROM key_order_keys k WHERE k.order_id = o.id AND k.sent_at IS NOT NULL) AS keys_sent
        FROM key_orders o
        LEFT JOIN community_users cu ON cu.id = o.user_id
        WHERE o.environment = ?
        ORDER BY o.created_at DESC LIMIT 200
    ');
    $stmt->execute([$env]);
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->prepare("
        SELECT
            (SELECT COUNT(*) FROM partners WHERE environment = ? AND status = 'live') AS live,
            (SELECT COUNT(*) FROM partner_claims WHERE environment = ?) AS claims,
            (SELECT COUNT(*) FROM partner_claims WHERE environment = ? AND free_year_status = 'credit_pending') AS pending,
            (SELECT COUNT(*) FROM checkout_discounts WHERE environment = ? AND active = 1) AS codes,
            (SELECT COALESCE(SUM(quantity), 0) FROM key_orders WHERE environment = ? AND status = 'paid') AS `keys`
    ");
    $stmt->execute([$env, $env, $env, $env, $env]);
    $totals = array_map('intval', $stmt->fetch(PDO::FETCH_ASSOC));
} catch (PDOException $e) {
    error_log('admin partners: ' . $e->getMessage());
    $tables_missing = true;
}

if (!$tables_missing && $partner_form === null && isset($_GET['edit'])) {
    $editing = partner_by_id($pdo, (int) $_GET['edit']);
    if ($editing !== null) {
        $partner_form = $editing;
        $tab = 'partners';
    }
}
if ($discount_form === null && isset($_GET['edit_code'])) {
    foreach ($discounts as $row) {
        if ((int) $row['id'] === (int) $_GET['edit_code']) {
            $discount_form = $row;
            $tab = 'codes';
        }
    }
}
if (!$tables_missing && $discount_form === null && isset($_GET['new_code_for'])) {
    $for = partner_by_id($pdo, (int) $_GET['new_code_for']);
    if ($for !== null) {
        $discount_form = ['id' => null, 'partner_id' => $for['id'], 'label' => $for['name'], 'code' => strtoupper($for['slug'])];
        $tab = 'codes';
    }
}

$partner_options = array_column($all_partners, 'name', 'id');
$discount_previews = [];
foreach ($discounts as $row) {
    $discount_previews[$row['id']] = partner_admin_discount_preview($row);
}

include __DIR__ . '/../admin_header.php';
include __DIR__ . '/view.php';
