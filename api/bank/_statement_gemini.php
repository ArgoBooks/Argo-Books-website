<?php
/**
 * Sending a statement PDF to Gemini and asking for its transactions.
 * Kept apart from extract.php so the catch-up bookkeeping page reads statements the same way the desktop app does.
 */

// Thinking shares this allowance with the answer, and the app stops waiting after 120 seconds, which is about this many tokens.
const BS_MAX_OUTPUT_TOKENS = 32768;

/**
 * Uploads PDF bytes to the Gemini Files API. Returns the file resource name
 * (e.g. "files/abc123") on success, or null on failure.
 */
function bs_upload_pdf(string $geminiKey, string $pdfBytes): ?string
{
    $uploadUrl = 'https://generativelanguage.googleapis.com/upload/v1beta/files';
    $boundary = bin2hex(random_bytes(16));
    $metadataJson = json_encode(['file' => ['displayName' => 'statement.pdf']]);
    $multipartBody = "--{$boundary}\r\n"
        . "Content-Type: application/json; charset=UTF-8\r\n\r\n"
        . $metadataJson . "\r\n"
        . "--{$boundary}\r\n"
        . "Content-Type: application/pdf\r\n\r\n"
        . $pdfBytes . "\r\n"
        . "--{$boundary}--\r\n";

    $ch = curl_init($uploadUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $multipartBody,
        CURLOPT_HTTPHEADER => [
            "x-goog-api-key: {$geminiKey}",
            "Content-Type: multipart/related; boundary={$boundary}",
            'X-Goog-Upload-Protocol: multipart',
            'Content-Length: ' . strlen($multipartBody),
        ],
        CURLOPT_TIMEOUT => 60,
        CURLOPT_CONNECTTIMEOUT => 10,
    ]);
    $resp = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($resp === false || $httpCode !== 200) {
        error_log('[bank-extract] Files API upload failed (' . $httpCode . '): ' . substr((string)$resp, 0, 500));
        return null;
    }
    $data = json_decode($resp, true);
    $name = $data['file']['name'] ?? null;
    if (empty($name)) {
        error_log('[bank-extract] Files API returned no file name: ' . substr($resp, 0, 500));
        return null;
    }
    return $name;
}

/**
 * Polls the uploaded file until it reaches ACTIVE state (Gemini processes uploads
 * asynchronously). Returns true once ACTIVE, false on FAILED or timeout (~7.5s).
 */
function bs_wait_active(string $geminiKey, string $fileName, int &$pollCount = 0): bool
{
    $statusUrl = "https://generativelanguage.googleapis.com/v1beta/{$fileName}";
    for ($i = 0; $i < 15; $i++) {
        $pollCount = $i + 1;
        $ch = curl_init($statusUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ["x-goog-api-key: {$geminiKey}"],
            CURLOPT_TIMEOUT => 10,
        ]);
        $resp = curl_exec($ch);
        $state = json_decode((string)$resp, true)['state'] ?? '';
        if ($state === 'ACTIVE') {
            return true;
        }
        if ($state === 'FAILED') {
            error_log('[bank-extract] file processing FAILED: ' . substr((string)$resp, 0, 500));
            return false;
        }
        usleep(500000); // 500ms
    }
    return false;
}

/** Deletes the uploaded file from Gemini storage (best effort). */
function bs_delete_file(string $geminiKey, string $fileName): void
{
    $ch = curl_init("https://generativelanguage.googleapis.com/v1beta/{$fileName}");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => 'DELETE',
        CURLOPT_HTTPHEADER => ["x-goog-api-key: {$geminiKey}"],
        CURLOPT_TIMEOUT => 10,
    ]);
    curl_exec($ch);
}

function bs_extract_prompt(): string
{
    return <<<'PROMPT'
Extract every transaction row from this statement. Return JSON of this exact shape:

{ "openingBalance": number or null, "closingBalance": number or null, "creditCard": boolean,
  "accountCount": number, "lines": [ { "date": "YYYY-MM-DD", "description": "string", "amount": number } ] }

Rules:
- One object per real transaction. SKIP headers, column labels, page numbers, and
  summary rows such as opening balance, closing balance, totals, and subtotals.
- "amount" is a signed number. Money IN (deposits, credits, payments received,
  interest, refunds) is POSITIVE. Money OUT (withdrawals, debits, card payments,
  fees, transfers out) is NEGATIVE.
- For statements with separate Debit and Credit columns: a Credit value is POSITIVE,
  a Debit value is NEGATIVE. Ignore any running Balance column.
- "date" must be ISO format YYYY-MM-DD. If a row omits the year, infer it from the
  statement period. If a date cannot be determined, omit that row.
- "description" is the transaction narrative, trimmed of extra whitespace.
- "openingBalance" and "closingBalance" are the balances the statement prints for the
  start and end of the period, such as "Balance forward" or "Beginning balance" and
  "Ending balance" or "Closing balance". Copy them as printed, and use null when the
  statement does not print one. An overdrawn balance is negative.
- "creditCard" is true for a credit card statement, where the balance is the amount owed.
- "accountCount" is how many separate accounts have transactions listed in this document.
- If the document contains no transactions, return { "lines": [] }.
PROMPT;
}

/** Asks for the rows again, telling the model how far its first list is from the printed closing balance. */
function bs_verify_prompt(array $parsed, float $gap): string
{
    $rows = json_encode(['lines' => $parsed['lines']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $opening = number_format((float) $parsed['opening'], 2, '.', '');
    $closing = number_format((float) $parsed['closing'], 2, '.', '');
    $gapText = number_format(abs($gap), 2, '.', '');
    $formula = $parsed['credit_card']
        ? 'The opening balance minus the sum of the amounts'
        : 'The opening balance plus the sum of the amounts';

    return <<<PROMPT
These transactions were extracted from this statement, but they do not add up. {$formula}
should equal the closing balance of {$closing}, starting from the opening balance of {$opening},
and it is {$gapText} away from it.

{$rows}

Go through the statement again, page by page. Find transactions that are missing, listed twice,
have the wrong amount, or have money in and money out the wrong way round. Return the complete
corrected list in this exact JSON shape:

{ "openingBalance": number or null, "closingBalance": number or null, "creditCard": boolean,
  "accountCount": number, "lines": [ { "date": "YYYY-MM-DD", "description": "string", "amount": number } ] }

Money IN is POSITIVE and money OUT is NEGATIVE. Skip opening balance, closing balance, total and
subtotal rows.
PROMPT;
}

/**
 * Calls Gemini generateContent referencing the uploaded PDF.
 *
 * @return array{content: ?string, finish: ?string, elapsed_ms: ?int, usage: ?array}
 */
function bs_call_gemini(string $geminiKey, string $model, string $fileName, string $prompt, int $timeoutSeconds): array
{
    $result = ['content' => null, 'finish' => null, 'elapsed_ms' => null, 'usage' => null];
    $fileUri = "https://generativelanguage.googleapis.com/v1beta/{$fileName}";

    $system = 'You extract transactions from a bank or credit-card statement PDF. '
        . 'Always respond with valid JSON only, no markdown, matching the requested schema.';

    $payload = [
        'contents' => [[
            'role' => 'user',
            'parts' => [
                ['file_data' => ['file_uri' => $fileUri, 'mime_type' => 'application/pdf']],
                ['text' => $prompt],
            ],
        ]],
        'system_instruction' => ['parts' => [['text' => $system]]],
        'generationConfig' => [
            'temperature' => 0.0,
            'maxOutputTokens' => BS_MAX_OUTPUT_TOKENS,
            'responseMimeType' => 'application/json',
        ],
    ];

    $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_HTTPHEADER => ["x-goog-api-key: {$geminiKey}", 'Content-Type: application/json'],
        CURLOPT_TIMEOUT => max(10, $timeoutSeconds),
        CURLOPT_CONNECTTIMEOUT => 10,
    ]);
    $t0 = microtime(true);
    $resp = curl_exec($ch);
    $result['elapsed_ms'] = (int) round((microtime(true) - $t0) * 1000);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($resp === false || $httpCode !== 200) {
        error_log('[bank-extract] Gemini error ' . $httpCode . ': ' . substr((string)$resp, 0, 500));
        return $result;
    }
    $data = json_decode($resp, true);
    $result['usage'] = $data['usageMetadata'] ?? null;
    $candidate = $data['candidates'][0] ?? [];
    $result['finish'] = $candidate['finishReason'] ?? null;
    if ($result['finish'] !== null && $result['finish'] !== 'STOP') {
        error_log('[bank-extract] non-STOP finishReason=' . $result['finish']);
    }
    $result['content'] = $candidate['content']['parts'][0]['text'] ?? null;
    return $result;
}

/**
 * Best-effort page count from raw PDF bytes, used only as a timing size-feature.
 * Counts "/Type /Page" objects (the word boundary excludes the "/Pages" tree node).
 * Returns null when it cannot be determined; never throws.
 */
function bs_pdf_page_count(string $pdfBytes): ?int
{
    if (@preg_match_all('/\/Type\s*\/Page\b/', $pdfBytes, $m)) {
        $count = count($m[0]);
        return $count > 0 ? $count : null;
    }
    return null;
}
