<?php
// Reads a CSV or Excel file of transactions, such as a bank's export, by working out which column is the date, the description and the amount.

require_once __DIR__ . '/ai.php';
require_once __DIR__ . '/../../profit-analyzer/lib/import/pipeline.php';

const CU_TABLE_MAX_ROWS = 6000;
const CU_TABLE_AI_SHEETS = 3;

/** Reads a spreadsheet file into a result: a bank export column by column, anything else through the spreadsheet importer. */
function cu_read_table(string $path, string $type, string $name): array
{
    $bank = [];
    $unsigned = [];
    $tables = cu_table_matrices($path, $type, $name);
    if (in_array(true, array_column($tables, 'cut'), true)) {
        return cu_result('other', 'failed', 'This file has more than ' . number_format(CU_TABLE_MAX_ROWS) . ' rows, more than one set of books takes. Split it into smaller files, such as one per half year.');
    }
    $asked = 0;
    foreach ($tables as $table) {
        $columns = cu_bank_columns($table['matrix']);
        // A workbook can hold any number of sheets, so only the first few unclear ones are shown to the model.
        if ($columns === null && count($table['matrix']) >= 2 && $asked < CU_TABLE_AI_SHEETS) {
            $asked++;
            $columns = cu_bank_columns_ai($table['matrix']);
        }
        if ($columns === null) {
            continue;
        }
        $read = cu_bank_rows($table['matrix'], $columns);
        if ($read['lines'] === []) {
            continue;
        }
        if ($read['bank_like']) {
            $bank[] = $read;
        } else {
            $unsigned[] = $read + ['hint' => $table['name'] . ' ' . implode(' ', $table['matrix'][max(0, $columns['header'])] ?? [])];
        }
    }
    if ($bank !== []) {
        $result = cu_result('statement', 'done');
        $result['lines'] = array_merge(...array_column($bank, 'lines'));
        // The running balance column proves the rows when every sheet's amounts follow it.
        if (!in_array(false, array_column($bank, 'balanced'), true)) {
            $result['check'] = ['status' => 'balanced', 'gap' => 0.0];
        }
        return $result;
    }

    $sheet = cu_read_business_sheet($path, $type, $name);
    if ($sheet['status'] === 'done' && $sheet['lines'] !== [] || $unsigned === []) {
        return $sheet;
    }
    // A plain list of amounts with no sign is spending unless the sheet says it is sales.
    $result = cu_result('sheet', 'done');
    foreach ($unsigned as $read) {
        $sales = (bool) preg_match('/sale|revenue|income|customer|client|invoice|order|earning/i', $read['hint'])
            && !preg_match('/expens|purchas|vendor|supplier|cost|bill|spend/i', $read['hint']);
        foreach ($read['lines'] as $line) {
            $line['amount'] = $sales ? abs($line['amount']) : -abs($line['amount']);
            $result['lines'][] = $line;
        }
    }
    return $result;
}

/** @return list<array{name: string, matrix: list<list<string>>, cut: bool}> every sheet as rows of text cells, cut when it held more rows than are read */
function cu_table_matrices(string $path, string $type, string $name): array
{
    if ($type === 'xlsx') {
        $tables = [];
        foreach (pa_read_xlsx($path) ?? [] as $sheet) {
            $tables[] = ['name' => (string) $sheet['name'], 'matrix' => array_slice($sheet['matrix'], 0, CU_TABLE_MAX_ROWS), 'cut' => cu_rows_over_limit($sheet['matrix'])];
        }
        return $tables;
    }
    $content = (string) file_get_contents($path);
    // Excel saves CSV files with a byte order mark, which would otherwise become part of the first header.
    $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
    if (!mb_check_encoding($content, 'UTF-8')) {
        $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
    }
    $firstLine = strtok($content, "\r\n") ?: '';
    $matrix = pa_csv_parse($content, pa_csv_detect_delimiter($firstLine));
    return [['name' => pathinfo($name, PATHINFO_FILENAME), 'matrix' => array_slice($matrix, 0, CU_TABLE_MAX_ROWS), 'cut' => cu_rows_over_limit($matrix)]];
}

/** Whether a sheet holds more transactions than are read from one file, allowing a few rows above them for a bank's header block. */
function cu_rows_over_limit(array $matrix): bool
{
    if (count($matrix) <= CU_TABLE_MAX_ROWS + 15) {
        return false;
    }
    $filled = 0;
    foreach ($matrix as $row) {
        $filled += implode('', array_map('trim', array_map('strval', $row))) !== '' ? 1 : 0;
    }
    return $filled > CU_TABLE_MAX_ROWS + 15;
}

/** A date in any of the layouts banks export, as YYYY-MM-DD, or null. $order says whether 03/04 is March 4 (mdy) or 3 April (dmy). */
function cu_parse_date(string $text, string $order = 'mdy'): ?string
{
    $text = trim($text);
    if ($text === '') {
        return null;
    }
    if (preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})(?:[ T].*)?$/', $text, $m)) {
        return cu_ymd((int) $m[1], (int) $m[2], (int) $m[3]);
    }
    if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $text, $m)) {
        return cu_ymd((int) $m[1], (int) $m[2], (int) $m[3]);
    }
    if (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{2}|\d{4})(?: .*)?$/', $text, $m)) {
        $year = (int) $m[3] + (strlen($m[3]) === 2 ? 2000 : 0);
        return $order === 'dmy' ? cu_ymd($year, (int) $m[2], (int) $m[1]) : cu_ymd($year, (int) $m[1], (int) $m[2]);
    }
    // Month names: "Jan 5, 2026", "5 Jan 2026", "05-Jan-26".
    if (preg_match('/[A-Za-z]{3}/', $text) && preg_match('/\d/', $text)) {
        $stamp = strtotime(str_replace(['-', '.'], ' ', $text));
        if ($stamp !== false && (int) date('Y', $stamp) > 1990) {
            return date('Y-m-d', $stamp);
        }
    }
    return null;
}

function cu_ymd(int $year, int $month, int $day): ?string
{
    return $year > 1990 && $year < 2100 && checkdate($month, $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
}

/** Whether a column of numeric dates is day first, decided by any value only one reading can explain. */
function cu_date_order(array $samples): string
{
    $dots = 0;
    $pairs = [];
    foreach ($samples as $text) {
        if (preg_match('/^(\d{1,2})([-\/.])(\d{1,2})\2\d{2,4}/', trim((string) $text), $m)) {
            if ((int) $m[1] > 12) {
                return 'dmy';
            }
            if ((int) $m[3] > 12) {
                return 'mdy';
            }
            $dots += $m[2] === '.' ? 1 : 0;
            $pairs[] = [(int) $m[1], (int) $m[3]];
        }
    }
    // Dates written with dots are day first everywhere they are used.
    if ($pairs === [] || $dots > 0) {
        return $dots > 0 ? 'dmy' : 'mdy';
    }
    // An export runs in date order, so the reading that makes the rows jump around less is the right one.
    $jumps = ['mdy' => 0, 'dmy' => 0];
    for ($i = 1; $i < count($pairs); $i++) {
        $jumps['mdy'] += abs(($pairs[$i][0] * 31 + $pairs[$i][1]) - ($pairs[$i - 1][0] * 31 + $pairs[$i - 1][1]));
        $jumps['dmy'] += abs(($pairs[$i][1] * 31 + $pairs[$i][0]) - ($pairs[$i - 1][1] * 31 + $pairs[$i - 1][0]));
    }
    return $jumps['dmy'] < $jumps['mdy'] ? 'dmy' : 'mdy';
}

/** Whether a cell is written like money, which an account number or a phone number is not. */
function cu_looks_like_money(string $cell): bool
{
    $bare = preg_replace('/^[\s$€£(+-]+|[\s)-]+$|\s*(CR|DR)$/i', '', trim($cell));
    return preg_match('/^(\d{1,3}([,. \x27]\d{3})+|\d+)([.,]\d{1,2})?$/', (string) $bare) === 1;
}

/** Whether a column of money writes its cents after a dot ("dot", as in 1,234.56) or after a comma ("comma", as in 1.234,56), decided from the cells that can only be read one way. */
function cu_decimal_style(array $samples): string
{
    $votes = ['dot' => 0, 'comma' => 0];
    $hints = ['dot' => 0, 'comma' => 0];
    foreach ($samples as $text) {
        $digits = preg_replace('/[^\d.,]/', '', (string) $text);
        $dot = strrpos($digits, '.');
        $comma = strrpos($digits, ',');
        if ($dot !== false && $comma !== false) {
            $votes[$dot > $comma ? 'dot' : 'comma']++;
        } elseif ($dot !== false || $comma !== false) {
            $mark = $dot !== false ? '.' : ',';
            $style = $mark === '.' ? 'dot' : 'comma';
            $other = $mark === '.' ? 'comma' : 'dot';
            if (substr_count($digits, $mark) > 1) {
                $votes[$other]++;
            } elseif (preg_match('/[.,]\d{1,2}$/', $digits)) {
                $votes[$style]++;
            } elseif (preg_match('/^\d{1,3}[.,]\d{3}$/', $digits)) {
                // One separator before three digits is nearly always a thousands mark, since money is not written to a tenth of a cent.
                $hints[$other]++;
            }
        }
    }
    if ($votes['dot'] !== $votes['comma']) {
        return $votes['dot'] > $votes['comma'] ? 'dot' : 'comma';
    }
    return $hints['comma'] > $hints['dot'] ? 'comma' : 'dot';
}

/** A money cell as a number, or null when it holds none: handles symbols, thousands separators, (brackets), a trailing minus, CR and DR. $style is the column's decimal style from cu_decimal_style(), or null to judge the cell alone. */
function cu_parse_amount(string $text, ?string $style = null): ?float
{
    $text = trim($text);
    if ($text === '' || !preg_match('/\d/', $text)) {
        return null;
    }
    $negative = (bool) preg_match('/^\(.*\)$|^-|-$|\bDR\b/i', $text);
    $credit = (bool) preg_match('/\bCR\b/i', $text);
    $digits = preg_replace('/[^\d.,]/', '', $text);
    // A cell on its own uses the comma for cents when a comma is followed by one or two digits and no dot comes after it.
    $style ??= preg_match('/,\d{1,2}$/', $digits) ? 'comma' : 'dot';
    if ($style === 'comma') {
        $digits = str_replace(',', '.', str_replace('.', '', $digits));
    } else {
        $digits = str_replace(',', '', $digits);
    }
    if (!is_numeric($digits)) {
        return null;
    }
    $value = (float) $digits;
    return $negative && !$credit ? -$value : $value;
}

/**
 * Finds the transaction columns of a sheet from its header words, or from the shape of its data when it has no header.
 *
 * @return ?array{header: int, date: int, desc: ?int, descs?: list<int>, amount: ?int, debit: ?int, credit: ?int, balance: ?int, type: ?int}
 */
function cu_bank_columns(array $matrix): ?array
{
    $patterns = [
        'date' => '/\bdate\b|^posted$|^when$/i',
        'desc' => '/descri|detail|memo|narrat|payee|merchant|particular|vendor|supplier|customer|client|^name$|^transaction$|^text$|^reference$|^item$|^notes?$/i',
        'debit' => '/debit|withdraw|money out|paid out|^out$|^charges?$|^spent$|^payments?$/i',
        'credit' => '/credit|deposit|money in|paid in|^in$|^received$/i',
        'balance' => '/balance/i',
        'amount' => '/amount|^amt$|^value$|^total$|^[a-z]{3} ?\$$|^\(?(cad|usd|eur|gbp|aud|nzd)\)?$/i',
        'type' => '/^(type|dr\/cr|cr\/dr|transaction type|debit\/credit)$/i',
    ];
    $limit = min(15, count($matrix));
    for ($r = 0; $r < $limit; $r++) {
        $found = [];
        $descs = [];
        foreach ($matrix[$r] as $c => $cell) {
            $cell = trim((string) $cell);
            if ($cell === '' || mb_strlen($cell) > 40) {
                continue;
            }
            foreach ($patterns as $role => $pattern) {
                // A "transaction date" header is a date, however much it also reads like a description.
                if (!preg_match($pattern, $cell) || ($role === 'desc' && preg_match('/date/i', $cell))) {
                    continue;
                }
                if ($role === 'desc') {
                    $descs[] = $c;
                } elseif (isset($found[$role])) {
                    continue;
                }
                $found[$role] ??= $c;
                break;
            }
        }
        $hasMoney = isset($found['amount']) || isset($found['debit']) || isset($found['credit']);
        if (isset($found['date']) && $hasMoney) {
            return ['header' => $r, 'descs' => $descs] + $found + ['desc' => null, 'amount' => null, 'debit' => null, 'credit' => null, 'balance' => null, 'type' => null];
        }
    }
    return cu_bank_columns_by_shape($matrix);
}

/** Works out the columns of a file with no header row from what its cells hold. */
function cu_bank_columns_by_shape(array $matrix): ?array
{
    $rows = array_slice($matrix, 0, 40);
    if (count($rows) < 2) {
        return null;
    }
    $width = max(array_map('count', $rows));
    $dates = $numbers = $letters = array_fill(0, $width, 0);
    foreach ($rows as $row) {
        for ($c = 0; $c < $width; $c++) {
            $cell = trim((string) ($row[$c] ?? ''));
            if ($cell === '') {
                continue;
            }
            if (cu_parse_date($cell) !== null) {
                $dates[$c]++;
            } elseif (cu_looks_like_money($cell)) {
                $numbers[$c]++;
            } else {
                $letters[$c] += mb_strlen($cell);
            }
        }
    }
    $need = count($rows) * 0.8;
    $dateCol = null;
    $numberCols = [];
    for ($c = 0; $c < $width; $c++) {
        if ($dateCol === null && $dates[$c] >= $need) {
            $dateCol = $c;
        } elseif ($numbers[$c] >= count($rows) * 0.3) {
            $numberCols[] = $c;
        }
    }
    if ($dateCol === null || $numberCols === [] || max($letters) === 0) {
        return null;
    }
    $columns = ['header' => -1, 'date' => $dateCol, 'desc' => array_search(max($letters), $letters, true),
        'amount' => null, 'debit' => null, 'credit' => null, 'balance' => null, 'type' => null];
    // Banks that export no header write money out, money in, then the balance, in that order.
    if (count($numberCols) >= 3) {
        [$columns['debit'], $columns['credit'], $columns['balance']] = $numberCols;
    } elseif (count($numberCols) === 2 && $numbers[$numberCols[0]] < $need && $numbers[$numberCols[1]] < $need) {
        [$columns['debit'], $columns['credit']] = $numberCols;
    } elseif (count($numberCols) === 2) {
        [$columns['amount'], $columns['balance']] = $numberCols;
    } else {
        $columns['amount'] = $numberCols[0];
    }
    return $columns;
}

/** Asks the model which columns hold the date, description and amount, for a sheet whose headers say nothing recognisable. */
function cu_bank_columns_ai(array $matrix): ?array
{
    $sample = array_slice($matrix, 0, 9);
    if (count($sample) < 2) {
        return null;
    }
    $text = '';
    foreach ($sample as $r => $row) {
        $text .= 'Row ' . $r . ': ' . json_encode(array_map(fn($cell) => mb_substr((string) $cell, 0, 60), $row), JSON_UNESCAPED_UNICODE) . "\n";
    }
    $system = 'You identify the columns of a spreadsheet of bank or card transactions. Respond with JSON only.';
    $user = "These are the first rows of a sheet. Column numbers start at 0.\n\n{$text}\n"
        . "If each row is one money transaction, return:\n"
        . '{ "transactions": true, "headerRow": row number of the header or -1 when there is none, "date": column, "description": column or null, '
        . '"amount": column of a single signed amount or null, "moneyOut": column of withdrawals or null, "moneyIn": column of deposits or null, "balance": column of the running balance or null }'
        . "\nOtherwise return { \"transactions\": false }.";
    $answer = cu_ai_json(cu_ai_chat_many([['system' => $system, 'user' => $user]], 600, 40)[0] ?? null);
    if ($answer === null || ($answer['transactions'] ?? false) !== true || !is_int($answer['date'] ?? null)) {
        return null;
    }
    $col = fn(string $key): ?int => is_int($answer[$key] ?? null) && $answer[$key] >= 0 ? $answer[$key] : null;
    $columns = ['header' => is_int($answer['headerRow'] ?? null) ? $answer['headerRow'] : -1, 'date' => $answer['date'], 'desc' => $col('description'),
        'amount' => $col('amount'), 'debit' => $col('moneyOut'), 'credit' => $col('moneyIn'), 'balance' => $col('balance'), 'type' => null];
    return $columns['amount'] === null && $columns['debit'] === null && $columns['credit'] === null ? null : $columns;
}

/**
 * Reads the rows under the columns found, giving money in a plus sign and money out a minus sign.
 *
 * @return array{lines: list<array{date: string, desc: string, amount: float}>, balanced: bool, bank_like: bool}
 */
function cu_bank_rows(array $matrix, array $columns): array
{
    $rows = array_slice($matrix, $columns['header'] + 1);
    $order = cu_date_order(array_map(fn($row) => $row[$columns['date']] ?? '', $rows));
    $styles = [];
    foreach (['amount', 'debit', 'credit', 'balance'] as $role) {
        if ($columns[$role] !== null) {
            $styles[$role] = cu_decimal_style(array_map(fn($row) => $row[$columns[$role]] ?? '', $rows));
        }
    }
    $cell = fn(array $row, string $role): ?float => $columns[$role] !== null ? cu_parse_amount((string) ($row[$columns[$role]] ?? ''), $styles[$role]) : null;
    $useType = $columns['amount'] !== null && $columns['type'] !== null && cu_amounts_unsigned($rows, $columns['amount'], $styles['amount']);
    $lines = [];
    $balances = [];
    foreach ($rows as $row) {
        $date = cu_parse_date((string) ($row[$columns['date']] ?? ''), $order);
        if ($date === null) {
            continue;
        }
        if ($columns['amount'] !== null) {
            $amount = $cell($row, 'amount');
            $kind = $useType ? strtolower(trim((string) ($row[$columns['type']] ?? ''))) : '';
            if ($amount !== null && $kind !== '' && preg_match('/^(debit|dr|withdrawal|purchase|payment|sale)/', $kind)) {
                $amount = -abs($amount);
            } elseif ($amount !== null && $kind !== '' && preg_match('/^(credit|cr|deposit|refund|return)/', $kind)) {
                $amount = abs($amount);
            }
        } else {
            $out = $cell($row, 'debit');
            $in = $cell($row, 'credit');
            $amount = $out === null && $in === null ? null : abs($in ?? 0.0) - abs($out ?? 0.0);
        }
        if ($amount === null) {
            continue;
        }
        $words = [];
        foreach ($columns['descs'] ?? array_filter([$columns['desc']], 'is_int') as $c) {
            $words[] = trim((string) ($row[$c] ?? ''));
        }
        $lines[] = ['date' => $date, 'desc' => implode(' ', array_filter($words, 'strlen')), 'amount' => $amount];
        $balances[] = $cell($row, 'balance');
    }
    // Too few rows with a date and an amount means these were not the transaction columns after all.
    if (count($lines) < max(1, (int) floor(count($rows) * 0.5))) {
        return ['lines' => [], 'balanced' => false, 'bank_like' => false];
    }

    $fit = $columns['balance'] !== null ? cu_balance_fit($lines, $balances) : null;
    if ($columns['amount'] !== null) {
        $flip = ($fit['sign'] ?? null) === 'flipped' || ($fit === null && cu_card_signs($lines));
        if ($flip) {
            foreach ($lines as &$line) {
                $line['amount'] = -$line['amount'];
            }
            unset($line);
        }
    } elseif ($fit !== null && $fit['sign'] !== 'as_is') {
        $fit = null;
    }
    // The file is only said to add up when every row follows the running balance, while most rows are enough to settle the signs.
    $balanced = $fit !== null && $fit['exact'];
    // A bank export shows money both ways, or has a balance, or separate columns for in and out.
    $signs = array_unique(array_map(fn($line) => $line['amount'] <=> 0, $lines));
    $bankLike = $fit !== null || $columns['amount'] === null || $columns['type'] !== null || count($signs) > 1;
    return ['lines' => $lines, 'balanced' => $balanced, 'bank_like' => $bankLike];
}

/** Whether no amount in a column carries a sign, which is the only case where a type column, rather than the amount, says which way the money went. */
function cu_amounts_unsigned(array $rows, int $column, ?string $style = null): bool
{
    foreach ($rows as $row) {
        $amount = cu_parse_amount((string) ($row[$column] ?? ''), $style);
        if ($amount !== null && $amount < 0) {
            return false;
        }
    }
    return true;
}

/** @return ?array{sign: string, exact: bool} how the amounts follow the running balance: sign "flipped" when they are reversed, exact when every row fits, null when fewer than nine rows in ten fit */
function cu_balance_fit(array $lines, array $balances): ?array
{
    $pairs = 0;
    $hits = ['oldest_first as_is' => 0, 'oldest_first flipped' => 0, 'newest_first as_is' => 0, 'newest_first flipped' => 0];
    for ($i = 1; $i < count($lines); $i++) {
        if ($balances[$i] === null || $balances[$i - 1] === null) {
            continue;
        }
        $pairs++;
        // Exports list either oldest first or newest first, so the change is compared both ways round.
        $change = $balances[$i] - $balances[$i - 1];
        foreach (['oldest_first' => [$change, $lines[$i]['amount']], 'newest_first' => [-$change, $lines[$i - 1]['amount']]] as $order => [$delta, $amount]) {
            $hits[$order . ' as_is'] += abs($delta - $amount) < 0.011 ? 1 : 0;
            $hits[$order . ' flipped'] += abs($delta + $amount) < 0.011 ? 1 : 0;
        }
    }
    if ($pairs < 3) {
        return null;
    }
    arsort($hits);
    $best = reset($hits);
    if ($best < $pairs * 0.9) {
        return null;
    }
    return ['sign' => explode(' ', array_key_first($hits))[1], 'exact' => $best === $pairs];
}

/** Card exports list purchases as plus and payments to the card as minus, which shows in the sign of a "payment, thank you" row. */
function cu_card_signs(array $lines): bool
{
    $negativePayments = 0;
    $positive = 0;
    foreach ($lines as $line) {
        $positive += $line['amount'] > 0 ? 1 : 0;
        if ($line['amount'] < 0 && preg_match('/payment.{0,14}(thank|received)|autopay|payment - thank/i', $line['desc'])) {
            $negativePayments++;
        }
    }
    return $negativePayments > 0 && $positive > count($lines) / 2;
}

/** A sheet that is not a list of account transactions goes through the spreadsheet importer, which finds its sales and expenses. */
function cu_read_business_sheet(string $path, string $type, string $name): array
{
    // The spreadsheet importer talks to the model on its own, so it is skipped whenever a stand-in model is in use.
    if (cu_ai_stand_in() !== null) {
        return cu_result('other', 'failed', 'No transactions were found in this spreadsheet.');
    }
    try {
        $data = pa_analyze($path, $type, $name);
    } catch (Throwable $e) {
        return cu_result('other', 'failed', 'No transactions were found in this spreadsheet.');
    }
    $entities = $data['entities'];
    $names = [];
    foreach (array_merge($entities['customers'] ?? [], $entities['suppliers'] ?? []) as $party) {
        $names[(string) ($party['id'] ?? '')] = (string) ($party['name'] ?? '');
    }
    $result = cu_result('sheet', 'done');
    $currency = strtoupper((string) ($data['meta']['currency'] ?? ''));
    $result['currency'] = preg_match('/^[A-Z]{3}\z/', $currency) ? $currency : null;
    foreach ($entities['revenue'] ?? [] as $row) {
        $result['lines'][] = ['date' => substr((string) ($row['date'] ?? ''), 0, 10), 'desc' => (string) ($row['description'] ?? ''),
            'amount' => abs((float) ($row['total'] ?? $row['amount'] ?? 0)), 'payee' => $names[(string) ($row['customerId'] ?? '')] ?? ''];
    }
    foreach ($entities['expenses'] ?? [] as $row) {
        $result['lines'][] = ['date' => substr((string) ($row['date'] ?? ''), 0, 10), 'desc' => (string) ($row['description'] ?? ''),
            'amount' => -abs((float) ($row['total'] ?? $row['amount'] ?? 0)), 'payee' => $names[(string) ($row['supplierId'] ?? '')] ?? '',
            'category' => (string) ($row['category'] ?? '')];
    }
    foreach ($result['lines'] as &$line) {
        $line['date'] = preg_match('/^\d{4}-\d{2}-\d{2}$/', $line['date']) ? $line['date'] : '';
    }
    return $result;
}
