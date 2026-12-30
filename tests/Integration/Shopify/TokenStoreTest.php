<?php
declare(strict_types=1);

namespace Tests\Integration\Shopify;

use PHPUnit\Framework\AssertionFailedError;
use ShopifyClientRefused;
use ShopifyReauthNeeded;
use ShopifyTokenUnavailable;
use Tests\Helpers\DatabaseTestCase;

require_once PROJECT_ROOT . '/shopify/lib/tokens.php';

final class TokenStoreTest extends DatabaseTestCase
{
    private const TOKEN_URL = 'https://maple.myshopify.com/admin/oauth/access_token';

    private array $savedEnv = [];
    private int $shopId;
    private bool $committedShop = false;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['SHOPIFY_API_KEY' => 'test-client-id', 'SHOPIFY_API_SECRET' => 'test-app-secret'] as $key => $value) {
            $this->savedEnv[$key] = $_ENV[$key] ?? null;
            $_ENV[$key] = $value;
        }
        $this->shopId = (int) shopify_shop_upsert($this->pdo, 'maple.myshopify.com')['id'];
        $this->setTokens(null, null, null, null);
    }

    protected function tearDown(): void
    {
        shopify_http_fake(null);
        if ($this->committedShop) {
            $this->pdo->prepare('DELETE FROM shopify_shops WHERE id = ? AND environment = ?')
                ->execute([$this->shopId, current_environment()]);
        }
        foreach ($this->savedEnv as $key => $value) {
            if ($value === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $value;
            }
        }
        parent::tearDown();
    }

    /**
     * Refreshes only run outside a transaction, so these tests seed a committed shop and delete it in tearDown.
     */
    private function leaveTransaction(): void
    {
        $this->pdo->rollBack();
        $this->shopId = (int) shopify_shop_upsert($this->pdo, 'maple.myshopify.com')['id'];
        $this->committedShop = true;
    }

    private function setTokens(?string $access, ?int $accessSeconds, ?string $refresh, ?int $refreshSeconds): void
    {
        $this->pdo->prepare(
            'UPDATE shopify_shops
             SET access_token_enc = ?, access_expires_at = IF(? IS NULL, NULL, DATE_ADD(NOW(), INTERVAL ? SECOND)),
                 refresh_token_enc = ?, refresh_expires_at = IF(? IS NULL, NULL, DATE_ADD(NOW(), INTERVAL ? SECOND))
             WHERE id = ? AND environment = ?'
        )->execute([
            $access === null ? null : portal_encrypt($access), $accessSeconds, $accessSeconds,
            $refresh === null ? null : portal_encrypt($refresh), $refreshSeconds, $refreshSeconds,
            $this->shopId, current_environment(),
        ]);
    }

    private function storedRow(): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT *, TIMESTAMPDIFF(SECOND, NOW(), access_expires_at) AS access_left,
                    TIMESTAMPDIFF(SECOND, NOW(), refresh_expires_at) AS refresh_left
             FROM shopify_shops WHERE id = ? AND environment = ?'
        );
        $stmt->execute([$this->shopId, current_environment()]);
        return $stmt->fetch();
    }

    private static function tokenReply(string $access, string $refresh): array
    {
        return ['status' => 200, 'headers' => [], 'body' => json_encode([
            'access_token' => $access,
            'expires_in' => 3600,
            'refresh_token' => $refresh,
            'refresh_token_expires_in' => 7776000,
            'scope' => 'read_orders,read_shopify_payments_payouts',
        ])];
    }

    private static function noCalls(): callable
    {
        return static function (string $method, string $url): array {
            throw new AssertionFailedError("Unexpected HTTP call: $method $url");
        };
    }

    public function testExchangeSendsExpiringOfflineRequest(): void
    {
        $tokenCalls = 0;
        shopify_http_fake(function (string $method, string $url, array $headers, ?string $body) use (&$tokenCalls): array {
            if ($url === self::TOKEN_URL) {
                $tokenCalls++;
                $this->assertSame('POST', $method);
                parse_str((string) $body, $form);
                $this->assertSame([
                    'client_id' => 'test-client-id',
                    'client_secret' => 'test-app-secret',
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:token-exchange',
                    'subject_token' => 'session.id.token',
                    'subject_token_type' => 'urn:ietf:params:oauth:token-type:id_token',
                    'requested_token_type' => 'urn:shopify:params:oauth:token-type:offline-access-token',
                    'expiring' => '1',
                ], $form);
                return self::tokenReply('shpat_exchanged', 'shprt_exchanged');
            }
            $this->assertSame('https://maple.myshopify.com/admin/api/2026-10/graphql.json', $url);
            $this->assertContains('X-Shopify-Access-Token: shpat_exchanged', $headers);
            return ['status' => 200, 'headers' => [], 'body' => json_encode(['data' => ['shop' => [
                'id' => 'gid://shopify/Shop/123',
                'name' => 'Maple Goods',
                'currencyCode' => 'CAD',
                'ianaTimezone' => 'America/Toronto',
                'billingAddress' => ['countryCodeV2' => 'CA'],
                'plan' => ['partnerDevelopment' => false],
            ]]])];
        });

        $this->assertSame('shpat_exchanged', shopify_access_token($this->pdo, $this->shopId, 'session.id.token'));

        $row = $this->storedRow();
        $this->assertSame(1, $tokenCalls);
        $this->assertSame('shpat_exchanged', portal_decrypt($row['access_token_enc']));
        $this->assertSame('shprt_exchanged', portal_decrypt($row['refresh_token_enc']));
        $this->assertEqualsWithDelta(3600, (int) $row['access_left'], 2);
        $this->assertEqualsWithDelta(7776000, (int) $row['refresh_left'], 2);
        $this->assertSame('gid://shopify/Shop/123', $row['shop_gid']);
        $this->assertSame('Maple Goods', $row['shop_name']);
        $this->assertSame('CAD', $row['currency']);
        $this->assertSame('America/Toronto', $row['iana_timezone']);
        $this->assertSame('CA', $row['country']);
        $this->assertSame(0, (int) $row['partner_development']);
        $this->assertNotNull($row['token_exchanged_at']);
    }

    public function testFreshTokenIsReused(): void
    {
        $this->setTokens('shpat_stored', 1800, 'shprt_stored', 86400);
        shopify_http_fake(self::noCalls());

        $this->assertSame('shpat_stored', shopify_access_token($this->pdo, $this->shopId, 'session.id.token'));
    }

    public function testExpiredTokenRefreshesWithoutSession(): void
    {
        $this->leaveTransaction();
        $this->setTokens('shpat_old', -60, 'shprt_old', 86400);
        shopify_http_fake(function (string $method, string $url, array $headers, ?string $body): array {
            $this->assertSame(self::TOKEN_URL, $url);
            $this->assertSame('POST', $method);
            parse_str((string) $body, $form);
            $this->assertSame([
                'client_id' => 'test-client-id',
                'client_secret' => 'test-app-secret',
                'grant_type' => 'refresh_token',
                'refresh_token' => 'shprt_old',
            ], $form);
            return self::tokenReply('shpat_refreshed', 'shprt_refreshed');
        });

        $this->assertSame('shpat_refreshed', shopify_access_token($this->pdo, $this->shopId));

        $row = $this->storedRow();
        $this->assertSame('shpat_refreshed', portal_decrypt($row['access_token_enc']));
        $this->assertSame('shprt_refreshed', portal_decrypt($row['refresh_token_enc']));
        $this->assertEqualsWithDelta(3600, (int) $row['access_left'], 2);
        $this->assertNull($row['token_exchanged_at'], 'a refresh is not a new install');
    }

    public function testRefreshInsideTransactionIsRefused(): void
    {
        $this->setTokens('shpat_old', -60, 'shprt_old', 86400);
        shopify_http_fake(self::noCalls());

        $this->expectException(ShopifyTokenUnavailable::class);
        shopify_access_token($this->pdo, $this->shopId);
    }

    public function testRefusedRefreshTokenIsCleared(): void
    {
        $this->leaveTransaction();
        $this->setTokens('shpat_old', -60, 'shprt_old', 86400);
        shopify_http_fake(fn (): array => ['status' => 400, 'headers' => [], 'body' => json_encode(['error' => 'invalid_grant'])]);

        try {
            shopify_access_token($this->pdo, $this->shopId);
            $this->fail('Expected ShopifyReauthNeeded');
        } catch (ShopifyReauthNeeded) {
        }

        $this->assertNull($this->storedRow()['refresh_token_enc']);
    }

    public function testWrongClientSecretKeepsTheRefreshToken(): void
    {
        $this->leaveTransaction();
        $this->setTokens('shpat_old', -60, 'shprt_old', 86400);
        shopify_http_fake(fn (): array => ['status' => 401, 'headers' => [], 'body' => json_encode(['error' => 'invalid_client'])]);

        try {
            shopify_access_token($this->pdo, $this->shopId);
            $this->fail('Expected ShopifyClientRefused');
        } catch (ShopifyClientRefused) {
        }

        $this->assertSame('shprt_old', portal_decrypt($this->storedRow()['refresh_token_enc']));
    }

    public function testOtherRefusalKeepsTheRefreshToken(): void
    {
        $this->leaveTransaction();
        $this->setTokens('shpat_old', -60, 'shprt_old', 86400);
        shopify_http_fake(fn (): array => ['status' => 400, 'headers' => [], 'body' => json_encode(['error' => 'invalid_request'])]);

        try {
            shopify_access_token($this->pdo, $this->shopId);
            $this->fail('Expected ShopifyReauthNeeded');
        } catch (ShopifyReauthNeeded) {
        }

        $this->assertSame('shprt_old', portal_decrypt($this->storedRow()['refresh_token_enc']));
    }

    public function testRefusedRefreshKeepsNewerToken(): void
    {
        $this->leaveTransaction();
        $this->setTokens('shpat_old', -60, 'shprt_old', 86400);
        shopify_http_fake(function (): array {
            $this->setTokens('shpat_other', 3600, 'shprt_other', 86400);
            return ['status' => 400, 'headers' => [], 'body' => json_encode(['error' => 'invalid_grant'])];
        });

        try {
            shopify_access_token($this->pdo, $this->shopId);
            $this->fail('Expected ShopifyReauthNeeded');
        } catch (ShopifyReauthNeeded) {
        }

        $this->assertSame('shprt_other', portal_decrypt($this->storedRow()['refresh_token_enc']));
    }

    public function testNoRefreshTokenAndNoSessionThrowsReauth(): void
    {
        $this->setTokens('shpat_old', -60, null, null);
        shopify_http_fake(self::noCalls());

        $this->expectException(ShopifyReauthNeeded::class);
        shopify_access_token($this->pdo, $this->shopId);
    }
}
