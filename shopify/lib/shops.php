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
 * The shop's row, created on its first install and marked installed again after an uninstall.
 */
function shopify_shop_upsert(PDO $pdo, string $domain): array
{
    if (!shopify_valid_shop_domain($domain)) {
        throw new InvalidArgumentException('Not a myshopify.com store address: ' . $domain);
    }

    $shop = shopify_shop_by_domain($pdo, $domain);
    if ($shop !== null && $shop['uninstalled_at'] === null) {
        return $shop;
    }

    // The update runs only when two requests race to create the row, or on a reinstall.
    $pdo->prepare(
        'INSERT INTO shopify_shops (environment, shop_domain, installed_at) VALUES (?, ?, NOW())
         ON DUPLICATE KEY UPDATE installed_at = IF(uninstalled_at IS NULL, installed_at, NOW()), uninstalled_at = NULL'
    )->execute([current_environment(), $domain]);

    return shopify_shop_by_domain($pdo, $domain);
}
