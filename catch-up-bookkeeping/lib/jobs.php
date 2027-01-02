<?php
// A catch-up bookkeeping job is one visitor's upload: its files, the transactions read from them, and whether the finished books were paid for.

require_once __DIR__ . '/../../db_connect.php';
require_once __DIR__ . '/../../rate_limit_helper.php';
require_once __DIR__ . '/../../config/pricing.php';

const CU_MAX_FILES = 60;
const CU_MAX_FILE_BYTES = 15 * 1024 * 1024;
const CU_MAX_LINES = 6000;
const CU_PREVIEW_ROWS = 12;
const CU_PREVIEW_DAYS = 7;
const CU_PAID_DAYS = 60;
const CU_REFUND_DAYS = 30;

/** The link a visitor keeps is the only way back to their books, so it is long and random. */
function cu_new_token(): string
{
    return bin2hex(random_bytes(24));
}

function cu_token_hash(string $token): string
{
    return hash('sha256', $token);
}

function cu_valid_token(mixed $token): bool
{
    return is_string($token) && preg_match('/^[a-f0-9]{48}\z/', $token) === 1;
}

/** Bank lines are private, so everything read from a file is compressed and encrypted before it is stored. */
function cu_pack(array $data): string
{
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    return portal_encrypt(gzcompress($json, 6));
}

function cu_unpack(?string $blob): array
{
    if ($blob === null || $blob === '') {
        return [];
    }
    $json = @gzuncompress(portal_decrypt($blob));
    $data = $json === false ? null : json_decode($json, true);
    return is_array($data) ? $data : [];
}

/** @return array{id: int, token: string} */
function cu_create_job(PDO $pdo, string $audience, string $business, string $ip, string $source): array
{
    cu_purge_expired($pdo);
    $token = cu_new_token();
    $stmt = $pdo->prepare(
        'INSERT INTO catchup_jobs (environment, token_hash, audience, business, ip_hash, source_code, expires_at)
         VALUES (?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? DAY))'
    );
    $stmt->execute([
        current_environment(),
        cu_token_hash($token),
        $audience === 'accountant' ? 'accountant' : 'owner',
        $business === '' ? null : portal_encrypt($business),
        hash('sha256', $ip),
        $source === '' ? null : $source,
        CU_PREVIEW_DAYS,
    ]);
    return ['id' => (int) $pdo->lastInsertId(), 'token' => $token];
}

function cu_job_by_token(PDO $pdo, mixed $token): ?array
{
    if (!cu_valid_token($token)) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT * FROM catchup_jobs WHERE token_hash = ? AND environment = ? AND expires_at > NOW()');
    $stmt->execute([cu_token_hash($token), current_environment()]);
    $job = $stmt->fetch();
    return $job === false ? null : $job;
}

function cu_job_business(array $job): string
{
    try {
        return $job['business'] === null ? '' : portal_decrypt($job['business']);
    } catch (Throwable $e) {
        return '';
    }
}

function cu_is_paid(array $job): bool
{
    return $job['paid_at'] !== null && $job['refunded_at'] === null;
}

/** @return list<array> the job's files in upload order, each with its unpacked detail */
function cu_job_files(PDO $pdo, int $jobId, bool $withDetail = true): array
{
    $stmt = $pdo->prepare('SELECT * FROM catchup_files WHERE job_id = ? ORDER BY id');
    $stmt->execute([$jobId]);
    $files = $stmt->fetchAll();
    foreach ($files as &$file) {
        $file['detail'] = $withDetail ? cu_unpack($file['detail']) : [];
    }
    return $files;
}

function cu_save_file(PDO $pdo, int $jobId, string $name, int $bytes, string $hash, array $result): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO catchup_files (job_id, name, bytes, content_hash, kind, status, line_count, check_status, message, detail)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $jobId,
        mb_substr($name, 0, 200),
        $bytes,
        $hash,
        $result['kind'],
        $result['status'],
        count($result['lines'] ?? []),
        $result['check']['status'] ?? null,
        mb_substr((string) ($result['message'] ?? ''), 0, 250) ?: null,
        cu_pack($result),
    ]);
    return (int) $pdo->lastInsertId();
}

/** Saves the books and moves the job to $status, but only from $from when it is given, so a file added or removed while the books were being worked on still sends them back to uploading. */
function cu_save_books(PDO $pdo, int $jobId, array $books, string $status, ?string $from = null): void
{
    $set = $from === null ? 'status = ?' : 'status = IF(status = ?, ?, status)';
    $stmt = $pdo->prepare("UPDATE catchup_jobs SET books = ?, $set, line_count = ?, currency = ? WHERE id = ? AND environment = ?");
    $stmt->execute(array_merge(
        [cu_pack($books)],
        $from === null ? [$status] : [$from, $status],
        [count($books['lines'] ?? []), $books['currency'] ?? null, $jobId, current_environment()]
    ));
}

function cu_job_by_id(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM catchup_jobs WHERE id = ? AND environment = ?');
    $stmt->execute([$id, current_environment()]);
    $job = $stmt->fetch();
    return $job === false ? null : $job;
}

/** Runs $work on the job as it stands once no other request is working on its books, and returns what $work returns, or null when another request kept them for more than $wait seconds. */
function cu_with_books_lock(PDO $pdo, int $jobId, int $wait, callable $work): mixed
{
    // Two requests that each read, change and save the books would otherwise both start from the same copy, and the later save would undo the earlier one.
    $lock = 'catchup_books_' . $jobId;
    $take = $pdo->prepare('SELECT GET_LOCK(?, ?)');
    $take->execute([$lock, $wait]);
    if ((int) $take->fetchColumn() !== 1) {
        return null;
    }
    try {
        $job = cu_job_by_id($pdo, $jobId);
        return $job === null ? null : $work($job);
    } finally {
        $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);
    }
}

function cu_load_books(array $job): array
{
    try {
        return cu_unpack($job['books']);
    } catch (Throwable $e) {
        error_log('catchup: could not read books for job ' . $job['id'] . ': ' . $e->getMessage());
        return [];
    }
}

/** Runs whenever a job starts, as well as in cron/catchup_purge.php, so expired books go as soon as anyone is using the service. */
function cu_purge_expired(PDO $pdo): int
{
    return cu_purge_expired_batch($pdo, current_environment(), 200)['jobs'];
}

/** @return array{jobs: int, files: int} how many expired jobs of one environment were deleted, oldest first, and how many files went with them */
function cu_purge_expired_batch(PDO $pdo, string $environment, int $limit): array
{
    $stmt = $pdo->prepare('SELECT id FROM catchup_jobs WHERE environment = ? AND expires_at <= NOW() ORDER BY expires_at LIMIT ' . max(1, $limit));
    $stmt->execute([$environment]);
    $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    if ($ids === []) {
        return ['jobs' => 0, 'files' => 0];
    }
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $files = $pdo->prepare("DELETE f FROM catchup_files f JOIN catchup_jobs j ON j.id = f.job_id WHERE j.environment = ? AND j.expires_at <= NOW() AND j.id IN ($marks)");
    $files->execute(array_merge([$environment], $ids));
    $jobs = $pdo->prepare("DELETE FROM catchup_jobs WHERE environment = ? AND expires_at <= NOW() AND id IN ($marks)");
    $jobs->execute(array_merge([$environment], $ids));
    return ['jobs' => $jobs->rowCount(), 'files' => $files->rowCount()];
}

/** The price of one job in cents and its currency, from config/pricing.php. */
function cu_price(): array
{
    $pricing = get_pricing_config();
    return ['cents' => (int) round($pricing['catchup_price'] * 100), 'amount' => (float) $pricing['catchup_price'], 'currency' => $pricing['currency']];
}

function cu_price_label(): string
{
    $price = cu_price();
    $amount = $price['amount'] == floor($price['amount']) ? number_format($price['amount'], 0) : number_format($price['amount'], 2);
    return '$' . $amount . ' ' . $price['currency'];
}

/** The largest file this server takes, in whole megabytes: CU_MAX_FILE_BYTES, or less when PHP's own upload limits are lower. */
function cu_max_file_bytes(): int
{
    $limits = [CU_MAX_FILE_BYTES];
    $upload = @ini_parse_quantity((string) ini_get('upload_max_filesize'));
    $post = @ini_parse_quantity((string) ini_get('post_max_size'));
    if ($upload > 0) {
        $limits[] = $upload;
    }
    // The job token and the multipart wrapping travel in the same body as the file.
    if ($post > 0) {
        $limits[] = $post - 65536;
    }
    return max(1, intdiv(min($limits), 1048576)) * 1048576;
}

function cu_max_file_mb(): int
{
    return intdiv(cu_max_file_bytes(), 1048576);
}

/** Local requests skip the limits so the page can be worked on without waiting a day. */
function cu_is_local(string $ip): bool
{
    return in_array($ip, ['127.0.0.1', '::1'], true) && current_environment() === 'sandbox';
}

function cu_json(int $code, array $body): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** The body of a refused request, for work that answers after a lock is released rather than ending the request at once. */
function cu_error(string $error, string $message): array
{
    return ['ok' => false, 'error' => $error, 'message' => $message];
}

function cu_fail(int $code, string $error, string $message, array $extra = []): never
{
    cu_json($code, cu_error($error, $message) + $extra);
}
