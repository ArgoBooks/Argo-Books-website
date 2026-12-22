<?php
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/tokens.php';
require_once __DIR__ . '/billing.php';
require_once __DIR__ . '/backfill.php';
require_once __DIR__ . '/payouts.php';
require_once __DIR__ . '/pairing.php';
require_once __DIR__ . '/overview.php';

// The first payout read can page back to January, so the session stops starting new reads after this and leaves the rest to the cron.
const SHOPIFY_SESSION_PAYOUT_SECONDS = 5;
const SHOPIFY_EMBEDDED_BODY_BYTES = 16384;
const SHOPIFY_EARLIEST_IMPORT = '2006-01-01';
const SHOPIFY_PLAN_CARDS = [
    'free' => [
        'name' => 'Free',
        'usd' => 0,
        'cad' => 0,
        'points' => ['Up to 50 orders a month', 'Sales, refunds, fees and payouts', 'Argo Books free plan'],
    ],
    'premium' => [
        'name' => 'Premium',
        'usd' => 11,
        'cad' => 15,
        'points' => ['Unlimited orders', 'Sales tax returns by agency', 'Everything in Argo Books Premium'],
    ],
    'premium-payroll' => [
        'name' => 'Premium + Payroll',
        'usd' => 22,
        'cad' => 30,
        'points' => ['Everything in Premium', 'Payroll for Canada and the US', 'Pay stubs, remittances, year-end slips'],
    ],
];

/**
 * The database handle for an embedded endpoint, or the request ends with a 500.
 */
function shopify_embedded_pdo(): PDO
{
    $pdo = $GLOBALS['pdo'] ?? null;
    if (!$pdo instanceof PDO) {
        error_log('shopify embedded: no database connection');
        shopify_session_reject(500, 'DB_UNAVAILABLE');
    }
    return $pdo;
}

/**
 * End the request unless it uses one of the allowed methods.
 */
function shopify_embedded_method(array $allowed): string
{
    $method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if (!in_array($method, $allowed, true)) {
        header('Allow: ' . implode(', ', $allowed));
        shopify_session_reject(405, 'METHOD_NOT_ALLOWED');
    }
    return $method;
}

/**
 * Answer the embedded app with JSON and end the request.
 */
function shopify_embedded_json(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * The request's JSON object, or the request ends with 400.
 */
function shopify_embedded_body(): array
{
    $raw = file_get_contents('php://input', false, null, 0, SHOPIFY_EMBEDDED_BODY_BYTES + 1);
    if ($raw === false || strlen($raw) > SHOPIFY_EMBEDDED_BODY_BYTES) {
        shopify_embedded_json(['error' => 'PAYLOAD_TOO_LARGE'], 413);
    }
    if (trim($raw) === '') {
        return [];
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        shopify_embedded_json(['error' => 'INVALID_JSON'], 400);
    }
    return $data;
}

/**
 * Run an endpoint's work and answer with its result, turning a lost Shopify token into the REAUTH answer app.js retries.
 */
function shopify_embedded_answer(callable $work): never
{
    try {
        $result = $work();
    } catch (ShopifyReauthNeeded $e) {
        error_log('shopify embedded: ' . $e->getMessage());
        // App Bridge fetches a fresh session token and repeats the request when it sees this header.
        header('X-Shopify-Retry-Invalid-Session-Request: 1');
        shopify_embedded_json(['error' => 'REAUTH'], 401);
    } catch (ShopifyTokenUnavailable $e) {
        error_log('shopify embedded: ' . $e->getMessage());
        shopify_embedded_json(['error' => 'TRY_AGAIN'], 503);
    }
    shopify_embedded_json($result);
}

/**
 * Today in the shop's time zone.
 */
function shopify_shop_today(array $shop, DateTimeImmutable $now): DateTimeImmutable
{
    return $now->setTimezone(shopify_overview_timezone($shop))->setTime(0, 0);
}

/**
 * Whether Shopify lets the app read the shop's whole order history, rather than the last 60 days.
 */
function shopify_reads_all_orders(array $shop): bool
{
    return in_array('read_all_orders', array_map('trim', explode(',', (string) ($shop['scopes'] ?? ''))), true);
}

/**
 * Open the app for a shop: get its token, fill in what Shopify has not told us yet, start the first reads, and describe the shop.
 *
 * @param array{shop: array, id_token: string, created?: bool} $session from shopify_require_session()
 */
function shopify_session_open(PDO $pdo, array $session, DateTimeImmutable $now): array
{
    $shopId = (int) $session['shop']['id'];
    $created = !empty($session['created']);

    // The first token exchange also reads the shop's name, currency and time zone, which everything below uses.
    shopify_access_token($pdo, $shopId, $session['id_token']);
    $shop = shopify_shop($pdo, $shopId);
    if ((string) ($shop['shop_gid'] ?? '') === '') {
        shopify_read_shop_facts($pdo, $shopId);
    }
    shopify_plan_refresh($pdo, $shopId);
    $shop = shopify_shop($pdo, $shopId);

    $firstRead = $created || ($shop['bulk_status'] === null && $shop['indexed_from'] === null);
    if ($firstRead) {
        shopify_session_first_reads($pdo, $shop, $now);
    } else {
        shopify_backfill_catch_up($pdo, $shop, $now);
    }

    $shop = shopify_shop($pdo, $shopId);
    $connection = shopify_live_connection($pdo, $shopId);
    $today = shopify_shop_today($shop, $now);

    return [
        'shop' => [
            'name' => (string) ($shop['shop_name'] ?? '') !== '' ? (string) $shop['shop_name'] : (string) $shop['shop_domain'],
            'currency' => shopify_overview_currency($pdo, $shop),
        ],
        'plan' => shopify_plan_stored(shopify_plan_row($pdo, $shopId) ?? [])['handle'],
        'paired' => $connection !== null,
        'company_label' => $connection['company_label'] ?? null,
        'last_sync' => $connection['last_sync'] ?? null,
        'setup_dismissed' => (int) $shop['setup_dismissed'] === 1,
        // Only the visit that installed the app opens on Connect, so later visits by an unpaired store go straight to their numbers.
        'needs_connect' => $created && $connection === null && (int) $shop['setup_dismissed'] === 0,
        'reads_all_orders' => shopify_reads_all_orders($shop),
        'today' => $today->format('Y-m-d'),
        'year_start' => $today->format('Y-01-01'),
        'zero_decimal' => PROVIDER_ZERO_DECIMAL_CURRENCIES,
    ];
}

/**
 * Start the order backfill and the first payout read for a shop opening the app for the first time; a failure is left to the next visit or the cron.
 */
function shopify_session_first_reads(PDO $pdo, array $shop, DateTimeImmutable $now): void
{
    $shopId = (int) $shop['id'];
    $from = shopify_shop_today($shop, $now)->format('Y-01-01');
    if (is_string($shop['import_from'] ?? null) && $shop['import_from'] < $from) {
        $from = $shop['import_from'];
    }

    try {
        shopify_backfill_start($pdo, $shopId, $from);
    } catch (Throwable $e) {
        error_log('shopify session: backfill for shop ' . $shopId . ' did not start: ' . $e->getMessage());
    }

    try {
        shopify_payouts_refresh($pdo, $shopId, microtime(true) + SHOPIFY_SESSION_PAYOUT_SECONDS);
    } catch (Throwable $e) {
        error_log('shopify session: payouts for shop ' . $shopId . ' not read: ' . $e->getMessage());
    }
}

/**
 * The first day the index covers or will once the running backfill finishes, or null when neither is known.
 */
function shopify_index_reaches(array $shop): ?string
{
    $dates = [];
    if (is_string($shop['indexed_from'] ?? null)) {
        $dates[] = $shop['indexed_from'];
    }
    if (($shop['bulk_status'] ?? null) === 'running' && is_string($shop['bulk_from'] ?? null)) {
        $dates[] = $shop['bulk_from'];
    }
    return $dates === [] ? null : min($dates);
}

/**
 * Start a backfill when the merchant's start date is earlier than the index reaches; returns started, running, covered, or waiting while a later backfill runs.
 */
function shopify_backfill_catch_up(PDO $pdo, array $shop, DateTimeImmutable $now): string
{
    $importFrom = is_string($shop['import_from'] ?? null) ? $shop['import_from'] : null;
    $reaches = shopify_index_reaches($shop);
    $running = ($shop['bulk_status'] ?? null) === 'running';

    if ($importFrom === null || ($reaches !== null && $importFrom >= $reaches)) {
        return $running ? 'running' : 'covered';
    }
    if ($running) {
        return 'waiting';
    }

    // Until the first backfill finishes, the index has nothing, so the new one also covers the default start of the year.
    $from = $importFrom;
    if ($shop['indexed_from'] === null) {
        $from = min($from, shopify_shop_today($shop, $now)->format('Y-01-01'));
    }
    try {
        shopify_backfill_start($pdo, (int) $shop['id'], $from);
    } catch (Throwable $e) {
        error_log('shopify session: backfill from ' . $from . ' for shop ' . $shop['id'] . ' did not start: ' . $e->getMessage());
        return 'waiting';
    }
    $after = shopify_shop($pdo, (int) $shop['id']);
    return ($after['bulk_status'] ?? null) === 'running' && ($after['bulk_from'] ?? null) === $from ? 'started' : 'waiting';
}

/**
 * Save the first day the merchant wants in the books and start reading older orders when the index does not reach it.
 *
 * @return array{import_from: string, backfill: string}
 * @throws InvalidArgumentException with the message shown beside the date field
 */
function shopify_import_from_set(PDO $pdo, array $shop, string $from, DateTimeImmutable $now): array
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $from);
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $from) !== 1 || $date === false || $date->format('Y-m-d') !== $from) {
        throw new InvalidArgumentException('Choose a date.');
    }
    if ($from > shopify_shop_today($shop, $now)->format('Y-m-d')) {
        throw new InvalidArgumentException('Choose today or an earlier date.');
    }
    if ($from < SHOPIFY_EARLIEST_IMPORT) {
        throw new InvalidArgumentException('Choose a date in 2006 or later.');
    }

    $shopId = (int) $shop['id'];
    $pdo->prepare('UPDATE shopify_shops SET import_from = ? WHERE id = ? AND environment = ?')
        ->execute([$from, $shopId, current_environment()]);
    $shop = shopify_shop($pdo, $shopId);

    return ['import_from' => $from, 'backfill' => shopify_backfill_catch_up($pdo, $shop, $now)];
}

/**
 * What the Settings page shows: the connection, the dates the books and the index start from, and whether older orders are being read.
 */
function shopify_embedded_settings(PDO $pdo, array $shop, DateTimeImmutable $now): array
{
    $connection = shopify_live_connection($pdo, (int) $shop['id']);
    return [
        'paired' => $connection !== null,
        'company_label' => $connection['company_label'] ?? null,
        'last_sync' => $connection['last_sync'] ?? null,
        'import_from' => $shop['import_from'] ?? null,
        'indexed_from' => $shop['indexed_from'] ?? null,
        'backfill_running' => ($shop['bulk_status'] ?? null) === 'running',
        'reads_all_orders' => shopify_reads_all_orders($shop),
        'today' => shopify_shop_today($shop, $now)->format('Y-m-d'),
    ];
}

/**
 * Carry out a Settings action: disconnect the paired desktop, or hide the Overview's setup card.
 *
 * @throws InvalidArgumentException for an unknown action
 */
function shopify_embedded_settings_action(PDO $pdo, array $shop, string $action): array
{
    $shopId = (int) $shop['id'];
    if ($action === 'disconnect') {
        return ['success' => true, 'ended' => shopify_connection_end($pdo, $shopId, 'disconnected')];
    }
    if ($action === 'dismiss_setup') {
        $pdo->prepare('UPDATE shopify_shops SET setup_dismissed = 1 WHERE id = ? AND environment = ?')
            ->execute([$shopId, current_environment()]);
        return ['success' => true];
    }
    throw new InvalidArgumentException('Unknown settings action.');
}

/**
 * The Plan page: the current plan, read again when over five minutes old, the three plans in the shop's currency, and Shopify's own plan page.
 */
function shopify_embedded_plan(PDO $pdo, array $shop): array
{
    $plan = shopify_plan_refresh($pdo, (int) $shop['id']);
    // Shopify charges in US dollars; a Canadian store sees the Canadian price with the US amount beside it.
    $cad = strtoupper((string) ($shop['currency'] ?? '')) === 'CAD';

    $plans = [];
    foreach (SHOPIFY_PLAN_CARDS as $handle => $card) {
        $plans[] = [
            'handle' => $handle,
            'name' => $card['name'],
            'price' => $cad ? 'CA$' . $card['cad'] : 'US$' . $card['usd'],
            'billed' => $cad && $card['usd'] > 0 ? 'Billed by Shopify as US$' . $card['usd'] . ' a month' : null,
            'monthly' => $card['usd'] > 0,
            'points' => $card['points'],
        ];
    }

    return [
        'current' => [
            'handle' => $plan['handle'],
            'name' => SHOPIFY_PLAN_CARDS[$plan['handle']]['name'] ?? 'Free',
            'ends_at' => $plan['ends_at'],
            'trial_ends_at' => $plan['trial_ends_at'],
            'cancel_at_end' => $plan['cancel_at_end'],
        ],
        'plans' => $plans,
        'plans_url' => shopify_plans_url($shop),
    ];
}
