<?php
declare(strict_types=1);

namespace Tests\Integration\Shopify;

use ShopifyApiError;
use Tests\Helpers\DatabaseTestCase;

require_once PROJECT_ROOT . '/shopify/lib/graphql.php';

final class GraphqlTest extends DatabaseTestCase
{
    private int $shopId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shopId = (int) shopify_shop_upsert($this->pdo, 'maple.myshopify.com')['id'];
        $this->pdo->prepare(
            'UPDATE shopify_shops
             SET access_token_enc = ?, access_expires_at = DATE_ADD(NOW(), INTERVAL 30 MINUTE)
             WHERE id = ? AND environment = ?'
        )->execute([portal_encrypt('shpat_live'), $this->shopId, current_environment()]);
    }

    protected function tearDown(): void
    {
        shopify_http_fake(null);
        shopify_sleep_fake(null);
        parent::tearDown();
    }

    private static function reply(array $json): array
    {
        return ['status' => 200, 'headers' => [], 'body' => json_encode($json)];
    }

    public function testSendsTokenToVersionedEndpoint(): void
    {
        shopify_http_fake(function (string $method, string $url, array $headers, ?string $body): array {
            $this->assertSame('POST', $method);
            $this->assertSame('https://maple.myshopify.com/admin/api/2026-10/graphql.json', $url);
            $this->assertContains('X-Shopify-Access-Token: shpat_live', $headers);
            $this->assertSame(
                ['query' => 'query ($id: ID!) { order(id: $id) { name } }', 'variables' => ['id' => 'gid://shopify/Order/1']],
                json_decode((string) $body, true)
            );
            return self::reply(['data' => ['order' => ['name' => '#1001']]]);
        });

        $this->assertSame(
            ['order' => ['name' => '#1001']],
            shopify_graphql($this->pdo, $this->shopId, 'query ($id: ID!) { order(id: $id) { name } }', ['id' => 'gid://shopify/Order/1'])
        );
    }

    public function testThrottledRetriesAfterWaiting(): void
    {
        $sleeps = [];
        shopify_sleep_fake(function (int $seconds) use (&$sleeps): void {
            $sleeps[] = $seconds;
        });
        $calls = 0;
        shopify_http_fake(function () use (&$calls): array {
            $calls++;
            if ($calls === 1) {
                return self::reply([
                    'errors' => [['message' => 'Throttled', 'extensions' => ['code' => 'THROTTLED']]],
                    'extensions' => ['cost' => [
                        'requestedQueryCost' => 500,
                        'actualQueryCost' => null,
                        'throttleStatus' => ['maximumAvailable' => 2000, 'currentlyAvailable' => 100, 'restoreRate' => 100],
                    ]],
                ]);
            }
            return self::reply(['data' => ['shop' => ['name' => 'Maple Goods']]]);
        });

        $this->assertSame(['shop' => ['name' => 'Maple Goods']], shopify_graphql($this->pdo, $this->shopId, '{ shop { name } }'));
        $this->assertSame([4], $sleeps);
        $this->assertSame(2, $calls);
    }

    public function testUnauthorizedKeepsTokenStoredSince(): void
    {
        $sent = [];
        shopify_http_fake(function (string $method, string $url, array $headers) use (&$sent): array {
            $sent[] = array_values(array_filter($headers, fn ($h) => str_starts_with($h, 'X-Shopify-Access-Token:')))[0];
            if (count($sent) === 1) {
                $this->pdo->prepare('UPDATE shopify_shops SET access_token_enc = ? WHERE id = ? AND environment = ?')
                    ->execute([portal_encrypt('shpat_newer'), $this->shopId, current_environment()]);
                return ['status' => 401, 'headers' => [], 'body' => json_encode(['errors' => '[API] Invalid API key or access token'])];
            }
            return self::reply(['data' => ['shop' => ['name' => 'Maple Goods']]]);
        });

        $this->assertSame(['shop' => ['name' => 'Maple Goods']], shopify_graphql($this->pdo, $this->shopId, '{ shop { name } }'));
        $this->assertSame(['X-Shopify-Access-Token: shpat_live', 'X-Shopify-Access-Token: shpat_newer'], $sent);
    }

    public function testErrorsThrowApiError(): void
    {
        $errors = [['message' => "Field 'nope' doesn't exist on type 'Shop'", 'extensions' => ['code' => 'undefinedField']]];
        shopify_http_fake(fn (): array => self::reply(['errors' => $errors]));

        try {
            shopify_graphql($this->pdo, $this->shopId, '{ shop { nope } }');
            $this->fail('Expected ShopifyApiError');
        } catch (ShopifyApiError $e) {
            $this->assertSame($errors, $e->errors);
            $this->assertStringContainsString("Field 'nope'", $e->getMessage());
        }
    }
}
