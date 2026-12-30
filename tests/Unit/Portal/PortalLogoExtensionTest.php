<?php
declare(strict_types=1);

namespace Tests\Unit\Portal;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** A logo is served from this site's own origin, so only raster types a browser can do nothing but display may be saved, under the type's own extension. */
final class PortalLogoExtensionTest extends TestCase
{
    private const PNG_1PX = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private const BMP_1PX = 'Qk06AAAAAAAAADYAAAAoAAAAAQAAAAEAAAABABgAAAAAAAQAAAATCwAAEwsAAAAAAAAAAAAA/wAAAA==';

    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    private function file(string $bytes): string
    {
        $path = tempnam(sys_get_temp_dir(), 'logo');
        file_put_contents($path, $bytes);
        $this->files[] = $path;
        return $path;
    }

    public function test_a_png_is_saved_as_png(): void
    {
        $this->assertSame('png', portal_logo_extension($this->file(base64_decode(self::PNG_1PX))));
    }

    public function test_a_page_dressed_as_a_gif_can_only_be_saved_as_a_gif(): void
    {
        $this->assertSame('gif', portal_logo_extension($this->file('GIF89a<html><script>alert(document.domain)</script></html>')));
    }

    public function test_a_bmp_is_saved_as_bmp(): void
    {
        $this->assertSame('bmp', portal_logo_extension($this->file(base64_decode(self::BMP_1PX))));
    }

    public static function refused(): array
    {
        return [
            'an svg' => ['<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
            'an svg with an xml prolog' => ['<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"></svg>'],
            'a page' => ['<!DOCTYPE html><html><body><script>alert(1)</script></body></html>'],
            'plain text' => ['just some words'],
        ];
    }

    #[DataProvider('refused')]
    public function test_anything_but_a_raster_image_is_refused(string $bytes): void
    {
        $this->assertNull(portal_logo_extension($this->file($bytes)));
    }
}
