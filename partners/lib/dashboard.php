<?php
// What every partner dashboard page shares: the signed-in check, the partner it shows, the form token and the page frame.

require_once __DIR__ . '/reports.php';
require_once __DIR__ . '/../../community/users/user_functions.php';
require_once __DIR__ . '/../../resources/icons.php';
require_once __DIR__ . '/../../partials/fonts.php';
require_once __DIR__ . '/../../resources/includes/site-base-path.php';

/** The four tabs, as page file => label. */
const PARTNER_DASHBOARD_TABS = ['index.php' => 'Overview', 'members.php' => 'Member list', 'reports.php' => 'Reports', 'settings.php' => 'Settings'];

/**
 * Starts a dashboard request and returns ['pdo', 'user_id', 'partner', 'partners'].
 * A visitor who isn't signed in goes to the sign-in page, and an account with no partner sees a page that says so.
 */
function partner_dashboard_start(): array
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    require_login();
    global $pdo;
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    $userId = (int) $_SESSION['user_id'];
    $asked = isset($_GET['partner']) ? (int) $_GET['partner'] : (isset($_POST['partner']) ? (int) $_POST['partner'] : null);
    $partner = partner_for_user($pdo, $userId, $asked);
    if ($partner === null) {
        http_response_code(403);
        partner_dashboard_view('dashboard-none.php', ['pageTitle' => 'Partner dashboard']);
        exit;
    }
    return ['pdo' => $pdo, 'user_id' => $userId, 'partner' => $partner, 'partners' => partners_for_user($pdo, $userId)];
}

/** Whether a POST carries this session's form token. */
function partner_dashboard_csrf_ok(): bool
{
    $posted = $_POST['csrf_token'] ?? '';
    return is_string($posted) && $posted !== '' && hash_equals((string) ($_SESSION['csrf_token'] ?? ''), $posted);
}

/** A dashboard page's address, keeping ?partner= for an account linked to more than one partner. */
function partner_dashboard_link(string $page, array $partner, array $partners, array $query = []): string
{
    if (count($partners) > 1) {
        $query = ['partner' => (int) $partner['id']] + $query;
    }
    return $page . ($query === [] ? '' : '?' . http_build_query($query));
}

/** Saves a message for the next page load and sends the browser there. */
function partner_dashboard_redirect(string $url, ?string $success = null, ?string $error = null): never
{
    if ($success !== null) {
        $_SESSION['partner_dashboard_success'] = $success;
    }
    if ($error !== null) {
        $_SESSION['partner_dashboard_error'] = $error;
    }
    header('Location: ' . $url, true, 303);
    exit;
}

/** The message saved by partner_dashboard_redirect(), read once: ['success' => ?string, 'error' => ?string]. */
function partner_dashboard_flash(): array
{
    $flash = ['success' => $_SESSION['partner_dashboard_success'] ?? null, 'error' => $_SESSION['partner_dashboard_error'] ?? null];
    unset($_SESSION['partner_dashboard_success'], $_SESSION['partner_dashboard_error']);
    return $flash;
}

/** Renders a dashboard tab inside the page frame. */
function partner_dashboard_render(string $tab, string $view, array $vars): void
{
    partner_dashboard_view('dashboard-layout.php', ['tab' => $tab, 'contentView' => $view] + $vars);
}

/** Includes a view from partners/lib/views/ with $vars as its variables. */
function partner_dashboard_view(string $view, array $vars): void
{
    extract($vars, EXTR_SKIP);
    include __DIR__ . '/views/' . $view;
}

/** Sends a file download and ends the request. */
function partner_dashboard_send_file(string $bytes, string $fileName, string $mime): never
{
    header('Content-Type: ' . $mime);
    header('Content-Disposition: attachment; filename="' . str_replace('"', '', $fileName) . '"');
    header('Content-Length: ' . strlen($bytes));
    header('Cache-Control: private, no-store');
    echo $bytes;
    exit;
}

function pkd_e(mixed $text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}
