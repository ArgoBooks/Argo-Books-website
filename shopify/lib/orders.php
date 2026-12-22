<?php
require_once __DIR__ . '/../../api/portal/_provider_amounts.php';
require_once __DIR__ . '/graphql.php';
require_once __DIR__ . '/shops.php';
require_once __DIR__ . '/webhooks.php';

const SHOPIFY_COUNTED_STATUSES = ['PAID', 'PARTIALLY_PAID', 'PARTIALLY_REFUNDED', 'REFUNDED'];
const SHOPIFY_QUEUE_CLAIM_MINUTES = 10;
const SHOPIFY_QUEUE_MAX_ATTEMPTS = 5;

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
 * The GraphQL selection for one order, shared by the single-order read and the bulk backfill.
 *
 * $refundTax adds each refund's line and shipping tax, which are connections a bulk query cannot read inside a refund.
 */
function shopify_order_index_fields(bool $refundTax = true): string
{
    $money = '{ shopMoney { amount currencyCode } }';
    $refundTaxFields = $refundTax
        ? ' refundLineItems(first: 250) { nodes { totalTaxSet { shopMoney { amount } } } }'
            . ' refundShippingLines(first: 50) { nodes { taxAmountSet { shopMoney { amount } } } }'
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
        . ' transactions { kind status fees { amount { amount } taxAmount { amount } } }'
        . ' refunds { id createdAt totalRefundedSet { shopMoney { amount } }' . $refundTaxFields . ' }';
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
 * One order from Shopify as the index's order, tax and refund rows, in minor units of the shop's currency.
 *
 * A refund's tax is null when the read left out its tax detail, as the bulk backfill does.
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

    $fees = 0;
    $feeTax = 0;
    foreach ($order['transactions'] ?? [] as $transaction) {
        if (($transaction['status'] ?? '') !== 'SUCCESS') {
            continue;
        }
        foreach ($transaction['fees'] ?? [] as $fee) {
            $fees += shopify_minor((string) ($fee['amount']['amount'] ?? '0'), $currency);
            $feeTax += shopify_minor((string) ($fee['taxAmount']['amount'] ?? '0'), $currency);
        }
    }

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

    $refunds = [];
    foreach ($order['refunds'] ?? [] as $refund) {
        $refundTax = null;
        if (isset($refund['refundLineItems']) || isset($refund['refundShippingLines'])) {
            $refundTax = 0;
            foreach ($refund['refundLineItems']['nodes'] ?? [] as $item) {
                $refundTax += $money($item['totalTaxSet'] ?? null);
            }
            foreach ($refund['refundShippingLines']['nodes'] ?? [] as $shippingLine) {
                $refundTax += $money($shippingLine['taxAmountSet'] ?? null);
            }
        }
        $refunds[] = [
            'refund_gid' => (string) ($refund['id'] ?? ''),
            'created_on' => shopify_shop_date((string) ($refund['createdAt'] ?? ''), $timezone),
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
            'counts' => in_array($status, SHOPIFY_COUNTED_STATUSES, true) && (!$test || $sandbox) ? 1 : 0,
            'test' => $test ? 1 : 0,
            'cancelled_at' => is_string($cancelledAt) && $cancelledAt !== '' ? shopify_utc_datetime($cancelledAt) : null,
            'currency' => $currency,
            'subtotal' => $money($order['subtotalPriceSet'] ?? null),
            'discounts' => $money($order['totalDiscountsSet'] ?? null),
            'shipping' => $money($order['totalShippingPriceSet'] ?? null),
            'tax' => $tax,
            'total' => $money($order['totalPriceSet'] ?? null),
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
    $older = 'shopify_updated_at > VALUES(shopify_updated_at)';
    $updates = [];
    foreach ($columns as $column) {
        $keep = in_array($column, ['country', 'region'], true) ? "{$older} OR place_redacted = 1" : $older;
        $updates[] = "{$column} = IF({$keep}, {$column}, VALUES({$column}))";
    }
    // MySQL applies the assignments in order, so the time is compared above before it changes here.
    $updates[] = 'shopify_updated_at = GREATEST(shopify_updated_at, VALUES(shopify_updated_at))';

    $insertColumns = array_merge(['environment', 'shop_id', 'order_gid'], $columns, ['shopify_updated_at']);
    $values = [$env, $shopId, $order['order_gid']];
    foreach (array_merge($columns, ['shopify_updated_at']) as $column) {
        $values[] = $order[$column];
    }

    shopify_webhook_atomically($pdo, static function () use ($pdo, $shopId, $env, $order, $row, $insertColumns, $values, $updates): void {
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
                 tax = IF(?, VALUES(tax), tax), currency = VALUES(currency)'
        );
        foreach ($row['refunds'] as $refund) {
            if ($refund['refund_gid'] === '') {
                continue;
            }
            $upsertRefund->execute([
                $env, $shopId, $refund['refund_gid'], $orderId, $refund['created_on'], $refund['amount'],
                $refund['tax'] ?? 0, $order['currency'], $refund['tax'] === null ? 0 : 1,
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
        if (in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            $pdo->prepare('UPDATE shopify_shops SET iana_timezone = ? WHERE id = ? AND environment = ?')
                ->execute([$timezone, $shopId, current_environment()]);
        }
    }
    if (!in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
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
    shopify_order_store($pdo, $shopId, shopify_order_row($order, $timezone, current_environment() === 'sandbox'));
}

/**
 * Read up to $max queued orders again and return how many were read.
 *
 * Each row is claimed first, so two drains running at once never read the same order.
 */
function shopify_queue_drain(PDO $pdo, int $shopId, int $max = 50): int
{
    $env = current_environment();
    $token = bin2hex(random_bytes(16));

    $pdo->prepare(
        'UPDATE shopify_refresh_queue SET claim_token = ?, claimed_at = NOW()
         WHERE shop_id = ? AND environment = ?
           AND (claimed_at IS NULL OR claimed_at < DATE_SUB(NOW(), INTERVAL ' . SHOPIFY_QUEUE_CLAIM_MINUTES . ' MINUTE))
         ORDER BY id LIMIT ' . max(1, $max)
    )->execute([$token, $shopId, $env]);

    $stmt = $pdo->prepare('SELECT id, gid FROM shopify_refresh_queue WHERE claim_token = ? AND shop_id = ? AND environment = ? ORDER BY id');
    $stmt->execute([$token, $shopId, $env]);
    $rows = $stmt->fetchAll();

    $read = 0;
    foreach ($rows as $index => $row) {
        $id = (int) $row['id'];
        try {
            shopify_order_refresh($pdo, $shopId, (string) $row['gid']);
        } catch (ShopifyReauthNeeded | ShopifyTokenUnavailable $e) {
            // The shop cannot be read at all right now, so the rows wait without using up their attempts.
            shopify_queue_release($pdo, array_map('intval', array_column(array_slice($rows, $index), 'id')));
            throw $e;
        } catch (Throwable $e) {
            error_log('shopify_queue_drain: ' . $row['gid'] . ' for shop ' . $shopId . ' failed: ' . $e->getMessage());
            shopify_queue_failed($pdo, $id);
            continue;
        }

        $read++;
        $delete = $pdo->prepare('DELETE FROM shopify_refresh_queue WHERE id = ? AND claim_token = ? AND environment = ?');
        $delete->execute([$id, $token, $env]);
        if ($delete->rowCount() === 0) {
            // The order changed again while it was being read, so the row stays for the next drain.
            shopify_queue_release($pdo, [$id]);
        }
    }

    return $read;
}

/**
 * Hand claimed queue rows back so the next drain takes them.
 *
 * @param list<int> $ids
 */
function shopify_queue_release(PDO $pdo, array $ids): void
{
    if ($ids === []) {
        return;
    }
    $pdo->prepare(
        'UPDATE shopify_refresh_queue SET claim_token = NULL, claimed_at = NULL
         WHERE environment = ? AND id IN (' . implode(', ', array_fill(0, count($ids), '?')) . ')'
    )->execute(array_merge([current_environment()], $ids));
}

/**
 * Count a failed read of a queued order, dropping the row once it has failed SHOPIFY_QUEUE_MAX_ATTEMPTS times.
 */
function shopify_queue_failed(PDO $pdo, int $id): void
{
    $env = current_environment();
    $pdo->prepare(
        'UPDATE shopify_refresh_queue SET attempts = attempts + 1, claim_token = NULL, claimed_at = NULL WHERE id = ? AND environment = ?'
    )->execute([$id, $env]);

    $drop = $pdo->prepare('DELETE FROM shopify_refresh_queue WHERE id = ? AND environment = ? AND attempts >= ?');
    $drop->execute([$id, $env, SHOPIFY_QUEUE_MAX_ATTEMPTS]);
    if ($drop->rowCount() > 0) {
        error_log('shopify_queue_drain: dropped queue row ' . $id . ' after ' . SHOPIFY_QUEUE_MAX_ATTEMPTS . ' failed reads');
    }
}
