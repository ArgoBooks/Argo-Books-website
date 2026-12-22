<?php
/**
 * The marketing agent's page: what is waiting for approval, the switches and limits, the
 * platform sign-ins, and the record of what the agent has done and concluded.
 *
 * The rules themselves are in api/agent/. This page only shows them and takes decisions.
 */
require_once __DIR__ . '/../admin_session.php';
require_once __DIR__ . '/../../db_connect.php';
require_once __DIR__ . '/../../email_sender.php';
require_once __DIR__ . '/../../api/agent/actions.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: ../login.php');
    exit;
}
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

const AGENT_SWITCHES = ['enabled', 'posting_enabled', 'outreach_enabled', 'replies_enabled', 'approve_posts', 'approve_emails'];
const AGENT_LIMITS = [
    'runs_per_day' => 'Runs a day', 'calls_per_run' => 'Requests a run', 'posts_per_day' => 'Posts a day, each platform',
    'emails_per_day' => 'New outreach emails a day', 'links_per_day' => 'New links a day', 'research_per_day' => 'Research questions a day',
    'replies_per_day' => 'Reddit replies a day', 'reddit_reads_per_day' => 'Reddit searches and reads a day',
    'youtube_replies_per_day' => 'YouTube replies a day', 'youtube_reads_per_day' => 'YouTube searches and reads a day',
];
const AGENT_TABS = [
    'waiting' => 'Waiting', 'switches' => 'Switches', 'setup' => 'Setup', 'limits' => 'Limits', 'notes' => 'Notes',
    'runs' => 'Runs', 'decided' => 'Decided', 'journal' => 'Journal', 'actions' => 'Record',
];
// The Waiting tab has a tab of its own for each of these, with the id "waiting-<key>".
const AGENT_WAITING_KINDS = ['email' => 'Emails', 'youtube' => 'YouTube replies', 'reddit' => 'Reddit replies', 'post' => 'Posts'];
// Send all pauses a random number of seconds in this range between emails, so they don't leave as one burst.
const AGENT_SEND_ALL_GAP = [15, 30];

/** Which Waiting tab a proposal belongs on. */
function agent_waiting_kind(array $row): string
{
    return match ($row['kind']) {
        'reply' => $row['platform'] === 'youtube' ? 'youtube' : 'reddit',
        'post' => 'post',
        default => 'email',
    };
}

/** True for a tab name the page can open: a main tab, or one of the Waiting tab's own tabs. */
function agent_known_tab(string $tab): bool
{
    return isset(AGENT_TABS[$tab]) || (str_starts_with($tab, 'waiting-') && isset(AGENT_WAITING_KINDS[substr($tab, 8)]));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Send all posts each email in the background and reads the outcome as JSON instead of following a redirect.
    $answerJson = ($_POST['ajax'] ?? '') === '1';
    if (!hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        if ($answerJson) {
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'send' => null, 'expired' => true, 'message' => 'Your session expired. Reload the page and try again.']);
            exit;
        }
        $_SESSION['agent_message'] = ['error', 'Your session expired. Reload the page and try again.'];
        header('Location: index.php');
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');
    $message = ['success', 'Saved.'];
    $send = null;
    try {
        if ($action === 'switch' && in_array($_POST['key'] ?? '', AGENT_SWITCHES, true)) {
            agent_setting_set($pdo, $_POST['key'], ($_POST['value'] ?? '') === '1' ? '1' : '0');
        } elseif ($action === 'limits') {
            foreach (array_keys(AGENT_LIMITS) as $key) {
                if (isset($_POST[$key]) && ctype_digit((string) $_POST[$key])) {
                    agent_setting_set($pdo, $key, (string) min(1000, (int) $_POST[$key]));
                }
            }
        } elseif ($action === 'decide') {
            // Approving publishes a post or sends an email through another server, so give the request room.
            @set_time_limit(120);
            $status = agent_decide(
                $pdo,
                (int) ($_POST['id'] ?? 0),
                ($_POST['decision'] ?? '') === 'approve',
                array_intersect_key($_POST, array_flip(['text', 'subject', 'body'])),
                (string) ($_POST['note'] ?? '')
            );
            $decided = $pdo->prepare('SELECT kind, result FROM agent_proposals WHERE id = ?');
            $decided->execute([(int) ($_POST['id'] ?? 0)]);
            $decided = $decided->fetch() ?: ['kind' => '', 'result' => null];
            $outcome = json_decode((string) $decided['result'], true) ?: [];
            $send = $outcome['send'] ?? '';
            $done = match (true) {
                $decided['kind'] === 'reply' => ['success', 'Marked as posted. The agent sees it on its next run.'],
                $decided['kind'] !== 'email' => ['success', 'Approved and published.'],
                $send === 'sent' => ['success', 'Approved and sent.'],
                $send === 'outreach_off' => ['error', 'Approved, but it cannot go out: outreach is switched off in Admin, Outreach, Settings.'],
                $send === 'daily_limit' => ['success', "Approved. Today's outreach limit is used up, so it goes out with the next outreach send, at 8:00 AM."],
                $send === 'smtp_failed' => ['error', 'Approved, but the email could not be sent just now. The outreach send at 8:00 AM tries again.'],
                default => ['error', 'Approved, but it was not sent (' . $send . '). The lead\'s history on the Outreach page says why.'],
            };
            $message = match ($status) {
                'done' => $done,
                'rejected' => ['success', ($decided['kind'] === 'reply' ? 'Skipped.' : 'Rejected.') . ' The agent will be told why on its next run.'],
                default => ['error', 'Approved, but it could not be carried out. ' . (($outcome['error'] ?? '') ?: 'The reason is on the Decided tab.')],
            };
        } elseif ($action === 'note') {
            agent_note_save($pdo, (string) ($_POST['name'] ?? ''), (string) ($_POST['body'] ?? ''), true);
        } elseif ($action === 'disconnect' && ($_POST['platform'] ?? '') === 'linkedin') {
            agent_forget_connection($pdo, $_POST['platform']);
            $message = ['success', ucfirst($_POST['platform']) . ' disconnected.'];
        }
    } catch (AgentRefused $e) {
        $message = ['error', $e->getMessage()];
    }

    if ($answerJson) {
        header('Content-Type: application/json');
        echo json_encode(['ok' => $message[0] === 'success', 'send' => $send, 'message' => $message[1]]);
        exit;
    }
    $_SESSION['agent_message'] = $message;
    $tab = (string) ($_POST['tab'] ?? '');
    header('Location: index.php' . (agent_known_tab($tab) ? '?tab=' . $tab : ''));
    exit;
}

$env = current_environment();
$fetch = function (string $sql, array $params = []) use ($pdo) {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
};

$pending = $fetch("SELECT * FROM agent_proposals WHERE environment = ? AND status = 'pending' ORDER BY id", [$env]);
$decided = $fetch("SELECT * FROM agent_proposals WHERE environment = ? AND status != 'pending' ORDER BY id DESC LIMIT 25", [$env]);
$runs = $fetch('SELECT * FROM agent_runs WHERE environment = ? ORDER BY id DESC LIMIT 14', [$env]);
$actions = $fetch('SELECT * FROM agent_actions WHERE environment = ? ORDER BY id DESC LIMIT 60', [$env]);
$journal = $fetch('SELECT * FROM agent_journal WHERE environment = ? ORDER BY id DESC LIMIT 40', [$env]);
$notes = agent_notes($pdo);
$connections = agent_connections($pdo);

$ownerNote = '';
foreach ($notes as $i => $note) {
    if ($note['name'] === AGENT_OWNER_NOTE) {
        $ownerNote = $note['body'];
        unset($notes[$i]);
    }
}

$configured = [
    'Token for the agent (AGENT_API_TOKEN in .env, 32 characters or more)' => strlen($_ENV['AGENT_API_TOKEN'] ?? '') >= 32,
    'Read-only database user (AGENT_DB_USER in .env), for SQL' => ($_ENV['AGENT_DB_USER'] ?? '') !== '',
    'Gemini key (GEMINI_API_KEY in .env), for research' => ($_ENV['GEMINI_API_KEY'] ?? '') !== '',    'Outreach sending (the switch in Admin, Outreach, Settings). Approved emails wait while it is off' => agent_outreach_sending($pdo),
    'Playbook (api/agent/playbook.md)' => trim(agent_playbook()) !== '',
    'Facts file (api/agent/facts.md)' => trim(agent_facts()) !== '',
];

$requestedTab = (string) ($_GET['tab'] ?? '');
$activeTab = isset(AGENT_TABS[$requestedTab]) ? $requestedTab : 'waiting';

$waiting = [];
foreach ($pending as $row) {
    $waiting[agent_waiting_kind($row)][] = $row;
}
$waiting = array_filter(array_replace(array_fill_keys(array_keys(AGENT_WAITING_KINDS), []), $waiting));
$requestedKind = str_starts_with($requestedTab, 'waiting-') ? substr($requestedTab, 8) : '';
$activeKind = isset($waiting[$requestedKind]) ? $requestedKind : (array_key_first($waiting) ?? '');

$sendAllBlocked = match (true) {
    !agent_may_touch_outreach() => 'Emails go out only from the live site, because this one shares the outreach list with it.',
    !agent_outreach_sending($pdo) => 'Outreach sending is switched off in Admin, Outreach, Settings, so nothing can go out.',
    default => '',
};
$sendsLeftToday = max(0, outreach_daily_send_limit() - outreach_sent_today($pdo));

$page_title = 'Marketing Agent';
$page_description = 'Approve what the agent wants to send, and see what it has done.';
include __DIR__ . '/../admin_header.php';

$h = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$csrf = '<input type="hidden" name="csrf_token" value="' . $h($_SESSION['csrf_token']) . '">';

/** One on/off pair of buttons for a setting. */
$toggle = function (string $key, string $onTitle, string $onDesc, string $offTitle, string $offDesc) use ($pdo, $csrf, $h) {
    $on = agent_on($pdo, $key);
    $button = fn (string $value, bool $active, string $title, string $desc) =>
        '<form method="POST" style="display:contents;">' . $csrf
        . '<input type="hidden" name="action" value="switch"><input type="hidden" name="key" value="' . $h($key) . '">'
        . '<input type="hidden" name="value" value="' . $value . '"><input type="hidden" name="tab" value="switches">'
        . '<button type="submit" class="segmented-option ' . ($active ? 'active' : '') . '">'
        . '<span class="segmented-title">' . $h($title) . '</span><span class="segmented-desc">' . $h($desc) . '</span></button></form>';
    return '<div class="segmented-toggle" style="margin-bottom:12px;">' . $button('1', $on, $onTitle, $onDesc) . $button('0', !$on, $offTitle, $offDesc) . '</div>';
};

/** How many rows a text box needs to show its text without scrolling, within reason. */
$rows = fn (?string $text, int $least = 6) => max($least, min(28, substr_count(wordwrap((string) $text, 100, "\n", true), "\n") + 2));
?>

<link rel="stylesheet" href="../outreach/style.css">
<style>
    .agent-card { border: 1px solid var(--gray-border); border-radius: 8px; padding: 14px 16px; margin-bottom: 14px; }
    .agent-card textarea, .agent-note textarea { width: 100%; min-height: 140px; resize: vertical; box-sizing: border-box; font: inherit; padding: 8px; border: 1px solid var(--gray-border); border-radius: 6px; background: transparent; color: inherit; }
    .agent-card textarea.agent-fit { min-height: 0; overflow-y: hidden; }
    .agent-card input[type=text] { width: 100%; padding: 8px; border: 1px solid var(--gray-border); border-radius: 6px; background: transparent; color: inherit; }
    .agent-limits { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 12px 16px; align-items: end; }
    .agent-log { max-height: 70vh; overflow-y: auto; }
    details.agent-card > summary { cursor: pointer; }
    details.agent-card[open] > summary { margin-bottom: 8px; }
    .agent-meta { font-size: 12px; opacity: .75; margin: 6px 0; }
    .agent-row { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; margin-top: 10px; }
    .agent-pre { white-space: pre-wrap; margin: 4px 0 0; }
    .agent-ok { color: var(--green-600); } .agent-bad { color: var(--red); }
    .agent-quote { margin: 8px 0; padding: 8px 12px; border-left: 3px solid var(--gray-border); white-space: normal; }
    .agent-kinds { justify-content: flex-start; margin-bottom: 16px; }
    .agent-kinds .section-tab { padding: 8px 16px; font-size: .95rem; }
    .agent-card.agent-sent { opacity: .6; }
</style>

<div class="section-tabs">
<?php foreach (AGENT_TABS as $tab => $label): ?>
    <button class="section-tab<?= $tab === $activeTab ? ' active' : '' ?>" data-tab="<?= $tab ?>"><?= $h($label) ?><?= $tab === 'waiting' ? ' (' . count($pending) . ')' : '' ?></button>
<?php endforeach; ?>
</div>

<?php if (!empty($_SESSION['agent_message'])): [$type, $text] = $_SESSION['agent_message']; unset($_SESSION['agent_message']); ?>
    <div class="panel"><div class="panel-content <?= $type === 'error' ? 'agent-bad' : 'agent-ok' ?>"><?= $h($text) ?></div></div>
<?php endif; ?>

<div id="waiting" class="tab-content<?= $activeTab === 'waiting' ? ' active' : '' ?>"><div class="panel">
    <div class="panel-header"><h2>Waiting for you (<?= count($pending) ?>)</h2></div>
    <div class="panel-content">
        <?php if (!$pending): ?>
            <p class="hint" style="margin:0;">Nothing is waiting. Posts and emails the agent writes appear here while approval is on, and so does every Reddit and YouTube reply, since you post those yourself.</p>
        <?php else: ?>
        <div class="section-tabs agent-kinds">
            <?php foreach ($waiting as $kind => $rowsOfKind): ?>
                <button class="section-tab<?= $kind === $activeKind ? ' active' : '' ?>" data-tab="waiting-<?= $kind ?>"><?= $h(AGENT_WAITING_KINDS[$kind]) ?> (<?= count($rowsOfKind) ?>)</button>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <?php foreach ($waiting as $kind => $rowsOfKind): ?>
        <div id="waiting-<?= $kind ?>" class="tab-content<?= $kind === $activeKind ? ' active' : '' ?>">
        <?php if ($kind === 'email'): ?>
            <div class="agent-card agent-send-all">
                <?php if ($sendAllBlocked !== ''): ?>
                    <span class="agent-bad"><?= $h($sendAllBlocked) ?></span>
                <?php else: ?>
                    <div class="agent-row" style="margin-top:0;">
                        <button type="button" class="btn btn-blue" data-send-all data-gap-min="<?= AGENT_SEND_ALL_GAP[0] ?>" data-gap-max="<?= AGENT_SEND_ALL_GAP[1] ?>">Send all (<?= count($rowsOfKind) ?>)</button>
                        <button type="button" class="btn btn-neutral" data-send-all-stop style="display:none;">Stop</button>
                        <span class="agent-meta" style="margin:0;" data-send-all-status>
                            Sends each email as it stands here, your edits included, <?= AGENT_SEND_ALL_GAP[0] ?> to <?= AGENT_SEND_ALL_GAP[1] ?> seconds apart. Keep this page open until it finishes.
                            <?= $sendsLeftToday < count($rowsOfKind) ? $h("Today's limit leaves room for {$sendsLeftToday}; the rest are approved and go out at 8:00 AM.") : '' ?>
                        </span>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <?php foreach ($rowsOfKind as $row): $p = json_decode((string) $row['payload'], true) ?: []; ?>
            <form method="POST" class="agent-card"<?= $kind === 'email' ? ' data-email-card' : '' ?>>
                <?= $csrf ?>
                <input type="hidden" name="action" value="decide">
                <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                <input type="hidden" name="tab" value="waiting-<?= $kind ?>">
                <?php if ($row['kind'] === 'post'): ?>
                    <strong>Post on <?= $h(ucfirst((string) $row['platform'])) ?></strong>
                    <div class="agent-meta"><?= $h($p['about'] ?? '') ?> &middot; link: <?= $h(($p['link'] ?? '') ?: 'none') ?> &middot; limit <?= (int) (AGENT_PLATFORM_LIMITS[$row['platform']] ?? 0) ?> characters</div>
                    <textarea name="text" class="agent-fit" rows="<?= $rows($p['text'] ?? '', 1) ?>"><?= $h($p['text'] ?? '') ?></textarea>
                <?php elseif ($row['kind'] === 'reply'): $youtube = $row['platform'] === 'youtube'; ?>
                    <?php if ($youtube): ?>
                        <strong>YouTube reply on <?= $h($p['channel'] ?? '') ?>'s video</strong>
                    <?php else: ?>
                        <strong>Reddit reply in r/<?= $h($p['subreddit'] ?? '') ?></strong>
                    <?php endif; ?>
                    <div class="agent-meta"><a href="<?= $h($p['thread_url'] ?? '') ?>" target="_blank" rel="noopener noreferrer"><?= $h($p['thread_title'] ?? '') ?></a></div>
                    <?php if ($youtube): ?>
                        <blockquote class="agent-quote"><strong><?= $h($p['comment_author'] ?? '') ?></strong> <span class="agent-meta"><?= $h(substr((string) ($p['comment_posted'] ?? ''), 0, 10)) ?></span><br><?= nl2br($h($p['comment_text'] ?? '')) ?></blockquote>
                    <?php endif; ?>
                    <div class="agent-meta">Why this <?= $youtube ? 'comment' : 'thread' ?>: <?= $h($p['why'] ?? '') ?></div>
                    <textarea name="text" class="agent-fit" rows="<?= $rows($p['text'] ?? '', 1) ?>"><?= $h($p['text'] ?? '') ?></textarea>
                    <div class="agent-row" style="margin-top:6px;">
                        <a class="btn btn-small btn-neutral" href="<?= $h($p['thread_url'] ?? '') ?>" target="_blank" rel="noopener noreferrer"><?= $youtube ? 'Open comment' : 'Open thread' ?></a>
                        <button type="button" class="btn btn-small btn-neutral" data-copy-reply>Copy reply</button>
                        <span class="agent-meta" style="margin:0;">Edit it here first if you change anything, so the agent learns from it.</span>
                    </div>
                <?php else: ?>
                    <strong>Email to <?= $h($p['business_name'] ?? '') ?></strong> &lt;<?= $h($p['email'] ?? '') ?>&gt;
                    <div class="agent-meta">
                        <?= $h(trim(($p['category'] ?? '') . ' ' . ($p['city'] ?? '') . ' ' . ($p['country'] ?? ''))) ?>
                        &middot; address read from <a href="<?= $h($p['found_on'] ?? '') ?>" target="_blank" rel="noopener noreferrer"><?= $h($p['found_on'] ?? '') ?></a>
                    </div>
                    <div class="agent-meta">Why this business: <?= $h($p['why'] ?? '') ?></div>
                    <input type="text" name="subject" value="<?= $h($p['subject'] ?? '') ?>">
                    <textarea name="body" class="agent-fit" rows="<?= $rows($p['body'] ?? '', 1) ?>" style="margin-top:8px;"><?= $h($p['body'] ?? '') ?></textarea>
                <?php endif; ?>
                <div class="agent-meta">Where its claims come from: <?= $h(implode(' | ', $p['sources'] ?? [])) ?></div>
                <div class="agent-row">
                    <input type="text" name="note" placeholder="A line for the agent: why you changed or rejected it (optional)" style="flex:1; min-width:240px;">
                    <?php if ($row['kind'] === 'reply'): ?>
                        <button type="submit" name="decision" value="approve" class="btn btn-blue">I posted it</button>
                        <button type="submit" name="decision" value="reject" class="btn btn-neutral">Skip</button>
                    <?php else: ?>
                        <button type="submit" name="decision" value="approve" class="btn btn-blue">Approve</button>
                        <button type="submit" name="decision" value="reject" class="btn btn-neutral">Reject</button>
                    <?php endif; ?>
                </div>
            </form>
        <?php endforeach; ?>
        </div>
        <?php endforeach; ?>
    </div>
</div></div>

<div id="switches" class="tab-content<?= $activeTab === 'switches' ? ' active' : '' ?>"><div class="panel">
    <div class="panel-header"><h2>Switches</h2></div>
    <div class="panel-content">
        <?= $toggle('enabled', 'Agent on', 'It can start a run and read.', 'Agent off', 'Every request is refused. Nothing runs.') ?>
        <?= $toggle('posting_enabled', 'Posting on', 'It may write posts for the connected platforms.', 'Posting off', 'It cannot propose or publish a post.') ?>
        <?= $toggle('outreach_enabled', 'Outreach on', 'It may find businesses and write them emails.', 'Outreach off', 'It cannot propose an email or write a follow-up.') ?>
        <?= $toggle('replies_enabled', 'Replies on', 'It may find questions on Reddit and YouTube and draft replies for you to post.', 'Replies off', 'It cannot read Reddit or YouTube or draft a reply.') ?>
        <?= $toggle('approve_posts', 'Posts wait for approval', 'Each post sits above until you approve it.', 'Posts go out automatically', 'A post is published as soon as the agent writes it.') ?>
        <?= $toggle('approve_emails', 'Emails wait for approval', 'Each email sits above until you approve it. Follow-ups wait in Outreach, Follow-ups.', 'Emails go out automatically', 'An email is sent as soon as the agent writes it.') ?>
    </div>
</div></div>

<div id="setup" class="tab-content<?= $activeTab === 'setup' ? ' active' : '' ?>"><div class="panel">
    <div class="panel-header"><h2>Setup</h2></div>
    <div class="panel-content">
        <?php foreach ($configured as $what => $ok): ?>
            <div><span class="<?= $ok ? 'agent-ok' : 'agent-bad' ?>"><?= $ok ? 'Ready' : 'Missing' ?></span> &middot; <?= $h($what) ?></div>
        <?php endforeach; ?>
        <h3 style="margin:16px 0 6px;">Platforms</h3>
        <?php foreach ($connections as $platform => $c): ?>
            <div class="agent-row" style="margin-top:4px;">
                <span class="<?= $c['connected'] ? 'agent-ok' : 'agent-bad' ?>"><?= $c['connected'] ? 'Connected' : 'Not connected' ?></span>
                <strong><?= $h(ucfirst($platform)) ?></strong>
                <span class="agent-meta" style="margin:0;">
                    <?= $h($c['detail']) ?><?= $c['expires_at'] ? ', sign-in good until ' . $h(date('F j, Y', $c['expires_at'])) : '' ?>
                </span>
                <?php if ($platform !== 'bluesky'): ?>
                    <a class="btn btn-small btn-blue" href="connect.php?platform=<?= $h($platform) ?>"><?= $c['expires_at'] ? 'Connect again' : 'Connect' ?></a>
                    <?php if ($c['expires_at']): ?>
                        <form method="POST" style="display:inline;"><?= $csrf ?>
                            <input type="hidden" name="action" value="disconnect"><input type="hidden" name="platform" value="<?= $h($platform) ?>">
                            <input type="hidden" name="tab" value="setup">
                            <button type="submit" class="btn btn-small btn-neutral">Disconnect</button>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
        <div class="agent-row" style="margin-top:4px;">
            <span class="agent-ok">Nothing to connect</span>
            <strong>Reddit</strong>
            <span class="agent-meta" style="margin:0;">The agent reads Reddit's public feeds and drafts replies; you post each one yourself. Switch replies on under Switches.</span>
        </div>
        <?php $youtubeReady = ($_ENV['YOUTUBE_API_KEY'] ?? '') !== ''; ?>
        <div class="agent-row" style="margin-top:4px;">
            <span class="<?= $youtubeReady ? 'agent-ok' : 'agent-bad' ?>"><?= $youtubeReady ? 'Ready' : 'Needs a key' ?></span>
            <strong>YouTube</strong>
            <span class="agent-meta" style="margin:0;"><?= $youtubeReady
                ? 'The agent reads comments through the YouTube Data API and drafts replies; you post each one yourself.'
                : 'Add YOUTUBE_API_KEY to .env. read-me/Marketing-agent.md says how to get one; it is free.' ?></span>
        </div>
    </div>
</div></div>

<div id="limits" class="tab-content<?= $activeTab === 'limits' ? ' active' : '' ?>"><div class="panel">
    <div class="panel-header"><h2>Limits</h2></div>
    <div class="panel-content">
        <form method="POST">
            <?= $csrf ?><input type="hidden" name="action" value="limits"><input type="hidden" name="tab" value="limits">
            <div class="agent-limits">
            <?php foreach (AGENT_LIMITS as $key => $label): ?>
                <div class="form-group" style="margin:0;">
                    <label for="lim-<?= $h($key) ?>"><?= $h($label) ?></label>
                    <input type="number" min="0" max="1000" id="lim-<?= $h($key) ?>" name="<?= $h($key) ?>" value="<?= agent_limit($pdo, $key) ?>">
                </div>
            <?php endforeach; ?>
            </div>
            <div class="agent-row"><button type="submit" class="btn btn-blue">Save</button></div>
        </form>
    </div>
</div></div>

<div id="notes" class="tab-content<?= $activeTab === 'notes' ? ' active' : '' ?>"><div class="panel agent-note">
    <div class="panel-header"><h2>Notes</h2></div>
    <div class="panel-content">
        <form method="POST">
            <?= $csrf ?><input type="hidden" name="action" value="note"><input type="hidden" name="name" value="<?= $h(AGENT_OWNER_NOTE) ?>">
            <input type="hidden" name="tab" value="notes">
            <strong>Your note to the agent</strong>
            <p class="hint" style="margin:4px 0 8px;">It reads this at the start of every run and cannot change it. Use it to steer: who to go after, what to stop doing, what you liked.</p>
            <textarea name="body" rows="<?= $rows($ownerNote) ?>"><?= $h($ownerNote) ?></textarea>
            <div class="agent-row"><button type="submit" class="btn btn-blue">Save</button></div>
        </form>
        <h3 style="margin:18px 0 6px;">The agent's own notes (<?= count($notes) ?>)</h3>
        <p class="hint" style="margin:0 0 8px;">What it has decided is worth remembering. Correct anything that is wrong. Emptying a note and saving deletes it.</p>
        <?php foreach ($notes as $note): ?>
            <form method="POST" style="margin-bottom:14px;">
                <?= $csrf ?><input type="hidden" name="action" value="note"><input type="hidden" name="name" value="<?= $h($note['name']) ?>">
                <input type="hidden" name="tab" value="notes">
                <strong><?= $h($note['name']) ?></strong> <span class="agent-meta">updated <?= $h($note['updated_at']) ?></span>
                <textarea name="body" rows="<?= $rows($note['body']) ?>"><?= $h($note['body']) ?></textarea>
                <div class="agent-row"><button type="submit" class="btn btn-small btn-blue">Save</button></div>
            </form>
        <?php endforeach; ?>
    </div>
</div></div>

<div id="runs" class="tab-content<?= $activeTab === 'runs' ? ' active' : '' ?>"><div class="panel">
    <div class="panel-header"><h2>Recent runs</h2></div>
    <div class="panel-content agent-log">
        <?php if (!$runs): ?><p class="hint" style="margin:0;">It has not run yet.</p><?php endif; ?>
        <?php foreach ($runs as $i => $run): ?>
            <details class="agent-card"<?= $i === 0 ? ' open' : '' ?>>
                <summary>
                    <strong><?= $h($run['started_at']) ?></strong>
                    <span class="agent-meta">
                        <?= $run['finished_at'] ? 'finished' : 'did not finish' ?> &middot; <?= (int) $run['api_calls'] ?> requests
                        &middot; <?= $run['emailed_at'] ? 'update emailed' : 'no update emailed' ?>
                    </span>
                </summary>
                <p class="agent-pre"><?= $h($run['summary'] ?: 'No summary.') ?></p>
            </details>
        <?php endforeach; ?>
    </div>
</div></div>

<div id="decided" class="tab-content<?= $activeTab === 'decided' ? ' active' : '' ?>"><div class="panel">
    <div class="panel-header"><h2>Posts, emails and replies already decided</h2></div>
    <div class="panel-content">
        <div class="leads-table-wrapper agent-log"><table class="data-table">
            <thead><tr><th>When</th><th>What</th><th>Outcome</th><th>Text</th><th>Result</th></tr></thead>
            <tbody>
            <?php foreach ($decided as $row): $p = json_decode((string) $row['payload'], true) ?: []; ?>
                <tr>
                    <td><?= $h($row['decided_at'] ?? $row['created_at']) ?></td>
                    <td><?= match ($row['kind']) {
                        'post' => 'Post, ' . $h($row['platform']),
                        'reply' => $row['platform'] === 'youtube'
                            ? 'YouTube reply, <a href="' . $h($p['thread_url'] ?? '') . '" target="_blank" rel="noopener noreferrer">' . $h($p['channel'] ?? 'comment') . '</a>'
                            : 'Reddit reply, <a href="' . $h($p['thread_url'] ?? '') . '" target="_blank" rel="noopener noreferrer">r/' . $h($p['subreddit'] ?? '') . '</a>',
                        default => 'Email to ' . $h($p['business_name'] ?? ''),
                    } ?></td>
                    <td class="<?= $row['status'] === 'done' ? 'agent-ok' : ($row['status'] === 'failed' ? 'agent-bad' : '') ?>">
                        <?= $h($row['status']) ?><?= $row['edited'] ? ', you edited it' : '' ?><?= $row['owner_note'] ? ': ' . $h($row['owner_note']) : '' ?>
                    </td>
                    <td><?= $h(mb_substr((string) ($p['text'] ?? $p['subject'] ?? ''), 0, 140)) ?></td>
                    <td class="agent-meta"><?= $h(mb_substr((string) $row['result'], 0, 200)) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </div>
</div></div>

<div id="journal" class="tab-content<?= $activeTab === 'journal' ? ' active' : '' ?>"><div class="panel">
    <div class="panel-header"><h2>Journal</h2></div>
    <div class="panel-content agent-log">
        <?php if (!$journal): ?><p class="hint" style="margin:0;">Empty so far.</p><?php endif; ?>
        <?php foreach ($journal as $entry): ?>
            <details class="agent-card">
                <summary>
                    <strong><?= $h($entry['title']) ?></strong>
                    <span class="agent-meta"><?= $h($entry['kind']) ?><?= $entry['experiment_key'] ? ' &middot; ' . $h($entry['experiment_key']) : '' ?> &middot; <?= $h($entry['created_at']) ?></span>
                </summary>
                <p class="agent-pre"><?= $h($entry['body']) ?></p>
            </details>
        <?php endforeach; ?>
    </div>
</div></div>

<div id="actions" class="tab-content<?= $activeTab === 'actions' ? ' active' : '' ?>"><div class="panel">
    <div class="panel-header"><h2>The site's record of what it did</h2></div>
    <div class="panel-content">
        <div class="leads-table-wrapper agent-log"><table class="data-table">
            <thead><tr><th>When</th><th>Run</th><th>Action</th><th>Status</th><th>Detail</th></tr></thead>
            <tbody>
            <?php foreach ($actions as $action): ?>
                <tr>
                    <td><?= $h($action['created_at']) ?></td>
                    <td><?= $h($action['run_id']) ?></td>
                    <td><?= $h($action['action']) ?></td>
                    <td class="<?= $action['status'] === 'ok' ? 'agent-ok' : 'agent-bad' ?>"><?= $h($action['status']) ?></td>
                    <td class="agent-meta"><?= $h(mb_substr((string) $action['detail'], 0, 260)) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </div>
</div></div>

<script>
    document.querySelectorAll('[data-copy-reply]').forEach(function (button) {
        button.addEventListener('click', function () {
            const text = button.closest('form').querySelector('textarea[name="text"]').value;
            navigator.clipboard.writeText(text).then(function () {
                button.textContent = 'Copied';
                setTimeout(function () { button.textContent = 'Copy reply'; }, 1500);
            });
        });
    });

    // Each draft's box is exactly as tall as its text, so a short draft has no empty space under it.
    function fitDraftBoxes() {
        document.querySelectorAll('textarea.agent-fit').forEach(function (box) {
            if (box.offsetParent === null) return;
            box.style.height = '0';
            box.style.height = (box.scrollHeight + box.offsetHeight - box.clientHeight) + 'px';
        });
    }
    document.querySelectorAll('textarea.agent-fit').forEach(function (box) {
        box.addEventListener('input', fitDraftBoxes);
    });
    document.querySelectorAll('.section-tab').forEach(function (tab) {
        tab.addEventListener('click', function () { setTimeout(fitDraftBoxes, 0); });
    });
    window.addEventListener('resize', fitDraftBoxes);
    fitDraftBoxes();

    // Send all approves the waiting emails one at a time and pauses a random few seconds after each one that goes out.
    (function () {
        const start = document.querySelector('[data-send-all]');
        if (!start) return;
        const stop = document.querySelector('[data-send-all-stop]');
        const status = document.querySelector('[data-send-all-status]');
        const gapMin = Number(start.dataset.gapMin);
        const gapMax = Number(start.dataset.gapMax);
        let stopping = false;
        let running = false;

        // A reload would end the sending, so while it runs every other decision on the page goes out in the background.
        document.querySelectorAll('form.agent-card').forEach(function (form) {
            form.addEventListener('submit', async function (e) {
                if (!running) return;
                e.preventDefault();
                const data = new FormData(form, e.submitter);
                data.set('ajax', '1');
                form.querySelectorAll('button').forEach(function (b) { b.disabled = true; });
                try {
                    const response = await fetch('index.php', { method: 'POST', body: data, credentials: 'same-origin' });
                    markDone(form, await response.json());
                } catch (err) {
                    markDone(form, { ok: false, message: 'The site did not answer. Reload the page once the sending finishes to see where it got to.' });
                }
            });
        });

        window.addEventListener('beforeunload', function (e) {
            if (running) e.preventDefault();
        });

        function tally(counts) {
            const parts = [counts.sent + ' sent'];
            if (counts.queued) parts.push(counts.queued + ' approved for the 8:00 AM send');
            if (counts.failed) parts.push(counts.failed + ' not sent, see the note on each');
            return parts.join(', ') + '.';
        }

        function pause(seconds, before) {
            return new Promise(function (resolve) {
                let left = seconds;
                (function tick() {
                    if (stopping || left <= 0) { resolve(); return; }
                    status.textContent = before + ' Next one in ' + left + ' s.';
                    left--;
                    setTimeout(tick, 1000);
                })();
            });
        }

        function markDone(card, result) {
            card.removeAttribute('data-email-card');
            card.classList.add('agent-sent');
            card.querySelectorAll('input, textarea, button').forEach(function (el) { el.disabled = true; });
            const line = document.createElement('div');
            line.className = 'agent-meta ' + (result.ok ? 'agent-ok' : 'agent-bad');
            line.textContent = result.message;
            card.prepend(line);
        }

        stop.addEventListener('click', function () {
            stopping = true;
            stop.disabled = true;
        });

        start.addEventListener('click', async function () {
            const cards = Array.from(document.querySelectorAll('form[data-email-card]'));
            if (!cards.length || !confirm('Send all ' + cards.length + ' emails?')) return;
            stopping = false;
            running = true;
            start.disabled = true;
            stop.style.display = '';
            stop.disabled = false;
            const counts = { sent: 0, queued: 0, failed: 0 };
            let ending = 'Done: ';

            for (let i = 0; i < cards.length; i++) {
                if (stopping) { ending = 'Stopped: '; break; }
                if (!cards[i].hasAttribute('data-email-card')) continue;
                status.textContent = 'Sending ' + (i + 1) + ' of ' + cards.length + '...';
                const data = new FormData(cards[i]);
                data.set('decision', 'approve');
                data.set('ajax', '1');
                let result;
                try {
                    const response = await fetch('index.php', { method: 'POST', body: data, credentials: 'same-origin' });
                    result = await response.json();
                } catch (e) {
                    ending = 'Stopped, because the site did not answer. Reload the page to see where it got to. ';
                    break;
                }
                if (result.expired) { ending = 'Stopped: ' + result.message + ' '; break; }
                markDone(cards[i], result);
                if (result.send === 'sent') counts.sent++;
                else if (result.ok) counts.queued++;
                else counts.failed++;
                if (result.send === 'sent' && i < cards.length - 1) {
                    const seconds = gapMin + Math.floor(Math.random() * (gapMax - gapMin + 1));
                    await pause(seconds, 'Sent ' + (i + 1) + ' of ' + cards.length + '.');
                }
            }

            running = false;
            status.textContent = ending + tally(counts) + ' Reload the page to clear the list.';
            stop.style.display = 'none';
            const left = document.querySelectorAll('form[data-email-card]').length;
            start.textContent = 'Send all (' + left + ')';
            start.disabled = left === 0;
        });
    })();
</script>

        </main>
    </div>
</body>

</html>
