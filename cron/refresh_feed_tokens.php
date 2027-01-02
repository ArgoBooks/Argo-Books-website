<?php
declare(strict_types=1);

/** Renews each Square feed connection's access token at least every 7 days, and expires Square and Qonto sign-ins left pending for 30 minutes. */

// Schedule: daily, on each host.
//   50 3 * * * /usr/bin/php /home/argorobots/public_html/cron/refresh_feed_tokens.php

if (php_sapi_name() !== 'cli' && !empty($_SERVER['REMOTE_ADDR'])) {
    http_response_code(403);
    exit('CLI only');
}

require_once __DIR__ . '/../db_connect.php';
require_once __DIR__ . '/lib/run_tracker.php';
require_once __DIR__ . '/lib/feed_token_helpers.php';

global $pdo;

// db_connect.php leaves $pdo null on a failed connection, and cron_runs cannot record a run without a database, so this one failure goes to error_log only.
if (!$pdo instanceof PDO) {
    error_log('[refresh_feed_tokens] No database connection; no tokens were renewed.');
    exit(1);
}

// The dev host runs this cron too for its sandbox connections, and cron_runs has no environment column, so each environment records its runs under its own name.
$cronName = current_environment() === 'production' ? 'refresh_feed_tokens' : 'refresh_feed_tokens_sandbox';

// A second run at the same time would renew the same connections twice, since both read the due list before either has renewed anything.
$lockFile = __DIR__ . '/logs/refresh_feed_tokens.lock';
if (!is_dir(__DIR__ . '/logs')) {
    @mkdir(__DIR__ . '/logs', 0755, true);
}
$lockHandle = fopen($lockFile, 'c');
if ($lockHandle === false || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
    // A run still going is not an error, but a lock that cannot be opened stops every run, so it is one.
    $skipNote = $lockHandle === false ? "cannot open $lockFile (check permissions)" : 'Skipped: a previous run still holds the lock.';
    cron_run_finish($pdo, cron_run_start($pdo, $cronName), $lockHandle === false ? 'error' : 'ok', $skipNote);
    exit($lockHandle === false ? 1 : 0);
}

$runId = cron_run_start($pdo, $cronName);

try {
    $note = feed_token_refresh_run($pdo);
    if ($note !== null) {
        error_log('[refresh_feed_tokens] ' . $note);
    }
    cron_run_finish($pdo, $runId, $note === null ? 'ok' : 'error', $note);
} catch (Throwable $e) {
    error_log('[refresh_feed_tokens] failed: ' . $e->getMessage());
    cron_run_finish($pdo, $runId, 'error', substr($e->getMessage(), 0, 500));
} finally {
    flock($lockHandle, LOCK_UN);
    fclose($lockHandle);
}
