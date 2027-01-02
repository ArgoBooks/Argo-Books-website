<?php
// The FEEDS_ENABLED switch, kept apart from the rest of the library so the guide pages and the sitemap can ask it without opening the database.

/** Whether the Square and Qonto connections are switched on; off unless FEEDS_ENABLED is true. */
function feeds_enabled(): bool
{
    // The guide pages never load db_connect.php, so .env is read here when nothing has read it yet.
    if (!isset($_ENV['APP_ENV'])) {
        $root = dirname(__DIR__, 3);
        require_once $root . '/vendor/autoload.php';
        Dotenv\Dotenv::createImmutable($root)->safeLoad();
    }
    return filter_var($_ENV['FEEDS_ENABLED'] ?? 'false', FILTER_VALIDATE_BOOLEAN);
}

/** The guide pages the switch hides, by file name without .php. */
const FEEDS_GUIDE_PAGES = ['square-integration', 'qonto-integration', 'wise-integration'];

/** End the request with the site's 404 page when the switch is off, for the guide pages. */
function feeds_guide_page_or_404(): void
{
    if (!feeds_enabled()) {
        http_response_code(404);
        readfile(dirname(__DIR__, 3) . '/error-pages/404.html');
        exit;
    }
}
