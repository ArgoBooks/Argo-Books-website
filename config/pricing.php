<?php
require_once __DIR__ . '/../env_helper.php';
require_once __DIR__ . '/../shared/currencies.php';
require_once __DIR__ . '/local_prices.php';
/**
 * Centralized Pricing Configuration
 *
 * All prices are in CAD. Override any price via environment variables.
 * Default values match current production prices so the system works
 * identically without any env vars set.
 *
 * Environment variables:
 *   PREMIUM_MONTHLY_PRICE       - Premium monthly subscription (default: 15.00)
 *   PREMIUM_YEARLY_PRICE        - Premium yearly subscription (default: 150.00)
 *   PREMIUM_PAYROLL_MONTHLY_PRICE - Premium with payroll monthly subscription (default: 30.00)
 *   PREMIUM_PAYROLL_YEARLY_PRICE  - Premium with payroll yearly subscription (default: 300.00)
 *   PROCESSING_FEE_PERCENT      - Processing fee percentage added to portal invoice payments (default: 2.90)
 *   PROCESSING_FEE_FIXED        - Fixed processing fee in CAD added to portal invoice payments (default: 0.30)
 *   RECEIPT_SCAN_MONTHLY_LIMIT       - Monthly receipt scan limit for premium tier (default: 500)
 *   FREE_RECEIPT_SCAN_MONTHLY_LIMIT  - Monthly receipt scan limit for free tier (default: 10)
 *   AI_IMPORT_MONTHLY_LIMIT          - Monthly AI spreadsheet import limit for free tier (default: 10)
 *   PREMIUM_AI_IMPORT_MONTHLY_LIMIT  - Monthly AI spreadsheet import limit for premium tier (default: 500)
 *   BANK_IMPORT_MONTHLY_LIMIT        - Monthly AI bank statement import limit for free tier (default: 5)
 *   PREMIUM_BANK_IMPORT_MONTHLY_LIMIT- Monthly AI bank statement import limit for premium tier (default: 500)
 *   FREE_INVOICE_MONTHLY_LIMIT       - Monthly invoice send limit for free tier (default: 25)
 *   WEB_RECEIPT_SCAN_DAILY_LIMIT       - Free web scanner per-visitor daily limit (default: 10)
 *   WEB_RECEIPT_SCAN_GLOBAL_DAILY_CAP  - Free web scanner total scans/day across all visitors (default: 500)
 *   CATCHUP_PRICE               - One catch-up bookkeeping job at /catch-up-bookkeeping/ (default: 99.00)
 */

/**
 * Get the pricing configuration array.
 * Uses static caching so env vars are only parsed once per request.
 *
 * @return array Pricing configuration with keys:
 *   - premium_monthly_price (float)
 *   - premium_yearly_price (float)
 *   - premium_payroll_monthly_price (float)
 *   - premium_payroll_yearly_price (float)
 *   - processing_fee_percent (float)
 *   - processing_fee_fixed (float)
 *   - currency (string)
 */
function get_pricing_config() {
    static $config = null;

    if ($config !== null) {
        return $config;
    }

    $config = [
        'premium_monthly_price' => _pricing_parse_env('PREMIUM_MONTHLY_PRICE', 15.00),
        'premium_yearly_price'  => _pricing_parse_env('PREMIUM_YEARLY_PRICE', 150.00),
        'premium_payroll_monthly_price' => _pricing_parse_env('PREMIUM_PAYROLL_MONTHLY_PRICE', 30.00),
        'premium_payroll_yearly_price'  => _pricing_parse_env('PREMIUM_PAYROLL_YEARLY_PRICE', 300.00),
        'catchup_price' => _pricing_parse_env('CATCHUP_PRICE', 99.00),
        'processing_fee_percent' => _pricing_parse_env('PROCESSING_FEE_PERCENT', 2.90),
        'processing_fee_fixed'   => _pricing_parse_env('PROCESSING_FEE_FIXED', 0.30),
        'receipt_scan_monthly_limit'      => _pricing_parse_int_env('RECEIPT_SCAN_MONTHLY_LIMIT', 500),
        'free_receipt_scan_monthly_limit' => _pricing_parse_int_env('FREE_RECEIPT_SCAN_MONTHLY_LIMIT', 10),
        'ai_import_monthly_limit'         => _pricing_parse_int_env('AI_IMPORT_MONTHLY_LIMIT', 10),
        'premium_ai_import_monthly_limit' => _pricing_parse_int_env('PREMIUM_AI_IMPORT_MONTHLY_LIMIT', 500),
        'bank_import_monthly_limit'        => _pricing_parse_int_env('BANK_IMPORT_MONTHLY_LIMIT', 5),
        'premium_bank_import_monthly_limit' => _pricing_parse_int_env('PREMIUM_BANK_IMPORT_MONTHLY_LIMIT', 500),
        'free_invoice_monthly_limit'      => _pricing_parse_int_env('FREE_INVOICE_MONTHLY_LIMIT', 25),
        'web_receipt_scan_daily_limit'      => _pricing_parse_int_env('WEB_RECEIPT_SCAN_DAILY_LIMIT', 10),
        'web_receipt_scan_global_daily_cap' => _pricing_parse_int_env('WEB_RECEIPT_SCAN_GLOBAL_DAILY_CAP', 500),
        'currency'              => 'CAD',
    ];

    return $config;
}

/**
 * Parse a price value from an environment variable.
 * Returns the default if the env var is missing, empty, non-numeric, or negative.
 *
 * @param string $key     Environment variable name
 * @param float  $default Default value if env var is invalid
 * @return float Validated price value rounded to 2 decimal places
 */
function _pricing_parse_env($key, $default) {
    if (!isset($_ENV[$key]) || $_ENV[$key] === '' || !is_numeric($_ENV[$key])) {
        return $default;
    }

    $value = round(floatval($_ENV[$key]), 2);

    if ($value < 0) {
        return $default;
    }

    return $value;
}

/**
 * Parse an integer value from an environment variable.
 * Returns the default if the env var is missing, empty, non-numeric, or less than 1.
 *
 * @param string $key     Environment variable name
 * @param int    $default Default value if env var is invalid
 * @return int Validated integer value
 */
function _pricing_parse_int_env($key, $default) {
    if (!isset($_ENV[$key]) || $_ENV[$key] === '' || !is_numeric($_ENV[$key])) {
        return $default;
    }

    $value = intval($_ENV[$key]);

    if ($value < 1) {
        return $default;
    }

    return $value;
}

/** A plan's CAD price for a billing cycle; 'premium_payroll' is Premium with payroll and anything else prices as Premium. */
function premium_plan_price(string $plan, string $cycle): float {
    $cfg = get_pricing_config();
    $prefix = $plan === 'premium_payroll' ? 'premium_payroll' : 'premium';
    return (float) $cfg[$prefix . ($cycle === 'yearly' ? '_yearly_price' : '_monthly_price')];
}

/**
 * The most a customer saves by paying yearly, across both plans (twelve months less the yearly price).
 */
function premium_max_yearly_savings(): float {
    $savings = [];
    foreach (['premium', 'premium_payroll'] as $plan) {
        $savings[] = premium_plan_price($plan, 'monthly') * 12 - premium_plan_price($plan, 'yearly');
    }
    return max($savings);
}

/** The latest day's exchange rates, each against the US dollar and keyed by currency code; empty when there are none. */
function pricing_exchange_rates(): array
{
    global $pdo;
    if (!$pdo instanceof PDO) {
        return [];
    }
    try {
        $row = $pdo->query('SELECT rates FROM exchange_rates WHERE rate_date <= CURDATE() ORDER BY rate_date DESC LIMIT 1')->fetch();
    } catch (Throwable $e) {
        error_log('pricing_exchange_rates: ' . $e->getMessage());
        return [];
    }
    $rates = $row ? json_decode((string) $row['rates'], true) : null;
    return is_array($rates) ? $rates : [];
}

/** How many units of $currency one Canadian dollar buys at mid-market, or null when either rate is missing. */
function pricing_cad_rate(string $currency, array $rates): ?float
{
    $cad = (float) ($rates['CAD'] ?? 0);
    $target = (float) ($rates[strtoupper($currency)] ?? 0);
    return $cad > 0 && $target > 0 ? $target / $cad : null;
}

/** An amount in another currency converted to Canadian dollars at the day's rate, or null when there is no rate for it. */
function pricing_to_cad(float $amount, string $currency, ?array $rates = null): ?float
{
    if (strtoupper($currency) === 'CAD') {
        return $amount;
    }
    $rate = pricing_cad_rate($currency, $rates ?? pricing_exchange_rates());
    return $rate === null ? null : round($amount / $rate, 2);
}

/** A converted price rounded the way a person would quote it: whole units, or three significant figures from 1,000 up. */
function premium_round_local(float $amount): float
{
    if ($amount < 1000) {
        return round($amount);
    }
    $factor = 10 ** ((int) floor(log10($amount)) - 2);
    return round($amount / $factor) * $factor;
}

/** The key of the price group a table row belongs to, which names its Stripe prices: currency, amounts and whether tax is inside them. */
function premium_price_group_key(array $row): string
{
    $amounts = [$row['monthly'], $row['yearly']];
    if (isset($row['payroll_monthly'])) {
        array_push($amounts, $row['payroll_monthly'], $row['payroll_yearly']);
    }
    return strtolower($row['currency']) . '_' . implode('_', $amounts) . '_' . ($row['tax_included'] ? 'incl' : 'excl');
}

/** Every price group keyed by its key: 'cad' is Canada's CAD prices, which every country without a price of its own also buys, and each other group holds the countries that share a currency, amounts and tax treatment. */
function premium_price_groups(): array
{
    static $groups = null;
    return $groups ??= premium_build_price_groups(premium_local_price_table(), PREMIUM_PAYROLL_COUNTRIES);
}

/** The price groups for a price table, where only the countries in $payrollCountries keep a payroll price of their own. */
function premium_build_price_groups(array $table, array $payrollCountries): array
{
    $groups = ['cad' => [
        'key' => 'cad',
        'currency' => 'CAD',
        'monthly' => premium_plan_price('premium', 'monthly'),
        'yearly' => premium_plan_price('premium', 'yearly'),
        'payroll_monthly' => premium_plan_price('premium_payroll', 'monthly'),
        'payroll_yearly' => premium_plan_price('premium_payroll', 'yearly'),
        'tax_included' => false,
        'countries' => [],
        'cad_at_set' => premium_plan_price('premium', 'monthly'),
        'set_on' => null,
    ]];
    foreach ($table as $country => $row) {
        if ($row['currency'] === 'CAD') {
            $groups['cad']['countries'][] = $country;
            continue;
        }
        if (!in_array($country, $payrollCountries, true)) {
            unset($row['payroll_monthly'], $row['payroll_yearly']);
        }
        $key = premium_price_group_key($row);
        $groups[$key] ??= [
            'key' => $key,
            'currency' => $row['currency'],
            'monthly' => (float) $row['monthly'],
            'yearly' => (float) $row['yearly'],
            'payroll_monthly' => isset($row['payroll_monthly']) ? (float) $row['payroll_monthly'] : null,
            'payroll_yearly' => isset($row['payroll_yearly']) ? (float) $row['payroll_yearly'] : null,
            'tax_included' => $row['tax_included'],
            'countries' => [],
            'cad_at_set' => (float) $row['cad_at_set'],
            'set_on' => $row['set_on'],
        ];
        $groups[$key]['countries'][] = $country;
    }
    return $groups;
}

/** Whether Premium can be bought from a country; an unknown country can. */
function premium_sold_in(?string $country): bool
{
    return !in_array(strtoupper((string) $country), PREMIUM_UNSOLD_COUNTRIES, true);
}

/** Whether Premium with payroll is shown to visitors from a country and priced for it; an unknown country gets it, as Canada does. */
function premium_payroll_offered_in(?string $country): bool
{
    $country = strtoupper((string) $country);
    return $country === '' || in_array($country, PREMIUM_PAYROLL_COUNTRIES, true);
}

/** The price group of a country with a price of its own, or null for any other country. */
function premium_country_price_group(?string $country): ?array
{
    $country = strtoupper((string) $country);
    $row = premium_local_price_table()[$country] ?? null;
    if ($row === null || !premium_sold_in($country)) {
        return null;
    }
    return premium_price_groups()[$row['currency'] === 'CAD' ? 'cad' : premium_price_group_key($row)];
}

/** The group that holds Premium with payroll's price in $currency, or null when the plan has no price in it. */
function premium_payroll_price_group(string $currency): ?array
{
    foreach (premium_price_groups() as $group) {
        if ($group['currency'] === strtoupper($currency) && $group['payroll_monthly'] !== null) {
            return $group;
        }
    }
    return null;
}

/** The price group a subscription billed in $currency buys from: the one its Stripe price names when that group still exists, else $country's own group in that currency, else the only group in it; null when it can't be told. */
function premium_subscription_price_group(string $currency, ?string $priceGroup = null, ?string $country = null): ?array
{
    $currency = strtoupper($currency);
    $groups = premium_price_groups();
    if ($priceGroup !== null && isset($groups[$priceGroup]) && $groups[$priceGroup]['currency'] === $currency) {
        return $groups[$priceGroup];
    }
    $own = premium_country_price_group($country);
    if ($own !== null && $own['currency'] === $currency) {
        return $own;
    }
    $inCurrency = array_values(array_filter($groups, fn(array $group) => $group['currency'] === $currency));
    return count($inCurrency) === 1 ? $inCurrency[0] : null;
}

/** The Stripe prices a checkout for $plan from $country uses, as ['group' => price group, 'currency' => what to charge]: the country's own group when it prices the plan, and otherwise Canada's CAD prices with a null currency, which Stripe charges in the buyer's own currency where it can. */
function premium_checkout_price(?string $country, string $plan): array
{
    $group = premium_country_price_group($country);
    if ($group === null || $group['key'] === 'cad' || premium_group_price($group, $plan, 'monthly') === null) {
        return ['group' => premium_price_groups()['cad'], 'currency' => null];
    }
    return ['group' => $group, 'currency' => $group['currency']];
}

/** A group's price for a plan and billing cycle, or null when the group has no price for Premium with payroll. */
function premium_group_price(array $group, string $plan, string $cycle): ?float
{
    return $group[($plan === 'premium_payroll' ? 'payroll_' : '') . ($cycle === 'yearly' ? 'yearly' : 'monthly')];
}

/** The symbol written before an amount of $currency in a price, or after it for the currencies listed in premium_currency_symbol_after(). */
function premium_currency_symbol(string $currency): string
{
    $currency = strtoupper($currency);
    return match ($currency) {
        'THB' => '฿',
        'PKR' => 'Rs ',
        'ZAR' => 'R',
        'BWP' => 'P',
        default => argo_currency_display_symbol($currency),
    };
}

/** Whether a price in $currency is written with the symbol after the number, as in "19 zł" and "99 kr". */
function premium_currency_symbol_after(string $currency): bool
{
    return in_array(strtoupper($currency), ['CZK', 'DKK', 'HUF', 'ISK', 'NOK', 'PLN', 'RON', 'SEK'], true);
}

/** An amount of $currency as a price, e.g. "€9", "₹3,999" or "19 zł", in whole units unless it has cents or $decimals says otherwise. */
function premium_money(float $amount, string $currency, int $decimals = -1): string
{
    $number = $decimals >= 0 ? number_format($amount, $decimals) : _pricing_format_amount($amount);
    $symbol = premium_currency_symbol($currency);
    return premium_currency_symbol_after($currency) ? $number . ' ' . trim($symbol) : $symbol . $number;
}

/** The currency code to write after a price, or '' when its symbol already names the currency, as "CHF" does, or follows the number. */
function premium_currency_code_label(string $currency): string
{
    $currency = strtoupper($currency);
    return premium_currency_symbol_after($currency) || trim(premium_currency_symbol($currency)) === $currency ? '' : $currency;
}

/** A price followed by its currency code where the symbol alone could be another currency's, e.g. "€90 EUR", "CHF 120" or "190 zł". */
function premium_money_with_code(float $amount, string $currency, int $decimals = -1): string
{
    $code = premium_currency_code_label($currency);
    return premium_money($amount, $currency, $decimals) . ($code === '' ? '' : ' ' . $code);
}

/** The note beside a price: whether tax is inside it or added at checkout, or null for an unknown country and where Stripe adds no tax. */
function premium_tax_note(?string $country, bool $taxIncluded): ?string
{
    $country = strtoupper((string) $country);
    if (!in_array($country, premium_stripe_tax_countries(), true)) {
        return null;
    }
    $tax = premium_local_price_table()[$country]['tax'] ?? 'Tax';
    return $tax . ($taxIncluded ? ' included' : ' added at checkout');
}

/** A tax note written inside a sentence, as in "..., sales tax added at checkout", with an acronym such as GST or VAT kept in capitals. */
function premium_tax_note_in_sentence(string $note): string
{
    return preg_match('/^[A-Z]{2,}\b/', $note) ? $note : lcfirst($note);
}

/** How one plan's price shows to a visitor from $country: exact in the currency its checkout charges, or, where that is Canada's CAD price, converted at the day's rate plus the 3% Stripe adds on average when Stripe will charge it in the visitor's own currency. */
function premium_plan_display(?string $country, string $plan, array $rates): array
{
    $country = strtoupper((string) $country);
    $cadMonthly = premium_plan_price($plan, 'monthly');
    $cadYearly = premium_plan_price($plan, 'yearly');
    ['group' => $group, 'currency' => $currency] = premium_checkout_price($country, $plan);
    $rate = null;
    if ($currency !== null) {
        $monthly = premium_group_price($group, $plan, 'monthly');
        $yearly = premium_group_price($group, $plan, 'yearly');
        $taxIncluded = $group['tax_included'];
    } else {
        [$currency, $monthly, $yearly, $taxIncluded] = ['CAD', $cadMonthly, $cadYearly, false];
        $local = argo_country_currency($country);
        if ($local !== null && $local !== 'CAD' && premium_sold_in($country) && in_array($country, premium_adaptive_pricing_countries(), true)) {
            $rate = pricing_cad_rate($local, $rates);
        }
        if ($rate !== null) {
            $currency = $local;
            $monthly = premium_round_local($cadMonthly * $rate * 1.03);
            $yearly = premium_round_local($cadYearly * $rate * 1.03);
        }
    }
    $exact = $rate === null;
    $hasCents = (argo_currencies_all()[$currency]['decimals'] ?? 2) > 0;
    $perMonthDecimals = $exact && $hasCents && $yearly / 12 < 1000 && fmod($yearly, 12) != 0 ? 2 : 0;

    return [
        'plan' => $plan,
        'currency' => $currency,
        'symbol' => premium_currency_symbol($currency),
        'symbol_after' => premium_currency_symbol_after($currency),
        'code_label' => premium_currency_code_label($currency),
        'exact' => $exact,
        'monthly' => $monthly,
        'yearly' => $yearly,
        'yearly_per_month' => $exact ? round($yearly / 12, $perMonthDecimals) : premium_round_local($cadYearly / 12 * $rate * 1.03),
        'per_month_decimals' => $perMonthDecimals,
        'savings' => $exact ? $monthly * 12 - $yearly : premium_round_local(($cadMonthly * 12 - $cadYearly) * $rate * 1.03),
        'tax_included' => $exact && $taxIncluded,
        // A converted price is Canada's CAD price, which has the tax added on top.
        'tax_note' => premium_tax_note($country, $exact && $taxIncluded),
        'cad_monthly' => $cadMonthly,
        'cad_yearly' => $cadYearly,
    ];
}

/** The Premium prices to show a visitor from $country, each plan's in 'plans' and Premium's also at the top level, in the shape the app's upgrade window reads; $rates replaces the latest day's rates from the database. */
function premium_display_prices(?string $country, ?array $rates = null): array
{
    $rates ??= pricing_exchange_rates();
    $premium = premium_plan_display($country, 'premium', $rates);
    $payroll = premium_plan_display($country, 'premium_payroll', $rates);
    $sameCurrency = $payroll['currency'] === $premium['currency'];
    // A single-currency reader such as the app gets 0 for Premium with payroll when its checkout charges another currency, so it never shows a price that can't be paid in that currency.
    $inPremiumCurrency = fn(string $key) => $sameCurrency ? $payroll[$key] : 0.0;
    $savingsPlan = $sameCurrency && $payroll['savings'] > $premium['savings'] ? $payroll : $premium;

    return [
        'country' => $country === null || $country === '' ? null : strtoupper($country),
        'sellable' => premium_sold_in($country),
        'payroll_offered' => premium_payroll_offered_in($country),
        'currency' => $premium['currency'],
        'symbol' => $premium['symbol'],
        'exact' => $premium['exact'],
        'tax_included' => $premium['tax_included'],
        'tax_note' => $premium['exact'] ? $premium['tax_note'] : null,
        'premium_monthly_price' => $premium['monthly'],
        'premium_yearly_price' => $premium['yearly'],
        'premium_payroll_monthly_price' => $inPremiumCurrency('monthly'),
        'premium_payroll_yearly_price' => $inPremiumCurrency('yearly'),
        'payroll_exact' => $sameCurrency && $payroll['exact'],
        'yearly_savings' => $savingsPlan['savings'],
        'yearly_savings_exact' => $savingsPlan['exact'],
        'premium_yearly_per_month' => $premium['yearly_per_month'],
        'premium_payroll_yearly_per_month' => $inPremiumCurrency('yearly_per_month'),
        'plans' => ['premium' => $premium, 'premium_payroll' => $payroll],
        'cad' => [
            'premium_monthly_price' => premium_plan_price('premium', 'monthly'),
            'premium_yearly_price' => premium_plan_price('premium', 'yearly'),
            'premium_payroll_monthly_price' => premium_plan_price('premium_payroll', 'monthly'),
            'premium_payroll_yearly_price' => premium_plan_price('premium_payroll', 'yearly'),
            'yearly_savings' => premium_max_yearly_savings(),
        ],
    ];
}

/** An amount from premium_display_prices() or one of its plans, with its currency's symbol, e.g. "₹3,999" or "19 zł", in whole units unless it has cents. */
function premium_display_amount(array $prices, float $amount, int $decimals = -1): string
{
    return premium_money($amount, $prices['currency'], $decimals);
}

/** A CAD amount written as "CA$15", for the line that names the price Stripe actually charges. */
function premium_cad_amount(float $amount): string
{
    return 'CA$' . _pricing_format_amount($amount);
}

/**
 * Get the plan features configuration from plans.json.
 *
 * Placeholders in the JSON (e.g. {free_invoice_monthly_limit}) are substituted
 * against the env-driven pricing config so the four monthly limits stay in
 * sync with .env without having to edit plans.json by hand.
 *
 * Uses static caching so the file is only read once per request.
 *
 * @return array Plan data with 'free', 'premium' and 'premium_payroll' keys
 */
function get_plan_features() {
    static $plans = null;

    if ($plans !== null) {
        return $plans;
    }

    $cfg = get_pricing_config();
    $json = file_get_contents(__DIR__ . '/plans.json');
    $json = strtr($json, [
        '{free_invoice_monthly_limit}'      => (string) $cfg['free_invoice_monthly_limit'],
        '{free_receipt_scan_monthly_limit}' => (string) $cfg['free_receipt_scan_monthly_limit'],
        '{ai_import_monthly_limit}'         => (string) $cfg['ai_import_monthly_limit'],
        '{premium_ai_import_monthly_limit}' => (string) $cfg['premium_ai_import_monthly_limit'],
        '{bank_import_monthly_limit}'       => (string) $cfg['bank_import_monthly_limit'],
        '{premium_bank_import_monthly_limit}' => (string) $cfg['premium_bank_import_monthly_limit'],
        '{receipt_scan_monthly_limit}'      => (string) $cfg['receipt_scan_monthly_limit'],
    ]);
    $plans = json_decode($json, true);
    // plans.json keeps its editing rules in a "_comment" key because JSON has no comments, so it is dropped before any caller sees it.
    unset($plans['_comment']);
    foreach ($plans as $name => $plan) {
        $plans[$name]['features'] = plan_features_switched_on($plan['features'] ?? []);
    }
    return $plans;
}

/** The features whose .env setting, if they name one, is true, without the setting itself. */
function plan_features_switched_on(array $features): array
{
    $shown = [];
    foreach ($features as $feature) {
        $setting = is_array($feature) ? ($feature['setting'] ?? null) : null;
        if ($setting !== null && !filter_var(env($setting, 'false'), FILTER_VALIDATE_BOOLEAN)) {
            continue;
        }
        if (is_array($feature)) {
            unset($feature['setting']);
        }
        $shown[] = $feature;
    }
    return $shown;
}

/**
 * Render a feature label, appending the detail in a <span> if present.
 *
 * @param array|string $feature Feature array with 'label' and optional 'detail', or plain string
 * @return string HTML-safe feature text
 */
function render_feature_label($feature) {
    if (is_string($feature)) {
        return htmlspecialchars($feature);
    }
    $html = htmlspecialchars($feature['label']);
    if (!empty($feature['detail'])) {
        $html .= ' <span>(' . htmlspecialchars($feature['detail']) . ')</span>';
    }
    return $html;
}

/**
 * Get the competitor pricing data from competitors.json.
 *
 * Single source of truth for prices of other accounting tools quoted on the
 * comparison pages and in articles. Update a price in competitors.json and
 * every page that references it via competitor_price() or {placeholder}
 * substitution will update on the next render.
 *
 * Uses static caching so the file is only read once per request.
 *
 * @return array Competitor data keyed by competitor slug
 */
function get_competitors() {
    static $competitors = null;

    if ($competitors !== null) {
        return $competitors;
    }

    $json = file_get_contents(__DIR__ . '/competitors.json');
    $competitors = json_decode($json, true) ?: [];
    return $competitors;
}

/**
 * Look up a competitor plan price.
 *
 * @param string $competitor Slug from competitors.json (e.g. 'quickbooks')
 * @param string $plan       Plan key within that competitor (e.g. 'easystart')
 * @param string $period     'monthly' (default) or 'yearly'
 * @return int|float|null    Price, or null if the competitor/plan/period isn't defined
 */
function competitor_price($competitor, $plan, $period = 'monthly') {
    $competitors = get_competitors();
    return $competitors[$competitor]['plans'][$plan][$period] ?? null;
}

/**
 * Build the full placeholder map used by pricing_substitute().
 *
 * Keys are the literal strings written into article HTML and other templates
 * (e.g. "{argo_premium_monthly}", "{quickbooks_easystart}"). Values are
 * stringified numbers ready to be dropped into the surrounding "$..." copy.
 *
 * Argo's own prices come from .env via get_pricing_config(); competitor
 * prices come from competitors.json. This is the single function that knows
 * the placeholder naming convention.
 */
function pricing_template_vars() {
    static $vars = null;

    if ($vars !== null) {
        return $vars;
    }

    $cfg = get_pricing_config();
    $monthly       = (float) $cfg['premium_monthly_price'];
    $yearly        = (float) $cfg['premium_yearly_price'];
    $yearlyPerMo   = $monthly > 0 ? $yearly / 12 : 0;
    $payMonthly    = (float) $cfg['premium_payroll_monthly_price'];
    $payYearly     = (float) $cfg['premium_payroll_yearly_price'];

    $vars = [
        '{argo_premium_monthly}'         => _pricing_format_amount($monthly),
        '{argo_premium_yearly}'          => _pricing_format_amount($yearly),
        '{argo_premium_yearly_per_month}' => $monthly > 0 ? _pricing_format_amount($yearlyPerMo, 2) : '0',
        '{argo_premium_payroll_monthly}'         => _pricing_format_amount($payMonthly),
        '{argo_premium_payroll_yearly}'          => _pricing_format_amount($payYearly),
        '{argo_premium_payroll_yearly_per_month}' => $payMonthly > 0 ? _pricing_format_amount($payYearly / 12, 2) : '0',
        // Plan limits, so articles can quote them without hardcoding the numbers.
        '{argo_free_invoice_limit}'       => (string) $cfg['free_invoice_monthly_limit'],
        '{argo_free_receipt_scan_limit}'  => (string) $cfg['free_receipt_scan_monthly_limit'],
        '{argo_receipt_scan_limit}'       => (string) $cfg['receipt_scan_monthly_limit'],
        '{argo_ai_import_limit}'          => (string) $cfg['ai_import_monthly_limit'],
    ];

    foreach (get_competitors() as $slug => $brand) {
        foreach (($brand['plans'] ?? []) as $planKey => $plan) {
            if (isset($plan['monthly'])) {
                $vars['{' . $slug . '_' . $planKey . '}'] = _pricing_format_amount($plan['monthly']);
                $vars['{' . $slug . '_' . $planKey . '_monthly}'] = _pricing_format_amount($plan['monthly']);
            }
            if (isset($plan['yearly'])) {
                $vars['{' . $slug . '_' . $planKey . '_yearly}'] = _pricing_format_amount($plan['yearly']);
            }
        }
    }

    return $vars;
}

/**
 * Replace pricing placeholders in a chunk of HTML/text.
 *
 * Articles, comparison-page copy, and other templates can include
 * {argo_premium_monthly} / {quickbooks_easystart} / etc. and this function
 * substitutes the current values from .env + competitors.json. Strings with
 * no placeholders pass through unchanged.
 */
function pricing_substitute($html) {
    if ($html === null || $html === '') {
        return $html;
    }
    return strtr($html, pricing_template_vars());
}

/**
 * Format a price for inline display: integer if whole, two decimals otherwise.
 */
function _pricing_format_amount($amount, $forceDecimals = null) {
    if ($forceDecimals !== null) {
        return number_format($amount, $forceDecimals, '.', ',');
    }
    if (floor($amount) == $amount) {
        return number_format($amount, 0, '.', ',');
    }
    return number_format($amount, 2, '.', ',');
}

/**
 * Calculate the processing fee for an invoice payment, with currency conversion
 * for the fixed fee portion.
 *
 * The percentage portion (2.90%) is currency-agnostic. The fixed portion ($0.30 CAD)
 * is converted to the invoice's currency using exchange rates from the database.
 *
 * @param float  $amount   The payment amount
 * @param string $currency The invoice currency code (e.g., "USD", "CAD", "EUR")
 * @return float Fee amount rounded to 2 decimal places
 */
function calculate_invoice_processing_fee($amount, $currency = 'CAD') {
    // Indian rules bar adding card and UPI fees to a rupee payment, matching ProcessingFee.AppliesTo() in the desktop app.
    if ($amount <= 0 || strtoupper((string) $currency) === 'INR') {
        return 0.00;
    }

    $config = get_pricing_config();
    $percentFee = $amount * $config['processing_fee_percent'] / 100;
    $fixedFeeCAD = $config['processing_fee_fixed'];

    // If invoice is in CAD, no conversion needed
    $currency = strtoupper($currency);
    if ($currency === 'CAD') {
        return round($percentFee + $fixedFeeCAD, 2);
    }

    // Convert the fixed fee from CAD to the invoice currency using exchange rates
    $fixedFeeConverted = _convert_fixed_fee_to_currency($fixedFeeCAD, $currency);

    return round($percentFee + $fixedFeeConverted, 2);
}

/**
 * Convert a CAD amount to the target currency using exchange rates from the database.
 * Rates in the exchange_rates table are relative to USD.
 *
 * @param float  $amountCAD The amount in CAD
 * @param string $currency  Target currency code
 * @return float Converted amount (falls back to original amount if no rates available)
 */
function _convert_fixed_fee_to_currency($amountCAD, $currency) {
    try {
        global $pdo;
        $stmt = $pdo->prepare(
            'SELECT rates FROM exchange_rates WHERE rate_date <= CURDATE() ORDER BY rate_date DESC LIMIT 1'
        );
        $stmt->execute();
        $row = $stmt->fetch();

        if (!$row || empty($row['rates'])) {
            return $amountCAD; // Fallback: use same numeric value
        }

        $rates = json_decode($row['rates'], true);
        if (!$rates) {
            return $amountCAD;
        }

        $cadRate = $rates['CAD'] ?? null;
        $targetRate = $rates[$currency] ?? null;

        if (!$cadRate || $cadRate <= 0 || !$targetRate || $targetRate <= 0) {
            return $amountCAD;
        }

        // Convert: CAD -> USD -> target currency
        // $amountCAD / cadRate = amount in USD; * targetRate = amount in target currency
        return round($amountCAD / $cadRate * $targetRate, 4);
    } catch (\Throwable $e) {
        error_log('Fee currency conversion failed: ' . $e->getMessage());
        return $amountCAD; // Fallback: use same numeric value
    }
}


/**
 * The payroll providers from competitors.json, in file order.
 *
 * Payroll vendors price differently from the accounting tools: a monthly base
 * fee plus a fee per employee per month. That second axis is the whole argument
 * on /payroll/, so it needs its own accessor rather than being filtered out of
 * get_competitors() at each call site.
 *
 * @return array Slug => competitor entry, for entries marked "category":"payroll"
 */
function get_payroll_competitors() {
    static $payroll = null;

    if ($payroll !== null) {
        return $payroll;
    }

    $payroll = [];
    foreach (get_competitors() as $slug => $brand) {
        if (($brand['category'] ?? '') === 'payroll') {
            $payroll[$slug] = $brand;
        }
    }
    return $payroll;
}

/**
 * What a payroll provider's plan costs per month for a given headcount.
 *
 * base + (per-employee fee x employees). Returns null when the plan is unknown,
 * so a caller can drop a row rather than print a zero that reads as "free".
 *
 * @param string $competitor Slug from competitors.json
 * @param string $plan       Plan key within that competitor
 * @param int    $employees  Headcount
 * @return float|null Monthly cost, or null if the plan isn't defined
 */
function payroll_monthly_cost($competitor, $plan, $employees) {
    $plans = get_competitors()[$competitor]['plans'] ?? [];
    if (!isset($plans[$plan])) {
        return null;
    }
    $p = $plans[$plan];
    return (float) ($p['monthly'] ?? 0) + ((float) ($p['per_employee'] ?? 0) * max(0, (int) $employees));
}

/** The largest headcount a base-plus-per-employee price undercuts a flat price at; null when it still does at $maxEmployees. */
function payroll_cheaper_up_to(float $base, float $perEmployee, float $flatPrice, int $maxEmployees = 500): ?int
{
    $headcount = 0;
    while ($headcount < $maxEmployees && $base + $perEmployee * ($headcount + 1) < $flatPrice) {
        $headcount++;
    }
    return $headcount === $maxEmployees ? null : $headcount;
}
