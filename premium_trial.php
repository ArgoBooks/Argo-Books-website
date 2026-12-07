<?php
// The trial is read and ended on the database's clock, the same as a subscription in premium_entitlement.php.

/** How long a computer has Premium's features from the first time a free copy of the app asks for its trial. */
const PREMIUM_TRIAL_DAYS = 14;

/** Starts a computer's trial. A computer that already had one keeps the dates it had, so reinstalling does not start another. */
function premium_trial_start(PDO $pdo, string $deviceHash): void
{
    $pdo->prepare(
        'INSERT IGNORE INTO premium_trials (device_hash, started_at, ends_at, environment)
         VALUES (?, NOW(), NOW() + INTERVAL ' . PREMIUM_TRIAL_DAYS . ' DAY, ?)'
    )->execute([$deviceHash, current_environment()]);
}

/** Seconds left on a computer's trial, 0 once it has ended, or null for a computer that never had one. */
function premium_trial_seconds_left(PDO $pdo, string $deviceHash): ?int
{
    $stmt = $pdo->prepare(
        'SELECT GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), ends_at))
           FROM premium_trials
          WHERE device_hash = ? AND environment = ?
          LIMIT 1'
    );
    $stmt->execute([$deviceHash, current_environment()]);
    $left = $stmt->fetchColumn();
    return $left === false ? null : (int) $left;
}

function premium_trial_active(PDO $pdo, string $deviceHash): bool
{
    return (premium_trial_seconds_left($pdo, $deviceHash) ?? 0) > 0;
}

/** Moves the API accounts a computer set up during its trial to the licence it now signs in with, so the keys it handed out keep working once it pays. */
function premium_trial_adopt_api_accounts(PDO $pdo, string $deviceHash, string $licenseHash, string $subscriptionId): void
{
    // The derived table lets MySQL read api_accounts while updating it.
    $pdo->prepare(
        'UPDATE api_accounts
            SET owner_identity_hash = ?, subscription_id = ?
          WHERE owner_identity_hash = ?
            AND company_uid NOT IN (
                SELECT company_uid FROM (
                    SELECT company_uid FROM api_accounts WHERE owner_identity_hash = ?
                ) AS taken
            )'
    )->execute([$licenseHash, $subscriptionId, $deviceHash, $licenseHash]);
}
