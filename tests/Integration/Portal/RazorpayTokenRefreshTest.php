<?php
declare(strict_types=1);

namespace Tests\Integration\Portal;

use Tests\Helpers\DatabaseTestCase;

require_once PROJECT_ROOT . '/cron/lib/razorpay_refresh_helpers.php';

/** cron/razorpay_token_refresh.php: which businesses it renews, and what each answer from Razorpay does to the connection. */
final class RazorpayTokenRefreshTest extends DatabaseTestCase
{
    private const ENV_KEYS = ['APP_ENV', 'RAZORPAY_ENABLED', 'RAZORPAY_TEST_CLIENT_ID', 'RAZORPAY_TEST_CLIENT_SECRET'];

    private array $savedEnv = [];
    /** @var list<array> Bodies sent to Razorpay */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::ENV_KEYS as $key) {
            $this->savedEnv[$key] = $_ENV[$key] ?? null;
        }
        $_ENV['APP_ENV'] = 'sandbox';
        $_ENV['RAZORPAY_ENABLED'] = 'true';
        $_ENV['RAZORPAY_TEST_CLIENT_ID'] = 'test_client';
        $_ENV['RAZORPAY_TEST_CLIENT_SECRET'] = 'test_secret';
        $GLOBALS['_cron_metrics'] = [];

        // The run reads every connected company in the environment, so only this test's companies stay connected inside its transaction.
        $this->pdo->prepare('UPDATE portal_companies SET razorpay_account_id = NULL WHERE environment = ? AND razorpay_account_id IS NOT NULL')
            ->execute(['sandbox']);
    }

    protected function tearDown(): void
    {
        razorpay_set_transport(null);
        foreach ($this->savedEnv as $key => $value) {
            if ($value === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $value;
            }
        }
        parent::tearDown();
    }

    private function connectedCompany(string $refreshToken, ?int $expiresInDays, string $mode = 'test', string $environment = 'sandbox'): int
    {
        $companyId = $this->seedPortalCompany('Razorpay Co ' . $refreshToken);
        $expiresAt = $expiresInDays === null ? null : date('Y-m-d H:i:s', time() + $expiresInDays * 86400);
        $this->pdo->prepare(
            'UPDATE portal_companies
             SET environment = ?, razorpay_account_id = ?, razorpay_public_token = ?, razorpay_access_token = ?,
                 razorpay_refresh_token = ?, razorpay_token_expires_at = ?, razorpay_mode = ?
             WHERE id = ?'
        )->execute([
            $environment, 'acc_Dhk2qDbmu6FwZH', 'rzp_test_oauth_XXXXXXXXXXXXXX', portal_encrypt('access-old'),
            portal_encrypt($refreshToken), $expiresAt, $mode, $companyId,
        ]);
        return $companyId;
    }

    /** Answers each token refresh by the refresh token it carries, with Razorpay's documented responses. */
    private function razorpayAnswers(array $answers): void
    {
        razorpay_set_transport(function (string $method, string $url, array $headers, ?array $json) use ($answers): array {
            $this->sent[] = ['method' => $method, 'url' => $url, 'body' => $json];
            return $answers[$json['refresh_token'] ?? ''] ?? $this->serverError();
        });
    }

    private function renewed(string $newRefreshToken): array
    {
        return ['status' => 200, 'body' => [
            'public_token' => 'rzp_test_oauth_XXXXXXXXXXXXXX',
            'token_type' => 'Bearer',
            'expires_in' => 7862400,
            'access_token' => 'access-' . $newRefreshToken,
            'refresh_token' => $newRefreshToken,
        ]];
    }

    /** "Token has been revoked" is one of the refresh token errors listed in razorpay-oauth-errors.txt. */
    private function refused(): array
    {
        return ['status' => 400, 'body' => ['error' => ['code' => 'BAD_REQUEST_ERROR', 'description' => 'Token has been revoked']]];
    }

    private function serverError(): array
    {
        return ['status' => 500, 'body' => ['error' => ['code' => 'SERVER_ERROR', 'description' => 'The server encountered an error. The  incident has been reported to admins']]];
    }

    private function company(int $companyId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM portal_companies WHERE id = ?');
        $stmt->execute([$companyId]);
        return $stmt->fetch();
    }

    private function metric(string $key): int
    {
        return (int) ($GLOBALS['_cron_metrics'][$key] ?? 0);
    }

    public function test_only_this_environments_companies_due_in_this_mode_are_selected(): void
    {
        $soon = $this->connectedCompany('soon', 3);
        $edge = $this->connectedCompany('edge', 14);
        $ranOut = $this->connectedCompany('ran-out', -1);
        $noExpiry = $this->connectedCompany('no-expiry', null);
        $later = $this->connectedCompany('later', 16);
        $farOff = $this->connectedCompany('far-off', 80);
        $liveMode = $this->connectedCompany('live-mode', 3, 'live');
        $production = $this->connectedCompany('production', 3, 'test', 'production');
        $neverConnected = $this->seedPortalCompany('No Razorpay');

        $due = razorpay_refresh_due_company_ids($this->pdo);

        $this->assertEqualsCanonicalizing([$soon, $edge, $ranOut, $noExpiry], $due);
        foreach ([$later, $farOff, $liveMode, $production, $neverConnected] as $notDue) {
            $this->assertNotContains($notDue, $due);
        }
        $this->assertSame($noExpiry, $due[0], 'a token with no expiry recorded goes first');
        $this->assertSame($ranOut, $due[1], 'then the soonest to run out');
    }

    public function test_a_company_without_a_refresh_token_is_not_selected(): void
    {
        $companyId = $this->connectedCompany('gone', 3);
        $this->pdo->prepare('UPDATE portal_companies SET razorpay_refresh_token = NULL WHERE id = ?')->execute([$companyId]);

        $this->assertNotContains($companyId, razorpay_refresh_due_company_ids($this->pdo));
    }

    public function test_a_due_company_is_renewed_and_its_new_tokens_saved(): void
    {
        $companyId = $this->connectedCompany('refresh-old', 5);
        $notDue = $this->connectedCompany('not-due', 60);
        $this->razorpayAnswers(['refresh-old' => $this->renewed('refresh-new')]);

        $note = razorpay_token_refresh_run($this->pdo);

        $this->assertNull($note);
        $this->assertSame(1, $this->metric('companies_due'));
        $this->assertSame(1, $this->metric('renewed'));
        $this->assertSame(0, $this->metric('renew_failed'));
        $this->assertCount(1, $this->sent, 'only the due company is renewed');
        $this->assertSame('POST', $this->sent[0]['method']);
        $this->assertSame('https://auth.razorpay.com/token', $this->sent[0]['url']);
        $this->assertSame('refresh_token', $this->sent[0]['body']['grant_type']);
        $this->assertSame('test_client', $this->sent[0]['body']['client_id']);
        $this->assertSame('test_secret', $this->sent[0]['body']['client_secret']);

        $row = $this->company($companyId);
        $this->assertSame('refresh-new', portal_decrypt($row['razorpay_refresh_token']));
        $this->assertSame('access-refresh-new', portal_decrypt($row['razorpay_access_token']));
        $this->assertSame('acc_Dhk2qDbmu6FwZH', $row['razorpay_account_id']);
        $this->assertGreaterThan(time() + 90 * 86400, strtotime($row['razorpay_token_expires_at']));
        $this->assertNull($row['razorpay_connect_error']);
        $this->assertSame('not-due', portal_decrypt($this->company($notDue)['razorpay_refresh_token']));
    }

    public function test_a_refused_renewal_while_the_token_still_works_keeps_the_connection(): void
    {
        $companyId = $this->connectedCompany('refresh-refused', 5);
        $this->razorpayAnswers(['refresh-refused' => $this->refused()]);

        $note = razorpay_token_refresh_run($this->pdo);

        $this->assertSame(1, $this->metric('renew_failed'));
        $this->assertSame(0, $this->metric('disconnected'));
        $this->assertStringContainsString('Every renewal failed', (string) $note);
        $this->assertStringContainsString('RAZORPAY_TEST_CLIENT_SECRET', (string) $note);

        $row = $this->company($companyId);
        $this->assertSame('acc_Dhk2qDbmu6FwZH', $row['razorpay_account_id']);
        $this->assertSame('refresh-refused', portal_decrypt($row['razorpay_refresh_token']));
        $this->assertNull($row['razorpay_connect_error']);
    }

    public function test_a_server_error_after_the_token_ran_out_keeps_the_connection(): void
    {
        $companyId = $this->connectedCompany('refresh-busy', -1);
        $this->razorpayAnswers([]);

        razorpay_token_refresh_run($this->pdo);

        $this->assertSame(1, $this->metric('renew_failed'));
        $this->assertSame(0, $this->metric('disconnected'));
        $this->assertSame('acc_Dhk2qDbmu6FwZH', $this->company($companyId)['razorpay_account_id']);
    }

    public function test_a_refusal_after_the_token_ran_out_disconnects_the_company(): void
    {
        $companyId = $this->connectedCompany('refresh-ended', -1);
        $this->razorpayAnswers(['refresh-ended' => $this->refused()]);

        $note = razorpay_token_refresh_run($this->pdo);

        $this->assertNull($note, 'a business Razorpay has ended is not a fault in the run');
        $this->assertSame(1, $this->metric('disconnected'));
        $this->assertSame(0, $this->metric('renew_failed'));

        $row = $this->company($companyId);
        $this->assertNull($row['razorpay_account_id']);
        $this->assertNull($row['razorpay_access_token']);
        $this->assertNull($row['razorpay_refresh_token']);
        $this->assertNull($row['razorpay_mode']);
        $this->assertSame('disconnected', $row['razorpay_connect_error']);
        $this->assertSame(
            ['razorpayConnected' => false, 'razorpayAccountId' => null, 'razorpayError' => 'disconnected'],
            razorpay_connected_provider_fields($row)
        );
    }

    public function test_one_failure_does_not_stop_the_others_or_fail_the_run(): void
    {
        $failing = $this->connectedCompany('refresh-a', 2);
        $working = $this->connectedCompany('refresh-b', 4);
        $this->razorpayAnswers(['refresh-a' => $this->serverError(), 'refresh-b' => $this->renewed('refresh-b2')]);

        $note = razorpay_token_refresh_run($this->pdo);

        $this->assertNull($note);
        $this->assertSame(2, $this->metric('companies_due'));
        $this->assertSame(1, $this->metric('renewed'));
        $this->assertSame(1, $this->metric('renew_failed'));
        $this->assertSame('refresh-a', portal_decrypt($this->company($failing)['razorpay_refresh_token']));
        $this->assertSame('refresh-b2', portal_decrypt($this->company($working)['razorpay_refresh_token']));
    }

    public function test_nothing_is_asked_while_razorpay_is_switched_off(): void
    {
        $companyId = $this->connectedCompany('refresh-off', 2);
        $this->razorpayAnswers(['refresh-off' => $this->renewed('refresh-should-not')]);
        $_ENV['RAZORPAY_ENABLED'] = 'false';

        $note = razorpay_token_refresh_run($this->pdo);

        $this->assertNull($note);
        $this->assertSame(1, $this->metric('razorpay_off'));
        $this->assertSame(0, $this->metric('companies_due'));
        $this->assertSame([], $this->sent);
        $this->assertSame('refresh-off', portal_decrypt($this->company($companyId)['razorpay_refresh_token']));
    }

    public function test_nothing_is_asked_without_client_keys(): void
    {
        $this->connectedCompany('refresh-nokeys', 2);
        $this->razorpayAnswers([]);
        $_ENV['RAZORPAY_TEST_CLIENT_SECRET'] = '';

        $this->assertNull(razorpay_token_refresh_run($this->pdo));
        $this->assertSame(1, $this->metric('keys_missing'));
        $this->assertSame(0, $this->metric('razorpay_off'));
        $this->assertSame([], $this->sent);
    }

    public function test_a_dry_run_counts_without_asking_razorpay(): void
    {
        $companyId = $this->connectedCompany('refresh-dry', 2);
        $this->razorpayAnswers([]);

        $this->assertNull(razorpay_token_refresh_run($this->pdo, true));
        $this->assertSame(1, $this->metric('companies_due'));
        $this->assertSame(1, $this->metric('would_renew'));
        $this->assertSame(0, $this->metric('renewed'));
        $this->assertSame([], $this->sent);
        $this->assertSame('refresh-dry', portal_decrypt($this->company($companyId)['razorpay_refresh_token']));
    }
}
