<?php
require_once __DIR__ . '/free_copies.php';
require_once __DIR__ . '/mail.php';

const SLOWSUNDAY_OUTREACH_CONTEXT = 'slowsunday_outreach';
const SLOWSUNDAY_FOLLOWUP_AFTER_SECONDS = 7 * 86400;
// The first email offers each creator this many extra copies to give their viewers.
const SLOWSUNDAY_GIVEAWAY_COPIES = 5;

// What each game shows of real Roman life, taken from the games' own store pages and docs, so a pitch to a history channel never invents a fact.
const SLOWSUNDAY_HISTORY_IN_GAME = [
    'farmus' => 'Farmus Maximus is set on a Roman country estate in the hills. The player restores a ruined farmhouse into a villa with a portico, '
        . 'a peristyle garden and a bathhouse wing; grows wheat, olives, grapes and herbs; works a mill, a bakery, beehives, an olive oil and wine press, '
        . 'a wine cellar and a dairy with hens and goats; sells at the market town around the festivals of Floralia, Vinalia, Cerealia and Saturnalia; '
        . 'and makes offerings at the household shrine to Ceres, Bacchus, Minerva, Pomona, Mercury and the Lares.',
    'fishus' => 'Fishus Maximus is set on the Bay of Naples in AD 72, with Vesuvius green and quiet behind the harbour town. It has sixty kinds of fish '
        . 'the Romans knew, such as red mullet, gilt-head bream, moray eels, octopus, tuna and swordfish, caught with rod and line, wicker pots, a cast net, '
        . 'and a trident at night by lamplight. The places are real: the oyster beds of the Lucrine Lake, the sea caves of Capri and the deep water off Cape Misenum. '
        . 'The player keeps fish in a pond cut into the rock and can give a moray earrings, as the emperor\'s grandmother did for hers, '
        . 'and restores a garum works making the fish sauce the Romans put on everything. Legends come from the old stories, such as the giant octopus '
        . 'of Carteia and the mullet Tiberius sold at auction, and Trimalchio is one of the clients.',
    'mosaicus' => 'Mosaicus Maximus is set in a harbour town on the Bay of Naples in AD 72, while Vespasian builds his great amphitheatre in Rome. '
        . 'The player designs mosaic floors and lays them stone by stone, following the real history of Roman mosaic in four chapters: black and white geometry, '
        . 'then coloured marble and terracotta, then detailed picture panels in tiny tiles, and finally glass and gold. Clients ask for real Roman fashions, '
        . 'such as a guard dog with "Cave Canem" by the door, an octopus for the baths, or a floor that looks like scraps from a feast were dropped on it. '
        . 'The pattern book holds real Roman designs such as the key pattern, braided borders, rosettes, dolphins and Medusa\'s head, '
        . 'and the player uncovers and mends old floors buried under the town.',
    'legionus' => 'Legionus Maximus has a Roman legion march across eight provinces on a map that follows the empire\'s real geography: Germania, Gaul, Britannia, '
        . 'Hispania, Aegyptus, Parthia, Dacia and Sarmatia, against real leaders such as Arminius, Vercingetorix, Boudica, Viriathus, Decebalus and Rasparaganus. '
        . 'The legion has legionaries, auxiliary archers and cavalry, a standard bearer, a medicus, a ballista crew and a centurion, fights with the pilum, '
        . 'the scorpio and the onager, locks shields in the testudo, and wins back lost eagle standards. The game\'s tablinum gives a line of real history '
        . 'for each soldier and weapon, such as the pilum\'s soft iron shank bending on impact so the enemy could not throw it back, '
        . 'and the centurion leading about 80 men with a vine stick.',
];

/**
 * Install (or with null remove) a stand-in for Gemini, called as fn(string $system, string $user) and returning ['content' => ...] or ['error' => ...].
 */
function slowsunday_gemini_fake(?callable $fn = null): void
{
    $GLOBALS['slowsunday_gemini_fake'] = $fn;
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
 * @param array{name?:string, email?:string, channel_url?:string, game?:string, audience?:string, note?:string} $fields audience is games or history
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

    $exists = $pdo->prepare('SELECT 1 FROM slowsunday_creators WHERE environment = ? AND email = ?');
    $exists->execute([current_environment(), $email]);
    if ($exists->fetchColumn() !== false) {
        return ['ok' => false, 'error' => 'duplicate'];
    }

    $audience = strtolower(trim((string) ($fields['audience'] ?? ''))) === 'history' ? 'history' : 'games';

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
 * @return array{content?:string, error?:string}
 */
function slowsunday_call_gemini(string $system, string $user): array
{
    $fake = $GLOBALS['slowsunday_gemini_fake'] ?? null;
    if ($fake !== null) {
        return $fake($system, $user);
    }
    require_once __DIR__ . '/../../cron/lib/outreach_helpers.php';
    return call_gemini($system, $user);
}

/**
 * Writes the first email, or with $followup the nudge that goes under it, and stores it as the draft.
 *
 * @return array{ok:true, subject:string, body:string}|array{ok:false, error:string}
 */
function slowsunday_draft_creator(PDO $pdo, int $id, bool $followup = false): array
{
    $creator = slowsunday_creator($pdo, $id);
    $game = $creator ? slowsunday_game($creator['game']) : null;
    if ($creator === null || $game === null) {
        return ['ok' => false, 'error' => 'not_found'];
    }
    if (!$followup && $creator['sent_at'] !== null) {
        return ['ok' => false, 'error' => 'already_sent'];
    }
    if ($followup && $creator['draft_body'] === null) {
        return ['ok' => false, 'error' => 'no_draft'];
    }

    $pageUrl = $game['page_url'] . '?from=creator-' . $id;
    $facts = "Creator name: {$creator['name']}\nChannel: " . ($creator['channel_url'] ?: 'not given') . "\nNote about them: " . ($creator['note'] ?: 'none')
        . "\nGame: {$game['name']} ({$game['page_url']}, price " . slowsunday_price_label($game) . ")\nLink to put in the email: $pageUrl"
        . "\nPress kit with screenshots and art: {$game['press_url']}";
    $history = ($creator['audience'] ?? 'games') === 'history';
    if ($history) {
        $facts .= "\nThe creator makes Roman history videos, not gaming videos.\nThe real history in the game: " . SLOWSUNDAY_HISTORY_IN_GAME[$game['id']];
    }
    $system = 'You write short, warm, plain emails from Evan, a solo developer at Slow Sunday Games, to a YouTube creator. '
        . 'No hype, no flattery you cannot back up, no emojis. Offer them a free copy of the game, which they unlock themselves, and say they owe nothing. '
        . 'Start with "Hi" and the creator\'s name on its own line, then write short paragraphs separated by a blank line. '
        . 'The link is where they get the game; the steps that unlock it for free are added under the email, so never say the link unlocks it. '
        . 'Do not sign off, as the email\'s footer carries Evan\'s name. Reply with only JSON of the form {"subject": "...", "body": "..."}.';
    if ($history) {
        $system .= ' State only history given in the facts and never add a historical claim of your own.';
    }
    if ($followup) {
        $user = "Write a gentle follow-up of under 80 words to the email below, which got no reply. Use the subject of the first email.\n\n$facts\n\nFirst email subject: {$creator['draft_subject']}\nFirst email:\n{$creator['draft_body']}";
    } elseif ($history) {
        $user = 'Write the first email, under 170 words, offering a free copy of the game. The creator covers Roman history, so lead with the real history the game shows, '
            . 'picking the parts closest to their channel, and suggest one video idea that suits a history channel, such as setting what the game shows beside the history it comes from. '
            . 'Also say, briefly, that they are free to monetise any videos of it, '
            . 'that they can have up to ' . SLOWSUNDAY_GIVEAWAY_COPIES . ' extra copies to give away to their viewers by replying with the winners\' email addresses, '
            . "and where the press kit is.\n\n$facts";
    } else {
        $user = 'Write the first email, under 150 words, offering a free copy of the game. Also say, briefly, that they are free to monetise any videos of it, '
            . 'that they can have up to ' . SLOWSUNDAY_GIVEAWAY_COPIES . ' extra copies to give away to their viewers by replying with the winners\' email addresses, '
            . "and where the press kit is.\n\n$facts";
    }

    $result = slowsunday_call_gemini($system, $user);
    if (!isset($result['content'])) {
        return ['ok' => false, 'error' => (string) ($result['error'] ?? 'gemini_failed')];
    }
    $json = trim($result['content']);
    $json = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $json);
    $data = json_decode($json, true);
    $subject = is_array($data) ? trim((string) ($data['subject'] ?? '')) : '';
    $body = is_array($data) ? slowsunday_without_signoff(trim((string) ($data['body'] ?? ''))) : '';
    if ($subject === '' || $body === '') {
        return ['ok' => false, 'error' => 'bad_draft'];
    }

    if (!slowsunday_save_draft($pdo, $id, $subject, $body, $followup)) {
        return ['ok' => false, 'error' => $followup ? 'followup_sent' : 'already_sent'];
    }
    slowsunday_creator_log($pdo, $id, $followup ? 'followup_drafted' : 'drafted');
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
 * Stores a draft, returning false when the creator is gone or the email it belongs to has already been sent.
 */
function slowsunday_save_draft(PDO $pdo, int $id, string $subject, string $body, bool $followup = false): bool
{
    $prefix = $followup ? 'followup' : 'draft';
    $unsent = $followup ? 'followed_up_at IS NULL' : 'sent_at IS NULL';
    $update = $pdo->prepare("UPDATE slowsunday_creators SET {$prefix}_subject = ?, {$prefix}_body = ?, status = IF(status = 'new', 'drafted', status) WHERE id = ? AND environment = ? AND $unsent");
    $update->execute([mb_substr(trim($subject), 0, 255), trim($body), $id, current_environment()]);
    if ($update->rowCount() === 1) {
        return true;
    }
    // MySQL counts only changed rows, so saving an unchanged draft reports 0 and needs this second look.
    $stmt = $pdo->prepare("SELECT 1 FROM slowsunday_creators WHERE id = ? AND environment = ? AND $unsent");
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
 * Gives a creator's giveaway winners the game, SLOWSUNDAY_GIVEAWAY_COPIES at most in all, and emails each how to unlock it.
 *
 * @return array{ok:true, given:int, owned:int, bad:int, over:int, unsent:int, left:int}|array{ok:false, error:string}
 */
function slowsunday_give_giveaway_copies(PDO $pdo, int $id, string $emails): array
{
    $creator = slowsunday_creator($pdo, $id);
    $game = $creator ? slowsunday_game($creator['game']) : null;
    if ($creator === null || $game === null) {
        return ['ok' => false, 'error' => 'not_found'];
    }
    if ($creator['sent_at'] === null) {
        return ['ok' => false, 'error' => 'not_sent'];
    }
    $list = array_values(array_unique(array_filter(array_map('strtolower', preg_split('/[\s,;]+/', trim($emails)) ?: []))));
    if ($list === []) {
        return ['ok' => false, 'error' => 'no_winners'];
    }
    $note = '#' . $id;
    $left = SLOWSUNDAY_GIVEAWAY_COPIES - slowsunday_giveaway_count($pdo, $id);
    $counts = ['given' => 0, 'owned' => 0, 'bad' => 0, 'over' => 0, 'unsent' => 0];
    foreach ($list as $email) {
        if ($left <= 0) {
            $counts['over']++;
            continue;
        }
        $given = slowsunday_give_free_copy($pdo, $email, $game['id'], $note, 'giveaway');
        if ($given !== 'given') {
            $counts[$given === 'owned' ? 'owned' : 'bad']++;
            continue;
        }
        $counts['given']++;
        $left--;
        $pageUrl = $game['page_url'] . '?from=giveaway-' . $id;
        $steps = slowsunday_unlock_steps($pageUrl, $email, 'To unlock it:');
        $intro = 'You won a copy of ' . $game['name'] . ' in ' . $creator['name'] . '\'s giveaway. It is yours to keep.';
        if (!slowsunday_send_mail($email, 'Your copy of ' . $game['name'], slowsunday_mail_html('<p>' . slowsunday_h($intro) . '</p>' . $steps['html']), $intro . "\n" . $steps['text'])) {
            $counts['unsent']++;
        }
    }
    if ($counts['given'] > 0) {
        slowsunday_creator_log($pdo, $id, 'giveaway', $counts['given'] . ' ' . ($counts['given'] === 1 ? 'copy' : 'copies') . ' given');
    }
    return ['ok' => true] + $counts + ['left' => max(0, $left)];
}

function slowsunday_giveaway_count(PDO $pdo, int $id): int
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM slowsunday_purchases WHERE environment = ? AND kind = 'free' AND note = ?");
    $stmt->execute([current_environment(), 'giveaway: #' . $id]);
    return (int) $stmt->fetchColumn();
}

/**
 * The draft with the unsubscribe line, and for the first email the steps that unlock the game.
 *
 * @return array{html:string, text:string}
 */
function slowsunday_creator_mail_body(array $creator, array $game, string $body, bool $withUnlock): array
{
    $unsubscribe = slowsunday_unsubscribe_url($creator);
    $pageUrl = $game['page_url'] . '?from=creator-' . $creator['id'];

    $body = slowsunday_without_signoff($body);
    $html = '<p>' . nl2br(slowsunday_h($body)) . '</p>';
    $text = $body . "\n";
    if ($withUnlock) {
        $steps = slowsunday_unlock_steps($pageUrl, $creator['email'], 'To unlock your free copy:');
        $html .= $steps['html'];
        $text .= $steps['text'];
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

    // The claim stops two clicks from giving the copy and sending twice, and stores the Message-ID before the email goes out.
    $messageId = '<creator-' . $id . '-' . bin2hex(random_bytes(8)) . '@slowsundaygames.com>';
    $claim = $pdo->prepare('UPDATE slowsunday_creators SET sent_at = NOW(), message_id = ? WHERE id = ? AND environment = ? AND sent_at IS NULL');
    $claim->execute([$messageId, $id, current_environment()]);
    if ($claim->rowCount() !== 1) {
        return ['ok' => false, 'error' => 'already_sent'];
    }

    $purchaseId = null;
    $given = '';
    $sent = false;
    // A throw after the claim must undo it the same way a failed send does, or the creator can never be sent again.
    try {
        $given = slowsunday_give_free_copy($pdo, $creator['email'], $creator['game'], '#' . $id, 'creator');
        if ($given === 'given') {
            $purchaseId = (int) $pdo->lastInsertId();
        }
        $mail = slowsunday_creator_mail_body($creator, $game, $creator['draft_body'], true);
        $sent = $given !== 'bad_email' && slowsunday_send_mail($creator['email'], $creator['draft_subject'], $mail['html'], $mail['text'], [
            'fromEmail' => SLOWSUNDAY_REPLY_TO,
            'fromName' => 'Evan',
            'headers' => array_merge(['Message-ID: ' . $messageId], slowsunday_unsubscribe_headers($creator)),
        ]);
    } catch (Throwable $e) {
        error_log('slowsunday: creator ' . $id . ' send threw: ' . $e->getMessage());
    }

    if (!$sent) {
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

function slowsunday_followup_due(array $creator, ?int $now = null): bool
{
    if (($creator['status'] ?? '') !== 'sent' || empty($creator['sent_at']) || !empty($creator['followed_up_at'])) {
        return false;
    }
    $sentAt = strtotime((string) $creator['sent_at']);
    return $sentAt !== false && ($now ?? time()) - $sentAt >= SLOWSUNDAY_FOLLOWUP_AFTER_SECONDS;
}

/**
 * Sends the drafted follow-up as a reply in the first email's thread.
 *
 * @return array{ok:true}|array{ok:false, error:string}
 */
function slowsunday_send_followup(PDO $pdo, int $id): array
{
    $creator = slowsunday_creator($pdo, $id);
    $game = $creator ? slowsunday_game($creator['game']) : null;
    if ($creator === null || $game === null) {
        return ['ok' => false, 'error' => 'not_found'];
    }
    if ($error = slowsunday_creator_blocked($pdo, $creator)) {
        return ['ok' => false, 'error' => $error];
    }
    if (!slowsunday_followup_due($creator)) {
        return ['ok' => false, 'error' => 'not_due'];
    }
    if ($creator['followup_body'] === null) {
        return ['ok' => false, 'error' => 'no_draft'];
    }

    $claim = $pdo->prepare(
        "UPDATE slowsunday_creators SET followed_up_at = NOW() WHERE id = ? AND environment = ? AND followed_up_at IS NULL
         AND (status = 'sent' OR (status IN ('new', 'drafted') AND sent_at IS NOT NULL AND message_id IS NOT NULL))"
    );
    $claim->execute([$id, current_environment()]);
    if ($claim->rowCount() !== 1) {
        return ['ok' => false, 'error' => 'already_sent'];
    }

    $subject = (string) ($creator['followup_subject'] ?: $creator['draft_subject']);
    if (stripos($subject, 'Re:') !== 0) {
        $subject = 'Re: ' . $subject;
    }
    $sent = false;
    try {
        $mail = slowsunday_creator_mail_body($creator, $game, $creator['followup_body'], false);
        $headers = array_merge(['Message-ID: <creator-' . $id . '-' . bin2hex(random_bytes(8)) . '@slowsundaygames.com>'], slowsunday_unsubscribe_headers($creator));
        if ($creator['message_id'] !== null) {
            $headers[] = 'In-Reply-To: ' . $creator['message_id'];
            $headers[] = 'References: ' . $creator['message_id'];
        }
        $sent = slowsunday_send_mail($creator['email'], $subject, $mail['html'], $mail['text'], [
            'fromEmail' => SLOWSUNDAY_REPLY_TO,
            'fromName' => 'Evan',
            'headers' => $headers,
        ]);
    } catch (Throwable $e) {
        error_log('slowsunday: creator ' . $id . ' follow-up threw: ' . $e->getMessage());
    }

    if (!$sent) {
        $pdo->prepare('UPDATE slowsunday_creators SET followed_up_at = NULL WHERE id = ? AND environment = ?')->execute([$id, current_environment()]);
        slowsunday_creator_log($pdo, $id, 'followup_failed');
        return ['ok' => false, 'error' => 'send_failed'];
    }
    // The follow-up has gone, so a failure here keeps followed_up_at, which already stops a second one.
    try {
        $pdo->prepare("UPDATE slowsunday_creators SET status = 'followed_up' WHERE id = ? AND environment = ?")->execute([$id, current_environment()]);
        slowsunday_creator_log($pdo, $id, 'followed_up');
    } catch (Throwable $e) {
        error_log('slowsunday: creator ' . $id . ' was followed up but recording it threw: ' . $e->getMessage());
    }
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
 * Every creator, newest first, with the visits and downloads their link brought.
 */
function slowsunday_creators(PDO $pdo): array
{
    $stmt = $pdo->prepare(
        "SELECT c.*,
            (SELECT COUNT(*) FROM slowsunday_visits v WHERE v.environment = c.environment AND v.landing = 1 AND v.source = CONCAT('creator-', c.id)) AS visits,
            (SELECT COUNT(*) FROM slowsunday_downloads d WHERE d.environment = c.environment AND d.source = CONCAT('creator-', c.id)) AS downloads,
            (SELECT COUNT(*) FROM slowsunday_purchases p WHERE p.environment = c.environment AND p.kind = 'free' AND p.note = CONCAT('giveaway: #', c.id)) AS giveaways
         FROM slowsunday_creators c WHERE c.environment = ? ORDER BY c.id DESC"
    );
    $stmt->execute([current_environment()]);
    $rows = array_map('slowsunday_with_sent_status', $stmt->fetchAll());
    foreach ($rows as &$row) {
        $row['visits'] = (int) $row['visits'];
        $row['downloads'] = (int) $row['downloads'];
        $row['giveaways'] = (int) $row['giveaways'];
        $row['followup_due'] = slowsunday_followup_due($row);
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
