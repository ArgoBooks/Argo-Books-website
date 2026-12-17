<?php
require_once __DIR__ . '/../admin_session.php';
require_once __DIR__ . '/../../db_connect.php';
require_once __DIR__ . '/../../slowsunday/lib/games.php';
require_once __DIR__ . '/../../slowsunday/lib/creators.php';
require_once __DIR__ . '/../../slowsunday/lib/free_copies.php';
require_once __DIR__ . '/../../slowsunday/lib/creator_finder.php';

header('Content-Type: application/json');

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$input = is_array($input) ? $input : [];

$csrfSession = $_SESSION['csrf_token'] ?? null;
$csrfRequest = $input['csrf_token'] ?? '';
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$csrfSession || !is_string($csrfRequest) || !hash_equals($csrfSession, $csrfRequest)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid CSRF token']);
    exit;
}

// Released now that auth and CSRF are read, because PHP holds the session lock until the request ends and a slow Gemini or SMTP call would hang every other admin request.
session_write_close();

const SSO_ERRORS = [
    'missing_name' => 'Enter the creator\'s name.',
    'bad_email' => 'That email address is not valid.',
    'unknown_game' => 'Choose one of the four games.',
    'duplicate' => 'A creator with that email is already on the list.',
    'not_found' => 'That creator was not found.',
    'already_sent' => 'The first email has already been sent.',
    'followup_sent' => 'The follow-up has already been sent.',
    'no_draft' => 'There is no draft yet. Write or generate one first.',
    'bad_draft' => 'The draft that came back could not be read. Try Regenerate.',
    'bounced' => 'This address bounced before, so it will not be emailed.',
    'suppressed' => 'This address asked not to be emailed.',
    'not_due' => 'A follow-up can go out a week after the first email.',
    'no_key' => 'Add YOUTUBE_API_KEY to the server\'s .env (read-me/Marketing-agent.md, step 6).',
    'quota' => 'YouTube\'s daily allowance is used up. Try again tomorrow.',
    'refused' => 'YouTube refused the site\'s key.',
    'failed' => 'YouTube did not answer. Try again in a minute.',
    'no_email' => 'Open the channel, copy its email and paste it in first.',
    'send_failed' => 'The email could not be sent. Nothing was recorded, so you can try again.',
];

function sso_reply(bool $success, string $message = '', array $extra = []): never
{
    echo json_encode(['success' => $success, 'message' => $message] + $extra);
    exit;
}

function sso_error(string $code): string
{
    return SSO_ERRORS[$code] ?? ('Something went wrong: ' . $code);
}

function sso_creator_id(array $input): int
{
    return (int) ($input['id'] ?? 0);
}

$action = $_GET['action'] ?? '';

try {
    switch ($action) {
        case 'add':
            $result = slowsunday_add_creator($pdo, [
                'name' => (string) ($input['name'] ?? ''),
                'email' => (string) ($input['email'] ?? ''),
                'channel_url' => (string) ($input['channel_url'] ?? ''),
                'game' => (string) ($input['game'] ?? ''),
                'note' => (string) ($input['note'] ?? ''),
            ]);
            if (!$result['ok']) {
                sso_reply(false, sso_error($result['error']));
            }
            sso_reply(true, 'Creator added.', ['id' => $result['id']]);

        case 'import':
            $csv = (string) ($input['csv'] ?? '');
            if (trim($csv) === '') {
                sso_reply(false, 'Paste a CSV with a header row first.');
            }
            $result = slowsunday_import_creators($pdo, $csv);
            $message = $result['added'] . ' added.';
            foreach ($result['skipped'] as $skip) {
                $message .= ' Line ' . $skip['line'] . ' skipped: ' . sso_error($skip['error']);
            }
            sso_reply($result['added'] > 0 || $result['skipped'] === [], $message, $result);

        case 'draft':
        case 'draft_followup':
            $result = slowsunday_draft_creator($pdo, sso_creator_id($input), $action === 'draft_followup');
            if (!$result['ok']) {
                $known = isset(SSO_ERRORS[$result['error']]);
                sso_reply(false, $known ? sso_error($result['error']) : 'The draft could not be written (' . $result['error'] . '). You can type one by hand.');
            }
            sso_reply(true, 'Draft written.', ['subject' => $result['subject'], 'body' => $result['body']]);

        case 'save_draft':
            $id = sso_creator_id($input);
            $creator = slowsunday_creator($pdo, $id);
            if ($creator === null) {
                sso_reply(false, sso_error('not_found'));
            }
            $subject = trim((string) ($input['subject'] ?? ''));
            $body = trim((string) ($input['body'] ?? ''));
            if ($subject === '' || $body === '') {
                sso_reply(false, 'Both the subject and the message are needed.');
            }
            if (!slowsunday_save_draft($pdo, $id, mb_substr($subject, 0, 255), $body, !empty($input['followup']))) {
                sso_reply(false, 'This email has already been sent, so the draft was not saved.');
            }
            sso_reply(true, 'Draft saved.');

        case 'send':
        case 'send_followup':
            $result = $action === 'send' ? slowsunday_send_creator($pdo, sso_creator_id($input)) : slowsunday_send_followup($pdo, sso_creator_id($input));
            if (!$result['ok']) {
                sso_reply(false, sso_error($result['error']));
            }
            sso_reply(true, $action === 'send' ? 'Sent, and the game is unlocked for them.' : 'Follow-up sent.');

        case 'set_status':
            $id = sso_creator_id($input);
            if (slowsunday_creator($pdo, $id) === null) {
                sso_reply(false, sso_error('not_found'));
            }
            $status = (string) ($input['status'] ?? '');
            if (!in_array($status, ['replied', 'not_interested'], true)) {
                sso_reply(false, 'Choose Replied or Not interested.');
            }
            slowsunday_set_creator_status($pdo, $id, $status);
            sso_reply(true, 'Status updated.');

        case 'log':
            sso_reply(true, '', ['entries' => slowsunday_creator_log_entries($pdo, sso_creator_id($input))]);

        case 'give':
            $email = (string) ($input['email'] ?? '');
            $games = array_values(array_unique(array_filter((array) ($input['games'] ?? []), fn ($g) => slowsunday_game($g) !== null)));
            if ($games === []) {
                sso_reply(false, 'Tick at least one game.');
            }
            $given = [];
            $owned = [];
            foreach ($games as $gameId) {
                $outcome = slowsunday_give_free_copy($pdo, $email, $gameId, (string) ($input['note'] ?? ''), 'hand');
                if ($outcome === 'bad_email') {
                    sso_reply(false, sso_error('bad_email'));
                }
                if ($outcome === 'given') {
                    $given[] = $gameId;
                } else {
                    $owned[] = $gameId;
                }
            }
            $names = fn (array $ids) => implode(', ', array_map(fn ($g) => slowsunday_game($g)['name'], $ids));
            $message = $given ? 'Gave ' . $names($given) . '.' : 'Nothing new to give.';
            if ($given && !slowsunday_send_free_copies($email, $given)) {
                $message .= ' The email could not be sent, but the copies are unlocked.';
            }
            if ($owned) {
                $message .= ' They already owned ' . $names($owned) . '.';
            }
            sso_reply($given !== [], $message);

        case 'revoke':
            if (!slowsunday_revoke_free_copy($pdo, (int) ($input['id'] ?? 0))) {
                sso_reply(false, 'That free copy was not found.');
            }
            sso_reply(true, 'Free copy revoked.');

        case 'find':
            $result = slowsunday_find_creators($pdo, (string) ($input['game'] ?? ''));
            if (!$result['ok']) {
                sso_reply(false, sso_error($result['error']));
            }
            sso_reply(true, 'Found ' . $result['found'] . ($result['found'] === 1 ? ' new channel. ' : ' new channels. ') . $result['skipped'] . ' skipped.', $result);

        case 'hide_candidate':
            if (!slowsunday_hide_candidate($pdo, sso_creator_id($input))) {
                sso_reply(false, sso_error('not_found'));
            }
            sso_reply(true, 'Channel hidden.');

        case 'add_candidate':
            $result = slowsunday_add_candidate($pdo, sso_creator_id($input), (string) ($input['email'] ?? ''));
            if (!$result['ok']) {
                sso_reply(false, sso_error(!empty($result['no_email']) ? 'no_email' : $result['error']));
            }
            sso_reply(true, 'Creator added.', ['id' => $result['id']]);

        default:
            http_response_code(400);
            sso_reply(false, 'Unknown action.');
    }
} catch (Throwable $e) {
    error_log('admin slowsunday-outreach ' . $action . ': ' . $e->getMessage());
    http_response_code(500);
    sso_reply(false, 'Something went wrong. Check the server log.');
}
