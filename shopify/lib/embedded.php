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
        'name' => 'Premium with payroll',
        'usd' => 22,
        'cad' => 30,
        'points' => ['Everything in Premium', 'Payroll for Canada, the US, India, Ireland, Singapore and South Africa', 'Pay stubs, remittances, year-end slips'],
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
 * The status, body and extra headers for an endpoint's work: its result, REAUTH for a lost Shopify token, or TRY_AGAIN when Shopify fails.
 *
 * @return array{status: int, body: array, headers: list<string>}
 */
function shopify_embedded_result(callable $work): array
{
    try {
        return ['status' => 200, 'body' => $work(), 'headers' => []];
    } catch (ShopifyReauthNeeded $e) {
        error_log('shopify embedded: ' . $e->getMessage());
        // App Bridge fetches a fresh session token and repeats the request when it sees this header.
        return ['status' => 401, 'body' => ['error' => 'REAUTH'], 'headers' => ['X-Shopify-Retry-Invalid-Session-Request: 1']];
    } catch (ShopifyTokenUnavailable | ShopifyApiError $e) {
        error_log('shopify embedded: ' . $e->getMessage());
        return ['status' => 503, 'body' => ['error' => 'TRY_AGAIN'], 'headers' => []];
    }
}

/**
 * Run an endpoint's work and answer with shopify_embedded_result().
 */
function shopify_embedded_answer(callable $work): never
{
    $answer = shopify_embedded_result($work);
    foreach ($answer['headers'] as $header) {
        header($header);
    }
    shopify_embedded_json($answer['body'], $answer['status']);
}

/**
 * Run one Shopify step of opening the app, logging a failure so the pages, which need no Shopify call, still open; a lost token still asks for a new session.
 */
function shopify_session_step(string $name, int $shopId, callable $work): void
{
    try {
        $work();
    } catch (ShopifyReauthNeeded $e) {
        throw $e;
    } catch (Throwable $e) {
        error_log('shopify session: ' . $name . ' for shop ' . $shopId . ' failed: ' . $e->getMessage());
    }
}

/**
 * Open the app for a shop: get its token, fill in what Shopify has not told us yet, start the reads still owed, and describe the shop.
 *
 * @param array{shop: array, id_token: string, created?: bool} $session from shopify_require_session()
 */
function shopify_session_open(PDO $pdo, array $session, DateTimeImmutable $now): array
{
    $shopId = (int) $session['shop']['id'];
    $created = !empty($session['created']);

    // The first token exchange also reads the shop's name, currency and time zone, which everything below uses.
    shopify_session_step('token', $shopId, static fn () => shopify_access_token($pdo, $shopId, $session['id_token']));
    $shop = shopify_shop($pdo, $shopId);
    if (((string) ($shop['shop_gid'] ?? '') === '' || ($shop['partner_development'] ?? null) === null) && $shop['access_token_enc'] !== null) {
        shopify_session_step('shop facts', $shopId, static fn () => shopify_read_shop_facts($pdo, $shopId));
    }
    shopify_session_step('plan', $shopId, static fn () => shopify_plan_refresh($pdo, $shopId));
    $shop = shopify_shop($pdo, $shopId);

    if ($created) {
        shopify_session_step('first backfill', $shopId, static fn () => shopify_backfill_start($pdo, $shopId, shopify_shop_today($shop, $now)->format('Y-01-01'), $now));
        shopify_session_step('first payouts', $shopId, static fn () => shopify_payouts_refresh($pdo, $shopId, microtime(true) + SHOPIFY_SESSION_PAYOUT_SECONDS));
    } else {
        shopify_session_step('backfill catch-up', $shopId, static fn () => shopify_backfill_catch_up($pdo, $shop, $now));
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
        'readable_from' => shopify_readable_from($shop, $now),
        'today' => $today->format('Y-m-d'),
        'year_start' => $today->format('Y-01-01'),
        'zero_decimal' => PROVIDER_ZERO_DECIMAL_CURRENCIES,
    ];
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
        'backfill_running' => in_array($shop['bulk_status'] ?? null, SHOPIFY_BACKFILL_ACTIVE, true),
        'backfill_capped' => shopify_backfill_capped($shop, $now),
        'reads_all_orders' => shopify_reads_all_orders($shop),
        'readable_from' => shopify_readable_from($shop, $now),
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
 * The Plan page: the current plan with its dates as days in the shop's zone, the three plans in the shop's currency, and Shopify's own plan page.
 */
function shopify_embedded_plan(PDO $pdo, array $shop, ?DateTimeImmutable $now = null): array
{
    $now ??= new DateTimeImmutable('now');
    $plan = shopify_plan_refresh($pdo, (int) $shop['id']);
    $zone = shopify_shop_zone($shop);
    $day = static fn (?string $iso): ?string => $iso === null ? null : (new DateTimeImmutable($iso))->setTimezone($zone)->format('Y-m-d');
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
            'ends_on' => $day($plan['ends_at']),
            'trial_ends_on' => $day($plan['trial_ends_at']),
            'in_trial' => $plan['trial_ends_at'] !== null && new DateTimeImmutable($plan['trial_ends_at']) > $now,
            'cancel_at_end' => $plan['cancel_at_end'],
        ],
        'plans' => $plans,
        'plans_url' => shopify_plans_url($shop),
    ];
}
