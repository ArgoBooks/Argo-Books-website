<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/animals.php';
require_once __DIR__ . '/photos.php';
require_once __DIR__ . '/orders.php';
require_once __DIR__ . '/http.php';
require_once __DIR__ . '/../../rate_limit_helper.php';

/** Thrown when Gemini could not be reached or gave no finished answer, which is not the same as rejecting the photo. */
class PixelTwinCheckUnavailable extends RuntimeException
{
}

const PIXELTWIN_VISION_PROMPT = 'Look at this photo of a pet and fill in the form. '
    . 'Describe the pet\'s colours (its fur, feathers, scales or shell) exactly as they look in the photo, in everyday colour words such as '
    . '"medium grey with a faint warm tint". Never use breeder colour names for fur, such as "blue" for grey, "lilac" for pale grey or "red" for ginger. '
    . 'Cover markings with their positions, the length of its coat or feathers, its build, eye colour and anything distinctive. '
    . 'Say how big its ears are and their shape, such as "medium rounded ears set wide apart", and how long its body and legs are for its kind, such as "a long, low body on short legs". '
    . 'Do not name a breed unless it is obvious.';

const PIXELTWIN_VISION_BLOCKED = ['SAFETY', 'PROHIBITED_CONTENT', 'BLOCKLIST', 'SPII', 'IMAGE_SAFETY'];

const PIXELTWIN_VISION_MESSAGES = [
    'unclear' => 'We couldn\'t see your pet clearly. Try a sharper photo where your pet fills most of the box.',
    'not_animal' => 'This doesn\'t look like a photo of a real pet.',
    'unsupported_animal' => 'Pixel Twin can\'t make that animal yet.',
    'person' => 'Please crop the photo so only your pet is in the box.',
    'several_pets' => 'Please crop the photo to just one pet.',
    'bad_image' => 'That image couldn\'t be used. Please choose another photo.',
];

/**
 * The answer form in the shape of Gemini's responseSchema.
 */
function pixeltwin_vision_schema(): array
{
    return [
        'type' => 'object',
        'properties' => [
            'is_real_animal' => ['type' => 'boolean', 'description' => 'A photo of a real, living animal, not a drawing, toy or statue.'],
            'species' => [
                'type' => 'string',
                'enum' => array_merge(pixeltwin_animal_ids(), ['other', 'none']),
                'description' => 'The kind of animal. Use horse for ponies too, llama for alpacas too, turtle for tortoises too, lizard for any pet lizard such as a bearded dragon, gecko or iguana, parrot for larger parrots such as macaws, African greys, amazons and conures, budgie for budgerigars, raven for ravens and crows too, and other for an animal not in this list.',
            ],
            'person_visible' => ['type' => 'boolean', 'description' => 'A person\'s face or most of a body is visible. A hand or arm is fine.'],
            'pet_count' => ['type' => 'integer'],
            'clear_enough' => ['type' => 'boolean'],
            'short_name' => ['type' => 'string', 'description' => 'Under 6 words, like "grey and white cat".'],
            'description' => ['type' => 'string', 'description' => 'Under 70 words.'],
        ],
        'required' => ['is_real_animal', 'species', 'person_visible', 'pet_count', 'clear_enough', 'short_name', 'description'],
        'propertyOrdering' => ['is_real_animal', 'species', 'person_visible', 'pet_count', 'clear_enough', 'short_name', 'description'],
    ];
}

function pixeltwin_vision_valid(mixed $v): bool
{
    return is_array($v)
        && is_bool($v['is_real_animal'] ?? null)
        && in_array($v['species'] ?? null, array_merge(pixeltwin_animal_ids(), ['other', 'none']), true)
        && is_bool($v['person_visible'] ?? null)
        && is_int($v['pet_count'] ?? null)
        && is_bool($v['clear_enough'] ?? null)
        && is_string($v['short_name'] ?? null)
        && is_string($v['description'] ?? null);
}

/**
 * The Gemini request body for one photo.
 */
function pixeltwin_vision_request(string $pngBytes): array
{
    return [
        'contents' => [[
            'role' => 'user',
            'parts' => [
                ['inline_data' => ['mime_type' => 'image/png', 'data' => base64_encode($pngBytes)]],
                ['text' => PIXELTWIN_VISION_PROMPT],
            ],
        ]],
        'generationConfig' => [
            'maxOutputTokens' => 4000,
            'responseMimeType' => 'application/json',
            'responseSchema' => pixeltwin_vision_schema(),
            'thinkingConfig' => ['thinkingLevel' => 'low'],
        ],
    ];
}

/**
 * Reads the answer out of a successful Gemini response. Returns ['refused' => true] when Gemini blocks the photo or the JSON does not match the form.
 *
 * @throws PixelTwinCheckUnavailable when Gemini sent back no finished answer.
 */
function pixeltwin_vision_parse(array $response): array
{
    $blocked = $response['promptFeedback']['blockReason'] ?? null;
    if ($blocked !== null) {
        error_log('pixeltwin_vision_parse: prompt blocked, ' . $blocked);
        return ['refused' => true];
    }

    $candidate = $response['candidates'][0] ?? null;
    $finish = is_array($candidate) ? ($candidate['finishReason'] ?? null) : null;
    // The same photo is blocked again on every retry, so a block rejects it instead of asking the player to try later.
    if (in_array($finish, PIXELTWIN_VISION_BLOCKED, true)) {
        error_log('pixeltwin_vision_parse: answer blocked, ' . $finish);
        return ['refused' => true];
    }
    if ($finish !== 'STOP') {
        error_log('pixeltwin_vision_parse: no finished answer, finishReason ' . ($finish ?? 'none'));
        throw new PixelTwinCheckUnavailable('Gemini gave no finished answer');
    }

    $text = '';
    foreach ($candidate['content']['parts'] ?? [] as $part) {
        if (empty($part['thought']) && isset($part['text']) && is_string($part['text'])) {
            $text .= $part['text'];
        }
    }
    if (trim($text) === '') {
        error_log('pixeltwin_vision_parse: answer was empty');
        throw new PixelTwinCheckUnavailable('Gemini gave an empty answer');
    }

    $decoded = json_decode($text, true);
    if (!pixeltwin_vision_valid($decoded)) {
        error_log('pixeltwin_vision_parse: answer did not match the schema');
        return ['refused' => true];
    }
    return $decoded;
}

/**
 * Asks Gemini about the photo. Returns the answer, or ['refused' => true] when Gemini blocks the photo or the answer does not fit the form.
 *
 * @throws PixelTwinCheckUnavailable when the API cannot be reached, answers with an error, or gives no finished answer.
 */
function pixeltwin_vision_send(string $pngBytes): array
{
    $cfg = pixeltwin_config();
    if ($cfg['gemini_key'] === '') {
        error_log('pixeltwin_vision_send: GEMINI_API_KEY is not set');
        throw new PixelTwinCheckUnavailable('No API key');
    }

    $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($cfg['vision_model']) . ':generateContent';
    $headers = ['x-goog-api-key: ' . $cfg['gemini_key'], 'Content-Type: application/json'];
    $body = json_encode(pixeltwin_vision_request($pngBytes));

    // Three attempts of up to 20 seconds each keep one check near a minute.
    for ($attempt = 1; $attempt <= 3; $attempt++) {
        $res = pixeltwin_http('POST', $url, $headers, $body, 20);
        $status = $res['status'];
        if ($status === 200) {
            $decoded = json_decode($res['body'], true);
            if (!is_array($decoded)) {
                error_log('pixeltwin_vision_send: response was not JSON');
                throw new PixelTwinCheckUnavailable('Gemini response was not JSON');
            }
            return pixeltwin_vision_parse($decoded);
        }

        $message = json_decode($res['body'], true)['error']['message'] ?? '';
        error_log("pixeltwin_vision_send: attempt {$attempt} got HTTP {$status} " . mb_substr((string) $message, 0, 200));
        if ($status !== 0 && $status !== 408 && $status !== 429 && $status < 500) {
            break;
        }
    }
    throw new PixelTwinCheckUnavailable('Gemini request failed');
}

/**
 * The first failing rule wins, in the order the player would most want to fix them.
 *
 * @return array{ok: bool, reason: ?string}
 */
function pixeltwin_judge(array $v, ?array $animals = null): array
{
    if (!empty($v['refused']) || empty($v['clear_enough'])) {
        $reason = 'unclear';
    } elseif (empty($v['is_real_animal'])) {
        $reason = 'not_animal';
    } elseif (!in_array($v['species'] ?? '', $animals ?? pixeltwin_animals_on(), true)) {
        $reason = 'unsupported_animal';
    } elseif (!empty($v['person_visible'])) {
        $reason = 'person';
    } elseif (($v['pet_count'] ?? 0) !== 1) {
        $reason = 'several_pets';
    } else {
        return ['ok' => true, 'reason' => null];
    }
    return ['ok' => false, 'reason' => $reason];
}

function pixeltwin_valid_png(string $bytes): bool
{
    if (strlen($bytes) > 1572864 || substr($bytes, 0, 8) !== "\x89PNG\r\n\x1a\n") {
        return false;
    }
    $info = @getimagesizefromstring($bytes);
    if ($info === false || $info[2] !== IMAGETYPE_PNG) {
        return false;
    }
    [$w, $h] = $info;
    return $w >= 64 && $w <= 1024 && $h >= 64 && $h <= 1024 && abs($w - $h) <= 2;
}

/**
 * The first photo-check limit this request goes over, or null; the site-wide cap comes last so a refused caller does not use it up.
 */
function pixeltwin_check_limit_hit(string $steamId, string $ip): ?string
{
    foreach (['pixeltwin_check_steam' => $steamId, 'pixeltwin_check_ip' => $ip, 'pixeltwin_check_global' => 'GLOBAL'] as $name => $who) {
        if (rate_limit_hit($name, $who)) {
            return $name;
        }
    }
    return null;
}

/**
 * The verdict on a photo, recorded for the admin page; null when it passes, else the rejection to send the player.
 *
 * @param string[]|null $animals the animals the photo may show, or null for the animals switched on
 * @throws PixelTwinCheckUnavailable when Gemini could not be reached.
 */
function pixeltwin_photo_rejection(PDO $pdo, string $pngBytes, ?callable $send = null, ?array $animals = null): ?array
{
    $verdict = pixeltwin_judge(($send ?? 'pixeltwin_vision_send')($pngBytes), $animals);
    pixeltwin_log_check($pdo, $verdict['reason']);
    if ($verdict['ok']) {
        return null;
    }
    return ['ok' => false, 'reason' => $verdict['reason'], 'message' => PIXELTWIN_VISION_MESSAGES[$verdict['reason']]];
}

/**
 * Records one verdict for the admin page. A failure here must never stop a player's check.
 */
function pixeltwin_log_check(PDO $pdo, ?string $reason): void
{
    try {
        $pdo->prepare('INSERT INTO pixeltwin_checks (environment, reason) VALUES (?, ?)')->execute([current_environment(), $reason]);
    } catch (\Throwable $e) {
        error_log('pixeltwin_log_check: ' . $e->getMessage());
    }
}

/**
 * Checks the photo and, when it passes, stores it and opens a "checked" order.
 *
 * @return array{ok: bool, order?: array, reason?: string, message?: string}
 * @throws PixelTwinCheckUnavailable when Gemini could not be reached.
 */
function pixeltwin_check_photo(PDO $pdo, string $steamId, string $pngBytes, ?callable $send = null, ?array $animals = null): array
{
    $reject = static function (string $reason) use ($pdo): array {
        pixeltwin_log_check($pdo, $reason);
        return ['ok' => false, 'reason' => $reason, 'message' => PIXELTWIN_VISION_MESSAGES[$reason]];
    };

    if (!pixeltwin_valid_png($pngBytes)) {
        return $reject('bad_image');
    }

    $answer = ($send ?? 'pixeltwin_vision_send')($pngBytes);
    $verdict = pixeltwin_judge($answer, $animals);
    if (!$verdict['ok']) {
        return $reject($verdict['reason']);
    }
    pixeltwin_log_check($pdo, null);

    $file = pixeltwin_photo_put($pngBytes);
    try {
        $stmt = $pdo->prepare(
            "INSERT INTO pixeltwin_orders (environment, steam_id, status, species, short_name, description, photo_file, last_used_at)
             VALUES (?, ?, 'checked', ?, ?, ?, ?, NOW())"
        );
        $stmt->execute([current_environment(), $steamId, $answer['species'], mb_substr($answer['short_name'], 0, 80), $answer['description'], $file]);
    } catch (\Throwable $e) {
        pixeltwin_photo_delete($file);
        throw $e;
    }

    $order = pixeltwin_order_for($pdo, (int) $pdo->lastInsertId(), $steamId);
    return ['ok' => true, 'order' => pixeltwin_order_public($order)];
}