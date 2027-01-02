<?php
declare(strict_types=1);

namespace Tests\Unit\Portal;

use PHPUnit\Framework\TestCase;
use RazorpayException;

final class RazorpayLibraryTest extends TestCase
{
    private const ENV_KEYS = [
        'APP_ENV', 'SITE_URL', 'RAZORPAY_ENABLED',
        'RAZORPAY_TEST_CLIENT_ID', 'RAZORPAY_TEST_CLIENT_SECRET', 'RAZORPAY_TEST_WEBHOOK_SECRET',
        'RAZORPAY_LIVE_CLIENT_ID', 'RAZORPAY_LIVE_CLIENT_SECRET', 'RAZORPAY_LIVE_WEBHOOK_SECRET',
    ];

    private array $savedEnv = [];

    protected function setUp(): void
    {
        foreach (self::ENV_KEYS as $key) {
            $this->savedEnv[$key] = $_ENV[$key] ?? null;
        }
        $_ENV['APP_ENV'] = 'sandbox';
        $_ENV['SITE_URL'] = 'https://dev.example.com';
        $_ENV['RAZORPAY_ENABLED'] = 'true';
        $_ENV['RAZORPAY_TEST_CLIENT_ID'] = 'test_client';
        $_ENV['RAZORPAY_TEST_CLIENT_SECRET'] = 'test_secret';
        $_ENV['RAZORPAY_TEST_WEBHOOK_SECRET'] = 'test_webhook_secret';
        $_ENV['RAZORPAY_LIVE_CLIENT_ID'] = 'live_client';
        $_ENV['RAZORPAY_LIVE_CLIENT_SECRET'] = 'live_secret';
        $_ENV['RAZORPAY_LIVE_WEBHOOK_SECRET'] = 'live_webhook_secret';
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
    }

    public function test_mode_and_client_follow_the_site_environment(): void
    {
        $this->assertSame('test', razorpay_mode());
        $this->assertSame('test_client', razorpay_client_id());

        $_ENV['APP_ENV'] = 'production';
        $this->assertSame('live', razorpay_mode());
        $this->assertSame('live_client', razorpay_client_id());
        $this->assertSame('live_webhook_secret', razorpay_webhook_secret());
    }

    public function test_switched_off_unless_enabled_and_given_a_client(): void
    {
        $this->assertTrue(razorpay_configured());

        $_ENV['RAZORPAY_ENABLED'] = 'false';
        $this->assertFalse(razorpay_configured());

        $_ENV['RAZORPAY_ENABLED'] = 'true';
        $_ENV['RAZORPAY_TEST_CLIENT_SECRET'] = '';
        $this->assertFalse(razorpay_configured());

        unset($_ENV['RAZORPAY_ENABLED']);
        $this->assertFalse(razorpay_enabled());
    }

    public function test_authorize_url_asks_for_read_write_with_the_state(): void
    {
        $url = razorpay_authorize_url('abc123');
        $this->assertStringStartsWith('https://auth.razorpay.com/authorize?', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame('test_client', $query['client_id']);
        $this->assertSame('code', $query['response_type']);
        $this->assertSame('read_write', $query['scope']);
        $this->assertSame('abc123', $query['state']);
        $this->assertSame('https://dev.example.com/api/portal/connect/callback/razorpay', $query['redirect_uri']);
    }

    public function test_callback_error_codes_are_normalised(): void
    {
        $this->assertSame('access_denied', razorpay_callback_error_code('access_denied'));
        $this->assertSame('merchant_rejected', razorpay_callback_error_code('merchant _rejected'));
        $this->assertSame('merchant_rejected', razorpay_callback_error_code('MERCHANT_REJECTED'));
        $this->assertSame('failed', razorpay_callback_error_code('server_error'));
        $this->assertSame('failed', razorpay_callback_error_code(''));
    }

    public function test_exchange_code_sends_the_documented_body_and_reads_the_tokens(): void
    {
        $sent = null;
        razorpay_set_transport(function (string $method, string $url, array $headers, ?array $json) use (&$sent) {
            $sent = [$method, $url, $json];
            return ['status' => 200, 'body' => [
                'public_token' => 'rzp_test_oauth_XXXXXXXXXXXXXX',
                'token_type' => 'Bearer',
                'expires_in' => 7862400,
                'access_token' => 'access-1',
                'refresh_token' => 'refresh-1',
                'razorpay_account_id' => 'acc_Dhk2qDbmu6FwZH',
            ]];
        });

        $tokens = razorpay_exchange_code('code-1');

        $this->assertSame('POST', $sent[0]);
        $this->assertSame('https://auth.razorpay.com/token', $sent[1]);
        $this->assertSame('authorization_code', $sent[2]['grant_type']);
        $this->assertSame('code-1', $sent[2]['code']);
        $this->assertSame('test', $sent[2]['mode']);
        $this->assertSame('test_secret', $sent[2]['client_secret']);
        $this->assertSame('acc_Dhk2qDbmu6FwZH', $tokens['razorpay_account_id']);
        $this->assertSame('rzp_test_oauth_XXXXXXXXXXXXXX', $tokens['public_token']);
        $this->assertSame(7862400, $tokens['expires_in']);
    }

    public function test_refresh_needs_no_account_id_in_the_answer(): void
    {
        razorpay_set_transport(fn () => ['status' => 200, 'body' => [
            'public_token' => 'rzp_test_oauth_X', 'token_type' => 'Bearer', 'expires_in' => 7862400,
            'access_token' => 'access-2', 'refresh_token' => 'refresh-2',
        ]]);

        $tokens = razorpay_refresh_tokens('refresh-1');

        $this->assertSame('refresh-2', $tokens['refresh_token']);
        $this->assertNull($tokens['razorpay_account_id']);
    }

    public function test_a_refused_exchange_carries_razorpays_error(): void
    {
        razorpay_set_transport(fn () => ['status' => 400, 'body' => [
            'error' => ['code' => 'BAD_REQUEST_ERROR', 'description' => 'Authorization code has expired'],
        ]]);

        try {
            razorpay_exchange_code('old-code');
            $this->fail('Expected a RazorpayException');
        } catch (RazorpayException $e) {
            $this->assertSame(400, $e->httpStatus);
            $this->assertSame('BAD_REQUEST_ERROR', $e->razorpayCode);
            $this->assertStringContainsString('Authorization code has expired', $e->getMessage());
        }
    }

    public function test_oauth_style_errors_are_read_too(): void
    {
        $e = razorpay_error(['status' => 401, 'body' => ['error' => 'invalid_client', 'error_description' => 'Client authentication failed']], 'Exchange');
        $this->assertSame('invalid_client', $e->razorpayCode);
        $this->assertStringContainsString('Client authentication failed', $e->getMessage());
    }

    public function test_payment_signature_uses_order_then_payment_with_the_client_secret(): void
    {
        $signature = hash_hmac('sha256', 'order_IEIaMR65cu6nz3|pay_IH4NVgf4Dreq1l', 'test_secret');

        $this->assertTrue(razorpay_payment_signature_valid('order_IEIaMR65cu6nz3', 'pay_IH4NVgf4Dreq1l', $signature));
        $this->assertFalse(razorpay_payment_signature_valid('order_OTHER', 'pay_IH4NVgf4Dreq1l', $signature));
        $this->assertFalse(razorpay_payment_signature_valid('order_IEIaMR65cu6nz3', 'pay_IH4NVgf4Dreq1l', ''));

        $_ENV['RAZORPAY_TEST_CLIENT_SECRET'] = '';
        $this->assertFalse(razorpay_payment_signature_valid('order_IEIaMR65cu6nz3', 'pay_IH4NVgf4Dreq1l', $signature));
    }

    public function test_webhook_signature_covers_the_raw_body(): void
    {
        $body = '{"event":"account.app.authorization_revoked","account_id":"acc_Dhk2qDbmu6FwZH","contains":[],"created_at":1678282666}';
        $signature = hash_hmac('sha256', $body, 'test_webhook_secret');

        $this->assertTrue(razorpay_webhook_signature_valid($body, $signature));
        $this->assertFalse(razorpay_webhook_signature_valid($body . ' ', $signature));
        $this->assertFalse(razorpay_webhook_signature_valid($body, ''));
    }

    public function test_a_company_connected_in_test_mode_is_not_connected_on_production(): void
    {
        $company = ['razorpay_account_id' => 'acc_1', 'razorpay_mode' => 'test', 'razorpay_connect_error' => null];
        $this->assertTrue(razorpay_is_connected($company));

        $_ENV['APP_ENV'] = 'production';
        $this->assertFalse(razorpay_is_connected($company));
    }

    public function test_a_sandbox_company_keeps_test_mode_when_a_production_cron_handles_it(): void
    {
        $_ENV['APP_ENV'] = 'production';
        $company = ['environment' => 'sandbox', 'razorpay_account_id' => 'acc_1', 'razorpay_mode' => 'test'];

        $this->assertSame('test', razorpay_company_mode($company));
        $this->assertTrue(razorpay_is_connected($company));
        $this->assertSame('test_client', razorpay_client_id(razorpay_company_mode($company)));
    }

    public function test_status_fields_carry_the_error_only_while_not_connected(): void
    {
        $connected = ['razorpay_account_id' => 'acc_1', 'razorpay_mode' => 'test', 'razorpay_connect_error' => null];
        $this->assertSame(
            ['razorpayConnected' => true, 'razorpayAccountId' => 'acc_1', 'razorpayError' => null],
            razorpay_connected_provider_fields($connected)
        );

        $ended = ['razorpay_account_id' => null, 'razorpay_mode' => null, 'razorpay_connect_error' => 'disconnected'];
        $this->assertSame(
            ['razorpayConnected' => false, 'razorpayAccountId' => null, 'razorpayError' => 'disconnected'],
            razorpay_connected_provider_fields($ended)
        );

        $_ENV['RAZORPAY_ENABLED'] = 'false';
        $this->assertFalse(razorpay_connected_provider_fields($connected)['razorpayConnected']);
    }

    public function test_payment_methods_offer_razorpay_only_when_switched_on_and_connected(): void
    {
        $company = ['stripe_account_id' => null, 'square_merchant_id' => null, 'razorpay_account_id' => 'acc_1', 'razorpay_mode' => 'test'];
        $this->assertSame(['razorpay'], get_available_payment_methods($company));

        $_ENV['RAZORPAY_ENABLED'] = 'false';
        $this->assertSame([], get_available_payment_methods($company));
    }
}
