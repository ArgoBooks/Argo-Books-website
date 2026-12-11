<?php
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../slowsunday/lib/games.php';

// The site's address comes from .env, and a download needs nothing else, so it works while the database is down.
Dotenv\Dotenv::createImmutable(__DIR__ . '/../..')->safeLoad();

header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

$game = slowsunday_game($_GET['game'] ?? null);
$url = $game === null ? null : slowsunday_download_url($game['id'], $_GET['os'] ?? null, __DIR__ . '/../../slowsundaygames/updates');
if ($url === null) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo "This download is not available right now. Please try again later, or write to us from the support page.\n";
    exit;
}
header('Location: ' . $url, true, 302);
