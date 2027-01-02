<?php
/**
 * Router for the throwaway PHP server the Shopify tests run against: /webhooks/shopify.php, /shopify/ and /api/shopify/.
 * Like sample-router.php it loads .env.testing first, so the server uses the test database and the test app settings.
 */
declare(strict_types=1);

$root = (string) realpath(dirname(__DIR__, 3));

require_once $root . '/vendor/autoload.php';
require_once __DIR__ . '/shopify-test-env.php';
Dotenv\Dotenv::createMutable($root, '.env.testing')->load();

if (($_ENV['DB_NAME'] ?? '') !== 'argo_books_test') {
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'shopify harness refused to start: DB_NAME is not argo_books_test']);
    return true;
}

// Set before db_connect.php loads .env, which never overwrites a value already present.
foreach (shopify_test_server_env($root) as $key => $value) {
    $_ENV[$key] = $value;
}
// A test can blank Shopify settings for one request, for example to see an endpoint refuse to run without its secret.
foreach (explode(',', (string) ($_SERVER['HTTP_X_HARNESS_UNSET_ENV'] ?? '')) as $key) {
    $key = trim($key);
    if (str_starts_with($key, 'SHOPIFY_')) {
        $_ENV[$key] = '';
    }
}

$uri = (string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH);
$script = null;

if ($uri === '/webhooks/shopify.php') {
    $script = (string) realpath($root . '/webhooks/shopify.php');
} elseif (preg_match('#^/(shopify|api/shopify)(/.*)?$#D', $uri) === 1 && !str_starts_with($uri, '/shopify/lib/')) {
    $path = $root . $uri;
    if (is_dir($path)) {
        $path = rtrim($path, '/') . '/index.php';
    }
    $real = realpath($path);
    $allowed = [realpath($root . '/shopify'), realpath($root . '/api/shopify')];
    foreach (array_filter($allowed) as $base) {
        if ($real !== false && str_starts_with($real, $base . DIRECTORY_SEPARATOR) && str_ends_with($real, '.php')) {
            $script = $real;
        }
    }
}

if ($script === null) {
    http_response_code(404);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'not part of the shopify harness: ' . $uri]);
    return true;
}

$_SERVER['SCRIPT_NAME'] = str_replace('\\', '/', substr($script, strlen($root)));
$_SERVER['SCRIPT_FILENAME'] = $script;
chdir(dirname($script));
require $script;

return true;
