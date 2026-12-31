<?php
// The claim form at /partners/{slug}/claim/, where a member confirms they belong and gets their free year by email.

session_start();
require_once __DIR__ . '/lib/partner_page.php';
require_once __DIR__ . '/../rate_limit_helper.php';
require_once __DIR__ . '/../partials/bot-trap.php';
require_once __DIR__ . '/../resources/icons.php';
require_once __DIR__ . '/../resources/includes/site-base-path.php';
require_once __DIR__ . '/../partials/fonts.php';

$partner = $pdo !== null ? partner_by_slug($pdo, strtolower((string) ($_GET['slug'] ?? ''))) : null;
if ($partner === null) {
    http_response_code(404);
    readfile(__DIR__ . '/../error-pages/404.html');
    exit;
}
$here = site_base_path() . 'partners/' . $partner['slug'] . '/claim/';
if ($partner['offer'] === 'code') {
    header('Location: ' . site_base_path() . 'partners/' . $partner['slug'] . '/');
    exit;
}

$_SESSION['pk_claim_csrf'] ??= bin2hex(random_bytes(16));
$partnerKey = (string) $partner['id'];
$vars = ['partner' => $partner, 'csrf' => $_SESSION['pk_claim_csrf'], 'error' => null, 'notice' => null, 'form' => ['email' => '', 'number' => '']];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['pk_claim_csrf'], (string) ($_POST['csrf'] ?? ''))) {
        $vars['error'] = 'The form timed out. Please try again.';
    } elseif (($_POST['action'] ?? '') === 'resend') {
        $claim = isset($_SESSION['pk_claims'][$partnerKey]) ? partner_claim_by_id($pdo, (int) $_SESSION['pk_claims'][$partnerKey]) : null;
        $message = null;
        if ($claim === null) {
            header('Location: ' . $here);
            exit;
        }
        if (rate_limit_hit('partner_claim_resend', 'claim-' . $claim['id'])) {
            $message = 'We have sent it a few times already. Please check your spam folder, or try again in an hour.';
        } elseif (!partner_resend_claim($pdo, $partner, $claim)) {
            $message = "We couldn't send it just now. Please try again in a few minutes.";
        }
        $_SESSION['pk_claim_notice'] = $message ?? 'We sent your key again.';
        header('Location: ' . $here . '?sent=1', true, 303);
        exit;
    } else {
        $email = trim((string) ($_POST['email'] ?? ''));
        $number = trim((string) ($_POST['number'] ?? ''));
        $vars['form'] = ['email' => $email, 'number' => $number];
        $numberField = partner_number_field($partner);
        if (bot_trap_caught()) {
            $vars['error'] = null;
            $vars['state'] = 'sent';
            $vars['status'] = 'sent';
            $vars['claim'] = ['email' => $email, 'number_enc' => null, 'last_sent_at' => date('Y-m-d H:i:s'), 'free_year_ends_at' => null];
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $vars['error'] = 'Enter your practice email, such as you@yourpractice.ca.';
        } elseif ($numberField['required'] && $number === '') {
            $vars['error'] = 'Enter your ' . strtolower($numberField['label']) . '.';
        } elseif ($number !== '' && !partner_number_valid($number)) {
            $vars['error'] = 'That ' . strtolower($numberField['label']) . " doesn't look right. Use the letters and numbers on your card.";
        } elseif (empty($_POST['confirm'])) {
            $vars['error'] = 'Tick the box to confirm you are a member and the key is for your own practice.';
        } elseif (rate_limit_hit('partner_claim_ip', get_client_ip())) {
            $vars['error'] = 'Too many tries from here. Please wait ' . rate_limit_wait_phrase('partner_claim_ip') . ' and try again.';
        } else {
            $result = partner_claim($pdo, $partner, $email, $numberField['asked'] ? $number : '', get_client_ip());
            $the = partner_name_ref($partner);
            switch ($result['status']) {
                case 'sent':
                case 'credited':
                case 'credit_pending':
                case 'already':
                    $_SESSION['pk_claims'][$partnerKey] = (int) $result['claim']['id'];
                    $_SESSION['pk_claim_status'][$partnerKey] = $result['status'];
                    header('Location: ' . $here . '?sent=1', true, 303);
                    exit;
                case 'number_used':
                    $vars['error'] = 'Someone has already claimed the offer with this ' . strtolower($numberField['label']) . ". If it wasn't you, ask $the to check your details.";
                    break;
                case 'not_found':
                    $vars['error'] = "We couldn't find you on the member list from $the. Check the email" . ($numberField['asked'] ? ' or the ' . strtolower($numberField['label']) : '') . ", or ask $the to check your details.";
                    break;
                default:
                    $vars['error'] = 'Check the email' . ($numberField['asked'] ? ' and the ' . strtolower($numberField['label']) : '') . ' and try again.';
            }
        }
    }
} elseif (isset($_GET['sent'])) {
    $claim = isset($_SESSION['pk_claims'][$partnerKey]) ? partner_claim_by_id($pdo, (int) $_SESSION['pk_claims'][$partnerKey]) : null;
    if ($claim === null) {
        header('Location: ' . $here);
        exit;
    }
    $vars['state'] = 'sent';
    $vars['claim'] = $claim;
    $vars['status'] = $claim['free_year_status'] === 'credit_applied' ? 'credited' : ($claim['free_year_status'] === 'credit_pending' ? 'credit_pending' : ($_SESSION['pk_claim_status'][$partnerKey] ?? 'sent'));
    $vars['notice'] = $_SESSION['pk_claim_notice'] ?? null;
    unset($_SESSION['pk_claim_notice']);
}

partner_claim_render($vars);
