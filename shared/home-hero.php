<?php
require_once __DIR__ . '/../resources/includes/i18n.php';

/** The home page headline for a visitor from $country on the $lang home page: the country's own one written in $lang when there is one, otherwise the page's general one, with the language tag it is written in. */
function home_hero(?string $country, string $lang): array
{
    $country = strtoupper((string) $country);
    $hero = (require __DIR__ . '/data/market-heroes.php')[$country] ?? null;
    if ($lang === 'en' && $hero !== null) {
        return ['lines' => $hero['lines'], 'subtitle' => $hero['subtitle'], 'language' => 'en'];
    }
    if ($lang !== 'en') {
        $local = $hero['local'] ?? null;
        if ($local !== null && explode('-', $local['language'])[0] === $lang) {
            return $local;
        }
        $another = (require __DIR__ . '/data/market-heroes-languages.php')[$country][$lang] ?? null;
        if ($another !== null) {
            return $another;
        }
    }
    return [
        'lines' => [t_in($lang, 'hero.line1'), t_in($lang, 'hero.line2'), t_in($lang, 'hero.line3')],
        'subtitle' => t_in($lang, 'hero.subtitle'),
        'language' => $lang,
    ];
}
