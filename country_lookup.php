<?php
// Country lookups that start no session and read no table, for the website's pages and for the app's calls to the API.

require_once __DIR__ . '/db_connect.php';

/** The country asked for with ?country=XX, honoured only outside production so a page or API answer can be checked as a visitor from there would see it. */
function country_from_query(): ?string
{
    if (current_environment() !== 'production' && preg_match('/^[A-Za-z]{2}$/', $_GET['country'] ?? '')) {
        return strtoupper($_GET['country']);
    }
    return null;
}

/** The two-letter country ipinfo.io gives for a public IP address, or null for a private, reserved or malformed one or when ipinfo can't answer. */
function ipinfo_country(string $ip_address): ?string
{
    if (filter_var($ip_address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false
        || !function_exists('curl_init')) {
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
        error_log("ipinfo_country: ipinfo answered HTTP {$http_code}");
        return null;
    }

    $country_code = $token !== '' ? (json_decode($response, true)['country_code'] ?? '') : trim($response);
    // ipinfo answers an address it can't place with text that isn't a country code.
    return is_string($country_code) && preg_match('/^[A-Z]{2}$/', $country_code) ? $country_code : null;
}
