<?php
declare(strict_types=1);

namespace Tests\Integration\Feeds;

use Tests\Helpers\DatabaseTestCase;

require_once dirname(__DIR__, 3) . '/api/feeds/lib/feeds.php';

final class StatusHandOverTest extends DatabaseTestCase
{
    /**
     * @return array{id: int, poll: string}
     */
    private function seed(string $status, ?string $connectionToken = null, int $ageSeconds = 0, ?string $environment = null): array
    {
        $poll = feeds_new_token('fp_');
        $this->pdo->prepare(
            "INSERT INTO feed_connections (environment, provider, status, poll_token_hash, connection_token_hash, connection_token_enc, created_at)
             VALUES (?, 'square', ?, ?, ?, ?, DATE_SUB(NOW(), INTERVAL ? SECOND))"
        )->execute([
            $environment ?? current_environment(),
            $status,
            hash('sha256', $poll),
            $connectionToken !== null ? hash('sha256', $connectionToken) : null,
            $connectionToken !== null ? portal_encrypt($connectionToken) : null,
            $ageSeconds,
        ]);
        return ['id' => (int) $this->pdo->lastInsertId(), 'poll' => $poll];
    }

    private function pollStatus(string $pollToken): array
    {
        $row = feeds_row_by_poll_token($this->pdo, $pollToken);
        $this->assertNotNull($row, 'the poll token should be found');
        return feeds_poll_status($this->pdo, (int) $row['id']);
    }

    public function testTheConnectionTokenIsHandedOverOnceThenWiped(): void
    {
        $token = feeds_new_token('fc_');
        $seed = $this->seed('connected', $token);

        $this->assertSame(['status' => 'connected', 'connection_token' => $token], $this->pollStatus($seed['poll']));
        $this->assertSame(['status' => 'connected'], $this->pollStatus($seed['poll']));

        $row = feeds_row($this->pdo, $seed['id']);
        $this->assertNull($row['connection_token_enc']);
        $this->assertNotNull($row['connection_token_claimed_at']);
        $this->assertSame($seed['id'], (int) feeds_row_by_connection_token($this->pdo, $token)['id']);
    }

    public function testAConnectionThatEndedLaterStillAnswersConnected(): void
    {
        $seed = $this->seed('revoked', feeds_new_token('fc_'));
        $this->pdo->prepare('UPDATE feed_connections SET connection_token_enc = NULL WHERE id = ?')->execute([$seed['id']]);

        $this->assertSame(['status' => 'connected'], $this->pollStatus($seed['poll']));
    }

    public function testPendingUntilThirtyMinutesThenExpired(): void
    {
        $fresh = $this->seed('pending', null, 60);
        $this->assertSame(['status' => 'pending'], $this->pollStatus($fresh['poll']));

        $old = $this->seed('pending', null, FEEDS_PENDING_SECONDS + 5);
        $this->assertSame(['status' => 'expired'], $this->pollStatus($old['poll']));
        $this->assertSame('expired', feeds_row($this->pdo, $old['id'])['status']);
    }

    public function testDeniedAndCancelledAreReported(): void
    {
        $this->assertSame(['status' => 'denied'], $this->pollStatus($this->seed('denied')['poll']));

        $pending = $this->seed('pending');
        feeds_cancel($this->pdo, $pending['id']);
        $this->assertSame(['status' => 'cancelled'], $this->pollStatus($pending['poll']));
        feeds_cancel($this->pdo, $pending['id']);
        $this->assertSame(['status' => 'cancelled'], $this->pollStatus($pending['poll']));
    }

    public function testCancelLeavesAConnectedRowAlone(): void
    {
        $token = feeds_new_token('fc_');
        $seed = $this->seed('connected', $token);
        feeds_cancel($this->pdo, $seed['id']);

        $this->assertSame(['status' => 'connected', 'connection_token' => $token], $this->pollStatus($seed['poll']));
    }

    public function testUnknownMalformedOrOtherEnvironmentTokensAreNotFound(): void
    {
        $this->assertNull(feeds_row_by_poll_token($this->pdo, feeds_new_token('fp_')));
        $this->assertNull(feeds_row_by_poll_token($this->pdo, 'fp_not-hex'));
        $this->assertNull(feeds_row_by_poll_token($this->pdo, ''));

        $token = feeds_new_token('fc_');
        $seed = $this->seed('connected', $token);
        $this->assertNull(feeds_row_by_poll_token($this->pdo, $token), 'a connection token is not a poll token');
        $this->assertNull(feeds_row_by_connection_token($this->pdo, $seed['poll']), 'a poll token is not a connection token');

        $other = current_environment() === 'production' ? 'sandbox' : 'production';
        $elsewhere = $this->seed('connected', feeds_new_token('fc_'), 0, $other);
        $this->assertNull(feeds_row_by_poll_token($this->pdo, $elsewhere['poll']));
    }

    public function testExpirePendingOnlyTouchesOldPendingRowsHere(): void
    {
        $old = $this->seed('pending', null, FEEDS_PENDING_SECONDS + 60);
        $fresh = $this->seed('pending', null, 60);
        $other = current_environment() === 'production' ? 'sandbox' : 'production';
        $elsewhere = $this->seed('pending', null, FEEDS_PENDING_SECONDS + 60, $other);

        $this->assertGreaterThanOrEqual(1, feeds_expire_pending($this->pdo));
        $this->assertSame('expired', feeds_row($this->pdo, $old['id'])['status']);
        $this->assertSame('pending', feeds_row($this->pdo, $fresh['id'])['status']);
        $stmt = $this->pdo->prepare('SELECT status FROM feed_connections WHERE id = ?');
        $stmt->execute([$elsewhere['id']]);
        $this->assertSame('pending', $stmt->fetchColumn());
    }
}
