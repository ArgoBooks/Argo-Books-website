<?php
// Start a session if one doesn't exist so we can check admin status
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/bot_filters.php';

/**
 * Track a statistical event
 *
 * @param string $event_type Type of event (download, page_view, etc.)
 * @param string $event_data Additional event data
 * @return bool Success status
 */
function track_event($event_type, $event_data = '')
{
    // Don't track statistics for logged in admins
    if (isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true) {
        return false;
    }

    $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
    if (is_likely_bot($user_agent)) {
        return false;
    }

    if (is_nontracked_ip($_SERVER['REMOTE_ADDR'] ?? null)) {
        return false;
    }

    global $pdo;
    if (!$pdo) {
        return false;
    }
    $ip_address = $_SERVER['REMOTE_ADDR'];

    try {
        // Only record one occurrence of an event per IP per day
        $today_start = date('Y-m-d 00:00:00');
        $exists_stmt = $pdo->prepare('SELECT 1 FROM statistics WHERE event_type = ? AND event_data = ? AND ip_address = ? AND created_at >= ? LIMIT 1');
        $exists_stmt->execute([$event_type, $event_data, $ip_address, $today_start]);
        if ($exists_stmt->fetch() !== false) {
            return false;
        }

        $country_code = country_for_ip($ip_address);

        // Insert event
        $stmt = $pdo->prepare('INSERT INTO statistics (event_type, event_data, ip_address, user_agent, country_code) VALUES (?, ?, ?, ?, ?)');
        $result = $stmt->execute([$event_type, $event_data, $ip_address, $user_agent, $country_code]);

        return $result;
    } catch (PDOException $e) {
        return false;
    }
}

/**
 * The two-letter country for an IP address, from an earlier statistics row when there is one, otherwise from ipinfo.io.
 */
function country_for_ip(string $ip_address): ?string
{
    global $pdo;

    $check_stmt = $pdo->prepare('SELECT country_code FROM statistics WHERE ip_address = ? AND country_code IS NOT NULL AND country_code != "" LIMIT 1');
    $check_stmt->execute([$ip_address]);
    $row = $check_stmt->fetch();
    if ($row !== false) {
        return $row['country_code'];
    }

    if (!function_exists('curl_init')) {
        return null;
    }

    // IPinfo Lite has no lookup limit, while the keyless address refuses many of the shared server's lookups.
    $token = trim($_ENV['IPINFO_TOKEN'] ?? '');
    $url = $token !== ''
        ? "https://api.ipinfo.io/lite/{$ip_address}?token=" . rawurlencode($token)
        : "https://ipinfo.io/{$ip_address}/country";
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 3);
    curl_setopt($ch, CURLOPT_USERAGENT, 'ArgoSalesTracker/1.0');
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($http_code != 200 || !is_string($response)) {
        error_log("country_for_ip: ipinfo answered HTTP {$http_code}");
        return null;
    }

    $country_code = $token !== '' ? (json_decode($response, true)['country_code'] ?? '') : trim($response);
    // ipinfo answers a private or reserved address with text that isn't a country code.
    return is_string($country_code) && preg_match('/^[A-Z]{2}$/', $country_code) ? $country_code : null;
}

/**
 * The visitor's two-letter country, or null when it can't be told, looked up once per session.
 */
function visitor_country(): ?string
{
    // Outside production, ?country=CA shows the page as a visitor from that country would see it.
    if (current_environment() !== 'production' && preg_match('/^[A-Za-z]{2}$/', $_GET['country'] ?? '')) {
        return strtoupper($_GET['country']);
    }
    if (array_key_exists('visitor_country', $_SESSION)) {
        return $_SESSION['visitor_country'];
    }

    global $pdo;
    $country = null;
    $ip_address = $_SERVER['REMOTE_ADDR'] ?? '';
    // Crawlers skip the lookup and see the page everyone else sees.
    if ($pdo && $ip_address !== '' && !is_likely_bot($_SERVER['HTTP_USER_AGENT'] ?? '')) {
        try {
            $country = country_for_ip($ip_address);
        } catch (PDOException $e) {
            error_log('visitor_country: ' . $e->getMessage());
        }
    }
    $_SESSION['visitor_country'] = $country;
    return $country;
}

/**
 * Track a page view
 *
 * @param string $page The page being viewed (e.g., 'homepage', 'download', 'documentation')
 * @return bool Success status
 */
function track_page_view($page)
{
    $result = track_event('page_view', $page);
    return $result;
}

/**
 * Register a page view to be recorded via a client-side JS beacon (emitted by
 * shared/layout.php) instead of recording it here, server-side. Because the
 * beacon only fires when the browser actually runs JavaScript, this excludes
 * headless scrapers that load the HTML but never execute JS, which otherwise
 * flood the stats with fake "views". The beacon posts back to
 * api/invoice-generator/track.php, which calls track_page_view() for real.
 */
function defer_client_page_view(string $page): void
{
    if (preg_match('/^[a-z0-9_-]+$/', $page)) {
        $GLOBALS['__client_page_view'] = $page;
    }
}

/**
 * Track a referral visit from a source parameter
 *
 * @param string $source_code The source code from URL parameter (e.g., 'google-ad', 'twitter-sponsor')
 * @param string $page_url The current page URL
 * @return bool Success status
 */
function track_referral_visit($source_code, $page_url = '')
{
    // Don't track statistics for logged in admins
    if (isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true) {
        return false;
    }

    $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
    if (is_likely_bot($user_agent)) {
        return false;
    }

    if (is_nontracked_ip($_SERVER['REMOTE_ADDR'] ?? null)) {
        return false;
    }

    global $pdo;
    $ip_address = $_SERVER['REMOTE_ADDR'];

    // Store source in session for conversion tracking (runs even if DB is down)
    if (!isset($_SESSION['referral_source'])) {
        $_SESSION['referral_source'] = $source_code;
    }

    if (!$pdo) {
        return false;
    }

    try {
        // Check if this IP already visited from this source today
        $today_start = date('Y-m-d 00:00:00');
        $exists_stmt = $pdo->prepare('SELECT 1 FROM referral_visits WHERE source_code = ? AND ip_address = ? AND visited_at >= ? LIMIT 1');
        $exists_stmt->execute([$source_code, $ip_address, $today_start]);
        if ($exists_stmt->fetch() !== false) {
            return false; // Already tracked this IP for this source today
        }

        $country_code = null;

        // Check if we already have this IP's country code
        $check_stmt = $pdo->prepare('SELECT country_code FROM referral_visits WHERE ip_address = ? AND country_code IS NOT NULL AND country_code != "" LIMIT 1');
        $check_stmt->execute([$ip_address]);
        $row = $check_stmt->fetch();

        if ($row !== false) {
            $country_code = $row['country_code'];
        } else {
            // New IP, get country code from API
            if (function_exists('curl_init')) {
                $ch = curl_init("https://ipinfo.io/{$ip_address}/country");
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_TIMEOUT, 3);
                curl_setopt($ch, CURLOPT_USERAGENT, 'ArgoSalesTracker/1.0');
                $response = curl_exec($ch);
                $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

                if ($http_code == 200 && !empty($response)) {
                    $country_code = trim($response);
                }
            }
        }

        // Insert referral visit
        $stmt = $pdo->prepare('INSERT INTO referral_visits (source_code, page_url, ip_address, user_agent, country_code) VALUES (?, ?, ?, ?, ?)');
        $result = $stmt->execute([$source_code, $page_url, $ip_address, $user_agent, $country_code]);

        return $result;
    } catch (PDOException $e) {
        return false;
    }
}
