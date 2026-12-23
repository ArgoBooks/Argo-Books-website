<?php
// Keeps every api/sync answer a JSON body, even after a PHP warning, an uncaught exception or a fatal error; _bootstrap.php installs it per request.

const SYNC_GUARD_FATAL_ERRORS = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR;

function sync_guard_install(): void
{
    ini_set('display_errors', '0');

    // The spare memory is released before answering after an out-of-memory error, so the answer itself has room to run.
    $GLOBALS['sync_guard'] = ['base' => ob_get_level(), 'answered' => false, 'reserve' => str_repeat(' ', 65536)];
    ob_start();
    set_exception_handler('sync_guard_exception');
    register_shutdown_function('sync_guard_shutdown');
}

/** Sends one JSON answer and ends the request. */
function sync_respond(int $status, array $body): never
{
    sync_emit($status, $body);
    exit;
}

/** Sends a JSON error answer: { success: false, errorCode, message } plus any extra fields. */
function sync_fail(int $status, string $errorCode, string $message, array $extra = []): never
{
    sync_respond($status, ['success' => false, 'errorCode' => $errorCode, 'message' => $message] + $extra);
}

/** Ends the request with a status and no body, as a CORS preflight expects. */
function sync_respond_empty(int $status): never
{
    sync_discard_output();
    sync_mark_answered();
    http_response_code($status);
    exit;
}

function sync_emit(int $status, array $body): void
{
    sync_discard_output();
    $json = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($json === false) {
        $status = 500;
        $json = '{"success":false,"errorCode":"SERVER_ERROR","message":"The sync server could not write its answer."}';
    }
    sync_mark_answered();
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
    }
    echo $json;
}

/** Drops whatever the endpoint printed so far, so the answer is the only thing in the body. */
function sync_discard_output(): void
{
    $base = $GLOBALS['sync_guard']['base'] ?? ob_get_level();
    while (ob_get_level() > $base) {
        if (!ob_end_clean()) {
            break;
        }
    }
}

function sync_mark_answered(): void
{
    if (isset($GLOBALS['sync_guard'])) {
        $GLOBALS['sync_guard']['answered'] = true;
    }
}

function sync_guard_exception(Throwable $e): void
{
    error_log('api/sync: ' . get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());

    // A database error is usually a lock or a dropped connection that clears up on the next try, so the client is told to wait rather than that something broke.
    if ($e instanceof PDOException) {
        if (!headers_sent()) {
            header('Retry-After: 30');
        }
        sync_fail(503, 'SERVICE_UNAVAILABLE', 'The sync server is busy. Please try again shortly.');
    }
    sync_fail(500, 'SERVER_ERROR', 'The sync server ran into a problem. Please try again later.');
}

function sync_guard_shutdown(): void
{
    if (!isset($GLOBALS['sync_guard']) || $GLOBALS['sync_guard']['answered']) {
        return;
    }
    unset($GLOBALS['sync_guard']['reserve']);

    $error = error_get_last();
    if ($error === null || !($error['type'] & SYNC_GUARD_FATAL_ERRORS)) {
        error_log('api/sync: ' . ($_SERVER['REQUEST_URI'] ?? 'an endpoint') . ' ended without an answer');
    }
    sync_emit(500, ['success' => false, 'errorCode' => 'SERVER_ERROR', 'message' => 'The sync server ran into a problem. Please try again later.']);
}
