<?php
// Router for the throwaway PHP server the sync tests run against: /api/sync/ and the guard's fault endpoint, on the test database only.
declare(strict_types=1);

$root = (string) realpath(dirname(__DIR__, 3));

require_once $root . '/vendor/autoload.php';
Dotenv\Dotenv::createMutable($root, '.env.testing')->load();

if (($_ENV['DB_NAME'] ?? '') !== 'argo_books_test') {
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'sync harness refused to start: DB_NAME is not argo_books_test']);
    return true;
}

// A test can run one request as production or with a smaller sync limit; set here, before db_connect.php loads .env, which never overwrites a value already present.
foreach (explode(',', (string) ($_SERVER['HTTP_X_HARNESS_ENV'] ?? '')) as $pair) {
    [$key, $value] = array_pad(explode('=', trim($pair), 2), 2, '');
    if ($key === 'APP_ENV' || str_starts_with($key, 'RL_SYNC_')) {
        $_ENV[$key] = $value;
    }
}

$uri = (string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH);
$script = null;
$scriptName = $uri;

if ($uri === '/harness/sync-fault') {
    $script = __DIR__ . '/sync-fault-endpoint.php';
} elseif (preg_match('#^/api/sync/([a-z]+/[a-z]+)(?:\.php|/)?$#D', $uri, $match) === 1) {
    // The apps call each endpoint without .php, which the site's .htaccess maps to the script, so the router maps it the same way.
    $real = realpath($root . '/api/sync/' . $match[1] . '.php');
    $base = realpath($root . '/api/sync');
    if ($real !== false && $base !== false && str_starts_with($real, $base . DIRECTORY_SEPARATOR)) {
        $script = $real;
        $scriptName = '/api/sync/' . $match[1] . '.php';
    }
}

if ($script === null) {
    http_response_code(404);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'not part of the sync harness: ' . $uri]);
    return true;
}

$_SERVER['SCRIPT_NAME'] = $scriptName;
$_SERVER['SCRIPT_FILENAME'] = $script;
chdir(dirname($script));
require $script;

return true;
