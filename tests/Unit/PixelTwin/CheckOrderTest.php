<?php
declare(strict_types=1);

namespace Tests\Unit\PixelTwin;

use Tests\Helpers\DatabaseTestCase;

require_once PROJECT_ROOT . '/pixeltwin/lib/vision.php';

final class CheckOrderTest extends DatabaseTestCase
{
    private const STEAM_ID = '76561198000000042';
    private ?string $savedEnv;
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedEnv = $_ENV['APP_ENV'] ?? null;
        $_ENV['APP_ENV'] = 'sandbox';
    }

    protected function tearDown(): void
    {
        if ($this->savedEnv === null) {
            unset($_ENV['APP_ENV']);
        } else {
            $_ENV['APP_ENV'] = $this->savedEnv;
        }
        foreach ($this->files as $f) {
            pixeltwin_photo_delete($f);
        }
        parent::tearDown();
    }

    private function send(array $over = []): callable
    {
        return static fn(string $png) => $over + [
            'is_real_animal' => true, 'species' => 'dog', 'person_visible' => false, 'pet_count' => 1,
            'clear_enough' => true, 'short_name' => 'brown dog', 'description' => 'A brown dog.',
        ];
    }

    private function orderCount(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM pixeltwin_orders')->fetchColumn();
    }

    public function test_ok_photo_creates_checked_order_and_encrypted_file(): void
    {
        $png = VisionTest::png();
        $r = pixeltwin_check_photo($this->pdo, self::STEAM_ID, $png, $this->send());
        $this->assertTrue($r['ok']);
        $row = $this->pdo->query('SELECT * FROM pixeltwin_orders WHERE id = ' . (int) $r['order']['id'])->fetch();
        $this->files[] = $row['photo_file'];
        $this->assertSame('checked', $row['status']);
        $this->assertSame('dog', $row['species']);
        $this->assertSame('sandbox', $row['environment']);
        $this->assertSame('brown dog', $r['order']['shortName']);
        $path = pixeltwin_config()['storage_dir'] . '/' . $row['photo_file'] . '.enc';
        $this->assertFileExists($path);
        $this->assertStringNotContainsString("\x89PNG", (string) file_get_contents($path));
        $this->assertSame($png, pixeltwin_photo_get($row['photo_file']));
    }

    public function test_rejected_photo_creates_no_order(): void
    {
        $before = $this->orderCount();
        $r = pixeltwin_check_photo($this->pdo, self::STEAM_ID, VisionTest::png(), $this->send(['person_visible' => true]));
        $this->assertFalse($r['ok']);
        $this->assertSame('person', $r['reason']);
        $this->assertNotEmpty($r['message']);
        $this->assertSame($before, $this->orderCount());
    }

    private function checkRows(): array
    {
        return $this->pdo->query('SELECT environment, reason FROM pixeltwin_checks ORDER BY id')->fetchAll();
    }

    public function test_a_pass_and_a_rejection_each_write_a_check_row(): void
    {
        $before = count($this->checkRows());
        $pass = pixeltwin_check_photo($this->pdo, self::STEAM_ID, VisionTest::png(), $this->send());
        $this->files[] = $this->pdo->query('SELECT photo_file FROM pixeltwin_orders WHERE id = ' . (int) $pass['order']['id'])->fetchColumn();
        pixeltwin_check_photo($this->pdo, self::STEAM_ID, VisionTest::png(), $this->send(['person_visible' => true]));

        $rows = array_slice($this->checkRows(), $before);
        $this->assertSame([['environment' => 'sandbox', 'reason' => null], ['environment' => 'sandbox', 'reason' => 'person']], $rows);
    }

    public function test_an_unreachable_claude_writes_no_check_row(): void
    {
        $before = count($this->checkRows());
        try {
            pixeltwin_check_photo($this->pdo, self::STEAM_ID, VisionTest::png(), static function (): array {
                throw new \PixelTwinCheckUnavailable('down');
            });
            $this->fail('Expected PixelTwinCheckUnavailable');
        } catch (\PixelTwinCheckUnavailable) {
        }
        $this->assertCount($before, $this->checkRows());
    }

    private function makeOrder(): int
    {
        $r = pixeltwin_check_photo($this->pdo, self::STEAM_ID, VisionTest::png(), $this->send());
        $file = $this->pdo->query('SELECT photo_file FROM pixeltwin_orders WHERE id = ' . (int) $r['order']['id'])->fetchColumn();
        $this->files[] = $file;
        return (int) $r['order']['id'];
    }

    public function test_order_for_other_steam_id_is_null(): void
    {
        $id = $this->makeOrder();
        $this->assertNotNull(pixeltwin_order_for($this->pdo, $id, self::STEAM_ID));
        $this->assertNull(pixeltwin_order_for($this->pdo, $id, '76561198000000099'));
    }

    public function test_order_for_other_environment_is_null(): void
    {
        $id = $this->makeOrder();
        $_ENV['APP_ENV'] = 'production';
        $this->assertNull(pixeltwin_order_for($this->pdo, $id, self::STEAM_ID));
    }
}
