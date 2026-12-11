<?php
declare(strict_types=1);

namespace Tests\Unit\SlowSunday;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/slowsunday/lib/store.php';

final class InstallTest extends TestCase
{
    private array $savedEnv = [];
    private const KEYS = ['APP_ENV', 'SLOWSUNDAY_STRIPE_LIVE_SECRET_KEY', 'SLOWSUNDAY_STRIPE_SANDBOX_SECRET_KEY', 'STRIPE_SANDBOX_SECRET_KEY'];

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

    public function test_install_must_be_64_lowercase_hex(): void
    {
        $this->assertTrue(slowsunday_valid_install(str_repeat('a1', 32)));
        $this->assertFalse(slowsunday_valid_install(str_repeat('A1', 32)));
        $this->assertFalse(slowsunday_valid_install(str_repeat('a', 63)));
        $this->assertFalse(slowsunday_valid_install(str_repeat('a', 65)));
        $this->assertFalse(slowsunday_valid_install(str_repeat('a', 64) . "\n"));
        $this->assertFalse(slowsunday_valid_install(str_repeat('g', 64)));
        $this->assertFalse(slowsunday_valid_install(null));
        $this->assertFalse(slowsunday_valid_install(123));
    }

    public function test_only_the_sha256_of_the_install_is_kept(): void
    {
        $install = bin2hex(random_bytes(32));
        $this->assertSame(hash('sha256', $install), slowsunday_install_hash($install));
        $this->assertNotSame($install, slowsunday_install_hash($install));
    }

    public function test_emails_are_trimmed_and_lowercased(): void
    {
        $this->assertSame('player@example.com', slowsunday_normalize_email('  Player@Example.COM '));
        $this->assertNull(slowsunday_normalize_email('not an email'));
        $this->assertNull(slowsunday_normalize_email(''));
        $this->assertNull(slowsunday_normalize_email(['a@b.co']));
    }

    public function test_emails_with_accented_letters_are_accepted(): void
    {
        $this->assertSame('josé@example.com', slowsunday_normalize_email('José@Example.com'));
        $this->assertSame('user@bücher.de', slowsunday_normalize_email('user@Bücher.de'));
        $this->assertNull(slowsunday_normalize_email('josé@'));
        $this->assertNull(slowsunday_normalize_email('josé example.com'));
    }

    public function test_sandbox_uses_only_the_store_test_key(): void
    {
        $_ENV['APP_ENV'] = 'sandbox';
        $_ENV['STRIPE_SANDBOX_SECRET_KEY'] = 'sk_test_argo';
        $_ENV['SLOWSUNDAY_STRIPE_SANDBOX_SECRET_KEY'] = '';
        $this->assertSame('', slowsunday_stripe_secret_key());

        $_ENV['SLOWSUNDAY_STRIPE_SANDBOX_SECRET_KEY'] = 'sk_test_store';
        $this->assertSame('sk_test_store', slowsunday_stripe_secret_key());

        $_ENV['SLOWSUNDAY_STRIPE_SANDBOX_SECRET_KEY'] = 'sk_live_oops';
        $this->assertSame('', slowsunday_stripe_secret_key());
    }

    public function test_live_never_falls_back(): void
    {
        $_ENV['APP_ENV'] = 'production';
        $_ENV['STRIPE_SANDBOX_SECRET_KEY'] = 'sk_test_argo';
        $_ENV['SLOWSUNDAY_STRIPE_LIVE_SECRET_KEY'] = '';
        $this->assertSame('', slowsunday_stripe_secret_key());

        $_ENV['SLOWSUNDAY_STRIPE_LIVE_SECRET_KEY'] = 'sk_live_store';
        $this->assertSame('sk_live_store', slowsunday_stripe_secret_key());

        $_ENV['SLOWSUNDAY_STRIPE_LIVE_SECRET_KEY'] = 'sk_test_oops';
        $this->assertSame('', slowsunday_stripe_secret_key());
    }

    public function test_an_object_counts_only_in_its_own_mode(): void
    {
        $_ENV['APP_ENV'] = 'production';
        $this->assertTrue(slowsunday_stripe_mode_matches(['livemode' => true]));
        $this->assertFalse(slowsunday_stripe_mode_matches(['livemode' => false]));
        $this->assertFalse(slowsunday_stripe_mode_matches([]));

        $_ENV['APP_ENV'] = 'sandbox';
        $this->assertTrue(slowsunday_stripe_mode_matches(['livemode' => false]));
        $this->assertFalse(slowsunday_stripe_mode_matches(['livemode' => true]));
    }
}
