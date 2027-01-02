<?php
declare(strict_types=1);

namespace Tests\Unit\Accountant;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/plan_pass.php';

// Plan passes must read back with the public key the app holds, and any change to the payload must break the signature.
final class PlanPassTest extends TestCase
{
    private string $secret;
    private string $public;

    protected function setUp(): void
    {
        $pair = sodium_crypto_sign_seed_keypair(str_repeat("\x01", SODIUM_CRYPTO_SIGN_SEEDBYTES));
        $this->secret = sodium_crypto_sign_secretkey($pair);
        $this->public = base64_encode(sodium_crypto_sign_publickey($pair));
    }

    public function testSignedPassReadsBack(): void
    {
        $pass = plan_pass_sign('3f2b8c1d9e4a4b7c8d6e5f4a3b2c1d0e', 'premium', '2027-02-14', $this->secret, 1798761600);
        $this->assertNotNull($pass);
        $this->assertSame(1, substr_count($pass, '.'));
        $this->assertDoesNotMatchRegularExpression('/[+\/=]/', $pass);
        $payload = plan_pass_read($pass, $this->public);
        $this->assertSame([
            'v' => 1, 'companyId' => '3f2b8c1d9e4a4b7c8d6e5f4a3b2c1d0e', 'plan' => 'premium',
            'validUntil' => '2027-02-14', 'issuedAt' => '2027-01-01T00:00:00Z',
        ], $payload);
    }

    public function testChangedPayloadFails(): void
    {
        $pass = plan_pass_sign('company', 'premium', '2027-02-14', $this->secret);
        [$payload, $signature] = explode('.', $pass);
        $forged = plan_pass_b64url(str_replace('2027-02-14', '2099-02-14', plan_pass_b64url_decode($payload))) . '.' . $signature;
        $this->assertNull(plan_pass_read($forged, $this->public));
        $this->assertNull(plan_pass_read('not-a-pass', $this->public));
    }

    public function testSeedAndFullSecretKeyGiveTheSameKey(): void
    {
        $seed = base64_encode(str_repeat("\x01", SODIUM_CRYPTO_SIGN_SEEDBYTES));
        $this->assertSame($this->secret, plan_pass_secret_key($seed));
        $this->assertSame($this->secret, plan_pass_secret_key(base64_encode($this->secret)));
        $this->assertSame($this->public, plan_pass_public_key($this->secret));
        $this->assertNull(plan_pass_secret_key('short'));
    }

    public function testNoKeyOrCompanyMeansNoPass(): void
    {
        $saved = $_ENV['PLAN_PASS_SIGNING_KEY'] ?? null;
        $_ENV['PLAN_PASS_SIGNING_KEY'] = '';
        try {
            $this->assertNull(plan_pass_sign('company', 'premium', '2027-02-14'));
        } finally {
            if ($saved === null) {
                unset($_ENV['PLAN_PASS_SIGNING_KEY']);
            } else {
                $_ENV['PLAN_PASS_SIGNING_KEY'] = $saved;
            }
        }
        $this->assertNull(plan_pass_sign('', 'premium', '2027-02-14', $this->secret));
    }

    public function testValidUntilAddsTheGraceDays(): void
    {
        $this->assertSame('2027-02-14', plan_pass_valid_until('2027-01-31 23:59:59', 14));
        $this->assertSame('2027-01-31', plan_pass_valid_until('2027-01-31', 0));
    }
}
