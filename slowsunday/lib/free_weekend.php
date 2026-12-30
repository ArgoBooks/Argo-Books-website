<?php
require_once __DIR__ . '/free_copies.php';
require_once __DIR__ . '/news.php';

/**
 * The free weekend in Toronto time, with the end as the first moment after it so the last minute of Sunday still counts.
 */
const SLOWSUNDAY_FREE_WEEKEND = [
    'game' => 'legionus',
    'starts' => '2026-12-25 00:00',
    'ends' => '2026-12-28 00:00',
    'zone' => 'America/Toronto',
];

const SLOWSUNDAY_FREE_WEEKEND_SOURCE = 'free weekend';

/**
 * @return string 'before', 'open' or 'over'
 */
function slowsunday_free_weekend_state(?DateTimeImmutable $now = null): string
{
    $zone = new DateTimeZone(SLOWSUNDAY_FREE_WEEKEND['zone']);
    $now ??= new DateTimeImmutable('now', $zone);
    if ($now < new DateTimeImmutable(SLOWSUNDAY_FREE_WEEKEND['starts'], $zone)) {
        return 'before';
    }
    return $now < new DateTimeImmutable(SLOWSUNDAY_FREE_WEEKEND['ends'], $zone) ? 'open' : 'over';
}

/**
 * The note every copy from this weekend carries, which the stats page counts by.
 */
function slowsunday_free_weekend_note(): string
{
    return SLOWSUNDAY_FREE_WEEKEND_SOURCE . ': ' . substr(SLOWSUNDAY_FREE_WEEKEND['starts'], 0, 10);
}

/**
 * Gives the weekend's game to an email while the window is open, and signs it up for news when asked.
 *
 * @return array{result:string, emailed:bool} result is 'given', 'owned', 'before', 'over' or 'bad_email'
 */
function slowsunday_claim_free_weekend(PDO $pdo, mixed $email, bool $newsletter, ?DateTimeImmutable $now = null): array
{
    $email = slowsunday_normalize_email($email);
    if ($email === null) {
        return ['result' => 'bad_email', 'emailed' => false];
    }
    $state = slowsunday_free_weekend_state($now);
    if ($state !== 'open') {
        return ['result' => $state, 'emailed' => false];
    }

    $game = slowsunday_game(SLOWSUNDAY_FREE_WEEKEND['game']);
    $result = slowsunday_give_free_copy($pdo, $email, $game['id'], substr(SLOWSUNDAY_FREE_WEEKEND['starts'], 0, 10), SLOWSUNDAY_FREE_WEEKEND_SOURCE);
    $emailed = $result === 'given' && slowsunday_send_free_weekend_email($email, $game);
    if ($newsletter) {
        slowsunday_subscribe($pdo, $email, 'free-weekend');
    }
    return ['result' => $result, 'emailed' => $emailed];
}

function slowsunday_free_weekend_steps(array $game): string
{
    return 'To unlock it, download ' . $game['name'] . ', open its settings, choose Restore purchase and enter this email address. '
        . 'We will send you a code and the full game opens up. It works the same way on any computer.';
}

function slowsunday_send_free_weekend_email(string $email, array $game): bool
{
    $intro = $game['name'] . ' is yours to keep.';
    $steps = slowsunday_free_weekend_steps($game);

    $html = slowsunday_mail_html(
        '<p>' . slowsunday_h($intro) . '</p>'
        . '<p>' . slowsunday_h($steps) . '</p>'
        . slowsunday_downloads_html($game)
        . '<p>If anything is not right, just reply to this email.</p>'
    );
    $text = "$intro\n\n$steps\n\n" . slowsunday_downloads_text($game)
        . "\nIf anything is not right, just reply to this email.\n\nSlow Sunday Games\n" . slowsunday_site_url() . "\n";

    return slowsunday_send_mail($email, $game['name'] . ' is yours to keep', $html, $text, ['kind' => 'free weekend']);
}
