<?php
declare(strict_types=1);

namespace Tests\Unit\PixelTwin;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/pixeltwin/lib/vision.php';

final class VisionTest extends TestCase
{
    private function good(array $over = []): array
    {
        return $over + [
            'is_real_animal' => true,
            'species' => 'cat',
            'person_visible' => false,
            'pet_count' => 1,
            'clear_enough' => true,
            'short_name' => 'grey cat',
            'description' => 'A medium grey cat.',
        ];
    }

    public static function png(int $w = 128, int $h = 128): string
    {
        $im = imagecreatetruecolor($w, $h);
        ob_start();
        imagepng($im);
        return (string) ob_get_clean();
    }

    public function test_good_result_passes(): void
    {
        $this->assertSame(['ok' => true, 'reason' => null], pixeltwin_judge($this->good()));
    }

    public function test_refused_is_unclear(): void
    {
        $this->assertSame('unclear', pixeltwin_judge(['refused' => true])['reason']);
    }

    public function test_not_clear_is_unclear(): void
    {
        $this->assertSame('unclear', pixeltwin_judge($this->good(['clear_enough' => false]))['reason']);
    }

    public function test_not_real_animal(): void
    {
        $this->assertSame('not_animal', pixeltwin_judge($this->good(['is_real_animal' => false]))['reason']);
    }

    public function test_other_species(): void
    {
        $this->assertSame('not_cat_or_dog', pixeltwin_judge($this->good(['species' => 'other']))['reason']);
        $this->assertSame('not_cat_or_dog', pixeltwin_judge($this->good(['species' => 'none']))['reason']);
    }

    public function test_person_visible(): void
    {
        $this->assertSame('person', pixeltwin_judge($this->good(['person_visible' => true]))['reason']);
    }

    public function test_several_pets(): void
    {
        $this->assertSame('several_pets', pixeltwin_judge($this->good(['pet_count' => 2]))['reason']);
        $this->assertSame('several_pets', pixeltwin_judge($this->good(['pet_count' => 0]))['reason']);
    }

    public function test_first_failure_wins_in_order(): void
    {
        $all = $this->good(['clear_enough' => false, 'is_real_animal' => false, 'species' => 'other', 'person_visible' => true, 'pet_count' => 3]);
        $this->assertSame('unclear', pixeltwin_judge($all)['reason']);
        $all['clear_enough'] = true;
        $this->assertSame('not_animal', pixeltwin_judge($all)['reason']);
        $all['is_real_animal'] = true;
        $this->assertSame('not_cat_or_dog', pixeltwin_judge($all)['reason']);
        $all['species'] = 'dog';
        $this->assertSame('person', pixeltwin_judge($all)['reason']);
        $all['person_visible'] = false;
        $this->assertSame('several_pets', pixeltwin_judge($all)['reason']);
    }

    public function test_bad_png_rejected_before_any_call(): void
    {
        $called = false;
        $send = function () use (&$called) {
            $called = true;
            return $this->good();
        };
        $pdo = $GLOBALS['pdo'];
        $pdo->beginTransaction();
        foreach (['not a png', self::png(32, 32), self::png(128, 90), self::png(2000, 2000)] as $bytes) {
            $r = pixeltwin_check_photo($pdo, '76561198000000042', $bytes, $send);
            $this->assertFalse($r['ok']);
            $this->assertSame('bad_image', $r['reason']);
        }
        $pdo->rollBack();
        $this->assertFalse($called);
    }
}
