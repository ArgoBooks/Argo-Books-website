<?php
declare(strict_types=1);

namespace Tests\Unit\SlowSunday;

require_once PROJECT_ROOT . '/slowsunday/lib/creators.php';

final class CreatorTest extends StoreTestCase
{
    private function addCreator(string $email = 'maker@example.com'): int
    {
        $result = slowsunday_add_creator($this->pdo, ['name' => 'Maker', 'email' => $email, 'channel_url' => 'https://youtube.com/@maker', 'game' => 'fishus', 'note' => 'Loves fishing games']);
        $this->assertTrue($result['ok']);
        return $result['id'];
    }

    private function creator(int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM slowsunday_creators WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch();
    }

    private function sentCreator(): int
    {
        $id = $this->addCreator();
        slowsunday_draft_creator($this->pdo, $id);
        $this->assertSame(['ok' => true], slowsunday_send_creator($this->pdo, $id));
        return $id;
    }

    private function owns(string $email): bool
    {
        foreach (slowsunday_purchases_for_email($this->pdo, $email) as $p) {
            if ($p['game'] === 'fishus') {
                return true;
            }
        }
        return false;
    }

    public function test_adding_the_same_email_twice_is_refused(): void
    {
        $this->addCreator('Maker@Example.com');
        $again = slowsunday_add_creator($this->pdo, ['name' => 'Other', 'email' => 'maker@example.com', 'game' => 'fishus']);
        $this->assertSame(['ok' => false, 'error' => 'duplicate'], $again);
    }

    public function test_csv_import_skips_duplicates_and_bad_rows(): void
    {
        $this->addCreator('dup@example.com');
        $csv = "name,email,channel_url,game,note\n"
            . "Good,good@example.com,https://youtube.com/@g,fishus,hi\n"
            . "Dup,dup@example.com,,fishus,\n"
            . "Bad,not-an-email,,fishus,\n"
            . "Pixel,pixel@example.com,,pixeltwin,\n";
        $result = slowsunday_import_creators($this->pdo, $csv);
        $this->assertSame(1, $result['added']);
        $this->assertSame([['line' => 3, 'error' => 'duplicate'], ['line' => 4, 'error' => 'bad_email'], ['line' => 5, 'error' => 'unknown_game']], $result['skipped']);
    }

    public function test_rows_pasted_from_a_spreadsheet_import_by_tab(): void
    {
        $tsv = "name\temail\tchannel_url\tgame\tnote\n"
            . "Tab One\ttab1@example.com\thttps://youtube.com/@t1\tfishus\tLikes, commas\n"
            . "Tab Two\ttab2@example.com\t\tfishus\t\n";
        $result = slowsunday_import_creators($this->pdo, $tsv);
        $this->assertSame(['added' => 2, 'skipped' => []], $result);
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM slowsunday_creators WHERE email = 'tab1@example.com' AND note = 'Likes, commas'"));
    }

    public function test_a_leading_byte_order_mark_is_ignored(): void
    {
        $csv = "\xEF\xBB\xBFname,email,game\nBom,bom@example.com,fishus\n";
        $this->assertSame(['added' => 1, 'skipped' => []], slowsunday_import_creators($this->pdo, $csv));
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM slowsunday_creators WHERE email = 'bom@example.com' AND name = 'Bom'"));
    }

    public function test_sending_gives_the_game_and_links_to_it(): void
    {
        $id = $this->addCreator();
        $draft = slowsunday_draft_creator($this->pdo, $id);
        $this->assertStringContainsString('Fishus Maximus', $draft['subject']);
        $this->assertStringStartsWith("Hi Maker,\n\n", $draft['body']);
        $this->assertSame('drafted', $this->creator($id)['status']);

        $this->assertSame(['ok' => true], slowsunday_send_creator($this->pdo, $id));

        $this->assertCount(1, $this->mails);
        $mail = $this->mails[0];
        $this->assertSame('maker@example.com', $mail['to']);
        $this->assertStringContainsString("?from=creator-$id", $mail['text']);
        $this->assertStringContainsString('Restore purchase', $mail['text']);
        $this->assertStringContainsString('unsubscribe.php?t=', $mail['text']);
        $this->assertMatchesRegularExpression('/^Message-ID: <creator-' . $id . '-/', $mail['opts']['headers'][0]);
        $token = $this->creator($id)['unsubscribe_token'];
        $this->assertContains('List-Unsubscribe: <' . slowsunday_site_url() . '/api/slowsunday/unsubscribe.php?t=' . $token . '>', $mail['opts']['headers']);
        $this->assertContains('List-Unsubscribe-Post: List-Unsubscribe=One-Click', $mail['opts']['headers']);
        $this->assertSame('Evan', $mail['opts']['fromName']);
        $this->assertTrue($this->owns('maker@example.com'));
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM slowsunday_purchases WHERE email = 'maker@example.com' AND note = 'creator: #$id'"));
        $this->assertSame('sent', $this->creator($id)['status']);
        $this->assertSame(['ok' => false, 'error' => 'already_sent'], slowsunday_send_creator($this->pdo, $id));
    }

    public function test_no_more_first_emails_go_out_than_the_daily_limit(): void
    {
        $_ENV['SLOWSUNDAY_OUTREACH_DAILY_LIMIT'] = '2';
        try {
            $ids = [$this->addCreator('one@example.com'), $this->addCreator('two@example.com'), $this->addCreator('three@example.com')];
            foreach ($ids as $id) {
                slowsunday_draft_creator($this->pdo, $id);
            }
            $this->assertSame(['ok' => true], slowsunday_send_creator($this->pdo, $ids[0]));
            $this->assertSame(['ok' => true], slowsunday_send_creator($this->pdo, $ids[1]));
            $this->assertSame(['ok' => false, 'error' => 'daily_limit'], slowsunday_send_creator($this->pdo, $ids[2]));
            $this->assertSame(2, slowsunday_creators_sent_today($this->pdo));
            $this->assertNull($this->creator($ids[2])['sent_at']);
            $this->assertCount(2, $this->mails);
        } finally {
            unset($_ENV['SLOWSUNDAY_OUTREACH_DAILY_LIMIT']);
        }
    }

    public function test_evan_signs_in_the_footer_and_never_twice(): void
    {
        $id = $this->addCreator();
        $this->assertDoesNotMatchRegularExpression('/\bEvan\.?\s*$/', slowsunday_draft_creator($this->pdo, $id)['body']);
        $this->assertTrue(slowsunday_save_draft($this->pdo, $id, 'Hi', "Hello again. Evan"));
        slowsunday_send_creator($this->pdo, $id);

        $mail = $this->mails[0];
        $this->assertSame(1, substr_count($mail['html'], 'Evan'));
        $this->assertStringContainsString('Hello again.</p>', $mail['html']);
        $this->assertStringContainsString('Evan<br>Slow Sunday Games<br>', $mail['html']);
        $this->assertStringContainsString("Evan\nSlow Sunday Games\n", $mail['text']);
        $this->assertStringNotContainsString('Evan<br>', slowsunday_mail_html('<p>A receipt</p>'));
    }

    public function test_every_written_email_offers_the_copy_codes_monetising_and_the_press_kit(): void
    {
        $parts = [
            'games' => ['{pitch}', '{codes} codes', 'monetise'],
            'history' => ['{history}', '{idea}', '{codes} codes', 'monetise'],
            'study' => ['{companion}', 'stream', 'plays itself', '{codes} codes'],
            'productivity' => ['{companion}', 'readers', '{codes} codes'],
            'classroom' => ['{history}', 'classroom code', '{installs} computers', 'students'],
        ];
        $this->assertSame(array_keys(SLOWSUNDAY_CREATOR_AUDIENCES), array_keys(slowsunday_creator_templates()));
        foreach (slowsunday_creator_templates() as $audience => $templates) {
            $this->assertGreaterThanOrEqual(3, count($templates));
            foreach ($templates as [$subject, $body]) {
                $this->assertStringStartsWith("Hi {name},\n\n", str_replace("\r\n", "\n", $body));
                // A teacher has no use for thumbnails, so only the creator emails carry the press kit.
                foreach (array_merge(['{game}', '{link}', 'free'], $audience === 'classroom' ? [] : ['{press}'], $parts[$audience]) as $part) {
                    $this->assertStringContainsString($part, $subject . $body, "$audience: $part");
                }
                $this->assertStringNotContainsStringIgnoringCase('unlock', $body . $subject);
                $this->assertDoesNotMatchRegularExpression('/\bEvan\.?\s*$/', $body);
            }
        }
    }

    public function test_legionus_emails_to_twitch_streamers_lead_with_chat_and_say_the_music_is_free_to_stream(): void
    {
        $templates = slowsunday_creator_templates('legionus', true)['games'];
        $this->assertGreaterThanOrEqual(3, count($templates));
        foreach ($templates as [$subject, $body]) {
            $this->assertStringStartsWith("Hi {name},\n\n", str_replace("\r\n", "\n", $body));
            foreach (['{game}', '{pitch}', '{link}', '{press}', '{codes} codes', 'free', 'monetise', '!join', 'vote', 'CC0', 'free to stream and monetise'] as $part) {
                $this->assertStringContainsString($part, $subject . $body, $part);
            }
            // The chat feature comes before the offer of the copy.
            $this->assertLessThan(strpos($body, '{link}'), strpos($body, '!join'));
            $this->assertDoesNotMatchRegularExpression('/\bEvan\.?\s*$/', $body);
        }
        $this->assertSame(slowsunday_creator_templates()['games'], slowsunday_creator_templates('fishus', true)['games']);
        $this->assertSame(slowsunday_creator_templates()['games'], slowsunday_creator_templates('legionus')['games']);

        $added = slowsunday_add_creator($this->pdo, ['name' => 'Streamer', 'email' => 'streamer@example.com', 'game' => 'legionus', 'note' => 'Streams at https://www.twitch.tv/roman_streamer']);
        $draft = slowsunday_draft_creator($this->pdo, $added['id'])['body'];
        $this->assertStringNotContainsString('{', $draft);
        $this->assertStringContainsString('!join', $draft);
        $this->assertStringContainsString('free to stream and monetise', $draft);
        $this->assertStringContainsString('5 codes', $draft);
        $this->assertStringContainsString('/press/#legionus-maximus', $draft);
    }

    public function test_legionus_emails_mention_streaming_only_when_the_channel_links_twitch(): void
    {
        $saved = $_ENV['YOUTUBE_API_KEY'] ?? null;
        $_ENV['YOUTUBE_API_KEY'] = 'dummy-key';
        $asked = [];
        $http = function (string $url) use (&$asked): array {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $asked[] = $query['forHandle'] ?? '';
            $description = ($query['forHandle'] ?? '') === 'streamer' ? 'Live most nights! twitch.tv/legion_live' : 'New survivors-like videos every week. Watch on twitch.tv/directory sometimes.';
            return [200, json_encode(['items' => [['snippet' => ['description' => $description]]]])];
        };
        try {
            $draft = function (string $handle) use ($http): string {
                $added = slowsunday_add_creator($this->pdo, ['name' => ucfirst($handle), 'email' => "$handle@example.com", 'channel_url' => "https://www.youtube.com/@$handle", 'game' => 'legionus']);
                return slowsunday_draft_creator($this->pdo, $added['id'], $http)['body'];
            };
            $this->assertStringContainsString('!join', $draft('streamer'));
            $plain = $draft('youtuber');
            $this->assertStringNotContainsStringIgnoringCase('stream', $plain);
            $this->assertStringNotContainsString('!join', $plain);
            $this->assertStringContainsString('survivors-style action game', $plain);
            $this->assertSame(['streamer', 'youtuber'], $asked);

            // Only Legionus gaming channels are looked up, since no other email mentions Twitch.
            $history = slowsunday_add_creator($this->pdo, ['name' => 'Historian', 'email' => 'historian@example.com', 'channel_url' => 'https://www.youtube.com/@streamer', 'game' => 'legionus', 'audience' => 'history']);
            $this->assertStringNotContainsString('!join', slowsunday_draft_creator($this->pdo, $history['id'], $http)['body']);
            $this->assertCount(2, $asked);
        } finally {
            if ($saved === null) {
                unset($_ENV['YOUTUBE_API_KEY']);
            } else {
                $_ENV['YOUTUBE_API_KEY'] = $saved;
            }
        }

        $quiet = slowsunday_add_creator($this->pdo, ['name' => 'Quiet', 'email' => 'quiet@example.com', 'game' => 'legionus']);
        $this->assertStringNotContainsString('!join', slowsunday_draft_creator($this->pdo, $quiet['id'])['body']);
    }

    public function test_the_draft_fills_in_the_creator_and_game_and_changes_on_each_press(): void
    {
        $id = $this->addCreator();
        $first = slowsunday_draft_creator($this->pdo, $id);
        $second = slowsunday_draft_creator($this->pdo, $id);

        foreach ([$first, $second] as $draft) {
            $this->assertStringNotContainsString('{', $draft['subject'] . $draft['body']);
            $this->assertStringContainsString("?from=creator-$id", $draft['body']);
            $this->assertStringContainsString('/press/#fishus-maximus', $draft['body']);
            $this->assertStringContainsString('5 codes', $draft['body']);
            $this->assertStringContainsString('Bay of Naples', $draft['body']);
        }
        $this->assertNotSame($first['body'], $second['body']);
        $this->assertSame($second['body'], $this->creator($id)['draft_body']);
    }

    public function test_a_history_creator_is_pitched_the_history_in_the_game(): void
    {
        $history = slowsunday_add_creator($this->pdo, ['name' => 'Historian', 'email' => 'past@example.com', 'game' => 'fishus', 'audience' => 'history']);
        $pitch = slowsunday_draft_creator($this->pdo, $history['id'])['body'];
        $plain = slowsunday_draft_creator($this->pdo, $this->addCreator())['body'];

        $this->assertStringContainsString('Lucrine Lake', $pitch);
        $this->assertStringContainsString('Roman passion for fish', $pitch);
        $this->assertStringNotContainsString('Lucrine Lake', $plain);
        $this->assertSame('history', slowsunday_creator($this->pdo, $history['id'])['audience']);
    }

    public function test_study_productivity_and_classroom_creators_get_their_own_pitch(): void
    {
        $drafts = [];
        foreach (['study' => 'farmus', 'productivity' => 'fishus', 'classroom' => 'mosaicus'] as $audience => $game) {
            $added = slowsunday_add_creator($this->pdo, ['name' => ucfirst($audience), 'email' => "$audience@example.com", 'game' => $game, 'audience' => $audience]);
            $this->assertTrue($added['ok']);
            $this->assertSame($audience, slowsunday_creator($this->pdo, $added['id'])['audience']);
            $drafts[$audience] = slowsunday_draft_creator($this->pdo, $added['id'])['body'];
            $this->assertStringNotContainsString('{', $drafts[$audience]);
            $this->assertStringContainsString("?from=creator-{$added['id']}", $drafts[$audience]);
        }

        $this->assertStringContainsString('strip along the bottom of the screen', $drafts['study']);
        $this->assertStringContainsString('farm keeps growing on its own', $drafts['study']);
        $this->assertStringContainsString('stream', $drafts['study']);
        $this->assertStringContainsString('5 codes', $drafts['study']);
        $this->assertStringContainsString('Bay of Naples', $drafts['productivity']);
        $this->assertStringContainsString('while you work', $drafts['productivity']);
        $this->assertStringContainsString('readers', $drafts['productivity']);
        $this->assertStringContainsString('Cave Canem', $drafts['classroom']);
        $this->assertStringContainsString('classroom code that works on up to 30 computers', $drafts['classroom']);
        $this->assertStringContainsString('students', $drafts['classroom']);
        $this->assertStringNotContainsString('5 codes', $drafts['classroom']);
    }

    public function test_each_audience_takes_only_its_games(): void
    {
        $this->assertSame(['ok' => false, 'error' => 'game_not_for_audience'], slowsunday_add_creator($this->pdo, ['name' => 'A', 'email' => 'a@example.com', 'game' => 'legionus', 'audience' => 'study']));
        $this->assertSame(['ok' => false, 'error' => 'game_not_for_audience'], slowsunday_add_creator($this->pdo, ['name' => 'B', 'email' => 'b@example.com', 'game' => 'mosaicus', 'audience' => 'productivity']));
        $this->assertSame(['ok' => false, 'error' => 'game_not_for_audience'], slowsunday_add_creator($this->pdo, ['name' => 'C', 'email' => 'c@example.com', 'game' => 'farmus', 'audience' => 'classroom']));
        $unknown = slowsunday_add_creator($this->pdo, ['name' => 'D', 'email' => 'd@example.com', 'game' => 'legionus', 'audience' => 'podcast']);
        $this->assertSame('games', slowsunday_creator($this->pdo, $unknown['id'])['audience']);
    }

    public function test_csv_import_takes_the_new_audiences(): void
    {
        $csv = "name,email,channel_url,game,audience,note\n"
            . "Focus,focus@example.com,https://youtube.com/@focus,fishus,study,\n"
            . "Letter,letter@example.com,https://deepwork.blog,farmus,Productivity,\n"
            . "Latin,latin@example.com,,legionus,classroom,Latin teachers' newsletter\n"
            . "Wrong,wrong@example.com,,legionus,study,\n";
        $result = slowsunday_import_creators($this->pdo, $csv);
        $this->assertSame(3, $result['added']);
        $this->assertSame([['line' => 5, 'error' => 'game_not_for_audience']], $result['skipped']);
        $stmt = $this->pdo->prepare('SELECT email, audience FROM slowsunday_creators WHERE environment = ? ORDER BY email');
        $stmt->execute([current_environment()]);
        $this->assertSame(['focus@example.com' => 'study', 'latin@example.com' => 'classroom', 'letter@example.com' => 'productivity'], $stmt->fetchAll(\PDO::FETCH_KEY_PAIR));
    }

    public function test_the_follow_up_fits_each_audience(): void
    {
        $base = ['name' => 'Sam Smith', 'game' => 'fishus', 'draft_subject' => 'Hello'];
        $this->assertStringContainsString('codes for your viewers', slowsunday_followup_text($base + ['audience' => 'study'])['body']);
        $this->assertStringContainsString('codes for your readers', slowsunday_followup_text($base + ['audience' => 'productivity'])['body']);
        $classroom = slowsunday_followup_text(['audience' => 'classroom', 'game' => 'mosaicus'] + $base);
        $this->assertStringContainsString('classroom code for up to 30 computers', $classroom['body']);
        $this->assertStringNotContainsString('viewers', $classroom['body']);
        $this->assertSame('Re: Hello', $classroom['subject']);
    }

    private function affiliate(string $email): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM slowsunday_affiliates WHERE environment = ? AND email = ?');
        $stmt->execute([current_environment(), $email]);
        return $stmt->fetch() ?: null;
    }

    public function test_sending_makes_the_creator_an_affiliate_with_their_link_in_the_email(): void
    {
        $id = $this->sentCreator();

        $affiliate = $this->affiliate('maker@example.com');
        $this->assertSame('maker', $affiliate['code']);
        $this->assertSame('active', $affiliate['status']);
        $this->assertSame($id, (int) $affiliate['creator_id']);
        $this->assertSame('https://youtube.com/@maker', $affiliate['channel_url']);

        $link = slowsunday_site_url() . '/fishus-maximus/?ref=maker';
        $dashboard = slowsunday_site_url() . '/creators/dashboard/';
        $text = $this->mails[0]['text'];
        $this->assertStringContainsString("Your own link: $link. You get half the price of every game sold through it, for 30 days after they click. Your sales and earnings: $dashboard", $text);
        $this->assertLessThan(strpos($text, 'To unlock your free copy:'), strpos($text, 'Your own link:'));
        $this->assertStringContainsString('half the price', $this->mails[0]['html']);
        $this->assertStringContainsString('<a href="' . $link . '"', $this->mails[0]['html']);
        $this->assertStringContainsString('<a href="' . $dashboard . '"', $this->mails[0]['html']);
    }

    public function test_a_classroom_creator_is_enrolled_but_told_nothing_about_a_link(): void
    {
        $added = slowsunday_add_creator($this->pdo, ['name' => 'Teacher', 'email' => 'teacher@example.com', 'game' => 'mosaicus', 'audience' => 'classroom']);
        slowsunday_draft_creator($this->pdo, $added['id']);
        $this->assertSame(['ok' => true], slowsunday_send_creator($this->pdo, $added['id']));

        $affiliate = slowsunday_affiliate_for_creator($this->pdo, $added['id']);
        $this->assertSame('teacher', $affiliate['code']);
        $this->assertStringNotContainsString('Your own link', $this->mails[0]['text'] . $this->mails[0]['html']);
        $this->assertStringNotContainsString('Your own link', slowsunday_followup_text(slowsunday_creator($this->pdo, $added['id']), $affiliate)['body']);
    }

    public function test_an_affiliate_who_is_not_active_gets_no_link(): void
    {
        slowsunday_add_affiliate($this->pdo, ['name' => 'Applied', 'email' => 'maker@example.com'], 'pending');
        $id = $this->sentCreator();

        $this->assertSame('pending', slowsunday_affiliate_for_creator($this->pdo, $id)['status']);
        $this->assertStringNotContainsString('Your own link', $this->mails[0]['text']);
    }

    public function test_a_failed_enrolment_does_not_stop_the_email(): void
    {
        $id = $this->addCreator();
        slowsunday_draft_creator($this->pdo, $id);
        $this->pdo->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [FailingAffiliateStatement::class]);
        try {
            $this->assertSame(['ok' => true], slowsunday_send_creator($this->pdo, $id));
        } finally {
            $this->pdo->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [\PDOStatement::class]);
        }

        $this->assertNull($this->affiliate('maker@example.com'));
        $this->assertStringContainsString('To unlock your free copy:', $this->mails[0]['text']);
        $this->assertStringNotContainsString('Your own link', $this->mails[0]['text']);
    }

    public function test_every_sent_creator_is_enrolled_once(): void
    {
        $sent = $this->pdo->prepare('UPDATE slowsunday_creators SET sent_at = NOW() WHERE id = ?');
        $first = $this->addCreator('one@example.com');
        $second = $this->addCreator('two@example.com');
        $this->addCreator('new@example.com');
        $sent->execute([$first]);
        $sent->execute([$second]);

        $this->assertSame(2, slowsunday_enroll_sent_creators($this->pdo));
        $this->assertSame(0, slowsunday_enroll_sent_creators($this->pdo));
        $this->assertSame('maker', slowsunday_affiliate_for_creator($this->pdo, $first)['code']);
        $this->assertSame('maker2', slowsunday_affiliate_for_creator($this->pdo, $second)['code']);
        $this->assertNull($this->affiliate('new@example.com'));
    }

    public function test_the_follow_up_carries_the_creators_link(): void
    {
        $id = $this->sentCreator();
        $body = slowsunday_followup_text(slowsunday_creator($this->pdo, $id), slowsunday_affiliate_for_creator($this->pdo, $id))['body'];

        $link = slowsunday_site_url() . '/fishus-maximus/?ref=maker';
        $this->assertStringContainsString("Your own link: $link.", $body);
        $this->assertLessThan(strpos($body, 'No worries at all'), strpos($body, $link));
    }

    public function test_a_suppressed_address_gets_nothing(): void
    {
        $id = $this->addCreator();
        slowsunday_draft_creator($this->pdo, $id);
        $this->pdo->prepare("INSERT INTO email_suppressions (email, context, reason) VALUES (?, 'slowsunday_outreach', 'test')")->execute(['maker@example.com']);

        $this->assertSame(['ok' => false, 'error' => 'suppressed'], slowsunday_send_creator($this->pdo, $id));
        $this->assertCount(0, $this->mails);
        $this->assertSame(0, $this->countRows("SELECT COUNT(*) FROM slowsunday_purchases WHERE email = 'maker@example.com'"));
    }

    public function test_a_failed_send_leaves_no_free_copy(): void
    {
        $id = $this->addCreator();
        slowsunday_draft_creator($this->pdo, $id);
        $this->mailWorks = false;

        $this->assertSame(['ok' => false, 'error' => 'send_failed'], slowsunday_send_creator($this->pdo, $id));
        $this->assertSame(0, $this->countRows("SELECT COUNT(*) FROM slowsunday_purchases WHERE email = 'maker@example.com'"));
        $this->assertSame('drafted', $this->creator($id)['status']);
        $this->assertNull($this->creator($id)['sent_at']);
    }

    public function test_unsubscribe_and_bounce_stop_email_but_keep_the_copy(): void
    {
        $id = $this->sentCreator();
        $token = $this->creator($id)['unsubscribe_token'];

        $this->assertNull(slowsunday_creator_by_token($this->pdo, 'nope'));
        $this->assertNull(slowsunday_creator_by_token($this->pdo, str_repeat('b', 64)));
        $this->assertSame($id, (int) slowsunday_creator_by_token($this->pdo, $token)['id']);
        $this->assertSame('sent', $this->creator($id)['status']);
        $this->assertFalse(slowsunday_unsubscribe($this->pdo, 'nope'));
        $this->assertTrue(slowsunday_unsubscribe($this->pdo, $token));
        $this->assertSame('unsubscribed', $this->creator($id)['status']);
        $this->assertTrue($this->owns('maker@example.com'));

        $bounceId = $this->addCreator('bounce@example.com');
        slowsunday_draft_creator($this->pdo, $bounceId);
        slowsunday_send_creator($this->pdo, $bounceId);
        $this->assertTrue(slowsunday_creator_bounced($this->pdo, 'bounce@example.com', 'hard'));
        $this->assertSame('bounced', $this->creator($bounceId)['status']);
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM email_suppressions WHERE email = 'bounce@example.com' AND context = 'slowsunday_outreach'"));
        $this->assertTrue($this->owns('bounce@example.com'));
        $this->assertFalse(slowsunday_creator_bounced($this->pdo, 'unknown@example.com', 'hard'));
        $this->assertSame(['ok' => false, 'error' => 'bounced'], slowsunday_send_creator($this->pdo, $bounceId));
    }

    public function test_the_list_counts_visits_and_logs_actions(): void
    {
        $id = $this->sentCreator();
        $this->pdo->prepare("INSERT INTO slowsunday_visits (environment, visitor, page, source, device, landing) VALUES ('sandbox', 'v', 'p', ?, 'computer', 1)")->execute(["creator-$id"]);
        $row = slowsunday_creators($this->pdo)[0];
        $this->assertSame(1, $row['visits']);
        $this->assertSame(0, $row['downloads']);
        $this->assertSame(['sent', 'drafted', 'added'], array_column(slowsunday_creator_log_entries($this->pdo, $id), 'action'));
    }

    public function test_a_creator_bounced_before_sending_gets_no_copy(): void
    {
        $id = $this->addCreator();
        slowsunday_draft_creator($this->pdo, $id);
        $this->assertTrue(slowsunday_creator_bounced($this->pdo, 'maker@example.com', 'hard'));

        $this->assertSame(['ok' => false, 'error' => 'bounced'], slowsunday_send_creator($this->pdo, $id));
        $this->assertCount(0, $this->mails);
        $this->assertSame(0, $this->countRows("SELECT COUNT(*) FROM slowsunday_purchases WHERE email = 'maker@example.com'"));
    }

    public function test_a_failed_send_keeps_a_copy_the_creator_already_owned(): void
    {
        $id = $this->addCreator();
        slowsunday_draft_creator($this->pdo, $id);
        slowsunday_give_free_copy($this->pdo, 'maker@example.com', 'fishus', '', 'hand');
        $this->mailWorks = false;

        $this->assertSame(['ok' => false, 'error' => 'send_failed'], slowsunday_send_creator($this->pdo, $id));
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM slowsunday_purchases WHERE email = 'maker@example.com' AND status = 'paid'"));
    }

    public function test_a_throw_while_sending_restores_the_claim_and_the_copy(): void
    {
        $id = $this->addCreator();
        slowsunday_draft_creator($this->pdo, $id);
        slowsunday_mail_fake(function (): bool {
            throw new \RuntimeException('mailer down');
        });

        $this->assertSame(['ok' => false, 'error' => 'send_failed'], slowsunday_send_creator($this->pdo, $id));
        $this->assertNull($this->creator($id)['sent_at']);
        $this->assertSame(0, $this->countRows("SELECT COUNT(*) FROM slowsunday_purchases WHERE email = 'maker@example.com'"));
    }

    public function test_creator_text_is_escaped_in_the_html_email(): void
    {
        $id = $this->addCreator();
        slowsunday_save_draft($this->pdo, $id, 'Hi', 'Hello <script>alert(1)</script>');
        $this->assertSame(['ok' => true], slowsunday_send_creator($this->pdo, $id));

        $this->assertStringNotContainsString('<script>', $this->mails[0]['html']);
        $this->assertStringContainsString('&lt;script&gt;', $this->mails[0]['html']);
    }

    public function test_unsubscribing_twice_is_calm(): void
    {
        $id = $this->addCreator();
        $token = $this->creator($id)['unsubscribe_token'];

        $this->assertTrue(slowsunday_unsubscribe($this->pdo, $token));
        $this->assertTrue(slowsunday_unsubscribe($this->pdo, $token));
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM email_suppressions WHERE email = 'maker@example.com' AND context = 'slowsunday_outreach'"));
    }

    public function test_a_draft_is_not_saved_after_its_email_was_sent(): void
    {
        $id = $this->addCreator();
        $this->assertTrue(slowsunday_save_draft($this->pdo, $id, 'Hi', 'Hello'));
        $this->assertTrue(slowsunday_save_draft($this->pdo, $id, 'Hi', 'Hello'));
        $this->assertSame(['ok' => true], slowsunday_send_creator($this->pdo, $id));

        $this->assertFalse(slowsunday_save_draft($this->pdo, $id, 'Changed', 'Changed after sending'));
        $this->assertSame('Hello', $this->creator($id)['draft_body']);
        $this->assertSame(['ok' => false, 'error' => 'already_sent'], slowsunday_draft_creator($this->pdo, $id));
        $this->assertFalse(slowsunday_save_draft($this->pdo, 999999, 'Hi', 'Hello'));
    }

    public function test_a_send_whose_status_write_fails_still_counts_as_sent(): void
    {
        $id = $this->addCreator();
        slowsunday_draft_creator($this->pdo, $id);
        $this->pdo->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [FailingSentStatusStatement::class]);
        try {
            $this->assertSame(['ok' => true], slowsunday_send_creator($this->pdo, $id));
        } finally {
            $this->pdo->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [\PDOStatement::class]);
        }

        $row = $this->creator($id);
        $this->assertSame('drafted', $row['status']);
        $this->assertNotNull($row['sent_at']);
        $this->assertSame('Message-ID: ' . $row['message_id'], $this->mails[0]['opts']['headers'][0]);
        $this->assertTrue($this->owns('maker@example.com'));
        $this->assertSame('sent', slowsunday_creator($this->pdo, $id)['status']);
        $this->assertSame('sent', slowsunday_creators($this->pdo)[0]['status']);
        $this->assertSame(['ok' => false, 'error' => 'already_sent'], slowsunday_send_creator($this->pdo, $id));
    }

    public function test_deleting_a_creator_keeps_the_free_copies_the_suppression_and_the_found_channel(): void
    {
        $id = $this->sentCreator();
        slowsunday_give_free_copy($this->pdo, 'winner@example.com', 'fishus', '#' . $id, 'giveaway');
        $this->assertTrue(slowsunday_unsubscribe($this->pdo, $this->creator($id)['unsubscribe_token']));
        $this->pdo->prepare(
            "INSERT INTO slowsunday_creator_candidates (environment, channel_id, title, subscribers, game, video_id, video_title, status, creator_id)
             VALUES ('sandbox', 'UCmaker', 'Maker', 5000, 'fishus', 'vid1', 'A video', 'added', ?)"
        )->execute([$id]);
        $this->pdo->prepare("INSERT INTO slowsunday_creator_log (environment, creator_id, action) VALUES ('production', ?, 'added')")->execute([$id]);
        $this->pdo->prepare(
            "INSERT INTO slowsunday_creators (environment, name, email, game, unsubscribe_token) VALUES ('production', 'Live', 'live@example.com', 'fishus', ?)"
        )->execute([bin2hex(random_bytes(32))]);
        $liveId = (int) $this->pdo->lastInsertId();
        $other = $this->addCreator('other@example.com');

        $this->assertTrue(slowsunday_delete_creator($this->pdo, $id));

        $this->assertNull(slowsunday_creator($this->pdo, $id));
        $this->assertSame([], slowsunday_creator_log_entries($this->pdo, $id));
        $this->assertSame([$other], array_map('intval', array_column(slowsunday_creators($this->pdo), 'id')));
        $this->assertSame(['added'], array_column(slowsunday_creator_log_entries($this->pdo, $other), 'action'));
        $this->assertTrue($this->owns('maker@example.com'));
        $this->assertTrue($this->owns('winner@example.com'));
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM email_suppressions WHERE email = 'maker@example.com' AND context = 'slowsunday_outreach'"));
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM slowsunday_creator_candidates WHERE channel_id = 'UCmaker' AND status = 'added'"));
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM slowsunday_creator_log WHERE creator_id = ? AND environment = 'production'", [$id]));

        $this->assertFalse(slowsunday_delete_creator($this->pdo, $id));
        $this->assertFalse(slowsunday_delete_creator($this->pdo, $liveId));
        $this->assertSame(1, $this->countRows('SELECT COUNT(*) FROM slowsunday_creators WHERE id = ?', [$liveId]));
    }
}

final class FailingAffiliateStatement extends \PDOStatement
{
    protected function __construct()
    {
    }

    public function execute(?array $params = null): bool
    {
        if (str_contains($this->queryString, 'slowsunday_affiliates')) {
            throw new \PDOException('affiliates table missing');
        }
        return parent::execute($params);
    }
}

final class FailingSentStatusStatement extends \PDOStatement
{
    protected function __construct()
    {
    }

    public function execute(?array $params = null): bool
    {
        if (str_contains($this->queryString, "SET status = 'sent'")) {
            throw new \PDOException('The database went away.');
        }
        return parent::execute($params);
    }
}
