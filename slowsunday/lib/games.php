<?php

const SLOWSUNDAY_ZERO_DECIMAL = ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];
const SLOWSUNDAY_THREE_DECIMAL = ['BHD', 'JOD', 'KWD', 'OMR', 'TND'];

/**
 * Every game the store sells. The price is in CAD cents and is the only price the server charges.
 */
const SLOWSUNDAY_GAMES = [
    'farmus' => ['name' => 'Farmus Maximus', 'price_cents' => 499, 'repo' => 'Evan260/farmus-maximus'],
    'fishus' => ['name' => 'Fishus Maximus', 'price_cents' => 999, 'repo' => 'Evan260/Fishus-Maximus'],
    'mosaicus' => ['name' => 'Mosaicus Maximus', 'price_cents' => 499, 'repo' => 'Evan260/Mosaicus-Maximus'],
    'legionus' => ['name' => 'Legionus Maximus', 'price_cents' => 1299, 'repo' => 'Evan260/Legionus-Maximus'],
];

/**
 * The game with its download and page addresses, or null for an id the store does not sell.
 *
 * @return array{id:string, name:string, price_cents:int, repo:string, windows_url:string, mac_url:string, linux_url:string, page_url:string}|null
 */
function slowsunday_game(mixed $id): ?array
{
    if (!is_string($id) || !isset(SLOWSUNDAY_GAMES[$id])) {
        return null;
    }
    $game = SLOWSUNDAY_GAMES[$id];
    $dashed = str_replace(' ', '-', $game['name']);
    $release = 'https://github.com/' . $game['repo'] . '/releases/latest/download/' . $dashed;

    return [
        'id' => $id,
        'name' => $game['name'],
        'price_cents' => $game['price_cents'],
        'repo' => $game['repo'],
        'windows_url' => $release . '-Windows.zip',
        'mac_url' => $release . '-Mac.zip',
        'linux_url' => $release . '-Linux.zip',
        'page_url' => slowsunday_site_url() . '/' . strtolower($dashed) . '/',
    ];
}

function slowsunday_price_label(array $game): string
{
    return 'CA$' . number_format($game['price_cents'] / 100, 2);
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
