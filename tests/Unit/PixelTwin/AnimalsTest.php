<?php
declare(strict_types=1);

namespace Tests\Unit\PixelTwin;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/pixeltwin/lib/animals.php';

final class AnimalsTest extends TestCase
{
    private const IDS = [
        'cat', 'dog', 'rabbit', 'guinea_pig', 'hamster', 'ferret', 'chinchilla', 'rat', 'hedgehog', 'gerbil', 'mouse',
        'horse', 'donkey', 'llama', 'goat', 'sheep', 'pig',
        'budgie', 'cockatiel', 'parrot', 'canary', 'chicken', 'duck', 'raven', 'lizard', 'turtle', 'snake',
    ];

    public function test_there_are_27_animals_in_order(): void
    {
        $this->assertSame(self::IDS, pixeltwin_animal_ids());
        $this->assertCount(27, pixeltwin_animal_ids());
    }

    public function test_bodies_and_templates_match_the_spec(): void
    {
        $expected = [
            'cat' => ['walker', 'cat'], 'dog' => ['walker', 'dog'],
            'rabbit' => ['walker', 'cat'], 'guinea_pig' => ['walker', 'cat'], 'hamster' => ['walker', 'cat'],
            'ferret' => ['walker', 'cat'], 'chinchilla' => ['walker', 'cat'], 'rat' => ['walker', 'cat'],
            'hedgehog' => ['walker', 'cat'], 'gerbil' => ['walker', 'cat'], 'mouse' => ['walker', 'cat'],
            'horse' => ['walker', 'horse'], 'donkey' => ['walker', 'horse'], 'llama' => ['walker', 'horse'],
            'goat' => ['walker', 'horse'], 'sheep' => ['walker', 'horse'], 'pig' => ['walker', 'horse'],
            'budgie' => ['bird', 'custom'], 'cockatiel' => ['bird', 'custom'], 'parrot' => ['bird', 'custom'],
            'canary' => ['bird', 'custom'], 'chicken' => ['bird', 'custom'], 'duck' => ['bird', 'custom'],
            'raven' => ['bird', 'custom'],
            'lizard' => ['crawler', 'custom'], 'turtle' => ['crawler', 'custom'], 'snake' => ['crawler', 'custom'],
        ];
        $this->assertSame(self::IDS, array_keys($expected));
        foreach ($expected as $id => [$body, $template]) {
            $a = pixeltwin_animal($id);
            $this->assertSame($id, $a['id']);
            $this->assertSame($body, $a['body'], $id);
            $this->assertSame($template, $a['template'], $id);
        }
    }

    public function test_cat_and_dog_are_on_and_every_on_id_is_known(): void
    {
        $this->assertSame(['cat', 'dog'], array_slice(pixeltwin_animals_on(), 0, 2));
        $this->assertSame([], array_diff(pixeltwin_animals_on(), pixeltwin_animal_ids()));
    }

    public function test_every_animal_has_all_its_words(): void
    {
        $always = ['draw_pose', 'sit', 'pounce', 'happy', 'liedown', 'sleep', 'sleep_pose', 'land', 'land_pose'];
        foreach (pixeltwin_animal_ids() as $id) {
            $a = pixeltwin_animal($id);
            $keys = $a['body'] === 'walker' ? $always : array_merge($always, ['pose', 'idle', 'walk', 'run']);
            if ($a['body'] === 'bird' && $id !== 'chicken') {
                $keys[] = 'fly';
            }
            foreach ($keys as $k) {
                $this->assertIsString($a['words'][$k] ?? null, "$id $k");
                $this->assertNotSame('', $a['words'][$k], "$id $k");
            }
            if ($a['body'] === 'walker') {
                $this->assertNull($a['words']['pose'], "$id pose");
                foreach (['idle', 'walk', 'run'] as $k) {
                    // A walker moves with PixelLab's template motion unless its own words replace it, and the cat and dog keep the template.
                    if (in_array($id, ['cat', 'dog'], true)) {
                        $this->assertNull($a['words'][$k], "$id $k");
                    } else {
                        $this->assertTrue($a['words'][$k] === null || (is_string($a['words'][$k]) && $a['words'][$k] !== ''), "$id $k");
                    }
                }
            }
            if ($a['body'] !== 'bird') {
                $this->assertArrayNotHasKey('fly', $a['words'], $id);
            }
            if ($id === 'chicken') {
                $this->assertNull($a['words']['fly'], 'chickens stay on the ground');
            }
        }
    }

    public function test_snake_starts_from_its_north_east_view(): void
    {
        foreach (pixeltwin_animal_ids() as $id) {
            $this->assertSame($id === 'snake' ? 'north-east' : 'east', pixeltwin_animal($id)['start'], $id);
        }
    }

    public function test_dog_and_cat_keep_todays_liedown(): void
    {
        $this->assertSame('lies down on the ground, curls up into a ball with its tail wrapped around its body and its head tucked in, and closes its eyes to sleep', pixeltwin_animal('cat')['words']['liedown']);
        $this->assertSame('lies down on the ground, curls up with its head resting on its front paws and its tail wrapped around its body, and closes its eyes to sleep', pixeltwin_animal('dog')['words']['liedown']);
    }

    public function test_unknown_animal_throws(): void
    {
        $this->expectException(\RuntimeException::class);
        pixeltwin_animal('unicorn');
    }
}
