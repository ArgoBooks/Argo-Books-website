<?php
declare(strict_types=1);

namespace Tests\Unit\PixelTwin;

use Tests\Helpers\DatabaseTestCase;

require_once PROJECT_ROOT . '/pixeltwin/lib/pipeline.php';
require_once PROJECT_ROOT . '/pixeltwin/lib/cron.php';

final class CronTest extends DatabaseTestCase
{
    private const STEAM_ID = '76561198000000042';
    private const KEYS = ['APP_ENV', 'PIXELLAB_TOKEN', 'PIXELTWIN_MAX_PIXELLAB_JOBS'];

    private array $savedEnv = [];
    private array $orderIds = [];
    private array $photos = [];
    /** @var array<int, string> the PixelLab paths the cron asked about */
    private array $polled = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::KEYS as $k) {
            $this->savedEnv[$k] = $_ENV[$k] ?? null;
        }
        $_ENV['APP_ENV'] = 'sandbox';
        $_ENV['PIXELLAB_TOKEN'] = 'test-token';
        $_ENV['PIXELTWIN_MAX_PIXELLAB_JOBS'] = '20';

        pixeltwin_http_fake(function (string $method, string $url): array {
            $this->polled[] = $method . ' ' . substr($url, strlen(PIXELLAB_BASE));
            $body = $method === 'POST' ? ['background_job_id' => 'pl-new'] : ['status' => 'processing'];
            return ['status' => 200, 'body' => json_encode($body)];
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

    private function png(): string
    {
        $im = imagecreatetruecolor(64, 64);
        ob_start();
        imagepng($im);
        return (string) ob_get_clean();
    }

    /** @param string $used SQL for last_used_at, e.g. "NOW() - INTERVAL 25 HOUR" */
    private function makeOrder(string $status, string $used = 'NOW()', bool $photo = true, string $env = 'sandbox'): int
    {
        $file = $photo ? pixeltwin_photo_put($this->png()) : null;
        $this->photos[] = $file;
        $this->pdo->prepare(
            "INSERT INTO pixeltwin_orders (environment, steam_id, status, species, short_name, description, photo_file, tries_left, character_id, last_used_at)
             VALUES (?, ?, ?, 'dog', 'brown dog', 'A brown dog.', ?, 2, 'char-1', $used)"
        )->execute([$env, self::STEAM_ID, $status, $file]);
        $id = (int) $this->pdo->lastInsertId();
        $this->orderIds[] = $id;
        return $id;
    }

    private function makeJob(int $orderId, string $kind, string $status, int $attempts, ?string $pid, string $updated): int
    {
        $this->pdo->prepare(
            "INSERT INTO pixeltwin_jobs (order_id, kind, status, attempts, pixellab_job_id, updated_at) VALUES (?, ?, ?, ?, ?, $updated)"
        )->execute([$orderId, $kind, $status, $attempts, $pid]);
        return (int) $this->pdo->lastInsertId();
    }

    private function order(int $id): array
    {
        return $this->pdo->query('SELECT * FROM pixeltwin_orders WHERE id = ' . $id)->fetch();
    }

    private function job(int $id): array
    {
        return $this->pdo->query('SELECT * FROM pixeltwin_jobs WHERE id = ' . $id)->fetch();
    }

    private function folder(int $orderId): string
    {
        $dir = pixeltwin_order_dir($orderId);
        mkdir($dir . '/idle', 0755, true);
        file_put_contents($dir . '/idle/frame_00.png', 'x');
        return $dir;
    }

    public function test_expires_old_unpaid_orders_and_deletes_photos(): void
    {
        $checked = $this->makeOrder('checked', 'NOW() - INTERVAL 25 HOUR');
        $paying = $this->makeOrder('paying', 'NOW() - INTERVAL 25 HOUR');
        $photos = [$this->order($checked)['photo_file'], $this->order($paying)['photo_file']];

        $r = pixeltwin_cron_run($this->pdo);

        foreach ([$checked, $paying] as $id) {
            $row = $this->order($id);
            $this->assertSame('expired', $row['status']);
            $this->assertNull($row['photo_file']);
        }
        foreach ($photos as $p) {
            $this->assertFileDoesNotExist(pixeltwin_photo_path($p));
        }
        $this->assertSame(2, $r['expired']);
        $this->assertSame(2, $r['photos_deleted']);
    }

    public function test_expiring_an_order_clears_the_words_about_the_pet(): void
    {
        $old = $this->makeOrder('checked', 'NOW() - INTERVAL 25 HOUR');
        $recent = $this->makeOrder('checked', 'NOW() - INTERVAL 23 HOUR');
        $paid = $this->makeOrder('paid', 'NOW() - INTERVAL 25 HOUR');
        $this->pdo->prepare("UPDATE pixeltwin_orders SET note = 'darker grey' WHERE id IN (?, ?)")->execute([$old, $paid]);

        pixeltwin_cron_run($this->pdo);

        $expired = $this->order($old);
        $this->assertSame('expired', $expired['status']);
        $this->assertSame('', $expired['description']);
        $this->assertSame('', $expired['short_name']);
        $this->assertNull($expired['note']);
        $this->assertSame('dog', $expired['species']);
        foreach ([$recent, $paid] as $id) {
            $this->assertSame('A brown dog.', $this->order($id)['description']);
            $this->assertSame('brown dog', $this->order($id)['short_name']);
        }
        $this->assertSame('darker grey', $this->order($paid)['note']);
    }

    public function test_keeps_recent_orders(): void
    {
        $id = $this->makeOrder('checked', 'NOW() - INTERVAL 23 HOUR');
        $photo = $this->order($id)['photo_file'];

        $r = pixeltwin_cron_run($this->pdo);

        $this->assertSame('checked', $this->order($id)['status']);
        $this->assertSame($photo, $this->order($id)['photo_file']);
        $this->assertFileExists(pixeltwin_photo_path($photo));
        $this->assertSame(0, $r['expired']);
        $this->assertSame(0, $r['photos_deleted']);
    }

    public function test_deletes_delivered_folders_after_a_day(): void
    {
        $old = $this->makeOrder('delivered', 'NOW() - INTERVAL 25 HOUR', false);
        $recent = $this->makeOrder('delivered', 'NOW() - INTERVAL 1 HOUR', false);
        $oldDir = $this->folder($old);
        $recentDir = $this->folder($recent);

        $r = pixeltwin_cron_run($this->pdo);

        $this->assertDirectoryDoesNotExist($oldDir);
        $this->assertDirectoryExists($recentDir);
        $this->assertSame(1, $r['folders_deleted']);
    }

    public function test_deletes_the_folder_of_an_expired_order(): void
    {
        $id = $this->makeOrder('expired', 'NOW()', false);
        $dir = $this->folder($id);

        $r = pixeltwin_cron_run($this->pdo);

        $this->assertDirectoryDoesNotExist($dir);
        $this->assertSame(1, $r['folders_deleted']);
    }

    public function test_leaves_a_folder_with_no_order_row_alone(): void
    {
        $dir = $this->folder(987654321);
        $this->orderIds[] = 987654321;

        pixeltwin_cron_run($this->pdo);

        $this->assertDirectoryExists($dir);
    }

    public function test_deletes_the_photo_of_a_paid_order_unused_for_a_day_and_keeps_the_order(): void
    {
        $paid = $this->makeOrder('paid', 'NOW() - INTERVAL 25 HOUR');
        $drawn = $this->makeOrder('drawn', 'NOW() - INTERVAL 25 HOUR');
        $photos = [$this->order($paid)['photo_file'], $this->order($drawn)['photo_file']];

        $r = pixeltwin_cron_run($this->pdo);

        $this->assertSame('paid', $this->order($paid)['status']);
        $this->assertSame('drawn', $this->order($drawn)['status']);
        $this->assertNull($this->order($paid)['photo_file']);
        $this->assertNull($this->order($drawn)['photo_file']);
        foreach ($photos as $p) {
            $this->assertFileDoesNotExist(pixeltwin_photo_path($p));
        }
        $this->assertSame(2, $r['photos_deleted']);
        $this->assertSame(0, $r['expired']);
    }

    public function test_advances_only_orders_not_polled_in_the_last_minute(): void
    {
        $stale = $this->makeOrder('animating', 'NOW() - INTERVAL 2 MINUTE', false);
        $fresh = $this->makeOrder('animating', 'NOW() - INTERVAL 10 SECOND', false);
        $this->makeJob($stale, 'idle', 'running', 1, 'pl-stale', 'NOW()');
        $this->makeJob($fresh, 'idle', 'running', 1, 'pl-fresh', 'NOW()');

        $r = pixeltwin_cron_run($this->pdo);

        $this->assertSame(1, $r['advanced']);
        $this->assertContains('GET /background-jobs/pl-stale', $this->polled);
        $this->assertNotContains('GET /background-jobs/pl-fresh', $this->polled);
    }

    public function test_does_not_advance_orders_of_another_environment(): void
    {
        $other = $this->makeOrder('animating', 'NOW() - INTERVAL 2 MINUTE', false, 'production');
        $this->makeJob($other, 'idle', 'running', 1, 'pl-other', 'NOW()');

        $r = pixeltwin_cron_run($this->pdo);

        $this->assertSame(0, $r['advanced']);
        $this->assertNotContains('GET /background-jobs/pl-other', $this->polled);
    }

    public function test_times_out_a_job_that_never_got_a_pixellab_id(): void
    {
        $order = $this->makeOrder('animating', 'NOW()', false);
        $stuck = $this->makeJob($order, 'idle', 'running', 1, null, 'NOW() - INTERVAL 11 MINUTE');
        $young = $this->makeJob($order, 'walk', 'running', 1, null, 'NOW() - INTERVAL 9 MINUTE');

        $r = pixeltwin_cron_run($this->pdo);

        $this->assertSame(1, $r['jobs_timed_out']);
        // It went back to the queue as a failed attempt, and the follow-up advance started it again.
        $this->assertSame('running', $this->job($stuck)['status']);
        $this->assertSame(2, (int) $this->job($stuck)['attempts']);
        $this->assertSame('pl-new', $this->job($stuck)['pixellab_job_id']);
        $this->assertSame('running', $this->job($young)['status']);
    }

    public function test_a_job_with_a_pixellab_id_gets_thirty_minutes(): void
    {
        $order = $this->makeOrder('animating', 'NOW()', false);
        $slow = $this->makeJob($order, 'idle', 'running', 2, 'pl-slow', 'NOW() - INTERVAL 29 MINUTE');
        $late = $this->makeJob($order, 'walk', 'running', 2, 'pl-late', 'NOW() - INTERVAL 31 MINUTE');

        $r = pixeltwin_cron_run($this->pdo);

        $this->assertSame(1, $r['jobs_timed_out']);
        $this->assertSame('running', $this->job($slow)['status']);
        $this->assertSame('failed', $this->job($late)['status']);
        $this->assertSame('Timed out', $this->job($late)['error']);
    }

    public function test_a_timed_out_job_with_attempts_left_goes_back_to_the_queue(): void
    {
        $order = $this->makeOrder('animating', 'NOW()', false);
        $job = $this->makeJob($order, 'idle', 'running', 1, 'pl-1', 'NOW() - INTERVAL 31 MINUTE');
        $row = $this->job($job);

        $this->assertTrue(pixeltwin_time_out_job($this->pdo, $row));

        $after = $this->job($job);
        $this->assertSame('queued', $after['status']);
        $this->assertSame(1, (int) $after['attempts']);
    }

    public function test_a_timed_out_character_job_refunds_the_try(): void
    {
        $order = $this->makeOrder('drawing', 'NOW() - INTERVAL 2 MINUTE', false);
        $this->pdo->exec("UPDATE pixeltwin_orders SET tries_left = 1, tries_used = 1 WHERE id = $order");
        $job = $this->makeJob($order, 'character', 'running', 2, 'pl-c', 'NOW() - INTERVAL 40 MINUTE');

        $r = pixeltwin_cron_run($this->pdo);

        $this->assertSame('failed', $this->job($job)['status']);
        $row = $this->order($order);
        $this->assertSame('paid', $row['status']);
        $this->assertSame(2, (int) $row['tries_left']);
        $this->assertSame('draw_failed', $row['error_code']);
        $this->assertSame(1, $r['jobs_timed_out']);
    }

    public function test_a_timed_out_clip_job_fails_the_order(): void
    {
        $order = $this->makeOrder('animating', 'NOW() - INTERVAL 2 MINUTE', false);
        $job = $this->makeJob($order, 'idle', 'running', 2, 'pl-clip', 'NOW() - INTERVAL 40 MINUTE');

        pixeltwin_cron_run($this->pdo);

        $this->assertSame('failed', $this->job($job)['status']);
        $row = $this->order($order);
        $this->assertSame('failed', $row['status']);
        $this->assertSame('animate_failed', $row['error_code']);
    }

    public function test_a_job_restarted_by_another_run_is_left_alone(): void
    {
        $order = $this->makeOrder('animating', 'NOW()', false);
        $job = $this->makeJob($order, 'idle', 'running', 1, null, 'NOW() - INTERVAL 11 MINUTE');
        $stale = $this->job($job);

        // Another run times the job out, starts it again and gets a fresh PixelLab id before this one acts.
        $this->pdo->exec("UPDATE pixeltwin_jobs SET status = 'running', attempts = 2, pixellab_job_id = NULL, updated_at = NOW() WHERE id = $job");

        $this->assertFalse(pixeltwin_time_out_job($this->pdo, $stale));
        $after = $this->job($job);
        $this->assertSame('running', $after['status']);
        $this->assertSame(2, (int) $after['attempts']);
    }

    public function test_the_cron_reports_every_count(): void
    {
        $this->assertSame(
            ['advanced' => 0, 'photos_deleted' => 0, 'expired' => 0, 'folders_deleted' => 0, 'jobs_timed_out' => 0, 'advance_failed' => 0],
            pixeltwin_cron_run($this->pdo)
        );
    }
}
