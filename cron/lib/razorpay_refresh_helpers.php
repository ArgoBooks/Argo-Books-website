<?php
declare(strict_types=1);

// What cron/razorpay_token_refresh.php does, kept apart from the script so tests can run it against the test database.

require_once __DIR__ . '/../../api/portal/_razorpay.php';
require_once __DIR__ . '/run_tracker.php';

/** The counters every run records, so a quiet run shows zeros rather than nothing. */
const RAZORPAY_REFRESH_METRICS = ['companies_due', 'renewed', 'renew_failed', 'disconnected', 'not_connected'];

/** Ids of this environment's companies connected in this site's Razorpay mode whose access token runs out within RAZORPAY_REFRESH_WITHIN_DAYS days or has no expiry recorded, soonest first. */
function razorpay_refresh_due_company_ids(PDO $pdo, ?int $now = null): array
{
    // The cutoff comes from PHP because razorpay_save_connection() writes the expiry with PHP's clock.
    $cutoff = date('Y-m-d H:i:s', ($now ?? time()) + RAZORPAY_REFRESH_WITHIN_DAYS * 86400);
    $stmt = $pdo->prepare(
        "SELECT id FROM portal_companies
         WHERE environment = ? AND razorpay_mode = ?
           AND razorpay_account_id IS NOT NULL AND razorpay_account_id <> ''
           AND razorpay_refresh_token IS NOT NULL AND razorpay_refresh_token <> ''
           AND (razorpay_token_expires_at IS NULL OR razorpay_token_expires_at <= ?)
         ORDER BY razorpay_token_expires_at IS NOT NULL, razorpay_token_expires_at, id"
    );
    $stmt->execute([current_environment(), razorpay_mode(), $cutoff]);
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

/** Renews the tokens of every due company and counts each outcome; returns a note when the run should be marked an error, otherwise null. */
function razorpay_token_refresh_run(PDO $pdo, bool $dryRun = false): ?string
{
    foreach (RAZORPAY_REFRESH_METRICS as $metric) {
        cron_metric_set($metric, 0);
    }

    if (!razorpay_enabled()) {
        cron_metric_set('razorpay_off', 1);
        return null;
    }
    if (!razorpay_configured()) {
        cron_metric_set('keys_missing', 1);
        return null;
    }

    $due = razorpay_refresh_due_company_ids($pdo);
    cron_metric_set('companies_due', count($due));
    if ($dryRun) {
        cron_metric_set('would_renew', count($due));
        return null;
    }

    $metricFor = ['refreshed' => 'renewed', 'failed' => 'renew_failed', 'disconnected' => 'disconnected', 'not_connected' => 'not_connected'];
    $tried = 0;
    $failed = 0;
    foreach ($due as $companyId) {
        try {
            $outcome = razorpay_refresh_company($pdo, $companyId);
        } catch (Throwable $e) {
            error_log("razorpay_token_refresh: company $companyId: " . $e->getMessage());
            $outcome = 'failed';
        }

        cron_metric_incr($metricFor[$outcome] ?? 'renew_failed');
        if ($outcome === 'not_connected') {
            continue;
        }
        $tried++;
        if ($outcome === 'disconnected') {
            error_log("razorpay_token_refresh: company $companyId was disconnected, because Razorpay refused to renew tokens that had already run out.");
        } elseif ($outcome !== 'refreshed') {
            $failed++;
        }
    }

    // One business failing can be Razorpay having a bad moment, but every one failing points at this site's own client keys.
    return $tried > 0 && $failed === $tried
        ? 'Every renewal failed; check RAZORPAY_' . strtoupper(razorpay_mode()) . '_CLIENT_ID and RAZORPAY_' . strtoupper(razorpay_mode()) . '_CLIENT_SECRET in .env.'
        : null;
}
