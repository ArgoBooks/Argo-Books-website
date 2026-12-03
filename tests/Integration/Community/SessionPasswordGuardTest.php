<?php
declare(strict_types=1);

namespace Tests\Integration\Community;

use Tests\Helpers\DatabaseTestCase;

require_once PROJECT_ROOT . '/community/users/session_guard.php';

final class SessionPasswordGuardTest extends DatabaseTestCase
{
    private function loggedInSession(int $userId): array
    {
        $session = ['user_id' => $userId, 'username' => 'someone', 'role' => 'user', 'csrf_token' => 'kept'];
        community_session_bind_password($this->pdo, $userId, $session);
        return $session;
    }

    private function changePassword(int $userId): void
    {
        $this->pdo->prepare('UPDATE community_users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash('N3w-Passw0rd!', PASSWORD_DEFAULT), $userId]);
    }

    public function test_login_survives_while_the_password_is_unchanged(): void
    {
        $session = $this->loggedInSession($this->seedCommunityUser());

        community_session_enforce_password($this->pdo, $session);

        $this->assertArrayHasKey('user_id', $session);
    }

    public function test_password_change_logs_out_another_browser(): void
    {
        $userId = $this->seedCommunityUser();
        $otherBrowser = $this->loggedInSession($userId);

        $this->changePassword($userId);
        community_session_enforce_password($this->pdo, $otherBrowser);

        $this->assertArrayNotHasKey('user_id', $otherBrowser);
        $this->assertArrayNotHasKey('username', $otherBrowser);
        $this->assertSame('kept', $otherBrowser['csrf_token']);
    }

    public function test_browser_that_changed_the_password_stays_logged_in(): void
    {
        $userId = $this->seedCommunityUser();
        $thisBrowser = $this->loggedInSession($userId);

        $this->changePassword($userId);
        community_session_bind_password($this->pdo, $userId, $thisBrowser);
        community_session_enforce_password($this->pdo, $thisBrowser);

        $this->assertSame($userId, $thisBrowser['user_id']);
    }

    public function test_login_from_before_fingerprints_is_logged_out(): void
    {
        $session = ['user_id' => $this->seedCommunityUser()];

        community_session_enforce_password($this->pdo, $session);

        $this->assertArrayNotHasKey('user_id', $session);
    }

    public function test_login_to_a_removed_account_is_logged_out(): void
    {
        $userId = $this->seedCommunityUser();
        $session = $this->loggedInSession($userId);

        $this->pdo->prepare('DELETE FROM community_users WHERE id = ?')->execute([$userId]);
        community_session_enforce_password($this->pdo, $session);

        $this->assertArrayNotHasKey('user_id', $session);
    }

    public function test_session_never_holds_the_password_hash(): void
    {
        $userId = $this->seedCommunityUser();
        $session = $this->loggedInSession($userId);

        $this->assertNotContains('fake_hash_for_testing', $session);
    }
}
