<?php
// Premium's own price in each country's currency. Countries that share a currency, amounts and tax treatment share one set of Stripe prices.

/** Countries whose businesses Premium with payroll runs payroll for: the only ones whose pricing cards show it and that get a payroll price of their own, while a buyer anywhere Premium is sold can still buy it at the CAD price. */
const PREMIUM_PAYROLL_COUNTRIES = ['CA', 'IE', 'IN', 'SG', 'US', 'ZA'];

/** Countries Stripe Managed Payments refuses to sell to, where Premium can't be bought. */
const PREMIUM_UNSOLD_COUNTRIES = ['AC', 'CN', 'CU', 'IR', 'KP', 'RU', 'SY', 'TA', 'XK'];

/** country => Premium's price there in whole units of a currency Stripe can charge: payroll_* only for PREMIUM_PAYROLL_COUNTRIES, tax_included from pricesIncludeTax in the app's Countries/<CODE>/rules.json, tax the name in the note beside the price, and cad_at_set the monthly price in CAD on set_on; Canada's amounts are the CAD prices in config/pricing.php. */
function premium_local_price_table(): array
{
    static $table = null;
    if ($table !== null) {
        return $table;
    }
    $table = array_map(fn(array $row) => $row + ['set_on' => '2026-12-29'], [
        'AE' => ['currency' => 'AED', 'monthly' => 29, 'yearly' => 290, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 11.34],
        'AR' => ['currency' => 'USD', 'monthly' => 6, 'yearly' => 60, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 8.62],
        'AT' => ['currency' => 'EUR', 'monthly' => 9, 'yearly' => 90, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 13.79],
        'AU' => ['currency' => 'AUD', 'monthly' => 19, 'yearly' => 190, 'tax_included' => true, 'tax' => 'GST', 'cad_at_set' => 17.77],
        'BD' => ['currency' => 'BDT', 'monthly' => 499, 'yearly' => 4999, 'tax_included' => false, 'tax' => 'VAT', 'cad_at_set' => 5.71],
        'BE' => ['currency' => 'EUR', 'monthly' => 7, 'yearly' => 70, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 10.73],
        'BG' => ['currency' => 'EUR', 'monthly' => 5, 'yearly' => 50, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 7.66],
        'BR' => ['currency' => 'BRL', 'monthly' => 29, 'yearly' => 290, 'tax_included' => true, 'tax' => 'Tax', 'cad_at_set' => 7.34],
        'BW' => ['currency' => 'BWP', 'monthly' => 79, 'yearly' => 790, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 7.86],
        'CA' => ['currency' => 'CAD', 'tax_included' => false, 'tax' => 'Sales tax'],
        'CH' => ['currency' => 'CHF', 'monthly' => 12, 'yearly' => 120, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 19.91],
        'CL' => ['currency' => 'CLP', 'monthly' => 5990, 'yearly' => 59900, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 8.46],
        'CO' => ['currency' => 'COP', 'monthly' => 19900, 'yearly' => 199000, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 8.36],
        'CY' => ['currency' => 'EUR', 'monthly' => 9, 'yearly' => 90, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 13.79],
        'CZ' => ['currency' => 'CZK', 'monthly' => 149, 'yearly' => 1490, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 9.30],
        'DE' => ['currency' => 'EUR', 'monthly' => 9, 'yearly' => 90, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 13.79],
        'DK' => ['currency' => 'DKK', 'monthly' => 79, 'yearly' => 790, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 16.19],
        'EE' => ['currency' => 'EUR', 'monthly' => 7, 'yearly' => 70, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 10.73],
        'ES' => ['currency' => 'EUR', 'monthly' => 9, 'yearly' => 90, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 13.79],
        'FI' => ['currency' => 'EUR', 'monthly' => 9, 'yearly' => 90, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 13.79],
        'FR' => ['currency' => 'EUR', 'monthly' => 7, 'yearly' => 70, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 10.73],
        'GB' => ['currency' => 'GBP', 'monthly' => 8, 'yearly' => 80, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 14.68],
        'GH' => ['currency' => 'USD', 'monthly' => 5, 'yearly' => 50, 'tax_included' => true, 'tax' => 'Tax', 'cad_at_set' => 7.18],
        'GR' => ['currency' => 'EUR', 'monthly' => 7, 'yearly' => 70, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 10.73],
        'HR' => ['currency' => 'EUR', 'monthly' => 5, 'yearly' => 50, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 7.66],
        'HU' => ['currency' => 'HUF', 'monthly' => 1490, 'yearly' => 14900, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 6.24],
        'ID' => ['currency' => 'IDR', 'monthly' => 79000, 'yearly' => 790000, 'tax_included' => false, 'tax' => 'VAT', 'cad_at_set' => 6.14],
        'IE' => ['currency' => 'EUR', 'monthly' => 10, 'yearly' => 100, 'payroll_monthly' => 20, 'payroll_yearly' => 200, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 15.32],
        'IL' => ['currency' => 'ILS', 'monthly' => 39, 'yearly' => 390, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 16.87],
        'IN' => ['currency' => 'INR', 'monthly' => 399, 'yearly' => 3999, 'payroll_monthly' => 799, 'payroll_yearly' => 7999, 'tax_included' => true, 'tax' => 'GST', 'cad_at_set' => 6.12],
        'IS' => ['currency' => 'ISK', 'monthly' => 1990, 'yearly' => 19900, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 22.49],
        'IT' => ['currency' => 'EUR', 'monthly' => 8, 'yearly' => 80, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 12.26],
        'JM' => ['currency' => 'JMD', 'monthly' => 1200, 'yearly' => 12000, 'tax_included' => true, 'tax' => 'Tax', 'cad_at_set' => 10.87],
        'JP' => ['currency' => 'JPY', 'monthly' => 980, 'yearly' => 9800, 'tax_included' => true, 'tax' => 'Consumption tax', 'cad_at_set' => 8.65],
        'KE' => ['currency' => 'KES', 'monthly' => 499, 'yearly' => 4999, 'tax_included' => false, 'tax' => 'VAT', 'cad_at_set' => 5.52],
        'KR' => ['currency' => 'KRW', 'monthly' => 9900, 'yearly' => 99000, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 10.68],
        'LK' => ['currency' => 'LKR', 'monthly' => 1490, 'yearly' => 14900, 'tax_included' => false, 'tax' => 'VAT', 'cad_at_set' => 6.41],
        'LT' => ['currency' => 'EUR', 'monthly' => 5, 'yearly' => 50, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 7.66],
        'LU' => ['currency' => 'EUR', 'monthly' => 10, 'yearly' => 100, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 15.32],
        'LV' => ['currency' => 'EUR', 'monthly' => 6, 'yearly' => 60, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 9.19],
        'MT' => ['currency' => 'EUR', 'monthly' => 9, 'yearly' => 90, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 13.79],
        'MX' => ['currency' => 'MXN', 'monthly' => 99, 'yearly' => 990, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 7.16],
        'MY' => ['currency' => 'MYR', 'monthly' => 19, 'yearly' => 190, 'tax_included' => false, 'tax' => 'Tax', 'cad_at_set' => 6.55],
        'NG' => ['currency' => 'NGN', 'monthly' => 4900, 'yearly' => 49000, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 5.05],
        'NL' => ['currency' => 'EUR', 'monthly' => 8, 'yearly' => 80, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 12.26],
        'NO' => ['currency' => 'NOK', 'monthly' => 99, 'yearly' => 990, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 14.31],
        'NZ' => ['currency' => 'NZD', 'monthly' => 19, 'yearly' => 190, 'tax_included' => true, 'tax' => 'GST', 'cad_at_set' => 14.67],
        'PE' => ['currency' => 'PEN', 'monthly' => 25, 'yearly' => 250, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 10.29],
        'PH' => ['currency' => 'PHP', 'monthly' => 299, 'yearly' => 2990, 'tax_included' => false, 'tax' => 'VAT', 'cad_at_set' => 6.68],
        'PK' => ['currency' => 'PKR', 'monthly' => 999, 'yearly' => 9999, 'tax_included' => false, 'tax' => 'Sales tax', 'cad_at_set' => 5.19],
        'PL' => ['currency' => 'PLN', 'monthly' => 19, 'yearly' => 190, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 6.56],
        'PR' => ['currency' => 'USD', 'monthly' => 9, 'yearly' => 90, 'tax_included' => false, 'tax' => 'Sales tax', 'cad_at_set' => 12.93],
        'PT' => ['currency' => 'EUR', 'monthly' => 7, 'yearly' => 70, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 10.73],
        'RO' => ['currency' => 'RON', 'monthly' => 19, 'yearly' => 190, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 5.44],
        'SA' => ['currency' => 'SAR', 'monthly' => 29, 'yearly' => 290, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 11.11],
        'SE' => ['currency' => 'SEK', 'monthly' => 99, 'yearly' => 990, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 13.51],
        'SG' => ['currency' => 'SGD', 'monthly' => 12, 'yearly' => 120, 'payroll_monthly' => 24, 'payroll_yearly' => 240, 'tax_included' => true, 'tax' => 'GST', 'cad_at_set' => 13.25],
        'SI' => ['currency' => 'EUR', 'monthly' => 6, 'yearly' => 60, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 9.19],
        'SK' => ['currency' => 'EUR', 'monthly' => 4, 'yearly' => 40, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 6.13],
        'TH' => ['currency' => 'THB', 'monthly' => 149, 'yearly' => 1490, 'tax_included' => false, 'tax' => 'VAT', 'cad_at_set' => 6.28],
        'TR' => ['currency' => 'TRY', 'monthly' => 299, 'yearly' => 2990, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 8.31],
        'TT' => ['currency' => 'TTD', 'monthly' => 49, 'yearly' => 490, 'tax_included' => false, 'tax' => 'VAT', 'cad_at_set' => 10.36],
        'TW' => ['currency' => 'TWD', 'monthly' => 199, 'yearly' => 1990, 'tax_included' => true, 'tax' => 'Tax', 'cad_at_set' => 8.64],
        'UA' => ['currency' => 'UAH', 'monthly' => 199, 'yearly' => 1990, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 6.35],
        'US' => ['currency' => 'USD', 'monthly' => 12, 'yearly' => 120, 'payroll_monthly' => 24, 'payroll_yearly' => 240, 'tax_included' => false, 'tax' => 'Sales tax', 'cad_at_set' => 17.24],
        'VN' => ['currency' => 'VND', 'monthly' => 99000, 'yearly' => 990000, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 5.48],
        'ZA' => ['currency' => 'ZAR', 'monthly' => 99, 'yearly' => 990, 'payroll_monthly' => 199, 'payroll_yearly' => 1990, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 7.97],
        'ZW' => ['currency' => 'USD', 'monthly' => 5, 'yearly' => 50, 'tax_included' => true, 'tax' => 'VAT', 'cad_at_set' => 7.18],
    ]);
    return $table;
}

/** Countries where Stripe collects and files the sales tax, VAT or GST on a Managed Payments sale from a Canadian seller; elsewhere it adds none. */
function premium_stripe_tax_countries(): array
{
    return [
        'CM', 'EG', 'GH', 'KE', 'NG', 'UG', 'ZA', 'ZM', 'ZW',
        'AM', 'AU', 'AZ', 'BN', 'GE', 'HK', 'ID', 'IL', 'IN', 'JP', 'KG', 'KR', 'KW', 'KZ', 'LA', 'MO', 'MY', 'NP', 'NZ',
        'PH', 'QA', 'SA', 'SG', 'TH', 'TJ', 'TR', 'TW', 'VN',
        'AL', 'BY', 'CH', 'GB', 'GI', 'IS', 'LI', 'MD', 'NO', 'RS', 'UA',
        'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE', 'IT', 'LV', 'LT', 'LU', 'MT',
        'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE',
        'BB', 'BM', 'KY', 'MX', 'VG',
        'CA', 'US',
    ];
}

/** Countries where Stripe's Adaptive Pricing charges a CAD price in the buyer's own currency; buyers elsewhere pay in CAD. */
function premium_adaptive_pricing_countries(): array
{
    return [
        'AG', 'AW', 'BS', 'BB', 'BZ', 'BM', 'CA', 'KY', 'CR', 'DM', 'DO', 'GD', 'GT', 'HT', 'HN', 'MX', 'JM', 'PA', 'KN', 'LC', 'VC', 'TT', 'US',
        'BR', 'BO', 'CO', 'CL', 'FK', 'GY', 'PY', 'PE', 'UY',
        'AL', 'AD', 'AT', 'BE', 'BA', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GI', 'GR', 'HU', 'IS', 'IE', 'IT', 'LV', 'LT',
        'LU', 'MT', 'MC', 'MD', 'ME', 'NL', 'MK', 'NO', 'PL', 'PT', 'RO', 'SM', 'RS', 'SK', 'SI', 'ES', 'SE', 'CH', 'UA', 'GB', 'VA',
        'AF', 'AM', 'AZ', 'BD', 'BN', 'KH', 'CN', 'GE', 'HK', 'IN', 'ID', 'IL', 'JP', 'KZ', 'KG', 'MO', 'MY', 'MV', 'MN', 'NP', 'PK',
        'PH', 'QA', 'SA', 'SG', 'KR', 'LK', 'TW', 'TJ', 'TH', 'TR', 'AE', 'UZ', 'VN', 'YE',
        'AU', 'PF', 'NC', 'NZ', 'WF',
        'AO', 'DZ', 'BJ', 'BW', 'BF', 'BI', 'CM', 'CV', 'CF', 'TD', 'CI', 'DJ', 'GQ', 'GA', 'GM', 'GN', 'GW', 'KE', 'LR', 'MG', 'ML',
        'MU', 'MA', 'MZ', 'NA', 'NE', 'CG', 'RW', 'SH', 'ST', 'SN', 'ZA', 'TZ', 'TG', 'UG', 'ZM',
    ];
}
