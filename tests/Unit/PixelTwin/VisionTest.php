<?php
declare(strict_types=1);

namespace Tests\Unit\PixelTwin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/pixeltwin/lib/vision.php';

final class VisionTest extends TestCase
{
    private const KEYS = ['GEMINI_API_KEY', 'PIXELTWIN_VISION_MODEL'];

    private array $savedEnv = [];

    protected function setUp(): void
    {
        foreach (self::KEYS as $k) {
            $this->savedEnv[$k] = $_ENV[$k] ?? null;
        }
        $_ENV['GEMINI_API_KEY'] = 'test-gemini-key';
        unset($_ENV['PIXELTWIN_VISION_MODEL']);
    }

    protected function tearDown(): void
    {
        pixeltwin_http_fake(null);
        foreach ($this->savedEnv as $k => $v) {
            if ($v === null) {
                unset($_ENV[$k]);
            } else {
                $_ENV[$k] = $v;
            }
        }
    }

    /** A response shaped like a real generateContent answer, with a thought part before the JSON. */
    private function geminiAnswer(string $text, string $finish = 'STOP'): array
    {
        return [
            'candidates' => [[
                'content' => ['role' => 'model', 'parts' => [['text' => 'thinking about the cat', 'thought' => true], ['text' => $text]]],
                'finishReason' => $finish,
                'index' => 0,
            ]],
            'usageMetadata' => ['promptTokenCount' => 1300, 'candidatesTokenCount' => 120, 'totalTokenCount' => 1500, 'thoughtsTokenCount' => 80],
            'modelVersion' => 'gemini-3.5-flash',
        ];
    }

    /** Fakes every Gemini call with the given status and body, counting the calls. */
    private function fakeGemini(int $status, array|string $body, ?array &$calls = null): void
    {
        $calls = [];
        pixeltwin_http_fake(function (string $method, string $url, array $headers, ?string $sent) use ($status, $body, &$calls): array {
            $calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $sent];
            return ['status' => $status, 'body' => is_string($body) ? $body : json_encode($body)];
        });
    }

    private function good(array $over = []): array
    {
        return $over + [
            'is_real_animal' => true,
            'species' => 'cat',
            'person_visible' => false,
            'pet_count' => 1,
            'clear_enough' => true,
            'short_name' => 'grey cat',
            'description' => 'A medium grey cat.',
        ];
    }

    public static function png(int $w = 128, int $h = 128): string
    {
        $im = imagecreatetruecolor($w, $h);
        ob_start();
        imagepng($im);
        return (string) ob_get_clean();
    }

    public function test_good_result_passes(): void
    {
        $this->assertSame(['ok' => true, 'reason' => null], pixeltwin_judge($this->good()));
    }

    public function test_refused_is_unclear(): void
    {
        $this->assertSame('unclear', pixeltwin_judge(['refused' => true])['reason']);
    }

    public function test_not_clear_is_unclear(): void
    {
        $this->assertSame('unclear', pixeltwin_judge($this->good(['clear_enough' => false]))['reason']);
    }

    public function test_not_real_animal(): void
    {
        $this->assertSame('not_animal', pixeltwin_judge($this->good(['is_real_animal' => false]))['reason']);
    }

    public function test_other_and_none_are_unsupported(): void
    {
        $this->assertSame('unsupported_animal', pixeltwin_judge($this->good(['species' => 'other']))['reason']);
        $this->assertSame('unsupported_animal', pixeltwin_judge($this->good(['species' => 'none']))['reason']);
    }

    public function test_switched_off_animal_is_unsupported(): void
    {
        $r = pixeltwin_judge($this->good(['species' => 'hamster']), ['cat', 'dog']);
        $this->assertSame('unsupported_animal', $r['reason']);
        $this->assertSame('Pixel Twin can\'t make that animal yet.', PIXELTWIN_VISION_MESSAGES['unsupported_animal']);
    }

    public function test_a_listed_animal_passes(): void
    {
        $this->assertTrue(pixeltwin_judge($this->good(['species' => 'parrot']), ['parrot'])['ok']);
    }

    public function test_valid_rejects_a_species_spelled_differently(): void
    {
        $this->assertTrue(pixeltwin_vision_valid($this->good(['species' => 'guinea_pig'])));
        $this->assertFalse(pixeltwin_vision_valid($this->good(['species' => 'Guinea Pig'])));
    }

    public function test_judge_defaults_to_the_animals_switched_on(): void
    {
        $this->assertTrue(pixeltwin_judge($this->good(['species' => 'cat']))['ok']);
        $this->assertSame('unsupported_animal', pixeltwin_judge($this->good(['species' => 'other']))['reason']);
    }

    public function test_person_visible(): void
    {
        $this->assertSame('person', pixeltwin_judge($this->good(['person_visible' => true]))['reason']);
    }

    public function test_several_pets(): void
    {
        $this->assertSame('several_pets', pixeltwin_judge($this->good(['pet_count' => 2]))['reason']);
        $this->assertSame('several_pets', pixeltwin_judge($this->good(['pet_count' => 0]))['reason']);
    }

    public function test_first_failure_wins_in_order(): void
    {
        $all = $this->good(['clear_enough' => false, 'is_real_animal' => false, 'species' => 'other', 'person_visible' => true, 'pet_count' => 3]);
        $this->assertSame('unclear', pixeltwin_judge($all)['reason']);
        $all['clear_enough'] = true;
        $this->assertSame('not_animal', pixeltwin_judge($all)['reason']);
        $all['is_real_animal'] = true;
        $this->assertSame('unsupported_animal', pixeltwin_judge($all)['reason']);
        $all['species'] = 'dog';
        $this->assertSame('person', pixeltwin_judge($all)['reason']);
        $all['person_visible'] = false;
        $this->assertSame('several_pets', pixeltwin_judge($all)['reason']);
    }

    public function test_bad_png_rejected_before_any_call(): void
    {
        $called = false;
        $send = function () use (&$called) {
            $called = true;
            return $this->good();
        };
        $pdo = $GLOBALS['pdo'];
        $pdo->beginTransaction();
        foreach (['not a png', self::png(32, 32), self::png(128, 90), self::png(2000, 2000)] as $bytes) {
            $r = pixeltwin_check_photo($pdo, '76561198000000042', $bytes, $send);
            $this->assertFalse($r['ok']);
            $this->assertSame('bad_image', $r['reason']);
        }
        $pdo->rollBack();
        $this->assertFalse($called);
    }

    public function test_gemini_answer_is_parsed(): void
    {
        $this->fakeGemini(200, $this->geminiAnswer(json_encode($this->good())), $calls);

        $this->assertSame($this->good(), pixeltwin_vision_send(self::png()));
        $this->assertCount(1, $calls);
        $this->assertSame('POST', $calls[0]['method']);
        $this->assertSame('https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash:generateContent', $calls[0]['url']);
        $this->assertContains('x-goog-api-key: test-gemini-key', $calls[0]['headers']);

        $sent = json_decode($calls[0]['body'], true);
        $this->assertSame('image/png', $sent['contents'][0]['parts'][0]['inline_data']['mime_type']);
        $this->assertSame(self::png(), base64_decode($sent['contents'][0]['parts'][0]['inline_data']['data']));
        $this->assertSame('application/json', $sent['generationConfig']['responseMimeType']);
        $this->assertSame(array_merge(pixeltwin_animal_ids(), ['other', 'none']), $sent['generationConfig']['responseSchema']['properties']['species']['enum']);
        $this->assertArrayNotHasKey('additionalProperties', $sent['generationConfig']['responseSchema']);
        $this->assertSame('low', $sent['generationConfig']['thinkingConfig']['thinkingLevel']);
    }

    public function test_model_comes_from_env(): void
    {
        $_ENV['PIXELTWIN_VISION_MODEL'] = 'gemini-other';
        $this->fakeGemini(200, $this->geminiAnswer(json_encode($this->good())), $calls);
        pixeltwin_vision_send(self::png());
        $this->assertStringContainsString('/models/gemini-other:generateContent', $calls[0]['url']);
    }

    public function test_answer_off_the_form_is_refused(): void
    {
        $this->fakeGemini(200, $this->geminiAnswer(json_encode(['species' => 'cat'])));
        $answer = pixeltwin_vision_send(self::png());
        $this->assertSame(['refused' => true], $answer);
        $this->assertSame('unclear', pixeltwin_judge($answer)['reason']);
    }

    public static function blockedResponses(): array
    {
        $finished = static fn(string $reason): array => [['candidates' => [['finishReason' => $reason, 'index' => 0]]]];
        return [
            'prompt blocked' => [['promptFeedback' => ['blockReason' => 'SAFETY']]],
            'answer SAFETY' => $finished('SAFETY'),
            'answer PROHIBITED_CONTENT' => $finished('PROHIBITED_CONTENT'),
            'answer BLOCKLIST' => $finished('BLOCKLIST'),
            'answer SPII' => $finished('SPII'),
            'answer IMAGE_SAFETY' => $finished('IMAGE_SAFETY'),
        ];
    }

    #[DataProvider('blockedResponses')]
    public function test_blocked_photo_is_rejected_as_unclear_with_a_check_row(array $response): void
    {
        $this->fakeGemini(200, $response);
        $pdo = $GLOBALS['pdo'];
        $pdo->beginTransaction();
        try {
            $orders = (int) $pdo->query('SELECT COUNT(*) FROM pixeltwin_orders')->fetchColumn();
            $lastCheck = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM pixeltwin_checks')->fetchColumn();
            $r = pixeltwin_check_photo($pdo, '76561198000000042', self::png());
            $newOrders = (int) $pdo->query('SELECT COUNT(*) FROM pixeltwin_orders')->fetchColumn() - $orders;
            $stmt = $pdo->prepare('SELECT reason FROM pixeltwin_checks WHERE id > ? ORDER BY id');
            $stmt->execute([$lastCheck]);
            $newReasons = $stmt->fetchAll(\PDO::FETCH_COLUMN);
        } finally {
            $pdo->rollBack();
        }
        $this->assertFalse($r['ok']);
        $this->assertSame('unclear', $r['reason']);
        $this->assertSame(0, $newOrders);
        $this->assertSame(['unclear'], $newReasons);
    }

    public static function unusableResponses(): array
    {
        return [
            'no candidates' => [['candidates' => []]],
            'empty body' => [[]],
            'cut off' => [['candidates' => [['content' => ['parts' => [['text' => '{"is_real_animal": true, "spec']]], 'finishReason' => 'MAX_TOKENS']]]],
            'no finish reason' => [['candidates' => [['content' => ['parts' => [['text' => '{}']]]]]]],
            'no text' => [['candidates' => [['content' => ['parts' => []], 'finishReason' => 'STOP']]]],
            'only thoughts' => [['candidates' => [['content' => ['parts' => [['text' => 'hmm', 'thought' => true]]], 'finishReason' => 'STOP']]]],
        ];
    }

    #[DataProvider('unusableResponses')]
    public function test_empty_or_unfinished_response_is_unavailable_and_never_passes(array $response): void
    {
        $this->fakeGemini(200, $response);
        $pdo = $GLOBALS['pdo'];
        $pdo->beginTransaction();
        $before = (int) $pdo->query('SELECT COUNT(*) FROM pixeltwin_orders')->fetchColumn();
        try {
            pixeltwin_check_photo($pdo, '76561198000000042', self::png());
            $this->fail('Expected PixelTwinCheckUnavailable');
        } catch (\PixelTwinCheckUnavailable) {
        } finally {
            $after = (int) $pdo->query('SELECT COUNT(*) FROM pixeltwin_orders')->fetchColumn();
            $pdo->rollBack();
        }
        $this->assertSame($before, $after);
    }

    public function test_body_that_is_not_json_is_unavailable(): void
    {
        $this->fakeGemini(200, '<html>oops</html>');
        $this->expectException(\PixelTwinCheckUnavailable::class);
        pixeltwin_vision_send(self::png());
    }

    public function test_server_errors_are_tried_three_times(): void
    {
        $this->fakeGemini(503, ['error' => ['code' => 503, 'message' => 'The model is overloaded.']], $calls);
        try {
            pixeltwin_vision_send(self::png());
            $this->fail('Expected PixelTwinCheckUnavailable');
        } catch (\PixelTwinCheckUnavailable) {
        }
        $this->assertCount(3, $calls);
    }

    public function test_a_rejected_request_is_not_retried(): void
    {
        $this->fakeGemini(400, ['error' => ['code' => 400, 'message' => 'API key not valid.']], $calls);
        try {
            pixeltwin_vision_send(self::png());
            $this->fail('Expected PixelTwinCheckUnavailable');
        } catch (\PixelTwinCheckUnavailable) {
        }
        $this->assertCount(1, $calls);
    }

    public function test_missing_key_is_unavailable_without_a_call(): void
    {
        $_ENV['GEMINI_API_KEY'] = '';
        $this->fakeGemini(200, $this->geminiAnswer(json_encode($this->good())), $calls);
        try {
            pixeltwin_vision_send(self::png());
            $this->fail('Expected PixelTwinCheckUnavailable');
        } catch (\PixelTwinCheckUnavailable) {
        }
        $this->assertSame([], $calls);
    }
}
