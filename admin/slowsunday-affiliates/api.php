<?php
require_once __DIR__ . '/../admin_session.php';
require_once __DIR__ . '/../../db_connect.php';
require_once __DIR__ . '/../../slowsunday/lib/affiliates.php';

header('Content-Type: application/json');

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$input = is_array($input) ? $input : [];

$csrfSession = $_SESSION['csrf_token'] ?? null;
$csrfRequest = $input['csrf_token'] ?? '';
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$csrfSession || !is_string($csrfRequest) || !hash_equals($csrfSession, $csrfRequest)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid CSRF token']);
    exit;
}

// Released now that auth and CSRF are read, because PHP holds the session lock until the request ends and a slow SMTP call would hang every other admin request.
session_write_close();

function ssa_reply(bool $success, string $message): never
{
    echo json_encode(['success' => $success, 'message' => $message]);
    exit;
}

$action = $_GET['action'] ?? '';
$id = (int) ($input['id'] ?? 0);

try {
    switch ($action) {
        case 'approve':
        case 'decline':
            if (!slowsunday_decide_affiliate($pdo, $id, $action === 'approve', $mailed)) {
                ssa_reply(false, 'That application is no longer waiting. Reload the page.');
            }
            $done = $action === 'approve' ? 'Approved.' : 'Turned down.';
            ssa_reply((bool) $mailed, $done . ($mailed ? ' They have been emailed.' : ' The email to them could not be sent, so write to them yourself.'));

        case 'mark_paid':
            $result = slowsunday_mark_paid($pdo, $id, (string) ($input['note'] ?? ''), (int) ($input['amount_cents'] ?? 0));
            if (!$result['ok']) {
                ssa_reply(false, $result['error'] === 'changed'
                    ? 'The payable amount has changed since this page was loaded, so nothing was recorded. Reload the page and check the amount.'
                    : 'Less than CA$' . intdiv(SLOWSUNDAY_PAYOUT_MINIMUM_CENTS, 100) . ' is payable, so nothing was recorded.');
            }
            ssa_reply(true, 'Recorded a payout of CA$' . number_format($result['amount_cents'] / 100, 2) . '.');

        default:
            http_response_code(400);
            ssa_reply(false, 'Unknown action.');
    }
} catch (Throwable $e) {
    error_log('admin slowsunday-affiliates ' . $action . ': ' . $e->getMessage());
    http_response_code(500);
    ssa_reply(false, 'Something went wrong. Check the server log.');
}
