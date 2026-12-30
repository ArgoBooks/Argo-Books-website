<?php
/**
 * Deleting phone sync rows nobody will read again. Used by cron/api_retention.php, and kept
 * apart from it so the tests can run the purge without running the cron.
 */

// Once no phone is paired with a company, what its phones sent waits this long for the computer to add it.
const SYNC_RETENTION_QUEUE_DAYS = 90;
// A copy of the books or a receiving file with no phone, nothing waiting and no pairing code in use is kept this long in case a phone pairs again.
const SYNC_RETENTION_IDLE_DAYS = 7;
// Each queued item can hold a 10 MB photo, so the deletes go in small batches.
const SYNC_RETENTION_CHUNK = 100;

/**
 * Delete the phone items, copies of the books and receiving files left behind by companies with no phone; returns [items, snapshots, receivers].
 *
 * Production and sandbox share these tables and only production runs crons, so each environment is purged by its own rows in turn.
 */
function sync_retention_purge(PDO $pdo): array
{
    $noPhone = 'NOT EXISTS (SELECT 1 FROM mobile_sync_devices d
        WHERE d.environment = %1$s.environment AND d.owner_identity_hash = %1$s.owner_identity_hash AND d.company_uid = %1$s.company_uid)';
    $unused = $noPhone . ' AND NOT EXISTS (SELECT 1 FROM mobile_sync_queue q
        WHERE q.environment = %1$s.environment AND q.owner_identity_hash = %1$s.owner_identity_hash AND q.company_uid = %1$s.company_uid)
      AND NOT EXISTS (SELECT 1 FROM mobile_sync_pairings p
        WHERE p.environment = %1$s.environment AND p.owner_identity_hash = %1$s.owner_identity_hash AND p.company_uid = %1$s.company_uid AND p.expires_at > NOW())';

    $purges = [
        ['mobile_sync_queue', 'created_at < NOW() - INTERVAL ' . SYNC_RETENTION_QUEUE_DAYS . ' DAY', $noPhone],
        ['mobile_sync_snapshots', 'updated_at < NOW() - INTERVAL ' . SYNC_RETENTION_IDLE_DAYS . ' DAY', $unused],
        ['mobile_sync_receivers', 'claimed_at < NOW() - INTERVAL ' . SYNC_RETENTION_IDLE_DAYS . ' DAY
            AND (last_pull_at IS NULL OR last_pull_at < NOW() - INTERVAL ' . SYNC_RETENTION_IDLE_DAYS . ' DAY)', $unused],
    ];

    $deleted = [0, 0, 0];
    foreach (['production', 'sandbox'] as $environment) {
        foreach ($purges as $index => [$table, $old, $condition]) {
            $delete = $pdo->prepare(
                "DELETE FROM $table WHERE environment = ? AND $old AND " . sprintf($condition, $table) . ' LIMIT ' . SYNC_RETENTION_CHUNK
            );
            do {
                $delete->execute([$environment]);
                $deleted[$index] += $delete->rowCount();
            } while ($delete->rowCount() === SYNC_RETENTION_CHUNK);
        }
    }
    return $deleted;
}
