<?php
require_once __DIR__ . '/store.php';

const SLOWSUNDAY_NEWS_CONTEXT = 'slowsunday_news';

/**
 * The signup form's source tag, or '' when it is missing or not a tag.
 */
function slowsunday_news_source(mixed $from): string
{
    return is_string($from) && preg_match('/^[A-Za-z0-9_-]{1,30}\z/', $from) === 1 ? $from : '';
}

/**
 * Whether the address must never be emailed, under any context: an unsubscribe, a bounce or a complaint.
 */
function slowsunday_news_suppressed(PDO $pdo, string $email): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM email_suppressions WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    return $stmt->fetchColumn() !== false;
}

/**
 * Signs an address up for news of new games, which takes effect only once its owner confirms from the email this sends.
 *
 * @return string 'sent', 'unsent' when the email failed, or 'skipped' for an address that is confirmed already or suppressed
 */
function slowsunday_subscribe(PDO $pdo, string $email, string $source): string
{
    $env = current_environment();
    if (slowsunday_news_suppressed($pdo, $email)) {
        return 'skipped';
    }
    $pdo->prepare(
        'INSERT INTO slowsunday_subscribers (environment, email, source, confirm_token, unsubscribe_token) VALUES (?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE id = id'
    )->execute([$env, $email, $source, bin2hex(random_bytes(32)), bin2hex(random_bytes(32))]);

    $stmt = $pdo->prepare('SELECT * FROM slowsunday_subscribers WHERE environment = ? AND email = ?');
    $stmt->execute([$env, $email]);
    $subscriber = $stmt->fetch();
    if ($subscriber === false || $subscriber['status'] !== 'pending') {
        return 'skipped';
    }
    return slowsunday_send_news_confirmation($subscriber) ? 'sent' : 'unsent';
}

function slowsunday_news_confirm_url(array $subscriber): string
{
    return slowsunday_site_url() . '/api/slowsunday/confirm.php?t=' . $subscriber['confirm_token'];
}

function slowsunday_news_unsubscribe_url(array $subscriber): string
{
    return slowsunday_site_url() . '/api/slowsunday/unsubscribe.php?t=' . $subscriber['unsubscribe_token'];
}

/**
 * Asks for express consent, saying who is asking, what for and how to stop, as Canada's anti-spam law requires.
 */
function slowsunday_send_news_confirmation(array $subscriber): bool
{
    $confirm = slowsunday_news_confirm_url($subscriber);
    $unsubscribe = slowsunday_news_unsubscribe_url($subscriber);
    $ask = 'Please confirm that you would like an email from Slow Sunday Games when a new game comes out.';
    $after = 'We will only write about new games, and every email has a link to unsubscribe. If you did not sign up, ignore this email and you will not hear from us.';

    $html = slowsunday_mail_html(
        '<p>' . slowsunday_h($ask) . '</p>'
        . '<p style="margin:22px 0;"><a href="' . slowsunday_h($confirm) . '" style="background:#8a5a2b;color:#fffdf8;padding:12px 20px;border-radius:6px;text-decoration:none;font-weight:bold;">Confirm my email</a></p>'
        . '<p>' . slowsunday_h($after) . '</p>'
        . '<p style="font-size:13px;color:#7a6a58;">Questions? Reply to this email or write to ' . slowsunday_h(SLOWSUNDAY_REPLY_TO) . '. '
        . '<a href="' . slowsunday_h($unsubscribe) . '" style="color:#7a6a58;">Unsubscribe</a></p>'
    );
    $text = "$ask\n\nConfirm my email: $confirm\n\n$after\n\nQuestions? Reply to this email or write to " . SLOWSUNDAY_REPLY_TO . ".\n"
        . "Unsubscribe: $unsubscribe\n\nSlow Sunday Games\n" . slowsunday_site_url() . "\n";

    return slowsunday_send_mail((string) $subscriber['email'], 'Confirm your email for Slow Sunday Games news', $html, $text, [
        'kind' => 'news confirmation',
        'headers' => ['List-Unsubscribe: <' . $unsubscribe . '>', 'List-Unsubscribe-Post: List-Unsubscribe=One-Click'],
    ]);
}

/**
 * The subscriber a confirm or unsubscribe token belongs to, or null for an unknown or malformed token.
 */
function slowsunday_subscriber_by_token(PDO $pdo, string $token, string $kind): ?array
{
    if (!preg_match('/^[0-9a-f]{64}\z/', $token)) {
        return null;
    }
    $column = $kind === 'confirm' ? 'confirm_token' : 'unsubscribe_token';
    $stmt = $pdo->prepare("SELECT * FROM slowsunday_subscribers WHERE $column = ? AND environment = ?");
    $stmt->execute([$token, current_environment()]);
    return $stmt->fetch() ?: null;
}

/**
 * Confirms the signup the token belongs to, returning false for an unknown token or an address that has since unsubscribed.
 */
function slowsunday_confirm_subscriber(PDO $pdo, string $token): bool
{
    $subscriber = slowsunday_subscriber_by_token($pdo, $token, 'confirm');
    if ($subscriber === null || $subscriber['status'] === 'unsubscribed' || slowsunday_news_suppressed($pdo, $subscriber['email'])) {
        return false;
    }
    $pdo->prepare("UPDATE slowsunday_subscribers SET status = 'confirmed', confirmed_at = NOW() WHERE id = ? AND environment = ? AND status = 'pending'")
        ->execute([$subscriber['id'], current_environment()]);
    return true;
}

/**
 * Takes the address the token belongs to off the list for good, returning false for an unknown token.
 */
function slowsunday_news_unsubscribe(PDO $pdo, string $token): bool
{
    $subscriber = slowsunday_subscriber_by_token($pdo, $token, 'unsubscribe');
    if ($subscriber === null) {
        return false;
    }
    $pdo->prepare(
        'INSERT INTO email_suppressions (email, context, reason, source_id) VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE reason = VALUES(reason)'
    )->execute([$subscriber['email'], SLOWSUNDAY_NEWS_CONTEXT, 'unsubscribed', (int) $subscriber['id']]);
    $pdo->prepare("UPDATE slowsunday_subscribers SET status = 'unsubscribed', unsubscribed_at = COALESCE(unsubscribed_at, NOW()) WHERE id = ? AND environment = ?")
        ->execute([$subscriber['id'], current_environment()]);
    return true;
}

/**
 * Every confirmed subscriber, newest first.
 *
 * @return array<int, array{email:string, source:string, confirmed_at:string}>
 */
function slowsunday_news_subscribers(PDO $pdo): array
{
    $stmt = $pdo->prepare("SELECT email, source, confirmed_at FROM slowsunday_subscribers WHERE environment = ? AND status = 'confirmed' ORDER BY confirmed_at DESC, id DESC");
    $stmt->execute([current_environment()]);
    return $stmt->fetchAll();
}
