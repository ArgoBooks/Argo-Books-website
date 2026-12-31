<?php
require_once __DIR__ . '/affiliates.php';
require_once __DIR__ . '/creator_emails.php';
require_once __DIR__ . '/creator_finder.php';
require_once __DIR__ . '/free_copies.php';
require_once __DIR__ . '/giveaway_codes.php';
require_once __DIR__ . '/mail.php';

const SLOWSUNDAY_OUTREACH_CONTEXT = 'slowsunday_outreach';
// The first email promises each creator this many codes to give their viewers.
const SLOWSUNDAY_GIVEAWAY_COPIES = 5;

/**
 * How many first emails may go out in one day, 20 unless SLOWSUNDAY_OUTREACH_DAILY_LIMIT in .env says otherwise.
 */
// A follow-up is offered once the first email has gone unanswered this many days.
const SLOWSUNDAY_FOLLOWUP_DAYS = 7;

function slowsunday_outreach_daily_limit(): int
{
    $limit = (int) ($_ENV['SLOWSUNDAY_OUTREACH_DAILY_LIMIT'] ?? 20);
    return $limit > 0 ? $limit : 20;
}

function slowsunday_creators_sent_today(PDO $pdo): int
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM slowsunday_creators WHERE environment = ? AND sent_at >= CURDATE()');
    $stmt->execute([current_environment()]);
    return (int) $stmt->fetchColumn();
}

function slowsunday_creator_log(PDO $pdo, int $id, string $action, string $details = ''): void
{
    $pdo->prepare('INSERT INTO slowsunday_creator_log (environment, creator_id, action, details) VALUES (?, ?, ?, ?)')
        ->execute([current_environment(), $id, $action, $details]);
}

function slowsunday_creator(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM slowsunday_creators WHERE id = ? AND environment = ?');
    $stmt->execute([$id, current_environment()]);
    $creator = $stmt->fetch();
    return $creator ? slowsunday_with_sent_status($creator) : null;
}

/**
 * Shows a creator as sent when the first email went out but writing its status afterwards failed.
 */
function slowsunday_with_sent_status(array $creator): array
{
    if (in_array($creator['status'], ['new', 'drafted'], true) && $creator['sent_at'] !== null && $creator['message_id'] !== null) {
        $creator['status'] = 'sent';
    }
    return $creator;
}

/**
 * @param array{name?:string, email?:string, channel_url?:string, game?:string, audience?:string, note?:string} $fields audience is a key of SLOWSUNDAY_CREATOR_AUDIENCES
 * @return array{ok:true, id:int}|array{ok:false, error:string}
 */
function slowsunday_add_creator(PDO $pdo, array $fields): array
{
    $name = trim((string) ($fields['name'] ?? ''));
    if ($name === '') {
        return ['ok' => false, 'error' => 'missing_name'];
    }
    $email = slowsunday_normalize_email($fields['email'] ?? null);
    if ($email === null) {
        return ['ok' => false, 'error' => 'bad_email'];
    }
    $game = trim((string) ($fields['game'] ?? ''));
    if (slowsunday_game($game) === null) {
        return ['ok' => false, 'error' => 'unknown_game'];
    }
    $audience = slowsunday_creator_audience($fields['audience'] ?? '');
    if (!in_array($game, SLOWSUNDAY_CREATOR_AUDIENCES[$audience]['games'], true)) {
        return ['ok' => false, 'error' => 'game_not_for_audience'];
    }

    $exists = $pdo->prepare('SELECT 1 FROM slowsunday_creators WHERE environment = ? AND email = ?');
    $exists->execute([current_environment(), $email]);
    if ($exists->fetchColumn() !== false) {
        return ['ok' => false, 'error' => 'duplicate'];
    }

    $pdo->prepare(
        'INSERT INTO slowsunday_creators (environment, name, email, channel_url, game, audience, note, unsubscribe_token) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        current_environment(), mb_substr($name, 0, 120), $email, mb_substr(trim((string) ($fields['channel_url'] ?? '')), 0, 255) ?: null,
        $game, $audience, trim((string) ($fields['note'] ?? '')) ?: null, bin2hex(random_bytes(32)),
    ]);
    $id = (int) $pdo->lastInsertId();
    slowsunday_creator_log($pdo, $id, 'added');
    return ['ok' => true, 'id' => $id];
}

/**
 * @return array{added:int, skipped:array<int, array{line:int, error:string}>}
 */
function slowsunday_import_creators(PDO $pdo, string $csv): array
{
    if (str_starts_with($csv, "\xEF\xBB\xBF")) {
        $csv = substr($csv, 3);
    }
    // Rows pasted from a spreadsheet come separated by tabs instead of commas.
    $firstLine = strtok(ltrim($csv, "\r\n"), "\r\n");
    $delimiter = $firstLine !== false && str_contains($firstLine, "\t") && !str_contains($firstLine, ',') ? "\t" : ',';

    $handle = fopen('php://memory', 'r+');
    fwrite($handle, $csv);
    rewind($handle);

    $header = null;
    $line = 0;
    $added = 0;
    $skipped = [];
    while (($row = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
        $line++;
        if ($row === [null]) {
            continue;
        }
        if ($header === null) {
            $header = array_map(fn ($h) => strtolower(trim((string) $h)), $row);
            continue;
        }
        $fields = [];
        foreach ($header as $i => $column) {
            $fields[$column] = $row[$i] ?? '';
        }
        $result = slowsunday_add_creator($pdo, $fields);
        if ($result['ok']) {
            $added++;
        } else {
            $skipped[] = ['line' => $line, 'error' => $result['error']];
        }
    }
    fclose($handle);
    return ['added' => $added, 'skipped' => $skipped];
}

/**
 * Fills in one of the written emails and stores it as the draft.
 *
 * @param (callable(string):array{0:int,1:string})|null $http
 * @return array{ok:true, subject:string, body:string}|array{ok:false, error:string}
 */
function slowsunday_draft_creator(PDO $pdo, int $id, ?callable $http = null): array
{
    $creator = slowsunday_creator($pdo, $id);
    $game = $creator ? slowsunday_game($creator['game']) : null;
    if ($creator === null || $game === null) {
        return ['ok' => false, 'error' => 'not_found'];
    }
    if ($creator['sent_at'] !== null) {
        return ['ok' => false, 'error' => 'already_sent'];
    }

    $twitch = $game['id'] === 'legionus' && slowsunday_creator_audience($creator['audience'] ?? '') === 'games'
        && slowsunday_creator_on_twitch($pdo, $creator, $http ?? 'slowsunday_finder_http');
    $email = slowsunday_creator_email($creator, $game, (string) ($creator['draft_body'] ?? ''), $twitch);
    $subject = $email['subject'];
    $body = $email['body'];

    if (!slowsunday_save_draft($pdo, $id, $subject, $body)) {
        return ['ok' => false, 'error' => 'already_sent'];
    }
    slowsunday_creator_log($pdo, $id, 'drafted');
    return ['ok' => true, 'subject' => $subject, 'body' => $body];
}

/**
 * The body without a closing "Evan" line, which the creator emails carry in their footer.
 */
function slowsunday_without_signoff(string $body): string
{
    return rtrim((string) preg_replace('/\s*(?:(?:best|cheers|thanks|thank you|warmly|all the best|kind regards|regards|best wishes),?\s*)?\bevan\.?\s*$/iu', '', $body));
}

/**
 * The body with a greeting split over two lines, such as "Hi" and then "Sam,", put back on one line.
 */
function slowsunday_joined_greeting(string $body): string
{
    return (string) preg_replace('/^(hi|hello|hey|dear)[ \t]*\R+[ \t]*([^\r\n,]{1,60},)/iu', '$1 $2', $body);
}

/**
 * Stores the first email's draft, returning false when the creator is gone or the email has already been sent.
 */
function slowsunday_save_draft(PDO $pdo, int $id, string $subject, string $body): bool
{
    $update = $pdo->prepare("UPDATE slowsunday_creators SET draft_subject = ?, draft_body = ?, status = IF(status = 'new', 'drafted', status) WHERE id = ? AND environment = ? AND sent_at IS NULL");
    $update->execute([mb_substr(trim($subject), 0, 255), trim($body), $id, current_environment()]);
    if ($update->rowCount() === 1) {
        return true;
    }
    // MySQL counts only changed rows, so saving an unchanged draft reports 0 and needs this second look.
    $stmt = $pdo->prepare('SELECT 1 FROM slowsunday_creators WHERE id = ? AND environment = ? AND sent_at IS NULL');
    $stmt->execute([$id, current_environment()]);
    return $stmt->fetchColumn() !== false;
}

function slowsunday_outreach_suppressed(PDO $pdo, string $email): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM email_suppressions WHERE email = ? AND context = ?');
    $stmt->execute([$email, SLOWSUNDAY_OUTREACH_CONTEXT]);
    return $stmt->fetchColumn() !== false;
}

function slowsunday_suppress_outreach(PDO $pdo, string $email, string $reason, int $creatorId): void
{
    $pdo->prepare(
        'INSERT INTO email_suppressions (email, context, reason, source_id) VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE reason = VALUES(reason)'
    )->execute([$email, SLOWSUNDAY_OUTREACH_CONTEXT, mb_substr($reason, 0, 255), $creatorId]);
}

function slowsunday_unsubscribe_url(array $creator): string
{
    return slowsunday_site_url() . '/api/slowsunday/unsubscribe.php?t=' . $creator['unsubscribe_token'];
}

/**
 * The header lines that let a mail client offer its own one-click unsubscribe.
 */
function slowsunday_unsubscribe_headers(array $creator): array
{
    return ['List-Unsubscribe: <' . slowsunday_unsubscribe_url($creator) . '>', 'List-Unsubscribe-Post: List-Unsubscribe=One-Click'];
}

/**
 * The steps that unlock a free copy for an email, under a heading.
 *
 * @return array{html:string, text:string}
 */
function slowsunday_unlock_steps(string $pageUrl, string $email, string $heading): array
{
    return [
        'html' => '<p>' . slowsunday_h($heading) . '</p><ol><li>Install the game from <a href="' . slowsunday_h($pageUrl) . '" style="color:#8a5a2b;">its page</a>.</li>'
            . '<li>Open its settings and choose Restore purchase.</li><li>Type this email address (' . slowsunday_h($email) . '), then the code we send you.</li></ol>',
        'text' => "\n$heading\n1. Install the game from its page: $pageUrl\n2. Open its settings and choose Restore purchase.\n3. Type this email address $email, then the code we send you.\n",
    ];
}

/**
 * Tops a sent creator up to SLOWSUNDAY_GIVEAWAY_COPIES giveaway codes for their game, or gives a classroom creator their one classroom code.
 *
 * @return array{ok:true, made:int}|array{ok:false, error:string}
 */
function slowsunday_make_giveaway_codes(PDO $pdo, int $id): array
{
    $creator = slowsunday_creator($pdo, $id);
    if ($creator === null || slowsunday_game($creator['game']) === null) {
        return ['ok' => false, 'error' => 'not_found'];
    }
    if ($creator['sent_at'] === null) {
        return ['ok' => false, 'error' => 'not_sent'];
    }

    $own = !$pdo->inTransaction();
    $own && $pdo->beginTransaction();
    try {
        // Locking the creator makes two clicks at once take turns, so they cannot both make a full set.
        $lock = $pdo->prepare('SELECT id FROM slowsunday_creators WHERE id = ? AND environment = ? FOR UPDATE');
        $lock->execute([$id, current_environment()]);
        $lock->fetch();
        $classroom = $creator['audience'] === 'classroom';
        $made = max(0, ($classroom ? 1 : SLOWSUNDAY_GIVEAWAY_COPIES) - slowsunday_giveaway_copies_given($pdo, $id));
        for ($i = 0; $i < $made; $i++) {
            slowsunday_add_giveaway_code($pdo, $id, $creator['game'], $classroom ? SLOWSUNDAY_CLASSROOM_CODE_INSTALLS : SLOWSUNDAY_GIVEAWAY_CODE_INSTALLS);
        }
        $own && $pdo->commit();
    } catch (Throwable $e) {
        $own && $pdo->inTransaction() && $pdo->rollBack();
        throw $e;
    }
    if ($made > 0) {
        slowsunday_creator_log($pdo, $id, 'codes', $classroom ? 'classroom code made' : $made . ' giveaway ' . ($made === 1 ? 'code' : 'codes') . ' made');
    }
    return ['ok' => true, 'made' => $made];
}

/**
 * The creator's giveaway codes, and the copies given to their winners by email before codes, which count toward the same limit.
 */
function slowsunday_giveaway_copies_given(PDO $pdo, int $id): int
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM slowsunday_purchases WHERE environment = ? AND kind = 'free' AND note IN (?, ?)");
    $stmt->execute([current_environment(), 'giveaway: #' . $id, 'giveaway code: #' . $id]);
    return (int) $stmt->fetchColumn();
}

/**
 * The creator's affiliate account, made as an active one when their email has none.
 */
function slowsunday_enroll_creator(PDO $pdo, array $creator): array
{
    return slowsunday_add_affiliate($pdo, [
        'name' => $creator['name'],
        'email' => $creator['email'],
        'channel_url' => mb_substr((string) ($creator['channel_url'] ?? ''), 0, 255) ?: null,
        'creator_id' => (int) $creator['id'],
    ], 'active');
}

/**
 * Enrols every creator who has been emailed and has no affiliate account, returning how many.
 */
function slowsunday_enroll_sent_creators(PDO $pdo): int
{
    $stmt = $pdo->prepare(
        'SELECT * FROM slowsunday_creators c WHERE c.environment = ? AND c.sent_at IS NOT NULL
         AND NOT EXISTS (SELECT 1 FROM slowsunday_affiliates a WHERE a.environment = ? AND (a.creator_id = c.id OR a.email = c.email))'
    );
    $stmt->execute([current_environment(), current_environment()]);
    $enrolled = 0;
    foreach ($stmt->fetchAll() as $creator) {
        try {
            slowsunday_enroll_creator($pdo, $creator);
            $enrolled++;
        } catch (Throwable $e) {
            error_log('slowsunday: creator ' . $creator['id'] . ' could not be enrolled as an affiliate: ' . $e->getMessage());
        }
    }
    return $enrolled;
}

/**
 * The affiliate account of a creator, matched by their id or, for one who signed up on the website, by their email.
 */
function slowsunday_affiliate_for_creator(PDO $pdo, int $creatorId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT a.* FROM slowsunday_affiliates a
         JOIN slowsunday_creators c ON c.id = ? AND c.environment = ? AND (a.creator_id = c.id OR a.email = c.email)
         WHERE a.environment = ? ORDER BY a.email = c.email DESC LIMIT 1'
    );
    $stmt->execute([$creatorId, current_environment(), current_environment()]);
    return $stmt->fetch() ?: null;
}

/**
 * The link to the creator's game that earns them a share of what it sells.
 */
function slowsunday_creator_link(array $affiliate, array $game): string
{
    return slowsunday_affiliate_link($affiliate, substr($game['page_url'], strlen(slowsunday_site_url())));
}

/**
 * The paragraph that tells a creator about their link, or null for a classroom creator and for one whose link earns nothing.
 *
 * @return array{html:string, text:string}|null
 */
function slowsunday_affiliate_paragraph(array $creator, array $game, ?array $affiliate): ?array
{
    if (($affiliate['status'] ?? '') !== 'active' || slowsunday_creator_audience($creator['audience'] ?? '') === 'classroom') {
        return null;
    }
    $link = slowsunday_creator_link($affiliate, $game);
    $dashboard = slowsunday_site_url() . '/creators/dashboard/';
    $sentence = 'Your own link: %s. You get half the price of every game sold through it, for 30 days after they click. Your sales and earnings: %s';
    $anchor = fn (string $url): string => '<a href="' . slowsunday_h($url) . '" style="color:#8a5a2b;">' . slowsunday_h($url) . '</a>';
    return [
        'html' => '<p>' . sprintf($sentence, $anchor($link), $anchor($dashboard)) . '</p>',
        'text' => sprintf($sentence, $link, $dashboard),
    ];
}

/**
 * The draft with the creator's link, the steps that unlock the game and the unsubscribe line.
 *
 * @return array{html:string, text:string}
 */
function slowsunday_creator_mail_body(array $creator, array $game, string $body, ?string $classCode = null, ?array $affiliate = null): array
{
    $unsubscribe = slowsunday_unsubscribe_url($creator);
    $pageUrl = $game['page_url'] . '?from=creator-' . $creator['id'];

    $body = slowsunday_joined_greeting(slowsunday_without_signoff($body));
    $steps = slowsunday_unlock_steps($pageUrl, $creator['email'], 'To unlock your free copy:');
    $own = slowsunday_affiliate_paragraph($creator, $game, $affiliate);
    $html = '<p>' . nl2br(slowsunday_h($body)) . '</p>' . ($own['html'] ?? '') . $steps['html'];
    $text = $body . "\n" . ($own !== null ? "\n" . $own['text'] . "\n" : '') . $steps['text'];
    if ($classCode !== null) {
        $shown = slowsunday_format_giveaway_code($classCode);
        $installs = SLOWSUNDAY_CLASSROOM_CODE_INSTALLS;
        $html .= '<p><strong>Your classroom code: ' . slowsunday_h($shown) . '</strong></p>'
            . '<ol><li>Install the game on each computer from its page: <a href="' . slowsunday_h($pageUrl) . '">' . slowsunday_h($pageUrl) . '</a></li>'
            . '<li>Open its settings and choose Redeem a code.</li><li>Type ' . slowsunday_h($shown) . ' and the full game unlocks on that computer.</li></ol>'
            . '<p>The code works on up to ' . $installs . ' computers, with no student emails needed.</p>';
        $text .= "\nYour classroom code: $shown\n1. Install the game on each computer from its page: $pageUrl\n2. Open its settings and choose Redeem a code.\n3. Type $shown and the full game unlocks on that computer.\nThe code works on up to $installs computers, with no student emails needed.\n";
    }
    $html .= '<p style="font-size:13px;color:#7a6a58;">Not interested? <a href="' . slowsunday_h($unsubscribe) . '" style="color:#7a6a58;">Unsubscribe</a></p>';
    $text .= "\nNot interested? Unsubscribe: $unsubscribe\n\nEvan\nSlow Sunday Games\n" . slowsunday_site_url() . "\n";
    return ['html' => slowsunday_mail_html($html, 'Evan'), 'text' => $text];
}

/**
 * Refuses addresses that must not be emailed, returning the error or null when sending may go on.
 */
function slowsunday_creator_blocked(PDO $pdo, array $creator): ?string
{
    if ($creator['status'] === 'bounced') {
        return 'bounced';
    }
    if ($creator['status'] === 'unsubscribed' || slowsunday_outreach_suppressed($pdo, $creator['email'])) {
        return 'suppressed';
    }
    return null;
}

/**
 * Gives the creator the game and sends the drafted first email.
 *
 * @return array{ok:true}|array{ok:false, error:string}
 */
function slowsunday_send_creator(PDO $pdo, int $id): array
{
    $creator = slowsunday_creator($pdo, $id);
    $game = $creator ? slowsunday_game($creator['game']) : null;
    if ($creator === null || $game === null) {
        return ['ok' => false, 'error' => 'not_found'];
    }
    if ($error = slowsunday_creator_blocked($pdo, $creator)) {
        return ['ok' => false, 'error' => $error];
    }
    if ($creator['draft_subject'] === null || $creator['draft_body'] === null) {
        return ['ok' => false, 'error' => 'no_draft'];
    }

    // The lock makes the day's count and the claim one step, so two sends at once cannot both take the last place under the daily limit.
    if ((int) $pdo->query("SELECT GET_LOCK('slowsunday_creator_send', 10)")->fetchColumn() !== 1) {
        return ['ok' => false, 'error' => 'busy'];
    }
    try {
        if (slowsunday_creators_sent_today($pdo) >= slowsunday_outreach_daily_limit()) {
            return ['ok' => false, 'error' => 'daily_limit'];
        }
        // The claim stops two clicks from giving the copy and sending twice, and stores the Message-ID before the email goes out.
        $messageId = '<creator-' . $id . '-' . bin2hex(random_bytes(8)) . '@slowsundaygames.com>';
        $claim = $pdo->prepare('UPDATE slowsunday_creators SET sent_at = NOW(), message_id = ? WHERE id = ? AND environment = ? AND sent_at IS NULL');
        $claim->execute([$messageId, $id, current_environment()]);
        if ($claim->rowCount() !== 1) {
            return ['ok' => false, 'error' => 'already_sent'];
        }
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('slowsunday_creator_send')");
    }

    $purchaseId = null;
    $classCode = null;
    $given = '';
    $sent = false;
    // A throw after the claim must undo it the same way a failed send does, or the creator can never be sent again.
    try {
        $given = slowsunday_give_free_copy($pdo, $creator['email'], $creator['game'], '#' . $id, 'creator');
        if ($given === 'given') {
            $purchaseId = (int) $pdo->lastInsertId();
        }
        // A teacher gets the class's code in the first email, so the class can play without writing back for it.
        if (slowsunday_creator_audience($creator['audience'] ?? '') === 'classroom' && $given !== 'bad_email') {
            $classCode = slowsunday_add_giveaway_code($pdo, $id, $creator['game'], SLOWSUNDAY_CLASSROOM_CODE_INSTALLS);
        }
        $affiliate = null;
        try {
            $affiliate = $given !== 'bad_email' ? slowsunday_enroll_creator($pdo, $creator) : null;
        } catch (Throwable $e) {
            error_log('slowsunday: creator ' . $id . ' could not be enrolled as an affiliate: ' . $e->getMessage());
        }
        $mail = slowsunday_creator_mail_body($creator, $game, $creator['draft_body'], $classCode, $affiliate);
        $sent = $given !== 'bad_email' && slowsunday_send_mail($creator['email'], $creator['draft_subject'], $mail['html'], $mail['text'], [
            'kind' => 'creator outreach',
            'fromEmail' => SLOWSUNDAY_REPLY_TO,
            'fromName' => 'Evan',
            'headers' => array_merge(['Message-ID: ' . $messageId], slowsunday_unsubscribe_headers($creator)),
        ]);
    } catch (Throwable $e) {
        error_log('slowsunday: creator ' . $id . ' send threw: ' . $e->getMessage());
    }

    if (!$sent) {
        if ($classCode !== null) {
            $row = $pdo->prepare('SELECT purchase_id FROM slowsunday_giveaway_codes WHERE code = ? AND environment = ?');
            $row->execute([$classCode, current_environment()]);
            $codePurchase = $row->fetchColumn();
            $pdo->prepare('DELETE FROM slowsunday_giveaway_codes WHERE code = ? AND environment = ?')->execute([$classCode, current_environment()]);
            if ($codePurchase !== false) {
                $pdo->prepare("DELETE FROM slowsunday_purchases WHERE id = ? AND environment = ? AND kind = 'free'")->execute([(int) $codePurchase, current_environment()]);
            }
        }
        if ($purchaseId !== null) {
            $pdo->prepare("DELETE FROM slowsunday_purchases WHERE id = ? AND environment = ? AND kind = 'free'")->execute([$purchaseId, current_environment()]);
        }
        $pdo->prepare('UPDATE slowsunday_creators SET sent_at = NULL, message_id = NULL WHERE id = ? AND environment = ?')->execute([$id, current_environment()]);
        slowsunday_creator_log($pdo, $id, 'send_failed');
        return ['ok' => false, 'error' => 'send_failed'];
    }

    // The email has gone, so a failure here keeps the copy and the claim, and slowsunday_with_sent_status() shows the creator as sent.
    try {
        $pdo->prepare("UPDATE slowsunday_creators SET status = 'sent', purchase_id = ? WHERE id = ? AND environment = ?")
            ->execute([$purchaseId, $id, current_environment()]);
        slowsunday_creator_log($pdo, $id, 'sent', $given === 'owned' ? 'already owned the game' : 'free copy given');
    } catch (Throwable $e) {
        error_log('slowsunday: creator ' . $id . ' was emailed but recording it threw: ' . $e->getMessage());
    }
    return ['ok' => true];
}

/**
 * The follow-up shown before it is edited: a short nudge in the same thread as the first email.
 *
 * @return array{subject:string, body:string}
 */
function slowsunday_followup_text(array $creator, ?array $affiliate = null): array
{
    $game = slowsunday_game($creator['game']);
    $first = trim((string) strtok((string) $creator['name'], ' '));
    $offer = match (slowsunday_creator_audience($creator['audience'] ?? '')) {
        'productivity' => 'and I can send a few codes for your readers too.',
        'classroom' => 'and the classroom code for up to ' . SLOWSUNDAY_CLASSROOM_CODE_INSTALLS . ' computers in my last email works whenever you want to use it.',
        default => 'and I can send a few codes for your viewers too.',
    };
    $own = $game !== null ? slowsunday_affiliate_paragraph($creator, $game, $affiliate) : null;
    $body = 'Hi ' . ($first !== '' ? $first : 'there') . ",\n\n"
        . 'Just following up on my email from last week about ' . ($game['name'] ?? 'the game') . '. '
        . "Your free copy is still unlocked whenever you want to try it, $offer\n\n"
        . ($own !== null ? $own['text'] . "\n\n" : '')
        . 'No worries at all if it is not a fit.';
    $subject = (string) $creator['draft_subject'];
    return ['subject' => preg_match('/^re:/i', $subject) ? $subject : 'Re: ' . $subject, 'body' => $body];
}

/**
 * What the follow-up box holds: the stored draft or sent email, else the fixed text.
 *
 * @return array{subject:string, body:string}
 */
function slowsunday_followup_shown(array $creator, ?array $affiliate = null): array
{
    if (($creator['followed_up_at'] ?? null) !== null || trim((string) ($creator['followup_body'] ?? '')) !== '') {
        return ['subject' => (string) $creator['followup_subject'], 'body' => (string) $creator['followup_body']];
    }
    return slowsunday_followup_text($creator, $affiliate);
}

/**
 * Sends one follow-up, as a reply to the first email, to a creator who has not answered it.
 *
 * @return array{ok:true}|array{ok:false, error:string}
 */
function slowsunday_send_followup(PDO $pdo, int $id, string $subject, string $body): array
{
    $creator = slowsunday_creator($pdo, $id);
    $game = $creator ? slowsunday_game($creator['game']) : null;
    if ($creator === null || $game === null) {
        return ['ok' => false, 'error' => 'not_found'];
    }
    if ($error = slowsunday_creator_blocked($pdo, $creator)) {
        return ['ok' => false, 'error' => $error];
    }
    $creator = slowsunday_with_sent_status($creator);
    if ($creator['status'] !== 'sent' || $creator['message_id'] === null) {
        return ['ok' => false, 'error' => 'not_followable'];
    }
    if (trim($subject) === '' || trim($body) === '') {
        return ['ok' => false, 'error' => 'no_draft'];
    }

    // The claim stops two clicks from sending the follow-up twice.
    $claim = $pdo->prepare('UPDATE slowsunday_creators SET followed_up_at = NOW(), followup_subject = ?, followup_body = ? WHERE id = ? AND environment = ? AND followed_up_at IS NULL');
    $claim->execute([mb_substr($subject, 0, 255), $body, $id, current_environment()]);
    if ($claim->rowCount() !== 1) {
        return ['ok' => false, 'error' => 'already_followed_up'];
    }

    $sent = false;
    try {
        $unsubscribe = slowsunday_unsubscribe_url($creator);
        $body = slowsunday_joined_greeting(slowsunday_without_signoff($body));
        $html = '<p>' . nl2br(slowsunday_h($body)) . '</p>'
            . '<p style="font-size:13px;color:#7a6a58;">Not interested? <a href="' . slowsunday_h($unsubscribe) . '" style="color:#7a6a58;">Unsubscribe</a></p>';
        $text = $body . "\n\nNot interested? Unsubscribe: $unsubscribe\n\nEvan\nSlow Sunday Games\n" . slowsunday_site_url() . "\n";
        $sent = slowsunday_send_mail($creator['email'], $subject, slowsunday_mail_html($html, 'Evan'), $text, [
            'kind' => 'creator follow-up',
            'fromEmail' => SLOWSUNDAY_REPLY_TO,
            'fromName' => 'Evan',
            'headers' => array_merge([
                'Message-ID: <creator-' . $id . '-followup-' . bin2hex(random_bytes(8)) . '@slowsundaygames.com>',
                'In-Reply-To: ' . $creator['message_id'],
                'References: ' . $creator['message_id'],
            ], slowsunday_unsubscribe_headers($creator)),
        ]);
    } catch (Throwable $e) {
        error_log('slowsunday: creator ' . $id . ' follow-up threw: ' . $e->getMessage());
    }

    if (!$sent) {
        $pdo->prepare('UPDATE slowsunday_creators SET followed_up_at = NULL WHERE id = ? AND environment = ?')->execute([$id, current_environment()]);
        slowsunday_creator_log($pdo, $id, 'followup_failed');
        return ['ok' => false, 'error' => 'send_failed'];
    }
    $pdo->prepare("UPDATE slowsunday_creators SET status = 'followed_up' WHERE id = ? AND environment = ? AND status IN ('new', 'drafted', 'sent')")
        ->execute([$id, current_environment()]);
    slowsunday_creator_log($pdo, $id, 'followed_up');
    return ['ok' => true];
}

function slowsunday_set_creator_status(PDO $pdo, int $id, string $status): void
{
    if (!in_array($status, ['replied', 'not_interested'], true)) {
        throw new InvalidArgumentException('A creator can only be marked replied or not_interested by hand.');
    }
    $pdo->prepare('UPDATE slowsunday_creators SET status = ? WHERE id = ? AND environment = ?')->execute([$status, $id, current_environment()]);
    slowsunday_creator_log($pdo, $id, 'status', $status);
}

/**
 * Deletes a creator and their log, returning false when there was no such creator.
 */
function slowsunday_delete_creator(PDO $pdo, int $id): bool
{
    // The free copies, the giveaway codes, the email suppression and the found channel's added mark stay, so those people keep the game and a later Find does not bring the channel back.
    $delete = $pdo->prepare('DELETE FROM slowsunday_creators WHERE id = ? AND environment = ?');
    $delete->execute([$id, current_environment()]);
    if ($delete->rowCount() !== 1) {
        return false;
    }
    $pdo->prepare('DELETE FROM slowsunday_creator_log WHERE creator_id = ? AND environment = ?')->execute([$id, current_environment()]);
    return true;
}

/**
 * Every creator, newest first, with the visits and downloads their link brought, their giveaway codes and the winners given copies by email before codes.
 */
function slowsunday_creators(PDO $pdo): array
{
    $stmt = $pdo->prepare(
        "SELECT c.*,
            (SELECT COUNT(*) FROM slowsunday_visits v WHERE v.environment = c.environment AND v.landing = 1 AND v.source = CONCAT('creator-', c.id)) AS visits,
            (SELECT COUNT(*) FROM slowsunday_downloads d WHERE d.environment = c.environment AND d.source = CONCAT('creator-', c.id)) AS downloads,
            (SELECT COUNT(*) FROM slowsunday_purchases p WHERE p.environment = c.environment AND p.kind = 'free' AND p.note = CONCAT('giveaway: #', c.id)) AS winners_emailed
         FROM slowsunday_creators c WHERE c.environment = ? ORDER BY c.id DESC"
    );
    $stmt->execute([current_environment()]);
    $rows = array_map('slowsunday_with_sent_status', $stmt->fetchAll());
    $codes = slowsunday_giveaway_codes_by_creator($pdo);
    foreach ($rows as &$row) {
        $row['visits'] = (int) $row['visits'];
        $row['downloads'] = (int) $row['downloads'];
        $row['winners_emailed'] = (int) $row['winners_emailed'];
        $row['codes'] = $codes[(int) $row['id']] ?? [];
    }
    return $rows;
}

function slowsunday_creator_log_entries(PDO $pdo, int $id): array
{
    $stmt = $pdo->prepare('SELECT action, details, created_at FROM slowsunday_creator_log WHERE creator_id = ? AND environment = ? ORDER BY id DESC');
    $stmt->execute([$id, current_environment()]);
    return $stmt->fetchAll();
}

/**
 * The creator an unsubscribe token belongs to, or null for an unknown or malformed token.
 */
function slowsunday_creator_by_token(PDO $pdo, string $token): ?array
{
    if (!preg_match('/^[0-9a-f]{64}$/', $token)) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT id, email FROM slowsunday_creators WHERE unsubscribe_token = ? AND environment = ?');
    $stmt->execute([$token, current_environment()]);
    return $stmt->fetch() ?: null;
}

function slowsunday_unsubscribe(PDO $pdo, string $token): bool
{
    $creator = slowsunday_creator_by_token($pdo, $token);
    if ($creator === null) {
        return false;
    }
    slowsunday_suppress_outreach($pdo, $creator['email'], 'unsubscribed', (int) $creator['id']);
    $pdo->prepare("UPDATE slowsunday_creators SET status = 'unsubscribed' WHERE id = ? AND environment = ?")->execute([$creator['id'], current_environment()]);
    slowsunday_creator_log($pdo, (int) $creator['id'], 'unsubscribed');
    return true;
}

function slowsunday_creator_bounced(PDO $pdo, string $email, string $reason): bool
{
    $email = slowsunday_normalize_email($email);
    if ($email === null) {
        return false;
    }
    $stmt = $pdo->prepare('SELECT id FROM slowsunday_creators WHERE email = ? AND environment = ?');
    $stmt->execute([$email, current_environment()]);
    $id = $stmt->fetchColumn();
    if ($id === false) {
        return false;
    }
    slowsunday_suppress_outreach($pdo, $email, 'bounced: ' . $reason, (int) $id);
    $pdo->prepare("UPDATE slowsunday_creators SET status = 'bounced' WHERE id = ? AND environment = ?")->execute([$id, current_environment()]);
    slowsunday_creator_log($pdo, (int) $id, 'bounced', $reason);
    return true;
}
