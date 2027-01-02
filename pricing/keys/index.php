<?php
// Bulk Premium keys for an organisation: pick how many, pay on Stripe's page, then send each key on or download them all.

session_start();
require_once __DIR__ . '/../../partners/lib/key_orders.php';
require_once __DIR__ . '/../../community/users/user_functions.php';
require_once __DIR__ . '/../../resources/icons.php';
require_once __DIR__ . '/../../partials/fonts.php';

require_login();
$userId = (int) $_SESSION['user_id'];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf_token'];

$stmt = $pdo->prepare('SELECT email FROM community_users WHERE id = ?');
$stmt->execute([$userId]);
$accountEmail = (string) $stmt->fetchColumn();

$partner = partners_for_user($pdo, $userId)[0] ?? null;
$organisation = key_order_default_organisation($pdo, $userId, $partner);

$redirect = function (array $flash): never {
    $_SESSION['key_order_flash'] = $flash;
    header('Location: ./#your-keys', true, 303);
    exit;
};

// Stripe sends the buyer back here, and the keys are made now if Stripe's notice hasn't arrived first.
$sessionId = (string) ($_GET['session_id'] ?? '');
if ($sessionId !== '') {
    $flash = ['type' => 'blue', 'text' => 'Your payment is going through. The keys appear below as soon as Stripe confirms it.'];
    if (preg_match('/^cs_[A-Za-z0-9_]{10,250}$/', $sessionId)) {
        try {
            $order = key_order_fulfil($pdo, premium_stripe('checkout.retrieve', $sessionId));
            if ($order !== null && (int) $order['user_id'] === $userId && $order['status'] === 'paid') {
                $flash = ['type' => 'green', 'text' => 'Thank you. Your ' . $order['quantity'] . ' ' . ((int) $order['quantity'] === 1 ? 'key is' : 'keys are') . ' ready in the list below.'];
            }
        } catch (PremiumStripeUnavailable $e) {
            error_log('key orders: could not read checkout ' . $sessionId . ': ' . $e->getMessage());
        }
    }
    $redirect($flash);
}

if (($_GET['download'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="argo-books-premium-keys-' . date('Y-m-d') . '.csv"');
    header('Cache-Control: no-store');
    echo key_order_csv(key_order_keys_for_user($pdo, $userId));
    exit;
}

$quantity = key_order_quantity($_GET['quantity'] ?? 10);
$flash = $_SESSION['key_order_flash'] ?? null;
unset($_SESSION['key_order_flash']);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!hash_equals($csrf, (string) ($_POST['csrf_token'] ?? ''))) {
        $redirect(['type' => 'red', 'text' => 'This page was open too long. Please try again.']);
    }
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'checkout') {
        $quantity = key_order_quantity($_POST['quantity'] ?? 1);
        $name = $partner !== null ? (string) $partner['name'] : key_order_organisation($_POST['organisation'] ?? '');
        if ($name === '') {
            $organisation = trim((string) ($_POST['organisation'] ?? ''));
            $flash = ['type' => 'red', 'text' => 'Enter the name of your organisation. People who enter a key see it in Argo Books.'];
        } else {
            try {
                $url = key_order_start($pdo, $userId, $accountEmail, $name, $quantity, $partner !== null ? (int) $partner['id'] : null);
                header('Location: ' . $url, true, 303);
                exit;
            } catch (PremiumStripeUnavailable $e) {
                http_response_code(503);
                $organisation = $name;
                $flash = ['type' => 'red', 'text' => "Payment isn't available right now, and you haven't been charged. Please try again in a few minutes."];
            }
        }
    } elseif ($action === 'send' || $action === 'resend') {
        $email = $action === 'send' ? (string) ($_POST['email'] ?? '') : null;
        $error = key_order_send($pdo, $userId, (int) ($_POST['key_id'] ?? 0), $email, $accountEmail);
        $redirect($error === null ? ['type' => 'green', 'text' => 'The key is on its way.'] : ['type' => 'red', 'text' => $error]);
    }
}

$keys = array_map(fn(array $row) => $row + ['state' => key_order_key_state($row)], key_order_keys_for_user($pdo, $userId));
$orders = key_orders_for_user($pdo, $userId);
$counts = ['all' => count($keys)];
foreach ($keys as $row) {
    $counts[$row['state']['key']] = ($counts[$row['state']['key']] ?? 0) + 1;
}
$filter = in_array($_GET['show'] ?? '', ['not_sent', 'sent', 'in_use', 'expired'], true) ? $_GET['show'] : 'all';
$showAll = ($_GET['all'] ?? '') === '1';
$askOrganisation = $partner === null;
$assetBase = '../../';
$hide_offer_bar = true;

include __DIR__ . '/../../partners/lib/views/key-orders.php';
