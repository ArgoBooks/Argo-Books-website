<?php
declare(strict_types=1);

namespace Tests\Unit\PixelTwin;

use Tests\Helpers\DatabaseTestCase;

require_once PROJECT_ROOT . '/pixeltwin/lib/pipeline.php';

final class PipelineTest extends DatabaseTestCase
{
    private const STEAM_ID = '76561198000000042';
    private const KEYS = ['APP_ENV', 'PIXELLAB_TOKEN', 'PIXELTWIN_MAX_PIXELLAB_JOBS'];

    private array $savedEnv = [];
    /** @var array<int, array{method:string, path:string, body:?array, headers:array}> */
    private array $calls = [];
    /** @var array<string, array{state:string, frames:array, character:?string}> */
    private array $remote = [];
    private int $nextJob = 0;
    private ?\Closure $duringStart = null;
    private array $orderIds = [];
    private array $photos = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::KEYS as $k) {
            $this->savedEnv[$k] = $_ENV[$k] ?? null;
        }
        $_ENV['APP_ENV'] = 'sandbox';
        $_ENV['PIXELLAB_TOKEN'] = 'test-token';
        $_ENV['PIXELTWIN_MAX_PIXELLAB_JOBS'] = '20';

        pixeltwin_http_fake(function (string $method, string $url, array $headers, ?string $body): array {
            if (str_starts_with($url, 'https://files.test/')) {
                return ['status' => 200, 'body' => 'bytes:' . basename($url)];
            }
            $path = substr($url, strlen(PIXELLAB_BASE));
            $this->calls[] = ['method' => $method, 'path' => $path, 'body' => $body === null ? null : json_decode($body, true), 'headers' => $headers];
            if ($method === 'POST') {
                if ($this->duringStart !== null) {
                    ($this->duringStart)();
                }
                $id = 'pl-' . (++$this->nextJob);
                $this->remote[$id] = ['state' => 'processing', 'frames' => [], 'character' => null];
                if ($path === '/create-character-pro') {
                    $this->remote[$id]['character'] = 'char-' . $this->nextJob;
                    return $this->json(['background_job_id' => $id, 'character_id' => 'char-' . $this->nextJob]);
                }
                return $this->json($path === '/animate-character' ? ['background_job_ids' => [$id]] : ['background_job_id' => $id]);
            }
            if (preg_match('#^/background-jobs/(.+)$#', $path, $m)) {
                $r = $this->remote[$m[1]];
                if ($r['state'] === 'processing') {
                    return $this->json(['status' => 'processing']);
                }
                if ($r['state'] === 'failed') {
                    return $this->json(['status' => 'failed', 'error' => 'bad prompt']);
                }
                if ($r['state'] !== 'completed') {
                    return $this->json(['status' => $r['state']]);
                }
                if (isset($r['last'])) {
                    return $this->json(['status' => 'completed', 'last_response' => $r['last']]);
                }
                return $this->json(['status' => 'completed', 'last_response' => ['images' => $r['frames'], 'character_id' => $r['character']]]);
            }
            if (str_starts_with($path, '/characters/')) {
                return $this->json(['rotation_urls' => ['east' => 'https://files.test/east.png', 'north-east' => 'https://files.test/north-east.png']]);
            }
            return ['status' => 404, 'body' => ''];
        });
    }

    protected function tearDown(): void
    {
        pixeltwin_http_fake(null);
        foreach ($this->savedEnv as $k => $v) {
            if ($v === null) {
                unset($_ENV[$k]);
            } else {
                $_ENV[$k] = $v;
            }
        }
        foreach ($this->orderIds as $id) {
            pixeltwin_delete_dir(pixeltwin_order_dir($id));
        }
        foreach ($this->photos as $p) {
            pixeltwin_photo_delete($p);
        }
        parent::tearDown();
    }

    private function json(array $data): array
    {
        return ['status' => 200, 'body' => json_encode($data)];
    }

    private function png(): string
    {
        $im = imagecreatetruecolor(64, 64);
        ob_start();
        imagepng($im);
        return (string) ob_get_clean();
    }

    private function makeOrder(string $status = 'paid', int $tries = 3, bool $photo = true, string $env = 'sandbox', string $species = 'dog'): array
    {
        $file = $photo ? pixeltwin_photo_put($this->png()) : null;
        $this->photos[] = $file;
        $this->pdo->prepare(
            "INSERT INTO pixeltwin_orders (environment, steam_id, status, species, short_name, description, photo_file, tries_left, last_used_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, '2020-01-01 00:00:00')"
        )->execute([$env, self::STEAM_ID, $status, $species, "brown $species", "A brown $species.", $file, $tries]);
        $id = (int) $this->pdo->lastInsertId();
        $this->orderIds[] = $id;
        return $this->row($id);
    }

    private function row(int $id): array
    {
        return pixeltwin_order_row($this->pdo, $id);
    }

    private function job(int $orderId, string $kind): array|false
    {
        $s = $this->pdo->prepare('SELECT * FROM pixeltwin_jobs WHERE order_id = ? AND kind = ?');
        $s->execute([$orderId, $kind]);
        return $s->fetch();
    }

    private function statuses(int $orderId): array
    {
        $out = [];
        foreach (pixeltwin_jobs_of($this->pdo, $orderId) as $j) {
            $out[$j['kind']] = $j['status'];
        }
        return $out;
    }

    private function postsTo(string $path): array
    {
        return array_values(array_filter($this->calls, static fn($c) => $c['method'] === 'POST' && $c['path'] === $path));
    }

    private function finishJob(string $kind, int $orderId, int $frames = 2): string
    {
        $id = $this->job($orderId, $kind)['pixellab_job_id'];
        $this->remote[$id]['state'] = 'completed';
        $this->remote[$id]['frames'] = array_map(static fn($i) => ['base64' => base64_encode("frame-$id-$i")], range(0, $frames - 1));
        return $id;
    }

    private function failJob(string $kind, int $orderId): void
    {
        $this->remote[$this->job($orderId, $kind)['pixellab_job_id']]['state'] = 'failed';
    }

    private function drawnOrder(string $species = 'dog'): array
    {
        $order = $this->makeOrder('paid', 3, true, 'sandbox', $species);
        $id = (int) $order['id'];
        pixeltwin_draw($this->pdo, $order, null);
        pixeltwin_advance($this->pdo, $id);
        $this->finishJob('character', $id);
        pixeltwin_advance($this->pdo, $id);
        return $this->row($id);
    }

    private function finishRunning(int $orderId, ?string $except = null): void
    {
        foreach (pixeltwin_jobs_of($this->pdo, $orderId) as $j) {
            if ($j['status'] === 'running' && $j['kind'] !== $except) {
                $this->finishJob($j['kind'], $orderId);
            }
        }
    }

    public function test_draw_uses_a_try_and_queues_character(): void
    {
        $order = $this->makeOrder();
        $r = pixeltwin_draw($this->pdo, $order, null);
        $this->assertSame(200, $r['status']);
        $row = $this->row((int) $order['id']);
        $this->assertSame('drawing', $row['status']);
        $this->assertSame(2, (int) $row['tries_left']);
        $this->assertSame(1, (int) $row['tries_used']);
        $this->assertSame('queued', $this->job((int) $order['id'], 'character')['status']);
        $this->assertNotSame('2020-01-01 00:00:00', $row['last_used_at']);
    }

    public function test_draw_refused_without_tries(): void
    {
        $order = $this->makeOrder('paid', 0);
        $r = pixeltwin_draw($this->pdo, $order, null);
        $this->assertSame(409, $r['status']);
        $this->assertSame('paid', $this->row((int) $order['id'])['status']);
        $this->assertFalse($this->job((int) $order['id'], 'character'));
    }

    public function test_draw_refused_in_wrong_status(): void
    {
        $r = pixeltwin_draw($this->pdo, $this->makeOrder('animating'), null);
        $this->assertSame('ORDER_STATE', $r['body']['errorCode']);
    }

    public function test_note_is_added_to_description(): void
    {
        $order = $this->makeOrder();
        pixeltwin_draw($this->pdo, $order, '  make the ears bigger  ');
        $this->assertSame('make the ears bigger', $this->row((int) $order['id'])['note']);
        pixeltwin_advance($this->pdo, (int) $order['id']);
        $call = $this->postsTo('/create-character-pro')[0];
        $body = $call['body'];
        $this->assertSame("A brown dog. Owner's correction: make the ears bigger" . pixeltwin_draw_suffix('dog'), $body['description']);
        $this->assertSame('create_from_concept', $body['method']);
        $this->assertSame('dog', $body['template_id']);
        $this->assertSame('side', $body['view']);
        $this->assertSame(['width' => 64, 'height' => 64], $body['image_size']);
        $this->assertSame(base64_encode($this->png()), $body['concept_image']['base64']);
        $this->assertContains('Authorization: Bearer test-token', $call['headers']);
    }

    public function test_note_is_cut_to_200_characters_and_omitted_when_blank(): void
    {
        $order = $this->makeOrder();
        pixeltwin_draw($this->pdo, $order, str_repeat('x', 300));
        $this->assertSame(200, mb_strlen($this->row((int) $order['id'])['note']));
        $order = $this->makeOrder();
        pixeltwin_draw($this->pdo, $order, '   ');
        pixeltwin_advance($this->pdo, (int) $order['id']);
        $this->assertSame('A brown dog.' . pixeltwin_draw_suffix('dog'), $this->postsTo('/create-character-pro')[1]['body']['description']);
    }

    public function test_draw_suffix_keeps_the_walker_wording(): void
    {
        $this->assertSame(
            ' standing on all four legs, full body seen from the side, filling the frame, clean readable pixel art for a desktop pet, soft shading, light from the upper left, 1-pixel outline in a darker shade of each colour',
            pixeltwin_draw_suffix('dog')
        );
    }

    public function test_birds_and_crawlers_draw_with_their_pose_and_the_custom_template(): void
    {
        foreach (['budgie' => ' perched upright on two feet', 'lizard' => ' low to the ground, stretched out'] as $species => $pose) {
            $order = $this->makeOrder('paid', 3, true, 'sandbox', $species);
            pixeltwin_draw($this->pdo, $order, null);
            pixeltwin_advance($this->pdo, (int) $order['id']);
            $body = array_slice($this->postsTo('/create-character-pro'), -1)[0]['body'];
            $this->assertSame('custom', $body['template_id'], $species);
            $this->assertStringEndsWith($pose . PIXELTWIN_DRAW_STYLE, $body['description'], $species);
        }
    }

    public function test_llama_draws_with_the_horse_template(): void
    {
        $order = $this->makeOrder('paid', 3, true, 'sandbox', 'llama');
        pixeltwin_draw($this->pdo, $order, null);
        pixeltwin_advance($this->pdo, (int) $order['id']);
        $body = $this->postsTo('/create-character-pro')[0]['body'];
        $this->assertSame('horse', $body['template_id']);
        $this->assertSame('A brown llama.' . pixeltwin_draw_suffix('llama'), $body['description']);
        $this->assertStringEndsWith(' standing on all four legs' . PIXELTWIN_DRAW_STYLE, $body['description']);
    }

    public function test_character_done_makes_order_drawn_with_preview(): void
    {
        $order = $this->drawnOrder();
        $this->assertSame('drawn', $order['status']);
        $this->assertSame('char-1', $order['character_id']);
        $view = pixeltwin_order_view(pixeltwin_advance($this->pdo, (int) $order['id']));
        $this->assertSame(base64_encode('bytes:east.png'), $view['preview']);
        $this->assertSame('drawn', $view['order']['status']);
    }

    public function test_failed_character_job_refunds_the_try(): void
    {
        $order = $this->makeOrder();
        $id = (int) $order['id'];
        pixeltwin_draw($this->pdo, $order, null);
        pixeltwin_advance($this->pdo, $id);
        $this->failJob('character', $id);
        pixeltwin_advance($this->pdo, $id);
        $this->assertSame(2, (int) $this->job($id, 'character')['attempts'], 'the first failure is retried');
        $this->assertSame('drawing', $this->row($id)['status']);
        $this->failJob('character', $id);
        pixeltwin_advance($this->pdo, $id);
        $row = $this->row($id);
        $this->assertSame('paid', $row['status']);
        $this->assertSame(3, (int) $row['tries_left']);
        $this->assertSame('draw_failed', $row['error_code']);
        $this->assertSame('failed', $this->job($id, 'character')['status']);
        $this->assertSame('PixelLab job ended as failed: bad prompt', $this->job($id, 'character')['error']);
    }

    public function test_redraw_from_drawn_replaces_character_and_clears_error(): void
    {
        $order = $this->drawnOrder();
        $id = (int) $order['id'];
        $this->assertSame(200, pixeltwin_draw($this->pdo, $order, null)['status']);
        $row = $this->row($id);
        $this->assertNull($row['character_id']);
        $this->assertNull($row['error_code']);
        $this->assertSame('queued', $this->job($id, 'character')['status']);
        pixeltwin_advance($this->pdo, $id);
        $this->assertSame('drawing', $this->row($id)['status']);
        $this->finishJob('character', $id);
        pixeltwin_advance($this->pdo, $id);
        $this->assertSame('drawn', $this->row($id)['status']);
        $this->assertSame('char-2', $this->row($id)['character_id']);
    }

    public function test_double_draw_spends_only_one_try(): void
    {
        $order = $this->makeOrder();
        $first = pixeltwin_draw($this->pdo, $order, null);
        $second = pixeltwin_draw($this->pdo, $order, null);
        $this->assertSame(200, $first['status']);
        $this->assertSame(409, $second['status']);
        $this->assertSame(2, (int) $this->row((int) $order['id'])['tries_left']);
        $count = $this->pdo->query("SELECT COUNT(*) FROM pixeltwin_jobs WHERE order_id = {$order['id']}")->fetchColumn();
        $this->assertSame(1, (int) $count);
    }

    public function test_draw_without_photo_gives_photo_expired_and_keeps_tries(): void
    {
        $order = $this->makeOrder('paid', 3, false);
        $r = pixeltwin_draw($this->pdo, $order, null);
        $this->assertSame(409, $r['status']);
        $this->assertSame('PHOTO_EXPIRED', $r['body']['errorCode']);
        $row = $this->row((int) $order['id']);
        $this->assertSame('paid', $row['status']);
        $this->assertSame(3, (int) $row['tries_left']);
    }

    private function vision(array $over = [], int &$asked = 0): callable
    {
        return static function (string $png) use ($over, &$asked): array {
            $asked++;
            return $over + [
                'is_real_animal' => true, 'species' => 'dog', 'person_visible' => false, 'pet_count' => 1,
                'clear_enough' => true, 'short_name' => 'brown dog', 'description' => 'A brown dog.',
            ];
        };
    }

    public function test_draw_with_photo_on_photoless_order_stores_it_and_draws(): void
    {
        $order = $this->makeOrder('paid', 3, false);
        $asked = 0;
        $r = pixeltwin_draw($this->pdo, $order, null, $this->png(), $this->vision([], $asked));
        $this->assertSame(1, $asked);
        $this->assertSame(200, $r['status']);
        $row = $this->row((int) $order['id']);
        $this->photos[] = $row['photo_file'];
        $this->assertNotNull($row['photo_file']);
        $this->assertSame($this->png(), pixeltwin_photo_get($row['photo_file']));
        $this->assertSame(2, (int) $row['tries_left']);
    }

    public function test_draw_rejects_a_bad_photo_and_ignores_one_when_the_order_has_its_own(): void
    {
        $bad = pixeltwin_draw($this->pdo, $this->makeOrder('paid', 3, false), null, 'not a png');
        $this->assertSame('BAD_IMAGE', $bad['body']['errorCode']);

        $order = $this->makeOrder();
        $asked = 0;
        pixeltwin_draw($this->pdo, $order, null, $this->png(), $this->vision([], $asked));
        $this->assertSame($order['photo_file'], $this->row((int) $order['id'])['photo_file']);
        $this->assertSame(0, $asked);
    }

    public function test_a_resent_photo_that_fails_the_animal_check_spends_no_try(): void
    {
        $order = $this->makeOrder('paid', 3, false);
        $r = pixeltwin_draw($this->pdo, $order, 'darker', $this->png(), $this->vision(['person_visible' => true]));
        $this->assertSame(200, $r['status']);
        $this->assertFalse($r['body']['success']);
        $this->assertSame('PHOTO_REJECTED', $r['body']['errorCode']);
        $this->assertSame('person', $r['body']['reason']);
        $this->assertSame(PIXELTWIN_VISION_MESSAGES['person'], $r['body']['message']);
        $row = $this->row((int) $order['id']);
        $this->assertSame('paid', $row['status']);
        $this->assertSame(3, (int) $row['tries_left']);
        $this->assertNull($row['photo_file']);
        $jobs = $this->pdo->query("SELECT COUNT(*) FROM pixeltwin_jobs WHERE order_id = {$order['id']}")->fetchColumn();
        $this->assertSame(0, (int) $jobs);
    }

    public function test_a_resent_photo_keeps_the_paid_orders_animal_after_it_is_switched_off(): void
    {
        $off = array_values(array_diff(pixeltwin_animal_ids(), pixeltwin_animals_on()));
        $this->assertGreaterThanOrEqual(2, count($off), 'two animals are switched off');

        $order = $this->makeOrder('paid', 3, false, 'sandbox', $off[0]);
        $r = pixeltwin_draw($this->pdo, $order, null, $this->png(), $this->vision(['species' => $off[0]]));
        $row = $this->row((int) $order['id']);
        $this->photos[] = $row['photo_file'];
        $this->assertTrue($r['body']['success'], json_encode($r['body']));
        $this->assertSame('drawing', $row['status']);
        $this->assertSame(2, (int) $row['tries_left']);

        $other = $this->makeOrder('paid', 3, false, 'sandbox', $off[0]);
        $r = pixeltwin_draw($this->pdo, $other, null, $this->png(), $this->vision(['species' => $off[1]]));
        $this->assertSame('PHOTO_REJECTED', $r['body']['errorCode']);
        $this->assertSame('unsupported_animal', $r['body']['reason']);
        $this->assertSame(3, (int) $this->row((int) $other['id'])['tries_left']);
    }

    public function test_keep_deletes_photo_and_queues_nine_clips(): void
    {
        $order = $this->drawnOrder();
        $id = (int) $order['id'];
        $path = pixeltwin_photo_path($order['photo_file']);
        $this->assertFileExists($path);
        $this->assertSame(200, pixeltwin_keep($this->pdo, $order)['status']);
        $this->assertFileDoesNotExist($path);
        $row = $this->row($id);
        $this->assertSame('animating', $row['status']);
        $this->assertNull($row['photo_file']);
        $jobs = $this->statuses($id);
        unset($jobs['character']);
        $this->assertSame(['idle', 'walk', 'run', 'sit', 'pounce', 'happy', 'liedown', 'sleep_loop', 'pounce_land'], array_keys($jobs));
        $this->assertSame(['queued'], array_values(array_unique($jobs)));
        $this->assertSame('liedown', $this->job($id, 'sleep_loop')['depends_on']);
        $this->assertSame('pounce', $this->job($id, 'pounce_land')['depends_on']);
    }

    public function test_keep_refused_unless_drawn(): void
    {
        $this->assertSame(409, pixeltwin_keep($this->pdo, $this->makeOrder('paid'))['status']);
    }

    public function test_clip_plan_has_the_clip_settings(): void
    {
        $plan = pixeltwin_clip_plan('cat', 'tabby cat');
        $this->assertCount(9, $plan);
        $byKind = array_column($plan, null, 'kind');
        $this->assertSame('idle breathing', $byKind['idle']['body']['template_action']);
        $this->assertArrayNotHasKey('frame_count', $byKind['idle']['body']);
        $this->assertSame(8, $byKind['sit']['body']['frame_count']);
        $this->assertStringContainsString('curls up into a ball', $byKind['liedown']['body']['action_description']);
        $dogLiedown = array_column(pixeltwin_clip_plan('dog', 'x'), null, 'kind')['liedown'];
        $this->assertStringContainsString('head resting on its front paws', $dogLiedown['body']['action_description']);
        $this->assertSame('tabby cat', $byKind['sleep_loop']['body']['subject_description']);
        $this->assertSame(4, $byKind['pounce_land']['body']['frame_count']);
    }

    public function test_bird_plan_has_ten_written_clips(): void
    {
        $plan = pixeltwin_clip_plan('budgie', 'green budgie');
        $this->assertSame(
            ['idle', 'walk', 'run', 'sit', 'pounce', 'happy', 'liedown', 'fly', 'sleep_loop', 'pounce_land'],
            array_column($plan, 'kind')
        );
        $this->assertSame(10, pixeltwin_clip_count('budgie'));
        $this->assertSame(9, pixeltwin_clip_count('snake'));
        $this->assertNotContains('fly', array_column(pixeltwin_clip_plan('chicken', 'hen'), 'kind'), 'chickens stay on the ground');
        $this->assertSame(9, pixeltwin_clip_count('chicken'));
        $words = pixeltwin_animal('budgie')['words'];
        $byKind = array_column($plan, null, 'kind');

        $idle = $byKind['idle']['body'];
        $this->assertSame($words['idle'], $idle['action_description']);
        $this->assertArrayNotHasKey('template_action', $idle);
        $this->assertSame('green budgie', $idle['subject_description']);
        $this->assertSame('standing upright on two feet', $idle['initial_pose']);

        foreach (array_slice($plan, 0, 8) as $clip) {
            $this->assertSame('/animate-character', $clip['endpoint'], $clip['kind']);
            $this->assertNull($clip['depends_on'], $clip['kind']);
            $this->assertSame($words[$clip['kind']], $clip['body']['action_description'], $clip['kind']);
            $this->assertSame(8, $clip['body']['frame_count'], $clip['kind']);
            $this->assertSame('green budgie', $clip['body']['subject_description'], $clip['kind']);
            $this->assertSame($words['pose'], $clip['body']['initial_pose'], $clip['kind']);
        }
        $this->assertSame($words['sleep'], $byKind['sleep_loop']['body']['description']);
        $this->assertSame($words['sleep_pose'], $byKind['sleep_loop']['body']['initial_pose']);
        $this->assertSame($words['land'], $byKind['pounce_land']['body']['description']);
        $this->assertSame($words['land_pose'], $byKind['pounce_land']['body']['initial_pose']);
        $this->assertSame(4, $byKind['pounce_land']['body']['frame_count']);
    }

    public function test_bird_retry_requeues_only_failed_and_waits_for_ten(): void
    {
        $order = $this->drawnOrder('budgie');
        $id = (int) $order['id'];
        pixeltwin_keep($this->pdo, $order);
        for ($i = 0; $i < 2; $i++) {
            pixeltwin_advance($this->pdo, $id);
            $this->finishRunning($id, 'fly');
        }
        pixeltwin_advance($this->pdo, $id);
        $this->failJob('fly', $id);
        pixeltwin_advance($this->pdo, $id);
        $this->failJob('fly', $id);
        pixeltwin_advance($this->pdo, $id);

        $row = $this->row($id);
        $this->assertSame('failed', $row['status']);
        $this->assertSame('animate_failed', $row['error_code']);
        $jobs = $this->statuses($id);
        unset($jobs['character']);
        $this->assertSame(['fly' => 'failed'], array_diff($jobs, ['done']));
        $this->assertCount(10, $jobs);

        $this->assertSame(200, pixeltwin_keep($this->pdo, $row)['status']);
        $jobs = $this->statuses($id);
        unset($jobs['character']);
        $this->assertSame(['fly' => 'queued'], array_diff($jobs, ['done']));

        pixeltwin_advance($this->pdo, $id);
        $this->assertSame('animating', $this->row($id)['status']);
        $this->finishJob('fly', $id);
        $advanced = pixeltwin_advance($this->pdo, $id);
        $this->assertSame('ready', $this->row($id)['status']);
        $this->assertSame(['done' => 10, 'total' => 10], $advanced['progress']);
        $r = pixeltwin_result($this->row($id));
        $this->assertSame(200, $r['status']);
        $this->assertCount(10, $r['body']['clips']);
        $this->assertCount(2, $r['body']['clips']['fly']);
    }

    public function test_snake_uses_its_north_east_view_for_preview_and_clips(): void
    {
        $order = $this->drawnOrder('snake');
        $id = (int) $order['id'];
        $east = pixeltwin_order_dir($id) . '/east.png';
        $this->assertSame('bytes:north-east.png', file_get_contents($east));
        $view = pixeltwin_order_view(pixeltwin_advance($this->pdo, $id));
        $this->assertSame(base64_encode('bytes:north-east.png'), $view['preview']);

        file_put_contents($east, 'the first drawing');
        $this->assertSame(200, pixeltwin_draw($this->pdo, $this->row($id), null)['status']);
        pixeltwin_advance($this->pdo, $id);
        $this->finishJob('character', $id);
        pixeltwin_advance($this->pdo, $id);
        $this->assertSame('drawn', $this->row($id)['status']);
        $this->assertSame('bytes:north-east.png', file_get_contents($east), 'a second draw replaces the start view');

        pixeltwin_keep($this->pdo, $this->row($id));
        pixeltwin_advance($this->pdo, $id);
        $clips = $this->postsTo('/animate-character');
        $this->assertCount(7, $clips);
        foreach ($clips as $call) {
            $this->assertSame(['type' => 'base64', 'base64' => base64_encode('bytes:north-east.png')], $call['body']['custom_start_frame']);
        }

        $this->finishRunning($id);
        pixeltwin_advance($this->pdo, $id);
        $followUps = $this->postsTo('/animate-pixminimax');
        $this->assertCount(2, $followUps);
        foreach ($followUps as $call) {
            $this->assertArrayNotHasKey('custom_start_frame', $call['body']);
        }
    }

    public function test_dependent_clip_waits_for_its_source_and_gets_last_frame(): void
    {
        $order = $this->drawnOrder();
        $id = (int) $order['id'];
        pixeltwin_keep($this->pdo, $order);
        pixeltwin_advance($this->pdo, $id);
        $this->assertSame('queued', $this->statuses($id)['pounce_land']);
        $this->assertSame('queued', $this->statuses($id)['sleep_loop']);
        $this->assertSame([], $this->postsTo('/animate-pixminimax'));
        $this->assertSame('char-1', $this->postsTo('/animate-character')[0]['body']['character_id']);
        $this->assertArrayNotHasKey('custom_start_frame', $this->postsTo('/animate-character')[0]['body']);

        $pl = $this->finishJob('pounce', $id, 3);
        pixeltwin_advance($this->pdo, $id);
        $calls = $this->postsTo('/animate-pixminimax');
        $this->assertCount(1, $calls);
        $this->assertSame(['type' => 'base64', 'base64' => base64_encode("frame-$pl-2")], $calls[0]['body']['first_frame']);
        $this->assertTrue($calls[0]['body']['no_background']);
        $this->assertSame('running', $this->statuses($id)['pounce_land']);
        $this->assertSame('queued', $this->statuses($id)['sleep_loop']);
        $this->assertFileExists(pixeltwin_order_dir($id) . '/pounce/frame_02.png');
    }

    public function test_a_drawing_starts_before_older_orders_queued_clips(): void
    {
        $older = $this->drawnOrder();
        pixeltwin_keep($this->pdo, $older);
        $newer = $this->makeOrder();
        pixeltwin_draw($this->pdo, $newer, null);
        $_ENV['PIXELTWIN_MAX_PIXELLAB_JOBS'] = '3';

        pixeltwin_advance($this->pdo, (int) $newer['id']);

        $this->assertSame('running', $this->statuses((int) $newer['id'])['character']);
        $this->assertSame(2, array_count_values($this->statuses((int) $older['id']))['running'] ?? 0);
    }

    public function test_global_cap_leaves_extra_jobs_queued(): void
    {
        $_ENV['PIXELTWIN_MAX_PIXELLAB_JOBS'] = '3';
        $order = $this->drawnOrder();
        $id = (int) $order['id'];
        pixeltwin_keep($this->pdo, $order);
        pixeltwin_advance($this->pdo, $id);
        $counts = array_count_values($this->statuses($id));
        $this->assertSame(3, $counts['running']);
        $this->assertSame(6, $counts['queued']);
    }

    public function test_all_clips_done_makes_ready_and_result_has_nine_clips(): void
    {
        $order = $this->drawnOrder();
        $id = (int) $order['id'];
        pixeltwin_keep($this->pdo, $order);
        $advanced = null;
        for ($i = 0; $i < 6 && $this->row($id)['status'] === 'animating'; $i++) {
            pixeltwin_advance($this->pdo, $id);
            $this->finishRunning($id);
            $advanced = pixeltwin_advance($this->pdo, $id);
        }
        $this->assertSame('ready', $this->row($id)['status']);
        $this->assertSame(['done' => 9, 'total' => 9], $advanced['progress']);
        $r = pixeltwin_result($this->row($id));
        $this->assertSame(200, $r['status']);
        $this->assertSame('dog', $r['body']['species']);
        $this->assertSame('brown dog', $r['body']['shortName']);
        $this->assertSame(base64_encode('bytes:east.png'), $r['body']['character']);
        $this->assertCount(9, $r['body']['clips']);
        $this->assertCount(2, $r['body']['clips']['idle']);
    }

    public function test_a_turtle_plan_ends_with_pulling_into_its_shell(): void
    {
        $plan = array_column(pixeltwin_clip_plan('turtle', 'green turtle'), null, 'kind');
        $this->assertSame(11, pixeltwin_clip_count('turtle'));
        $this->assertSame('/animate-character', $plan['head_in']['endpoint']);
        $this->assertNull($plan['head_in']['depends_on']);
        $this->assertSame(pixeltwin_animal('turtle')['words']['head_in'], $plan['head_in']['body']['action_description']);
        $this->assertSame('green turtle', $plan['head_in']['body']['subject_description']);
        $this->assertSame('/animate-pixminimax', $plan['shell']['endpoint']);
        $this->assertSame('head_in', $plan['shell']['depends_on']);
        $this->assertSame(['head_in', 'shell'], pixeltwin_later_kinds('turtle'));
        $this->assertSame([], pixeltwin_later_kinds('snake'));
        $this->assertSame(9, pixeltwin_clip_count('snake'));
    }

    public function test_a_turtle_kept_before_the_shell_clips_still_becomes_ready(): void
    {
        $id = (int) $this->makeOrder('animating', 0, false, 'sandbox', 'turtle')['id'];
        $this->pdo->prepare("UPDATE pixeltwin_orders SET character_id = 'char-old' WHERE id = ?")->execute([$id]);
        $insert = $this->pdo->prepare('INSERT INTO pixeltwin_jobs (order_id, kind, depends_on) VALUES (?, ?, ?)');
        foreach (['idle', 'walk', 'run', 'sit', 'pounce', 'happy', 'liedown'] as $kind) {
            $insert->execute([$id, $kind, null]);
        }
        $insert->execute([$id, 'sleep_loop', 'liedown']);
        $insert->execute([$id, 'pounce_land', 'pounce']);
        $advanced = null;
        for ($i = 0; $i < 6 && $this->row($id)['status'] === 'animating'; $i++) {
            pixeltwin_advance($this->pdo, $id);
            $this->finishRunning($id);
            $advanced = pixeltwin_advance($this->pdo, $id);
        }
        $this->assertSame('ready', $this->row($id)['status']);
        $this->assertSame(['done' => 9, 'total' => 9], $advanced['progress']);
    }

    private function deliveredTurtle(): int
    {
        $id = (int) $this->makeOrder('delivered', 0, false, 'sandbox', 'turtle')['id'];
        $this->pdo->prepare("UPDATE pixeltwin_orders SET character_id = 'char-t', short_name = '', description = '' WHERE id = ?")->execute([$id]);
        return $id;
    }

    public function test_a_delivered_turtle_is_drawn_its_shell_clips_and_gets_them(): void
    {
        $id = $this->deliveredTurtle();

        $first = pixeltwin_extras($this->pdo, $this->row($id));
        $this->assertSame(200, $first['status']);
        $this->assertSame(['done' => 0, 'total' => 2], $first['body']['progress']);
        $this->assertSame(['head_in' => 'running', 'shell' => 'queued'], $this->statuses($id));
        $post = $this->postsTo('/animate-character')[0]['body'];
        $this->assertSame('char-t', $post['character_id']);
        $this->assertSame('turtle', $post['subject_description']);

        $headJob = $this->finishJob('head_in', $id, 3);
        $second = pixeltwin_extras($this->pdo, $this->row($id));
        $this->assertSame(['done' => 1, 'total' => 2], $second['body']['progress']);
        $shell = $this->postsTo('/animate-pixminimax');
        $this->assertCount(1, $shell);
        $this->assertSame(base64_encode("frame-$headJob-2"), $shell[0]['body']['first_frame']['base64']);

        $this->finishJob('shell', $id, 2);
        $done = pixeltwin_extras($this->pdo, $this->row($id));
        $this->assertSame(200, $done['status']);
        $this->assertSame('done', $done['body']['status']);
        $this->assertSame(['head_in', 'shell'], array_keys($done['body']['clips']));
        $this->assertCount(3, $done['body']['clips']['head_in']);
        $this->assertCount(2, $done['body']['clips']['shell']);
        $this->assertSame($done['body']['clips']['head_in'][0], $done['body']['character']);
        $this->assertSame('delivered', $this->row($id)['status']);
    }

    public function test_a_kept_website_turtle_gets_its_new_clips_too(): void
    {
        $id = $this->deliveredTurtle();
        $kept = pixeltwin_kept_path($id);
        pixeltwin_write_file($kept, json_encode(['species' => 'turtle', 'character' => 'east', 'clips' => ['idle' => ['idle-0']]]));
        try {
            pixeltwin_extras($this->pdo, $this->row($id));
            $this->finishJob('head_in', $id, 2);
            pixeltwin_extras($this->pdo, $this->row($id));
            $this->finishJob('shell', $id, 1);
            $done = pixeltwin_extras($this->pdo, $this->row($id));

            $saved = json_decode((string) file_get_contents($kept), true);
            $this->assertSame(['idle', 'head_in', 'shell'], array_keys($saved['clips']));
            $this->assertSame($done['body']['clips']['shell'], $saved['clips']['shell']);
            $this->assertSame('east', $saved['character']);
        } finally {
            @unlink($kept);
        }
    }

    public function test_only_a_delivered_turtle_with_a_drawing_gets_new_clips(): void
    {
        $dog = (int) $this->makeOrder('delivered', 0, false)['id'];
        $this->pdo->prepare("UPDATE pixeltwin_orders SET character_id = 'char-d' WHERE id = ?")->execute([$dog]);
        $ready = (int) $this->makeOrder('ready', 0, false, 'sandbox', 'turtle')['id'];
        $this->pdo->prepare("UPDATE pixeltwin_orders SET character_id = 'char-r' WHERE id = ?")->execute([$ready]);
        $undrawn = (int) $this->makeOrder('delivered', 0, false, 'sandbox', 'turtle')['id'];

        foreach ([$dog, $ready, $undrawn] as $id) {
            $r = pixeltwin_extras($this->pdo, $this->row($id));
            $this->assertSame(409, $r['status']);
            $this->assertSame('NO_EXTRAS', $r['body']['errorCode']);
            $this->assertSame([], $this->statuses($id));
        }
        $this->assertSame([], $this->postsTo('/animate-character'));
    }

    public function test_asking_twice_queues_the_new_clips_once(): void
    {
        $id = $this->deliveredTurtle();
        pixeltwin_extras($this->pdo, $this->row($id));
        pixeltwin_extras($this->pdo, $this->row($id));
        $this->assertCount(2, pixeltwin_jobs_of($this->pdo, $id));
        $this->assertCount(1, $this->postsTo('/animate-character'));
    }

    public function test_new_clips_whose_folder_was_cleared_are_drawn_again(): void
    {
        $id = $this->deliveredTurtle();
        pixeltwin_extras($this->pdo, $this->row($id));
        $this->finishJob('head_in', $id);
        pixeltwin_extras($this->pdo, $this->row($id));
        $this->finishJob('shell', $id);
        $this->assertSame('done', pixeltwin_extras($this->pdo, $this->row($id))['body']['status']);

        pixeltwin_delete_dir(pixeltwin_order_dir($id));
        $again = pixeltwin_extras($this->pdo, $this->row($id));

        $this->assertSame('drawing', $again['body']['status']);
        $this->assertSame(['head_in' => 'running', 'shell' => 'queued'], $this->statuses($id));
        $this->assertCount(2, $this->postsTo('/animate-character'));
    }

    public function test_a_new_clip_that_fails_twice_ends_the_asking(): void
    {
        $id = $this->deliveredTurtle();
        pixeltwin_extras($this->pdo, $this->row($id));
        $this->failJob('head_in', $id);
        pixeltwin_extras($this->pdo, $this->row($id));
        $this->failJob('head_in', $id);

        $r = pixeltwin_extras($this->pdo, $this->row($id));

        $this->assertSame(409, $r['status']);
        $this->assertSame('EXTRAS_FAILED', $r['body']['errorCode']);
    }

    public function test_result_refused_until_ready(): void
    {
        $this->assertSame(409, pixeltwin_result($this->makeOrder('animating'))['status']);
    }

    public function test_done_deletes_storage(): void
    {
        $order = $this->drawnOrder();
        $id = (int) $order['id'];
        $this->assertDirectoryExists(pixeltwin_order_dir($id));
        $this->pdo->prepare("UPDATE pixeltwin_orders SET status = 'ready' WHERE id = ?")->execute([$id]);
        $this->assertSame(200, pixeltwin_deliver($this->pdo, $this->row($id))['status']);
        $this->assertSame('delivered', $this->row($id)['status']);
        $this->assertDirectoryDoesNotExist(pixeltwin_order_dir($id));
        $this->assertSame(200, pixeltwin_deliver($this->pdo, $this->row($id))['status']);
    }

    public function test_done_refused_unless_ready(): void
    {
        $this->assertSame(409, pixeltwin_deliver($this->pdo, $this->makeOrder('drawn'))['status']);
    }

    public function test_done_clears_the_words_about_the_pet_and_keeps_the_order(): void
    {
        $id = (int) $this->makeOrder('ready')['id'];
        $this->pdo->prepare("UPDATE pixeltwin_orders SET note = 'darker grey' WHERE id = ?")->execute([$id]);

        $this->assertSame(200, pixeltwin_deliver($this->pdo, $this->row($id))['status']);

        $row = $this->row($id);
        $this->assertSame('delivered', $row['status']);
        $this->assertSame('', $row['description']);
        $this->assertSame('', $row['short_name']);
        $this->assertNull($row['note']);
        $this->assertSame('dog', $row['species']);
        $this->assertSame(self::STEAM_ID, $row['steam_id']);
    }

    public function test_a_refused_done_keeps_the_words_about_the_pet(): void
    {
        $id = (int) $this->makeOrder('drawn')['id'];
        $this->pdo->prepare("UPDATE pixeltwin_orders SET note = 'darker grey' WHERE id = ?")->execute([$id]);

        pixeltwin_deliver($this->pdo, $this->row($id));

        $row = $this->row($id);
        $this->assertSame('A brown dog.', $row['description']);
        $this->assertSame('brown dog', $row['short_name']);
        $this->assertSame('darker grey', $row['note']);
    }

    public function test_animate_failed_keep_requeues_failed_only(): void
    {
        $order = $this->drawnOrder();
        $id = (int) $order['id'];
        pixeltwin_keep($this->pdo, $order);
        pixeltwin_advance($this->pdo, $id);
        $this->finishJob('walk', $id);
        $this->failJob('idle', $id);
        pixeltwin_advance($this->pdo, $id);
        $this->assertSame(2, (int) $this->job($id, 'idle')['attempts']);
        $this->failJob('idle', $id);
        pixeltwin_advance($this->pdo, $id);
        $row = $this->row($id);
        $this->assertSame('failed', $row['status']);
        $this->assertSame('animate_failed', $row['error_code']);
        $this->assertSame('failed', $this->job($id, 'idle')['status']);

        $callCount = count($this->calls);
        pixeltwin_advance($this->pdo, $id);
        $newPosts = array_filter(array_slice($this->calls, $callCount), static fn($c) => $c['method'] === 'POST');
        $this->assertSame([], $newPosts, 'a failed order starts nothing new');

        $this->assertSame(200, pixeltwin_keep($this->pdo, $row)['status']);
        $row = $this->row($id);
        $this->assertSame('animating', $row['status']);
        $this->assertNull($row['error_code']);
        $idle = $this->job($id, 'idle');
        $this->assertSame('queued', $idle['status']);
        $this->assertSame(0, (int) $idle['attempts']);
        $this->assertNull($idle['error']);
        $this->assertSame('done', $this->job($id, 'walk')['status']);
    }

    public function test_two_concurrent_advances_start_a_job_once(): void
    {
        $order = $this->makeOrder();
        $id = (int) $order['id'];
        pixeltwin_draw($this->pdo, $order, null);
        $nested = false;
        $this->duringStart = function () use ($id, &$nested): void {
            if (!$nested) {
                $nested = true;
                pixeltwin_advance($this->pdo, $id);
            }
        };
        pixeltwin_advance($this->pdo, $id);
        $this->assertCount(1, $this->postsTo('/create-character-pro'));
        $this->assertSame(1, (int) $this->job($id, 'character')['attempts']);
    }

    public function test_a_stale_claim_does_not_start_a_job_already_taken(): void
    {
        $order = $this->makeOrder();
        $id = (int) $order['id'];
        pixeltwin_draw($this->pdo, $order, null);
        $stale = $this->job($id, 'character') + $order + ['order_character_id' => null];
        $this->pdo->prepare("UPDATE pixeltwin_jobs SET status = 'running', attempts = 1 WHERE order_id = ?")->execute([$id]);
        $this->assertFalse(pixeltwin_start_job($this->pdo, $stale));
        $this->assertSame([], $this->postsTo('/create-character-pro'));
        $this->assertSame(1, (int) $this->job($id, 'character')['attempts']);
    }

    public function test_a_failed_start_call_counts_the_attempt_then_fails(): void
    {
        $posts = 0;
        pixeltwin_http_fake(function (string $method) use (&$posts): array {
            $posts += $method === 'POST' ? 1 : 0;
            return ['status' => 500, 'body' => 'boom'];
        });
        $order = $this->makeOrder();
        $id = (int) $order['id'];
        pixeltwin_draw($this->pdo, $order, null);
        pixeltwin_advance($this->pdo, $id);
        $this->assertSame('queued', $this->job($id, 'character')['status'], 'the first failed start is retried');
        pixeltwin_advance($this->pdo, $id);
        $this->assertSame(2, $posts);
        $job = $this->job($id, 'character');
        $this->assertSame('failed', $job['status']);
        $this->assertSame(2, (int) $job['attempts']);
        $this->assertStringNotContainsString('test-token', (string) $job['error']);
        $this->assertSame('paid', $this->row($id)['status']);
        $this->assertSame(3, (int) $this->row($id)['tries_left']);
    }

    public function test_environment_isolation_but_shared_cap(): void
    {
        $_ENV['PIXELTWIN_MAX_PIXELLAB_JOBS'] = '2';
        $mine = $this->makeOrder();
        $other = $this->makeOrder('drawing', 3, true, 'production');
        $this->pdo->prepare("INSERT INTO pixeltwin_jobs (order_id, kind) VALUES (?, 'character')")->execute([$other['id']]);
        $this->pdo->prepare("INSERT INTO pixeltwin_jobs (order_id, kind, status, pixellab_job_id) VALUES (?, 'idle', 'running', 'x')")->execute([$other['id']]);
        pixeltwin_draw($this->pdo, $mine, null);
        pixeltwin_advance($this->pdo, (int) $mine['id']);
        $this->assertSame('running', $this->job((int) $mine['id'], 'character')['status']);
        $this->assertSame('queued', $this->job((int) $other['id'], 'character')['status'], 'the other environment is left alone');

        $second = $this->makeOrder();
        pixeltwin_draw($this->pdo, $second, null);
        pixeltwin_advance($this->pdo, (int) $second['id']);
        $this->assertSame('queued', $this->job((int) $second['id'], 'character')['status'], 'the production running job counts toward the cap');
    }

    public function test_url_frames_are_downloaded(): void
    {
        $order = $this->drawnOrder();
        $id = (int) $order['id'];
        pixeltwin_keep($this->pdo, $order);
        pixeltwin_advance($this->pdo, $id);
        $pid = $this->job($id, 'idle')['pixellab_job_id'];
        $this->remote[$pid]['state'] = 'completed';
        $this->remote[$pid]['frames'] = [['url' => 'https://files.test/a.png'], 'https://files.test/b.png'];
        pixeltwin_advance($this->pdo, $id);
        $this->assertSame('done', $this->job($id, 'idle')['status']);
        $dir = pixeltwin_order_dir($id) . '/idle';
        $this->assertSame('bytes:a.png', file_get_contents("$dir/frame_00.png"));
        $this->assertSame('bytes:b.png', file_get_contents("$dir/frame_01.png"));
    }

    public function test_orders_list_includes_checked_and_animate_failed_only(): void
    {
        $expected = [$this->makeOrder('paid'), $this->makeOrder('ready'), $this->makeOrder('drawn')];
        $retry = $this->makeOrder('failed');
        $this->pdo->prepare("UPDATE pixeltwin_orders SET error_code = 'animate_failed' WHERE id = ?")->execute([$retry['id']]);
        $expected[] = $retry;
        $expected[] = $this->makeOrder('checked');
        $this->makeOrder('failed');
        $this->makeOrder('delivered');
        $this->makeOrder('paying');
        $this->makeOrder('expired');
        $this->makeOrder('paid', 3, true, 'production');
        $ids = array_column(pixeltwin_orders_for($this->pdo, self::STEAM_ID), 'id');
        $this->assertEqualsCanonicalizing(array_map(static fn($o) => (int) $o['id'], $expected), $ids);
    }

    public function test_a_stale_poll_after_a_restart_leaves_the_running_job_alone(): void
    {
        $order = $this->drawnOrder();
        $id = (int) $order['id'];
        pixeltwin_keep($this->pdo, $order);
        pixeltwin_advance($this->pdo, $id);
        $stale = $this->job($id, 'idle');
        $this->remote[$stale['pixellab_job_id']]['state'] = 'failed';
        pixeltwin_advance($this->pdo, $id);
        $restarted = $this->job($id, 'idle');
        $this->assertSame('running', $restarted['status']);
        $this->assertNotSame($stale['pixellab_job_id'], $restarted['pixellab_job_id']);
        $posts = count($this->postsTo('/animate-character'));

        pixeltwin_poll_job($this->pdo, $stale);
        $this->assertSame($restarted, $this->job($id, 'idle'), 'a failure seen by an old poll changes nothing');

        $this->remote[$stale['pixellab_job_id']]['state'] = 'completed';
        $this->remote[$stale['pixellab_job_id']]['frames'] = [['base64' => base64_encode('old')]];
        pixeltwin_poll_job($this->pdo, $stale);
        $this->assertSame($restarted, $this->job($id, 'idle'), 'a completion seen by an old poll changes nothing');
        $this->assertDirectoryDoesNotExist(pixeltwin_order_dir($id) . '/idle');
        $this->assertSame($posts, count($this->postsTo('/animate-character')));
    }

    public function test_frames_come_from_frames_when_images_is_empty(): void
    {
        $order = $this->drawnOrder();
        $id = (int) $order['id'];
        pixeltwin_keep($this->pdo, $order);
        pixeltwin_advance($this->pdo, $id);
        $pid = $this->job($id, 'idle')['pixellab_job_id'];
        $this->remote[$pid]['state'] = 'completed';
        $this->remote[$pid]['last'] = ['images' => [], 'frames' => [['base64' => base64_encode('f0')]]];
        pixeltwin_advance($this->pdo, $id);
        $this->assertSame('done', $this->job($id, 'idle')['status']);
        $this->assertSame('f0', file_get_contents(pixeltwin_order_dir($id) . '/idle/frame_00.png'));
    }

    public function test_an_unknown_job_status_keeps_the_job_running(): void
    {
        $order = $this->drawnOrder();
        $id = (int) $order['id'];
        pixeltwin_keep($this->pdo, $order);
        pixeltwin_advance($this->pdo, $id);
        $this->remote[$this->job($id, 'idle')['pixellab_job_id']]['state'] = 'pending';
        $posts = count($this->postsTo('/animate-character'));
        pixeltwin_advance($this->pdo, $id);
        $job = $this->job($id, 'idle');
        $this->assertSame('running', $job['status']);
        $this->assertSame(1, (int) $job['attempts']);
        $this->assertSame($posts, count($this->postsTo('/animate-character')));
    }

    public function test_a_run_that_cannot_take_the_start_lock_starts_nothing(): void
    {
        $other = new \PDO(
            "mysql:host={$_ENV['DB_HOST']};dbname={$_ENV['DB_NAME']};charset=utf8mb4",
            $_ENV['DB_USERNAME'],
            $_ENV['DB_PASSWORD'],
            [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
        );
        $this->assertSame('1', (string) $other->query("SELECT GET_LOCK('pixeltwin_start', 0)")->fetchColumn());
        try {
            $order = $this->makeOrder();
            pixeltwin_draw($this->pdo, $order, null);
            pixeltwin_advance($this->pdo, (int) $order['id']);
            $this->assertSame('queued', $this->job((int) $order['id'], 'character')['status']);
            $this->assertSame([], $this->postsTo('/create-character-pro'));
        } finally {
            $other->query("SELECT RELEASE_LOCK('pixeltwin_start')")->fetchColumn();
        }
        pixeltwin_advance($this->pdo, (int) $order['id']);
        $this->assertSame('running', $this->job((int) $order['id'], 'character')['status']);
    }
}
