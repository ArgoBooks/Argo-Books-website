<?php
require_once __DIR__ . '/../../db_connect.php';
require_once __DIR__ . '/../../rate_limit_helper.php';
require_once __DIR__ . '/../../slowsunday/lib/restore.php';

header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

set_exception_handler(function (Throwable $e): void {
    error_log('slowsunday ' . ($_SERVER['SCRIPT_NAME'] ?? '') . ': ' . get_class($e) . ': ' . $e->getMessage());
    slowsunday_fail(503, 'STORE_UNAVAILABLE', 'The store cannot be reached right now. Please try again in a few minutes.');
});

function slowsunday_respond(int $status, array $body): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body);
    exit;
}

function slowsunday_fail(int $status, string $code, string $message): never
{
    slowsunday_respond($status, ['error' => $code, 'message' => $message]);
}

function slowsunday_rate_limit(string $name, string $identifier): void
{
    if (rate_limit_hit($name, $identifier)) {
        header('Retry-After: ' . rate_limit_window($name));
        slowsunday_fail(429, 'RATE_LIMITED', 'Too many requests. Please try again in ' . rate_limit_wait_phrase($name) . '.');
    }
}

/**
 * The JSON body of a POST, or a BAD_REQUEST answer.
 */
function slowsunday_body(): array
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        slowsunday_fail(405, 'BAD_REQUEST', 'Send this as a POST.');
    }
    $decoded = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($decoded)) {
        slowsunday_fail(400, 'BAD_REQUEST', 'The request body must be a JSON object.');
    }
    return $decoded;
}

function slowsunday_require_game(array $body): array
{
    $game = slowsunday_game($body['game'] ?? null);
    if ($game === null) {
        slowsunday_fail(400, 'UNKNOWN_GAME', 'The store does not sell that game.');
    }
    return $game;
}

function slowsunday_require_install(array $body): string
{
    $install = $body['install'] ?? null;
    if (!slowsunday_valid_install($install)) {
        slowsunday_fail(400, 'BAD_REQUEST', 'install must be 64 lowercase hex characters.');
    }
    return $install;
}

function slowsunday_require_email(array $body): string
{
    $email = slowsunday_normalize_email($body['email'] ?? null);
    if ($email === null) {
        slowsunday_fail(400, 'BAD_REQUEST', 'Please enter a valid email address.');
    }
    return $email;
}

function slowsunday_pdo(): PDO
{
    $pdo = $GLOBALS['pdo'] ?? null;
    if (!$pdo instanceof PDO) {
        throw new SlowSundayUnavailable('No database connection');
    }
    return $pdo;
}
