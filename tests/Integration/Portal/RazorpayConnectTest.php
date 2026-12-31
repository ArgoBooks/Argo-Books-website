<?php
declare(strict_types=1);

namespace Tests\Integration\Portal;

use Tests\Helpers\DatabaseTestCase;

require_once PROJECT_ROOT . '/api/portal/_razorpay_connect.php';

/** Razorpay's redirect back to connect-callback.php, and the owner's disconnect from connect.php. */
final class RazorpayConnectTest extends DatabaseTestCase
{
    private const ENV_KEYS = ['APP_ENV', 'SITE_URL', 'RAZORPAY_ENABLED', 'RAZORPAY_TEST_CLIENT_ID', 'RAZORPAY_TEST_CLIENT_SECRET'];

    private array $savedEnv = [];
    /** @var list<array> Requests sent to Razorpay */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::ENV_KEYS as $key) {
            $this->savedEnv[$key] = $_ENV[$key] ?? null;
        }
        $_ENV['APP_ENV'] = 'sandbox';
        $_ENV['SITE_URL'] = 'https://dev.example.com';
        $_ENV['RAZORPAY_ENABLED'] = 'true';
        $_ENV['RAZORPAY_TEST_CLIENT_ID'] = 'test_client';
        $_ENV['RAZORPAY_TEST_CLIENT_SECRET'] = 'test_secret';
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

    private function razorpayAnswers(array $response): void
    {
        razorpay_set_transport(function (string $method, string $url, array $headers, ?array $json) use ($response): array {
            $this->sent[] = ['method' => $method, 'url' => $url, 'body' => $json];
            return $response;
        });
    }

    private function state(int $companyId, string $provider = 'razorpay', int $minutesLeft = 10): string
    {
        $state = bin2hex(random_bytes(32));
        $this->pdo->prepare(
            'INSERT INTO portal_oauth_states (company_id, provider, state_token, expires_at) VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL ? MINUTE))'
        )->execute([$companyId, $provider, $state, $minutesLeft]);
        return $state;
    }

    private function stateExists(string $state): bool
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM portal_oauth_states WHERE state_token = ?');
        $stmt->execute([$state]);
        return (int) $stmt->fetchColumn() > 0;
    }

    private function company(int $companyId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM portal_companies WHERE id = ?');
        $stmt->execute([$companyId]);
        return $stmt->fetch();
    }

    private function connectedCompany(): int
    {
        $companyId = $this->seedPortalCompany('Razorpay Co');
        razorpay_save_connection($this->pdo, $companyId, [
            'access_token' => 'access-1', 'refresh_token' => 'refresh-1', 'public_token' => 'rzp_test_oauth_XXXXXXXXXXXXXX',
            'expires_in' => 7862400, 'razorpay_account_id' => 'acc_Dhk2qDbmu6FwZH',
        ]);
        return $companyId;
    }

    public function test_a_refusal_is_recorded_for_the_company_that_asked_and_the_state_used_up(): void
    {
        $companyId = $this->seedPortalCompany();
        $state = $this->state($companyId);

        $outcome = razorpay_handle_callback($this->pdo, [
            'state' => $state,
            'error' => 'access_denied',
            'error_description' => 'The resource owner or authorization server denied the request',
        ]);

        $this->assertSame('access_denied', $outcome);
        $this->assertSame('access_denied', $this->company($companyId)['razorpay_connect_error']);
        $this->assertFalse($this->stateExists($state));
    }

    public function test_an_account_not_cleared_for_payments_is_read_with_razorpays_own_spelling(): void
    {
        $companyId = $this->seedPortalCompany();

        $outcome = razorpay_handle_callback($this->pdo, ['state' => $this->state($companyId), 'error' => 'merchant _rejected']);

        $this->assertSame('merchant_rejected', $outcome);
        $this->assertSame('merchant_rejected', $this->company($companyId)['razorpay_connect_error']);
    }

    public function test_a_refusal_with_an_unknown_state_changes_nothing(): void
    {
        $companyId = $this->seedPortalCompany();

        $this->assertSame('expired', razorpay_handle_callback($this->pdo, ['state' => 'not-a-state', 'error' => 'access_denied']));
        $this->assertSame('expired', razorpay_handle_callback($this->pdo, ['error' => 'access_denied']));
        $this->assertNull($this->company($companyId)['razorpay_connect_error']);
    }

    public function test_a_state_issued_for_another_provider_or_out_of_time_is_refused(): void
    {
        $companyId = $this->seedPortalCompany();
        $square = $this->state($companyId, 'square');
        $old = $this->state($companyId, 'razorpay', -1);

        $this->assertSame('expired', razorpay_handle_callback($this->pdo, ['state' => $square, 'code' => 'def502']));
        $this->assertSame('expired', razorpay_handle_callback($this->pdo, ['state' => $old, 'code' => 'def502']));
        $this->assertTrue($this->stateExists($square));
        $this->assertSame([], $this->sent);
    }

    public function test_a_code_is_exchanged_and_the_connection_saved(): void
    {
        $companyId = $this->seedPortalCompany();
        razorpay_set_connect_error($this->pdo, $companyId, 'access_denied');
        $state = $this->state($companyId);
        $this->razorpayAnswers(['status' => 200, 'body' => [
            'public_token' => 'rzp_test_oauth_XXXXXXXXXXXXXX',
            'token_type' => 'Bearer',
            'expires_in' => 7862400,
            'access_token' => 'access-new',
            'refresh_token' => 'refresh-new',
            'razorpay_account_id' => 'acc_Dhk2qDbmu6FwZH',
        ]]);

        $outcome = razorpay_handle_callback($this->pdo, ['code' => 'def50200d844dc80cc44dce2c665d07a374d76802', 'state' => $state]);

        $this->assertSame('connected', $outcome);
        $this->assertCount(1, $this->sent);
        $this->assertSame('https://auth.razorpay.com/token', $this->sent[0]['url']);
        $this->assertSame('authorization_code', $this->sent[0]['body']['grant_type']);
        $this->assertSame('def50200d844dc80cc44dce2c665d07a374d76802', $this->sent[0]['body']['code']);
        $this->assertSame('https://dev.example.com/api/portal/connect/callback/razorpay', $this->sent[0]['body']['redirect_uri']);
        $this->assertSame('test', $this->sent[0]['body']['mode']);

        $row = $this->company($companyId);
        $this->assertSame('acc_Dhk2qDbmu6FwZH', $row['razorpay_account_id']);
        $this->assertSame('rzp_test_oauth_XXXXXXXXXXXXXX', $row['razorpay_public_token']);
        $this->assertSame('access-new', portal_decrypt($row['razorpay_access_token']));
        $this->assertSame('refresh-new', portal_decrypt($row['razorpay_refresh_token']));
        $this->assertSame('test', $row['razorpay_mode']);
        $this->assertNotNull($row['razorpay_token_expires_at']);
        $this->assertNull($row['razorpay_connect_error']);
        $this->assertFalse($this->stateExists($state));
        $this->assertTrue(razorpay_connected_provider_fields($row)['razorpayConnected']);
    }

    public function test_a_failed_exchange_records_failed(): void
    {
        $companyId = $this->seedPortalCompany();
        $state = $this->state($companyId);
        $this->razorpayAnswers(['status' => 400, 'body' => [
            'error' => ['code' => 'BAD_REQUEST_ERROR', 'description' => 'Authorization code has expired'],
        ]]);

        $this->assertSame('failed', razorpay_handle_callback($this->pdo, ['code' => 'old-code', 'state' => $state]));

        $row = $this->company($companyId);
        $this->assertSame('failed', $row['razorpay_connect_error']);
        $this->assertNull($row['razorpay_account_id']);
        $this->assertFalse($this->stateExists($state));
    }

    public function test_a_redirect_with_neither_code_nor_error_records_failed(): void
    {
        $companyId = $this->seedPortalCompany();
        $this->razorpayAnswers(['status' => 500, 'body' => null]);

        $this->assertSame('failed', razorpay_handle_callback($this->pdo, ['state' => $this->state($companyId)]));
        $this->assertSame('failed', $this->company($companyId)['razorpay_connect_error']);
        $this->assertSame([], $this->sent);
    }

    public function test_a_code_arriving_after_razorpay_was_switched_off_is_not_exchanged(): void
    {
        $companyId = $this->seedPortalCompany();
        $state = $this->state($companyId);
        $this->razorpayAnswers(['status' => 500, 'body' => null]);
        $_ENV['RAZORPAY_ENABLED'] = 'false';

        $this->assertSame('failed', razorpay_handle_callback($this->pdo, ['code' => 'def502', 'state' => $state]));
        $this->assertSame([], $this->sent);
    }

    public function test_disconnect_revokes_the_access_token_and_clears_the_connection(): void
    {
        $companyId = $this->connectedCompany();
        $this->razorpayAnswers(['status' => 200, 'body' => ['message' => 'Token Revoked']]);

        razorpay_disconnect($this->pdo, $companyId);

        $this->assertCount(1, $this->sent);
        $this->assertSame('https://auth.razorpay.com/revoke', $this->sent[0]['url']);
        $this->assertSame('access_token', $this->sent[0]['body']['token_type_hint']);
        $this->assertSame('access-1', $this->sent[0]['body']['token']);
        $this->assertSame('test_secret', $this->sent[0]['body']['client_secret']);

        $row = $this->company($companyId);
        $this->assertNull($row['razorpay_account_id']);
        $this->assertNull($row['razorpay_access_token']);
        $this->assertNull($row['razorpay_refresh_token']);
        $this->assertNull($row['razorpay_connect_error'], "the owner's own disconnect leaves no error to show");
    }

    public function test_disconnect_still_clears_when_razorpay_refuses_the_revoke(): void
    {
        $companyId = $this->connectedCompany();
        $this->razorpayAnswers(['status' => 500, 'body' => [
            'error' => ['code' => 'SERVER_ERROR', 'description' => 'The server encountered an error. The  incident has been reported to admins'],
        ]]);

        razorpay_disconnect($this->pdo, $companyId);

        $this->assertCount(1, $this->sent);
        $this->assertNull($this->company($companyId)['razorpay_account_id']);
    }

    public function test_disconnect_while_switched_off_clears_without_asking_razorpay(): void
    {
        $companyId = $this->connectedCompany();
        $this->razorpayAnswers(['status' => 200, 'body' => ['message' => 'Token Revoked']]);
        $_ENV['RAZORPAY_ENABLED'] = 'false';

        razorpay_disconnect($this->pdo, $companyId);

        $this->assertSame([], $this->sent);
        $this->assertNull($this->company($companyId)['razorpay_account_id']);
    }
}
