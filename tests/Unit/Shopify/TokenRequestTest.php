<?php
declare(strict_types=1);

namespace Tests\Unit\Shopify;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/shopify/lib/tokens.php';

final class TokenRequestTest extends TestCase
{
    private array $savedEnv = [];

    protected function setUp(): void
    {
        foreach (['SHOPIFY_API_KEY', 'SHOPIFY_API_SECRET'] as $key) {
            $this->savedEnv[$key] = $_ENV[$key] ?? null;
        }
        $_ENV['SHOPIFY_API_KEY'] = 'test-client-id';
        $_ENV['SHOPIFY_API_SECRET'] = 'test-app-secret';
    }

    protected function tearDown(): void
    {
        shopify_http_fake(null);
        foreach ($this->savedEnv as $key => $value) {
            if ($value === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $value;
            }
        }
    }

    public static function refusals(): array
    {
        return [
            'wrong client secret on 401' => [401, 'invalid_client', \ShopifyClientRefused::class],
            'wrong client secret on 400' => [400, 'invalid_client', \ShopifyClientRefused::class],
            'token refused on 401' => [401, 'invalid_token', \ShopifyTokenRevoked::class],
            'refresh token used up' => [400, 'invalid_grant', \ShopifyGrantRefused::class],
            'other refusal' => [400, 'invalid_request', \ShopifyReauthNeeded::class],
        ];
    }

    #[DataProvider('refusals')]
    public function testRefusalIsSortedByWhatShopifyRefused(int $status, string $error, string $expected): void
    {
        shopify_http_fake(static fn (): array => ['status' => $status, 'headers' => [], 'body' => json_encode(['error' => $error])]);

        try {
            shopify_token_request('maple.myshopify.com', ['grant_type' => 'refresh_token', 'refresh_token' => 'shprt_old']);
            $this->fail('the refusal was not raised');
        } catch (\RuntimeException $e) {
            $this->assertInstanceOf($expected, $e);
            if ($expected === \ShopifyReauthNeeded::class) {
                $this->assertNotInstanceOf(\ShopifyGrantRefused::class, $e);
                $this->assertNotInstanceOf(\ShopifyTokenRevoked::class, $e);
            }
        }
    }

    public function testWrongClientSecretIsNotAShopRefusal(): void
    {
        shopify_http_fake(static fn (): array => ['status' => 401, 'headers' => [], 'body' => json_encode(['error' => 'invalid_client'])]);

        try {
            shopify_token_request('maple.myshopify.com', ['grant_type' => 'refresh_token', 'refresh_token' => 'shprt_old']);
            $this->fail('the refusal was not raised');
        } catch (\RuntimeException $e) {
            $this->assertInstanceOf(\ShopifyTokenUnavailable::class, $e);
            $this->assertNotInstanceOf(\ShopifyReauthNeeded::class, $e);
            $this->assertStringContainsString('SHOPIFY_API_SECRET', $e->getMessage());
        }
    }
}
