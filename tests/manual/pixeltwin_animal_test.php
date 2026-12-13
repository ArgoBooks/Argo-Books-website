<?php
// Makes an animal's test pet through the real pipeline on local Laragon, spending real PixelLab credit. Commands: read-me/Pixel-twin.md, "Testing a new animal".

const PT_PROJECT = 'C:/Users/evand/Desktop/Pixel Twin';
const PT_LEDGER = PT_PROJECT . '/tools/art/ledger.csv';
const PT_STEAM_ID = '76561190000000001';
const PT_MAX_CAP = 15.0;
const PT_MAX_TRIES = 3;
const PT_ESTIMATE = ['drawing' => 0.12, 'clips' => 0.16, 'clip' => 0.03, 'text' => 0.06];
const PT_POLL_SECONDS = 6;
const PT_WAIT_LIMIT = ['drawing' => 20 * 60, 'clips' => 40 * 60];
const PT_OPTIONS = ['text', 'fresh', 'note', 'clips', 'cap'];

function pt_fail(string $message, int $code = 1): never
{
    fwrite(STDERR, $message . "\n");
    exit($code);
}

if (PHP_SAPI !== 'cli') {
    exit(1);
}
if (PHP_OS_FAMILY !== 'Windows') {
    pt_fail('Refusing to run: this script runs only on the Windows dev machine.');
}
require_once __DIR__ . '/../../vendor/autoload.php';
Dotenv\Dotenv::createImmutable(__DIR__ . '/../..')->load();
if (($_ENV['APP_ENV'] ?? '') !== 'sandbox' || !in_array($_ENV['DB_HOST'] ?? '', ['localhost', '127.0.0.1'], true) || ($_ENV['DB_NAME'] ?? '') !== 'argo_books') {
    pt_fail('Refusing to run: it needs APP_ENV=sandbox, DB_HOST localhost or 127.0.0.1 and DB_NAME=argo_books, so nothing reaches the shared database.');
}
// The PixelLab account runs 8 jobs at once and the live server uses up to 6, so a local test keeps to 2.
$_ENV['PIXELTWIN_MAX_PIXELLAB_JOBS'] = '2';

$command = $argv[1] ?? '';
$options = [];
$positional = [];
foreach (array_slice($argv, 2) as $arg) {
    if (preg_match('/^--([a-z]+)(?:=(.*))?$/s', $arg, $m)) {
        if (!in_array($m[1], PT_OPTIONS, true)) {
            pt_fail('Unknown option --' . $m[1]);
        }
        $options[$m[1]] = $m[2] ?? true;
    } else {
        $positional[] = $arg;
    }
}
$capText = $options['cap'] ?? (string) PT_MAX_CAP;
if (!is_string($capText) || !is_numeric($capText) || (float) $capText > PT_MAX_CAP) {
    pt_fail('Refusing to run: --cap must be a number of US dollars no higher than ' . PT_MAX_CAP . ', the whole budget for Part 1.');
}
$cap = (float) $capText;

require_once __DIR__ . '/../../pixeltwin/lib/pipeline.php';
require_once __DIR__ . '/pixeltwin_animal_ledger.php';
if (!$pdo instanceof PDO) {
    pt_fail('Could not connect to the local database.');
}
// pixellab.py writes the ledger's other rows in the computer's own time, so these rows use it too.
if (extension_loaded('intl')) {
    date_default_timezone_set(IntlTimeZone::createDefault()->getID());
}

function pt_animal_dir(string $animal): string
{
    return PT_PROJECT . '/photos/animals/' . $animal;
}

/** @return array{order: ?int, tries: int} */
function pt_state(string $animal): array
{
    $path = pt_animal_dir($animal) . '/state.json';
    $state = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
    return ['order' => isset($state['order']) ? (int) $state['order'] : null, 'tries' => (int) ($state['tries'] ?? 0)];
}

function pt_save_state(string $animal, array $state): void
{
    pixeltwin_write_file(pt_animal_dir($animal) . '/state.json', json_encode($state, JSON_PRETTY_PRINT) . "\n");
}

function pt_check_tries(string $animal, array $state): void
{
    if ($state['tries'] >= PT_MAX_TRIES) {
        pt_fail("$animal has used all " . PT_MAX_TRIES . ' of its tries.', 6);
    }
}

function pt_take_try(string $animal, array &$state): int
{
    pt_check_tries($animal, $state);
    $state['tries']++;
    pt_save_state($animal, $state);
    echo "try {$state['tries']} of " . PT_MAX_TRIES . " for $animal\n";
    return $state['tries'];
}

function pt_check_cap(float $cap, float $estimate): void
{
    $spent = pt_ledger_spent(PT_LEDGER);
    if (round($spent + $estimate, 6) > $cap) {
        pt_fail(sprintf('Stopped by the cap: Part 1 has spent US$%.4f, and this step, estimated at US$%.2f, would pass US$%.2f.', $spent, $estimate, $cap), 4);
    }
}

/**
 * Uses this repo's PixelLab token, or the art account's token in the Pixel Twin game repo's .env, read the way its tools/art/pixellab.py reads it, when this repo's is missing or refused.
 */
function pt_pixellab_ready(): void
{
    try {
        pixellab_call('GET', '/balance');
        return;
    } catch (RuntimeException $e) {
        if (pixeltwin_config()['pixellab_token'] !== '' && !preg_match('/answered HTTP 401\b/', $e->getMessage())) {
            throw $e;
        }
    }
    $token = '';
    foreach (file(PT_PROJECT . '/.env', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        if (str_starts_with($line, 'PIXELLAB_TOKEN=')) {
            $token = trim(explode('=', $line, 2)[1]);
            break;
        }
    }
    if ($token === '') {
        pt_fail('No working PIXELLAB_TOKEN in either .env file.');
    }
    $_ENV['PIXELLAB_TOKEN'] = $token;
    pixellab_call('GET', '/balance');
    echo "using the PixelLab token from the art tools' .env\n";
}

/** @return array{0: float, 1: float} US dollars of credit and subscription generations left */
function pt_balance(): array
{
    $b = pixellab_call('GET', '/balance');
    return [(float) ($b['credits']['usd'] ?? 0), (float) ($b['subscription']['generations'] ?? 0)];
}

/** @return array{0: float, 1: float}|null */
function pt_bill(string $jobId): ?array
{
    $usage = pixellab_call('GET', '/background-jobs/' . rawurlencode($jobId))['usage'] ?? null;
    if (!is_array($usage) || (!isset($usage['usd']) && !isset($usage['generations']))) {
        return null;
    }
    return [(float) ($usage['usd'] ?? 0), (float) ($usage['generations'] ?? 0)];
}

/**
 * When several jobs end in one interval the first row takes the whole balance change, which only makes the cap stricter.
 *
 * @param array<int, string> $running the PixelLab job id each job row had while running, kept between calls
 * @param array{0: float, 1: float} $balance the balance after the last row, kept between calls
 */
function pt_log_ended(PDO $pdo, string $animal, int $orderId, array &$running, array &$balance): void
{
    $ended = [];
    foreach (pixeltwin_jobs_of($pdo, $orderId) as $job) {
        $id = (int) $job['id'];
        $pid = $job['pixellab_job_id'];
        // A PixelLab attempt that failed and was started again leaves only its new id on the row.
        if (isset($running[$id]) && $running[$id] !== $pid) {
            $ended[$running[$id]] = $job['kind'];
            unset($running[$id]);
        }
        if ($pid === null) {
            continue;
        }
        if ($job['status'] === 'running') {
            $running[$id] = $pid;
        } else {
            $ended[$pid] = $job['kind'];
            unset($running[$id]);
        }
    }

    $first = true;
    foreach ($ended as $pid => $kind) {
        $name = PT_TEST_MARK . "$animal/$kind/$pid";
        if (pt_ledger_has(PT_LEDGER, $name)) {
            continue;
        }
        $after = $first ? pt_balance() : $balance;
        pt_ledger_append(PT_LEDGER, 'pipeline-' . $kind, $name, $balance, $after, pt_bill((string) $pid));
        $balance = $after;
        $first = false;
    }
}

function pt_order(PDO $pdo, string $animal, array $state): array
{
    if ($state['order'] === null) {
        pt_fail("$animal has no test order yet. Run start first.");
    }
    $stmt = $pdo->prepare("SELECT * FROM pixeltwin_orders WHERE id = ? AND steam_id = ? AND environment = 'sandbox'");
    $stmt->execute([$state['order'], PT_STEAM_ID]);
    $order = $stmt->fetch();
    if ($order === false) {
        pt_fail("Order {$state['order']} for $animal is not in the local database.");
    }
    return $order;
}

function pt_print_failed_jobs(PDO $pdo, int $orderId): void
{
    foreach (pixeltwin_jobs_of($pdo, $orderId) as $job) {
        if ($job['status'] === 'failed') {
            echo "  {$job['kind']}: {$job['error']}\n";
        }
    }
}

/**
 * Advances the order every few seconds until its drawing or its clips are finished.
 *
 * @param string $stage drawing or clips
 * @param array{0: float, 1: float} $balance the balance before the jobs started
 */
function pt_wait(PDO $pdo, string $animal, int $orderId, string $stage, array $balance): array
{
    $running = [];
    $deadline = time() + PT_WAIT_LIMIT[$stage];
    $last = '';
    while (true) {
        $advanced = pixeltwin_advance($pdo, $orderId);
        pt_log_ended($pdo, $animal, $orderId, $running, $balance);
        $order = pixeltwin_order_row($pdo, $orderId);
        $line = $stage === 'drawing'
            ? 'drawing: ' . $order['status']
            : sprintf('clips: %d of %d done', $advanced['progress']['done'], $advanced['progress']['total']);
        if ($line !== $last) {
            echo date('H:i:s'), ' ', $line, "\n";
            $last = $line;
        }
        if ($order['status'] === ($stage === 'drawing' ? 'drawn' : 'ready')) {
            return $order;
        }
        if ($order['status'] === 'failed' || ($stage === 'drawing' && $order['status'] === 'paid')) {
            pt_print_failed_jobs($pdo, $orderId);
            pt_fail("PixelLab could not finish the $stage ({$order['error_code']}).", 5);
        }
        if (time() >= $deadline) {
            pt_fail(sprintf('Timed out after %d minutes waiting for the %s.', PT_WAIT_LIMIT[$stage] / 60, $stage), 3);
        }
        sleep(PT_POLL_SECONDS);
    }
}

function pt_save_drawing(string $animal, array $order, int $try): void
{
    $path = pt_animal_dir($animal) . "/try{$try}_east.png";
    pixeltwin_write_file($path, (string) file_get_contents(pixeltwin_order_dir((int) $order['id']) . '/east.png'));
    echo "drawing saved to $path\n";
}

function pt_write_frames(string $animal, array $order): void
{
    $result = pixeltwin_result($order);
    if ($result['status'] !== 200) {
        pt_fail('The order has no result: ' . $result['body']['message']);
    }
    $dir = pt_animal_dir($animal) . '/frames';
    pixeltwin_delete_dir($dir);
    pixeltwin_write_file("$dir/character.png", (string) base64_decode($result['body']['character']));
    foreach ($result['body']['clips'] as $kind => $frames) {
        foreach ($frames as $i => $b64) {
            pixeltwin_write_file(sprintf('%s/%s/frame_%02d.png', $dir, $kind, $i), (string) base64_decode($b64));
        }
    }
    echo "frames written to $dir\n";
}

/**
 * Closes a test order: a finished one is delivered, any other one is expired, and both lose their text and stored art.
 */
function pt_close_order(PDO $pdo, array $order): void
{
    $id = (int) $order['id'];
    if (in_array($order['status'], ['drawing', 'animating'], true)) {
        pt_fail("Order $id is still being made. Wait for it with the command that started it before closing it.");
    }
    if (in_array($order['status'], ['ready', 'delivered'], true)) {
        $r = pixeltwin_deliver($pdo, $order);
        if ($r['status'] !== 200) {
            pt_fail('Could not deliver the order: ' . $r['body']['message']);
        }
    } else {
        $pdo->prepare("UPDATE pixeltwin_orders SET status = 'expired', " . PIXELTWIN_CLEAR_PET_TEXT . " WHERE id = ? AND environment = 'sandbox'")->execute([$id]);
        pixeltwin_delete_dir(pixeltwin_order_dir($id));
    }
    echo "closed order $id\n";
}

/**
 * Draws the character from words alone, the way the spike did, and opens a drawn order for it with no tries to redraw.
 */
function pt_start_from_text(PDO $pdo, string $animal, string $subject): array
{
    $profile = pixeltwin_animal($animal);
    $before = pt_balance();
    $r = pixellab_call('POST', '/create-character-pro-flash', [
        'description' => $subject . pixeltwin_draw_suffix($animal), 'image_size' => ['width' => 64, 'height' => 64],
        'template_id' => $profile['template'], 'view' => 'side', 'n_directions' => 8,
    ]);
    $jobId = $r['background_job_id'] ?? null;
    if (!is_string($jobId) || $jobId === '') {
        pt_fail('PixelLab returned no job id for the drawing.', 5);
    }
    $deadline = time() + PT_WAIT_LIMIT['drawing'];
    do {
        sleep(PT_POLL_SECONDS);
        $job = pixellab_job($jobId);
    } while ($job['status'] === 'running' && time() < $deadline);
    pt_ledger_append(PT_LEDGER, 'character-proflash', PT_TEST_MARK . "$animal/character/$jobId", $before, pt_balance(), pt_bill($jobId));

    if ($job['status'] === 'running') {
        pt_fail('Timed out after ' . PT_WAIT_LIMIT['drawing'] / 60 . ' minutes waiting for the drawing.', 3);
    }
    $characterId = $job['character_id'] ?? (is_string($r['character_id'] ?? null) ? $r['character_id'] : null);
    if ($job['status'] === 'failed' || $characterId === null) {
        pt_fail('PixelLab could not draw it: ' . ($job['error'] ?? 'no character came back'), 5);
    }

    $pdo->prepare(
        "INSERT INTO pixeltwin_orders (environment, steam_id, status, species, short_name, description, tries_left, character_id, last_used_at)
         VALUES ('sandbox', ?, 'drawn', ?, ?, ?, 0, ?, NOW())"
    )->execute([PT_STEAM_ID, $animal, mb_substr($subject, 0, 80), $subject, $characterId]);
    $orderId = (int) $pdo->lastInsertId();
    pixeltwin_write_file(pixeltwin_order_dir($orderId) . '/east.png', pixellab_rotation_png($characterId, $profile['start']));
    return pixeltwin_order_row($pdo, $orderId);
}

function pt_start(PDO $pdo, string $animal, array $options, float $cap): void
{
    $state = pt_state($animal);
    if ($state['order'] !== null && !isset($options['fresh'])) {
        pt_fail("$animal already has order {$state['order']}. Add --fresh to start a new one.");
    }
    pt_check_tries($animal, $state);
    $old = $state['order'] === null ? null : pt_order($pdo, $animal, $state);
    $subject = isset($options['text']) ? (is_string($options['text']) ? trim($options['text']) : '') : null;

    if ($subject !== null) {
        if ($subject === '') {
            pt_fail('--text needs the words to draw from, as --text="a ginger and white guinea pig".');
        }
        pt_check_cap($cap, PT_ESTIMATE['text']);
        pt_pixellab_ready();
        if ($old !== null) {
            pt_close_order($pdo, $old);
        }
        $try = pt_take_try($animal, $state);
        $order = pt_start_from_text($pdo, $animal, $subject);
        $state['order'] = (int) $order['id'];
        pt_save_state($animal, $state);
        pt_save_drawing($animal, $order, $try);
        return;
    }

    $photo = PT_PROJECT . "/photos/animals/$animal.png";
    if (!is_file($photo)) {
        pt_fail("There is no photo at $photo. Make one with tools/art/animal_photos.py, or use --text.");
    }
    pt_check_cap($cap, PT_ESTIMATE['drawing']);
    pt_pixellab_ready();
    try {
        $checked = pixeltwin_check_photo($pdo, PT_STEAM_ID, (string) file_get_contents($photo), null, [$animal]);
    } catch (PixelTwinCheckUnavailable $e) {
        pt_fail('The photo check could not reach Gemini: ' . $e->getMessage());
    }
    if (!$checked['ok']) {
        echo "The photo check turned it away: {$checked['reason']}, \"{$checked['message']}\"\n";
        exit(2);
    }
    if ($old !== null) {
        pt_close_order($pdo, $old);
    }
    $orderId = (int) $checked['order']['id'];
    $state['order'] = $orderId;
    $try = pt_take_try($animal, $state);
    $pdo->prepare("UPDATE pixeltwin_orders SET status = 'paid', tries_left = 3 WHERE id = ? AND environment = 'sandbox' AND status = 'checked'")->execute([$orderId]);
    pt_draw($pdo, $animal, pixeltwin_order_row($pdo, $orderId), null, $try);
}

function pt_draw(PDO $pdo, string $animal, array $order, ?string $note, int $try): void
{
    $balance = pt_balance();
    $r = pixeltwin_draw($pdo, $order, $note);
    if ($r['status'] !== 200 || empty($r['body']['success'])) {
        pt_fail('The pipeline would not draw it: ' . ($r['body']['message'] ?? json_encode($r['body'])));
    }
    pt_save_drawing($animal, pt_wait($pdo, $animal, (int) $order['id'], 'drawing', $balance), $try);
}

function pt_redraw(PDO $pdo, string $animal, array $options, float $cap): void
{
    $state = pt_state($animal);
    $order = pt_order($pdo, $animal, $state);
    pt_check_tries($animal, $state);
    if (!in_array($order['status'], ['paid', 'drawn'], true) || (int) $order['tries_left'] < 1) {
        pt_fail('This order cannot be redrawn. On the text route, start again with --fresh and the fix in the words.');
    }
    pt_check_cap($cap, PT_ESTIMATE['drawing']);
    pt_pixellab_ready();
    $try = pt_take_try($animal, $state);
    $note = isset($options['note']) && is_string($options['note']) ? $options['note'] : null;
    pt_draw($pdo, $animal, $order, $note, $try);
}

/**
 * Queues the order's clips with pixeltwin_keep, or picks up the wait when they are already being made.
 */
function pt_keep(PDO $pdo, string $animal, float $cap, bool $retry): void
{
    $order = pt_order($pdo, $animal, pt_state($animal));
    $id = (int) $order['id'];
    if ($order['status'] !== 'animating') {
        if ($retry) {
            if ($order['status'] !== 'failed' || $order['error_code'] !== 'animate_failed') {
                pt_fail('Only an order whose clips PixelLab failed can be retried.');
            }
            $unfinished = count(array_filter(pixeltwin_jobs_of($pdo, $id), static fn(array $j): bool => $j['kind'] !== 'character' && $j['status'] !== 'done'));
            pt_check_cap($cap, PT_ESTIMATE['clip'] * $unfinished);
        } else {
            if ($order['status'] !== 'drawn') {
                pt_fail("Only a drawn order can be kept; this one is {$order['status']}.");
            }
            pt_check_cap($cap, PT_ESTIMATE['clips']);
        }
        pt_pixellab_ready();
        $balance = pt_balance();
        $r = pixeltwin_keep($pdo, $order);
        if ($r['status'] !== 200) {
            pt_fail('The pipeline would not keep it: ' . $r['body']['message']);
        }
    } else {
        pt_pixellab_ready();
        $balance = pt_balance();
    }
    pt_write_frames($animal, pt_wait($pdo, $animal, $id, 'clips', $balance));
}

function pt_redo(PDO $pdo, string $animal, array $options, float $cap): void
{
    $state = pt_state($animal);
    $order = pt_order($pdo, $animal, $state);
    $id = (int) $order['id'];
    if ($order['status'] !== 'ready') {
        pt_fail("Only a ready order can have clips redone; this one is {$order['status']}.");
    }
    $kinds = array_values(array_filter(array_map('trim', explode(',', is_string($options['clips'] ?? null) ? $options['clips'] : ''))));
    $plan = array_column(pixeltwin_clip_plan($animal, ''), 'kind');
    if ($kinds === [] || array_diff($kinds, $plan) !== []) {
        pt_fail('--clips must name clips of this animal, from ' . implode(', ', $plan) . '.');
    }
    // Each follow-up clip starts from the last frame of the clip before it, so it is made again with it.
    foreach (['liedown' => 'sleep_loop', 'pounce' => 'pounce_land', 'head_in' => 'shell'] as $from => $followUp) {
        if (in_array($from, $kinds, true)) {
            $kinds[] = $followUp;
        }
    }
    $kinds = array_values(array_unique($kinds));
    pt_check_tries($animal, $state);
    pt_check_cap($cap, PT_ESTIMATE['clip'] * count($kinds));
    pt_pixellab_ready();
    pt_take_try($animal, $state);

    $in = implode(',', array_fill(0, count($kinds), '?'));
    $pdo->prepare("UPDATE pixeltwin_jobs SET status = 'queued', attempts = 0, error = NULL, pixellab_job_id = NULL, frames = NULL WHERE order_id = ? AND kind IN ($in)")
        ->execute([$id, ...$kinds]);
    foreach ($kinds as $kind) {
        pixeltwin_delete_dir(pixeltwin_order_dir($id) . '/' . $kind);
    }
    $pdo->prepare("UPDATE pixeltwin_orders SET status = 'animating' WHERE id = ? AND environment = 'sandbox' AND status = 'ready'")->execute([$id]);
    echo 'redoing ' . implode(', ', $kinds) . "\n";
    $balance = pt_balance();
    pt_write_frames($animal, pt_wait($pdo, $animal, $id, 'clips', $balance));
}

function pt_spent(): void
{
    printf("Part 1 spend: US\$%.4f\n", pt_ledger_spent(PT_LEDGER));
    foreach (pixeltwin_animal_ids() as $id) {
        $spent = pt_ledger_spent(PT_LEDGER, PT_TEST_MARK . $id . '/');
        if ($spent > 0) {
            printf("  %s: US\$%.4f\n", $id, $spent);
        }
    }
}

if ($command === 'spent') {
    pt_spent();
    exit(0);
}
$animal = $positional[0] ?? '';
if (!in_array($command, ['start', 'redraw', 'keep', 'retry', 'redo', 'finish'], true) || !in_array($animal, pixeltwin_animal_ids(), true)) {
    pt_fail('Usage: php tests/manual/pixeltwin_animal_test.php <start|redraw|keep|retry|redo|finish> <animal> [options], or spent');
}
match ($command) {
    'start' => pt_start($pdo, $animal, $options, $cap),
    'redraw' => pt_redraw($pdo, $animal, $options, $cap),
    'keep' => pt_keep($pdo, $animal, $cap, false),
    'retry' => pt_keep($pdo, $animal, $cap, true),
    'redo' => pt_redo($pdo, $animal, $options, $cap),
    'finish' => pt_close_order($pdo, pt_order($pdo, $animal, pt_state($animal))),
};
