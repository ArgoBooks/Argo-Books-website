<?php
declare(strict_types=1);

namespace Tests\Unit\Feeds;

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/api/feeds/lib/feeds.php';

final class SignatureTest extends TestCase
{
    private const SQUARE_URL = 'https://dev.argorobots.com/webhooks/square-feed.php';
    private const SQUARE_KEY = 'square_feed_test_key';
    private const SQUARE_BODY = '{"merchant_id":"MLR1","type":"oauth.authorization.revoked","event_id":"e1","data":{"type":"revocation","object":{"revocation":{"revoked_at":"2027-01-08T10:00:00Z","revoker_type":"MERCHANT"}}}}';

    // The example Qonto gives in its webhook setup guide.
    private const QONTO_HEADER = 't=1704110400,v1=56aff06dc227db80d6568a5070f912c601c31f20451745d257cbc0b5dfa93805';
    private const QONTO_BODY = '{"test":"data"}';
    private const QONTO_SECRET = 'test-secret';
    private const QONTO_TIME = 1704110400;

    private function squareSignature(string $url, string $body, string $key): string
    {
        return base64_encode(hash_hmac('sha256', $url . $body, $key, true));
    }

    public function testSquareAcceptsItsOwnSignature(): void
    {
        $signature = $this->squareSignature(self::SQUARE_URL, self::SQUARE_BODY, self::SQUARE_KEY);
        $this->assertTrue(feeds_square_signature_valid(self::SQUARE_URL, self::SQUARE_BODY, self::SQUARE_KEY, $signature));
    }

    public function testSquareRefusesAChangedBodyUrlOrKey(): void
    {
        $signature = $this->squareSignature(self::SQUARE_URL, self::SQUARE_BODY, self::SQUARE_KEY);
        $this->assertFalse(feeds_square_signature_valid(self::SQUARE_URL, str_replace('MLR1', 'MLR2', self::SQUARE_BODY), self::SQUARE_KEY, $signature));
        $this->assertFalse(feeds_square_signature_valid('https://argorobots.com/webhooks/square-feed.php', self::SQUARE_BODY, self::SQUARE_KEY, $signature));
        $this->assertFalse(feeds_square_signature_valid(self::SQUARE_URL, self::SQUARE_BODY, 'another_key', $signature));
    }

    public function testSquareRefusesAnEmptyKeyOrSignature(): void
    {
        $signature = $this->squareSignature(self::SQUARE_URL, self::SQUARE_BODY, '');
        $this->assertFalse(feeds_square_signature_valid(self::SQUARE_URL, self::SQUARE_BODY, '', $signature));
        $this->assertFalse(feeds_square_signature_valid(self::SQUARE_URL, self::SQUARE_BODY, self::SQUARE_KEY, ''));
    }

    public function testQontoAcceptsTheExampleFromItsDocs(): void
    {
        $this->assertTrue(feeds_qonto_signature_valid(self::QONTO_HEADER, self::QONTO_BODY, self::QONTO_SECRET, self::QONTO_TIME));
        $this->assertTrue(feeds_qonto_signature_valid(self::QONTO_HEADER, self::QONTO_BODY, self::QONTO_SECRET, self::QONTO_TIME + 300));
    }

    public function testQontoRefusesATimestampOverFiveMinutesOld(): void
    {
        $this->assertFalse(feeds_qonto_signature_valid(self::QONTO_HEADER, self::QONTO_BODY, self::QONTO_SECRET, self::QONTO_TIME + 301));
    }

    public function testQontoRefusesAChangedBodySecretOrTimestamp(): void
    {
        $this->assertFalse(feeds_qonto_signature_valid(self::QONTO_HEADER, '{"test":"other"}', self::QONTO_SECRET, self::QONTO_TIME));
        $this->assertFalse(feeds_qonto_signature_valid(self::QONTO_HEADER, self::QONTO_BODY, 'other-secret', self::QONTO_TIME));
        $moved = str_replace('t=1704110400', 't=1704110401', self::QONTO_HEADER);
        $this->assertFalse(feeds_qonto_signature_valid($moved, self::QONTO_BODY, self::QONTO_SECRET, self::QONTO_TIME));
    }

    public function testQontoRefusesAHeaderMissingAPart(): void
    {
        $this->assertFalse(feeds_qonto_signature_valid('', self::QONTO_BODY, self::QONTO_SECRET, self::QONTO_TIME));
        $this->assertFalse(feeds_qonto_signature_valid('t=1704110400', self::QONTO_BODY, self::QONTO_SECRET, self::QONTO_TIME));
        $this->assertFalse(feeds_qonto_signature_valid('v1=56aff06dc227db80d6568a5070f912c601c31f20451745d257cbc0b5dfa93805', self::QONTO_BODY, self::QONTO_SECRET, self::QONTO_TIME));
        $this->assertFalse(feeds_qonto_signature_valid(self::QONTO_HEADER, self::QONTO_BODY, '', self::QONTO_TIME));
    }

    public function testQontoAcceptsAnyOfSeveralSignatures(): void
    {
        $header = 't=1704110400,v1=00000000,v1=56aff06dc227db80d6568a5070f912c601c31f20451745d257cbc0b5dfa93805';
        $this->assertTrue(feeds_qonto_signature_valid($header, self::QONTO_BODY, self::QONTO_SECRET, self::QONTO_TIME));
    }
}
