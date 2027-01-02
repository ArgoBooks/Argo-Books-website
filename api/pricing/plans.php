<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// Load environment variables so price overrides (PREMIUM_MONTHLY_PRICE, etc.) are applied.
require_once __DIR__ . '/../../vendor/autoload.php';
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/../../');
$dotenv->safeLoad();

require_once __DIR__ . '/../../config/pricing.php';
require_once __DIR__ . '/../../country_lookup.php';

$pricing = get_pricing_config();
$plans = get_plan_features();
$monthlyPrice = $pricing['premium_monthly_price'];
$yearlyPrice = $pricing['premium_yearly_price'];
$yearlySavings = ($monthlyPrice * 12) - $yearlyPrice;
$payMonthly = $pricing['premium_payroll_monthly_price'];
$payYearly = $pricing['premium_payroll_yearly_price'];
$payYearlySavings = ($payMonthly * 12) - $payYearly;
$maxSavings = premium_max_yearly_savings();
$currency = $pricing['currency'];
$local = premium_display_prices(country_from_query() ?? ipinfo_country((string) ($_SERVER['REMOTE_ADDR'] ?? '')));
// App versions up to 2.0.28 write "GST included" whenever tax_included is true, so it is true only where that is the note, and tax_note gives every country's.
$local['tax_included'] = $local['tax_note'] === 'GST included';

echo json_encode([
    'plans' => $plans,
    // The same figures appear inside the plan feature strings, but the desktop needs them as numbers to write its own sentences.
    'limits' => [
        'free_invoice_monthly_limit'      => (int) $pricing['free_invoice_monthly_limit'],
        'free_receipt_scan_monthly_limit' => (int) $pricing['free_receipt_scan_monthly_limit'],
    ],
    'pricing' => [
        'currency' => $currency,
        'premium_monthly_price' => $monthlyPrice,
        'premium_yearly_price' => $yearlyPrice,
        'premium_yearly_savings' => $yearlySavings,
        'premium_price_display' => '$' . number_format($monthlyPrice, 0) . ' ' . $currency,
        'premium_yearly_price_display' => '$' . number_format($yearlyPrice, 0) . ' ' . $currency,
        'premium_yearly_savings_display' => '$' . number_format($yearlySavings, 0),
        'premium_payroll_monthly_price' => $payMonthly,
        'premium_payroll_yearly_price' => $payYearly,
        'premium_payroll_yearly_savings' => $payYearlySavings,
        'premium_payroll_yearly_price_display' => '$' . number_format($payYearly, 0) . ' ' . $currency,
        'yearly_savings_up_to_display' => '$' . number_format($maxSavings, 0),
        // Every field above stays in CAD for app versions up to 2.0.27; newer ones show these prices for where the app is, which is also where Stripe's checkout will think the buyer is.
        'local' => $local,
    ],
]);
