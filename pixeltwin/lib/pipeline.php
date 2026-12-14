<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/animals.php';
require_once __DIR__ . '/orders.php';
require_once __DIR__ . '/photos.php';
require_once __DIR__ . '/pixellab.php';
require_once __DIR__ . '/steam_txn.php';
require_once __DIR__ . '/vision.php';
require_once __DIR__ . '/recovery.php';

const PIXELTWIN_MAX_ATTEMPTS = 2;
const PIXELTWIN_DRAW_STYLE = ', full body seen from the side, filling the frame, clean readable pixel art for a desktop pet, soft shading, light from the upper left, 1-pixel outline in a darker shade of each colour';
const PIXELTWIN_TEMPLATE_ACTIONS = ['idle' => 'idle breathing', 'walk' => 'walking', 'run' => 'running'];
/** Clips added to an animal's plan after its first pets were made, which a pet delivered without them can still be drawn. */
const PIXELTWIN_LATER_CLIPS = ['head_in', 'shell'];

/** The end of the drawing prompt, after the pet's description and any correction. */
function pixeltwin_draw_suffix(string $species): string
{
    return ' ' . pixeltwin_animal($species)['words']['draw_pose'] . PIXELTWIN_DRAW_STYLE;
}

/**
 * @return array<int, array{kind:string, endpoint:string, depends_on:?string, body:array}> the clips in start order: nine, ten for a bird that flies, eleven for a turtle
 */
function pixeltwin_clip_plan(string $species, string $shortName): array
{
    $words = pixeltwin_animal($species)['words'];
    // A delivered pet's words are cleared, so a clip drawn for it later names only its animal.
    if ($shortName === '') {
        $shortName = str_replace('_', ' ', $species);
    }
    $animate = static fn(string $kind, array $motion): array => [
        'kind' => $kind, 'endpoint' => '/animate-character', 'depends_on' => null,
        'body' => ['directions' => ['east'], 'mode' => 'pixminimax', 'keep_first_frame' => true, 'animation_name' => $kind] + $motion,
    ];
    // Birds and crawlers are drawn without an animal template, so each of their clips says what the animal is and how it stands.
    $subject = $words['pose'] === null ? [] : ['subject_description' => $shortName, 'initial_pose' => $words['pose']];
    $clip = static fn(string $kind): array => $words[$kind] === null
        ? $animate($kind, ['template_action' => PIXELTWIN_TEMPLATE_ACTIONS[$kind]])
        : $animate($kind, ['action_description' => $words[$kind], 'frame_count' => 8] + $subject);
    $followUp = static fn(string $kind, string $from, string $description, string $pose): array => [
        'kind' => $kind, 'endpoint' => '/animate-pixminimax', 'depends_on' => $from,
        'body' => [
            'description' => $description, 'frame_count' => 4, 'no_background' => true, 'direction' => 'east',
            'view' => 'side', 'subject_description' => $shortName, 'initial_pose' => $pose,
        ],
    ];

    $kinds = ['idle', 'walk', 'run', 'sit', 'pounce', 'happy', 'liedown'];
    if (isset($words['fly'])) {
        $kinds[] = 'fly';
    }
    if (isset($words['head_in'])) {
        $kinds[] = 'head_in';
    }
    $plan = [
        ...array_map($clip, $kinds),
        $followUp('sleep_loop', 'liedown', $words['sleep'], $words['sleep_pose']),
        $followUp('pounce_land', 'pounce', $words['land'], $words['land_pose']),
    ];
    if (isset($words['shell'])) {
        $plan[] = $followUp('shell', 'head_in', $words['shell'], $words['shell_pose']);
    }
    return $plan;
}

function pixeltwin_clip_count(string $species): int
{
    return count(pixeltwin_clip_plan($species, ''));
}

function pixeltwin_order_dir(int $orderId): string
{
    return pixeltwin_config()['storage_dir'] . '/' . $orderId;
}

function pixeltwin_clip_files(int $orderId, string $kind): array
{
    $files = glob(pixeltwin_order_dir($orderId) . '/' . $kind . '/frame_*.png') ?: [];
    sort($files);
    return $files;
}

function pixeltwin_write_file(string $path, string $bytes): void
{
    if (!is_dir(dirname($path)) && !mkdir(dirname($path), 0755, true) && !is_dir(dirname($path))) {
        throw new RuntimeException('Could not create the storage folder');
    }
    if (file_put_contents($path, $bytes) === false) {
        throw new RuntimeException('Could not store an image');
    }
}

function pixeltwin_delete_dir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    foreach (scandir($dir) as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        $path = $dir . '/' . $entry;
        is_dir($path) ? pixeltwin_delete_dir($path) : unlink($path);
    }
    rmdir($dir);
}

function pixeltwin_pipeline_error(int $status, string $message, string $code): array
{
    return pixeltwin_purchase_error($status, $message, $code);
}

function pixeltwin_order_row(PDO $pdo, int $id): array
{
    $stmt = $pdo->prepare('SELECT * FROM pixeltwin_orders WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch();
}

/**
 * @param string|null $photoPng a re-sent photo, checked and stored only when the order's own photo is gone
 * @param callable|null $send stands in for the call to Gemini in tests
 * @return array{status:int, body:array}
 * @throws PixelTwinCheckUnavailable when a re-sent photo cannot be checked
 */
function pixeltwin_draw(PDO $pdo, array $order, ?string $note, ?string $photoPng = null, ?callable $send = null): array
{
    pixeltwin_touch_order($pdo, (int) $order['id']);
    if (!in_array($order['status'], ['paid', 'drawn'], true)) {
        return pixeltwin_pipeline_error(409, 'That order cannot be drawn right now', 'ORDER_STATE');
    }
    if ((int) $order['tries_left'] < 1) {
        return pixeltwin_pipeline_error(409, 'There are no tries left on this order', 'NO_TRIES');
    }

    $newPhoto = null;
    if ($order['photo_file'] === null || pixeltwin_photo_get($order['photo_file']) === null) {
        if ($photoPng === null) {
            return pixeltwin_pipeline_error(409, 'Your photo was cleared after a day away. Choose it again to keep drawing.', 'PHOTO_EXPIRED');
        }
        if (!pixeltwin_valid_png($photoPng)) {
            return pixeltwin_pipeline_error(400, 'That photo could not be read', 'BAD_IMAGE');
        }
        // A player who paid for an animal that is switched off afterwards still gets that animal drawn.
        $animals = array_values(array_unique([...pixeltwin_animals_on(), $order['species']]));
        // The animal check is the safeguard Steam's AI disclosure relies on, so a photo sent again passes it too.
        $rejection = pixeltwin_photo_rejection($pdo, $photoPng, $send, $animals);
        if ($rejection !== null) {
            return ['status' => 200, 'body' => [
                'success' => false, 'errorCode' => 'PHOTO_REJECTED', 'reason' => $rejection['reason'], 'message' => $rejection['message'],
            ]];
        }
        $newPhoto = pixeltwin_photo_put($photoPng);
    }

    $note = $note === null ? '' : mb_substr(trim($note), 0, 200);
    $own = !$pdo->inTransaction();
    $own && $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            "UPDATE pixeltwin_orders SET tries_left = tries_left - 1, tries_used = tries_used + 1, note = ?, status = 'drawing',
                    character_id = NULL, error_code = NULL, photo_file = COALESCE(?, photo_file)
             WHERE id = ? AND status IN ('paid','drawn') AND tries_left > 0"
        );
        $stmt->execute([$note === '' ? null : $note, $newPhoto, $order['id']]);
        $claimed = $stmt->rowCount() === 1;
        if ($claimed) {
            $pdo->prepare("DELETE FROM pixeltwin_jobs WHERE order_id = ? AND kind = 'character'")->execute([$order['id']]);
            $pdo->prepare("INSERT INTO pixeltwin_jobs (order_id, kind) VALUES (?, 'character')")->execute([$order['id']]);
        }
        $own && $pdo->commit();
    } catch (Throwable $e) {
        $own && $pdo->inTransaction() && $pdo->rollBack();
        pixeltwin_photo_delete($newPhoto);
        throw $e;
    }
    if (!$claimed) {
        pixeltwin_photo_delete($newPhoto);
        return pixeltwin_pipeline_error(409, 'That order cannot be drawn right now', 'ORDER_STATE');
    }

    return ['status' => 200, 'body' => ['success' => true, 'status' => 'drawing', 'order' => pixeltwin_order_public(pixeltwin_order_row($pdo, (int) $order['id']))]];
}

/**
 * Keeps the drawn character and queues the clips; on a failed order only the clips that failed run again.
 *
 * @return array{status:int, body:array}
 */
function pixeltwin_keep(PDO $pdo, array $order): array
{
    $id = (int) $order['id'];
    pixeltwin_touch_order($pdo, $id);
    $retry = $order['status'] === 'failed' && $order['error_code'] === 'animate_failed';
    if ($order['status'] !== 'drawn' && !$retry) {
        return pixeltwin_pipeline_error(409, 'That order cannot be kept right now', 'ORDER_STATE');
    }

    $own = !$pdo->inTransaction();
    $own && $pdo->beginTransaction();
    try {
        if ($retry) {
            $stmt = $pdo->prepare("UPDATE pixeltwin_orders SET status = 'animating', error_code = NULL WHERE id = ? AND status = 'failed' AND error_code = 'animate_failed'");
            $stmt->execute([$id]);
            $claimed = $stmt->rowCount() === 1;
            if ($claimed) {
                $pdo->prepare("UPDATE pixeltwin_jobs SET status = 'queued', attempts = 0, error = NULL, pixellab_job_id = NULL WHERE order_id = ? AND status = 'failed'")->execute([$id]);
            }
        } else {
            $stmt = $pdo->prepare("UPDATE pixeltwin_orders SET status = 'animating', photo_file = NULL, error_code = NULL WHERE id = ? AND status = 'drawn'");
            $stmt->execute([$id]);
            $claimed = $stmt->rowCount() === 1;
            if ($claimed) {
                $insert = $pdo->prepare('INSERT INTO pixeltwin_jobs (order_id, kind, depends_on) VALUES (?, ?, ?)');
                foreach (pixeltwin_clip_plan($order['species'], $order['short_name']) as $clip) {
                    $insert->execute([$id, $clip['kind'], $clip['depends_on']]);
                }
            }
        }
        $own && $pdo->commit();
    } catch (Throwable $e) {
        $own && $pdo->inTransaction() && $pdo->rollBack();
        throw $e;
    }
    if (!$claimed) {
        return pixeltwin_pipeline_error(409, 'That order cannot be kept right now', 'ORDER_STATE');
    }
    if (!$retry) {
        pixeltwin_photo_delete($order['photo_file']);
    }
    return ['status' => 200, 'body' => ['success' => true, 'status' => 'animating', 'order' => pixeltwin_order_public(pixeltwin_order_row($pdo, $id))]];
}

function pixeltwin_jobs_of(PDO $pdo, int $orderId): array
{
    $stmt = $pdo->prepare('SELECT * FROM pixeltwin_jobs WHERE order_id = ? ORDER BY id');
    $stmt->execute([$orderId]);
    return $stmt->fetchAll();
}

/**
 * A running job goes back to the queue while it has attempts left, and is failed for good after that.
 * It changes only the attempt that started the polled PixelLab job, so a stale caller cannot touch a restarted job.
 */
function pixeltwin_job_failed(PDO $pdo, int $jobId, ?string $pixellabJobId, string $error): void
{
    $pdo->prepare("UPDATE pixeltwin_jobs SET status = IF(attempts < ?, 'queued', 'failed'), error = ? WHERE id = ? AND status = 'running' AND pixellab_job_id <=> ?")
        ->execute([PIXELTWIN_MAX_ATTEMPTS, mb_strcut($error, 0, 400), $jobId, $pixellabJobId]);
}

function pixeltwin_job_is_current(PDO $pdo, int $jobId, string $pixellabJobId): bool
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM pixeltwin_jobs WHERE id = ? AND status = 'running' AND pixellab_job_id = ?");
    $stmt->execute([$jobId, $pixellabJobId]);
    return (int) $stmt->fetchColumn() === 1;
}

/**
 * Marks the polled attempt done; false when another run already settled it or the job was restarted.
 */
function pixeltwin_job_done(PDO $pdo, int $jobId, string $pixellabJobId, ?string $characterId, ?int $frames): bool
{
    $stmt = $pdo->prepare("UPDATE pixeltwin_jobs SET status = 'done', character_id = COALESCE(?, character_id), frames = ? WHERE id = ? AND status = 'running' AND pixellab_job_id = ?");
    $stmt->execute([$characterId, $frames, $jobId, $pixellabJobId]);
    return $stmt->rowCount() === 1;
}

function pixeltwin_poll_job(PDO $pdo, array $job): void
{
    $pid = $job['pixellab_job_id'];
    if ($pid === null) {
        return;
    }
    $id = (int) $job['id'];
    $orderDir = pixeltwin_order_dir((int) $job['order_id']);
    try {
        $result = pixellab_job($pid);
        if ($result['status'] === 'running') {
            return;
        }
        if ($result['status'] === 'failed') {
            pixeltwin_job_failed($pdo, $id, $pid, (string) $result['error']);
            return;
        }

        if ($job['kind'] === 'character') {
            $characterId = $result['character_id'] ?? $job['character_id'];
            if ($characterId === null) {
                pixeltwin_job_failed($pdo, $id, $pid, 'PixelLab returned no character');
                return;
            }
            $species = pixeltwin_order_row($pdo, (int) $job['order_id'])['species'];
            // Every animal's start view is stored as east.png, the file the preview, the clips and the result read.
            $view = pixellab_rotation_png($characterId, pixeltwin_animal($species)['start']);
            if (pixeltwin_job_is_current($pdo, $id, $pid)) {
                $temp = $orderDir . '/east.tmp-' . bin2hex(random_bytes(4));
                pixeltwin_write_file($temp, $view);
                rename($temp, $orderDir . '/east.png');
                pixeltwin_job_done($pdo, $id, $pid, $characterId, null);
            }
            return;
        }

        if ($result['frames'] === []) {
            pixeltwin_job_failed($pdo, $id, $pid, 'PixelLab returned no frames');
            return;
        }
        pixeltwin_store_frames($pdo, $job, $result['frames']);
    } catch (RuntimeException $e) {
        error_log('pixeltwin_poll_job: ' . $e->getMessage());
    }
}

/**
 * Writes the frames into a scratch folder and moves it into place whole, so a reader never sees half a clip.
 */
function pixeltwin_store_frames(PDO $pdo, array $job, array $frames): void
{
    $id = (int) $job['id'];
    $pid = $job['pixellab_job_id'];
    $dir = pixeltwin_order_dir((int) $job['order_id']) . '/' . $job['kind'];
    $scratch = $dir . '.tmp-' . bin2hex(random_bytes(4));
    foreach ($frames as $i => $b64) {
        pixeltwin_write_file(sprintf('%s/frame_%02d.png', $scratch, $i), (string) base64_decode($b64));
    }

    $placed = false;
    if (pixeltwin_job_is_current($pdo, $id, $pid) && !is_dir($dir)) {
        $placed = rename($scratch, $dir);
    }
    pixeltwin_delete_dir($scratch);
    if (is_dir($dir) && !pixeltwin_job_done($pdo, $id, $pid, null, count($frames)) && $placed) {
        $stmt = $pdo->prepare("SELECT status FROM pixeltwin_jobs WHERE id = ?");
        $stmt->execute([$id]);
        $stmt->fetchColumn() === 'done' || pixeltwin_delete_dir($dir);
    }
}

/**
 * @return array{0:string, 1:array} the PixelLab path and request body for a claimed job
 */
function pixeltwin_start_request(array $c): array
{
    if ($c['kind'] === 'character') {
        $photo = $c['photo_file'] === null ? null : pixeltwin_photo_get($c['photo_file']);
        if ($photo === null) {
            throw new RuntimeException('The order photo is missing');
        }
        $description = $c['description'] . ($c['note'] !== null ? " Owner's correction: " . $c['note'] : '') . pixeltwin_draw_suffix($c['species']);
        return ['/create-character-pro', [
            'method' => 'create_from_concept', 'template_id' => pixeltwin_animal($c['species'])['template'], 'view' => 'side',
            'image_size' => ['width' => 64, 'height' => 64], 'description' => $description,
            'concept_image' => ['type' => 'base64', 'base64' => base64_encode($photo)],
        ]];
    }

    foreach (pixeltwin_clip_plan($c['species'], $c['short_name']) as $clip) {
        if ($clip['kind'] !== $c['kind']) {
            continue;
        }
        if ($clip['depends_on'] === null) {
            if ($c['order_character_id'] === null) {
                throw new RuntimeException('The order has no character');
            }
            $body = ['character_id' => $c['order_character_id']] + $clip['body'];
            // PixelLab starts a clip from the east view, which does not show this animal side on, so it is given the saved start view.
            if (pixeltwin_animal($c['species'])['start'] !== 'east') {
                $view = pixeltwin_order_dir((int) $c['order_id']) . '/east.png';
                if (!is_file($view)) {
                    throw new RuntimeException('The order has no start view');
                }
                $body['custom_start_frame'] = ['type' => 'base64', 'base64' => base64_encode((string) file_get_contents($view))];
            }
            return [$clip['endpoint'], $body];
        }
        $files = pixeltwin_clip_files((int) $c['order_id'], $clip['depends_on']);
        if ($files === []) {
            throw new RuntimeException('The source clip has no frames');
        }
        $last = (string) file_get_contents(end($files));
        return [$clip['endpoint'], ['first_frame' => ['type' => 'base64', 'base64' => base64_encode($last)]] + $clip['body']];
    }
    throw new RuntimeException('Unknown clip ' . $c['kind']);
}

function pixeltwin_start_job(PDO $pdo, array $c): bool
{
    $id = (int) $c['id'];
    $claim = $pdo->prepare("UPDATE pixeltwin_jobs SET status = 'running', attempts = attempts + 1, error = NULL, pixellab_job_id = NULL WHERE id = ? AND status = 'queued'");
    $claim->execute([$id]);
    if ($claim->rowCount() !== 1) {
        return false;
    }

    try {
        [$path, $body] = pixeltwin_start_request($c);
        $r = pixellab_call('POST', $path, $body);
        $jobId = $r['background_job_id'] ?? ($r['background_job_ids'][0] ?? null);
        if (!is_string($jobId) || $jobId === '') {
            throw new RuntimeException('PixelLab returned no job id');
        }
        $characterId = is_string($r['character_id'] ?? null) ? $r['character_id'] : null;
        $pdo->prepare("UPDATE pixeltwin_jobs SET pixellab_job_id = ?, character_id = ? WHERE id = ? AND status = 'running'")->execute([$jobId, $characterId, $id]);
    } catch (RuntimeException $e) {
        error_log('pixeltwin_start_job: ' . $e->getMessage());
        pixeltwin_job_failed($pdo, $id, null, $e->getMessage());
        return false;
    }
    return true;
}

function pixeltwin_start_queued(PDO $pdo): void
{
    // One lock for every environment, since they share the database and the PixelLab account; a run that cannot get it starts nothing.
    if ((int) $pdo->query("SELECT GET_LOCK('pixeltwin_start', 0)")->fetchColumn() !== 1) {
        return;
    }
    try {
        pixeltwin_start_within_cap($pdo);
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('pixeltwin_start')")->fetchColumn();
    }
}

function pixeltwin_start_within_cap(PDO $pdo): void
{
    $cap = pixeltwin_config()['max_jobs'];
    $running = (int) $pdo->query("SELECT COUNT(*) FROM pixeltwin_jobs WHERE status = 'running'")->fetchColumn();
    // A player usually watches a drawing being made, so drawings start ahead of older orders' clips.
    $stmt = $pdo->prepare(
        "SELECT j.*, o.species, o.short_name, o.description, o.note, o.photo_file, o.character_id AS order_character_id
         FROM pixeltwin_jobs j JOIN pixeltwin_orders o ON o.id = j.order_id
         WHERE j.status = 'queued' AND o.environment = ? AND o.status IN ('drawing','animating','delivered')
         ORDER BY j.kind = 'character' DESC, o.id, j.id"
    );
    $stmt->execute([current_environment()]);
    $source = $pdo->prepare("SELECT status FROM pixeltwin_jobs WHERE order_id = ? AND kind = ?");

    foreach ($stmt->fetchAll() as $candidate) {
        if ($running >= $cap) {
            return;
        }
        if ($candidate['depends_on'] !== null) {
            $source->execute([$candidate['order_id'], $candidate['depends_on']]);
            if ($source->fetchColumn() !== 'done') {
                continue;
            }
        }
        if (pixeltwin_start_job($pdo, $candidate)) {
            $running++;
        }
    }
}

function pixeltwin_settle_order(PDO $pdo, int $orderId): void
{
    $order = pixeltwin_order_row($pdo, $orderId);
    $jobs = [];
    foreach (pixeltwin_jobs_of($pdo, $orderId) as $job) {
        $jobs[$job['kind']] = $job;
    }

    if ($order['status'] === 'drawing' && isset($jobs['character'])) {
        $character = $jobs['character'];
        if ($character['status'] === 'done') {
            $pdo->prepare("UPDATE pixeltwin_orders SET status = 'drawn', character_id = ? WHERE id = ? AND status = 'drawing'")->execute([$character['character_id'], $orderId]);
        } elseif ($character['status'] === 'failed') {
            $pdo->prepare("UPDATE pixeltwin_orders SET status = 'paid', tries_left = tries_left + 1, error_code = 'draw_failed' WHERE id = ? AND status = 'drawing'")->execute([$orderId]);
        }
    } elseif ($order['status'] === 'animating') {
        unset($jobs['character']);
        $statuses = array_column($jobs, 'status');
        if (in_array('failed', $statuses, true)) {
            $pdo->prepare("UPDATE pixeltwin_orders SET status = 'failed', error_code = 'animate_failed' WHERE id = ? AND status = 'animating'")->execute([$orderId]);
        // The order's own clips decide, so one kept before its animal's plan grew still finishes.
        } elseif ($statuses !== [] && count(array_filter($statuses, static fn($s) => $s === 'done')) === count($statuses)) {
            $pdo->prepare("UPDATE pixeltwin_orders SET status = 'ready' WHERE id = ? AND status = 'animating'")->execute([$orderId]);
        }
    }
}

/**
 * Polls the order's running jobs, starts queued ones (this environment, oldest order first), and moves the order along.
 *
 * @return array{order:array, progress:array{done:int, total:int}}
 */
function pixeltwin_advance(PDO $pdo, int $orderId): array
{
    $order = pixeltwin_order_row($pdo, $orderId);
    if ($order['environment'] === current_environment()) {
        foreach (pixeltwin_jobs_of($pdo, $orderId) as $job) {
            if ($job['status'] === 'running') {
                pixeltwin_poll_job($pdo, $job);
            }
        }
        pixeltwin_settle_order($pdo, $orderId);
        pixeltwin_start_queued($pdo);
        pixeltwin_settle_order($pdo, $orderId);
        pixeltwin_touch_order($pdo, $orderId);
    }

    $done = 0;
    $clips = 0;
    foreach (pixeltwin_jobs_of($pdo, $orderId) as $job) {
        $clips += $job['kind'] !== 'character' ? 1 : 0;
        $done += $job['kind'] !== 'character' && $job['status'] === 'done' ? 1 : 0;
    }
    $order = pixeltwin_order_row($pdo, $orderId);
    return ['order' => $order, 'progress' => ['done' => $done, 'total' => $clips > 0 ? $clips : pixeltwin_clip_count($order['species'])]];
}

/** @return string[] the clips of the animal's plan that came after its first pets were made */
function pixeltwin_later_kinds(string $species): array
{
    return array_values(array_intersect(array_column(pixeltwin_clip_plan($species, ''), 'kind'), PIXELTWIN_LATER_CLIPS));
}

/**
 * Draws for a delivered pet the clips its animal gained since it was made, and returns them once they are all done.
 *
 * @return array{status:int, body:array}
 */
function pixeltwin_extras(PDO $pdo, array $order): array
{
    $id = (int) $order['id'];
    $kinds = pixeltwin_later_kinds($order['species']);
    if ($order['status'] !== 'delivered' || $kinds === [] || $order['character_id'] === null) {
        return pixeltwin_pipeline_error(409, 'That pet has nothing new to learn', 'NO_EXTRAS');
    }
    pixeltwin_touch_order($pdo, $id);

    $own = !$pdo->inTransaction();
    $own && $pdo->beginTransaction();
    try {
        // Locking the order lets only one of two calls at once queue the clips.
        $pdo->prepare('SELECT id FROM pixeltwin_orders WHERE id = ? FOR UPDATE')->execute([$id]);
        $have = array_column(pixeltwin_jobs_of($pdo, $id), 'status', 'kind');
        $insert = $pdo->prepare('INSERT INTO pixeltwin_jobs (order_id, kind, depends_on) VALUES (?, ?, ?)');
        $redo = $pdo->prepare("UPDATE pixeltwin_jobs SET status = 'queued', attempts = 0, error = NULL, pixellab_job_id = NULL, frames = NULL WHERE order_id = ? AND kind = ? AND status = 'done'");
        foreach (pixeltwin_clip_plan($order['species'], '') as $clip) {
            if (!in_array($clip['kind'], $kinds, true)) {
                continue;
            }
            if (!isset($have[$clip['kind']])) {
                $insert->execute([$id, $clip['kind'], $clip['depends_on']]);
            // The folder of a delivered order is cleared after a day, so clips finished that long ago are drawn again.
            } elseif ($have[$clip['kind']] === 'done' && pixeltwin_clip_files($id, $clip['kind']) === []) {
                $redo->execute([$id, $clip['kind']]);
            }
        }
        $own && $pdo->commit();
    } catch (Throwable $e) {
        $own && $pdo->inTransaction() && $pdo->rollBack();
        throw $e;
    }

    foreach (pixeltwin_jobs_of($pdo, $id) as $job) {
        if ($job['status'] === 'running' && in_array($job['kind'], $kinds, true)) {
            pixeltwin_poll_job($pdo, $job);
        }
    }
    pixeltwin_start_queued($pdo);

    $status = array_intersect_key(array_column(pixeltwin_jobs_of($pdo, $id), 'status', 'kind'), array_flip($kinds));
    if (in_array('failed', $status, true)) {
        return pixeltwin_pipeline_error(409, 'The new animations could not be drawn', 'EXTRAS_FAILED');
    }
    $done = count(array_filter($status, static fn($s, $kind) => $s === 'done' && pixeltwin_clip_files($id, $kind) !== [], ARRAY_FILTER_USE_BOTH));
    if ($done < count($kinds)) {
        return ['status' => 200, 'body' => ['success' => true, 'status' => 'drawing', 'progress' => ['done' => $done, 'total' => count($kinds)]]];
    }
    $clips = [];
    foreach ($kinds as $kind) {
        $clips[$kind] = array_map(static fn($f) => base64_encode((string) file_get_contents($f)), pixeltwin_clip_files($id, $kind));
    }
    // A website pet is brought back from its kept copy, so the new clips go into that copy too.
    $kept = pixeltwin_kept_path($id);
    $saved = is_file($kept) ? json_decode((string) file_get_contents($kept), true) : null;
    if (is_array($saved) && array_diff_key($clips, $saved['clips'] ?? []) !== []) {
        $saved['clips'] = array_merge($saved['clips'] ?? [], $clips);
        pixeltwin_write_file($kept, json_encode($saved));
    }
    // The first frame of a clip drawn from the character is the character's own side view, which the game lines the frames up with.
    $first = pixeltwin_clip_files($id, $kinds[0])[0];
    return ['status' => 200, 'body' => [
        'success' => true, 'status' => 'done', 'species' => $order['species'],
        'character' => base64_encode((string) file_get_contents($first)), 'clips' => $clips,
    ]];
}

function pixeltwin_order_view(array $advanced): array
{
    $view = ['order' => pixeltwin_order_public($advanced['order']), 'progress' => $advanced['progress']];
    if ($advanced['order']['status'] === 'drawn') {
        $east = pixeltwin_order_dir((int) $advanced['order']['id']) . '/east.png';
        if (is_file($east)) {
            $view['preview'] = base64_encode((string) file_get_contents($east));
        }
    }
    return $view;
}

/**
 * @return array{status:int, body:array}
 */
function pixeltwin_result(array $order): array
{
    if ($order['status'] !== 'ready') {
        return pixeltwin_pipeline_error(409, 'That pet is not ready yet', 'ORDER_STATE');
    }
    $id = (int) $order['id'];
    $clips = [];
    foreach (pixeltwin_clip_plan($order['species'], $order['short_name']) as $clip) {
        $clips[$clip['kind']] = array_map(static fn($f) => base64_encode((string) file_get_contents($f)), pixeltwin_clip_files($id, $clip['kind']));
    }
    $east = pixeltwin_order_dir($id) . '/east.png';
    return ['status' => 200, 'body' => [
        'success' => true, 'species' => $order['species'], 'shortName' => $order['short_name'],
        'character' => base64_encode((string) file_get_contents($east)), 'clips' => $clips,
    ]];
}

// The words about a pet are only needed to draw and animate it, and the privacy policy promises they are deleted after that.
const PIXELTWIN_CLEAR_PET_TEXT = "description = '', short_name = '', note = NULL";

/**
 * @return array{status:int, body:array}
 */
function pixeltwin_deliver(PDO $pdo, array $order): array
{
    $id = (int) $order['id'];
    pixeltwin_touch_order($pdo, $id);
    $staged = $order['status'] === 'ready' && pixeltwin_is_web_player((string) $order['steam_id']) ? pixeltwin_stage_pixel_art($order) : null;
    if ($order['status'] !== 'delivered') {
        $stmt = $pdo->prepare("UPDATE pixeltwin_orders SET status = 'delivered', " . PIXELTWIN_CLEAR_PET_TEXT . " WHERE id = ? AND status = 'ready'");
        $stmt->execute([$id]);
        if ($stmt->rowCount() !== 1) {
            if ($staged !== null) {
                unlink($staged);
            }
            return pixeltwin_pipeline_error(409, 'That pet is not ready yet', 'ORDER_STATE');
        }
    }
    if ($staged !== null) {
        rename($staged, pixeltwin_kept_path($id));
    }
    pixeltwin_delete_dir(pixeltwin_order_dir($id));
    return ['status' => 200, 'body' => ['success' => true, 'status' => 'delivered']];
}

/**
 * @return array<int, array> the player's orders still worth showing in the game
 */
function pixeltwin_orders_for(PDO $pdo, string $steamId): array
{
    $stmt = $pdo->prepare(
        "SELECT * FROM pixeltwin_orders WHERE steam_id = ? AND environment = ?
           AND (status IN ('checked','paid','drawing','drawn','animating','ready') OR (status = 'failed' AND error_code = 'animate_failed'))
         ORDER BY id"
    );
    $stmt->execute([$steamId, current_environment()]);
    return array_map('pixeltwin_order_public', $stmt->fetchAll());
}
