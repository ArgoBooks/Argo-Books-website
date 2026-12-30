<?php
declare(strict_types=1);

namespace Tests\Integration\Community;

use Tests\Helpers\DatabaseTestCase;

require_once PROJECT_ROOT . '/community/community_functions.php';
require_once PROJECT_ROOT . '/community/mentions/mentions.php';

/** A long list of @names must not turn one member into a mass mailer. The members here have not opted in, so nothing is sent. */
final class MentionEmailLimitTest extends DatabaseTestCase
{
    private function members(int $count): array
    {
        $names = [];
        for ($i = 0; $i < $count; $i++) {
            $name = 'mention_' . bin2hex(random_bytes(4));
            $this->seedCommunityUser($name, $name . '@example.test');
            $names[] = $name;
        }
        return $names;
    }

    public function test_one_post_emails_at_most_its_limit(): void
    {
        $author = $this->seedCommunityUser();
        $emailed = send_mention_emails($this->members(15), $author, 901, 0, 'author', 'A post', 'Hello');

        $this->assertCount(rate_limit_max('community_mention_email_post'), $emailed);
    }

    public function test_one_member_emails_at_most_the_hourly_limit_across_posts(): void
    {
        $author = $this->seedCommunityUser();
        $total = 0;
        for ($post = 1; $post <= 5; $post++) {
            $total += count(send_mention_emails($this->members(10), $author, 9000 + $post, 0, 'author', 'A post', 'Hello'));
        }

        $this->assertSame(rate_limit_max('community_mention_email'), $total);
    }

    public function test_the_author_and_unknown_names_are_not_counted(): void
    {
        $author = $this->seedCommunityUser('mention_author_' . bin2hex(random_bytes(3)));
        $authorName = $this->pdo->query("SELECT username FROM community_users WHERE id = $author")->fetchColumn();
        $members = $this->members(2);

        $emailed = send_mention_emails(array_merge([$authorName, 'nobody_by_this_name'], $members, $members), $author, 902, 0, 'author', 'A post', 'Hello');

        $this->assertCount(2, $emailed);
    }
}
