<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/../../db_connect.php';

/**
 * The shop's row in this environment, or null when the app has never been opened there.
 */
function shopify_shop_by_domain(PDO $pdo, string $domain): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM shopify_shops WHERE shop_domain = ? AND environment = ?');
    $stmt->execute([$domain, current_environment()]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

/**
 * The shop's row by id in this environment, or null.
 */
function shopify_shop(PDO $pdo, int $shopId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM shopify_shops WHERE id = ? AND environment = ?');
    $stmt->execute([$shopId, current_environment()]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

/**
 * The shop's row, created on its first install and marked installed again after an uninstall; $created is true only for the call that made the row.
 */
function shopify_shop_upsert(PDO $pdo, string $domain, ?bool &$created = null): array
{
    $created = false;
    if (!shopify_valid_shop_domain($domain)) {
        throw new InvalidArgumentException('Not a myshopify.com store address: ' . $domain);
    }

    $shop = shopify_shop_by_domain($pdo, $domain);
    if ($shop !== null && $shop['uninstalled_at'] === null) {
        return $shop;
    }

    // The update runs only when two requests race to create the row, or on a reinstall, which reads every order again since Shopify sent no webhooks while the app was gone.
    $stmt = $pdo->prepare(
        'INSERT INTO shopify_shops (environment, shop_domain, installed_at) VALUES (?, ?, NOW())
         ON DUPLICATE KEY UPDATE installed_at = IF(uninstalled_at IS NULL, installed_at, NOW()),
             indexed_from = IF(uninstalled_at IS NULL, indexed_from, NULL), bulk_status = IF(uninstalled_at IS NULL, bulk_status, NULL),
             uninstalled_at = NULL'
    );
    $stmt->execute([current_environment(), $domain]);
    // MySQL counts 1 for a new row and 2 or 0 when the duplicate key took the update.
    $created = $stmt->rowCount() === 1;

    return shopify_shop_by_domain($pdo, $domain);
}

/**
 * Whether PHP knows a time zone name, including older names such as Europe/Kiev that Shopify can still report.
 */
function shopify_valid_timezone(string $timezone): bool
{
    if (trim($timezone) === '') {
        return false;
    }
    try {
        new DateTimeZone($timezone);
        return true;
    } catch (Exception $e) {
        return false;
    }
}

/**
 * The shop's time zone, or UTC while Shopify has not told us one, so pages that need no Shopify call never make one.
 */
function shopify_shop_zone(array $shop): DateTimeZone
{
    $timezone = (string) ($shop['iana_timezone'] ?? '');
    return new DateTimeZone(shopify_valid_timezone($timezone) ? $timezone : 'UTC');
}

/**
 * Today in the shop's time zone, at midnight.
 */
function shopify_shop_today(array $shop, DateTimeImmutable $now): DateTimeImmutable
{
    return $now->setTimezone(shopify_shop_zone($shop))->setTime(0, 0);
}

/**
 * Whether Shopify lets the app read the shop's whole order history, rather than the last 60 days.
 */
function shopify_reads_all_orders(array $shop): bool
{
    return in_array('read_all_orders', array_map('trim', explode(',', (string) ($shop['scopes'] ?? ''))), true);
}
