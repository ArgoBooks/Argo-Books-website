<?php

/**
 * Price of the one item per currency, in hundredths of the whole unit as the Steam microtransaction API expects.
 * Zero-decimal currencies are therefore multiplied by 100 and respect Steam's charge increments
 * (100 for JPY, IDR, INR, KZT, TWD, UAH, UYU, CLP and COP, 1000 for KRW, 500 for CRC, 50000 for VND).
 */
const PIXELTWIN_PRICES = [
    'CAD' => 299, 'USD' => 199, 'EUR' => 189, 'GBP' => 169, 'AUD' => 299, 'NZD' => 329,
    'JPY' => 30000, 'KRW' => 260000, 'CNY' => 1300, 'BRL' => 699, 'MXN' => 3499, 'PLN' => 799,
    'CHF' => 180, 'NOK' => 1999, 'INR' => 14900, 'IDR' => 2500000, 'PHP' => 8900, 'SGD' => 269,
    'HKD' => 1500, 'TWD' => 6000, 'THB' => 5900, 'MYR' => 799, 'VND' => 4500000, 'ZAR' => 3299,
    'UAH' => 7900, 'KZT' => 88000, 'SAR' => 750, 'AED' => 750, 'ILS' => 690, 'CLP' => 190000,
    'PEN' => 699, 'COP' => 790000, 'CRC' => 100000, 'UYU' => 8500, 'KWD' => 60, 'QAR' => 725,
];

function pixeltwin_price(string $currency): ?int
{
    return PIXELTWIN_PRICES[strtoupper($currency)] ?? null;
}
