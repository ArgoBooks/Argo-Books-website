<?php
// Turns one uploaded file into transactions: a statement or receipt goes to the model, a bank export is read column by column.

require_once __DIR__ . '/ai.php';
require_once __DIR__ . '/tables.php';
require_once __DIR__ . '/../../api/bank/_statement_check.php';

const CU_SINGLE_ASK_PAGES = 10;
const CU_PAGES_PER_ASK = 6;
const CU_MAX_PAGES = 120;

/** What kind of file the bytes are, whatever its name says: pdf, image, xlsx, csv, or null for anything else. */
function cu_sniff(string $bytes, string $name): ?array
{
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (str_starts_with($bytes, '%PDF-')) {
        return ['type' => 'pdf', 'mime' => 'application/pdf'];
    }
    if (str_starts_with($bytes, "\xFF\xD8\xFF")) {
        return ['type' => 'image', 'mime' => 'image/jpeg'];
    }
    if (str_starts_with($bytes, "\x89PNG\r\n")) {
        return ['type' => 'image', 'mime' => 'image/png'];
    }
    if (str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP') {
        return ['type' => 'image', 'mime' => 'image/webp'];
    }
    if (substr($bytes, 4, 4) === 'ftyp' && preg_match('/^(heic|heix|hevc|mif1|msf1|heif)/', substr($bytes, 8, 4))) {
        return ['type' => 'image', 'mime' => 'image/heic'];
    }
    if (str_starts_with($bytes, "PK\x03\x04") && $ext === 'xlsx') {
        return ['type' => 'xlsx', 'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'];
    }
    // A CSV has no signature, so it is accepted by name once it is clearly text.
    if (in_array($ext, ['csv', 'txt', 'tsv'], true) && !str_contains(substr($bytes, 0, 4000), "\0")) {
        return ['type' => 'csv', 'mime' => 'text/csv'];
    }
    return null;
}

/** An empty result in the shape every reader returns. */
function cu_result(string $kind, string $status, string $message = ''): array
{
    return [
        'kind' => $kind,
        'status' => $status,
        'message' => $message,
        'account' => '',
        'currency' => null,
        'credit_card' => false,
        'check' => ['status' => 'unchecked', 'gap' => null],
        'lines' => [],
        'receipt' => null,
    ];
}

/** Reads one uploaded file. Never throws: a file that cannot be read comes back with status "failed" and a message for the visitor. */
function cu_read_file(string $path, string $name): array
{
    $bytes = (string) @file_get_contents($path);
    $sniff = cu_sniff($bytes, $name);
    if ($sniff === null) {
        return cu_result('other', 'failed', 'This kind of file is not supported. Use a PDF, a photo, a CSV or an Excel file.');
    }
    try {
        $result = match ($sniff['type']) {
            'pdf' => cu_read_pdf($bytes, $name),
            'image' => cu_read_image($bytes, $sniff['mime'], $name),
            default => cu_read_table($path, $sniff['type'], $name),
        };
    } catch (Throwable $e) {
        error_log('[catchup] reading ' . $sniff['type'] . ' failed: ' . $e->getMessage());
        $result = cu_result('other', 'failed', 'This file could not be read. Try exporting it again.');
    }
    return cu_finish_result($result, $name);
}

/** Drops rows with no date or no amount, and names the account after the file when the document did not. */
function cu_finish_result(array $result, string $name): array
{
    $kept = [];
    $undated = 0;
    foreach ($result['lines'] as $line) {
        if (($line['date'] ?? '') === '') {
            $undated++;
            continue;
        }
        if (abs((float) $line['amount']) < 0.005) {
            continue;
        }
        $line['amount'] = round((float) $line['amount'], 2);
        $line['desc'] = mb_substr(trim(preg_replace('/\s+/', ' ', (string) ($line['desc'] ?? $line['description'] ?? ''))), 0, 200);
        unset($line['description']);
        $kept[] = $line;
    }
    $result['lines'] = $kept;
    if ($result['account'] === '') {
        $result['account'] = mb_substr(pathinfo($name, PATHINFO_FILENAME), 0, 60);
    }
    if ($result['status'] === 'done' && in_array($result['kind'], ['statement', 'sheet'], true) && $kept === []) {
        $result['status'] = 'failed';
        $result['message'] = 'No transactions were found in this file.';
    } elseif ($undated > 0 && $result['message'] === '') {
        $result['message'] = $undated === 1 ? 'One row had no date and was left out.' : $undated . ' rows had no date and were left out.';
    }
    return $result;
}

/** The question asked of every PDF and photo: say what it is, then extract it. $pages limits the answer to a run of pages. */
function cu_document_prompt(?array $pages = null): string
{
    $rules = substr(bs_extract_prompt(), strpos(bs_extract_prompt(), 'Rules:'));
    $only = $pages === null ? '' : "Read only pages {$pages[0]} to {$pages[1]} of this document and ignore every other page. "
        . "Give openingBalance or closingBalance only when it is printed on these pages. "
        . "When these pages hold no transactions, return the statement shape with an empty lines list.\n\n";

    return $only . <<<PROMPT
First decide what this document is, then extract it. Return one JSON object.

A) A bank account statement, a credit card statement, or any list of account transactions. Return:

{ "kind": "statement", "accountName": "string", "currency": "ISO 4217 code or null",
  "openingBalance": number or null, "closingBalance": number or null, "creditCard": boolean,
  "accountCount": number, "lines": [ { "date": "YYYY-MM-DD", "description": "string", "amount": number } ] }

{$rules}
- "accountName" is a short label for the account as printed: the bank, the kind of account, and the last four
  digits when shown, such as "RBC Chequing 4821" or "Amex Gold 1009". Never give the full account number.
- "currency" is the currency the statement is in, when the document makes it clear.

B) A receipt, bill or invoice for a single purchase. Return:

{ "kind": "receipt", "supplierName": "string", "transactionDate": "YYYY-MM-DD", "totalAmount": number,
  "taxTotal": number, "currencyCode": "ISO 4217 code",
  "paymentMethod": "Credit Card" | "Debit Card" | "Cash" | "Check" | null,
  "summary": "what was bought, in six words or fewer" }

- "totalAmount" is the final amount paid, including tax. "taxTotal" is the sum of every tax line, or 0.
- "supplierName" is the business that was paid, usually the largest text at the top.

C) Anything else. Return { "kind": "other", "what": "a few words saying what it is" }
PROMPT;
}

function cu_read_pdf(string $bytes, string $name): array
{
    $pages = bs_pdf_page_count($bytes);
    if ($pages !== null && $pages > CU_MAX_PAGES) {
        return cu_result('other', 'failed', 'This PDF has ' . $pages . ' pages. Split it into files of ' . CU_MAX_PAGES . ' pages or fewer.');
    }
    $doc = cu_ai_open_pdf($bytes, $name);
    if ($doc === null) {
        return cu_result('other', 'failed', 'This PDF could not be opened. If it has a password, remove it and try again.');
    }
    try {
        if ($pages !== null && $pages > CU_SINGLE_ASK_PAGES) {
            return cu_read_long_statement($doc, $pages);
        }
        $answer = cu_ai_ask($doc, cu_document_prompt());
        // An answer cut off at the token limit means more rows than one reply holds, so the pages are read in runs.
        if ($answer['finish'] === 'MAX_TOKENS') {
            return cu_read_long_statement($doc, $pages);
        }
        return cu_document_result($answer, $doc);
    } finally {
        cu_ai_close($doc);
    }
}

function cu_read_image(string $bytes, string $mime, string $name): array
{
    $doc = cu_ai_open_image($bytes, $mime, $name);
    return cu_document_result(cu_ai_ask($doc, cu_document_prompt()), $doc);
}

/** Turns the model's answer for a whole document into a result, taking a second look at a statement that does not add up. */
function cu_document_result(array $answer, array $doc): array
{
    $data = $answer['finish'] === 'STOP' ? cu_ai_json($answer['content']) : null;
    if ($data === null) {
        return cu_result('other', 'failed', 'This file could not be read clearly. A sharper scan or the original PDF usually works.');
    }

    $kind = (string) ($data['kind'] ?? (isset($data['lines']) ? 'statement' : 'other'));
    if ($kind === 'receipt') {
        return cu_receipt_result($data);
    }
    if ($kind !== 'statement') {
        $what = trim((string) ($data['what'] ?? ''));
        return cu_result('other', 'skipped', $what === '' ? 'This is not a statement or a receipt, so it was left out.'
            : 'This looks like ' . mb_substr($what, 0, 80) . ', not a statement or a receipt, so it was left out.');
    }

    $parsed = bs_parse_statement((string) $answer['content']);
    $check = bs_check_balance($parsed);
    // A second look takes about as long as the first, so it is skipped when the request is nearly out of time.
    if ($check['status'] === 'off' && cu_ai_seconds_left() > 60) {
        $second = cu_ai_ask($doc, bs_verify_prompt($parsed, $check['gap']));
        $again = $second['finish'] === 'STOP' && $second['content'] !== null ? bs_parse_statement($second['content']) : null;
        $againCheck = $again !== null && $again['lines'] !== [] ? bs_check_balance($again) : null;
        if ($againCheck !== null && ($againCheck['status'] === 'balanced' || ($againCheck['status'] === 'off' && abs($againCheck['gap']) < abs($check['gap'])))) {
            $parsed = $again;
            $check = $againCheck;
        }
    }
    return cu_statement_result($parsed, $check, $data);
}

/** Reads a long statement a few pages at a time, then checks the whole of it against the balances it prints. */
function cu_read_long_statement(array $doc, ?int $pages): array
{
    $answers = cu_ask_page_runs($doc, $pages);
    if ($answers === null) {
        return cu_result('other', 'failed', 'This PDF has more than ' . CU_MAX_PAGES . ' pages. Split it into files of ' . CU_MAX_PAGES . ' pages or fewer.');
    }

    $first = cu_ai_json($answers[0]['content'] ?? null);
    if ($first !== null && ($first['kind'] ?? '') === 'receipt') {
        return cu_receipt_result($first);
    }

    $combined = ['lines' => [], 'opening' => null, 'closing' => null, 'credit_card' => false, 'accounts' => 1];
    $meta = [];
    $missed = 0;
    foreach ($answers as $answer) {
        $data = $answer['finish'] === 'STOP' ? cu_ai_json($answer['content']) : null;
        if ($data === null) {
            $missed++;
            continue;
        }
        if (($data['kind'] ?? 'statement') !== 'statement') {
            continue;
        }
        $part = bs_parse_statement((string) $answer['content']);
        $combined['lines'] = array_merge($combined['lines'], $part['lines']);
        $combined['opening'] ??= $part['opening'];
        $combined['closing'] = $part['closing'] ?? $combined['closing'];
        $combined['credit_card'] = $combined['credit_card'] || $part['credit_card'];
        $combined['accounts'] = max($combined['accounts'], $part['accounts']);
        $meta = $meta ?: $data;
    }
    if ($combined['lines'] === []) {
        return cu_result('other', $missed > 0 ? 'failed' : 'skipped', $missed > 0
            ? 'This file could not be read clearly. A sharper scan or the original PDF usually works.'
            : 'No transactions were found in this file.');
    }

    // Pages that failed leave a hole, so the total is not compared with the closing balance.
    $check = $missed > 0 ? ['status' => 'unchecked', 'gap' => null] : bs_check_balance($combined);
    $result = cu_statement_result($combined, $check, $meta);
    if ($missed > 0) {
        $result['message'] = 'Some pages could not be read, so this statement may be missing transactions.';
    }
    return $result;
}

/** @return ?list<array{content: ?string, finish: ?string}> the answer for each run of pages in order, or null when a PDF of unknown length runs past CU_MAX_PAGES */
function cu_ask_page_runs(array $doc, ?int $pages): ?array
{
    $end = $pages ?? CU_MAX_PAGES;
    $answers = [];
    $seen = [];
    for ($from = 1; $from <= $end;) {
        $prompts = [];
        // With no page count, four runs are asked at a time so reading stops soon after the last page.
        for (; $from <= $end && ($pages !== null || count($prompts) < 4); $from += CU_PAGES_PER_ASK) {
            $prompts[] = cu_document_prompt([$from, min($end, $from + CU_PAGES_PER_ASK - 1)]);
        }
        $batch = cu_ai_ask_many($doc, $prompts);
        if ($pages !== null) {
            array_push($answers, ...$batch);
            continue;
        }
        foreach ($batch as $answer) {
            $data = $answer['finish'] === 'STOP' ? cu_ai_json($answer['content']) : null;
            $lines = is_array($data['lines'] ?? null) ? $data['lines'] : [];
            $signature = md5((string) json_encode($lines));
            // A run past the last page comes back empty, or as a copy of a run already read.
            if ($data !== null && ($lines === [] || isset($seen[$signature]))) {
                return $answers;
            }
            $seen[$signature] = true;
            $answers[] = $answer;
        }
        if (($data ?? null) === null) {
            return $answers;
        }
    }
    return $pages === null ? null : $answers;
}

function cu_statement_result(array $parsed, array $check, array $data): array
{
    $result = cu_result('statement', 'done');
    $result['account'] = mb_substr(trim((string) ($data['accountName'] ?? '')), 0, 60);
    $currency = strtoupper(trim((string) ($data['currency'] ?? '')));
    $result['currency'] = preg_match('/^[A-Z]{3}\z/', $currency) ? $currency : null;
    $result['credit_card'] = $parsed['credit_card'];
    $result['check'] = $check;
    foreach ($parsed['lines'] as $line) {
        $result['lines'][] = ['date' => $line['date'], 'desc' => $line['description'], 'amount' => $line['amount']];
    }
    return $result;
}

function cu_receipt_result(array $data): array
{
    $total = round(abs((float) ($data['totalAmount'] ?? 0)), 2);
    $stamp = strtotime((string) ($data['transactionDate'] ?? ''));
    if ($total < 0.005 || $stamp === false) {
        return cu_result('receipt', 'failed', 'The total or the date on this receipt could not be read.');
    }
    $currency = strtoupper(trim((string) ($data['currencyCode'] ?? '')));
    $result = cu_result('receipt', 'done');
    $result['currency'] = preg_match('/^[A-Z]{3}\z/', $currency) ? $currency : null;
    $result['receipt'] = [
        'supplier' => mb_substr(trim((string) ($data['supplierName'] ?? '')), 0, 80),
        'date' => date('Y-m-d', $stamp),
        'total' => $total,
        'tax' => round(abs((float) ($data['taxTotal'] ?? 0)), 2),
        'method' => (string) ($data['paymentMethod'] ?? ''),
        'summary' => mb_substr(trim((string) ($data['summary'] ?? '')), 0, 80),
    ];
    return $result;
}
