<?php
// The monthly scan and import limits of each AppSumo tier, kept apart so the quota endpoints load nothing else.

/** Monthly receipt scans, spreadsheet imports and bank statement imports for each AppSumo tier. */
const APPSUMO_TIER_MONTHLY_LIMITS = [1 => 100, 2 => 250, 3 => 500];

function appsumo_tier_monthly_limit(int $tier): int
{
    $limits = APPSUMO_TIER_MONTHLY_LIMITS;
    if (isset($limits[$tier])) {
        return $limits[$tier];
    }
    return $tier > max(array_keys($limits)) ? max($limits) : min($limits);
}

/** The monthly scan and import limit of a key from AppSumo, or null for any other key, and null on a lookup failure so scans fall back to the Premium limit. */
function appsumo_monthly_limit_for_key(PDO $pdo, string $subscriptionKey): ?int
{
    try {
        $stmt = $pdo->prepare("SELECT tier FROM appsumo_licenses WHERE subscription_key = ? AND status <> 'deactivated' LIMIT 1");
        $stmt->execute([$subscriptionKey]);
        $tier = $stmt->fetchColumn();
        return $tier === false ? null : appsumo_tier_monthly_limit((int) $tier);
    } catch (PDOException $e) {
        error_log('appsumo_monthly_limit_for_key: ' . $e->getMessage());
        return null;
    }
}
