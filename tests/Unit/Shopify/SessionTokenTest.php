<?php
declare(strict_types=1);

namespace Tests\Unit\Shopify;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/shopify/lib/session.php';

final class SessionTokenTest extends TestCase
{
    private const SECRET = 'test-app-secret';
    private const CLIENT_ID = 'test-client-id';
    private const NOW = 1_800_000_000;

    private static function b64url(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private static function claims(array $overrides = []): array
    {
        return array_merge([
            'iss' => 'https://maple.myshopify.com/admin',
            'dest' => 'https://maple.myshopify.com',
            'aud' => self::CLIENT_ID,
            'sub' => '42',
            'exp' => self::NOW + 60,
            'nbf' => self::NOW - 5,
            'iat' => self::NOW - 5,
            'jti' => 'f8912129-1af6-4cad-9ca3-76b0f7621087',
            'sid' => 'aaea182f2732d44c23057c0fea584021a4485b2bd25d3eb7fd349313ad24c685',
        ], $overrides);
    }

    private static function token(array $claims, string $secret = self::SECRET, array $header = ['alg' => 'HS256', 'typ' => 'JWT']): string
    {
        $signingInput = self::b64url(json_encode($header)) . '.' . self::b64url(json_encode($claims));
        return $signingInput . '.' . self::b64url(hash_hmac('sha256', $signingInput, $secret, true));
    }

    private static function verify(string $jwt): ?array
    {
        return shopify_verify_session_token($jwt, self::SECRET, self::CLIENT_ID, self::NOW);
    }

    public function testValidTokenGivesShop(): void
    {
        $this->assertSame(
            ['shop' => 'maple.myshopify.com', 'sub' => '42', 'sid' => self::claims()['sid'], 'iat' => self::NOW - 5],
            self::verify(self::token(self::claims()))
        );
    }

    public function testTokenWithoutIatIsIssuedAtItsStart(): void
    {
        $claims = self::claims(['nbf' => self::NOW - 7]);
        unset($claims['iat']);

        $this->assertSame(self::NOW - 7, self::verify(self::token($claims))['iat']);
    }

    public function testWrongSignature(): void
    {
        $this->assertNull(self::verify(self::token(self::claims(), 'another-secret')));
    }

    public function testOtherAudience(): void
    {
        $this->assertNull(self::verify(self::token(self::claims(['aud' => 'another-app']))));
    }

    public function testExpired(): void
    {
        $this->assertNull(self::verify(self::token(self::claims(['exp' => self::NOW - 10]))));
    }

    public function testNotYetValid(): void
    {
        $this->assertNull(self::verify(self::token(self::claims(['nbf' => self::NOW + 11]))));
    }

    public function testSmallClockSkewIsAccepted(): void
    {
        $this->assertNotNull(self::verify(self::token(self::claims(['nbf' => self::NOW + 5]))));
        $this->assertNotNull(self::verify(self::token(self::claims(['exp' => self::NOW - 5]))));
    }

    public function testIssuerMustBeDestPlusAdmin(): void
    {
        $this->assertNull(self::verify(self::token(self::claims(['iss' => 'https://birch.myshopify.com/admin']))));
        $this->assertNull(self::verify(self::token(self::claims(['iss' => 'https://maple.myshopify.com']))));
    }

    public function testDestMustBeMyshopify(): void
    {
        $this->assertNull(self::verify(self::token(self::claims([
            'dest' => 'https://maple.example.com',
            'iss' => 'https://maple.example.com/admin',
        ]))));
        $this->assertNull(self::verify(self::token(self::claims([
            'dest' => 'http://maple.myshopify.com',
            'iss' => 'http://maple.myshopify.com/admin',
        ]))));
    }

    public function testRejectsPaddedOrTwoSegmentToken(): void
    {
        $claims = self::claims();
        while (strlen(json_encode($claims)) % 3 === 0) {
            $claims['jti'] .= 'x';
        }
        $header = self::b64url(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $paddedPayload = strtr(base64_encode(json_encode($claims)), '+/', '-_');
        $this->assertStringEndsWith('=', $paddedPayload);
        $signingInput = $header . '.' . $paddedPayload;
        $padded = $signingInput . '.' . self::b64url(hash_hmac('sha256', $signingInput, self::SECRET, true));

        $this->assertNull(self::verify($padded));

        $valid = self::token(self::claims());
        $this->assertNull(self::verify(substr($valid, 0, strrpos($valid, '.'))));
        $this->assertNull(self::verify($valid . '.extra'));
    }

    public function testRejectsAlgNone(): void
    {
        $unsigned = self::token(self::claims(), self::SECRET, ['alg' => 'none', 'typ' => 'JWT']);
        $this->assertNull(self::verify(substr($unsigned, 0, strrpos($unsigned, '.') + 1)));
        $this->assertNull(self::verify($unsigned));
    }
}
