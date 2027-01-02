<?php
declare(strict_types=1);

namespace Tests\Unit\Accountant;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/accountant_functions.php';
require_once PROJECT_ROOT . '/franchise_functions.php';

// The franchise pack's files through the accountant transfer: the switch, the kinds it adds, their download names and the plan feature it lists.
final class FranchiseFilesTest extends TestCase
{
    private ?string $previous;

    protected function setUp(): void
    {
        $this->previous = $_ENV['FRANCHISE_ENABLED'] ?? null;
    }

    protected function tearDown(): void
    {
        if ($this->previous === null) {
            unset($_ENV['FRANCHISE_ENABLED']);
        } else {
            $_ENV['FRANCHISE_ENABLED'] = $this->previous;
        }
    }

    public function testTheSwitchIsOffUnlessSetToTrue(): void
    {
        unset($_ENV['FRANCHISE_ENABLED']);
        $this->assertFalse(franchise_enabled());
        $_ENV['FRANCHISE_ENABLED'] = 'false';
        $this->assertFalse(franchise_enabled());
        $_ENV['FRANCHISE_ENABLED'] = 'true';
        $this->assertTrue(franchise_enabled());
    }

    public function testOnlyTemplatesAndReportsAreFranchiseKinds(): void
    {
        $this->assertTrue(franchise_kind('template'));
        $this->assertTrue(franchise_kind('report'));
        $this->assertFalse(franchise_kind('copy'));
        $this->assertFalse(franchise_kind('changes'));
    }

    public function testDownloadsAreNamedForWhatTheyAre(): void
    {
        $this->assertSame('Kestrel Smoothie Bar 2027-02-04.argoreport', accountant_transfer_file_name('Kestrel Smoothie Bar', 'report', '2027-02-04'));
        $this->assertSame('Kestrel Smoothie Bar 2026-12-07.argotemplate', accountant_transfer_file_name('Kestrel Smoothie Bar', 'template', '2026-12-07'));
        $this->assertSame('Shah & Co 2027-01-05.argocopy', accountant_transfer_file_name('Shah & Co', 'copy', '2027-01-05'));
    }

    public function testOnlyFilesThatStartLikeTheirKindAreKept(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'frn');
        try {
            file_put_contents($path, "ARGOFRN1\x02" . str_repeat("\0", 40));
            $this->assertTrue(franchise_file_looks_right($path, 'report'));
            $this->assertFalse(franchise_file_looks_right($path, 'template'));
            $this->assertFalse(franchise_file_looks_right($path, 'copy'));
            file_put_contents($path, "PK\x03\x04 a zip, not a franchise file");
            $this->assertFalse(franchise_file_looks_right($path, 'report'));
        } finally {
            @unlink($path);
        }
    }

    public function testOnlyRealAddressesAreKept(): void
    {
        $this->assertSame('reports@kestrelsmoothies.ca', franchise_email(' Reports@KestrelSmoothies.ca '));
        $this->assertNull(franchise_email('not an address'));
        $this->assertNull(franchise_email(null));
    }

    public function testThePlanFeatureWaitsForTheSwitch(): void
    {
        $plans = json_decode((string) file_get_contents(PROJECT_ROOT . '/config/plans.json'), true);
        $feature = array_values(array_filter($plans['premium']['features'], fn($f) => ($f['setting'] ?? null) === 'FRANCHISE_ENABLED'));
        $this->assertCount(1, $feature);
        $this->assertSame('Franchise royalty reports and roll-up', $feature[0]['label']);
    }
}
