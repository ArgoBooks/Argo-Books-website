<?php
declare(strict_types=1);

namespace Tests\Unit\Shopify;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/shopify/lib/webhooks.php';

final class WebhookHmacTest extends TestCase
{
    private const SECRET = 'test-app-secret';
    private const BODY = '{"id":450789469,"admin_graphql_api_id":"gid://shopify/Order/450789469"}';

    private static function sign(string $body, string $secret): string
    {
        return base64_encode(hash_hmac('sha256', $body, $secret, true));
    }

    public function testMatchingSignature(): void
    {
        $this->assertTrue(shopify_webhook_verified(self::BODY, self::sign(self::BODY, self::SECRET), self::SECRET));
    }

    public function testAlteredBody(): void
    {
        $altered = str_replace('450789469,', '450789470,', self::BODY);
        $this->assertFalse(shopify_webhook_verified($altered, self::sign(self::BODY, self::SECRET), self::SECRET));
        $this->assertFalse(shopify_webhook_verified(self::BODY . ' ', self::sign(self::BODY, self::SECRET), self::SECRET));
    }

    public function testWrongSecret(): void
    {
        $this->assertFalse(shopify_webhook_verified(self::BODY, self::sign(self::BODY, 'another-secret'), self::SECRET));
        $this->assertFalse(shopify_webhook_verified(self::BODY, self::sign(self::BODY, ''), ''));
        $this->assertFalse(shopify_webhook_verified(self::BODY, '', self::SECRET));
    }
}
