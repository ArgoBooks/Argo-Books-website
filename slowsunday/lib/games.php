<?php

const SLOWSUNDAY_ZERO_DECIMAL = ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];
const SLOWSUNDAY_THREE_DECIMAL = ['BHD', 'JOD', 'KWD', 'OMR', 'TND'];

/**
 * Every game the store sells. The price is in CAD cents and is the only price the server charges.
 */
const SLOWSUNDAY_GAMES = [
    'farmus' => ['name' => 'Farmus Maximus', 'price_cents' => 499],
    'fishus' => ['name' => 'Fishus Maximus', 'price_cents' => 999],
    'mosaicus' => ['name' => 'Mosaicus Maximus', 'price_cents' => 499],
    'legionus' => ['name' => 'Legionus Maximus', 'price_cents' => 1299],
];

/**
 * The Maximus Bundle: these games in one website purchase, at this price in CAD cents, the only bundle price the server charges.
 */
const SLOWSUNDAY_BUNDLE = [
    'id' => 'maximus',
    'name' => 'The Maximus Bundle',
    'price_cents' => 2499,
    'games' => ['farmus', 'fishus', 'mosaicus', 'legionus'],
];

/**
 * Games offered only as free downloads, kept apart from SLOWSUNDAY_GAMES so no checkout can ever be made for one.
 */
const SLOWSUNDAY_FREE_DOWNLOADS = ['pixeltwin'];

/**
 * The game with its download and page addresses, or null for an id the store does not sell.
 *
 * @return array{id:string, name:string, price_cents:int, windows_url:string, mac_url:string, linux_url:string, page_url:string, press_url:string}|null
 */
function slowsunday_game(mixed $id): ?array
{
    if (!is_string($id) || !isset(SLOWSUNDAY_GAMES[$id])) {
        return null;
    }
    $game = SLOWSUNDAY_GAMES[$id];
    $download = slowsunday_site_url() . '/download/' . $id . '/';
    $slug = strtolower(str_replace(' ', '-', $game['name']));

    return [
        'id' => $id,
        'name' => $game['name'],
        'price_cents' => $game['price_cents'],
        'windows_url' => $download . 'windows',
        'mac_url' => $download . 'mac',
        'linux_url' => $download . 'linux',
        'page_url' => slowsunday_site_url() . '/' . $slug . '/',
        'press_url' => slowsunday_site_url() . '/press/#' . $slug,
    ];
}

/**
 * The newest version's file for one computer, as the uploaded updates/<game>.json names it, or null while there is none.
 */
function slowsunday_download_url(string $id, mixed $os, string $updatesDir): ?string
{
    $key = ['windows' => 'windows', 'mac' => 'macos', 'linux' => 'linux'][is_string($os) ? $os : ''] ?? null;
    if ($key === null || !slowsunday_downloadable($id)) {
        return null;
    }
    $text = @file_get_contents($updatesDir . '/' . $id . '.json');
    $version = is_string($text) ? json_decode($text, true) : null;
    if (!is_array($version) || ($version['game'] ?? null) !== $id) {
        return null;
    }
    // A new player gets the version's installer where it has one; "files" are what the games' own updater installs from.
    $url = $version['installers'][$key]['url'] ?? $version['files'][$key]['url'] ?? null;
    $folder = slowsunday_site_url() . '/downloads/' . $id . '/';
    // Only a file in the game's own downloads folder is offered, so a mistyped version file cannot send anyone elsewhere.
    if (!is_string($url) || !str_starts_with($url, $folder) || !preg_match('#^[0-9][0-9.]*/[A-Za-z0-9._-]+$#', substr($url, strlen($folder)))) {
        return null;
    }
    return $url;
}

/**
 * Whether the site offers downloads of this id: a game the store sells, or a free download.
 */
function slowsunday_downloadable(mixed $id): bool
{
    return is_string($id) && (isset(SLOWSUNDAY_GAMES[$id]) || in_array($id, SLOWSUNDAY_FREE_DOWNLOADS, true));
}

function slowsunday_price_label(array $game): string
{
    return 'CA$' . number_format($game['price_cents'] / 100, 2);
}

/**
 * The bundle's games, in the bundle's order, each as slowsunday_game() gives it.
 *
 * @return array<string, array>
 */
function slowsunday_bundle_games(): array
{
    $games = [];
    foreach (SLOWSUNDAY_BUNDLE['games'] as $id) {
        $games[$id] = slowsunday_game($id);
    }
    return $games;
}

/**
 * The bundle's games by name, such as "Farmus Maximus, Fishus Maximus, Mosaicus Maximus and Legionus Maximus".
 */
function slowsunday_bundle_game_names(): string
{
    $names = array_column(slowsunday_bundle_games(), 'name');
    $last = array_pop($names);
    return $names === [] ? (string) $last : implode(', ', $names) . ' and ' . $last;
}

/**
 * An amount paid for the bundle split across its games in proportion to their prices, with the rounding remainder on the last, so the shares add up to the amount.
 *
 * @return array<string, int> each game's share in the same unit as the amount
 */
function slowsunday_bundle_split(int $amount): array
{
    $prices = [];
    foreach (SLOWSUNDAY_BUNDLE['games'] as $id) {
        $prices[$id] = SLOWSUNDAY_GAMES[$id]['price_cents'];
    }
    $list = array_sum($prices);
    $shares = [];
    $given = 0;
    $last = array_key_last($prices);
    foreach ($prices as $id => $price) {
        $shares[$id] = $id === $last ? $amount - $given : intdiv($amount * $price, $list);
        $given += $shares[$id];
    }
    return $shares;
}

function slowsunday_site_url(): string
{
    $url = (string) ($_ENV['SLOWSUNDAY_SITE_URL'] ?? '');
    return rtrim($url !== '' ? $url : 'https://slowsundaygames.com', '/');
}

/**
 * An amount in Stripe's smallest unit, written for a person, such as "4.99 CAD" or "560 JPY".
 */
function slowsunday_format_amount(int $minor, string $currency): string
{
    $currency = strtoupper($currency);
    $decimals = in_array($currency, SLOWSUNDAY_ZERO_DECIMAL, true) ? 0 : (in_array($currency, SLOWSUNDAY_THREE_DECIMAL, true) ? 3 : 2);
    return number_format($minor / (10 ** $decimals), $decimals) . ' ' . $currency;
}
