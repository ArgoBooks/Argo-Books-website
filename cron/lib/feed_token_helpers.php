<?php
declare(strict_types=1);

// What cron/refresh_feed_tokens.php does, kept apart from the script so tests can run it against the test database.

require_once __DIR__ . '/../../api/feeds/lib/feeds.php';
require_once __DIR__ . '/run_tracker.php';

/** The counters every run records, so a quiet run shows zeros rather than nothing. */
const FEED_TOKEN_METRICS = ['refreshed', 'failed', 'revoked', 'expired_pending'];
// A daily run renews each token before it is 7 days old, which is as often as Square asks.
const FEED_TOKEN_SQUARE_RENEW_DAYS = 6;

/**
 * Ids and last renewal of this environment's connected Square rows renewed more than FEED_TOKEN_SQUARE_RENEW_DAYS days ago, oldest first.
 *
 * @return list<array{id: int, token_refreshed_at: ?string}>
 */
function feed_token_square_due(PDO $pdo): array
{
    $stmt = $pdo->prepare(
        "SELECT id, token_refreshed_at FROM feed_connections
         WHERE environment = ? AND provider = 'square' AND status = 'connected'
           AND (token_refreshed_at IS NULL OR token_refreshed_at < DATE_SUB(NOW(), INTERVAL " . FEED_TOKEN_SQUARE_RENEW_DAYS . ' DAY))
         ORDER BY token_refreshed_at IS NOT NULL, token_refreshed_at, id'
    );
    $stmt->execute([current_environment()]);
    return array_map(
        static fn (array $row): array => ['id' => (int) $row['id'], 'token_refreshed_at' => $row['token_refreshed_at']],
        $stmt->fetchAll()
    );
}

/** Expire abandoned sign-ins and renew the Square tokens that are due; returns a note when the run should be marked an error, otherwise null. */
function feed_token_refresh_run(PDO $pdo): ?string
{
    if (!feeds_enabled()) {
        cron_metric_set('skipped', 1);
        return null;
    }
    foreach (FEED_TOKEN_METRICS as $metric) {
        cron_metric_set($metric, 0);
    }

    cron_metric_set('expired_pending', feeds_expire_pending($pdo));

    $tried = 0;
    $failed = 0;
    foreach (feed_token_square_due($pdo) as $due) {
        try {
            $renewal = feeds_refresh($pdo, $due['id'], (string) $due['token_refreshed_at']);
        } catch (Throwable $e) {
            error_log('refresh_feed_tokens: connection ' . $due['id'] . ': ' . $e->getMessage());
            $renewal = ['outcome' => 'failed'];
        }

        if ($renewal['outcome'] === 'current') {
            continue;
        }
        $tried++;
        if ($renewal['outcome'] === 'refreshed') {
            cron_metric_incr('refreshed');
        } elseif ($renewal['outcome'] === 'ended') {
            cron_metric_incr('revoked');
        } else {
            $failed++;
            cron_metric_incr('failed');
        }
    }

    // One renewal failing can be Square having a bad moment, but every one failing points at this site's own application keys.
    if ($tried > 0 && $failed === $tried) {
        $prefix = current_environment() === 'production' ? 'SQUARE_FEED_LIVE_' : 'SQUARE_FEED_SANDBOX_';
        return "Every Square renewal failed; check {$prefix}APP_ID and {$prefix}APP_SECRET in .env.";
    }
    return null;
}
