<?php
/**
 * The Member list tab: the member checks, the current list, and the upload with its column matcher.
 *
 * @var array $partner
 * @var array $partners
 * @var int $memberCount
 * @var ?array $latestUpload
 * @var int $claimCount
 * @var ?array $preview from member_list_preview(), while a file waits to be saved
 * @var ?array $diff from member_list_diff()
 */
$base = site_base_path();
$action = pkd_e(partner_dashboard_link('members.php', $partner, $partners));
$token = '<input type="hidden" name="csrf_token" value="' . pkd_e($_SESSION['csrf_token'] ?? '') . '">';
$checks = [
    ['check_list', 'Member list', "The member's practice email or membership number must be on the list you upload below."],
    ['check_number', 'Membership number', "The claim form asks for a membership number, for members whose practice email isn't on your list."],
    ['check_domain', 'Email domain', "Anyone with an address at a domain you name, such as @" . (partner_email_domains($partner)[0] ?? 'yourassociation.ca') . ". Suits staff and programme email addresses, not members' own practices."],
];
?>
<div class="pk-grid-main">
    <section class="pk-card">
        <h2 class="pk-card-title">How we check members</h2>
        <p class="pk-card-sub">A claim goes through when it passes any check you turn on.</p>
        <form method="post" action="<?= $action ?>" class="pkd-checks" id="pkd-checks">
            <?= $token ?>
            <input type="hidden" name="action" value="checks">
            <?php foreach ($checks as [$name, $title, $text]): $on = (int) $partner[$name] === 1; ?>
            <label class="pk-toggle<?= $on ? ' is-on' : '' ?>">
                <input type="checkbox" name="<?= $name ?>" value="1"<?= $on ? ' checked' : '' ?> onchange="this.form.requestSubmit()">
                <div>
                    <strong><?= pkd_e($title) ?></strong>
                    <span><?= pkd_e($text) ?></span>
                    <?php if ($name === 'check_domain' && $on): ?>
                    <div class="pkd-domains">
                        <input class="pk-input" type="text" name="email_domains" value="<?= pkd_e(implode(', ', partner_email_domains($partner))) ?>" placeholder="prairiebookkeepers.ca" aria-label="Email domains">
                        <button class="pk-btn pk-btn-outline pk-btn-sm" type="submit">Save</button>
                    </div>
                    <?php elseif ($name === 'check_domain'): ?>
                    <input type="hidden" name="email_domains" value="<?= pkd_e(implode(', ', partner_email_domains($partner))) ?>">
                    <?php endif; ?>
                </div>
            </label>
            <?php endforeach; ?>
            <noscript><button class="pk-btn pk-btn-primary pkd-save-checks" type="submit">Save checks</button></noscript>
        </form>
    </section>

    <div class="pk-stack">
        <section class="pk-card">
            <h2 class="pk-card-title">Current list</h2>
            <?php if ($memberCount > 0): ?>
            <dl class="pk-kv pkd-kv-tight">
                <dt>Members</dt>
                <dd><?= number_format($memberCount) ?></dd>
                <?php if ($latestUpload): ?>
                <dt>Uploaded</dt>
                <dd><?= pkd_e(date('j F Y', strtotime($latestUpload['created_at']))) ?></dd>
                <?php if (trim((string) $latestUpload['uploaded_by']) !== ''): ?>
                <dt>By</dt>
                <dd><?= pkd_e($latestUpload['uploaded_by']) ?></dd>
                <?php endif; ?>
                <?php endif; ?>
                <dt>Claimed so far</dt>
                <dd><?= number_format($claimCount) ?></dd>
            </dl>
            <div class="pkd-list-actions">
                <a class="pk-btn pk-btn-outline pk-btn-sm" href="<?= pkd_e(partner_dashboard_link('members.php', $partner, $partners, ['download' => 'csv'])) ?>"><?= svg_icon('download', 16) ?>Download</a>
                <form method="post" action="<?= $action ?>" onsubmit="return confirm('Delete the whole member list? Members who already claimed keep their free year.');">
                    <?= $token ?>
                    <input type="hidden" name="action" value="delete">
                    <button type="submit" class="pk-text-btn pk-text-btn-danger">Delete the list</button>
                </form>
            </div>
            <?php else: ?>
            <p class="pk-card-sub">No list yet. Upload one below<?= (int) $partner['check_list'] === 1 ? ', because the member list check is on' : '' ?>.</p>
            <?php endif; ?>
        </section>

        <section class="pk-card">
            <h2 class="pk-card-title">How the list is kept</h2>
            <ul class="pk-ticks pkd-kept">
                <li><?= svg_icon('lock', 18) ?><span>Stored encrypted, and used only to check claims.</span></li>
                <li><?= svg_icon('mail', 18) ?><span>We never email members from it. A member hears from us only after they claim.</span></li>
                <li><?= svg_icon('trash', 18) ?><span>Deleted when you delete it here, or within 30 days of the partnership ending.</span></li>
                <li><?= svg_icon('document', 18) ?><span>Covered by our <a class="pk-link" href="<?= $base ?>legal/dpa.php">data processing agreement</a>.</span></li>
            </ul>
        </section>
    </div>
</div>

<section class="pk-card pkd-row">
    <h2 class="pk-card-title">Upload a new list</h2>
    <p class="pk-card-sub">A CSV or Excel file with a membership number or an email on each row.</p>

    <?php if ($preview === null): ?>
    <form method="post" action="<?= $action ?>" enctype="multipart/form-data" class="pkd-upload">
        <?= $token ?>
        <input type="hidden" name="action" value="upload">
        <div class="pkd-modes">
            <label class="pk-check"><input type="radio" name="mode" value="replace" checked> Replace the current list</label>
            <label class="pk-check"><input type="radio" name="mode" value="add"> Add to the current list</label>
        </div>
        <div class="pkd-file">
            <input class="pk-input" type="file" name="list" accept=".csv,.xlsx,.txt,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required>
            <button class="pk-btn pk-btn-primary" type="submit"><?= svg_icon('document-upload', 16) ?>Upload</button>
        </div>
        <p class="pk-help">Up to <?= number_format(MEMBER_LIST_MAX_ROWS) ?> rows. You check the columns before anything is saved.</p>
    </form>
    <?php else: ?>
    <?php
    $ready = count($preview['ready']);
    $skipped = count($preview['skipped']);
    $headers = $preview['list']['headers'];
    $sample = array_slice($preview['list']['rows'], 0, MEMBER_LIST_SAMPLE_ROWS);
    $roleOf = fn(int $c) => $c === $preview['number_column'] ? 'number' : ($c === $preview['email_column'] ? 'email' : '');
    ?>
    <form method="post" action="<?= $action ?>" id="pkd-preview">
        <?= $token ?>
        <input type="hidden" name="action" value="remap">
        <div class="pkd-modes">
            <label class="pk-check"><input type="radio" name="mode" value="replace"<?= $preview['mode'] === 'replace' ? ' checked' : '' ?> onchange="this.form.requestSubmit()"> Replace the current list</label>
            <label class="pk-check"><input type="radio" name="mode" value="add"<?= $preview['mode'] === 'add' ? ' checked' : '' ?> onchange="this.form.requestSubmit()"> Add to the current list</label>
        </div>

        <div class="pkd-file-chip">
            <span class="pkd-file-icon"><?= svg_icon('table', 20) ?></span>
            <div>
                <strong><?= pkd_e($preview['file_name']) ?></strong>
                <span><?= number_format($preview['read']) ?> rows read</span>
            </div>
            <div class="pkd-file-pills">
                <span class="pk-pill pk-pill-green"><?= number_format($ready) ?> ready</span>
                <?php if ($skipped > 0): ?><span class="pk-pill pk-pill-amber"><?= number_format($skipped) ?> skipped</span><?php endif; ?>
            </div>
        </div>

        <h3 class="pkd-subhead">Match your columns</h3>
        <div class="pk-table-wrap">
            <table class="pk-table pkd-matcher">
                <thead>
                    <tr class="pkd-matcher-roles">
                        <?php foreach ($headers as $c => $header): $role = $roleOf($c); ?>
                        <th>
                            <select name="column[<?= $c ?>]" class="pkd-role<?= $role !== '' ? ' is-used' : '' ?>" aria-label="What <?= pkd_e($header) ?> holds" onchange="this.form.requestSubmit()">
                                <option value="">Not used</option>
                                <option value="number"<?= $role === 'number' ? ' selected' : '' ?>>Membership number</option>
                                <option value="email"<?= $role === 'email' ? ' selected' : '' ?>>Email</option>
                            </select>
                        </th>
                        <?php endforeach; ?>
                    </tr>
                    <tr>
                        <?php foreach ($headers as $header): ?>
                        <th><?= pkd_e($header) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($sample as [$row, $cells]): ?>
                    <tr>
                        <?php foreach ($headers as $c => $header): $role = $roleOf($c); $cell = (string) ($cells[$c] ?? ''); ?>
                        <td class="<?= $role === '' ? 'pk-muted' : ($role === 'number' ? 'pk-mono pkd-number' : '') ?>"><?= $cell === '' ? '<span class="pk-muted">blank</span>' : pkd_e($cell) ?></td>
                        <?php endforeach; ?>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="pk-help pkd-dropped">Columns marked Not used are dropped when you save. We keep only membership numbers and emails.</p>
        <noscript><button class="pk-btn pk-btn-outline pk-btn-sm" type="submit">Update the columns</button></noscript>
    </form>

    <?php if ($skipped > 0): ?>
    <h3 class="pkd-subhead">Skipped rows</h3>
    <div class="pkd-skipped">
        <?php foreach (array_slice($preview['skipped'], 0, 50) as $skip): ?>
        <div><span>Row <?= number_format($skip['row']) ?></span><span><?= pkd_e($skip['reason']) ?></span></div>
        <?php endforeach; ?>
        <?php if ($skipped > 50): ?>
        <div><span></span><span class="pk-muted">And <?= number_format($skipped - 50) ?> more</span></div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($diff !== null): ?>
    <div class="pk-note pk-note-blue pkd-diff">
        <?= svg_icon('info', 18) ?>
        <span>
            <?php if ($preview['mode'] === 'replace' && $memberCount > 0): ?>
            Compared with the current list: <?= number_format($diff['added']) ?> new <?= $diff['added'] === 1 ? 'member' : 'members' ?>, and <?= number_format($diff['removed']) ?> no longer on it. Members who already claimed keep their free year.
            <?php elseif ($preview['mode'] === 'add' && $memberCount > 0): ?>
            Adds <?= number_format($diff['added']) ?> new <?= $diff['added'] === 1 ? 'member' : 'members' ?> to the current list. <?= number_format($diff['unchanged']) ?> are on it already.
            <?php else: ?>
            Saving this list gives you <?= number_format($diff['after']) ?> members.
            <?php endif; ?>
        </span>
    </div>
    <?php endif; ?>

    <div class="pkd-buttons">
        <form method="post" action="<?= $action ?>">
            <?= $token ?>
            <input type="hidden" name="action" value="save">
            <button class="pk-btn pk-btn-primary pk-btn-lg" type="submit"<?= $ready === 0 ? ' disabled' : '' ?>>Use this list</button>
        </form>
        <form method="post" action="<?= $action ?>">
            <?= $token ?>
            <input type="hidden" name="action" value="cancel">
            <button class="pk-btn pk-btn-outline pk-btn-lg" type="submit">Cancel</button>
        </form>
    </div>
    <?php endif; ?>
</section>
