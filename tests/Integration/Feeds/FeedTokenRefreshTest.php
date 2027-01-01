<?php
declare(strict_types=1);

namespace Tests\Integration\Feeds;

use Tests\Helpers\DatabaseTestCase;

require_once dirname(__DIR__, 3) . '/cron/lib/feed_token_helpers.php';

/** cron/refresh_feed_tokens.php: which Square connections it renews, and what it records. */
final class FeedTokenRefreshTest extends DatabaseTestCase
{
    private const ENV_KEYS = ['FEEDS_ENABLED', 'SQUARE_FEED_SANDBOX_APP_ID', 'SQUARE_FEED_SANDBOX_APP_SECRET', 'SQUARE_FEED_LIVE_APP_ID', 'SQUARE_FEED_LIVE_APP_SECRET'];

    private array $savedEnv = [];
    /** @var array<string, array{status: int, raw: string}> Square's answer to each refresh token */
    private array $answers = [];
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::ENV_KEYS as $key) {
            $this->savedEnv[$key] = $_ENV[$key] ?? null;
            $_ENV[$key] = $key === 'FEEDS_ENABLED' ? 'true' : 'test-' . strtolower($key);
        }
        $GLOBALS['_cron_metrics'] = [];
        $GLOBALS['feeds_transport'] = function (string $method, string $url, array $headers, ?string $body): array {
            $json = json_decode((string) $body, true) ?? [];
            $this->sent[] = ['url' => $url, 'body' => $json];
            return $this->answers[$json['refresh_token'] ?? ''] ?? ['status' => 500, 'raw' => '{"errors":[{"detail":"unexpected"}]}'];
        };

        // The run reads every connected row in the environment, so only this test's rows stay connected inside its transaction.
        $this->pdo->prepare("UPDATE feed_connections SET status = 'disconnected' WHERE environment = ? AND status IN ('connected', 'pending')")
            ->execute([current_environment()]);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['feeds_transport']);
        foreach ($this->savedEnv as $key => $value) {
            if ($value === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $value;
            }
        }
        parent::tearDown();
    }

    private function squareRow(string $refreshToken, int $renewedDaysAgo): int
    {
        $this->pdo->prepare(
            "INSERT INTO feed_connections
             (environment, provider, status, poll_token_hash, connection_token_hash, access_token_enc, refresh_token_enc,
              access_expires_at, token_refreshed_at, account_id)
             VALUES (?, 'square', 'connected', ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? DAY), DATE_SUB(NOW(), INTERVAL ? DAY), 'MLR-CRON')"
        )->execute([
            current_environment(),
            hash('sha256', feeds_new_token('fp_')),
            hash('sha256', feeds_new_token('fc_')),
            portal_encrypt('access-' . $refreshToken),
            portal_encrypt($refreshToken),
            30 - $renewedDaysAgo,
            $renewedDaysAgo,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    private function renews(string $refreshToken): void
    {
        $this->answers[$refreshToken] = ['status' => 200, 'raw' => json_encode([
            'access_token' => 'access-new-' . $refreshToken,
            'token_type' => 'bearer',
            'expires_at' => gmdate('Y-m-d\TH:i:s\Z', time() + 30 * 86400),
            'merchant_id' => 'MLR-CRON',
            'refresh_token' => $refreshToken,
        ])];
    }

    public function testRenewsTokensOlderThanSixDaysAndExpiresAbandonedSignIns(): void
    {
        $due = $this->squareRow('refresh-due', 7);
        $recent = $this->squareRow('refresh-recent', 1);
        $this->renews('refresh-due');
        $this->pdo->prepare(
            "INSERT INTO feed_connections (environment, provider, status, poll_token_hash, created_at)
             VALUES (?, 'qonto', 'pending', ?, DATE_SUB(NOW(), INTERVAL 40 MINUTE))"
        )->execute([current_environment(), hash('sha256', feeds_new_token('fp_'))]);

        $this->assertNull(feed_token_refresh_run($this->pdo));

        $this->assertSame(['refreshed' => 1, 'failed' => 0, 'revoked' => 0, 'expired_pending' => 1], $GLOBALS['_cron_metrics']);
        $this->assertCount(1, $this->sent);
        $this->assertSame('refresh_token', $this->sent[0]['body']['grant_type']);
        $this->assertSame('access-new-refresh-due', portal_decrypt(feeds_row($this->pdo, $due)['access_token_enc']));
        $this->assertSame('access-refresh-recent', portal_decrypt(feeds_row($this->pdo, $recent)['access_token_enc']));
    }

    public function testEveryRenewalFailingMarksTheRunAnError(): void
    {
        $this->squareRow('refresh-a', 8);
        $this->squareRow('refresh-b', 9);

        $note = feed_token_refresh_run($this->pdo);

        $this->assertNotNull($note);
        $this->assertStringContainsString('APP_SECRET', $note);
        $this->assertSame(2, $GLOBALS['_cron_metrics']['failed']);
    }

    public function testDoesNothingWhileFeedsAreOff(): void
    {
        $_ENV['FEEDS_ENABLED'] = 'false';
        $this->squareRow('refresh-off', 8);

        $this->assertNull(feed_token_refresh_run($this->pdo));

        $this->assertSame(['skipped' => 1], $GLOBALS['_cron_metrics']);
        $this->assertSame([], $this->sent);
    }
}
