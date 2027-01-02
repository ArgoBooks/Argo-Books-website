<?php
declare(strict_types=1);

namespace Tests\Unit\Shopify;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/shopify/lib/config.php';

final class ConfigTest extends TestCase
{
    private const KEYS = ['SHOPIFY_API_KEY', 'SHOPIFY_API_SECRET', 'SHOPIFY_APP_HANDLE', 'SHOPIFY_PARTNER_ID', 'SHOPIFY_PARTNER_TOKEN', 'SHOPIFY_APP_GID'];

    private array $savedEnv = [];

    protected function setUp(): void
    {
        foreach (self::KEYS as $k) {
            $this->savedEnv[$k] = $_ENV[$k] ?? null;
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->savedEnv as $k => $v) {
            if ($v === null) {
                unset($_ENV[$k]);
            } else {
                $_ENV[$k] = $v;
            }
        }
    }

    public function testFrameCspNamesTheShop(): void
    {
        $csp = shopify_frame_csp('maple.myshopify.com');

        $this->assertStringContainsString('frame-ancestors https://maple.myshopify.com https://admin.shopify.com', $csp);
        $this->assertMatchesRegularExpression('/script-src [^;]*https:\/\/cdn\.shopify\.com/', $csp);
    }

    public function testFrameCspRefusesOtherHosts(): void
    {
        foreach (['evil.com', 'maple.myshopify.com.evil.com', '', null] as $domain) {
            $csp = shopify_frame_csp($domain);
            $this->assertStringContainsString("frame-ancestors 'none'", $csp, var_export($domain, true));
            $this->assertStringNotContainsString('evil.com', $csp);
            $this->assertStringNotContainsString('admin.shopify.com', $csp);
        }
    }

    public function testValidShopDomain(): void
    {
        $this->assertTrue(shopify_valid_shop_domain('maple.myshopify.com'));
        $this->assertTrue(shopify_valid_shop_domain('maple-2.myshopify.com'));
        $this->assertTrue(shopify_valid_shop_domain('9lives.myshopify.com'));

        foreach ([
            '',
            'evil.com',
            'maple.myshopify.com.evil.com',
            '-maple.myshopify.com',
            'Maple.myshopify.com',
            'maple.myshopify.com/',
            'https://maple.myshopify.com',
            'map le.myshopify.com',
            'maple.shop.myshopify.com',
            "maple.myshopify.com\n",
            'myshopify.com',
        ] as $bad) {
            $this->assertFalse(shopify_valid_shop_domain($bad), var_export($bad, true));
        }
    }

    public function testConfiguredNeedsKeyAndSecret(): void
    {
        $_ENV['SHOPIFY_API_KEY'] = 'client-id';
        $_ENV['SHOPIFY_API_SECRET'] = 'client-secret';
        $_ENV['SHOPIFY_APP_HANDLE'] = 'argo-books-dev';
        $_ENV['SHOPIFY_PARTNER_ID'] = '123';
        $_ENV['SHOPIFY_PARTNER_TOKEN'] = 'prtapi_x';
        $_ENV['SHOPIFY_APP_GID'] = 'gid://shopify/App/42';
        $this->assertTrue(shopify_configured());
        $this->assertSame([
            'api_key' => 'client-id',
            'api_secret' => 'client-secret',
            'app_handle' => 'argo-books-dev',
            'partner_id' => '123',
            'partner_token' => 'prtapi_x',
            'app_gid' => 'gid://shopify/App/42',
        ], shopify_config());

        $_ENV['SHOPIFY_API_SECRET'] = '';
        $this->assertFalse(shopify_configured());

        $_ENV['SHOPIFY_API_SECRET'] = 'client-secret';
        $_ENV['SHOPIFY_API_KEY'] = '';
        $this->assertFalse(shopify_configured());
    }

    public function testApiVersion(): void
    {
        $this->assertSame('2026-10', SHOPIFY_API_VERSION);
    }
}
