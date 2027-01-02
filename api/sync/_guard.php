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

    if ($e instanceof PDOException) {
        sync_database_failure($e);
    }
    sync_fail(500, 'SERVER_ERROR', 'The sync server ran into a problem. Please try again later.');
}

// MySQL errors that clear up on the next try: lock waits, deadlocks, too many connections and a lost connection.
const SYNC_TRANSIENT_DB_ERRORS = [1040, 1205, 1213, 2002, 2006, 2013];

// MySQL errors for a statement too large to send, which only a smaller upload fixes.
const SYNC_TOO_LARGE_DB_ERRORS = [1153, 1301];

/** Answers a database failure: a wait for one that clears up, 413 for an upload too large to store, and DATABASE_REFUSED with the code for the rest. */
function sync_database_failure(PDOException $e): never
{
    $code = (int) ($e->errorInfo[1] ?? 0);
    if (in_array($code, SYNC_TOO_LARGE_DB_ERRORS, true)) {
        sync_fail(413, 'PAYLOAD_TOO_LARGE', "The sync server's database can't store anything this large.",
            function_exists('sync_snapshot_limit_bytes') ? ['limit_bytes' => sync_snapshot_limit_bytes()] : []);
    }
    if ($code === 0 || in_array($code, SYNC_TRANSIENT_DB_ERRORS, true)) {
        if (!headers_sent()) {
            header('Retry-After: 30');
        }
        sync_fail(503, 'SERVICE_UNAVAILABLE', 'The sync server is busy. Please try again shortly.');
    }
    sync_fail(500, 'DATABASE_REFUSED', "The sync server's database refused the request (MySQL error $code).", ['db_error' => $code]);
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
