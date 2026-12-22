<?php
/**
 * Router for the throwaway PHP server the pricing page tests run against: the home page and /pricing/.
 * Like sample-router.php it loads .env.testing first, so the pages' page-view tracking writes to the test database.
 */
declare(strict_types=1);

$root = (string) realpath(dirname(__DIR__, 3));

require_once $root . '/vendor/autoload.php';
Dotenv\Dotenv::createMutable($root, '.env.testing')->load();

if (($_ENV['DB_NAME'] ?? '') !== 'argo_books_test') {
    http_response_code(500);
    echo 'pricing harness refused to start: DB_NAME is not argo_books_test';
    return true;
}

$pages = [
    '/' => '/index.php',
    '/pricing/' => '/pricing/index.php',
];
$uri = (string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH);

if (!isset($pages[$uri])) {
    http_response_code(404);
    echo 'not part of the pricing harness: ' . $uri;
    return true;
}

$script = (string) realpath($root . $pages[$uri]);
$_SERVER['SCRIPT_NAME'] = $pages[$uri];
$_SERVER['SCRIPT_FILENAME'] = $script;
chdir(dirname($script));
require $script;

return true;
