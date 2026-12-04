<?php
/**
 * Converts between the hundredths this site keeps every amount in and the units Stripe and Square
 * charge in, which for these currencies are whole units, with no cents.
 */

const PROVIDER_ZERO_DECIMAL_CURRENCIES = ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];

function provider_is_zero_decimal(string $currency): bool
{
    return in_array(strtoupper($currency), PROVIDER_ZERO_DECIMAL_CURRENCIES, true);
}

/** An amount in hundredths, as this site keeps it, in the units Stripe and Square charge in. */
function provider_amount_from_hundredths(int $hundredths, string $currency): int
{
    return provider_is_zero_decimal($currency) ? (int) round($hundredths / 100) : $hundredths;
}

/** An amount Stripe or Square reports, in hundredths as this site keeps it. */
function provider_amount_to_hundredths(int $amount, string $currency): int
{
    return provider_is_zero_decimal($currency) ? $amount * 100 : $amount;
}

/** An amount Stripe or Square reports, in whole units of the currency. */
function provider_amount_to_major(int $amount, string $currency): float
{
    return provider_is_zero_decimal($currency) ? (float) $amount : $amount / 100;
}
