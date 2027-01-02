<?php
require_once __DIR__ . '/shops.php';
require_once __DIR__ . '/orders.php';
require_once __DIR__ . '/desktop_api.php';
require_once __DIR__ . '/../../country_names.php';

const SHOPIFY_RULES_FOLDER = __DIR__ . '/../../resources/downloads/sales-tax';
const SHOPIFY_RECENT_PAYOUTS = 5;
const SHOPIFY_PAYOUT_LABELS = [
    'scheduled' => 'Not in the bank yet',
    'paid' => 'Sent to your bank',
    'matched' => 'Matched to bank',
];
const SHOPIFY_REGION_NAMES = [
    'CA' => [
        'AB' => 'Alberta', 'BC' => 'British Columbia', 'MB' => 'Manitoba', 'NB' => 'New Brunswick',
        'NL' => 'Newfoundland and Labrador', 'NT' => 'Northwest Territories', 'NS' => 'Nova Scotia', 'NU' => 'Nunavut',
        'ON' => 'Ontario', 'PE' => 'Prince Edward Island', 'QC' => 'Quebec', 'SK' => 'Saskatchewan', 'YT' => 'Yukon',
    ],
    'US' => [
        'AL' => 'Alabama', 'AK' => 'Alaska', 'AZ' => 'Arizona', 'AR' => 'Arkansas', 'CA' => 'California', 'CO' => 'Colorado',
        'CT' => 'Connecticut', 'DE' => 'Delaware', 'DC' => 'District of Columbia', 'FL' => 'Florida', 'GA' => 'Georgia',
        'HI' => 'Hawaii', 'ID' => 'Idaho', 'IL' => 'Illinois', 'IN' => 'Indiana', 'IA' => 'Iowa', 'KS' => 'Kansas',
        'KY' => 'Kentucky', 'LA' => 'Louisiana', 'ME' => 'Maine', 'MD' => 'Maryland', 'MA' => 'Massachusetts',
        'MI' => 'Michigan', 'MN' => 'Minnesota', 'MS' => 'Mississippi', 'MO' => 'Missouri', 'MT' => 'Montana',
        'NE' => 'Nebraska', 'NV' => 'Nevada', 'NH' => 'New Hampshire', 'NJ' => 'New Jersey', 'NM' => 'New Mexico',
        'NY' => 'New York', 'NC' => 'North Carolina', 'ND' => 'North Dakota', 'OH' => 'Ohio', 'OK' => 'Oklahoma',
        'OR' => 'Oregon', 'PA' => 'Pennsylvania', 'PR' => 'Puerto Rico', 'RI' => 'Rhode Island', 'SC' => 'South Carolina',
        'SD' => 'South Dakota', 'TN' => 'Tennessee', 'TX' => 'Texas', 'UT' => 'Utah', 'VT' => 'Vermont', 'VA' => 'Virginia',
        'WA' => 'Washington', 'WV' => 'West Virginia', 'WI' => 'Wisconsin', 'WY' => 'Wyoming',
    ],
];

/**
 * The shop's currency, falling back to its orders' currency and then to US dollars.
 */
function shopify_overview_currency(PDO $pdo, array $shop): string
{
    $currency = (string) ($shop['currency'] ?? '');
    if (preg_match('/^[A-Z]{3}$/D', $currency) === 1) {
        return $currency;
    }
    $stmt = $pdo->prepare('SELECT currency FROM shopify_orders WHERE shop_id = ? AND environment = ? ORDER BY id DESC LIMIT 1');
    $stmt->execute([(int) $shop['id'], current_environment()]);
    $currency = $stmt->fetchColumn();
    return is_string($currency) && $currency !== '' ? $currency : 'USD';
}

/**
 * The shop's live desktop connection with the company it holds and when it last brought something in, or null when unpaired.
 *
 * @return ?array{id: int, company_label: string, last_sync: ?string}
 */
function shopify_live_connection(PDO $pdo, int $shopId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT id, company_label FROM shopify_connections WHERE shop_id = ? AND environment = ? AND ended_at IS NULL ORDER BY id DESC LIMIT 1'
    );
    $stmt->execute([$shopId, current_environment()]);
    $row = $stmt->fetch();
    if ($row === false) {
        return null;
    }
    return [
        'id' => (int) $row['id'],
        'company_label' => (string) $row['company_label'],
        'last_sync' => shopify_last_import_at($pdo, (int) $row['id']),
    ];
}

/**
 * The latest books summary the paired desktop sent, or null when it has sent none.
 */
function shopify_books_summary(PDO $pdo, int $shopId): ?array
{
    $stmt = $pdo->prepare('SELECT summary FROM shopify_books_summaries WHERE shop_id = ? AND environment = ?');
    $stmt->execute([$shopId, current_environment()]);
    $json = $stmt->fetchColumn();
    if (!is_string($json)) {
        return null;
    }
    $summary = json_decode($json, true);
    return is_array($summary) ? $summary : null;
}

/**
 * A Shopify tax line's name with its rate, such as "HST 13%" or "QST 9.975%".
 */
function shopify_tax_label(string $title, string|float $ratePercent): string
{
    $rate = rtrim(rtrim(number_format((float) $ratePercent, 4, '.', ''), '0'), '.');
    return trim($title) . ' ' . $rate . '%';
}

/**
 * A return period such as "October to December return", with years only when they differ from each other.
 */
function shopify_period_label(string $start, string $end): string
{
    $from = new DateTimeImmutable($start);
    $to = new DateTimeImmutable($end);
    if ($from->format('Y-m') === $to->format('Y-m')) {
        return $from->format('F') . ' return';
    }
    if ($from->format('Y') === $to->format('Y')) {
        return $from->format('F') . ' to ' . $to->format('F') . ' return';
    }
    return $from->format('F Y') . ' to ' . $to->format('F Y') . ' return';
}

/**
 * This month's numbers for the Overview, in the shop's currency, with the month taken in the shop's time zone.
 */
function shopify_overview(PDO $pdo, array $shop, DateTimeImmutable $now, string $rulesFolder): array
{
    $shopId = (int) $shop['id'];
    $env = current_environment();
    $local = $now->setTimezone(shopify_shop_zone($shop));
    $monthStart = $local->format('Y-m-01');
    $monthEnd = $local->format('Y-m-t');
    $currency = shopify_overview_currency($pdo, $shop);

    // A fee in another currency is stored as NULL, so it is left out of the sum and counted instead.
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) AS orders, COALESCE(SUM(total), 0) AS amount,
                COALESCE(SUM(COALESCE(fees, 0) + COALESCE(fee_tax, 0)), 0) AS fees,
                COALESCE(SUM(fees IS NULL OR fee_tax IS NULL), 0) AS fees_unknown
         FROM shopify_orders
         WHERE shop_id = ? AND environment = ? AND counts = 1 AND processed_on BETWEEN ? AND ?'
    );
    $stmt->execute([$shopId, $env, $monthStart, $monthEnd]);
    $sales = $stmt->fetch();

    $stmt = $pdo->prepare(
        'SELECT COUNT(DISTINCT r.order_id) AS orders, COALESCE(SUM(r.amount), 0) AS amount
         FROM shopify_refunds r JOIN shopify_orders o ON o.id = r.order_id AND o.environment = r.environment
         WHERE r.shop_id = ? AND r.environment = ? AND o.counts = 1 AND r.created_on BETWEEN ? AND ?'
    );
    $stmt->execute([$shopId, $env, $monthStart, $monthEnd]);
    $refunds = $stmt->fetch();

    $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(CASE WHEN issued_on BETWEEN ? AND ? AND currency = ? THEN net ELSE 0 END), 0) AS amount,
                COALESCE(SUM(status = 'scheduled' AND currency = ?), 0) AS not_in_bank
         FROM shopify_payouts WHERE shop_id = ? AND environment = ? AND status IN ('scheduled', 'paid')"
    );
    // A payout in another currency cannot be added to the card, so it is left off both its figures and shows only in Recent payouts.
    $stmt->execute([$monthStart, $monthEnd, $currency, $currency, $shopId, $env]);
    $paidOut = $stmt->fetch();

    $connection = shopify_live_connection($pdo, $shopId);
    $summary = shopify_books_summary($pdo, $shopId);

    return [
        'month_label' => $local->format('F'),
        'connection' => $connection === null ? null : ['company_label' => $connection['company_label'], 'last_sync' => $connection['last_sync']],
        'sales' => ['amount' => (int) $sales['amount'], 'orders' => (int) $sales['orders']],
        'refunds' => ['amount' => (int) $refunds['amount'], 'orders' => (int) $refunds['orders']],
        'fees' => (int) $sales['fees'],
        'fees_unknown' => (int) $sales['fees_unknown'],
        'paid_out' => ['amount' => (int) $paidOut['amount'], 'not_in_bank' => (int) $paidOut['not_in_bank']],
        // A summary without registrations has no return to show, so the tax Shopify charged stays on the card.
        'tax' => $summary === null || empty($summary['registrations'])
            ? shopify_overview_shopify_tax($pdo, $shopId, $monthStart, $monthEnd, $currency)
            : shopify_overview_books_tax($summary),
        'unregistered' => shopify_unregistered_estimate($pdo, $shop, (int) $local->format('Y'), $rulesFolder),
        'payouts' => shopify_recent_payouts($pdo, $shopId),
        'currency' => $currency,
    ];
}

/**
 * This month's tax by Shopify's name and rate, less the tax refunded this month spread over each refunded order's tax lines.
 */
function shopify_overview_shopify_tax(PDO $pdo, int $shopId, string $monthStart, string $monthEnd, string $currency): array
{
    $env = current_environment();
    $amounts = [];

    $stmt = $pdo->prepare(
        'SELECT t.title, t.rate_percent, SUM(t.amount) AS amount
         FROM shopify_order_taxes t JOIN shopify_orders o ON o.id = t.order_id AND o.environment = t.environment
         WHERE o.shop_id = ? AND o.environment = ? AND o.counts = 1 AND o.processed_on BETWEEN ? AND ?
         GROUP BY t.title, t.rate_percent'
    );
    $stmt->execute([$shopId, $env, $monthStart, $monthEnd]);
    foreach ($stmt->fetchAll() as $row) {
        $label = shopify_tax_label((string) $row['title'], $row['rate_percent']);
        $amounts[$label] = ($amounts[$label] ?? 0) + (int) $row['amount'];
    }

    $stmt = $pdo->prepare(
        'SELECT r.id AS refund_id, r.tax AS refund_tax, t.title, t.rate_percent, t.amount
         FROM shopify_refunds r
         JOIN shopify_orders o ON o.id = r.order_id AND o.environment = r.environment
         LEFT JOIN shopify_order_taxes t ON t.order_id = r.order_id AND t.environment = r.environment
         WHERE r.shop_id = ? AND r.environment = ? AND o.counts = 1 AND r.created_on BETWEEN ? AND ? AND r.tax IS NOT NULL AND r.tax <> 0
         ORDER BY r.id, t.amount DESC'
    );
    $stmt->execute([$shopId, $env, $monthStart, $monthEnd]);
    $refunds = [];
    foreach ($stmt->fetchAll() as $row) {
        $refunds[(int) $row['refund_id']]['tax'] = (int) $row['refund_tax'];
        if ($row['title'] !== null) {
            $refunds[(int) $row['refund_id']]['lines'][] = [shopify_tax_label((string) $row['title'], $row['rate_percent']), (int) $row['amount']];
        }
    }
    foreach ($refunds as $refund) {
        foreach (shopify_split_refund_tax($refund['tax'], $refund['lines'] ?? []) as $label => $share) {
            $amounts[$label] = ($amounts[$label] ?? 0) - $share;
        }
    }

    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM shopify_refunds r JOIN shopify_orders o ON o.id = r.order_id AND o.environment = r.environment
         WHERE r.shop_id = ? AND r.environment = ? AND o.counts = 1 AND r.created_on BETWEEN ? AND ? AND r.tax IS NULL'
    );
    $stmt->execute([$shopId, $env, $monthStart, $monthEnd]);
    $refundsReading = (int) $stmt->fetchColumn();

    arsort($amounts);
    $rows = [];
    foreach ($amounts as $label => $amount) {
        if ($amount !== 0) {
            $rows[] = ['name' => (string) $label, 'amount' => $amount, 'currency' => $currency];
        }
    }

    return [
        'source' => 'shopify',
        'rows' => $rows,
        'claim_back' => null,
        'claim_back_currency' => null,
        'period_label' => null,
        'due_date' => null,
        'refunds_reading' => $refundsReading,
    ];
}

/**
 * A refund's tax spread over its order's tax lines in proportion to each line, with the rounding left on the largest line.
 *
 * @param list<array{0: string, 1: int}> $lines label and amount, largest first
 * @return array<string, int>
 */
function shopify_split_refund_tax(int $tax, array $lines): array
{
    $total = array_sum(array_column($lines, 1));
    if ($total === 0) {
        return ['Other tax' => $tax];
    }
    $shares = [];
    foreach ($lines as [$label, $amount]) {
        $shares[$label] = ($shares[$label] ?? 0) + intdiv($tax * $amount, $total);
    }
    $shares[$lines[0][0]] += $tax - array_sum($shares);
    return $shares;
}

/**
 * The tax card from the desktop's books summary: one row per registration in its own currency and with its own return, and the return they share when every row has the same one.
 */
function shopify_overview_books_tax(array $summary): array
{
    $registrations = is_array($summary['registrations'] ?? null) ? $summary['registrations'] : [];
    $fallbackCurrency = (string) ($summary['currency'] ?? '');
    $rows = [];
    $claimBack = [];

    foreach ($registrations as $registration) {
        $currency = (string) ($registration['currency'] ?? $fallbackCurrency);
        $periodLabel = is_string($registration['period_start'] ?? null) && is_string($registration['period_end'] ?? null)
            ? shopify_period_label($registration['period_start'], $registration['period_end'])
            : null;
        $rows[] = [
            'name' => (string) ($registration['agency_name'] ?? ''),
            'amount' => (int) ($registration['collected'] ?? 0),
            'currency' => $currency,
            'claim_back' => (int) ($registration['claim_back'] ?? 0),
            'period_label' => $periodLabel,
            'due_date' => $registration['due_date'] ?? null,
        ];
        $claimBack[$currency] = ($claimBack[$currency] ?? 0) + (int) ($registration['claim_back'] ?? 0);
    }

    // Agencies can have different returns and due dates, so a heading speaks for all of them only when they agree.
    $periods = array_unique(array_map(static fn (array $row): string => (string) $row['period_label'], $rows));
    $dues = array_unique(array_map(static fn (array $row): string => (string) $row['due_date'], $rows));
    $sharedPeriod = count($periods) === 1 && $rows[0]['period_label'] !== null ? $rows[0]['period_label'] : null;
    $sharedDue = $sharedPeriod !== null && count($dues) === 1 ? $rows[0]['due_date'] : null;

    return [
        'source' => 'books',
        'rows' => $rows,
        // Amounts in different currencies cannot be added, so the single claim-back line appears only when every registration shares one.
        'claim_back' => count($claimBack) === 1 ? (int) reset($claimBack) : null,
        'claim_back_currency' => count($claimBack) === 1 ? (string) key($claimBack) : null,
        'period_label' => $sharedPeriod,
        'due_date' => $sharedDue,
        'refunds_reading' => 0,
    ];
}

/**
 * The shop's five latest deposits with the words the Overview shows for where each one is.
 */
function shopify_recent_payouts(PDO $pdo, int $shopId): array
{
    $stmt = $pdo->prepare(
        "SELECT payout_gid, issued_on, order_count, net, currency, status, matched_in_books
         FROM shopify_payouts WHERE shop_id = ? AND environment = ? AND status IN ('scheduled', 'paid')
         ORDER BY issued_on DESC, id DESC LIMIT " . SHOPIFY_RECENT_PAYOUTS
    );
    $stmt->execute([$shopId, current_environment()]);

    $payouts = [];
    foreach ($stmt->fetchAll() as $row) {
        $state = $row['status'] === 'scheduled' ? 'scheduled' : ((int) $row['matched_in_books'] === 1 ? 'matched' : 'paid');
        $payouts[] = [
            'id' => (string) $row['payout_gid'],
            'date' => $row['issued_on'],
            'orders' => (int) $row['order_count'],
            'amount' => (int) $row['net'],
            'currency' => (string) $row['currency'],
            'label' => SHOPIFY_PAYOUT_LABELS[$state],
        ];
    }
    return $payouts;
}

/**
 * A region's English name, such as "British Columbia" for CA and BC, or the code when it is not a Canadian province or US state.
 */
function shopify_region_name(string $country, string $region): string
{
    return SHOPIFY_REGION_NAMES[$country][$region] ?? $region;
}

/**
 * The registration thresholds in a country's sales tax rules file, or an empty list when the file is missing or unreadable.
 */
function shopify_rules_thresholds(string $rulesFolder, string $country): array
{
    if (preg_match('/^[A-Z]{2}$/D', $country) !== 1) {
        return [];
    }
    $path = rtrim($rulesFolder, '/\\') . '/' . $country . '.json.gz';
    if (!is_file($path)) {
        return [];
    }
    $compressed = @file_get_contents($path);
    $json = $compressed === false ? false : @gzdecode($compressed);
    $rules = $json === false ? null : json_decode($json, true);
    if (!is_array($rules)) {
        error_log('shopify overview: unreadable sales tax rules file ' . $path);
        return [];
    }
    return is_array($rules['thresholds'] ?? null) ? array_values(array_filter($rules['thresholds'], 'is_array')) : [];
}

/**
 * The smallest threshold in the shop's currency for a region (or, with $region null, the country as a whole), in minor units with its text.
 *
 * @return ?array{amount: int, text: string}
 */
function shopify_matching_threshold(array $thresholds, ?string $region, string $currency): ?array
{
    $best = null;
    foreach ($thresholds as $threshold) {
        $thresholdRegion = isset($threshold['region']) && is_string($threshold['region']) && $threshold['region'] !== '' ? strtoupper($threshold['region']) : null;
        $amount = $threshold['amount'] ?? null;
        if ($thresholdRegion !== $region || strtoupper((string) ($threshold['currency'] ?? '')) !== $currency
            || !(is_int($amount) || is_float($amount)) || $amount <= 0) {
            continue;
        }
        $minor = shopify_minor(is_int($amount) ? (string) $amount : number_format($amount, 2, '.', ''), $currency);
        if ($best === null || $minor < $best['amount']) {
            $best = ['amount' => $minor, 'text' => (string) ($threshold['text'] ?? '')];
        }
    }
    return $best;
}

/**
 * Places sold to without tax whose total this year has reached half their threshold: the desktop's list when it has sent one, else an estimate from the index and the rules files.
 *
 * @return list<array{name: string, total: int, currency: string, threshold: ?int, threshold_text: ?string}>
 */
function shopify_unregistered_estimate(PDO $pdo, array $shop, int $year, string $rulesFolder): array
{
    $summary = shopify_books_summary($pdo, (int) $shop['id']);
    if ($summary !== null) {
        $places = [];
        foreach (is_array($summary['unregistered'] ?? null) ? $summary['unregistered'] : [] as $place) {
            $places[] = [
                'name' => (string) ($place['name'] ?? ''),
                'total' => (int) ($place['total'] ?? 0),
                'currency' => (string) ($place['currency'] ?? ''),
                'threshold' => isset($place['threshold']) ? (int) $place['threshold'] : null,
                'threshold_text' => isset($place['threshold_text']) ? (string) $place['threshold_text'] : null,
            ];
        }
        return $places;
    }

    $currency = (string) ($shop['currency'] ?? '');
    $home = strtoupper((string) ($shop['country'] ?? ''));
    if (preg_match('/^[A-Z]{3}$/D', $currency) !== 1 || preg_match('/^[A-Z]{2}$/D', $home) !== 1) {
        return [];
    }

    $stmt = $pdo->prepare(
        'SELECT country, region, SUM(total - refunded) AS total
         FROM shopify_orders
         WHERE shop_id = ? AND environment = ? AND counts = 1 AND tax_charged = 0 AND country IS NOT NULL AND currency = ?
           AND processed_on BETWEEN ? AND ?
         GROUP BY country, region'
    );
    $stmt->execute([(int) $shop['id'], current_environment(), $currency, sprintf('%04d-01-01', $year), sprintf('%04d-12-31', $year)]);

    $totals = [];
    foreach ($stmt->fetchAll() as $row) {
        $country = (string) $row['country'];
        $region = $country === $home ? ($row['region'] === null ? null : (string) $row['region']) : null;
        if ($country === $home && $region === null) {
            continue;
        }
        $key = $country . '|' . ($region ?? '');
        $totals[$key] = ['country' => $country, 'region' => $region, 'total' => ($totals[$key]['total'] ?? 0) + (int) $row['total']];
    }

    $files = [];
    $places = [];
    foreach ($totals as $place) {
        $files[$place['country']] ??= shopify_rules_thresholds($rulesFolder, $place['country']);
        $threshold = shopify_matching_threshold($files[$place['country']], $place['region'], $currency);
        if ($threshold === null || $place['total'] <= 0 || $place['total'] * 2 < $threshold['amount']) {
            continue;
        }
        $places[] = [
            'name' => $place['region'] !== null ? shopify_region_name($place['country'], $place['region']) : country_name($place['country']),
            'total' => $place['total'],
            'currency' => $currency,
            'threshold' => $threshold['amount'],
            'threshold_text' => $threshold['text'],
        ];
    }
    usort($places, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));
    return $places;
}
