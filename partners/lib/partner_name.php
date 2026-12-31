<?php
// The partner name the desktop app shows as "Premium through ...", read on every licence check, so this file loads nothing else.

require_once __DIR__ . '/../../db_connect.php';

/** The partner name the app shows as "Premium through ..." for a key, or null when the key's Premium didn't come through a partner. */
function partner_name_for_key(PDO $pdo, string $key): ?string
{
    $env = current_environment();
    // A key is unique across both environments, so the claim and the bulk key order are found by the key alone.
    $stmt = $pdo->prepare("SELECT p.name FROM partner_claims c JOIN partners p ON p.id = c.partner_id WHERE c.subscription_key = ? LIMIT 1");
    $stmt->execute([$key]);
    $name = $stmt->fetchColumn();
    if ($name !== false) {
        return $name;
    }
    $stmt = $pdo->prepare("SELECT o.organisation FROM key_order_keys ok JOIN key_orders o ON o.id = ok.order_id WHERE ok.subscription_key = ? AND o.status = 'paid' LIMIT 1");
    $stmt->execute([$key]);
    $name = $stmt->fetchColumn();
    if ($name !== false && trim((string) $name) !== '') {
        return $name;
    }

    $stmt = $pdo->prepare('SELECT subscription_id, user_id FROM premium_subscriptions WHERE subscription_id = (SELECT subscription_id FROM premium_subscription_keys WHERE subscription_key = ?) AND environment = ? LIMIT 1');
    $stmt->execute([$key, $env]);
    $subscription = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($subscription === false) {
        return null;
    }
    $stmt = $pdo->prepare("
        SELECT p.name FROM partner_claims c JOIN partners p ON p.id = c.partner_id
        WHERE c.premium_subscription_id = ? AND c.environment = ? AND c.free_year_status = 'credit_applied' AND c.free_year_ends_at > NOW()
        ORDER BY c.created_at DESC LIMIT 1
    ");
    $stmt->execute([$subscription['subscription_id'], $env]);
    $name = $stmt->fetchColumn();
    if ($name !== false) {
        return $name;
    }
    if ($subscription['user_id'] === null) {
        return null;
    }
    $stmt = $pdo->prepare("
        SELECT p.name FROM checkout_discount_uses u
        JOIN checkout_discounts d ON d.id = u.discount_id AND d.code_type = 'partner'
        JOIN partners p ON p.id = d.partner_id
        JOIN premium_subscriptions s ON s.subscription_id = ? AND s.created_at >= u.created_at AND s.created_at < u.created_at + INTERVAL 1 DAY
        WHERE u.user_id = ? AND u.environment = ?
        ORDER BY u.created_at DESC LIMIT 1
    ");
    $stmt->execute([$subscription['subscription_id'], $subscription['user_id'], $env]);
    $name = $stmt->fetchColumn();
    return $name === false ? null : $name;
}

/** The value for the licence check's partner_name field; a lookup that fails gives null, because the name never decides whether Premium is on. */
function partner_name_for_license(?PDO $pdo, string $key): ?string
{
    if ($pdo === null || $key === '') {
        return null;
    }
    try {
        return partner_name_for_key($pdo, $key);
    } catch (Throwable $e) {
        error_log('partners: could not read the partner for a key: ' . $e->getMessage());
        return null;
    }
}
