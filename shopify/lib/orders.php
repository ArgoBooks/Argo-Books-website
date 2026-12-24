<?php
require_once __DIR__ . '/../../api/portal/_provider_amounts.php';
require_once __DIR__ . '/graphql.php';
require_once __DIR__ . '/shops.php';
require_once __DIR__ . '/webhooks.php';

const SHOPIFY_COUNTED_STATUSES = ['PAID', 'PARTIALLY_PAID', 'PARTIALLY_REFUNDED', 'REFUNDED'];
const SHOPIFY_QUEUE_CLAIM_MINUTES = 10;
const SHOPIFY_QUEUE_MAX_ATTEMPTS = 5;
// A row is still a drain's while it holds the drain's token, or no token but the drain's claim time after the order was queued again.
const SHOPIFY_QUEUE_STILL_CLAIMED = '(claim_token = ? OR (claim_token IS NULL AND claimed_at = ?))';
// The order read is close to Shopify's 1,000-point limit for one query, so its line items are read in pages of their own this size.
const SHOPIFY_INDEX_LINES = 50;
const SHOPIFY_INDEX_LINE_PAGES = 40;
// MySQL's lock wait timeout and deadlock, which clear once the other transaction ends.
const SHOPIFY_TRANSIENT_DB_ERRORS = [1205, 1213];
// Shopify's GraphQL codes for a busy or failing Shopify, which pass on their own.
const SHOPIFY_TRANSIENT_GRAPHQL_CODES = ['THROTTLED', 'INTERNAL_SERVER_ERROR'];
// One order Shopify cannot answer for is passed over, but two in a row mean Shopify is out of reach, so the drain stops.
const SHOPIFY_QUEUE_PASSING_FAILURES_IN_A_ROW = 2;

/**
 * A Shopify decimal amount, such as "124.3", in minor units of the currency (12430), rounding half away from zero.
 */
function shopify_minor(string $amount, string $currency): int
{
    if (preg_match('/^(-?)(\d+)(?:\.(\d*))?$/D', trim($amount), $m) !== 1) {
        throw new InvalidArgumentException('Not a decimal amount: ' . $amount);
    }
    $digits = provider_is_zero_decimal($currency) ? 0 : 2;
    $fraction = $m[3] ?? '';

    $value = (int) ($m[2] . substr(str_pad($fraction, $digits, '0'), 0, $digits));
    $rest = substr($fraction, $digits);
    if ($rest !== '' && $rest[0] >= '5') {
        $value++;
    }
    return $m[1] === '-' ? -$value : $value;
}

/**
 * The GraphQL selection for one order; $refundTax adds the refund connections a bulk query cannot read inside a refund.
 */
function shopify_order_index_fields(bool $refundTax = true): string
{
    $money = '{ shopMoney { amount currencyCode } }';
    $refundTaxFields = $refundTax
        ? ' refundLineItems(first: 250) { nodes { totalTaxSet { shopMoney { amount } } } }'
            . ' refundShippingLines(first: 50) { nodes { taxAmountSet { shopMoney { amount } } } }'
            . ' orderAdjustments(first: 10) { nodes { taxAmountSet { shopMoney { amount } } } }'
        : '';

    return 'id name processedAt updatedAt cancelledAt test displayFinancialStatus currencyCode taxesIncluded'
        . ' subtotalPriceSet ' . $money
        . ' totalDiscountsSet ' . $money
        . ' totalShippingPriceSet ' . $money
        . ' totalTaxSet ' . $money
        . ' totalPriceSet ' . $money
        . ' totalRefundedSet ' . $money
        . ' shippingAddress { countryCodeV2 provinceCode }'
        . ' billingAddress { countryCodeV2 provinceCode }'
        . ' taxLines { title ratePercentage priceSet { shopMoney { amount } } }'
        . ' transactions { kind status fees { amount { amount currencyCode } taxAmount { amount currencyCode } } }'
        . ' refunds { id processedAt totalRefundedSet { shopMoney { amount } }' . $refundTaxFields . ' }';
}

/**
 * The GraphQL selection for one line item of an order in the index: whether it sells a gift card, and what it sold for after discounts.
 */
function shopify_order_line_fields(): string
{
    return 'id isGiftCard originalTotalSet { shopMoney { amount } }'
        . ' discountAllocations { allocatedAmountSet { shopMoney { amount } } }';
}

/**
 * An ISO 8601 time from Shopify as a UTC DATETIME value.
 */
function shopify_utc_datetime(string $iso): string
{
    return shopify_parse_time($iso)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}

/**
 * The day an ISO 8601 time from Shopify falls on in the shop's IANA time zone, as YYYY-MM-DD.
 */
function shopify_shop_date(string $iso, string $timezone): string
{
    return shopify_parse_time($iso)->setTimezone(new DateTimeZone($timezone))->format('Y-m-d');
}

function shopify_parse_time(string $iso): DateTimeImmutable
{
    if (trim($iso) === '') {
        throw new InvalidArgumentException('Missing Shopify time');
    }
    try {
        return new DateTimeImmutable($iso);
    } catch (Exception $e) {
        throw new InvalidArgumentException('Not a Shopify time: ' . $iso, 0, $e);
    }
}

/**
 * Where an order was supplied: the shipping address, or the billing address when nothing was shipped.
 *
 * @return array{country: ?string, region: ?string}
 */
function shopify_order_place(?array $shippingAddress, ?array $billingAddress): array
{
    $address = $shippingAddress ?? $billingAddress ?? [];
    $country = strtoupper(trim((string) ($address['countryCodeV2'] ?? '')));
    $region = strtoupper(trim((string) ($address['provinceCode'] ?? '')));

    return [
        'country' => strlen($country) === 2 ? $country : null,
        'region' => $region === '' ? null : substr($region, 0, 10),
    ];
}

/**
 * One order from Shopify as index rows in minor units of the shop's currency, with its gift card lines left out of the sale; a fee or refund tax that cannot be known is null.
 *
 * @return array{order: array, taxes: list<array{title: string, rate_percent: float, amount: int}>, refunds: list<array{refund_gid: string, created_on: string, amount: int, tax: ?int}>}
 */
function shopify_order_row(array $order, string $timezone, bool $sandbox): array
{
    $currency = strtoupper((string) ($order['currencyCode'] ?? ($order['totalPriceSet']['shopMoney']['currencyCode'] ?? '')));
    if (preg_match('/^[A-Z]{3}$/D', $currency) !== 1) {
        throw new InvalidArgumentException('Order ' . ($order['id'] ?? '?') . ' has no currency');
    }
    $money = static fn (mixed $set): int => shopify_minor((string) ($set['shopMoney']['amount'] ?? '0'), $currency);

    [$fees, $feeTax] = shopify_order_fees($order, $currency);
    [$giftCards, $onlyGiftCards] = shopify_order_gift_cards($order, $money);
    $status = strtoupper((string) ($order['displayFinancialStatus'] ?? ''));
    $test = !empty($order['test']);
    $tax = $money($order['totalTaxSet'] ?? null);
    $place = shopify_order_place($order['shippingAddress'] ?? null, $order['billingAddress'] ?? null);
    $cancelledAt = $order['cancelledAt'] ?? null;

    $taxes = [];
    foreach ($order['taxLines'] ?? [] as $line) {
        $taxes[] = [
            'title' => mb_substr((string) ($line['title'] ?? ''), 0, 100),
            'rate_percent' => (float) ($line['ratePercentage'] ?? 0),
            'amount' => $money($line['priceSet'] ?? null),
        ];
    }

    $orderRefunds = $order['refunds'] ?? [];
    $refunds = [];
    foreach ($orderRefunds as $refund) {
        $refundTax = null;
        if (isset($refund['refundLineItems']) || isset($refund['refundShippingLines']) || isset($refund['orderAdjustments'])) {
            $refundTax = 0;
            foreach ($refund['refundLineItems']['nodes'] ?? [] as $item) {
                $refundTax += $money($item['totalTaxSet'] ?? null);
            }
            foreach ($refund['refundShippingLines']['nodes'] ?? [] as $shippingLine) {
                $refundTax += $money($shippingLine['taxAmountSet'] ?? null);
            }
            // Assumes Shopify signs a discrepancy's tax as it changes the tax refunded; to be confirmed on the dev store.
            foreach ($refund['orderAdjustments']['nodes'] ?? [] as $adjustment) {
                $refundTax += $money($adjustment['taxAmountSet'] ?? null);
            }
        }
        $refunds[] = [
            'refund_gid' => (string) ($refund['id'] ?? ''),
            'created_on' => shopify_shop_date((string) ($refund['processedAt'] ?? ''), $timezone),
            'amount' => $money($refund['totalRefundedSet'] ?? null),
            'tax' => $refundTax,
        ];
    }

    return [
        'order' => [
            'order_gid' => (string) ($order['id'] ?? ''),
            'name' => mb_substr((string) ($order['name'] ?? ''), 0, 40),
            'processed_at' => shopify_utc_datetime((string) ($order['processedAt'] ?? '')),
            'processed_on' => shopify_shop_date((string) ($order['processedAt'] ?? ''), $timezone),
            'financial_status' => substr($status, 0, 30),
            'counts' => in_array($status, SHOPIFY_COUNTED_STATUSES, true) && (!$test || $sandbox) && !$onlyGiftCards ? 1 : 0,
            'test' => $test ? 1 : 0,
            'cancelled_at' => is_string($cancelledAt) && $cancelledAt !== '' ? shopify_utc_datetime($cancelledAt) : null,
            'currency' => $currency,
            'subtotal' => $money($order['subtotalPriceSet'] ?? null) - $giftCards,
            'discounts' => $money($order['totalDiscountsSet'] ?? null),
            'shipping' => $money($order['totalShippingPriceSet'] ?? null),
            'tax' => $tax,
            'total' => $money($order['totalPriceSet'] ?? null) - $giftCards,
            'refunded' => $money($order['totalRefundedSet'] ?? null),
            'fees' => $fees,
            'fee_tax' => $feeTax,
            'country' => $place['country'],
            'region' => $place['region'],
            'tax_charged' => $tax > 0 ? 1 : 0,
            'shopify_updated_at' => shopify_utc_datetime((string) ($order['updatedAt'] ?? '')),
        ],
        'taxes' => $taxes,
        'refunds' => $refunds,
    ];
}

/**
 * What the order's gift card lines sold for after discounts, and whether its whole line list is gift cards; Shopify books a gift card as a sale only when it is spent.
 *
 * @param callable(mixed): int $money
 * @return array{0: int, 1: bool}
 */
function shopify_order_gift_cards(array $order, callable $money): array
{
    $lineItems = is_array($order['lineItems'] ?? null) ? $order['lineItems'] : [];
    $lines = 0;
    $giftCardLines = 0;
    $amount = 0;
    foreach (is_array($lineItems['nodes'] ?? null) ? $lineItems['nodes'] : [] as $item) {
        $lines++;
        if (!is_array($item) || empty($item['isGiftCard'])) {
            continue;
        }
        $giftCardLines++;
        $amount += $money($item['originalTotalSet'] ?? null);
        foreach (is_array($item['discountAllocations'] ?? null) ? $item['discountAllocations'] : [] as $allocation) {
            $amount -= $money($allocation['allocatedAmountSet'] ?? null);
        }
    }
    // Only a list read to its end can show that an order sold nothing but gift cards.
    $complete = isset($lineItems['pageInfo']) && empty($lineItems['pageInfo']['hasNextPage']);
    return [$amount, $complete && $lines > 0 && $giftCardLines === $lines];
}

/**
 * The fees and fee tax on an order's successful transactions, both null when any fee is in a currency other than the shop's.
 *
 * @return array{0: ?int, 1: ?int}
 */
function shopify_order_fees(array $order, string $currency): array
{
    $fees = 0;
    $feeTax = 0;
    foreach (shopify_order_successful_fees($order) as $fee) {
        $feeCurrency = shopify_order_fee_currency($fee, $currency);
        if ($feeCurrency !== $currency) {
            error_log('shopify_order_row: ' . ($order['id'] ?? '?') . ' has a fee in ' . $feeCurrency . ', not the shop\'s ' . $currency . ', so its fees are left unknown');
            return [null, null];
        }
        $fees += shopify_minor((string) ($fee['amount']['amount'] ?? '0'), $currency);
        $feeTax += shopify_minor((string) ($fee['taxAmount']['amount'] ?? '0'), $currency);
    }
    return [$fees, $feeTax];
}

/**
 * Every fee on the order's successful transactions, as Shopify sent it.
 *
 * @return list<array>
 */
function shopify_order_successful_fees(array $order): array
{
    $fees = [];
    foreach ($order['transactions'] ?? [] as $transaction) {
        if (($transaction['status'] ?? '') !== 'SUCCESS') {
            continue;
        }
        foreach ($transaction['fees'] ?? [] as $fee) {
            if (is_array($fee)) {
                $fees[] = $fee;
            }
        }
    }
    return $fees;
}

/**
 * The currency of a fee: the shop's when the fee and its tax are both in it, otherwise the first other currency found.
 */
function shopify_order_fee_currency(array $fee, string $currency): string
{
    foreach (['amount', 'taxAmount'] as $part) {
        $feeCurrency = strtoupper((string) ($fee[$part]['currencyCode'] ?? $currency));
        if ($feeCurrency !== $currency) {
            return $feeCurrency;
        }
    }
    return $currency;
}

/**
 * Record that the server read customer names or addresses for $orderCount of a store's orders, for Shopify's protected customer data rules.
 */
function shopify_log_data_access(PDO $pdo, int $shopId, string $source, int $orderCount): void
{
    $pdo->prepare('INSERT INTO shopify_data_access_log (environment, shop_id, source, order_count) VALUES (?, ?, ?, ?)')
        ->execute([current_environment(), $shopId, $source, $orderCount]);
}

/**
 * Save one order's rows, unless the index already holds a newer copy of the order.
 */
function shopify_order_store(PDO $pdo, int $shopId, array $row): void
{
    $order = $row['order'];
    if (!str_starts_with((string) $order['order_gid'], SHOPIFY_ORDER_GID_PREFIX)) {
        throw new InvalidArgumentException('Not an order gid: ' . $order['order_gid']);
    }
    $env = current_environment();

    $columns = [
        'name', 'processed_at', 'processed_on', 'financial_status', 'counts', 'test', 'cancelled_at', 'currency',
        'subtotal', 'discounts', 'shipping', 'tax', 'total', 'refunded', 'fees', 'fee_tax', 'country', 'region', 'tax_charged',
    ];
    $updates = [];
    foreach ($columns as $column) {
        $updates[] = "{$column} = IF(shopify_updated_at > VALUES(shopify_updated_at), {$column}, VALUES({$column}))";
    }
    // Any copy of the order from Shopify shows it can be read again, so the desktop is offered it once more.
    $updates[] = "import_status = IF(import_status = 'unreadable', 'pending', import_status)";
    // MySQL applies the assignments in order, so the time is compared above before it changes here.
    $updates[] = 'shopify_updated_at = GREATEST(shopify_updated_at, VALUES(shopify_updated_at))';
    $insertColumns = array_merge(['environment', 'shop_id', 'order_gid'], $columns, ['shopify_updated_at']);

    shopify_webhook_atomically($pdo, static function () use ($pdo, $shopId, $env, $order, $row, $columns, $insertColumns, $updates): void {
        // The lock waits for a redaction still being written, so its order is never stored with a place.
        $redacted = $pdo->prepare('SELECT 1 FROM shopify_redacted_orders WHERE shop_id = ? AND order_gid = ? AND environment = ? FOR UPDATE');
        $redacted->execute([$shopId, $order['order_gid'], $env]);
        if ($redacted->fetchColumn() !== false) {
            $order['country'] = null;
            $order['region'] = null;
        }
        shopify_log_data_access($pdo, $shopId, 'order_sync', 1);

        $values = [$env, $shopId, $order['order_gid']];
        foreach (array_merge($columns, ['shopify_updated_at']) as $column) {
            $values[] = $order[$column];
        }
        $pdo->prepare(
            'INSERT INTO shopify_orders (' . implode(', ', $insertColumns) . ')
             VALUES (' . implode(', ', array_fill(0, count($insertColumns), '?')) . ')
             ON DUPLICATE KEY UPDATE ' . implode(', ', $updates)
        )->execute($values);

        $stmt = $pdo->prepare('SELECT id, shopify_updated_at FROM shopify_orders WHERE shop_id = ? AND order_gid = ? AND environment = ?');
        $stmt->execute([$shopId, $order['order_gid'], $env]);
        $stored = $stmt->fetch();
        if ($stored === false || $stored['shopify_updated_at'] > $order['shopify_updated_at']) {
            return;
        }
        $orderId = (int) $stored['id'];

        $pdo->prepare('DELETE FROM shopify_order_taxes WHERE order_id = ? AND shop_id = ? AND environment = ?')
            ->execute([$orderId, $shopId, $env]);
        $insertTax = $pdo->prepare(
            'INSERT INTO shopify_order_taxes (environment, shop_id, order_id, title, rate_percent, amount) VALUES (?, ?, ?, ?, ?, ?)'
        );
        foreach ($row['taxes'] as $tax) {
            $insertTax->execute([$env, $shopId, $orderId, $tax['title'], $tax['rate_percent'], $tax['amount']]);
        }

        $upsertRefund = $pdo->prepare(
            'INSERT INTO shopify_refunds (environment, shop_id, refund_gid, order_id, created_on, amount, tax, currency)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE order_id = VALUES(order_id), created_on = VALUES(created_on), amount = VALUES(amount),
                 tax = COALESCE(VALUES(tax), tax), currency = VALUES(currency)'
        );
        foreach ($row['refunds'] as $refund) {
            if ($refund['refund_gid'] === '') {
                continue;
            }
            $upsertRefund->execute([
                $env, $shopId, $refund['refund_gid'], $orderId, $refund['created_on'], $refund['amount'], $refund['tax'], $order['currency'],
            ]);
        }
    });
}

/**
 * The shop's IANA time zone, read from Shopify and kept when the shop row has none yet.
 */
function shopify_shop_timezone(PDO $pdo, int $shopId): string
{
    $shop = shopify_shop($pdo, $shopId);
    if ($shop === null) {
        throw new ShopifyReauthNeeded('Unknown Shopify shop ' . $shopId);
    }
    $timezone = (string) ($shop['iana_timezone'] ?? '');
    if ($timezone === '') {
        $timezone = (string) (shopify_graphql($pdo, $shopId, '{ shop { ianaTimezone } }')['shop']['ianaTimezone'] ?? '');
        if (shopify_valid_timezone($timezone)) {
            $pdo->prepare('UPDATE shopify_shops SET iana_timezone = ? WHERE id = ? AND environment = ?')
                ->execute([$timezone, $shopId, current_environment()]);
        }
    }
    if (!shopify_valid_timezone($timezone)) {
        throw new RuntimeException('Shopify shop ' . $shopId . ' has no usable time zone: ' . $timezone);
    }
    return $timezone;
}

/**
 * Read one order from Shopify into the index; an order Shopify no longer has is left as it is.
 */
function shopify_order_refresh(PDO $pdo, int $shopId, string $orderGid): void
{
    $timezone = shopify_shop_timezone($pdo, $shopId);
    $data = shopify_graphql(
        $pdo,
        $shopId,
        'query ($id: ID!) { order(id: $id) { ' . shopify_order_index_fields() . ' } }',
        ['id' => $orderGid]
    );
    $order = $data['order'] ?? null;
    if (!is_array($order)) {
        error_log('shopify_order_refresh: Shopify has no order ' . $orderGid . ' for shop ' . $shopId);
        return;
    }
    $order['lineItems'] = shopify_order_lines($pdo, $shopId, $orderGid);
    shopify_order_store($pdo, $shopId, shopify_order_row($order, $timezone, current_environment() === 'sandbox'));
}

/**
 * An order's line items with the index's fields, as a connection whose hasNextPage stays true when the lines could not all be read.
 *
 * @return array{pageInfo: array{hasNextPage: bool}, nodes: list<array>}
 */
function shopify_order_lines(PDO $pdo, int $shopId, string $orderGid): array
{
    $lines = ['pageInfo' => ['hasNextPage' => true], 'nodes' => []];
    $variables = ['id' => $orderGid];
    for ($page = 0; $page < SHOPIFY_INDEX_LINE_PAGES; $page++) {
        $data = shopify_graphql(
            $pdo,
            $shopId,
            'query ($id: ID!, $after: String) { order(id: $id) { lineItems(first: ' . SHOPIFY_INDEX_LINES . ', after: $after) {'
                . ' pageInfo { hasNextPage endCursor } nodes { ' . shopify_order_line_fields() . ' } } } }',
            $variables
        );
        $connection = $data['order']['lineItems'] ?? null;
        if (!is_array($connection)) {
            break;
        }
        foreach (is_array($connection['nodes'] ?? null) ? $connection['nodes'] : [] as $node) {
            $lines['nodes'][] = $node;
        }
        $cursor = (string) ($connection['pageInfo']['endCursor'] ?? '');
        if (empty($connection['pageInfo']['hasNextPage'])) {
            $lines['pageInfo']['hasNextPage'] = false;
            break;
        }
        if ($cursor === '') {
            break;
        }
        $variables['after'] = $cursor;
    }
    if ($lines['pageInfo']['hasNextPage']) {
        error_log('shopify_order_lines: could not read every line of ' . $orderGid . ' for shop ' . $shopId);
    }
    return $lines;
}

/**
 * Claim up to $max queued orders, webhook changes before backfill ones, read each again and return how many were read; $failures counts the reads that failed and the rows dropped.
 *
 * @param array{failed: int, dropped: int}|null $failures
 */
function shopify_queue_drain(PDO $pdo, int $shopId, int $max = 50, ?array &$failures = null): int
{
    $failures = ['failed' => 0, 'dropped' => 0];
    $env = current_environment();
    $token = bin2hex(random_bytes(16));

    $pdo->prepare(
        'UPDATE shopify_refresh_queue SET claim_token = ?, claimed_at = NOW()
         WHERE shop_id = ? AND environment = ?
           AND (claimed_at IS NULL OR claimed_at < DATE_SUB(NOW(), INTERVAL ' . SHOPIFY_QUEUE_CLAIM_MINUTES . ' MINUTE))
         ORDER BY from_backfill, id LIMIT ' . max(1, $max)
    )->execute([$token, $shopId, $env]);

    $stmt = $pdo->prepare(
        'SELECT id, gid, claimed_at FROM shopify_refresh_queue WHERE claim_token = ? AND shop_id = ? AND environment = ? ORDER BY from_backfill, id'
    );
    $stmt->execute([$token, $shopId, $env]);
    $rows = $stmt->fetchAll();

    $read = 0;
    $passingInARow = 0;
    foreach ($rows as $index => $row) {
        $id = (int) $row['id'];
        try {
            shopify_order_refresh($pdo, $shopId, (string) $row['gid']);
        } catch (ShopifyReauthNeeded | ShopifyTokenUnavailable $e) {
            // The shop cannot be read at all right now, so the rows wait without using up their attempts.
            foreach (array_slice($rows, $index) as $waiting) {
                shopify_queue_release($pdo, (int) $waiting['id'], $token, (string) $waiting['claimed_at']);
            }
            throw $e;
        } catch (Throwable $e) {
            error_log('shopify_queue_drain: ' . $row['gid'] . ' for shop ' . $shopId . ' failed: ' . $e->getMessage());
            $failures['failed']++;
            if (!shopify_queue_failure_passes($e)) {
                $passingInARow = 0;
                if (shopify_queue_failed($pdo, $id, $token, (string) $row['claimed_at'])) {
                    $failures['dropped']++;
                }
                continue;
            }
            // A busy or unreachable Shopify, or a database lock, clears by itself, so the row rests out a claim's length without using up an attempt.
            shopify_queue_rest($pdo, $id, $token, (string) $row['claimed_at']);
            if (++$passingInARow >= SHOPIFY_QUEUE_PASSING_FAILURES_IN_A_ROW) {
                foreach (array_slice($rows, $index + 1) as $waiting) {
                    shopify_queue_release($pdo, (int) $waiting['id'], $token, (string) $waiting['claimed_at']);
                }
                return $read;
            }
            continue;
        }

        $passingInARow = 0;
        $read++;
        $delete = $pdo->prepare('DELETE FROM shopify_refresh_queue WHERE id = ? AND claim_token = ? AND environment = ?');
        $delete->execute([$id, $token, $env]);
        if ($delete->rowCount() === 0) {
            // The order changed again while it was being read, so the row stays for the next drain.
            shopify_queue_release($pdo, $id, $token, (string) $row['claimed_at']);
        }
    }

    return $read;
}

/**
 * Hand a claimed queue row back so the next drain takes it, unless another drain has taken it over since.
 */
function shopify_queue_release(PDO $pdo, int $id, string $token, string $claimedAt): void
{
    $pdo->prepare(
        'UPDATE shopify_refresh_queue SET claim_token = NULL, claimed_at = NULL
         WHERE id = ? AND environment = ? AND ' . SHOPIFY_QUEUE_STILL_CLAIMED
    )->execute([$id, current_environment(), $token, $claimedAt]);
}

/**
 * Hand a claimed queue row back without its token but with its claim time, so no drain takes it until the claim has run out, unless another drain has taken it over since.
 */
function shopify_queue_rest(PDO $pdo, int $id, string $token, string $claimedAt): void
{
    $pdo->prepare(
        'UPDATE shopify_refresh_queue SET claim_token = NULL
         WHERE id = ? AND environment = ? AND ' . SHOPIFY_QUEUE_STILL_CLAIMED
    )->execute([$id, current_environment(), $token, $claimedAt]);
}

/**
 * Whether a failed read can be expected to work later without any change: Shopify busy, failing or out of reach, or a database lock.
 */
function shopify_queue_failure_passes(Throwable $e): bool
{
    if ($e instanceof PDOException) {
        return in_array((int) ($e->errorInfo[1] ?? 0), SHOPIFY_TRANSIENT_DB_ERRORS, true);
    }
    if (!$e instanceof ShopifyApiError) {
        return false;
    }
    foreach ($e->errors as $error) {
        if (is_array($error) && in_array($error['extensions']['code'] ?? null, SHOPIFY_TRANSIENT_GRAPHQL_CODES, true)) {
            return true;
        }
    }
    // The HTTP status is the exception's code; with no errors, 0 means the call never got an answer.
    $status = $e->getCode();
    return ($e->errors === [] && $status === 0) || $status === 429 || $status >= 500;
}

/**
 * Count a failed read of a queued order this drain still holds, dropping the row after SHOPIFY_QUEUE_MAX_ATTEMPTS failures; returns whether it was dropped.
 */
function shopify_queue_failed(PDO $pdo, int $id, string $token, string $claimedAt): bool
{
    $env = current_environment();
    $failed = $pdo->prepare(
        'UPDATE shopify_refresh_queue SET attempts = attempts + 1, claim_token = NULL, claimed_at = NULL
         WHERE id = ? AND environment = ? AND ' . SHOPIFY_QUEUE_STILL_CLAIMED
    );
    $failed->execute([$id, $env, $token, $claimedAt]);
    if ($failed->rowCount() === 0) {
        return false;
    }

    $drop = $pdo->prepare(
        'DELETE FROM shopify_refresh_queue WHERE id = ? AND environment = ? AND attempts >= ? AND claim_token IS NULL AND claimed_at IS NULL'
    );
    $drop->execute([$id, $env, SHOPIFY_QUEUE_MAX_ATTEMPTS]);
    if ($drop->rowCount() === 0) {
        return false;
    }
    error_log('shopify_queue_drain: dropped queue row ' . $id . ' after ' . SHOPIFY_QUEUE_MAX_ATTEMPTS . ' failed reads');
    return true;
}
