<?php
require_once __DIR__ . '/../admin_session.php';
require_once __DIR__ . '/../../db_connect.php';
require_once __DIR__ . '/../../slowsunday/lib/games.php';
require_once __DIR__ . '/../../slowsunday/lib/creators.php';
require_once __DIR__ . '/../../slowsunday/lib/creator_finder.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: ../login.php');
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$page_title = 'Slow Sunday outreach';
$page_description = 'Find YouTube creators and offer each one a free copy of a game.';

$games = array_keys(SLOWSUNDAY_GAMES);
$statusLabels = [
    'new' => 'New', 'drafted' => 'Drafted', 'sent' => 'Sent', 'followed_up' => 'Followed up', 'replied' => 'Replied',
    'not_interested' => 'Not interested', 'bounced' => 'Bounced', 'unsubscribed' => 'Unsubscribed',
];

$creators = [];
$candidates = [];
$waiting = [];
$findGame = in_array($_GET['game'] ?? '', $games, true) ? $_GET['game'] : $games[0];
$loadError = false;
try {
    $creators = slowsunday_creators($pdo);
    $candidates = slowsunday_creator_candidates($pdo, $findGame);
    $waiting = slowsunday_candidate_counts($pdo);
} catch (PDOException $e) {
    $loadError = true;
    error_log('admin slowsunday-outreach: ' . $e->getMessage());
}

$affiliates = [];
try {
    slowsunday_enroll_sent_creators($pdo);
    foreach ($creators as $c) {
        if ($c['sent_at'] !== null) {
            $affiliates[$c['id']] = slowsunday_affiliate_for_creator($pdo, (int) $c['id']);
        }
    }
} catch (PDOException $e) {
    error_log('admin slowsunday-outreach: ' . $e->getMessage());
}

$unsent = array_values(array_filter($creators, fn (array $c): bool => $c['sent_at'] === null));
$sent = array_values(array_filter($creators, fn (array $c): bool => $c['sent_at'] !== null));
$canDraft = count(array_filter($unsent, fn (array $c): bool => in_array($c['status'], ['new', 'drafted'], true)));
$canSend = count(array_filter($unsent, fn (array $c): bool => $c['status'] === 'drafted' && $c['draft_body'] !== null));
$dailyLimit = slowsunday_outreach_daily_limit();
$sentToday = 0;
try {
    $sentToday = slowsunday_creators_sent_today($pdo);
} catch (PDOException $e) {
    error_log('admin slowsunday-outreach: ' . $e->getMessage());
}
$sendNow = min($canSend, max(0, $dailyLimit - $sentToday));
$followupDue = fn (array $c): bool => $c['status'] === 'sent' && $c['followed_up_at'] === null && strtotime((string) $c['sent_at']) <= strtotime('-' . SLOWSUNDAY_FOLLOWUP_DAYS . ' days');
$canFollowUp = count(array_filter($sent, $followupDue));
// Gemini writes around the creator's link, so only a creator whose link earns can have a follow-up written.
$canWrite = fn (array $c): bool => $c['status'] === 'sent' && $c['followed_up_at'] === null && ($affiliates[$c['id']]['status'] ?? '') === 'active'
    && slowsunday_creator_audience($c['audience'] ?? '') !== 'classroom';
$writeCount = count(array_filter($sent, fn (array $c): bool => $followupDue($c) && $canWrite($c)));
$tab = ($_GET['tab'] ?? '') === 'creators-sent' ? 'creators-sent' : 'creators-new';

function sso_h(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function sso_status_badge(string $status): string
{
    return match ($status) {
        'replied' => 'badge-success',
        'sent', 'followed_up' => 'badge-admin',
        'bounced', 'unsubscribed' => 'badge-banned',
        default => 'badge-user',
    };
}

function sso_audience_badge(array $row): string
{
    $audience = slowsunday_creator_audience($row['audience'] ?? '');
    return $audience === 'games' ? '' : ' <span class="badge sso-audience">' . sso_h(SLOWSUNDAY_CREATOR_AUDIENCES[$audience]['label']) . '</span>';
}

function sso_game_name(string $id): string
{
    return slowsunday_game($id)['name'] ?? $id;
}

include __DIR__ . '/../admin_header.php';
?>

<meta name="csrf-token" content="<?= sso_h($_SESSION['csrf_token']) ?>">
<link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">

<?php if ($loadError): ?>
    <div class="empty-state">
        <strong>The outreach data could not be read.</strong>
        The outreach tables or the new kind and note columns of slowsunday_purchases may be missing. Run the HeidiSQL block in read-me/Slow-sunday-store.md.
    </div>
<?php else: ?>

<div class="sso-notice" id="ssoNotice" role="status" hidden></div>

<div class="sso-head">
    <h2>Creators</h2>
    <span class="sso-sub">Send gives the creator a free copy of their game along with the email.</span>
</div>

<div data-live-region>
    <div class="section-tabs">
        <button type="button" class="section-tab<?= $tab === 'creators-new' ? ' active' : '' ?>" data-tab="creators-new">New (<?= count($unsent) ?>)</button>
        <button type="button" class="section-tab<?= $tab === 'creators-sent' ? ' active' : '' ?>" data-tab="creators-sent">Sent (<?= count($sent) ?>)</button>
    </div>
    <?php foreach (['creators-new' => $unsent, 'creators-sent' => $sent] as $tabId => $list): ?>
    <div id="<?= $tabId ?>" class="tab-content<?= $tab === $tabId ? ' active' : '' ?>">
    <?php if ($tabId === 'creators-sent' && $sent): ?>
    <div class="sso-actions sso-bulk">
        <span class="sso-today">Follow up anyone who has not answered in <?= SLOWSUNDAY_FOLLOWUP_DAYS ?> days.</span>
        <button type="button" class="btn sso-btn" data-bulk="write" data-ask="Write <?= $writeCount ?> follow-ups? The drafts they have now are replaced, edits included." <?= $writeCount === 0 ? 'disabled' : '' ?>>Write all follow-ups (<?= $writeCount ?>)</button>
        <button type="button" class="btn sso-btn" data-bulk="follow_up" data-ask="Send <?= $canFollowUp ?> follow-ups, 15 seconds apart?" <?= $canFollowUp === 0 ? 'disabled' : '' ?>>Follow up all (<?= $canFollowUp ?>)</button>
    </div>
    <?php endif; ?>
    <?php if ($tabId === 'creators-new'): ?>
    <div class="sso-actions sso-bulk">
        <span class="sso-today<?= $sentToday >= $dailyLimit ? ' sso-today-full' : '' ?>">Sent today: <?= $sentToday ?> of <?= $dailyLimit ?></span>
        <button type="button" class="btn sso-btn" data-bulk="draft" data-ask="Draft all <?= $canDraft ?>? Every unsent draft is replaced, edits included." <?= $canDraft === 0 ? 'disabled' : '' ?>>Draft all</button>
        <button type="button" class="btn sso-btn" data-bulk="send" data-limit="<?= $sendNow ?>" data-ask="Send <?= $sendNow ?> of the <?= $canSend ?> drafted emails, 15 seconds apart, and give each creator a free copy?" <?= $sendNow === 0 ? 'disabled' : '' ?>><?= $sentToday >= $dailyLimit ? 'Daily limit reached' : 'Send all (' . $sendNow . ')' ?></button>
    </div>
    <?php endif; ?>
    <div class="table-container">
        <table class="sso-table">
            <thead>
                <tr><th class="sso-name">Name</th><th>Game</th><th>Status</th><th>Visits</th><th>Downloads</th></tr>
            </thead>
            <tbody>
            <?php if (!$list): ?>
                <tr><td colspan="5" class="sso-empty"><?= $tabId === 'creators-new' ? 'No unsent creators. Add one from the channels found below, or by hand.' : 'No emails sent yet.' ?></td></tr>
            <?php endif; ?>
            <?php foreach ($list as $c): ?>
                <tr class="sso-row" data-status="<?= sso_h($c['status']) ?>" data-due="<?= $followupDue($c) ? '1' : '0' ?>" data-write="<?= $followupDue($c) && $canWrite($c) ? '1' : '0' ?>" data-drafted="<?= $c['draft_body'] !== null ? '1' : '0' ?>" data-id="<?= (int) $c['id'] ?>" tabindex="0" aria-expanded="false" aria-controls="panel-<?= (int) $c['id'] ?>">
                    <td class="sso-name"><span class="sso-caret" aria-hidden="true">&#9656;</span><strong><?= sso_h($c['name']) ?></strong><?= sso_audience_badge($c) ?><div class="sso-sub"><?= sso_h($c['email']) ?></div></td>
                    <td><?= sso_h(sso_game_name($c['game'])) ?></td>
                    <td><span class="badge <?= sso_status_badge($c['status']) ?>"><?= sso_h($statusLabels[$c['status']] ?? $c['status']) ?></span></td>
                    <td><?= (int) $c['visits'] ?></td>
                    <td><?= (int) $c['downloads'] ?></td>
                </tr>
                <tr class="sso-panel-row" id="panel-<?= (int) $c['id'] ?>" hidden>
                    <td colspan="5">
                        <div class="sso-panel" data-creator="<?= (int) $c['id'] ?>">
                            <?php if ($c['channel_url']): ?><p class="sso-sub">Channel: <?= sso_h($c['channel_url']) ?></p><?php endif; ?>
                            <?php if ($c['note']): ?><p class="sso-sub">Note: <?= sso_h($c['note']) ?></p><?php endif; ?>

                            <h3>First email</h3>
                            <div class="form-group"><label>Subject</label><input type="text" class="sso-subject" value="<?= sso_h($c['draft_subject']) ?>" maxlength="255" <?= $c['sent_at'] !== null ? 'disabled' : '' ?>></div>
                            <div class="form-group"><label>Message</label><textarea class="sso-body" rows="9" <?= $c['sent_at'] !== null ? 'disabled' : '' ?>><?= sso_h($c['draft_body']) ?></textarea></div>
                            <?php if ($c['sent_at'] === null): ?>
                            <div class="sso-actions">
                                <button type="button" class="btn sso-btn" data-do="draft">Draft</button>
                                <button type="button" class="btn sso-btn" data-do="save">Save</button>
                                <button type="button" class="btn sso-btn" data-do="send" data-ask="Send this email and give them a free copy?">Send</button>
                            </div>
                            <?php endif; ?>

                            <?php $affiliate = $affiliates[$c['id']] ?? null; $game = slowsunday_game($c['game']); ?>
                            <?php if ($affiliate && $game): ?>
                            <h3>Affiliate link</h3>
                            <?php if ($affiliate['status'] === 'active'): ?>
                            <p class="sso-hint">They earn <?= slowsunday_affiliate_percent() ?>% of what anyone pays through it.</p>
                            <div class="sso-actions">
                                <span class="sso-link"><?= sso_h(slowsunday_creator_link($affiliate, $game)) ?></span>
                                <button type="button" class="btn sso-btn" data-do="copy_link">Copy</button>
                            </div>
                            <?php else: ?>
                            <p class="sso-hint">Their affiliate account is <?= sso_h($affiliate['status']) ?>, so they have no link yet.</p>
                            <?php endif; ?>
                            <?php endif; ?>

                            <?php if ($c['followed_up_at'] !== null || $c['status'] === 'sent'): ?>
                            <?php $fu = slowsunday_followup_shown($c, $affiliate); ?>
                            <h3>Follow-up</h3>
                            <p class="sso-hint"><?= $c['followed_up_at'] !== null ? sso_h('Sent on ' . date('M j, Y', strtotime($c['followed_up_at'])) . '.') : sso_h('First email sent ' . date('M j', strtotime($c['sent_at'])) . '. It goes as a reply in the same thread.') ?></p>
                            <div class="form-group"><label>Subject</label><input type="text" class="sso-fu-subject" value="<?= sso_h($fu['subject']) ?>" maxlength="255" <?= $c['followed_up_at'] !== null ? 'disabled' : '' ?>></div>
                            <div class="form-group"><label>Message</label><textarea class="sso-fu-body" rows="6" <?= $c['followed_up_at'] !== null ? 'disabled' : '' ?>><?= sso_h($fu['body']) ?></textarea></div>
                            <?php if ($c['followed_up_at'] === null): ?>
                            <div class="sso-actions">
                                <?php if ($canWrite($c)): ?><button type="button" class="btn sso-btn" data-do="write_followup">Write follow-up</button><?php endif; ?>
                                <button type="button" class="btn sso-btn" data-do="follow_up" data-ask="Send this follow-up?">Send follow-up</button>
                            </div>
                            <?php endif; ?>
                            <?php endif; ?>

                            <?php if ($c['sent_at'] !== null && $c['audience'] === 'classroom'): ?>
                            <h3>Classroom code</h3>
                            <p class="sso-hint">One code for their students, to copy into your own email to them. It unlocks <?= sso_h(sso_game_name($c['game'])) ?> on up to <?= SLOWSUNDAY_CLASSROOM_CODE_INSTALLS ?> computers.</p>
                            <?php elseif ($c['sent_at'] !== null): ?>
                            <h3>Giveaway codes</h3>
                            <p class="sso-hint">Up to <?= SLOWSUNDAY_GIVEAWAY_COPIES ?> codes for their viewers, to copy into your own email to them. Each code unlocks <?= sso_h(sso_game_name($c['game'])) ?> on up to <?= SLOWSUNDAY_GIVEAWAY_CODE_INSTALLS ?> computers.<?php if ($c['winners_emailed'] > 0): ?> <?= (int) $c['winners_emailed'] ?> of their giveaway copies were already given to winners by email.<?php endif; ?></p>
                            <?php if ($c['codes']): ?>
                            <ul class="sso-codes">
                                <?php foreach ($c['codes'] as $code): ?>
                                <li>
                                    <span class="sso-code"><?= sso_h(slowsunday_format_giveaway_code($code['code'])) ?></span>
                                    <span class="sso-hint"><?= $code['installs'] === 0 ? 'Not used yet' : sso_h('Used on ' . $code['installs'] . ' of ' . $code['max_installs'] . ' computers, first on ' . date('M j, Y', strtotime($code['first_used']))) ?></span>
                                </li>
                                <?php endforeach; ?>
                            </ul>
                            <?php endif; ?>
                            <div class="sso-actions">
                                <?php if ($c['audience'] === 'classroom'): ?>
                                <?php if (count($c['codes']) + $c['winners_emailed'] < 1): ?><button type="button" class="btn sso-btn" data-do="codes">Make classroom code</button><?php endif; ?>
                                <?php elseif (count($c['codes']) + $c['winners_emailed'] < SLOWSUNDAY_GIVEAWAY_COPIES): ?><button type="button" class="btn sso-btn" data-do="codes">Make codes</button><?php endif; ?>
                                <?php if ($c['codes']): ?><button type="button" class="btn sso-btn" data-do="copy">Copy all</button><?php endif; ?>
                            </div>
                            <?php endif; ?>

                            <div class="sso-actions sso-status-actions">
                                <button type="button" class="btn sso-btn" data-do="replied">Replied</button>
                                <button type="button" class="btn sso-btn" data-do="not_interested">Not interested</button>
                            </div>

                            <h3>Log</h3>
                            <ul class="sso-log" data-log><li class="sso-sub">Opens when the panel is opened.</li></ul>

                            <div class="sso-actions sso-delete">
                                <button type="button" class="btn sso-btn sso-btn-danger" data-do="delete" data-ask="Delete <?= sso_h($c['name']) ?> and their log? Their free copy and their giveaway codes keep working.">Delete creator</button>
                            </div>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    </div>
    <?php endforeach; ?>
</div>

<details class="sso-card sso-by-hand">
    <summary>Add a creator by hand</summary>
    <div class="sso-forms">
        <form id="addForm">
            <div class="sso-grid">
                <div class="form-group"><label for="addName">Name</label><input type="text" id="addName" name="name" required maxlength="120"></div>
                <div class="form-group"><label for="addEmail">Email</label><input type="email" id="addEmail" name="email" required></div>
                <div class="form-group"><label for="addChannel">Channel link</label><input type="text" id="addChannel" name="channel_url" maxlength="255"></div>
                <div class="form-group">
                    <label for="addGame">Game</label>
                    <select id="addGame" name="game">
                        <?php foreach ($games as $id): ?><option value="<?= sso_h($id) ?>"><?= sso_h(sso_game_name($id)) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="addAudience">Audience</label>
                    <select id="addAudience" name="audience">
                        <?php foreach (SLOWSUNDAY_CREATOR_AUDIENCES as $key => $audience): ?><option value="<?= sso_h($key) ?>"><?= sso_h($audience['label'] . ($key === 'games' || $key === 'history' ? '' : ' (' . implode(' or ', array_map('sso_game_name', $audience['games'])) . ')')) ?></option><?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-group"><label for="addNote">Note</label><textarea id="addNote" name="note" rows="2"></textarea></div>
            <button type="submit" class="btn sso-btn">Add creator</button>
        </form>

        <form id="importForm">
            <div class="form-group">
                <label for="importCsv">Or paste a CSV</label>
                <textarea id="importCsv" rows="6" placeholder="name,email,channel_url,game,audience,note"></textarea>
                <p class="sso-hint">First row names the columns: name, email, channel_url, game, audience, note. Audience is <?= sso_h(implode(', ', array_keys(SLOWSUNDAY_CREATOR_AUDIENCES))) ?>, and games when left out.</p>
            </div>
            <button type="submit" class="btn sso-btn">Import</button>
        </form>
    </div>
</details>

<div class="sso-head" id="find">
    <h2>Find more creators</h2>
    <span class="sso-sub">Each Find searches YouTube for channels with 1,000 to 50,000 subscribers that posted about this kind of game, or about the Roman history in it, in the last 30 days and post at least 3 videos every 2 months, leaving out studios, trailers and Shorts. History channels carry a History label, and their drafts pitch the history in the game. Farmus and Fishus can also find study and work with me streamers, whose drafts ask them to keep the game in the strip at the bottom of their screen. Each Find uses about 700 of the 10,000 daily units shared with the marketing agent.</span>
</div>

<div data-live-region>
    <div class="control-bar">
        <div class="control-group" data-live-filter>
            <div class="control-pills">
                <?php foreach ($games as $id): ?>
                    <a class="control-pill <?= $id === $findGame ? 'active' : '' ?>" href="?game=<?= sso_h($id) ?>#find"><?= sso_h(sso_game_name($id)) ?><?php if (!empty($waiting[$id])): ?> <span class="sso-count"><?= (int) $waiting[$id] ?></span><?php endif; ?></a>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="control-group control-spacer">
            <button type="button" class="btn sso-btn" data-find="games" data-game="<?= sso_h($findGame) ?>">Find <?= sso_h(sso_game_name($findGame)) ?> channels</button>
            <?php if (in_array($findGame, SLOWSUNDAY_CREATOR_AUDIENCES['study']['games'], true)): ?><button type="button" class="btn sso-btn" data-find="study" data-game="<?= sso_h($findGame) ?>">Find study streams</button><?php endif; ?>
        </div>
    </div>

    <div class="table-container">
        <table class="sso-table">
            <thead>
                <tr><th>Channel</th><th>Subscribers</th><th>Matching video</th><th>Email</th><th></th></tr>
            </thead>
            <tbody>
            <?php if (!$candidates): ?>
                <tr><td colspan="5" class="sso-empty">No <?= sso_h(sso_game_name($findGame)) ?> channels waiting. Press Find to search YouTube.</td></tr>
            <?php endif; ?>
            <?php foreach ($candidates as $c): ?>
                <?php $channelLink = $c['handle'] ? 'https://www.youtube.com/@' . rawurlencode($c['handle']) : 'https://www.youtube.com/channel/' . rawurlencode($c['channel_id']); ?>
                <tr data-candidate="<?= (int) $c['id'] ?>">
                    <td><a href="<?= sso_h($channelLink) ?>" target="_blank" rel="noopener"><?= sso_h($c['title']) ?></a><?= sso_audience_badge($c) ?></td>
                    <td><?= number_format((int) $c['subscribers']) ?></td>
                    <td>
                        <a href="https://www.youtube.com/watch?v=<?= sso_h(rawurlencode($c['video_id'])) ?>" target="_blank" rel="noopener"><?= sso_h($c['video_title']) ?></a>
                        <?php if ($c['video_published_at']): ?><div class="sso-sub"><?= sso_h(substr($c['video_published_at'], 0, 10)) ?></div><?php endif; ?>
                    </td>
                    <td>
                        <label class="sso-sr" for="candEmail<?= (int) $c['id'] ?>">Email</label>
                        <input type="email" id="candEmail<?= (int) $c['id'] ?>" class="sso-cand-email" value="<?= sso_h($c['email']) ?>" placeholder="Paste the email">
                    </td>
                    <td class="sso-cand-actions">
                        <button type="button" class="btn sso-btn sso-small" data-cand="add">Add</button>
                        <button type="button" class="btn sso-btn sso-btn-ghost sso-small" data-cand="hide">Hide</button>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script src="outreach.js?v=<?= filemtime(__DIR__ . '/outreach.js') ?>"></script>
<?php endif; ?>
</body>
</html>
