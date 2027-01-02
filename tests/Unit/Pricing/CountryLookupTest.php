<?php
declare(strict_types=1);

namespace Tests\Unit\Pricing;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/country_lookup.php';

/**
 * The country lookup the app's plans call uses, for the cases answered without asking ipinfo.
 */
final class CountryLookupTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($_GET['country']);
    }

    public function test_a_private_or_malformed_address_has_no_country(): void
    {
        foreach (['127.0.0.1', '10.0.0.8', '192.168.1.20', '::1', 'not-an-address', ''] as $address) {
            $this->assertNull(ipinfo_country($address), $address);
        }
    }

    public function test_outside_production_a_country_can_be_asked_for(): void
    {
        $_GET['country'] = 'in';
        $this->assertSame('IN', country_from_query());
        $_GET['country'] = 'IND';
        $this->assertNull(country_from_query());
    }
}
