<?php
declare(strict_types=1);

namespace Tests\Unit\SlowSunday;

require_once PROJECT_ROOT . '/slowsunday/lib/followup_writer.php';

final class FollowupWriterTest extends StoreTestCase
{
    private array $savedKeys = [];
    /** @var string[] The Gemini answers still to be given, in order; the last one repeats. */
    private array $answers = [];
    /** @var string[] */
    private array $urls = [];
    /** @var string[] The text of each prompt Gemini was sent. */
    private array $prompts = [];
    private int $youtubeStatus = 200;
    private int $geminiStatus = 200;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['YOUTUBE_API_KEY', 'GEMINI_API_KEY', 'SLOWSUNDAY_FOLLOWUP_MODEL'] as $name) {
            $this->savedKeys[$name] = $_ENV[$name] ?? null;
        }
        $_ENV['YOUTUBE_API_KEY'] = 'dummy-youtube';
        $_ENV['GEMINI_API_KEY'] = 'dummy-gemini';
        unset($_ENV['SLOWSUNDAY_FOLLOWUP_MODEL']);
    }

    protected function tearDown(): void
    {
        foreach ($this->savedKeys as $name => $value) {
            if ($value === null) {
                unset($_ENV[$name]);
            } else {
                $_ENV[$name] = $value;
            }
        }
        parent::tearDown();
    }

    private function http(): callable
    {
        return function (string $url, ?string $post = null): array {
            $this->urls[] = $url;
            if (str_contains($url, 'generativelanguage')) {
                $this->prompts[] = json_decode((string) $post, true)['contents'][0]['parts'][0]['text'];
                $answer = count($this->answers) > 1 ? array_shift($this->answers) : $this->answers[0];
                return [$this->geminiStatus, json_encode(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => $answer]]]]]])];
            }
            if (str_contains($url, '/channels?')) {
                return [$this->youtubeStatus, json_encode(['items' => [[
                    'id' => 'UCmaker',
                    'snippet' => ['title' => 'Maker Plays', 'description' => 'Quiet games. Mail me at maker@example.com'],
                    'statistics' => ['subscriberCount' => '4200'],
                    'contentDetails' => ['relatedPlaylists' => ['uploads' => 'UUmaker']],
                ]]])];
            }
            return [200, json_encode(['items' => [['snippet' => ['title' => 'I restored a lighthouse &amp; a dock']], ['snippet' => ['title' => 'Rainy day fishing']]]])];
        };
    }

    private function sentCreator(string $email = 'maker@example.com', array $fields = []): int
    {
        $result = slowsunday_add_creator($this->pdo, $fields + [
            'name' => 'Maker Jones', 'email' => $email, 'channel_url' => 'https://youtube.com/@maker', 'game' => 'fishus',
        ]);
        $this->assertTrue($result['ok']);
        slowsunday_draft_creator($this->pdo, $result['id']);
        $this->assertSame(['ok' => true], slowsunday_send_creator($this->pdo, $result['id']));
        return $result['id'];
    }

    private function link(int $id): string
    {
        return slowsunday_creator_link(slowsunday_affiliate_for_creator($this->pdo, $id), slowsunday_game('fishus'));
    }

    private function goodBody(string $link): string
    {
        return "Hi Maker,\n\nYour lighthouse restoration took real patience with that dock. Fishus Maximus suits people who like slow water.\n\n"
            . "Your free copy is still unlocked. Your own link pays you half of every sale: $link\n\nThere are 5 giveaway codes if you want them.";
    }

    public function test_a_good_answer_is_saved_and_returned_as_the_draft(): void
    {
        $id = $this->sentCreator();
        $this->answers = [$this->goodBody($this->link($id)) . "\n\nEvan"];

        $result = slowsunday_write_followup($this->pdo, $id, $this->http());

        $creator = slowsunday_creator($this->pdo, $id);
        $this->assertSame(['ok' => true, 'subject' => 'Re: ' . $creator['draft_subject'], 'body' => $this->goodBody($this->link($id))], $result);
        $this->assertSame([$result['subject'], $result['body']], [$creator['followup_subject'], $creator['followup_body']]);
        $this->assertNull($creator['followed_up_at']);
        $this->assertSame(['subject' => $result['subject'], 'body' => $result['body']], slowsunday_followup_shown($creator));
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM slowsunday_creator_log WHERE creator_id = ? AND action = 'followup_written'", [$id]));
        $this->assertStringContainsString('forHandle=maker', $this->urls[0]);
        $this->assertStringContainsString('playlistId=UUmaker', $this->urls[1]);
        $this->assertStringContainsString('/models/gemini-3.6-flash:generateContent?key=dummy-gemini', $this->urls[2]);
    }

    public function test_the_prompt_holds_the_facts_the_offer_and_no_examples_yet(): void
    {
        $id = $this->sentCreator();
        $this->answers = [$this->goodBody($this->link($id))];

        slowsunday_write_followup($this->pdo, $id, $this->http());

        $prompt = $this->prompts[0];
        foreach (['I restored a lighthouse & a dock', 'Fishus Maximus', $this->link($id), 'half of every sale', '50%', 'Hi Maker,', 'Saskatoon', '5 giveaway codes', 'I hope this finds you well'] as $part) {
            $this->assertStringContainsString($part, $prompt);
        }
        $this->assertStringNotContainsString('maker@example.com', $prompt);
        $this->assertStringNotContainsString('Follow-ups sent before', $prompt);
    }

    public function test_sent_written_followups_are_the_examples_with_this_creators_link(): void
    {
        $first = $this->sentCreator('first@example.com');
        $this->answers = [$this->goodBody($this->link($first))];
        $written = slowsunday_write_followup($this->pdo, $first, $this->http());
        $this->assertSame(['ok' => true], slowsunday_send_followup($this->pdo, $first, $written['subject'], $written['body']));

        $second = $this->sentCreator('second@example.com');
        $this->answers = [$this->goodBody($this->link($second))];
        $this->assertTrue(slowsunday_write_followup($this->pdo, $second, $this->http())['ok']);

        $prompt = end($this->prompts);
        $this->assertStringContainsString('Follow-ups sent before', $prompt);
        $this->assertStringContainsString('that dock', $prompt);
        $this->assertNotSame($this->link($first), $this->link($second));
        $this->assertDoesNotMatchRegularExpression('#' . preg_quote($this->link($first), '#') . '(?!\w)#', $prompt);
    }

    public function test_a_broken_answer_is_retried_once_then_refused(): void
    {
        $id = $this->sentCreator();
        $good = $this->goodBody($this->link($id));

        $this->answers = ['I hope this finds you well. ' . $good];
        $result = slowsunday_write_followup($this->pdo, $id, $this->http());
        $this->assertSame(['ok' => false, 'error' => 'rules: banned phrase "I hope this finds you well"'], $result);
        $this->assertCount(2, $this->prompts);
        $this->assertNull(slowsunday_creator($this->pdo, $id)['followup_body']);

        $this->answers = [$good . " \u{2014} really"];
        $this->assertSame(['ok' => false, 'error' => 'rules: em dash'], slowsunday_write_followup($this->pdo, $id, $this->http()));

        $this->answers = [$good . ' Enjoy!', $good];
        $this->assertTrue(slowsunday_write_followup($this->pdo, $id, $this->http())['ok']);
    }

    public function test_a_creator_without_a_readable_channel_or_an_answer_is_refused(): void
    {
        $none = $this->sentCreator('none@example.com', ['channel_url' => '']);
        $this->answers = ['unused'];
        $this->assertSame(['ok' => false, 'error' => 'no_channel'], slowsunday_write_followup($this->pdo, $none, $this->http()));
        $this->assertSame([], $this->urls);

        $id = $this->sentCreator();
        $this->youtubeStatus = 403;
        $this->assertSame(['ok' => false, 'error' => 'youtube'], slowsunday_write_followup($this->pdo, $id, $this->http()));

        $this->youtubeStatus = 200;
        $this->geminiStatus = 500;
        $this->assertSame(['ok' => false, 'error' => 'gemini'], slowsunday_write_followup($this->pdo, $id, $this->http()));
        $this->assertNull(slowsunday_creator($this->pdo, $id)['followup_body']);
        $this->assertSame(slowsunday_followup_text(slowsunday_creator($this->pdo, $id)), slowsunday_followup_shown(slowsunday_creator($this->pdo, $id)));
    }

    public function test_classroom_unsent_and_already_followed_up_creators_are_not_written(): void
    {
        $teacher = $this->sentCreator('teacher@example.com', ['game' => 'mosaicus', 'audience' => 'classroom']);
        $this->assertSame(['ok' => false, 'error' => 'no_affiliate'], slowsunday_write_followup($this->pdo, $teacher, $this->http()));

        $unsent = slowsunday_add_creator($this->pdo, ['name' => 'New', 'email' => 'new@example.com', 'game' => 'fishus'])['id'];
        $this->assertSame(['ok' => false, 'error' => 'not_followable'], slowsunday_write_followup($this->pdo, $unsent, $this->http()));

        $done = $this->sentCreator();
        slowsunday_send_followup($this->pdo, $done, 'Re: x', 'Hi');
        $this->assertSame(['ok' => false, 'error' => 'already_followed_up'], slowsunday_write_followup($this->pdo, $done, $this->http()));
        $this->assertSame([], $this->urls);
    }

    public function test_the_channel_is_taken_from_the_candidate_row_first(): void
    {
        $id = $this->sentCreator('cand@example.com', ['channel_url' => 'https://www.youtube.com/channel/UCfromurl']);
        $creator = slowsunday_creator($this->pdo, $id);

        $facts = slowsunday_channel_facts($this->pdo, $creator, $this->http());
        $this->assertStringContainsString('id=UCfromurl', $this->urls[0]);
        $this->assertSame(['Maker Plays', 4200, null], [$facts['title'], $facts['subscribers'], $facts['found_video']]);

        $this->pdo->prepare(
            "INSERT INTO slowsunday_creator_candidates (environment, channel_id, title, subscribers, game, video_id, video_title, status, creator_id)
             VALUES ('sandbox', 'UCfound', 'Maker', 4200, 'fishus', 'v1', 'Found fishing video', 'added', ?)"
        )->execute([$id]);
        $this->urls = [];
        $facts = slowsunday_channel_facts($this->pdo, $creator, $this->http());
        $this->assertStringContainsString('id=UCfound', $this->urls[0]);
        $this->assertSame('Found fishing video', $facts['found_video']);
    }

    public function test_the_rules_a_draft_can_break(): void
    {
        $link = 'https://slowsundaygames.com/fishus-maximus/?ref=excitedfan';
        $clean = "Hi Sam,\n\n" . str_repeat('word ', 95) . $link;
        $this->assertSame([], slowsunday_followup_problems($clean, $link));
        $this->assertSame([], slowsunday_followup_problems($clean));

        $this->assertSame(['link missing'], slowsunday_followup_problems('Hi Sam, no address here.'));
        $this->assertSame(['link missing'], slowsunday_followup_problems($clean . '2', $link));
        $this->assertSame(['exclamation mark'], slowsunday_followup_problems($clean . ' Wow!', $link));
        $this->assertSame(['list'], slowsunday_followup_problems($clean . "\n- one", $link));
        $this->assertSame(['list'], slowsunday_followup_problems($clean . "\n2. two", $link));
        $this->assertSame(['more than 160 words'], slowsunday_followup_problems($clean . str_repeat(' more', 80), $link));
        $this->assertSame(['banned phrase "I\'d love to"'], slowsunday_followup_problems($clean . " I\u{2019}d LOVE to hear.", $link));
        $this->assertSame(['en dash'], slowsunday_followup_problems($clean . " \u{2013} really", $link));
        $this->assertSame(['markdown'], slowsunday_followup_problems($clean . ' **bold**', $link));
        $this->assertSame(['markdown'], slowsunday_followup_problems($clean . ' [here](there)', $link));
        foreach (['I came across your channel', 'I wanted to reach out', 'excited', 'amazing content', 'resonate', 'elevate', 'seamless'] as $phrase) {
            $this->assertSame(['banned phrase "' . $phrase . '"'], slowsunday_followup_problems($clean . ' ' . strtoupper($phrase), $link));
        }
    }
}
