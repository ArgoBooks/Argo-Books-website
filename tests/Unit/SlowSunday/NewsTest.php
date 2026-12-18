<?php
declare(strict_types=1);

namespace Tests\Unit\SlowSunday;

require_once PROJECT_ROOT . '/slowsunday/lib/news.php';
require_once PROJECT_ROOT . '/slowsunday/lib/creators.php';

final class NewsTest extends StoreTestCase
{
    private function subscriber(string $email): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM slowsunday_subscribers WHERE email = ? AND environment = ?');
        $stmt->execute([$email, current_environment()]);
        return $stmt->fetch() ?: [];
    }

    public function test_signing_up_sends_a_confirmation_with_its_links(): void
    {
        $this->assertSame('sent', slowsunday_subscribe($this->pdo, 'fan@example.test', 'home'));

        $row = $this->subscriber('fan@example.test');
        $this->assertSame('pending', $row['status']);
        $this->assertSame('home', $row['source']);
        $this->assertNull($row['confirmed_at']);
        $this->assertCount(1, $this->mails);
        $mail = $this->mails[0];
        $this->assertSame('fan@example.test', $mail['to']);
        $this->assertSame('Confirm your email for Slow Sunday Games news', $mail['subject']);
        foreach ([$mail['text'], $mail['html']] as $body) {
            $this->assertStringContainsString('/api/slowsunday/confirm.php?t=' . $row['confirm_token'], $body);
            $this->assertStringContainsString('/api/slowsunday/unsubscribe.php?t=' . $row['unsubscribe_token'], $body);
        }
        $this->assertContains('List-Unsubscribe: <' . slowsunday_news_unsubscribe_url($row) . '>', $mail['opts']['headers']);
        $this->assertContains('List-Unsubscribe-Post: List-Unsubscribe=One-Click', $mail['opts']['headers']);
        $this->assertSame([], slowsunday_news_subscribers($this->pdo));
    }

    public function test_an_unconfirmed_address_is_asked_again_and_a_confirmed_one_gets_nothing(): void
    {
        slowsunday_subscribe($this->pdo, 'fan@example.test', 'home');
        $this->assertSame('sent', slowsunday_subscribe($this->pdo, 'fan@example.test', 'pixel-twin'));
        $this->assertCount(2, $this->mails);
        $this->assertSame(1, $this->countRows('SELECT COUNT(*) FROM slowsunday_subscribers WHERE email = ?', ['fan@example.test']));
        $this->assertSame('home', $this->subscriber('fan@example.test')['source']);

        $this->assertTrue(slowsunday_confirm_subscriber($this->pdo, $this->subscriber('fan@example.test')['confirm_token']));
        $this->assertSame('skipped', slowsunday_subscribe($this->pdo, 'fan@example.test', 'home'));
        $this->assertCount(2, $this->mails);
    }

    public function test_confirming_puts_the_address_on_the_list_and_twice_is_calm(): void
    {
        slowsunday_subscribe($this->pdo, 'fan@example.test', '');
        $token = $this->subscriber('fan@example.test')['confirm_token'];

        $this->assertTrue(slowsunday_confirm_subscriber($this->pdo, $token));
        $this->assertTrue(slowsunday_confirm_subscriber($this->pdo, $token));
        $row = $this->subscriber('fan@example.test');
        $this->assertSame('confirmed', $row['status']);
        $this->assertNotNull($row['confirmed_at']);
        $list = slowsunday_news_subscribers($this->pdo);
        $this->assertSame(['fan@example.test'], array_column($list, 'email'));
        $this->assertSame([''], array_column($list, 'source'));
        $this->assertFalse(slowsunday_confirm_subscriber($this->pdo, str_repeat('a', 64)));
        $this->assertFalse(slowsunday_confirm_subscriber($this->pdo, 'not a token'));
    }

    public function test_a_suppressed_address_gets_nothing(): void
    {
        $this->pdo->prepare("INSERT INTO email_suppressions (email, context, reason) VALUES (?, 'slowsunday_outreach', 'bounced: test')")->execute(['gone@example.test']);

        $this->assertSame('skipped', slowsunday_subscribe($this->pdo, 'gone@example.test', 'home'));
        $this->assertCount(0, $this->mails);
        $this->assertSame([], $this->subscriber('gone@example.test'));
    }

    public function test_unsubscribing_suppresses_the_address_for_good(): void
    {
        slowsunday_subscribe($this->pdo, 'fan@example.test', 'home');
        $row = $this->subscriber('fan@example.test');
        slowsunday_confirm_subscriber($this->pdo, $row['confirm_token']);

        $this->assertTrue(slowsunday_news_unsubscribe($this->pdo, $row['unsubscribe_token']));
        $this->assertTrue(slowsunday_news_unsubscribe($this->pdo, $row['unsubscribe_token']));
        $this->assertSame('unsubscribed', $this->subscriber('fan@example.test')['status']);
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM email_suppressions WHERE email = ? AND context = 'slowsunday_news'", ['fan@example.test']));
        $this->assertSame([], slowsunday_news_subscribers($this->pdo));

        $this->mails = [];
        $this->assertSame('skipped', slowsunday_subscribe($this->pdo, 'fan@example.test', 'home'));
        $this->assertFalse(slowsunday_confirm_subscriber($this->pdo, $row['confirm_token']));
        $this->assertCount(0, $this->mails);
        $this->assertFalse(slowsunday_news_unsubscribe($this->pdo, str_repeat('b', 64)));
    }

    public function test_an_unsubscribe_before_confirming_stops_the_confirm_link(): void
    {
        slowsunday_subscribe($this->pdo, 'fan@example.test', 'home');
        $row = $this->subscriber('fan@example.test');

        $this->assertTrue(slowsunday_news_unsubscribe($this->pdo, $row['unsubscribe_token']));
        $this->assertFalse(slowsunday_confirm_subscriber($this->pdo, $row['confirm_token']));
        $this->assertSame('unsubscribed', $this->subscriber('fan@example.test')['status']);
    }

    public function test_creator_and_subscriber_tokens_unsubscribe_their_own_lists(): void
    {
        $creator = slowsunday_add_creator($this->pdo, ['name' => 'Maker', 'email' => 'maker@example.test', 'game' => 'fishus']);
        $creatorToken = slowsunday_creator($this->pdo, $creator['id'])['unsubscribe_token'];
        slowsunday_subscribe($this->pdo, 'fan@example.test', 'home');
        $fanToken = $this->subscriber('fan@example.test')['unsubscribe_token'];

        $this->assertFalse(slowsunday_news_unsubscribe($this->pdo, $creatorToken));
        $this->assertNull(slowsunday_creator_by_token($this->pdo, $fanToken));
        $this->assertNotNull(slowsunday_subscriber_by_token($this->pdo, $fanToken, 'unsubscribe'));
        $this->assertNull(slowsunday_subscriber_by_token($this->pdo, $fanToken, 'confirm'));
    }

    public function test_a_failed_confirmation_email_is_reported_and_can_be_asked_again(): void
    {
        $this->mailWorks = false;
        $this->assertSame('unsent', slowsunday_subscribe($this->pdo, 'fan@example.test', 'home'));
        $this->mailWorks = true;
        $this->assertSame('sent', slowsunday_subscribe($this->pdo, 'fan@example.test', 'home'));
        $this->assertCount(1, $this->mails);
    }

    public function test_only_a_tag_is_kept_as_the_source(): void
    {
        $this->assertSame('tiktok-bio_2', slowsunday_news_source('tiktok-bio_2'));
        $this->assertSame('', slowsunday_news_source('<b>hi</b>'));
        $this->assertSame('', slowsunday_news_source(str_repeat('x', 31)));
        $this->assertSame('', slowsunday_news_source(null));
        $this->assertSame('', slowsunday_news_source(42));
    }
}
