<?php
require_once __DIR__ . '/store.php';

const SLOWSUNDAY_CODE_MINUTES = 15;
const SLOWSUNDAY_CODE_TRIES = 5;

function slowsunday_generate_code(): string
{
    return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

function slowsunday_code_hash(string $email, string $code): string
{
    return hash('sha256', $email . '|' . $code);
}

// Only codes of the same scope are retired, so a store code and a photo pet code for one email can both be live.
function slowsunday_retire_codes(PDO $pdo, string $email, string $scope): void
{
    $pdo->prepare('UPDATE slowsunday_restore_codes SET used_at = NOW() WHERE email = ? AND environment = ? AND scope = ? AND used_at IS NULL')
        ->execute([$email, current_environment(), $scope]);
}

function slowsunday_new_code(PDO $pdo, string $email, string $scope): string
{
    $env = current_environment();
    slowsunday_retire_codes($pdo, $email, $scope);

    $code = slowsunday_generate_code();
    $pdo->prepare(
        'INSERT INTO slowsunday_restore_codes (environment, email, scope, code_hash, expires_at)
         VALUES (?, ?, ?, ?, NOW() + INTERVAL ' . SLOWSUNDAY_CODE_MINUTES . ' MINUTE)'
    )->execute([$env, $email, $scope, slowsunday_code_hash($email, $code)]);
    return $code;
}

/**
 * Emails a fresh store code when this address bought anything, replacing any earlier store code.
 *
 * @return string|null the code sent, or null when the address owns nothing
 */
function slowsunday_issue_restore_code(PDO $pdo, string $email): ?string
{
    if (slowsunday_purchases_for_email($pdo, $email) === []) {
        return null;
    }

    $code = slowsunday_new_code($pdo, $email, 'games');
    slowsunday_send_restore_code($email, $code);
    return $code;
}

/**
 * The id of the address's live code when this is it. Every guess spends one of the code's tries.
 */
function slowsunday_check_restore_code(PDO $pdo, string $email, string $code, string $scope = 'games'): ?int
{
    $stmt = $pdo->prepare(
        'SELECT id, code_hash FROM slowsunday_restore_codes
         WHERE email = ? AND environment = ? AND scope = ? AND used_at IS NULL AND expires_at > NOW() AND tries < ?
         ORDER BY id DESC LIMIT 1'
    );
    $stmt->execute([$email, current_environment(), $scope, SLOWSUNDAY_CODE_TRIES]);
    $row = $stmt->fetch();
    if ($row === false) {
        return null;
    }

    // The try is taken before the code is compared, so many guesses sent at once still get only the five tries.
    $try = $pdo->prepare('UPDATE slowsunday_restore_codes SET tries = tries + 1 WHERE id = ? AND tries < ?');
    $try->execute([$row['id'], SLOWSUNDAY_CODE_TRIES]);
    if ($try->rowCount() !== 1) {
        return null;
    }

    if (preg_match('/^\d{6}\z/', $code) !== 1 || !hash_equals($row['code_hash'], slowsunday_code_hash($email, $code))) {
        return null;
    }
    return (int) $row['id'];
}

// Two requests with the same code at once must not both get through, so only the one that marks it used goes on.
function slowsunday_use_code(PDO $pdo, int $codeId): bool
{
    $use = $pdo->prepare('UPDATE slowsunday_restore_codes SET used_at = NOW() WHERE id = ? AND environment = ? AND used_at IS NULL');
    $use->execute([$codeId, current_environment()]);
    return $use->rowCount() === 1;
}

/**
 * @return string 'owned', 'wrong_code' or 'not_owned'
 */
function slowsunday_restore(PDO $pdo, string $email, string $code, array $game, string $install): string
{
    $codeId = slowsunday_check_restore_code($pdo, $email, $code);
    if ($codeId === null) {
        return 'wrong_code';
    }

    // The code stays usable after a game the email does not own, so the player can still restore the game it does own.
    $owned = array_filter(slowsunday_purchases_for_email($pdo, $email), fn(array $p) => $p['game'] === $game['id']);
    if ($owned === []) {
        return 'not_owned';
    }

    if (!slowsunday_use_code($pdo, $codeId)) {
        return 'wrong_code';
    }

    $hash = slowsunday_install_hash($install);
    foreach ($owned as $purchase) {
        slowsunday_link_install($pdo, (int) $purchase['id'], $hash);
    }
    return 'owned';
}
