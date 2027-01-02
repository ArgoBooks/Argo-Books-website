<?php
// What the quota endpoints and the licence check need to know about an AppSumo key, kept apart so they load nothing else.

/** Monthly receipt scans, spreadsheet imports and bank statement imports for each AppSumo tier. */
const APPSUMO_TIER_MONTHLY_LIMITS = [1 => 100, 2 => 250, 3 => 500];

const APPSUMO_KEY_BATCH = 'AppSumo';
const APPSUMO_TEST_KEY_BATCH = 'AppSumo test';

/** Whether a Premium key's batch marks it as bought on AppSumo. Keys from AppSumo's test webhooks count only off the live site. */
function appsumo_is_key_batch(?string $batch): bool
{
    return $batch === APPSUMO_KEY_BATCH
        || ($batch === APPSUMO_TEST_KEY_BATCH && current_environment() !== 'production');
}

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
