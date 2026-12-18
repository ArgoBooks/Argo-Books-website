<?php
declare(strict_types=1);

namespace Tests\Unit\SlowSunday;

require_once PROJECT_ROOT . '/slowsunday/lib/creators.php';

final class CreatorTest extends StoreTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        slowsunday_gemini_fake(fn (string $system, string $user): array => ['content' => '{"subject":"Hi","body":"Hello there"}']);
    }

    protected function tearDown(): void
    {
        slowsunday_gemini_fake(null);
        parent::tearDown();
    }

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
        $this->assertSame('Hi', $draft['subject']);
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

    public function test_evan_signs_in_the_footer_and_never_twice(): void
    {
        slowsunday_gemini_fake(fn (string $system, string $user): array => ['content' => '{"subject":"Hi","body":"Hello there.\\n\\nThanks,\\nEvan"}']);
        $id = $this->addCreator();
        $this->assertSame("Hello there.", slowsunday_draft_creator($this->pdo, $id)['body']);
        $this->assertTrue(slowsunday_save_draft($this->pdo, $id, 'Hi', "Hello again. Evan"));
        slowsunday_send_creator($this->pdo, $id);

        $mail = $this->mails[0];
        $this->assertSame(1, substr_count($mail['html'], 'Evan'));
        $this->assertStringContainsString('Hello again.</p>', $mail['html']);
        $this->assertStringContainsString('Evan<br>Slow Sunday Games<br>', $mail['html']);
        $this->assertStringContainsString("Evan\nSlow Sunday Games\n", $mail['text']);
        $this->assertStringNotContainsString('Evan<br>', slowsunday_mail_html('<p>A receipt</p>'));
    }

    public function test_giveaway_winners_get_a_copy_and_an_email_up_to_five(): void
    {
        $id = $this->addCreator();
        $this->assertSame(['ok' => false, 'error' => 'not_sent'], slowsunday_give_giveaway_copies($this->pdo, $id, 'one@example.com'));
        slowsunday_draft_creator($this->pdo, $id);
        slowsunday_send_creator($this->pdo, $id);
        $this->mails = [];

        $result = slowsunday_give_giveaway_copies($this->pdo, $id, "One@example.com\ntwo@example.com, one@example.com; not-an-email maker@example.com");
        $this->assertSame(['ok' => true, 'given' => 2, 'owned' => 1, 'bad' => 1, 'over' => 0, 'unsent' => 0, 'left' => 3], $result);
        $this->assertTrue($this->owns('one@example.com'));
        $this->assertSame(['one@example.com', 'two@example.com'], array_column($this->mails, 'to'));
        $this->assertStringContainsString('giveaway', $this->mails[0]['text']);
        $this->assertStringContainsString('Restore purchase', $this->mails[0]['text']);
        $this->assertStringContainsString('?from=giveaway-' . $id, $this->mails[0]['text']);

        $more = slowsunday_give_giveaway_copies($this->pdo, $id, 'a@example.com b@example.com c@example.com d@example.com');
        $this->assertSame([3, 1, 0], [$more['given'], $more['over'], $more['left']]);
        $this->assertSame(5, slowsunday_creators($this->pdo)[0]['giveaways']);
    }

    public function test_the_draft_offers_giveaways_monetising_and_the_press_kit(): void
    {
        $asked = '';
        slowsunday_gemini_fake(function (string $system, string $user) use (&$asked): array {
            $asked = $user;
            return ['content' => '{"subject":"Hi","body":"Hello"}'];
        });
        slowsunday_draft_creator($this->pdo, $this->addCreator());
        $this->assertStringContainsString('monetise', $asked);
        $this->assertStringContainsString('up to 5 extra copies', $asked);
        $this->assertStringContainsString('/press/#', $asked);
    }

    public function test_a_history_creator_is_pitched_the_history_in_the_game(): void
    {
        $asked = [];
        slowsunday_gemini_fake(function (string $system, string $user) use (&$asked): array {
            $asked[] = $system . "\n" . $user;
            return ['content' => '{"subject":"Hi","body":"Hello"}'];
        });
        $history = slowsunday_add_creator($this->pdo, ['name' => 'Historian', 'email' => 'past@example.com', 'game' => 'fishus', 'audience' => 'history']);
        slowsunday_draft_creator($this->pdo, $history['id']);
        slowsunday_draft_creator($this->pdo, $this->addCreator());

        $this->assertStringContainsString('Roman history videos', $asked[0]);
        $this->assertStringContainsString('Lucrine Lake', $asked[0]);
        $this->assertStringContainsString('video idea', $asked[0]);
        $this->assertStringContainsString('never add a historical claim', $asked[0]);
        foreach ($asked as $prompt) {
            $this->assertStringContainsString('monetise', $prompt);
            $this->assertStringContainsString('up to 5 extra copies', $prompt);
            $this->assertStringContainsString('/press/#fishus-maximus', $prompt);
        }
        $this->assertStringNotContainsString('history', strtolower($asked[1]));
        $this->assertSame('history', slowsunday_creator($this->pdo, $history['id'])['audience']);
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

    public function test_the_follow_up_is_due_after_seven_days_only(): void
    {
        $now = 1_800_000_000;
        $sentAt = fn (int $ago) => date('Y-m-d H:i:s', $now - $ago);
        $this->assertFalse(slowsunday_followup_due(['status' => 'sent', 'sent_at' => $sentAt(7 * 86400 - 3600)], $now));
        $this->assertTrue(slowsunday_followup_due(['status' => 'sent', 'sent_at' => $sentAt(7 * 86400)], $now));

        $id = $this->sentCreator();
        $this->assertSame(['ok' => false, 'error' => 'not_due'], slowsunday_send_followup($this->pdo, $id));
    }

    public function test_the_follow_up_threads_under_the_first_email(): void
    {
        $id = $this->sentCreator();
        $this->pdo->prepare('UPDATE slowsunday_creators SET sent_at = DATE_SUB(NOW(), INTERVAL 8 DAY) WHERE id = ?')->execute([$id]);
        $this->assertTrue(slowsunday_draft_creator($this->pdo, $id, true)['ok']);

        $this->assertSame(['ok' => true], slowsunday_send_followup($this->pdo, $id));

        $mail = $this->mails[1];
        $messageId = $this->creator($id)['message_id'];
        $this->assertContains('In-Reply-To: ' . $messageId, $mail['opts']['headers']);
        $this->assertContains('References: ' . $messageId, $mail['opts']['headers']);
        $this->assertContains('List-Unsubscribe-Post: List-Unsubscribe=One-Click', $mail['opts']['headers']);
        $this->assertStringStartsWith('Re: ', $mail['subject']);
        $this->assertSame('followed_up', $this->creator($id)['status']);
        $this->assertSame(['ok' => false, 'error' => 'not_due'], slowsunday_send_followup($this->pdo, $id));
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
        $this->assertFalse($row['followup_due']);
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

    public function test_a_failed_follow_up_can_be_sent_again(): void
    {
        $id = $this->sentCreator();
        $this->pdo->prepare('UPDATE slowsunday_creators SET sent_at = DATE_SUB(NOW(), INTERVAL 8 DAY) WHERE id = ?')->execute([$id]);
        slowsunday_draft_creator($this->pdo, $id, true);
        $this->mailWorks = false;

        $this->assertSame(['ok' => false, 'error' => 'send_failed'], slowsunday_send_followup($this->pdo, $id));
        $this->assertNull($this->creator($id)['followed_up_at']);
        $this->assertSame('sent', $this->creator($id)['status']);

        $this->mailWorks = true;
        $this->assertSame(['ok' => true], slowsunday_send_followup($this->pdo, $id));
    }

    public function test_a_follow_up_to_a_suppressed_address_is_refused(): void
    {
        $id = $this->sentCreator();
        $this->pdo->prepare('UPDATE slowsunday_creators SET sent_at = DATE_SUB(NOW(), INTERVAL 8 DAY) WHERE id = ?')->execute([$id]);
        slowsunday_draft_creator($this->pdo, $id, true);
        $this->pdo->prepare("INSERT INTO email_suppressions (email, context, reason) VALUES (?, 'slowsunday_outreach', 'test')")->execute(['maker@example.com']);

        $this->assertSame(['ok' => false, 'error' => 'suppressed'], slowsunday_send_followup($this->pdo, $id));
        $this->assertCount(1, $this->mails);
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

        $this->pdo->prepare('UPDATE slowsunday_creators SET sent_at = DATE_SUB(NOW(), INTERVAL 8 DAY) WHERE id = ?')->execute([$id]);
        $this->assertTrue(slowsunday_save_draft($this->pdo, $id, 'Re: Hi', 'Just checking in', true));
        $this->assertSame(['ok' => true], slowsunday_send_followup($this->pdo, $id));
        $this->assertFalse(slowsunday_save_draft($this->pdo, $id, 'Re: Hi', 'Changed follow-up', true));
        $this->assertSame('Just checking in', $this->creator($id)['followup_body']);
        $this->assertSame(['ok' => false, 'error' => 'followup_sent'], slowsunday_draft_creator($this->pdo, $id, true));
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

        $this->pdo->prepare('UPDATE slowsunday_creators SET sent_at = DATE_SUB(NOW(), INTERVAL 8 DAY) WHERE id = ?')->execute([$id]);
        slowsunday_draft_creator($this->pdo, $id, true);
        $this->assertSame(['ok' => true], slowsunday_send_followup($this->pdo, $id));
        $this->assertContains('In-Reply-To: ' . $row['message_id'], $this->mails[1]['opts']['headers']);
        $this->assertFalse(slowsunday_creators($this->pdo)[0]['followup_due']);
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
