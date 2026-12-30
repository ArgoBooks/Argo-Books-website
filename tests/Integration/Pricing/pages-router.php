<?php
// Router for the pricing page tests' throwaway server; it loads .env.testing first so the pages only ever touch the test database.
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
    '/pricing/premium/checkout/' => '/pricing/premium/checkout/index.php',
    '/community/users/subscription.php' => '/community/users/subscription.php',
    '/community/users/profile.php' => '/community/users/profile.php',
    '/api/pricing/plans.php' => '/api/pricing/plans.php',
    '/legal/terms.php' => '/legal/terms.php',
];
$uri = (string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH);

if (!isset($pages[$uri])) {
    http_response_code(404);
    echo 'not part of the pricing harness: ' . $uri;
    return true;
}

// The subscription page needs a signed-in user, so a test names one and the page resumes this session.
if (isset($_SERVER['HTTP_X_HARNESS_USER_ID'])) {
    require_once $root . '/db_connect.php';
    session_start();
    $_SESSION['user_id'] = (int) $_SERVER['HTTP_X_HARNESS_USER_ID'];
    community_session_bind_password($pdo, $_SESSION['user_id'], $_SESSION);
    $_COOKIE[session_name()] = session_id();
    session_write_close();
}

$script = (string) realpath($root . $pages[$uri]);
$_SERVER['SCRIPT_NAME'] = $pages[$uri];
$_SERVER['SCRIPT_FILENAME'] = $script;
chdir(dirname($script));
require $script;

return true;
