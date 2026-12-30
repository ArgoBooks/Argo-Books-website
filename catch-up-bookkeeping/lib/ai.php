<?php
// Every Gemini call the catch-up bookkeeping page makes goes through here, so tests and local work can swap the model for a stand-in.

require_once __DIR__ . '/../../api/bank/_statement_gemini.php';

const CU_AI_SYSTEM = 'You read financial documents for a bookkeeper: bank statements, credit card statements, receipts, bills and invoices. '
    . 'Always respond with valid JSON only, no markdown, matching the requested schema.';

/** Install (or with null remove) a stand-in for Gemini, called as fn(string $op, array $request) and returning the model's text or null. */
function cu_ai_fake(?callable $fn = null): void
{
    $GLOBALS['cu_ai_fake'] = $fn;
}

function cu_ai_stand_in(): ?callable
{
    $fake = $GLOBALS['cu_ai_fake'] ?? null;
    if ($fake !== null) {
        return $fake;
    }
    // A sandbox server can run the whole page from saved answers, which is how it is worked on without a Gemini key.
    if (($_ENV['CATCHUP_FAKE_AI'] ?? '') === '1' && current_environment() === 'sandbox') {
        require_once __DIR__ . '/fake_ai.php';
        return 'cu_fake_ai_answer';
    }
    return null;
}

/** Sets (or with null clears) the moment this request must be done by, so no call to the model is left waiting past it. */
function cu_ai_deadline(?float $at): void
{
    $GLOBALS['cu_ai_deadline'] = $at;
}

function cu_ai_seconds_left(): int
{
    $at = $GLOBALS['cu_ai_deadline'] ?? null;
    return $at === null ? PHP_INT_MAX : (int) floor($at - microtime(true));
}

function cu_ai_key(): string
{
    return (string) ($_ENV['GEMINI_API_KEY'] ?? '');
}

function cu_ai_model(): string
{
    return (string) ($_ENV['GEMINI_MODEL_EXTRACTION'] ?? 'gemini-3.5-flash');
}

function cu_ai_ready(): bool
{
    return cu_ai_stand_in() !== null || cu_ai_key() !== '';
}

/** Uploads a PDF for the model to read and returns a handle for cu_ai_ask(), or null when the upload fails. */
function cu_ai_open_pdf(string $bytes, string $name): ?array
{
    if (cu_ai_stand_in() !== null) {
        return ['fake' => true, 'name' => $name, 'bytes' => $bytes, 'mime' => 'application/pdf'];
    }
    $file = bs_upload_pdf(cu_ai_key(), $bytes);
    if ($file === null) {
        return null;
    }
    if (!bs_wait_active(cu_ai_key(), $file)) {
        bs_delete_file(cu_ai_key(), $file);
        return null;
    }
    return ['fake' => false, 'name' => $name, 'file' => $file, 'mime' => 'application/pdf'];
}

/** A photo or scan travels inside the request itself, so opening one never fails. */
function cu_ai_open_image(string $bytes, string $mime, string $name): array
{
    return ['fake' => cu_ai_stand_in() !== null, 'name' => $name, 'bytes' => $bytes, 'mime' => $mime];
}

function cu_ai_close(?array $doc): void
{
    if ($doc !== null && !$doc['fake'] && isset($doc['file'])) {
        bs_delete_file(cu_ai_key(), $doc['file']);
    }
}

/** The part of a request that carries the document. */
function cu_ai_doc_part(array $doc): array
{
    if (isset($doc['file'])) {
        return ['file_data' => ['file_uri' => 'https://generativelanguage.googleapis.com/v1beta/' . $doc['file'], 'mime_type' => $doc['mime']]];
    }
    return ['inline_data' => ['mime_type' => $doc['mime'], 'data' => base64_encode($doc['bytes'])]];
}

/**
 * Asks one question about an opened document.
 *
 * @return array{content: ?string, finish: ?string}
 */
function cu_ai_ask(array $doc, string $prompt, int $timeoutSeconds = 150): array
{
    return cu_ai_ask_many($doc, [$prompt], $timeoutSeconds)[0];
}

/**
 * Asks several questions about one document at the same time, such as one per run of pages.
 *
 * @return list<array{content: ?string, finish: ?string}> in the order the prompts were given
 */
function cu_ai_ask_many(array $doc, array $prompts, int $timeoutSeconds = 150, int $atOnce = 4): array
{
    $fake = cu_ai_stand_in();
    if ($fake !== null) {
        return array_map(fn(string $prompt) => [
            'content' => $fake('document', ['name' => $doc['name'], 'mime' => $doc['mime'], 'prompt' => $prompt]),
            'finish' => 'STOP',
        ], $prompts);
    }

    $requests = [];
    foreach ($prompts as $prompt) {
        $requests[] = [
            'contents' => [['role' => 'user', 'parts' => [cu_ai_doc_part($doc), ['text' => $prompt]]]],
            'system_instruction' => ['parts' => [['text' => CU_AI_SYSTEM]]],
            'generationConfig' => ['temperature' => 0.0, 'maxOutputTokens' => BS_MAX_OUTPUT_TOKENS, 'responseMimeType' => 'application/json'],
        ];
    }
    return cu_ai_send($requests, $timeoutSeconds, $atOnce);
}

/**
 * Sends text-only questions, such as a batch of descriptions to sort, several at a time.
 *
 * @param list<array{system: string, user: string}> $chats
 * @return list<?string> the model's text for each chat, null where a call failed
 */
function cu_ai_chat_many(array $chats, int $maxTokens = 8000, int $timeoutSeconds = 90, int $atOnce = 5): array
{
    $fake = cu_ai_stand_in();
    if ($fake !== null) {
        return array_map(fn(array $chat) => $fake('chat', $chat), $chats);
    }

    $requests = [];
    foreach ($chats as $chat) {
        $requests[] = [
            'contents' => [['role' => 'user', 'parts' => [['text' => $chat['user']]]]],
            'system_instruction' => ['parts' => [['text' => $chat['system']]]],
            'generationConfig' => ['temperature' => 0.0, 'maxOutputTokens' => $maxTokens, 'responseMimeType' => 'application/json'],
        ];
    }
    $answers = cu_ai_send($requests, $timeoutSeconds, $atOnce);
    return array_map(fn(array $answer) => $answer['finish'] === 'STOP' ? $answer['content'] : null, $answers);
}

/**
 * Runs generateContent requests with a cap on how many are in flight at once.
 *
 * @return list<array{content: ?string, finish: ?string}>
 */
function cu_ai_send(array $requests, int $timeoutSeconds, int $atOnce): array
{
    $results = array_fill(0, count($requests), ['content' => null, 'finish' => null]);
    $key = cu_ai_key();
    $timeoutSeconds = min($timeoutSeconds, cu_ai_seconds_left());
    if ($key === '' || $requests === [] || $timeoutSeconds < 10) {
        return $results;
    }

    $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . cu_ai_model() . ':generateContent';
    $multi = curl_multi_init();
    $indexOf = [];
    $next = 0;
    $launch = function () use (&$next, $requests, $url, $key, $timeoutSeconds, $multi, &$indexOf): bool {
        // Each call gets only the time the request has left when it starts, so calls queued behind slow ones cannot run past the deadline.
        $seconds = min($timeoutSeconds, cu_ai_seconds_left());
        if ($next >= count($requests) || $seconds < 10) {
            return false;
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($requests[$next]),
            CURLOPT_HTTPHEADER => ["x-goog-api-key: {$key}", 'Content-Type: application/json'],
            CURLOPT_TIMEOUT => $seconds,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        curl_multi_add_handle($multi, $ch);
        $indexOf[spl_object_id($ch)] = $next++;
        return true;
    };
    for ($i = 0; $i < max(1, $atOnce) && $launch(); $i++);

    do {
        curl_multi_exec($multi, $running);
        while ($info = curl_multi_info_read($multi)) {
            $ch = $info['handle'];
            $index = $indexOf[spl_object_id($ch)];
            unset($indexOf[spl_object_id($ch)]);
            $results[$index] = cu_ai_parse((string) curl_multi_getcontent($ch), (int) curl_getinfo($ch, CURLINFO_HTTP_CODE));
            curl_multi_remove_handle($multi, $ch);
            curl_close($ch);
            $launch();
        }
        if ($running > 0) {
            curl_multi_select($multi, 1.0);
        }
    } while ($running > 0 || $indexOf !== []);
    curl_multi_close($multi);

    return $results;
}

/** @return array{content: ?string, finish: ?string} */
function cu_ai_parse(string $response, int $httpCode): array
{
    if ($httpCode !== 200) {
        error_log('[catchup] Gemini error ' . $httpCode . ': ' . substr($response, 0, 300));
        return ['content' => null, 'finish' => null];
    }
    $candidate = json_decode($response, true)['candidates'][0] ?? [];
    return [
        'content' => $candidate['content']['parts'][0]['text'] ?? null,
        'finish' => $candidate['finishReason'] ?? null,
    ];
}

/** The model's JSON as an array, with any markdown fence it added removed, or null when it is not JSON. */
function cu_ai_json(?string $content): ?array
{
    if ($content === null) {
        return null;
    }
    $text = trim($content);
    if (str_starts_with($text, '```')) {
        $text = trim(preg_replace(['/^```[a-zA-Z]*\s*/', '/\s*```$/'], '', $text));
    }
    $data = json_decode($text, true);
    return is_array($data) ? $data : null;
}
