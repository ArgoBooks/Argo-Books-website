<?php
require_once __DIR__ . '/store.php';

/**
 * Gives an email a free copy of a game, which it unlocks through Restore purchase like a bought one.
 *
 * @param string $source 'hand' or 'creator'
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

    // receipt_sent_at is set so the receipt sender treats the copy as already receipted.
    $pdo->prepare(
        "INSERT INTO slowsunday_purchases (environment, game, email, session_id, amount_minor, currency, status, kind, note, receipt_sent_at)
         VALUES (?, ?, ?, ?, 0, 'CAD', 'paid', 'free', ?, NOW())"
    )->execute([current_environment(), $gameId, $email, 'free-' . bin2hex(random_bytes(12)), mb_substr(trim($source . ': ' . $note), 0, 255)]);
    return 'given';
}

function slowsunday_revoke_free_copy(PDO $pdo, int $purchaseId): bool
{
    $stmt = $pdo->prepare(
        "UPDATE slowsunday_purchases SET status = 'refunded', refunded_at = NOW() WHERE id = ? AND environment = ? AND kind = 'free'"
    );
    $stmt->execute([$purchaseId, current_environment()]);
    return $stmt->rowCount() === 1;
}

/**
 * Every free copy, newest first.
 */
function slowsunday_free_copies(PDO $pdo): array
{
    $stmt = $pdo->prepare(
        "SELECT id, email, game, note, status, created_at FROM slowsunday_purchases WHERE environment = ? AND kind = 'free' ORDER BY id DESC"
    );
    $stmt->execute([current_environment()]);
    return $stmt->fetchAll();
}

/**
 * Emails one message telling the address which games it now has and how to unlock them.
 *
 * @param array<int, string> $gameIds
 */
function slowsunday_send_free_copies(string $email, array $gameIds): bool
{
    $games = array_values(array_filter(array_map('slowsunday_game', $gameIds)));
    if ($games === []) {
        return false;
    }

    $unlock = 'Install it, open the game\'s settings, choose Restore purchase and type this email address. We will send you a code and the full game opens up.';
    $html = '';
    $text = '';
    foreach ($games as $game) {
        $html .= '<h3 style="margin:22px 0 4px;"><a href="' . slowsunday_h($game['page_url']) . '" style="color:#8a5a2b;">' . slowsunday_h($game['name']) . '</a></h3>'
            . '<p><a href="' . slowsunday_h($game['windows_url']) . '" style="color:#8a5a2b;">Download for Windows</a>'
            . ' &nbsp;&middot;&nbsp; <a href="' . slowsunday_h($game['mac_url']) . '" style="color:#8a5a2b;">Download for Mac</a>'
            . ' &nbsp;&middot;&nbsp; <a href="' . slowsunday_h($game['linux_url']) . '" style="color:#8a5a2b;">Download for Linux</a></p>';
        $text .= "\n{$game['name']}: {$game['page_url']}\nDownload for Windows: {$game['windows_url']}\nDownload for Mac: {$game['mac_url']}\nDownload for Linux: {$game['linux_url']}\n";
    }

    $subject = count($games) === 1 ? 'Your free copy of ' . $games[0]['name'] : 'Your free copies of Slow Sunday games';
    $intro = count($games) === 1 ? 'Here is your free copy of ' . $games[0]['name'] . '.' : 'Here are your free copies of our games.';
    $html = slowsunday_mail_html('<p>' . slowsunday_h($intro) . '</p>' . $html . '<p>' . slowsunday_h($unlock) . '</p>');
    $text = "$intro\n$text\n$unlock\n\nSlow Sunday Games\n" . slowsunday_site_url() . "\n";

    return slowsunday_send_mail($email, $subject, $html, $text);
}
