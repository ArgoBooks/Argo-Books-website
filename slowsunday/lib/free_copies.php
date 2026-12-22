<?php
require_once __DIR__ . '/store.php';

/**
 * Gives an email a free copy of a game, which it unlocks through Restore purchase like a bought one.
 *
 * @param string $source 'hand', 'creator', 'free weekend' or 'itch bundle'; older copies also carry 'giveaway'
 * @return string 'given', 'owned' when the email already has the game, or 'bad_email'
 */
function slowsunday_give_free_copy(PDO $pdo, string $email, string $gameId, string $note, string $source): string
{
    $email = slowsunday_normalize_email($email);
    if ($email === null) {
        return 'bad_email';
    }
    foreach (slowsunday_purchases_for_email($pdo, $email) as $purchase) {
        if ($purchase['game'] === $gameId) {
            return 'owned';
        }
    }

    slowsunday_insert_free_purchase($pdo, $email, $gameId, trim($source . ': ' . $note));
    return 'given';
}

/**
 * Adds a free copy of a game for an email, or for no email at all, and returns its purchase id.
 */
function slowsunday_insert_free_purchase(PDO $pdo, string $email, string $gameId, string $note): int
{
    // receipt_sent_at is set so the receipt sender treats the copy as already receipted.
    $pdo->prepare(
        "INSERT INTO slowsunday_purchases (environment, game, email, session_id, amount_minor, currency, status, kind, note, receipt_sent_at)
         VALUES (?, ?, ?, ?, 0, 'CAD', 'paid', 'free', ?, NOW())"
    )->execute([current_environment(), $gameId, $email, 'free-' . bin2hex(random_bytes(12)), mb_substr($note, 0, 255)]);
    return (int) $pdo->lastInsertId();
}
