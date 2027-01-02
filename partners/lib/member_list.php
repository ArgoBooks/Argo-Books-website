<?php
// A partner's member list: reading an uploaded CSV or Excel file, picking its membership number and email columns, and saving only those two, encrypted.

require_once __DIR__ . '/partners.php';
require_once __DIR__ . '/../../profit-analyzer/lib/import/csv_reader.php';
require_once __DIR__ . '/../../profit-analyzer/lib/import/xlsx_reader.php';

/** The largest member list file accepted, in bytes. */
const MEMBER_LIST_MAX_BYTES = 8 * 1024 * 1024;

/** The most rows one member list may have. */
const MEMBER_LIST_MAX_ROWS = 10000;

/** Rows of the file shown under the column matcher. */
const MEMBER_LIST_SAMPLE_ROWS = 5;

/** A cell is cut to this many characters while the list waits to be saved. */
const MEMBER_LIST_CELL_MAX = 120;

/**
 * Reads an uploaded member list into ['headers' => [...], 'rows' => [[row number, cells], ...]], where a row number is the row as a spreadsheet shows it.
 * Returns null when the file can't be read as CSV or Excel, or has no rows under its header.
 */
function member_list_read(string $path, string $fileName): ?array
{
    $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
    if ($extension === 'xlsx') {
        $sheets = pa_read_xlsx($path);
        $matrix = [];
        foreach ($sheets ?? [] as $sheet) {
            if (member_list_has_data($sheet['matrix'])) {
                $matrix = $sheet['matrix'];
                break;
            }
        }
    } elseif (in_array($extension, ['csv', 'txt', 'tsv'], true)) {
        $content = file_get_contents($path);
        $matrix = $content === false ? [] : member_list_csv_matrix($content);
    } else {
        return null;
    }
    return member_list_from_matrix($matrix);
}

/** Whether a matrix has any cell with something in it. */
function member_list_has_data(array $matrix): bool
{
    foreach ($matrix as $row) {
        foreach ($row as $cell) {
            if (trim((string) $cell) !== '') {
                return true;
            }
        }
    }
    return false;
}

/** A CSV file's records, in UTF-8 whatever byte order mark it starts with. */
function member_list_csv_matrix(string $content): array
{
    if (strncmp($content, "\xEF\xBB\xBF", 3) === 0) {
        $content = substr($content, 3);
    } elseif (strncmp($content, "\xFF\xFE", 2) === 0) {
        $content = mb_convert_encoding(substr($content, 2), 'UTF-8', 'UTF-16LE');
    } elseif (strncmp($content, "\xFE\xFF", 2) === 0) {
        $content = mb_convert_encoding(substr($content, 2), 'UTF-8', 'UTF-16BE');
    } elseif (!mb_check_encoding($content, 'UTF-8')) {
        $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
    }
    $content = str_replace(["\r\n", "\r"], "\n", $content);
    $firstLine = '';
    foreach (explode("\n", $content) as $line) {
        if (trim($line) !== '') {
            $firstLine = $line;
            break;
        }
    }
    return pa_csv_parse($content, pa_csv_detect_delimiter($firstLine));
}

/** The header and numbered rows of a matrix: the first row with anything in it is the header, and blank rows are dropped but keep their numbers. */
function member_list_from_matrix(array $matrix): ?array
{
    $headers = null;
    $rows = [];
    $width = 0;
    foreach (array_values($matrix) as $i => $record) {
        $cells = array_map(fn($cell) => mb_substr(trim((string) $cell), 0, MEMBER_LIST_CELL_MAX), (array) $record);
        if (implode('', $cells) === '') {
            continue;
        }
        if ($headers === null) {
            $headers = $cells;
            $width = count($cells);
            continue;
        }
        if (count($rows) >= MEMBER_LIST_MAX_ROWS) {
            break;
        }
        $width = max($width, count($cells));
        $rows[] = [$i + 1, $cells];
    }
    if ($headers === null || $rows === []) {
        return null;
    }
    $headers = array_pad($headers, $width, '');
    foreach ($headers as $c => $header) {
        if ($header === '') {
            $headers[$c] = 'Column ' . ($c + 1);
        }
    }
    return ['headers' => $headers, 'rows' => array_map(fn($row) => [$row[0], array_pad($row[1], $width, '')], $rows)];
}

/** The columns that most likely hold the membership number and the email, as ['number' => index or null, 'email' => index or null]. */
function member_list_guess_columns(array $headers, array $rows): array
{
    $email = null;
    $number = null;
    foreach ($headers as $c => $header) {
        $h = strtolower(trim($header));
        if ($email === null && preg_match('/e-?mail/', $h)) {
            $email = $c;
        } elseif ($number === null && preg_match('/member(ship)?\s*(no|num|number|#|id|code)\b|^member$|^(member|membership|registration|licen[cs]e|cert(ificate)?)\b.*\b(no|number|#|id)\b|^(id|no\.?|number|#)$/', $h)) {
            $number = $c;
        }
    }
    $sample = array_slice($rows, 0, 200);
    if ($email === null) {
        $email = member_list_best_column($headers, $sample, fn($v) => filter_var($v, FILTER_VALIDATE_EMAIL) !== false, [$number]);
    }
    if ($number === null) {
        $number = member_list_best_column($headers, $sample, fn($v) => preg_match('/\d/', $v) === 1 && partner_number_valid($v) && !preg_match('/^\d{4}-\d{2}-\d{2}/', $v), [$email], true);
    }
    return ['number' => $number, 'email' => $email];
}

/** The column where most filled cells pass $test, if more than half of them do; $unique also asks for values that don't repeat. */
function member_list_best_column(array $headers, array $rows, callable $test, array $skip, bool $unique = false): ?int
{
    $best = null;
    $bestShare = 0.5;
    foreach (array_keys($headers) as $c) {
        if (in_array($c, $skip, true)) {
            continue;
        }
        $values = array_values(array_filter(array_map(fn($row) => (string) ($row[1][$c] ?? ''), $rows), fn($v) => $v !== ''));
        if ($values === []) {
            continue;
        }
        if ($unique && count(array_unique($values)) < count($values) * 0.9) {
            continue;
        }
        $share = count(array_filter($values, $test)) / count($values);
        if ($share > $bestShare) {
            $best = $c;
            $bestShare = $share;
        }
    }
    return $best;
}

/**
 * Turns the chosen columns into the rows to save and the rows to skip with their reason.
 * Returns ['ready' => [['row' => n, 'number' => ..., 'email' => ...], ...], 'skipped' => [['row' => n, 'reason' => ...], ...], 'read' => rows read].
 */
function member_list_prepare(array $list, ?int $numberColumn, ?int $emailColumn): array
{
    $ready = [];
    $skipped = [];
    $numbers = [];
    $emails = [];
    foreach ($list['rows'] as [$row, $cells]) {
        $number = $numberColumn === null ? '' : trim((string) ($cells[$numberColumn] ?? ''));
        $email = $emailColumn === null ? '' : strtolower(trim((string) ($cells[$emailColumn] ?? '')));
        if ($number === '' && $email === '') {
            $skipped[] = ['row' => $row, 'reason' => 'No membership number or email'];
            continue;
        }
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $skipped[] = ['row' => $row, 'reason' => "The email isn't a valid address: $email"];
            continue;
        }
        if ($number !== '' && !partner_number_valid($number)) {
            $skipped[] = ['row' => $row, 'reason' => "The membership number has characters a claim can't use: $number"];
            continue;
        }
        $numberKey = $number === '' ? '' : partner_normalise_number($number);
        if ($numberKey !== '' && isset($numbers[$numberKey])) {
            $skipped[] = ['row' => $row, 'reason' => 'Same membership number as row ' . number_format($numbers[$numberKey]) . " ($number)"];
            continue;
        }
        if ($email !== '' && isset($emails[$email])) {
            $skipped[] = ['row' => $row, 'reason' => 'Same email as row ' . number_format($emails[$email]) . " ($email)"];
            continue;
        }
        if ($numberKey !== '') {
            $numbers[$numberKey] = $row;
        }
        if ($email !== '') {
            $emails[$email] = $row;
        }
        $ready[] = ['row' => $row, 'number' => $numberKey, 'email' => $email];
    }
    return ['ready' => $ready, 'skipped' => $skipped, 'read' => count($list['rows'])];
}

/** The identity a member is compared by between two lists: their membership number when they have one, otherwise their email. */
function member_list_identity(?string $numberHash, ?string $emailHash): string
{
    return $numberHash !== null && $numberHash !== '' ? 'n:' . $numberHash : 'e:' . $emailHash;
}

/** How a new list changes the current one, from each list's identities: ['added' => n, 'removed' => n, 'unchanged' => n, 'after' => n]. */
function member_list_compare(array $current, array $new, string $mode): array
{
    $current = array_fill_keys($current, true);
    $new = array_fill_keys($new, true);
    $unchanged = count(array_intersect_key($new, $current));
    $added = count($new) - $unchanged;
    $removed = $mode === 'replace' ? count($current) - $unchanged : 0;
    return ['added' => $added, 'removed' => $removed, 'unchanged' => $unchanged, 'after' => count($current) + $added - $removed];
}

/** The identities of a partner's saved members. */
function member_list_current_identities(PDO $pdo, array $partner): array
{
    $stmt = $pdo->prepare('SELECT number_hash, email_hash FROM partner_members WHERE partner_id = ?');
    $stmt->execute([(int) $partner['id']]);
    return array_map(fn($m) => member_list_identity($m['number_hash'], $m['email_hash']), $stmt->fetchAll(PDO::FETCH_ASSOC));
}

/** The identities of prepared rows for a partner. */
function member_list_ready_identities(array $partner, array $ready): array
{
    $id = (int) $partner['id'];
    return array_map(fn($r) => member_list_identity(
        $r['number'] !== '' ? partner_member_hash($id, 'number', $r['number']) : null,
        $r['email'] !== '' ? partner_member_hash($id, 'email', $r['email']) : null
    ), $ready);
}

/** How a prepared list would change a partner's saved list. */
function member_list_diff(PDO $pdo, array $partner, array $ready, string $mode): array
{
    return member_list_compare(member_list_current_identities($pdo, $partner), member_list_ready_identities($partner, $ready), $mode);
}

/** Saves prepared rows as a partner's list, replacing it or adding to it, and returns the upload row's id. */
function member_list_save(PDO $pdo, array $partner, array $preview, int $userId, string $uploadedBy): int
{
    $id = (int) $partner['id'];
    $mode = $preview['mode'] === 'add' ? 'add' : 'replace';
    $existing = $mode === 'add' ? array_fill_keys(member_list_current_identities($pdo, $partner), true) : [];
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO partner_member_uploads (partner_id, user_id, uploaded_by, file_name, mode, rows_read, rows_ready, rows_skipped, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())')
            ->execute([$id, $userId, mb_substr($uploadedBy, 0, 100), mb_substr((string) $preview['file_name'], 0, 255), $mode, $preview['read'], count($preview['ready']), count($preview['skipped'])]);
        $uploadId = (int) $pdo->lastInsertId();
        if ($mode === 'replace') {
            $pdo->prepare('DELETE FROM partner_members WHERE partner_id = ?')->execute([$id]);
        }
        $insert = $pdo->prepare('INSERT INTO partner_members (partner_id, number_hash, email_hash, number_enc, email_enc, upload_id, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())');
        foreach ($preview['ready'] as $row) {
            $numberHash = $row['number'] !== '' ? partner_member_hash($id, 'number', $row['number']) : null;
            $emailHash = $row['email'] !== '' ? partner_member_hash($id, 'email', $row['email']) : null;
            if (isset($existing[member_list_identity($numberHash, $emailHash)])) {
                continue;
            }
            $insert->execute([
                $id, $numberHash, $emailHash,
                $row['number'] !== '' ? portal_encrypt($row['number']) : null,
                $row['email'] !== '' ? portal_encrypt($row['email']) : null,
                $uploadId,
            ]);
        }
        $pdo->prepare('UPDATE partner_member_uploads SET members_after = (SELECT COUNT(*) FROM partner_members WHERE partner_id = ?) WHERE id = ?')->execute([$id, $uploadId]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return $uploadId;
}

/** Deletes a partner's whole list and returns how many members it had; claims already made keep their keys. */
function member_list_delete(PDO $pdo, array $partner): int
{
    $stmt = $pdo->prepare('DELETE FROM partner_members WHERE partner_id = ?');
    $stmt->execute([(int) $partner['id']]);
    return $stmt->rowCount();
}

/** The latest list a partner saved, or null. */
function member_list_latest_upload(PDO $pdo, array $partner): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM partner_member_uploads WHERE partner_id = ? ORDER BY created_at DESC, id DESC LIMIT 1');
    $stmt->execute([(int) $partner['id']]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** A partner's saved list as CSV, for the partner's own download. */
function member_list_csv(PDO $pdo, array $partner): string
{
    $stmt = $pdo->prepare('SELECT number_enc, email_enc FROM partner_members WHERE partner_id = ? ORDER BY id');
    $stmt->execute([(int) $partner['id']]);
    $rows = [['Membership number', 'Email']];
    while ($member = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $rows[] = [
            $member['number_enc'] !== null ? portal_decrypt($member['number_enc']) : '',
            $member['email_enc'] !== null ? portal_decrypt($member['email_enc']) : '',
        ];
    }
    return member_list_csv_text($rows);
}

/** Rows as CSV text, with a cell that starts like a formula made harmless for spreadsheet apps. */
function member_list_csv_text(array $rows): string
{
    $out = fopen('php://temp', 'r+');
    foreach ($rows as $row) {
        fputcsv($out, array_map(fn($cell) => preg_match('/^[=+\-@\t\r]/', (string) $cell) ? "'" . $cell : (string) $cell, $row), ',', '"', '');
    }
    rewind($out);
    $csv = stream_get_contents($out);
    fclose($out);
    return $csv;
}

/** What the upload screen keeps between requests while the partner checks a list: the file's rows and the columns chosen. */
function member_list_preview(array $partner, array $list, string $fileName, string $mode, ?int $numberColumn, ?int $emailColumn): array
{
    $prepared = member_list_prepare($list, $numberColumn, $emailColumn);
    return [
        'partner_id' => (int) $partner['id'],
        'file_name' => $fileName,
        'mode' => $mode === 'add' ? 'add' : 'replace',
        'list' => $list,
        'number_column' => $numberColumn,
        'email_column' => $emailColumn,
    ] + $prepared;
}
