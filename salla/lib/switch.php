<?php
// The SALLA_ENABLED switch, kept apart from the rest of the library so the guide page and the sitemap can ask it without opening the database.

/** Whether the Salla app is switched on; off unless SALLA_ENABLED is true. */
function salla_enabled(): bool
{
    // The guide pages never load db_connect.php, so .env is read here when nothing has read it yet.
    if (!isset($_ENV['APP_ENV'])) {
        $root = dirname(__DIR__, 2);
        require_once $root . '/vendor/autoload.php';
        Dotenv\Dotenv::createImmutable($root)->safeLoad();
    }
    return filter_var($_ENV['SALLA_ENABLED'] ?? 'false', FILTER_VALIDATE_BOOLEAN);
}

/** The guide page the switch hides, by file name without .php. */
const SALLA_GUIDE_PAGE = 'salla-integration';

/** End the request with the site's 404 page when the switch is off. */
function salla_page_or_404(): void
{
    if (!salla_enabled()) {
        http_response_code(404);
        readfile(dirname(__DIR__, 2) . '/error-pages/404.html');
        exit;
    }
}
