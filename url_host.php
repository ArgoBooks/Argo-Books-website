<?php
// The host of a web address, read strictly, for the checks that decide where a link may lead.

/** The lower-case host, or null for any address a browser could read differently from parse_url(), which takes https://evil.com\@argorobots.com/ for argorobots.com. */
function strict_url_host(string $url, array $schemes = ['https']): ?string
{
    if (preg_match('/[\\\\\x00-\x20\x7f]/', $url)) {
        return null;
    }
    if (!preg_match('~^([a-z][a-z0-9+.-]*)://([^/?#]*)~i', $url, $m) || !in_array(strtolower($m[1]), $schemes, true)) {
        return null;
    }
    // Plain labels and an optional port only, so a user name, a password, a bracketed address or an encoded character never reaches the host check.
    if (!preg_match('/^((?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)(?::\d{1,5})?$/i', $m[2], $h)) {
        return null;
    }
    $host = strtolower($h[1]);
    $parsed = parse_url($url, PHP_URL_HOST);
    return is_string($parsed) && strtolower($parsed) === $host ? $host : null;
}

/** Whether a host is the domain itself or one of its subdomains. */
function host_is_within(string $host, string $domain): bool
{
    return $host === $domain || str_ends_with($host, '.' . $domain);
}
