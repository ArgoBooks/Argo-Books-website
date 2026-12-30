<?php
// The languages the home page is translated into, and the strings every page prints, read from shared/lang/<code>.php.

require_once __DIR__ . '/site-base-path.php';

if (!function_exists('site_languages')) {

/** Each language with a home page of its own, by its code, named in that language. */
function site_languages(): array
{
    return [
        'en' => 'English',
        'es' => 'Español',
        'fr' => 'Français',
        'de' => 'Deutsch',
        'nl' => 'Nederlands',
        'ja' => '日本語',
        'pt' => 'Português',
        'it' => 'Italiano',
        'sv' => 'Svenska',
    ];
}

/** The language of the page being rendered, which is English unless the page called set_site_lang(). */
function site_lang(): string
{
    return $GLOBALS['site_lang'] ?? 'en';
}

function set_site_lang(string $lang): void
{
    if (!isset(site_languages()[$lang])) {
        throw new InvalidArgumentException("No strings file for language '$lang'");
    }
    $GLOBALS['site_lang'] = $lang;
}

/** Every string in $lang, keyed as in shared/lang/en.php, with the English filling in any key the language lacks. */
function site_strings(string $lang): array
{
    static $cache = [];
    if (!isset($cache[$lang])) {
        $english = require __DIR__ . '/../../shared/lang/en.php';
        $cache[$lang] = $lang === 'en'
            ? $english
            : array_replace_recursive($english, require __DIR__ . '/../../shared/lang/' . $lang . '.php');
    }
    return $cache[$lang];
}

/** The string $key in $lang, unescaped, with each placeholder in $vars replaced by its value. */
function t_in(string $lang, string $key, array $vars = []): string
{
    $strings = site_strings($lang);
    if (!isset($strings[$key]) || !is_string($strings[$key])) {
        trigger_error("Missing string '$key'", E_USER_WARNING);
        return $key;
    }
    return strtr($strings[$key], $vars);
}

/** The string $key in the page's language, HTML-escaped, then with each placeholder in $vars replaced by its value exactly as given. */
function t(string $key, array $vars = []): string
{
    return strtr(htmlspecialchars(t_in(site_lang(), $key)), $vars);
}

/** The string $key in the page's language, unescaped, for JSON and for text the caller escapes. */
function t_raw(string $key, array $vars = []): string
{
    return t_in(site_lang(), $key, $vars);
}

/** English made somewhere else, such as a plan feature from config/plans.json, in the page's language, where a {name} in a phrase matches the number or word that fills it. */
function t_text(string $english): string
{
    if (site_lang() === 'en') {
        return $english;
    }
    $phrases = site_strings(site_lang())['phrases'];
    if (isset($phrases[$english])) {
        return $phrases[$english];
    }
    foreach ($phrases as $from => $to) {
        if (!str_contains($from, '{')) {
            continue;
        }
        preg_match_all('/\{([a-z_]+)\}/', $from, $names);
        $pattern = '/^' . preg_replace('/\\\\\{[a-z_]+\\\\\}/', '(\S+)', preg_quote($from, '/')) . '$/u';
        if (preg_match($pattern, $english, $match)) {
            $values = array_combine($names[1], array_slice($match, 1));
            return preg_replace_callback('/\{([a-z_]+)\}/', fn($name) => $values[$name[1]] ?? $name[0], $to);
        }
    }
    return $english;
}

/** A plan feature from get_plan_features() with its label and detail in the page's language. */
function t_feature($feature)
{
    if (is_string($feature)) {
        return t_text($feature);
    }
    $feature['label'] = t_text($feature['label']);
    if (!empty($feature['detail'])) {
        $feature['detail'] = t_text($feature['detail']);
    }
    return $feature;
}

/** The home page of $lang, relative to the site base: '' for English and 'es/' for Spanish. */
function site_home_path(?string $lang = null): string
{
    $lang ??= site_lang();
    return $lang === 'en' ? '' : $lang . '/';
}

/** The public address of $lang's home page, for canonical and hreflang links. */
function site_home_url(string $lang): string
{
    return 'https://argorobots.com/' . site_home_path($lang);
}

/** The translated language a browser asks for ahead of English, from its Accept-Language header, or null when it prefers English or none of them. */
function preferred_site_lang(string $acceptLanguage): ?string
{
    $ranked = [];
    foreach (explode(',', $acceptLanguage) as $position => $part) {
        $bits = explode(';', $part);
        $tag = strtolower(trim($bits[0]));
        $quality = 1.0;
        foreach (array_slice($bits, 1) as $param) {
            if (preg_match('/^\s*q\s*=\s*([0-9.]+)\s*$/i', $param, $m)) {
                $quality = (float) $m[1];
            }
        }
        if ($tag === '' || $tag === '*' || $quality <= 0) {
            continue;
        }
        $ranked[] = [$quality, -$position, explode('-', $tag)[0]];
    }
    rsort($ranked);
    foreach ($ranked as [, , $primary]) {
        if ($primary === 'en') {
            return null;
        }
        if (isset(site_languages()[$primary])) {
            return $primary;
        }
    }
    return null;
}

}
