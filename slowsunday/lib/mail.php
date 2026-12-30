<?php
require_once __DIR__ . '/../../smtp_mailer.php';
require_once __DIR__ . '/games.php';

const SLOWSUNDAY_REPLY_TO = 'hello@slowsundaygames.com';

/**
 * Install (or with null remove) a stand-in for sending, called as fn(string $to, string $subject, string $html, string $text, array $opts) and returning whether it sent.
 */
function slowsunday_mail_fake(?callable $fn = null): void
{
    $GLOBALS['slowsunday_mail_fake'] = $fn;
}

/**
 * @return array{email:string, name:string}
 */
function slowsunday_mail_from(): array
{
    $from = trim((string) ($_ENV['SLOWSUNDAY_MAIL_FROM'] ?? ''));
    if ($from === '') {
        $from = 'Slow Sunday Games <hello@slowsundaygames.com>';
    }
    if (preg_match('/^(.*)<([^>]+)>\s*$/', $from, $m)) {
        return ['email' => trim($m[2]), 'name' => trim(trim($m[1]), '"')];
    }
    return ['email' => $from, 'name' => 'Slow Sunday Games'];
}

/**
 * @param array{kind?:string, fromEmail?:string, fromName?:string, headers?:array} $opts the kind of email a failure is logged as, overrides of the sender and extra raw header lines
 */
function slowsunday_send_mail(string $to, string $subject, string $html, string $text, array $opts = []): bool
{
    $fake = $GLOBALS['slowsunday_mail_fake'] ?? null;
    if ($fake !== null) {
        return (bool) $fake($to, $subject, $html, $text, $opts);
    }

    $kind = (string) ($opts['kind'] ?? 'Slow Sunday');
    unset($opts['kind']);
    $from = slowsunday_mail_from();
    $result = argo_send_html_email($to, $subject, $html, array_merge([
        'fromEmail' => $from['email'],
        'fromName' => $from['name'],
        'replyTo' => SLOWSUNDAY_REPLY_TO,
        'textBody' => $text,
    ], $opts));
    if (!$result['success']) {
        error_log(slowsunday_mail_failure_note($kind, $to, (string) ($result['error'] ?? 'unknown')));
    }
    return $result['success'];
}

/**
 * The log line for an email that failed, naming its kind and the recipient's domain but never the subject, which can carry a sign-in, restore or gift code.
 */
function slowsunday_mail_failure_note(string $kind, string $to, string $error): string
{
    $at = strrpos($to, '@');
    return 'slowsunday: ' . $kind . ' email to ' . ($at === false ? 'an address with no domain' : '@' . substr($to, $at + 1)) . ' failed: ' . $error;
}

function slowsunday_h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function slowsunday_mail_html(string $inner, string $signer = ''): string
{
    // No background or text colour of its own, so a mail app's dark mode shows the email with full contrast.
    return '<!DOCTYPE html><html><body style="margin:0;padding:24px;font-family:Georgia,serif;">'
        . '<div style="max-width:520px;margin:0 auto;padding:4px;line-height:1.55;font-size:16px;">'
        . $inner
        . '<p style="margin-top:28px;">' . ($signer !== '' ? slowsunday_h($signer) . '<br>' : '') . 'Slow Sunday Games<br><a href="' . slowsunday_h(slowsunday_site_url()) . '" style="color:#8a5a2b;">'
        . slowsunday_h(preg_replace('#^https?://#', '', slowsunday_site_url())) . '</a></p>'
        . '</div></body></html>';
}

/**
 * The receipt details of one purchase as label and value pairs.
 */
function slowsunday_receipt_lines(array $purchase, array $game): array
{
    if (($purchase['kind'] ?? 'sale') === 'free') {
        return ['Game' => $game['name'], 'Paid' => 'Free copy', 'Date' => date('F j, Y', strtotime((string) $purchase['created_at']))];
    }
    $paid = slowsunday_format_amount((int) $purchase['amount_minor'], (string) $purchase['currency']);
    if (($purchase['note'] ?? null) === slowsunday_bundle_note()) {
        $paid .= ', its share of ' . SLOWSUNDAY_BUNDLE['name'];
    }
    return [
        'Game' => $game['name'],
        'Paid' => $paid,
        'Date' => date('F j, Y', strtotime((string) $purchase['created_at'])),
        'Payment reference' => (string) ($purchase['payment_intent'] ?: $purchase['session_id']),
    ];
}

function slowsunday_game_block_html(array $purchase, array $game): string
{
    $rows = '';
    foreach (slowsunday_receipt_lines($purchase, $game) as $label => $value) {
        $rows .= '<tr><td style="padding:3px 16px 3px 0;color:#7a6a58;">' . slowsunday_h($label) . '</td><td>' . slowsunday_h($value) . '</td></tr>';
    }
    return '<table style="border-collapse:collapse;margin:12px 0;">' . $rows . '</table>' . slowsunday_downloads_html($game);
}

function slowsunday_game_block_text(array $purchase, array $game): string
{
    $text = '';
    foreach (slowsunday_receipt_lines($purchase, $game) as $label => $value) {
        $text .= "$label: $value\n";
    }
    return $text . slowsunday_downloads_text($game);
}

function slowsunday_downloads_html(array $game): string
{
    return '<p><a href="' . slowsunday_h($game['windows_url']) . '" style="color:#8a5a2b;">Download for Windows</a>'
        . ' &nbsp;&middot;&nbsp; <a href="' . slowsunday_h($game['mac_url']) . '" style="color:#8a5a2b;">Download for Mac</a>'
        . ' &nbsp;&middot;&nbsp; <a href="' . slowsunday_h($game['linux_url']) . '" style="color:#8a5a2b;">Download for Linux</a></p>';
}

function slowsunday_downloads_text(array $game): string
{
    return "Download for Windows: {$game['windows_url']}\nDownload for Mac: {$game['mac_url']}\nDownload for Linux: {$game['linux_url']}\n";
}

/**
 * The note on each purchase a bundle gave, which tells its rows apart from single sales.
 */
function slowsunday_bundle_note(): string
{
    return 'bundle: ' . SLOWSUNDAY_BUNDLE['id'];
}

function slowsunday_send_receipt(array $purchase, array $game): bool
{
    $restore = 'Playing on another computer? Download the game there, open its settings, choose Restore purchase and enter this email address. We will send you a code and the full game opens up.';

    $html = slowsunday_mail_html(
        '<p>Thank you for buying ' . slowsunday_h($game['name']) . '! The full game is now open on the computer you bought it from.</p>'
        . slowsunday_game_block_html($purchase, $game)
        . '<p>' . slowsunday_h($restore) . '</p>'
        . '<p>If anything is not right, just reply to this email.</p>'
    );
    $text = "Thank you for buying {$game['name']}! The full game is now open on the computer you bought it from.\n\n"
        . slowsunday_game_block_text($purchase, $game)
        . "\n$restore\n\nIf anything is not right, just reply to this email.\n\nSlow Sunday Games\n" . slowsunday_site_url() . "\n";

    return slowsunday_send_mail((string) $purchase['email'], 'Your copy of ' . $game['name'], $html, $text, ['kind' => 'receipt']);
}

/**
 * The one receipt for a bundle, listing its games with their downloads.
 *
 * @param array<int, array> $purchases the bundle's purchases, one per game
 */
function slowsunday_send_bundle_receipt(array $purchases): bool
{
    $first = $purchases[0];
    $paid = slowsunday_format_amount(array_sum(array_map(fn (array $p) => (int) $p['amount_minor'], $purchases)), (string) $first['currency']);
    $lines = [
        'Bought' => SLOWSUNDAY_BUNDLE['name'],
        'Paid' => $paid,
        'Date' => date('F j, Y', strtotime((string) $first['created_at'])),
        'Payment reference' => (string) ($first['payment_intent'] ?: $first['session_id']),
    ];
    $intro = 'Thank you for buying ' . SLOWSUNDAY_BUNDLE['name'] . '! It holds all four games: ' . slowsunday_bundle_game_names() . '.';
    $how = 'To play, install each game from the links below, open its settings, choose Restore purchase and enter this email address. '
        . 'We will send you a code and the full game opens up. It works the same way on any computer.';

    $rows = '';
    $text = '';
    foreach ($lines as $label => $value) {
        $rows .= '<tr><td style="padding:3px 16px 3px 0;color:#7a6a58;">' . slowsunday_h($label) . '</td><td>' . slowsunday_h($value) . '</td></tr>';
        $text .= "$label: $value\n";
    }
    $gamesHtml = '';
    $gamesText = '';
    foreach ($purchases as $purchase) {
        $game = slowsunday_game($purchase['game']);
        if ($game === null) {
            continue;
        }
        $gamesHtml .= '<h3 style="margin:22px 0 4px;">' . slowsunday_h($game['name']) . '</h3>' . slowsunday_downloads_html($game);
        $gamesText .= "\n{$game['name']}\n" . slowsunday_downloads_text($game);
    }

    $html = slowsunday_mail_html(
        '<p>' . slowsunday_h($intro) . '</p>'
        . '<table style="border-collapse:collapse;margin:12px 0;">' . $rows . '</table>'
        . '<p>' . slowsunday_h($how) . '</p>'
        . $gamesHtml
        . '<p>If anything is not right, just reply to this email.</p>'
    );
    $text = "$intro\n\n$text\n$how\n$gamesText\nIf anything is not right, just reply to this email.\n\nSlow Sunday Games\n" . slowsunday_site_url() . "\n";

    return slowsunday_send_mail((string) $first['email'], 'Your Maximus Bundle', $html, $text, ['kind' => 'bundle receipt']);
}

function slowsunday_send_restore_code(string $email, string $code): bool
{
    $html = slowsunday_mail_html(
        '<p>Here is your code to restore your purchase:</p>'
        . '<p style="font-size:30px;letter-spacing:6px;font-weight:bold;margin:16px 0;">' . slowsunday_h($code) . '</p>'
        . '<p>Type it into the game within 15 minutes. If you did not ask for it, you can ignore this email.</p>'
    );
    $text = "Here is your code to restore your purchase: $code\n\n"
        . "Type it into the game within 15 minutes. If you did not ask for it, you can ignore this email.\n\nSlow Sunday Games\n" . slowsunday_site_url() . "\n";

    return slowsunday_send_mail($email, 'Your restore code: ' . $code, $html, $text, ['kind' => 'restore code']);
}

function slowsunday_send_creator_code_email(string $email, string $code): bool
{
    $html = slowsunday_mail_html(
        '<p>Here is your code to sign in to your creator dashboard:</p>'
        . '<p style="font-size:30px;letter-spacing:6px;font-weight:bold;margin:16px 0;">' . slowsunday_h($code) . '</p>'
        . '<p>It works for 15 minutes. If you did not ask for it, you can ignore this email.</p>'
    );
    $text = "Here is your code to sign in to your creator dashboard: $code\n\n"
        . "It works for 15 minutes. If you did not ask for it, you can ignore this email.\n\nSlow Sunday Games\n" . slowsunday_site_url() . "\n";

    return slowsunday_send_mail($email, 'Your Slow Sunday Games sign-in code', $html, $text, ['kind' => 'creator sign-in code']);
}

/**
 * @param array<int, array> $purchases paid purchases of the same email
 */
function slowsunday_send_links(string $email, array $purchases): bool
{
    $html = '';
    $text = '';
    foreach ($purchases as $purchase) {
        $game = slowsunday_game($purchase['game']);
        if ($game === null) {
            continue;
        }
        $html .= '<h3 style="margin:22px 0 4px;">' . slowsunday_h($game['name']) . '</h3>' . slowsunday_game_block_html($purchase, $game);
        $text .= "\n{$game['name']}\n" . slowsunday_game_block_text($purchase, $game);
    }
    if ($html === '') {
        return false;
    }

    $restore = 'To open the full game on a new computer, choose Restore purchase in the game\'s settings and enter this email address.';
    $html = slowsunday_mail_html(
        '<p>Here is your receipt for the games you bought with this email, with their downloads.</p>' . $html
        . '<p>' . slowsunday_h($restore) . '</p>'
    );
    $text = "Here is your receipt for the games you bought with this email, with their downloads.\n" . $text
        . "\n$restore\n\nSlow Sunday Games\n" . slowsunday_site_url() . "\n";

    return slowsunday_send_mail($email, 'Your Slow Sunday Games receipt', $html, $text, ['kind' => 'lost receipt']);
}

/**
 * A game's page link, asked for from a phone so it can be opened on a computer, where the game can be downloaded.
 */
function slowsunday_send_download_link(string $email, string $gameId, string $ref = ''): bool
{
    require_once __DIR__ . '/stats.php';
    $game = SLOWSUNDAY_STATS_GAMES[$gameId] ?? null;
    if ($game === null || !slowsunday_downloadable($gameId)) {
        return false;
    }
    $name = $game['name'];
    // The tag shows these visits under "emailed" in the stats, and a download only counts after a visit to the site.
    $url = slowsunday_site_url() . $game['page'] . '?from=emailed';
    // The computer that opens the email has no cookie from the phone, so the link carries the creator's code.
    require_once __DIR__ . '/affiliates.php';
    if (slowsunday_valid_ref($ref) !== null) {
        $url .= '&ref=' . $ref;
    }
    $price = slowsunday_game($gameId) !== null ? 'It is free to try, and one purchase unlocks the whole game.' : 'It is free.';
    $ignore = 'You asked for this link on slowsundaygames.com. If that was not you, you can ignore this email.';

    $html = slowsunday_mail_html(
        '<p>Here is ' . slowsunday_h($name) . '. Open this email on your computer and choose your download there.</p>'
        . '<p style="margin:22px 0;"><a href="' . slowsunday_h($url) . '" style="background:#8a5a2b;color:#fffdf8;padding:12px 20px;border-radius:6px;text-decoration:none;font-weight:bold;">Get ' . slowsunday_h($name) . '</a></p>'
        . '<p>' . slowsunday_h($price) . '</p>'
        . '<p style="color:#7a6a58;font-size:14px;">' . slowsunday_h($ignore) . '</p>'
    );
    $text = "Here is $name. Open this email on your computer and choose your download there.\n\n"
        . "Get $name: $url\n\n$price\n\n$ignore\n\nSlow Sunday Games\n" . slowsunday_site_url() . "\n";

    return slowsunday_send_mail($email, $name . ' for your computer', $html, $text, ['kind' => 'download link']);
}

/**
 * Tells the owner that somebody applied to be an affiliate.
 */
function slowsunday_send_affiliate_application(array $affiliate): bool
{
    $lines = [
        'Name' => (string) $affiliate['name'],
        'Email' => (string) $affiliate['email'],
        'Channel' => (string) $affiliate['channel_url'],
        'Pitch' => (string) ($affiliate['pitch'] ?? ''),
    ];
    $html = '';
    $text = '';
    foreach ($lines as $label => $value) {
        $html .= '<p><strong>' . $label . ':</strong> ' . nl2br(slowsunday_h($value)) . '</p>';
        $text .= "$label: $value\n";
    }
    $where = 'Approve or turn down on the Affiliates page of the admin.';

    return slowsunday_send_mail(
        SLOWSUNDAY_REPLY_TO,
        'New creator application: ' . $affiliate['name'],
        slowsunday_mail_html($html . '<p>' . $where . '</p>'),
        "$text\n$where\n",
        ['kind' => 'creator application']
    );
}

function slowsunday_send_affiliate_approved(array $affiliate): bool
{
    require_once __DIR__ . '/affiliates.php';
    $link = slowsunday_affiliate_link($affiliate);
    $dashboard = slowsunday_site_url() . '/creators/dashboard/';
    $minimum = 'CA$' . intdiv(SLOWSUNDAY_PAYOUT_MINIMUM_CENTS, 100);
    $hello = 'Hi ' . $affiliate['name'] . ',';
    $intro = "You're in. This is your link to Slow Sunday Games:";
    $rest = [
        'You can also add ?ref=' . $affiliate['code'] . ' to the address of any game page, and it counts the same.',
        'You earn ' . slowsunday_affiliate_percent() . '% of the price of each sale on the website that comes through your link. A cookie remembers it for 30 days, so someone who buys later still counts.',
        'Each sale stays pending for ' . SLOWSUNDAY_PAYOUT_WAIT_DAYS . " days in case it is refunded. Once you are owed $minimum or more, I pay you by PayPal, so add your PayPal email on your dashboard.",
    ];
    $see = 'Your dashboard shows your clicks, sales and earnings:';
    $reply = 'Any questions, just reply to this email.';

    $anchor = fn (string $url): string => '<a href="' . slowsunday_h($url) . '" style="color:#8a5a2b;">' . slowsunday_h($url) . '</a>';
    $p = fn (string $s): string => '<p>' . slowsunday_h($s) . '</p>';
    $html = slowsunday_mail_html(
        $p($hello) . $p($intro) . '<p>' . $anchor($link) . '</p>'
        . implode('', array_map($p, $rest))
        . $p($see) . '<p>' . $anchor($dashboard) . '</p>' . $p($reply),
        'Evan'
    );
    $text = "$hello\n\n$intro\n$link\n\n" . implode("\n\n", $rest) . "\n\n$see\n$dashboard\n\n$reply\n\n"
        . "Evan\nSlow Sunday Games\n" . slowsunday_site_url() . "\n";

    return slowsunday_send_mail((string) $affiliate['email'], "You're in: your Slow Sunday Games link", $html, $text, ['kind' => 'creator approval']);
}

/**
 * Tells a creator at their sign-in address that the PayPal email their payouts go to has changed, and to reply if they did not change it.
 */
function slowsunday_send_paypal_changed(array $affiliate, string $newPaypal): bool
{
    $old = (string) ($affiliate['paypal_email'] ?? '');
    $hello = 'Hi ' . $affiliate['name'] . ',';
    $what = $old === ''
        ? "The PayPal email your Slow Sunday Games payouts go to was set to $newPaypal on your creator dashboard."
        : "The PayPal email your Slow Sunday Games payouts go to was changed from $old to $newPaypal on your creator dashboard.";
    $check = 'If you made this change, there is nothing to do. If you did not, reply to this email so I can put it right before any payout goes out.';

    $html = slowsunday_mail_html('<p>' . slowsunday_h($hello) . '</p><p>' . slowsunday_h($what) . '</p><p>' . slowsunday_h($check) . '</p>', 'Evan');
    $text = "$hello\n\n$what\n\n$check\n\nEvan\nSlow Sunday Games\n" . slowsunday_site_url() . "\n";

    return slowsunday_send_mail((string) $affiliate['email'], 'Your Slow Sunday Games payout email was changed', $html, $text, ['kind' => 'payout email change']);
}

function slowsunday_send_affiliate_declined(array $affiliate): bool
{
    $hello = 'Hi ' . $affiliate['name'] . ',';
    $body = "Thank you for taking the time to apply, and for your interest in the games. I'm not able to add you as an affiliate right now, but I wish you all the best with your channel.";
    $html = slowsunday_mail_html('<p>' . slowsunday_h($hello) . '</p><p>' . slowsunday_h($body) . '</p>', 'Evan');
    $text = "$hello\n\n$body\n\nEvan\nSlow Sunday Games\n" . slowsunday_site_url() . "\n";

    return slowsunday_send_mail((string) $affiliate['email'], 'Thanks for applying to Slow Sunday Games', $html, $text, ['kind' => 'creator decline']);
}
