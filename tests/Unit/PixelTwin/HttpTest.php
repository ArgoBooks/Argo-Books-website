<?php
declare(strict_types=1);

namespace Tests\Unit\PixelTwin;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/pixeltwin/lib/http.php';

final class HttpTest extends TestCase
{
    public function test_only_https_is_fetched(): void
    {
        pixeltwin_http_fake(null);
        $file = tempnam(sys_get_temp_dir(), 'ptw');
        file_put_contents($file, 'SECRET=1');
        try {
            $r = pixeltwin_http('GET', 'file:///' . ltrim(str_replace(DIRECTORY_SEPARATOR, '/', $file), '/'));
            $this->assertSame('', $r['body']);
            $this->assertSame(0, $r['status']);
        } finally {
            unlink($file);
        }
    }
}
