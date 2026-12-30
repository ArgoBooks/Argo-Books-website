<?php
declare(strict_types=1);

namespace Tests\Unit\PixelTwin;

use Tests\Helpers\DatabaseTestCase;

require_once PROJECT_ROOT . '/pixeltwin/lib/pipeline.php';
require_once PROJECT_ROOT . '/pixeltwin/lib/cron.php';
require_once PROJECT_ROOT . '/pixeltwin/lib/web_txn.php';

final class CronTest extends DatabaseTestCase
{
    private const STEAM_ID = '76561198000000042';
    private const KEYS = ['APP_ENV', 'PIXELLAB_TOKEN', 'PIXELTWIN_MAX_PIXELLAB_JOBS'];

    private array $savedEnv = [];
    private array $orderIds = [];
    private array $photos = [];
    /** @var array<int, string> the PixelLab paths the cron asked about */
    private array $polled = [];
    /** What Steam's QueryTxn answers; null when Steam cannot be reached. */
    private ?string $steamStatus = null;
    /** @var array<int, string> the Steam methods the cron called */
    private array $steamCalls = [];
    /** @var array<string, array>|null the Checkout Sessions Stripe knows, by id; null when Stripe cannot be reached */
    private ?array $stripeSessions = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::KEYS as $k) {
            $this->savedEnv[$k] = $_ENV[$k] ?? null;
        }
        $_ENV['APP_ENV'] = 'sandbox';
        $_ENV['PIXELLAB_TOKEN'] = 'test-token';
        $_ENV['PIXELTWIN_MAX_PIXELLAB_JOBS'] = '20';

        slowsunday_stripe_fake(fn (string $op, mixed $arg): ?array => $this->stripeSessions[$arg] ?? null);
        pixeltwin_http_fake(function (string $method, string $url): array {
            if (str_contains($url, 'partner.steam-api.com')) {
                $this->steamCalls[] = preg_replace('#^.*/(ISteamMicroTxn\w*/\w+)/.*$#', '$1', $url);
                if ($this->steamStatus === null) {
                    return ['status' => 0, 'body' => ''];
                }
                return ['status' => 200, 'body' => json_encode(['response' => ['result' => 'OK', 'params' => ['status' => $this->steamStatus]]])];
            }
            $this->polled[] = $method . ' ' . substr($url, strlen(PIXELLAB_BASE));
            $body = $method === 'POST' ? ['background_job_id' => 'pl-new'] : ['status' => 'processing'];
            return ['status' => 200, 'body' => json_encode($body)];
        });
    }

    protected function tearDown(): void
    {
        pixeltwin_http_fake(null);
        slowsunday_stripe_fake(null);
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

    private function makeWebPaying(array $session): int
    {
        $id = $this->makeOrder('paying', 'NOW() - INTERVAL 25 HOUR', false);
        $this->pdo->prepare('UPDATE pixeltwin_orders SET stripe_session_id = ?, tries_left = 0 WHERE id = ?')->execute(['cs_test_web', $id]);
        $this->stripeSessions = $session === [] ? null : ['cs_test_web' => $session + [
            'id' => 'cs_test_web', 'livemode' => false, 'metadata' => ['pixeltwin_order' => (string) $id, 'environment' => 'sandbox'],
            'amount_total' => 299, 'currency' => 'cad',
        ]];
        return $id;
    }

    public function test_cron_recovers_an_idle_web_payment_stripe_took(): void
    {
        $id = $this->makeWebPaying(['status' => 'complete', 'payment_status' => 'paid', 'customer_details' => ['email' => 'buyer@example.test']]);

        $r = pixeltwin_cron_run($this->pdo);

        $row = $this->order($id);
        $this->assertSame('paid', $row['status']);
        $this->assertSame(3, (int) $row['tries_left']);
        $this->assertSame('A brown dog.', $row['description']);
        $this->assertSame([], $this->steamCalls);
        $this->assertSame(1, $r['payments_recovered']);
        $this->assertSame(0, $r['expired']);
    }

    public function test_cron_expires_an_idle_web_order_whose_page_expired(): void
    {
        $id = $this->makeWebPaying(['status' => 'expired', 'payment_status' => 'unpaid']);

        $r = pixeltwin_cron_run($this->pdo);

        $this->assertSame('expired', $this->order($id)['status']);
        $this->assertSame(1, $r['expired']);
        $this->assertSame(0, $r['payments_recovered']);
    }

    public function test_cron_leaves_an_idle_web_order_when_stripe_is_down(): void
    {
        $id = $this->makeWebPaying([]);

        $r = pixeltwin_cron_run($this->pdo);

        $this->assertSame('paying', $this->order($id)['status']);
        $this->assertSame('A brown dog.', $this->order($id)['description']);
        $this->assertSame(1, $r['payments_unconfirmed']);
        $this->assertSame(0, $r['expired']);
    }

    public function test_cron_leaves_an_idle_web_order_whose_page_is_still_open(): void
    {
        $id = $this->makeWebPaying(['status' => 'open', 'payment_status' => 'unpaid']);

        $r = pixeltwin_cron_run($this->pdo);

        $this->assertSame('paying', $this->order($id)['status']);
        $this->assertSame(1, $r['payments_unconfirmed']);
    }

    public function test_a_web_order_that_changed_session_meanwhile_is_not_expired_by_the_cron(): void
    {
        $id = $this->makeWebPaying(['status' => 'expired', 'payment_status' => 'unpaid']);
        $sessions = $this->stripeSessions;
        slowsunday_stripe_fake(function (string $op, mixed $arg) use ($id, $sessions): ?array {
            $this->pdo->exec("UPDATE pixeltwin_orders SET stripe_session_id = 'cs_test_new' WHERE id = $id");
            return $sessions[$arg] ?? null;
        });

        $r = pixeltwin_cron_run($this->pdo);

        $this->assertSame('paying', $this->order($id)['status']);
        $this->assertSame(0, $r['expired']);
    }

    public function test_the_cron_reports_every_count(): void
    {
        $this->assertSame(
            ['advanced' => 0, 'photos_deleted' => 0, 'expired' => 0, 'folders_deleted' => 0, 'jobs_timed_out' => 0, 'advance_failed' => 0,
             'payments_recovered' => 0, 'payments_unconfirmed' => 0, 'gifts_recovered' => 0, 'gifts_checked' => 0],
            pixeltwin_cron_run($this->pdo)
        );
    }

    private function makePaying(string $env = 'production'): int
    {
        $id = $this->makeOrder('paying', 'NOW() - INTERVAL 25 HOUR', false, $env);
        $this->pdo->prepare('UPDATE pixeltwin_orders SET steam_order_id = ?, tries_left = 0 WHERE id = ?')->execute([random_int(1, PHP_INT_MAX), $id]);
        return $id;
    }

    public function test_a_paying_order_steam_charged_for_becomes_paid_instead_of_expiring(): void
    {
        $_ENV['APP_ENV'] = 'production';
        $this->steamStatus = 'Succeeded';
        $id = $this->makePaying();

        $r = pixeltwin_cron_run($this->pdo);

        $row = $this->order($id);
        $this->assertSame('paid', $row['status']);
        $this->assertSame(3, (int) $row['tries_left']);
        $this->assertSame('A brown dog.', $row['description']);
        $this->assertSame(['ISteamMicroTxn/QueryTxn'], $this->steamCalls);
        $this->assertSame(1, $r['payments_recovered']);
        $this->assertSame(0, $r['expired']);
    }

    public function test_a_recovered_payment_keeps_its_photo_for_another_day(): void
    {
        $_ENV['APP_ENV'] = 'production';
        $this->steamStatus = 'Succeeded';
        $id = $this->makeOrder('paying', 'NOW() - INTERVAL 25 HOUR', true, 'production');
        $this->pdo->prepare('UPDATE pixeltwin_orders SET steam_order_id = ? WHERE id = ?')->execute([random_int(1, PHP_INT_MAX), $id]);
        $photo = $this->order($id)['photo_file'];

        $r = pixeltwin_cron_run($this->pdo);

        $this->assertSame('paid', $this->order($id)['status']);
        $this->assertSame($photo, $this->order($id)['photo_file']);
        $this->assertFileExists(pixeltwin_photo_path($photo));
        $this->assertSame(0, $r['photos_deleted']);
    }

    public function test_an_approved_paying_order_is_finalized_by_the_cron(): void
    {
        $_ENV['APP_ENV'] = 'production';
        $this->steamStatus = 'Approved';
        $id = $this->makePaying();

        $r = pixeltwin_cron_run($this->pdo);

        $this->assertSame('paid', $this->order($id)['status']);
        $this->assertSame(['ISteamMicroTxn/QueryTxn', 'ISteamMicroTxn/FinalizeTxn'], $this->steamCalls);
        $this->assertSame(1, $r['payments_recovered']);
    }

    public function test_a_paying_order_steam_cannot_answer_for_stays_paying(): void
    {
        $_ENV['APP_ENV'] = 'production';
        $id = $this->makePaying();

        $r = pixeltwin_cron_run($this->pdo);

        $this->assertSame('paying', $this->order($id)['status']);
        $this->assertSame('A brown dog.', $this->order($id)['description']);
        $this->assertSame(1, $r['payments_unconfirmed']);
        $this->assertSame(0, $r['expired']);
    }

    public function test_a_paying_order_steam_took_nothing_for_expires(): void
    {
        $_ENV['APP_ENV'] = 'production';
        $this->steamStatus = 'Failed';
        $id = $this->makePaying();

        $r = pixeltwin_cron_run($this->pdo);

        $this->assertSame('expired', $this->order($id)['status']);
        $this->assertSame(1, $r['expired']);
        $this->assertSame(0, $r['payments_recovered']);
    }

    public function test_a_sandbox_cron_leaves_production_paying_orders_to_production(): void
    {
        $this->steamStatus = 'Failed';
        $id = $this->makePaying('production');

        pixeltwin_cron_run($this->pdo);

        $this->assertSame('paying', $this->order($id)['status']);
        $this->assertSame([], $this->steamCalls);
    }

    public function test_a_paying_order_steam_cannot_confirm_for_a_week_expires(): void
    {
        $_ENV['APP_ENV'] = 'production';
        $id = $this->makePaying();
        $this->pdo->exec("UPDATE pixeltwin_orders SET last_used_at = NOW() - INTERVAL 8 DAY WHERE id = $id");

        $r = pixeltwin_cron_run($this->pdo);

        $this->assertSame('expired', $this->order($id)['status']);
        $this->assertSame(0, $r['payments_unconfirmed']);
    }

    public function test_the_production_cron_expires_sandbox_purchases_without_asking_steam(): void
    {
        $_ENV['APP_ENV'] = 'production';
        $id = $this->makePaying('sandbox');

        pixeltwin_cron_run($this->pdo);

        $this->assertSame('expired', $this->order($id)['status']);
        $this->assertSame([], $this->steamCalls);
    }

    public function test_photos_of_another_environment_are_left_for_its_own_cron(): void
    {
        $other = $this->makeOrder('paid', 'NOW() - INTERVAL 25 HOUR', true, 'production');
        $photo = $this->order($other)['photo_file'];

        $r = pixeltwin_cron_run($this->pdo);

        $this->assertSame($photo, $this->order($other)['photo_file']);
        $this->assertFileExists(pixeltwin_photo_path($photo));
        $this->assertSame(0, $r['photos_deleted']);
    }

    public function test_folders_of_another_environment_are_left_for_its_own_cron(): void
    {
        $other = $this->makeOrder('expired', 'NOW()', false, 'production');
        $dir = $this->folder($other);

        pixeltwin_cron_run($this->pdo);

        $this->assertDirectoryExists($dir);
    }

    public function test_running_clips_of_a_failed_order_are_still_collected(): void
    {
        $order = $this->makeOrder('failed', 'NOW() - INTERVAL 2 MINUTE', false);
        $this->pdo->exec("UPDATE pixeltwin_orders SET error_code = 'animate_failed' WHERE id = $order");
        $this->makeJob($order, 'walk', 'failed', 2, 'pl-dead', 'NOW()');
        $this->makeJob($order, 'run', 'running', 1, 'pl-sibling', 'NOW()');
        $quiet = $this->makeOrder('failed', 'NOW() - INTERVAL 2 MINUTE', false);
        $this->makeJob($quiet, 'walk', 'failed', 2, 'pl-quiet', 'NOW()');

        $r = pixeltwin_cron_run($this->pdo);

        $this->assertContains('GET /background-jobs/pl-sibling', $this->polled);
        $this->assertNotContains('GET /background-jobs/pl-quiet', $this->polled);
        $this->assertSame(1, $r['advanced']);
        $this->assertSame('failed', $this->order($order)['status']);
    }

    public function test_running_new_clips_of_a_delivered_pet_are_collected(): void
    {
        $order = $this->makeOrder('delivered', 'NOW() - INTERVAL 2 MINUTE', false);
        $this->makeJob($order, 'head_in', 'running', 1, 'pl-shell', 'NOW()');
        $quiet = $this->makeOrder('delivered', 'NOW() - INTERVAL 2 MINUTE', false);
        $this->makeJob($quiet, 'walk', 'done', 1, 'pl-old', 'NOW()');

        $r = pixeltwin_cron_run($this->pdo);

        $this->assertContains('GET /background-jobs/pl-shell', $this->polled);
        $this->assertNotContains('GET /background-jobs/pl-old', $this->polled);
        $this->assertSame(1, $r['advanced']);
    }
}
