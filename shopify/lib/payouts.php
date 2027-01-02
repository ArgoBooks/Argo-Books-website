<?php
require_once __DIR__ . '/graphql.php';
require_once __DIR__ . '/shops.php';
require_once __DIR__ . '/orders.php';

const SHOPIFY_PAYOUT_WINDOW_DAYS = 60;
// 2,000 payouts, over five years of daily ones, so one store cannot hold the cron for minutes.
const SHOPIFY_PAYOUT_MAX_PAGES = 40;
// 5,000 transactions, far more than one day's payout carries.
const SHOPIFY_PAYOUT_MAX_BALANCE_PAGES = 20;

/**
 * One payout from Shopify as a shopify_payouts row, with the net in minor units and the day it was issued in the shop's time zone.
 *
 * @return array{payout_gid: string, legacy_id: ?int, issued_at: string, issued_on: string, status: string, net: int, currency: string, deposit: bool}
 */
function shopify_payout_row(array $payout, string $timezone): array
{
    $currency = strtoupper((string) ($payout['net']['currencyCode'] ?? ''));
    if (preg_match('/^[A-Z]{3}$/D', $currency) !== 1) {
        throw new InvalidArgumentException('Payout ' . ($payout['id'] ?? '?') . ' has no currency');
    }
    $legacyId = (string) ($payout['legacyResourceId'] ?? '');
    $issuedAt = (string) ($payout['issuedAt'] ?? '');

    return [
        'payout_gid' => (string) ($payout['id'] ?? ''),
        'legacy_id' => preg_match('/^[1-9][0-9]{0,18}$/D', $legacyId) === 1 ? (int) $legacyId : null,
        'issued_at' => shopify_utc_datetime($issuedAt),
        'issued_on' => shopify_shop_date($issuedAt, $timezone),
        'status' => substr(strtolower((string) ($payout['status'] ?? '')), 0, 20),
        'net' => shopify_minor((string) ($payout['net']['amount'] ?? '0'), $currency),
        'currency' => $currency,
        'deposit' => strtoupper((string) ($payout['transactionType'] ?? '')) === 'DEPOSIT',
    ];
}

/**
 * Read the shop's Shopify Payments deposits into shopify_payouts; past $deadline (a microtime) no further read starts and the shop stays due.
 *
 * @return array{new: int, updated: int}
 */
function shopify_payouts_refresh(PDO $pdo, int $shopId, ?float $deadline = null): array
{
    $shop = shopify_shop($pdo, $shopId);
    if ($shop === null) {
        throw new ShopifyReauthNeeded('Unknown Shopify shop ' . $shopId);
    }
    $env = current_environment();
    $timezone = shopify_shop_timezone($pdo, $shopId);
    $deep = $shop['payouts_checked_at'] === null;
    $since = shopify_payouts_since($pdo, $shop, $deep);

    $existing = $pdo->prepare(
        'SELECT legacy_id, issued_at, status, net, currency FROM shopify_payouts WHERE shop_id = ? AND payout_gid = ? AND environment = ?'
    );
    $upsert = $pdo->prepare(
        'INSERT INTO shopify_payouts (environment, shop_id, payout_gid, legacy_id, issued_at, issued_on, status, net, currency, order_count)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE legacy_id = VALUES(legacy_id), issued_at = VALUES(issued_at), issued_on = VALUES(issued_on),
             status = VALUES(status), net = VALUES(net), currency = VALUES(currency), order_count = VALUES(order_count)'
    );

    $counts = ['new' => 0, 'updated' => 0];
    $pastDeadline = static fn (): bool => $deadline !== null && microtime(true) >= $deadline;
    $after = null;
    $pages = 0;
    do {
        if ($pastDeadline()) {
            return $counts;
        }
        $data = shopify_graphql(
            $pdo,
            $shopId,
            'query ($query: String!, $after: String) { shopifyPaymentsAccount { payouts(first: 50, after: $after, sortKey: ISSUED_AT, reverse: true, query: $query) {'
            . ' pageInfo { hasNextPage endCursor } nodes { id legacyResourceId issuedAt status net { amount currencyCode } transactionType } } } }',
            ['query' => 'issued_at:>=' . $since, 'after' => $after]
        );
        $account = $data['shopifyPaymentsAccount'] ?? null;
        if (!is_array($account)) {
            break;
        }
        $connection = $account['payouts'] ?? [];

        foreach ($connection['nodes'] ?? [] as $payout) {
            if (!is_array($payout)) {
                continue;
            }
            try {
                $row = shopify_payout_row($payout, $timezone);
            } catch (InvalidArgumentException $e) {
                error_log('shopify_payouts_refresh: payout ' . ($payout['id'] ?? '?') . ' for shop ' . $shopId . ' skipped: ' . $e->getMessage());
                continue;
            }
            if (!$row['deposit'] || $row['payout_gid'] === '') {
                continue;
            }

            $existing->execute([$shopId, $row['payout_gid'], $env]);
            $stored = $existing->fetch();
            $existing->closeCursor();
            if ($stored !== false && $stored['status'] === $row['status'] && (int) $stored['net'] === $row['net']
                && $stored['currency'] === $row['currency'] && $stored['issued_at'] === $row['issued_at']
                && ($stored['legacy_id'] === null ? null : (int) $stored['legacy_id']) === $row['legacy_id']) {
                continue;
            }

            if ($pastDeadline()) {
                return $counts;
            }
            $orderCount = $row['legacy_id'] === null ? 0 : shopify_payout_charge_count($pdo, $shopId, $row['legacy_id']);
            $upsert->execute([
                $env, $shopId, $row['payout_gid'], $row['legacy_id'], $row['issued_at'], $row['issued_on'],
                $row['status'], $row['net'], $row['currency'], $orderCount,
            ]);
            $counts[$stored === false ? 'new' : 'updated']++;
        }

        $pages++;
        $after = !empty($connection['pageInfo']['hasNextPage']) ? ($connection['pageInfo']['endCursor'] ?? null) : null;
    } while ($after !== null && $pages < SHOPIFY_PAYOUT_MAX_PAGES);

    if ($after !== null) {
        error_log('shopify_payouts_refresh: shop ' . $shopId . ' has more than ' . SHOPIFY_PAYOUT_MAX_PAGES . ' pages of payouts since ' . $since);
    }

    // A backfill that finished during a normal read has emptied the time, which keeps the deep read it asks for.
    $pdo->prepare(
        'UPDATE shopify_shops SET payouts_checked_at = NOW() WHERE id = ? AND environment = ?'
        . ($deep ? '' : ' AND payouts_checked_at IS NOT NULL')
    )->execute([$shopId, $env]);

    return $counts;
}

/**
 * The first UTC day to read payouts from, reaching back to any payout still scheduled so one Shopify has since paid is not left scheduled.
 */
function shopify_payouts_since(PDO $pdo, array $shop, bool $deep): string
{
    $since = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('-' . SHOPIFY_PAYOUT_WINDOW_DAYS . ' days')->format('Y-m-d');
    $candidates = [$since];
    if ($deep) {
        $candidates[] = $shop['indexed_from'] ?? null;
        $candidates[] = $shop['bulk_from'] ?? null;
    }

    $stmt = $pdo->prepare("SELECT MIN(issued_on) FROM shopify_payouts WHERE shop_id = ? AND environment = ? AND status = 'scheduled'");
    $stmt->execute([(int) $shop['id'], current_environment()]);
    $scheduled = $stmt->fetchColumn();
    if (is_string($scheduled)) {
        // issued_on is the shop's own day, which can be a day ahead of the UTC day Shopify filters on.
        $candidates[] = (new DateTimeImmutable($scheduled, new DateTimeZone('UTC')))->modify('-1 day')->format('Y-m-d');
    }

    $dates = array_filter($candidates, static fn (mixed $d): bool => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $d) === 1);
    return min($dates);
}

/**
 * How many order payments a payout carries: its CHARGE balance transactions.
 */
function shopify_payout_charge_count(PDO $pdo, int $shopId, int $legacyId): int
{
    $charges = 0;
    $after = null;
    $pages = 0;
    do {
        $data = shopify_graphql(
            $pdo,
            $shopId,
            'query ($query: String!, $after: String) { shopifyPaymentsAccount { balanceTransactions(first: 250, after: $after, query: $query) {'
            . ' pageInfo { hasNextPage endCursor } nodes { type } } } }',
            ['query' => 'payments_transfer_id:' . $legacyId, 'after' => $after]
        );
        $connection = $data['shopifyPaymentsAccount']['balanceTransactions'] ?? [];
        foreach ($connection['nodes'] ?? [] as $transaction) {
            if (($transaction['type'] ?? null) === 'CHARGE') {
                $charges++;
            }
        }
        $pages++;
        $after = !empty($connection['pageInfo']['hasNextPage']) ? ($connection['pageInfo']['endCursor'] ?? null) : null;
    } while ($after !== null && $pages < SHOPIFY_PAYOUT_MAX_BALANCE_PAGES);

    if ($after !== null) {
        error_log('shopify_payout_charge_count: payout ' . $legacyId . ' for shop ' . $shopId . ' has more than ' . SHOPIFY_PAYOUT_MAX_BALANCE_PAGES . ' pages of transactions');
    }

    return $charges;
}
