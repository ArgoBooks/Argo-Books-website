<?php
// Ends a community login once its account's password changes, so changing a password signs every other browser out.

if (!function_exists('community_password_fingerprint')) {
    /** A digest of the stored password hash, so the session file never holds the hash itself. */
    function community_password_fingerprint(string $passwordHash): string
    {
        return hash('sha256', $passwordHash);
    }

    /** Records the account's current password in the session, at every login and after a password change. */
    function community_session_bind_password(PDO $pdo, int $userId, array &$session): void
    {
        $stmt = $pdo->prepare('SELECT password_hash FROM community_users WHERE id = ?');
        $stmt->execute([$userId]);
        $hash = $stmt->fetchColumn();
        $session['password_fp'] = $hash === false ? '' : community_password_fingerprint((string) $hash);
    }

    /** Logs the session out of its community account if the password changed after it logged in, or the account is gone. */
    function community_session_enforce_password(PDO $pdo, array &$session): void
    {
        if (empty($session['user_id'])) {
            return;
        }

        $stmt = $pdo->prepare('SELECT password_hash FROM community_users WHERE id = ?');
        $stmt->execute([(int) $session['user_id']]);
        $hash = $stmt->fetchColumn();

        // A login from before fingerprints were recorded has nothing to compare against, so it is asked to log in once more.
        $bound = (string) ($session['password_fp'] ?? '');
        if ($hash !== false && $bound !== '' && hash_equals(community_password_fingerprint((string) $hash), $bound)) {
            return;
        }

        foreach (['user_id', 'username', 'email', 'role', 'email_verified', 'avatar', 'password_fp'] as $key) {
            unset($session[$key]);
        }
    }
}
