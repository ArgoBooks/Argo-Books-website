<?php
// slowsundaygames.com serves this same admin, so every page belongs to one of the two sites and opens at that site's address.

const ADMIN_SLOWSUNDAY_SECTIONS = ['slowsunday-stats', 'slowsunday-players', 'slowsunday-boards', 'slowsunday-outreach', 'slowsunday-affiliates', 'slowsunday-news', 'pixel-twin'];

/**
 * 'slowsunday' on slowsundaygames.com, 'argo' on argorobots.com, and 'both' anywhere else, so dev and local copies reach every page.
 */
function admin_site(string $host): string
{
    $host = preg_replace(['/:\d+$/', '/^www\./'], '', strtolower($host));
    return match ($host) {
        'slowsundaygames.com' => 'slowsunday',
        'argorobots.com' => 'argo',
        default => 'both',
    };
}

/**
 * The admin folder a script sits in, such as "pixel-twin", or "" for a script in the admin's own folder.
 */
function admin_section(string $scriptName): string
{
    return preg_match('#/admin/([^/]+)/#', $scriptName, $m) ? $m[1] : '';
}

/**
 * The address a page opened on the other site belongs at, or null when it is already on its own site.
 */
function admin_site_redirect(string $site, string $scriptName, string $requestUri): ?string
{
    $section = admin_section($scriptName);
    $slowSunday = in_array($section, ADMIN_SLOWSUNDAY_SECTIONS, true);
    if ($site === 'argo' && $slowSunday) {
        return 'https://slowsundaygames.com' . $requestUri;
    }
    if ($site === 'slowsunday' && $section !== '' && !$slowSunday) {
        return 'https://argorobots.com' . $requestUri;
    }
    if ($site === 'slowsunday' && $section === '' && basename($scriptName) === 'index.php') {
        return '/admin/slowsunday-stats/';
    }
    return null;
}
