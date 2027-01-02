<?php
declare(strict_types=1);

namespace Tests\Integration\Feeds;

use FeedsConnectionEnded;
use Tests\Helpers\DatabaseTestCase;

require_once dirname(__DIR__, 3) . '/api/feeds/lib/feeds.php';

/**
 * A sign-in, a read, a renewal and an ending for each provider, against a fake Square and Qonto that answer from a queue.
 */
final class ConnectionFlowTest extends DatabaseTestCase
{
    private const ENV = [
        'SQUARE_FEED_SANDBOX_APP_ID' => 'sandbox-sq0idb-test',
        'SQUARE_FEED_SANDBOX_APP_SECRET' => 'sandbox-sq0csb-test',
        'SQUARE_FEED_LIVE_APP_ID' => 'sq0idp-test',
        'SQUARE_FEED_LIVE_APP_SECRET' => 'sq0csp-test',
        'QONTO_FEED_SANDBOX_CLIENT_ID' => 'qonto-client-test',
        'QONTO_FEED_SANDBOX_CLIENT_SECRET' => 'qonto-secret-test',
        'QONTO_FEED_SANDBOX_STAGING_TOKEN' => 'qonto-staging-test',
        'QONTO_FEED_LIVE_CLIENT_ID' => 'qonto-client-live-test',
        'QONTO_FEED_LIVE_CLIENT_SECRET' => 'qonto-secret-live-test',
    ];

    private array $savedEnv = [];
    /** @var list<array{status: int, raw: string, retry_after?: string}> */
    private array $answers = [];
    /** @var list<array{method: string, url: string, headers: list<string>, body: ?string}> */
    private array $requests = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::ENV as $key => $value) {
            $this->savedEnv[$key] = $_ENV[$key] ?? null;
            $_ENV[$key] = $value;
        }
        $GLOBALS['feeds_transport'] = function (string $method, string $url, array $headers, ?string $body): array {
            $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];
            $this->assertNotEmpty($this->answers, "no answer queued for $method $url");
            return array_shift($this->answers);
        };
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

    private function answer(int $status, array|string $body, ?string $retryAfter = null): void
    {
        $answer = ['status' => $status, 'raw' => is_string($body) ? $body : json_encode($body)];
        if ($retryAfter !== null) {
            $answer['retry_after'] = $retryAfter;
        }
        $this->answers[] = $answer;
    }

    private function stateFrom(string $authorizeUrl): string
    {
        parse_str((string) parse_url($authorizeUrl, PHP_URL_QUERY), $query);
        return (string) $query['state'];
    }

    private function connectedRow(string $pollToken): array
    {
        $status = feeds_poll_status($this->pdo, (int) feeds_row_by_poll_token($this->pdo, $pollToken)['id']);
        $this->assertSame('connected', $status['status']);
        return feeds_row_by_connection_token($this->pdo, $status['connection_token']);
    }

    private function config(string $provider): array
    {
        return feeds_config($provider);
    }

    public function testSquareSignInReadAndRevokedToken(): void
    {
        $start = feeds_start($this->pdo, 'square', null);
        $config = $this->config('square');
        $this->assertSame(1800, $start['expires_in']);
        $this->assertMatchesRegularExpression('/^fp_[0-9a-f]{48}$/', $start['poll_token']);
        $this->assertStringStartsWith($config['authorize_url'] . '?client_id=' . $config['client_id'], $start['authorize_url']);
        $this->assertStringContainsString('scope=MERCHANT_PROFILE_READ%20ORDERS_READ%20PAYMENTS_READ%20PAYOUTS_READ', $start['authorize_url']);
        $this->assertSame(current_environment() === 'production', str_contains($start['authorize_url'], 'session=false'));

        $this->answer(200, ['access_token' => 'EAAA-access-1', 'token_type' => 'bearer', 'expires_at' => gmdate('Y-m-d\TH:i:s\Z', time() + 30 * 86400), 'merchant_id' => 'MLR1', 'refresh_token' => 'EQAA-refresh']);
        $this->answer(200, ['merchant' => ['id' => 'MLR1', 'business_name' => 'Kettle & Crumb Café']]);
        $this->assertTrue(feeds_callback($this->pdo, 'square', ['code' => 'sq0cgb-code', 'state' => $this->stateFrom($start['authorize_url'])]));

        $exchange = json_decode((string) $this->requests[0]['body'], true);
        $this->assertSame(['client_id' => $config['client_id'], 'client_secret' => $config['client_secret'], 'grant_type' => 'authorization_code', 'code' => 'sq0cgb-code'], $exchange);
        $this->assertSame($config['token_url'], $this->requests[0]['url']);

        $row = $this->connectedRow($start['poll_token']);
        $this->assertSame('MLR1', $row['account_id']);
        $this->assertSame('Kettle & Crumb Café', $row['account_name']);
        $this->assertSame('EAAA-access-1', portal_decrypt($row['access_token_enc']));
        $this->assertGreaterThan(29 * 86400, (int) $row['access_seconds_left']);

        // A second load of the callback page finds the row connected and asks Square nothing.
        $this->assertTrue(feeds_callback($this->pdo, 'square', ['code' => 'sq0cgb-code', 'state' => $this->stateFrom($start['authorize_url'])]));
        $this->assertCount(2, $this->requests);

        $this->answer(200, '{}');
        $raw = feeds_read($this->pdo, $row, 'payouts', ['location_id' => 'L1', 'begin_time' => '2026-12-28T08:00:00Z', 'end_time' => '2026-12-29T08:00:00Z']);
        $this->assertSame('{}', $raw);
        $read = end($this->requests);
        $this->assertSame('GET', $read['method']);
        $this->assertStringStartsWith($config['api_base'] . '/v2/payouts?location_id=L1', $read['url']);
        $this->assertContains('Square-Version: ' . FEEDS_SQUARE_VERSION, $read['headers']);
        $this->assertContains('Authorization: Bearer EAAA-access-1', $read['headers']);
        $this->assertContains('User-Agent: ' . FEEDS_USER_AGENT, $read['headers']);
        $this->assertNotNull(feeds_row($this->pdo, (int) $row['id'])['last_read_at']);

        // Square refuses the token, then refuses the renewal: the business removed Argo Books.
        $this->answer(401, ['errors' => [['category' => 'AUTHENTICATION_ERROR', 'code' => 'ACCESS_TOKEN_REVOKED', 'detail' => 'revoked']]]);
        $this->answer(401, ['errors' => [['category' => 'AUTHENTICATION_ERROR', 'code' => 'UNAUTHORIZED', 'detail' => 'revoked']]]);
        try {
            feeds_read($this->pdo, feeds_row($this->pdo, (int) $row['id']), 'merchant', []);
            $this->fail('the read should end the connection');
        } catch (FeedsConnectionEnded $e) {
            $this->assertSame('revoked', $e->reason);
        }
        $ended = feeds_row($this->pdo, (int) $row['id']);
        $this->assertSame('revoked', $ended['status']);
        $this->assertNull($ended['access_token_enc']);
        $this->assertNull($ended['refresh_token_enc']);
    }

    public function testSquareRenewalRefusedWhileTheTokenStillWorksKeepsTheConnection(): void
    {
        $row = $this->squareConnection('MLR2');
        $this->answer(401, ['errors' => [['code' => 'UNAUTHORIZED', 'detail' => 'bad client secret']]]);
        $this->answer(200, ['merchant' => ['id' => 'MLR2']]);

        $renewal = feeds_refresh($this->pdo, (int) $row['id'], (string) $row['token_refreshed_at']);
        $this->assertSame('failed', $renewal['outcome']);
        $this->assertSame('connected', feeds_row($this->pdo, (int) $row['id'])['status']);

        $this->answer(200, ['access_token' => 'EAAA-access-2', 'expires_at' => gmdate('Y-m-d\TH:i:s\Z', time() + 30 * 86400), 'merchant_id' => 'MLR2', 'refresh_token' => 'EQAA-refresh']);
        $renewal = feeds_refresh($this->pdo, (int) $row['id'], (string) $row['token_refreshed_at']);
        $this->assertSame('refreshed', $renewal['outcome']);
        $this->assertSame('EAAA-access-2', portal_decrypt(feeds_row($this->pdo, (int) $row['id'])['access_token_enc']));
    }

    public function testSquareWebhookEndsEveryConnectionOfTheMerchant(): void
    {
        $first = $this->squareConnection('MLR3');
        $second = $this->squareConnection('MLR3');
        $other = $this->squareConnection('MLR4');

        $this->assertSame(2, feeds_square_revoked($this->pdo, 'MLR3', time()));
        $this->assertSame('revoked', feeds_row($this->pdo, (int) $first['id'])['status']);
        $this->assertSame('revoked', feeds_row($this->pdo, (int) $second['id'])['status']);
        $this->assertSame('connected', feeds_row($this->pdo, (int) $other['id'])['status']);
    }

    public function testALateSquareWebhookLeavesAConnectionMadeAfterTheRemoval(): void
    {
        $old = $this->squareConnection('MLR6');
        $this->pdo->prepare('UPDATE feed_connections SET created_at = DATE_SUB(NOW(), INTERVAL 2 HOUR) WHERE id = ?')->execute([$old['id']]);
        $new = $this->squareConnection('MLR6');

        $this->assertSame(1, feeds_square_revoked($this->pdo, 'MLR6', time() - 3600));
        $this->assertSame('revoked', feeds_row($this->pdo, (int) $old['id'])['status']);
        $this->assertSame('connected', feeds_row($this->pdo, (int) $new['id'])['status']);
    }

    public function testSquareDisconnectRevokesOnlyItsOwnTokenWhileAnotherCompanyUsesTheAccount(): void
    {
        $first = $this->squareConnection('MLR5');
        $second = $this->squareConnection('MLR5');

        $this->answer(200, '{}');
        feeds_disconnect($this->pdo, $first);
        $revoke = json_decode((string) end($this->requests)['body'], true);
        $this->assertTrue($revoke['revoke_only_access_token']);
        $this->assertContains('Authorization: Client ' . $this->config('square')['client_secret'], end($this->requests)['headers']);
        $this->assertSame('disconnected', feeds_row($this->pdo, (int) $first['id'])['status']);

        // The last one revokes the whole authorization, and a provider failure still ends the row.
        $this->answer(500, ['errors' => [['detail' => 'Square is down']]]);
        feeds_disconnect($this->pdo, $second);
        $this->assertArrayNotHasKey('revoke_only_access_token', json_decode((string) end($this->requests)['body'], true));
        $this->assertSame('disconnected', feeds_row($this->pdo, (int) $second['id'])['status']);
    }

    public function testDeclinedSignInIsDenied(): void
    {
        $start = feeds_start($this->pdo, 'square', hash('sha256', 'device-1'));
        $this->assertFalse(feeds_callback($this->pdo, 'square', ['error' => 'access_denied', 'error_description' => 'user_denied', 'state' => $this->stateFrom($start['authorize_url'])]));
        $this->assertSame([], $this->requests);

        $row = feeds_row_by_poll_token($this->pdo, $start['poll_token']);
        $this->assertSame('denied', $row['status']);
        $this->assertSame('access_denied', $row['error_code']);
        $this->assertSame(['status' => 'denied'], feeds_poll_status($this->pdo, (int) $row['id']));
    }

    public function testCallbackWithAnotherProvidersStateFails(): void
    {
        $start = feeds_start($this->pdo, 'square', null);
        $this->assertFalse(feeds_callback($this->pdo, 'qonto', ['code' => 'c', 'state' => $this->stateFrom($start['authorize_url'])]));
        $this->assertFalse(feeds_callback($this->pdo, 'square', ['code' => 'c', 'state' => 'not-a-state']));
        $this->assertSame([], $this->requests);
    }

    public function testQontoSignInSubscribesTheRevocationWebhookAndExpiresOnInvalidGrant(): void
    {
        $start = feeds_start($this->pdo, 'qonto', null);
        $config = $this->config('qonto');
        parse_str((string) parse_url($start['authorize_url'], PHP_URL_QUERY), $query);
        $this->assertStringStartsWith($config['authorize_url'] . '?', $start['authorize_url']);
        $this->assertSame(feeds_redirect_uri('qonto'), $query['redirect_uri']);
        $this->assertSame('code', $query['response_type']);
        $this->assertSame('organization.read offline_access webhook', $query['scope']);

        $this->answer(200, ['access_token' => 'qonto-access-1', 'expires_in' => 3600, 'refresh_token' => 'qonto-refresh-1', 'scope' => 'organization.read offline_access webhook', 'token_type' => 'bearer']);
        $this->answer(200, ['organization' => ['id' => 'org-1', 'name' => 'Maison Corbel', 'bank_accounts' => []]]);
        $this->answer(201, ['id' => 'sub-1', 'organization_id' => 'org-1', 'callback_url' => site_url('/webhooks/qonto-feed.php'), 'types' => ['v1/consent-revocations']]);
        $this->assertTrue(feeds_callback($this->pdo, 'qonto', ['code' => 'qonto-code', 'state' => $query['state'], 'scope' => 'organization.read']));

        [$exchange, $organization, $subscribe] = $this->requests;
        parse_str((string) $exchange['body'], $form);
        $this->assertSame($config['token_url'], $exchange['url']);
        $this->assertSame(['client_id' => $config['client_id'], 'client_secret' => $config['client_secret'], 'grant_type' => 'authorization_code', 'code' => 'qonto-code', 'redirect_uri' => feeds_redirect_uri('qonto')], $form);
        $this->assertContains('Content-Type: application/x-www-form-urlencoded', $exchange['headers']);
        if ($config['staging_token'] !== '') {
            $this->assertContains('X-Qonto-Staging-Token: ' . $config['staging_token'], $exchange['headers']);
        }
        $this->assertSame($config['api_base'] . '/v2/organization', $organization['url']);
        $this->assertSame($config['api_base'] . '/v2/webhook_subscriptions', $subscribe['url']);
        $subscription = json_decode((string) $subscribe['body'], true);
        $this->assertSame(['v1/consent-revocations'], $subscription['types']);
        $this->assertSame(site_url('/webhooks/qonto-feed.php'), $subscription['callback_url']);

        $row = $this->connectedRow($start['poll_token']);
        $this->assertSame('org-1', $row['account_id']);
        $this->assertSame('sub-1', $row['provider_webhook_id']);
        $this->assertSame($subscription['secret'], portal_decrypt($row['webhook_secret_enc']));
        $this->assertGreaterThan(89 * 86400, (int) $row['refresh_seconds_left']);

        // The webhook finds the connection by its subscription and checks the signature with its own secret.
        $found = feeds_row_by_qonto_subscription($this->pdo, 'sub-1');
        $body = '{"id":"evt-1","subscription_id":"sub-1","type":"v1/consent-revocations","data":{"client_id":"' . $config['client_id'] . '"}}';
        $sentAt = (string) time();
        $header = 't=' . $sentAt . ',v1=' . hash_hmac('sha256', $sentAt . '.' . $body, $subscription['secret']);
        $this->assertTrue(feeds_qonto_signature_valid($header, $body, portal_decrypt($found['webhook_secret_enc'])));

        // An access token past its hour is renewed before the read; Qonto refusing with invalid_grant ends the connection as expired.
        $this->pdo->prepare('UPDATE feed_connections SET access_expires_at = NOW() WHERE id = ?')->execute([(int) $row['id']]);
        $this->answer(400, ['error' => 'invalid_grant', 'error_description' => 'The refresh token is invalid.']);
        try {
            feeds_read($this->pdo, feeds_row($this->pdo, (int) $row['id']), 'organization', []);
            $this->fail('the read should end the connection');
        } catch (FeedsConnectionEnded $e) {
            $this->assertSame('expired', $e->reason);
        }
        parse_str((string) end($this->requests)['body'], $refresh);
        $this->assertSame(['client_id' => $config['client_id'], 'client_secret' => $config['client_secret'], 'grant_type' => 'refresh_token', 'refresh_token' => 'qonto-refresh-1'], $refresh);
        $ended = feeds_row($this->pdo, (int) $row['id']);
        $this->assertSame('expired', $ended['status']);
        $this->assertNull($ended['webhook_secret_enc']);
    }

    public function testQontoRenewsBeforeReadingAndStoresTheNewRefreshToken(): void
    {
        $start = feeds_start($this->pdo, 'qonto', null);
        $this->answer(200, ['access_token' => 'qonto-access-1', 'expires_in' => 3600, 'refresh_token' => 'qonto-refresh-1', 'scope' => FEEDS_QONTO_SCOPES]);
        $this->answer(200, ['organization' => ['id' => 'org-2', 'legal_name' => 'Maison Corbel SAS']]);
        $this->answer(403, ['errors' => [['code' => 'forbidden', 'detail' => 'insufficient scopes']]]);
        $this->assertTrue(feeds_callback($this->pdo, 'qonto', ['code' => 'c', 'state' => $this->stateFrom($start['authorize_url'])]));
        $row = $this->connectedRow($start['poll_token']);
        $this->assertNull($row['provider_webhook_id'], 'a refused subscription leaves the connection working without one');
        $this->assertSame('Maison Corbel SAS', $row['account_name']);

        $this->pdo->prepare('UPDATE feed_connections SET access_expires_at = DATE_ADD(NOW(), INTERVAL 60 SECOND) WHERE id = ?')->execute([(int) $row['id']]);
        $this->answer(200, ['access_token' => 'qonto-access-2', 'expires_in' => 3600, 'refresh_token' => 'qonto-refresh-2', 'scope' => FEEDS_QONTO_SCOPES]);
        $this->answer(200, '{"transactions":[],"meta":{"current_page":1,"next_page":null}}');
        $raw = feeds_read($this->pdo, feeds_row($this->pdo, (int) $row['id']), 'transactions', ['bank_account_id' => 'acc-1', 'updated_at_from' => '2026-12-01T00:00:00Z']);
        $this->assertSame('{"transactions":[],"meta":{"current_page":1,"next_page":null}}', $raw);
        $this->assertContains('Authorization: Bearer qonto-access-2', end($this->requests)['headers']);

        $renewed = feeds_row($this->pdo, (int) $row['id']);
        $this->assertSame('qonto-refresh-2', portal_decrypt($renewed['refresh_token_enc']));
        $this->assertGreaterThan(3000, (int) $renewed['access_seconds_left']);
    }

    public function testProviderErrorsKeepTheirStatusAndRetryAfter(): void
    {
        $row = $this->squareConnection('MLR6');
        $this->answer(429, ['errors' => [['code' => 'RATE_LIMITED', 'detail' => 'slow down']]], '7');
        try {
            feeds_read($this->pdo, $row, 'locations', []);
            $this->fail('the read should fail');
        } catch (\FeedsProviderError $e) {
            $this->assertSame(429, $e->httpStatus);
            $this->assertSame('7', $e->retryAfter);
        }

        $this->answer(404, ['errors' => [['code' => 'NOT_FOUND', 'detail' => 'Location not found.']]]);
        try {
            feeds_read($this->pdo, $row, 'locations', []);
            $this->fail('the read should fail');
        } catch (\FeedsProviderError $e) {
            $this->assertSame(404, $e->httpStatus);
            $this->assertSame('Location not found.', $e->detail);
        }
        $this->assertSame('connected', feeds_row($this->pdo, (int) $row['id'])['status']);
    }

    /** A connected Square row for the merchant, signed in through the fake. */
    private function squareConnection(string $merchantId): array
    {
        $start = feeds_start($this->pdo, 'square', null);
        $this->answer(200, ['access_token' => 'EAAA-' . $merchantId, 'expires_at' => gmdate('Y-m-d\TH:i:s\Z', time() + 30 * 86400), 'merchant_id' => $merchantId, 'refresh_token' => 'EQAA-' . $merchantId]);
        $this->answer(200, ['merchant' => ['id' => $merchantId, 'business_name' => 'Shop ' . $merchantId]]);
        $this->assertTrue(feeds_callback($this->pdo, 'square', ['code' => 'c', 'state' => $this->stateFrom($start['authorize_url'])]));
        return $this->connectedRow($start['poll_token']);
    }
}
