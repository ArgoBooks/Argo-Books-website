<?php
// A visitor is a hash of their address and browser with a salt replaced every day, so nobody counts twice in a day or can be traced afterwards.

require_once __DIR__ . '/../../bot_filters.php';

const SLOWSUNDAY_STATS_GAMES = [
    'farmus' => ['name' => 'Farmus Maximus', 'page' => '/farmus-maximus/'],
    'fishus' => ['name' => 'Fishus Maximus', 'page' => '/fishus-maximus/'],
    'mosaicus' => ['name' => 'Mosaicus Maximus', 'page' => '/mosaicus-maximus/'],
    'legionus' => ['name' => 'Legionus Maximus', 'page' => '/legionus-maximus/'],
    'pixeltwin' => ['name' => 'Pixel Twin', 'page' => '/pixel-twin/'],
];

// Browsers still give these old names, which PHP knows but cannot place in a country.
const SLOWSUNDAY_OLD_ZONES = [
    'Asia/Calcutta' => 'IN', 'Asia/Katmandu' => 'NP', 'Asia/Rangoon' => 'MM', 'Asia/Saigon' => 'VN', 'Asia/Ulan_Bator' => 'MN',
    'Europe/Kiev' => 'UA', 'Atlantic/Faeroe' => 'FO', 'America/Godthab' => 'GL', 'Pacific/Truk' => 'FM', 'Pacific/Ponape' => 'FM', 'Pacific/Enderbury' => 'KI',
    'America/Buenos_Aires' => 'AR', 'America/Catamarca' => 'AR', 'America/Cordoba' => 'AR', 'America/Jujuy' => 'AR', 'America/Mendoza' => 'AR',
    'America/Indianapolis' => 'US', 'America/Louisville' => 'US',
];

const SLOWSUNDAY_SOURCE_HOSTS = [
    'slowsundaygames.com' => 'internal',
    'youtube.com' => 'youtube',
    'youtu.be' => 'youtube',
    'tiktok.com' => 'tiktok',
    'instagram.com' => 'instagram',
    'facebook.com' => 'facebook',
    'x.com' => 'x',
    't.co' => 'x',
    'twitter.com' => 'x',
    'bing.com' => 'bing',
    'duckduckgo.com' => 'duckduckgo',
    'search.brave.com' => 'brave',
    'ecosia.org' => 'ecosia',
    'yahoo.com' => 'yahoo',
    'reddit.com' => 'reddit',
    'itch.io' => 'itch',
    'steampowered.com' => 'steam',
    'steamcommunity.com' => 'steam',
    'linktr.ee' => 'linktree',
    'argorobots.com' => 'argorobots',
];

/**
 * Where a visit came from: the ?from= tag on the link when there is one, otherwise the site that sent it, or direct.
 */
function slowsunday_stats_source(mixed $from, mixed $referrer): string
{
    if (is_string($from) && preg_match('/^[a-z0-9_-]{1,30}$/', strtolower(trim($from)))) {
        return strtolower(trim($from));
    }
    $host = is_string($referrer) ? parse_url(trim($referrer), PHP_URL_HOST) : null;
    if (!is_string($host) || $host === '') {
        return 'direct';
    }
    $host = rtrim(strtolower($host), '.');
    if (preg_match('/(^|\.)google\.[a-z.]+$/', $host)) {
        return 'google';
    }
    foreach (SLOWSUNDAY_SOURCE_HOSTS as $known => $source) {
        if ($host === $known || str_ends_with($host, '.' . $known)) {
            return $source;
        }
    }
    $host = preg_replace('/^(www|m)\./', '', $host);
    return substr(preg_replace('/[^a-z0-9.-]/', '', $host), 0, 40) ?: 'direct';
}

function slowsunday_stats_device(string $userAgent): string
{
    if (preg_match('/iPad|Tablet|PlayBook|Silk|Kindle/i', $userAgent) || (stripos($userAgent, 'Android') !== false && stripos($userAgent, 'Mobile') === false)) {
        return 'tablet';
    }
    if (preg_match('/Mobi|iPhone|iPod|Android|Windows Phone/i', $userAgent)) {
        return 'phone';
    }
    return 'computer';
}

/**
 * The page's path, or null for anything that does not look like one of the site's own addresses.
 */
function slowsunday_stats_page(mixed $page): ?string
{
    if (!is_string($page)) {
        return null;
    }
    $page = preg_replace('#/index\.html$#', '/', strtolower($page));
    return preg_match('#^/[a-z0-9._/-]{0,79}$#', $page) && !str_contains($page, '..') ? $page : null;
}

function slowsunday_stats_trackable(string $ip, string $userAgent): bool
{
    return !is_likely_bot($userAgent) && !is_nontracked_ip($ip);
}

/**
 * Today's hash for this address and browser. The first call of a day makes the day's salt and deletes the older ones.
 */
function slowsunday_stats_visitor(PDO $pdo, string $ip, string $userAgent): string
{
    $today = date('Y-m-d');
    $made = $pdo->prepare('INSERT IGNORE INTO slowsunday_visitor_salts (day, salt) VALUES (?, ?)');
    $made->execute([$today, bin2hex(random_bytes(32))]);
    if ($made->rowCount() === 1) {
        $pdo->prepare('DELETE FROM slowsunday_visitor_salts WHERE day < ?')->execute([$today]);
    }
    $stmt = $pdo->prepare('SELECT salt FROM slowsunday_visitor_salts WHERE day = ?');
    $stmt->execute([$today]);
    return hash_hmac('sha256', $ip . '|' . $userAgent, (string) $stmt->fetchColumn());
}

/**
 * Records one page view. A visitor's first page of the day is their landing, which alone carries the source and country.
 */
function slowsunday_record_visit(PDO $pdo, string $visitor, string $page, string $source, string $device, ?string $country): void
{
    $env = current_environment();
    $stmt = $pdo->prepare('SELECT 1 FROM slowsunday_visits WHERE environment = ? AND visitor = ? LIMIT 1');
    $stmt->execute([$env, $visitor]);
    $landing = $stmt->fetchColumn() === false;

    if ($landing && $source === 'internal') {
        $source = 'direct';
    }
    $pdo->prepare('INSERT INTO slowsunday_visits (environment, visitor, page, source, device, country, landing) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$env, $visitor, $page, $source, $device, $landing ? $country : null, $landing ? 1 : 0]);
}

/**
 * Records a download with the source, device and country of the visitor's landing today. A download with no page view counts only when itch.io sent it, since otherwise it is a bot following the links.
 */
function slowsunday_record_download(PDO $pdo, string $game, string $os, string $visitor, ?string $referrer = null, string $device = 'computer'): void
{
    $env = current_environment();
    $stmt = $pdo->prepare('SELECT source, device, country FROM slowsunday_visits WHERE environment = ? AND visitor = ? AND landing = 1 ORDER BY id LIMIT 1');
    $stmt->execute([$env, $visitor]);
    $landing = $stmt->fetch();
    if ($landing === false) {
        // The itch pages link straight to the download, so an itch player never views a page here.
        if (slowsunday_stats_source(null, $referrer) !== 'itch') {
            return;
        }
        $landing = ['source' => 'itch', 'device' => $device, 'country' => null];
    }
    $pdo->prepare('INSERT INTO slowsunday_downloads (environment, game, os, visitor, source, device, country) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$env, $game, $os, $visitor, $landing['source'], $landing['device'], $landing['country']]);
}

/**
 * Notes that a copy of a game started, so the stats can count new and returning players.
 */
function slowsunday_record_player(PDO $pdo, string $game, string $installHash): void
{
    $pdo->prepare('INSERT INTO slowsunday_players (environment, game, install_hash) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE last_seen = CURRENT_TIMESTAMP')
        ->execute([current_environment(), $game, $installHash]);
}

/**
 * The country of the browser's time zone, such as CA for America/Toronto, so no address is ever looked up.
 */
function slowsunday_stats_country(mixed $zone): ?string
{
    if (!is_string($zone) || !in_array($zone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
        return null;
    }
    $code = SLOWSUNDAY_OLD_ZONES[$zone] ?? (new DateTimeZone($zone))->getLocation()['country_code'] ?? '';
    return preg_match('/^[A-Z]{2}$/', $code) ? $code : null;
}

/**
 * Sends the answer to the browser now and keeps the script running, so recording a stat never slows a page or a download.
 */
function slowsunday_finish_response(): void
{
    ignore_user_abort(true);
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
        return;
    }
    if (function_exists('litespeed_finish_request')) {
        litespeed_finish_request();
        return;
    }
    header('Content-Length: 0');
    header('Connection: close');
    while (ob_get_level() > 0) {
        ob_end_flush();
    }
    flush();
}
