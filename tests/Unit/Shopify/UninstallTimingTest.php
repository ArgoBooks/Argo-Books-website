<?php
declare(strict_types=1);

namespace Tests\Unit\Shopify;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/shopify/lib/webhooks.php';

final class UninstallTimingTest extends TestCase
{
    public function testUninstallCreatedBeforeTheLastExchangeIsStale(): void
    {
        $this->assertTrue(shopify_uninstall_predates_exchange(1_800_000_100, 1_800_000_000));
    }

    public function testUninstallCreatedAfterTheLastExchangeEndsTheStore(): void
    {
        $this->assertFalse(shopify_uninstall_predates_exchange(1_800_000_000, 1_800_000_100));
        $this->assertFalse(shopify_uninstall_predates_exchange(1_800_000_000, 1_800_000_000));
    }

    public function testMissingTimesEndTheStore(): void
    {
        $this->assertFalse(shopify_uninstall_predates_exchange(null, 1_800_000_000));
        $this->assertFalse(shopify_uninstall_predates_exchange(1_800_000_000, null));
        $this->assertFalse(shopify_uninstall_predates_exchange(null, null));
    }
}
