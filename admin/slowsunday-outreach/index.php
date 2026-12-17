<?php
require_once __DIR__ . '/../admin_session.php';
require_once __DIR__ . '/../../db_connect.php';
require_once __DIR__ . '/../../slowsunday/lib/games.php';
require_once __DIR__ . '/../../slowsunday/lib/creators.php';
require_once __DIR__ . '/../../slowsunday/lib/free_copies.php';
require_once __DIR__ . '/../../slowsunday/lib/creator_finder.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: ../login.php');
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$page_title = 'Slow Sunday outreach';
$page_description = 'Offer creators a free copy, follow up, and give or revoke free copies.';

$games = array_keys(SLOWSUNDAY_GAMES);
$statusLabels = [
    'new' => 'New', 'drafted' => 'Drafted', 'sent' => 'Sent', 'followed_up' => 'Followed up', 'replied' => 'Replied',
    'not_interested' => 'Not interested', 'bounced' => 'Bounced', 'unsubscribed' => 'Unsubscribed',
];

$creators = [];
$freeCopies = [];
$candidates = [];
$findGame = in_array($_GET['game'] ?? '', $games, true) ? $_GET['game'] : $games[0];
$loadError = false;
try {
    $creators = slowsunday_creators($pdo);
    $freeCopies = slowsunday_free_copies($pdo);
    $candidates = slowsunday_creator_candidates($pdo, $findGame);
} catch (PDOException $e) {
    $loadError = true;
    error_log('admin slowsunday-outreach: ' . $e->getMessage());
}

$activeTab = in_array($_GET['tab'] ?? '', ['free-copies', 'find'], true) ? $_GET['tab'] : 'creators';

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

<div class="section-tabs">
    <button class="section-tab <?= $activeTab === 'creators' ? 'active' : '' ?>" data-tab="creators">Creators</button>
    <button class="section-tab <?= $activeTab === 'free-copies' ? 'active' : '' ?>" data-tab="free-copies">Free copies</button>
    <button class="section-tab <?= $activeTab === 'find' ? 'active' : '' ?>" data-tab="find">Find creators</button>
</div>

<div id="creators" class="tab-content <?= $activeTab === 'creators' ? 'active' : '' ?>">
    <div class="sso-notice" id="ssoNotice" role="status" hidden></div>

    <div class="sso-forms">
        <form class="sso-card" id="addForm">
            <h2>Add a creator</h2>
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
            </div>
            <div class="form-group"><label for="addNote">Note for the draft</label><textarea id="addNote" name="note" rows="2"></textarea></div>
            <button type="submit" class="btn sso-btn">Add creator</button>
        </form>

        <form class="sso-card" id="importForm">
            <h2>Import a CSV</h2>
            <p class="sso-hint">First row names the columns: name, email, channel_url, game, note.</p>
            <div class="form-group"><label for="importCsv" class="sso-sr">CSV</label><textarea id="importCsv" rows="5" placeholder="name,email,channel_url,game,note"></textarea></div>
            <button type="submit" class="btn sso-btn">Import</button>
        </form>
    </div>

    <div class="table-container">
        <table class="sso-table">
            <thead>
                <tr><th>Name</th><th>Game</th><th>Status</th><th>Visits</th><th>Downloads</th><th></th></tr>
            </thead>
            <tbody>
            <?php if (!$creators): ?>
                <tr><td colspan="6" class="sso-empty">No creators yet. Add one above.</td></tr>
            <?php endif; ?>
            <?php foreach ($creators as $c): ?>
                <tr class="sso-row" data-id="<?= (int) $c['id'] ?>">
                    <td><strong><?= sso_h($c['name']) ?></strong><div class="sso-sub"><?= sso_h($c['email']) ?></div></td>
                    <td><?= sso_h(sso_game_name($c['game'])) ?></td>
                    <td>
                        <span class="badge <?= sso_status_badge($c['status']) ?>"><?= sso_h($statusLabels[$c['status']] ?? $c['status']) ?></span>
                        <?php if ($c['followup_due']): ?><span class="badge badge-pending">Follow-up due</span><?php endif; ?>
                    </td>
                    <td><?= (int) $c['visits'] ?></td>
                    <td><?= (int) $c['downloads'] ?></td>
                    <td><button type="button" class="btn sso-btn sso-small" data-open="<?= (int) $c['id'] ?>" aria-expanded="false">Open</button></td>
                </tr>
                <tr class="sso-panel-row" id="panel-<?= (int) $c['id'] ?>" hidden>
                    <td colspan="6">
                        <div class="sso-panel" data-creator="<?= (int) $c['id'] ?>" data-sent="<?= $c['sent_at'] !== null ? '1' : '0' ?>" data-due="<?= $c['followup_due'] ? '1' : '0' ?>">
                            <?php if ($c['channel_url']): ?><p class="sso-sub">Channel: <?= sso_h($c['channel_url']) ?></p><?php endif; ?>
                            <?php if ($c['note']): ?><p class="sso-sub">Note: <?= sso_h($c['note']) ?></p><?php endif; ?>

                            <h3>First email</h3>
                            <div class="form-group"><label>Subject</label><input type="text" class="sso-subject" value="<?= sso_h($c['draft_subject']) ?>" maxlength="255" <?= $c['sent_at'] !== null ? 'disabled' : '' ?>></div>
                            <div class="form-group"><label>Message</label><textarea class="sso-body" rows="9" <?= $c['sent_at'] !== null ? 'disabled' : '' ?>><?= sso_h($c['draft_body']) ?></textarea></div>
                            <?php if ($c['sent_at'] === null): ?>
                            <div class="sso-actions">
                                <button type="button" class="btn sso-btn" data-do="draft">Draft</button>
                                <button type="button" class="btn sso-btn" data-do="save">Save</button>
                                <button type="button" class="btn sso-btn sso-confirm" data-do="send" data-ask="Send this email and unlock the game for them?">Send</button>
                            </div>
                            <?php endif; ?>

                            <?php if ($c['sent_at'] !== null): ?>
                            <h3>Follow-up</h3>
                            <div class="form-group"><label>Subject</label><input type="text" class="sso-fsubject" value="<?= sso_h($c['followup_subject']) ?>" maxlength="255" <?= $c['followed_up_at'] !== null ? 'disabled' : '' ?>></div>
                            <div class="form-group"><label>Message</label><textarea class="sso-fbody" rows="6" <?= $c['followed_up_at'] !== null ? 'disabled' : '' ?>><?= sso_h($c['followup_body']) ?></textarea></div>
                            <?php if ($c['followed_up_at'] === null): ?>
                            <div class="sso-actions">
                                <button type="button" class="btn sso-btn" data-do="draft_followup">Draft follow-up</button>
                                <button type="button" class="btn sso-btn" data-do="save_followup">Save</button>
                                <button type="button" class="btn sso-btn sso-confirm" data-do="send_followup" data-ask="Send this follow-up as a reply to the first email?">Send follow-up</button>
                            </div>
                            <?php endif; ?>
                            <?php endif; ?>

                            <div class="sso-actions sso-status-actions">
                                <button type="button" class="btn sso-btn" data-do="replied">Replied</button>
                                <button type="button" class="btn sso-btn" data-do="not_interested">Not interested</button>
                            </div>

                            <h3>Log</h3>
                            <ul class="sso-log" data-log><li class="sso-sub">Opens when the panel is opened.</li></ul>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div id="free-copies" class="tab-content <?= $activeTab === 'free-copies' ? 'active' : '' ?>">
    <div class="sso-notice" id="ssoFreeNotice" role="status" hidden></div>

    <form class="sso-card" id="giveForm">
        <h2>Give free copies</h2>
        <div class="form-group"><label for="giveEmail">Email</label><input type="email" id="giveEmail" required></div>
        <div class="form-group">
            <label>Games</label>
            <div class="sso-games">
                <?php foreach ($games as $id): ?>
                    <label class="sso-check"><input type="checkbox" name="games" value="<?= sso_h($id) ?>"> <?= sso_h(sso_game_name($id)) ?></label>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="form-group"><label for="giveNote">Note</label><input type="text" id="giveNote" maxlength="200"></div>
        <button type="submit" class="btn sso-btn">Give and email</button>
    </form>

    <div class="table-container">
        <table class="sso-table">
            <thead><tr><th>Email</th><th>Game</th><th>Note</th><th>Given</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php if (!$freeCopies): ?>
                <tr><td colspan="6" class="sso-empty">No free copies yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($freeCopies as $f): ?>
                <tr>
                    <td><?= sso_h($f['email']) ?></td>
                    <td><?= sso_h(sso_game_name($f['game'])) ?></td>
                    <td><?= sso_h($f['note']) ?></td>
                    <td><?= sso_h($f['created_at']) ?></td>
                    <td><span class="badge <?= $f['status'] === 'paid' ? 'badge-success' : 'badge-banned' ?>"><?= $f['status'] === 'paid' ? 'Active' : 'Revoked' ?></span></td>
                    <td>
                        <?php if ($f['status'] === 'paid'): ?>
                            <button type="button" class="btn sso-btn sso-small sso-confirm" data-revoke="<?= (int) $f['id'] ?>" data-ask="Revoke this copy? They lose the unlock.">Revoke</button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div id="find" class="tab-content <?= $activeTab === 'find' ? 'active' : '' ?>">
    <div class="sso-notice" id="ssoFindNotice" role="status" hidden></div>

    <form class="sso-card" id="findForm">
        <h2>Find creators</h2>
        <div class="form-group">
            <label for="findGame">Game</label>
            <select id="findGame" name="game">
                <?php foreach ($games as $id): ?><option value="<?= sso_h($id) ?>" <?= $id === $findGame ? 'selected' : '' ?>><?= sso_h(sso_game_name($id)) ?></option><?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn sso-btn">Find</button>
        <p class="sso-hint">Each search uses about 400 of YouTube's 10,000 daily units, shared with the marketing agent.</p>
    </form>

    <div class="table-container">
        <table class="sso-table">
            <thead>
                <tr><th>Channel</th><th>Subscribers</th><th>Matching video</th><th>Email</th><th></th></tr>
            </thead>
            <tbody>
            <?php if (!$candidates): ?>
                <tr><td colspan="5" class="sso-empty">No channels waiting. Pick a game and press Find.</td></tr>
            <?php endif; ?>
            <?php foreach ($candidates as $c): ?>
                <?php $channelLink = $c['handle'] ? 'https://www.youtube.com/@' . rawurlencode($c['handle']) : 'https://www.youtube.com/channel/' . rawurlencode($c['channel_id']); ?>
                <tr data-candidate="<?= (int) $c['id'] ?>">
                    <td><a href="<?= sso_h($channelLink) ?>" target="_blank" rel="noopener"><?= sso_h($c['title']) ?></a></td>
                    <td><?= number_format((int) $c['subscribers']) ?></td>
                    <td>
                        <a href="https://www.youtube.com/watch?v=<?= sso_h(rawurlencode($c['video_id'])) ?>" target="_blank" rel="noopener"><?= sso_h($c['video_title']) ?></a>
                        <?php if ($c['video_published_at']): ?><div class="sso-sub"><?= sso_h(substr($c['video_published_at'], 0, 10)) ?></div><?php endif; ?>
                    </td>
                    <td>
                        <?php if ($c['email']): ?>
                            <?= sso_h($c['email']) ?>
                        <?php else: ?>
                            <label class="sso-sr" for="candEmail<?= (int) $c['id'] ?>">Email</label>
                            <input type="email" id="candEmail<?= (int) $c['id'] ?>" class="sso-cand-email" placeholder="Paste the email">
                        <?php endif; ?>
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
