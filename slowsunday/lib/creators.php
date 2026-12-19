<?php
require_once __DIR__ . '/free_copies.php';
require_once __DIR__ . '/giveaway_codes.php';
require_once __DIR__ . '/mail.php';

const SLOWSUNDAY_OUTREACH_CONTEXT = 'slowsunday_outreach';
// The first email promises each creator this many codes to give their viewers.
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
 * Writes the first email and stores it as the draft.
 *
 * @return array{ok:true, subject:string, body:string}|array{ok:false, error:string}
 */
function slowsunday_draft_creator(PDO $pdo, int $id): array
{
    $creator = slowsunday_creator($pdo, $id);
    $game = $creator ? slowsunday_game($creator['game']) : null;
    if ($creator === null || $game === null) {
        return ['ok' => false, 'error' => 'not_found'];
    }
    if ($creator['sent_at'] !== null) {
        return ['ok' => false, 'error' => 'already_sent'];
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
        . 'Start with one line of "Hi", the creator\'s name and a comma, such as "Hi Sam,", then write short paragraphs separated by a blank line. '
        . 'The link is where they download the game, which is free to try. The steps that unlock the full game for free are added under the email, '
        . 'so never write any steps for getting, buying or unlocking it, never mention a cart or checkout, and never say the link unlocks it. '
        . 'Do not sign off, as the email\'s footer carries Evan\'s name. Reply with only JSON of the form {"subject": "...", "body": "..."}.';
    if ($history) {
        $system .= ' State only history given in the facts and never add a historical claim of your own.';
    }
    $giveaway = 'that they also get ' . SLOWSUNDAY_GIVEAWAY_COPIES . ' codes for the game to give away to their viewers, which Evan sends in a separate email, ';
    if ($history) {
        $user = 'Write the first email, under 170 words, offering a free copy of the game. The creator covers Roman history, so lead with the real history the game shows, '
            . 'picking the parts closest to their channel, and suggest one video idea that suits a history channel, such as setting what the game shows beside the history it comes from. '
            . 'Also say, briefly, that they are free to monetise any videos of it, '
            . $giveaway . "and where the press kit is.\n\n$facts";
    } else {
        $user = 'Write the first email, under 150 words, offering a free copy of the game. Also say, briefly, that they are free to monetise any videos of it, '
            . $giveaway . "and where the press kit is.\n\n$facts";
    }

    // A draft that mentions a checkout or "your cart" describes a store the site does not have, so it gets one more try.
    for ($attempt = 1; $attempt <= 2; $attempt++) {
        $result = slowsunday_call_gemini($system, $user);
        if (!isset($result['content'])) {
            return ['ok' => false, 'error' => (string) ($result['error'] ?? 'gemini_failed')];
        }
        $json = trim($result['content']);
        $json = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $json);
        $data = json_decode($json, true);
        $subject = is_array($data) ? trim((string) ($data['subject'] ?? '')) : '';
        $body = is_array($data) ? slowsunday_joined_greeting(slowsunday_without_signoff(trim((string) ($data['body'] ?? '')))) : '';
        if ($subject !== '' && $body !== '' && !preg_match('/\b(?:checkout|your cart)\b/i', $body)) {
            break;
        }
    }
    if ($subject === '' || $body === '' || preg_match('/\b(?:checkout|your cart)\b/i', $body)) {
        return ['ok' => false, 'error' => 'bad_draft'];
    }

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
 * Tops a sent creator up to SLOWSUNDAY_GIVEAWAY_COPIES giveaway copies with new codes for their game.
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
        $made = max(0, SLOWSUNDAY_GIVEAWAY_COPIES - slowsunday_giveaway_copies_given($pdo, $id));
        for ($i = 0; $i < $made; $i++) {
            slowsunday_add_giveaway_code($pdo, $id, $creator['game']);
        }
        $own && $pdo->commit();
    } catch (Throwable $e) {
        $own && $pdo->inTransaction() && $pdo->rollBack();
        throw $e;
    }
    if ($made > 0) {
        slowsunday_creator_log($pdo, $id, 'codes', $made . ' giveaway ' . ($made === 1 ? 'code' : 'codes') . ' made');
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
 * The draft with the steps that unlock the game and the unsubscribe line.
 *
 * @return array{html:string, text:string}
 */
function slowsunday_creator_mail_body(array $creator, array $game, string $body): array
{
    $unsubscribe = slowsunday_unsubscribe_url($creator);
    $pageUrl = $game['page_url'] . '?from=creator-' . $creator['id'];

    $body = slowsunday_joined_greeting(slowsunday_without_signoff($body));
    $steps = slowsunday_unlock_steps($pageUrl, $creator['email'], 'To unlock your free copy:');
    $html = '<p>' . nl2br(slowsunday_h($body)) . '</p>' . $steps['html'];
    $text = $body . "\n" . $steps['text'];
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
        $mail = slowsunday_creator_mail_body($creator, $game, $creator['draft_body']);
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
