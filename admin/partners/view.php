<?php
// The partners admin page's markup, drawn from the variables index.php loads.

$h = fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$date = fn(?string $value): string => $value ? date('M j, Y', strtotime($value)) : '';
$checked = fn($value): string => !empty($value) ? ' checked' : '';
$selected = fn($a, $b): string => (string) $a === (string) $b ? ' selected' : '';
$status_badge = ['live' => 'badge-success', 'draft' => 'badge-pending', 'ended' => 'badge-user'];
$claim_labels = ['key_sent' => 'Key sent', 'credit_applied' => 'Free year on', 'credit_pending' => 'Waiting on Stripe'];
$claim_badge = ['key_sent' => 'badge-user', 'credit_applied' => 'badge-success', 'credit_pending' => 'badge-banned'];
$matched_labels = ['list_email' => 'List email', 'list_number' => 'List number', 'domain' => 'Email domain', 'number' => 'Membership number'];
$order_badge = ['paid' => 'badge-success', 'open' => 'badge-pending', 'refunded' => 'badge-banned'];
$query = fn(array $change): string => '?' . http_build_query(array_filter(array_merge(
    ['status' => $status_filter, 'claims_partner' => $claims_partner ?: '', 'claims_status' => $claims_status],
    $change
), fn($v) => $v !== '' && $v !== null));
$p = $partner_form ?? [];
$d = $discount_form ?? [];
$d_plans = isset($d['plans']) ? explode(',', (string) $d['plans']) : array_keys(PARTNER_ADMIN_PLANS);
?>
<link rel="stylesheet" href="style.css">

<div class="container partners-admin">
    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="success-message"><?= $h($_SESSION['success_message']) ?></div>
        <?php unset($_SESSION['success_message']); ?>
    <?php endif; ?>
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="error-message"><?= $h($_SESSION['error_message']) ?></div>
        <?php unset($_SESSION['error_message']); ?>
    <?php endif; ?>

    <?php if ($tables_missing): ?>
        <div class="pa-alert" role="alert">
            <strong>The partner kit tables aren't in the database yet.</strong>
            Run the Partner kit section of mysql_schema.sql in HeidiSQL, then reload this page.
        </div>
    <?php endif; ?>

    <div class="stats-grid">
        <div class="stat-card"><h3>Live partners</h3><div class="value"><?= number_format($totals['live']) ?></div></div>
        <div class="stat-card"><h3>Member claims</h3><div class="value"><?= number_format($totals['claims']) ?></div></div>
        <div class="stat-card"><h3>Free years waiting</h3><div class="value"><?= number_format($totals['pending']) ?></div><div class="subtext">Stripe didn't take them yet</div></div>
        <div class="stat-card"><h3>Active codes</h3><div class="value"><?= number_format($totals['codes']) ?></div></div>
        <div class="stat-card"><h3>Keys sold</h3><div class="value"><?= number_format($totals['keys']) ?></div><div class="subtext">in paid bulk orders</div></div>
    </div>

    <div class="section-tabs">
        <?php foreach ($tabs as $id => $label): ?>
            <button type="button" class="section-tab<?= $tab === $id ? ' active' : '' ?>" data-tab="<?= $id ?>"><?= $h($label) ?></button>
        <?php endforeach; ?>
    </div>

    <!-- Partners -->
    <div id="partners" class="tab-content<?= $tab === 'partners' ? ' active' : '' ?>">
        <div class="table-container">
            <details class="pa-form-panel"<?= $partner_form !== null ? ' open' : '' ?>>
                <summary><h2><?= !empty($p['id']) ? 'Edit ' . $h($p['name']) : 'Add a partner' ?></h2></summary>
                <?php if ($form_errors !== [] && $tab === 'partners'): ?>
                    <div class="pa-alert" role="alert"><?= implode('<br>', array_map($h, $form_errors)) ?></div>
                <?php endif; ?>
                <form method="POST" class="pa-form">
                    <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
                    <input type="hidden" name="action" value="save_partner">
                    <input type="hidden" name="partner_id" value="<?= $h($p['id'] ?? '') ?>">

                    <div class="pa-grid">
                        <div class="form-group">
                            <label for="pa-name">Name</label>
                            <input type="text" id="pa-name" name="name" maxlength="150" required value="<?= $h($p['name'] ?? '') ?>" placeholder="Prairie Bookkeepers Association">
                        </div>
                        <div class="form-group">
                            <label for="pa-slug">Page address</label>
                            <div class="pa-prefixed"><span>/partners/</span><input type="text" id="pa-slug" name="slug" maxlength="40" required pattern="[a-z0-9]([a-z0-9\-]*[a-z0-9])?" value="<?= $h($p['slug'] ?? '') ?>" placeholder="pba"></div>
                        </div>
                        <div class="form-group">
                            <label for="pa-source">Tracking code</label>
                            <div class="pa-prefixed"><span>?source=</span><input type="text" id="pa-source" name="source_code" maxlength="100" value="<?= $h($p['source_code'] ?? '') ?>" placeholder="Same as the address"></div>
                        </div>
                        <div class="form-group">
                            <label for="pa-badge">Badge</label>
                            <div class="pa-inline">
                                <input type="text" id="pa-badge" name="badge_text" maxlength="6" value="<?= $h($p['badge_text'] ?? '') ?>" placeholder="Initials">
                                <select name="badge_color" aria-label="Badge colour">
                                    <?php foreach (PARTNER_BADGE_COLORS as $color): ?>
                                        <option value="<?= $color ?>"<?= $selected($p['badge_color'] ?? 'emerald', $color) ?>><?= ucfirst($color) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="pa-status">Status</label>
                            <select id="pa-status" name="status">
                                <?php foreach (['draft' => 'Draft, page closed', 'live' => 'Live', 'ended' => 'Ended'] as $value => $label): ?>
                                    <option value="<?= $value ?>"<?= $selected($p['status'] ?? 'draft', $value) ?>><?= $label ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (!empty($p['launched_at'])): ?><small>Live since <?= $h($date($p['launched_at'])) ?></small><?php endif; ?>
                        </div>
                        <div class="form-group">
                            <label for="pa-offer">Offer</label>
                            <select id="pa-offer" name="offer">
                                <option value="free_year"<?= $selected($p['offer'] ?? 'free_year', 'free_year') ?>>Members claim a free key</option>
                                <option value="code"<?= $selected($p['offer'] ?? '', 'code') ?>>Members use a checkout code</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="pa-months">Months in each key</label>
                            <input type="number" id="pa-months" name="offer_months" min="1" max="36" value="<?= $h($p['offer_months'] ?? 12) ?>">
                        </div>
                        <div class="form-group">
                            <label for="pa-plan">Plan in each key</label>
                            <select id="pa-plan" name="plan_tier">
                                <?php foreach (PARTNER_ADMIN_PLANS as $value => $label): ?>
                                    <option value="<?= $value ?>"<?= $selected($p['plan_tier'] ?? 'premium', $value) ?>><?= $label ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="pa-discount">Checkout code, for a code offer</label>
                            <select id="pa-discount" name="discount_id">
                                <option value="">None</option>
                                <?php foreach ($discounts as $row): ?>
                                    <option value="<?= (int) $row['id'] ?>"<?= $selected($p['discount_id'] ?? '', $row['id']) ?>><?= $h($row['code'] . ' (' . ($row['partner_name'] ?: $row['label']) . ')') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <h3 class="pa-subhead">Member checks</h3>
                    <p class="pa-muted">A claim passes on any check that is on. Only a key offer uses them.</p>
                    <div class="pa-grid">
                        <label class="pa-check"><input type="checkbox" name="check_list" value="1"<?= $checked($p['check_list'] ?? 1) ?>> Member list</label>
                        <label class="pa-check"><input type="checkbox" name="check_number" value="1"<?= $checked($p['check_number'] ?? 0) ?>> Membership number</label>
                        <label class="pa-check"><input type="checkbox" name="check_domain" value="1"<?= $checked($p['check_domain'] ?? 0) ?>> Email domain</label>
                        <div class="form-group">
                            <label for="pa-domains">Email domains</label>
                            <input type="text" id="pa-domains" name="email_domains" maxlength="500" value="<?= $h($p['email_domains'] ?? '') ?>" placeholder="prairiebookkeepers.ca">
                        </div>
                        <div class="form-group">
                            <label for="pa-number-label">Membership number label</label>
                            <input type="text" id="pa-number-label" name="number_label" maxlength="60" value="<?= $h($p['number_label'] ?? 'Membership number') ?>">
                        </div>
                        <div class="form-group">
                            <label for="pa-number-example">Sample number</label>
                            <input type="text" id="pa-number-example" name="number_example" maxlength="40" value="<?= $h($p['number_example'] ?? '') ?>" placeholder="PBA-04127">
                        </div>
                    </div>

                    <h3 class="pa-subhead">Monthly report</h3>
                    <div class="pa-grid">
                        <div class="form-group">
                            <label for="pa-report-name">Contact name</label>
                            <input type="text" id="pa-report-name" name="report_name" maxlength="100" value="<?= $h($p['report_name'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label for="pa-report-email">Contact email</label>
                            <input type="email" id="pa-report-email" name="report_email" maxlength="255" value="<?= $h($p['report_email'] ?? '') ?>">
                        </div>
                        <label class="pa-check"><input type="checkbox" name="report_enabled" value="1"<?= $checked($p['report_enabled'] ?? 1) ?>> Send it on the 1st of each month</label>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-blue"><?= !empty($p['id']) ? 'Save partner' : 'Add partner' ?></button>
                        <?php if ($partner_form !== null): ?><a href="?tab=partners" class="btn btn-gray">Cancel</a><?php endif; ?>
                    </div>
                </form>
            </details>
        </div>

        <div data-live-region>
            <div class="table-container">
                <div class="table-header-actions pa-table-head">
                    <h2>Partners</h2>
                    <div class="control-pills" data-live-filter>
                        <?php foreach (['' => 'All', 'live' => 'Live', 'draft' => 'Draft', 'ended' => 'Ended'] as $value => $label): ?>
                            <a href="<?= $h($query(['status' => $value])) ?>" class="control-pill<?= $status_filter === $value ? ' active' : '' ?>"><?= $label ?></a>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php if ($partners === []): ?>
                    <p class="pa-muted"><?= $status_filter === '' ? 'No partners yet. Add the first one above.' : 'No partners with this status.' ?></p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table">
                            <thead><tr><th>Partner</th><th>Page</th><th>Status</th><th>Offer</th><th>Claims</th><th>On list</th><th>Accounts</th><th>Actions</th></tr></thead>
                            <tbody>
                                <?php foreach ($partners as $row): ?>
                                    <tr>
                                        <td><span class="pa-chip pa-chip-<?= $h(partner_badge_color($row)) ?>"><?= $h(partner_badge_text($row)) ?></span> <?= $h($row['name']) ?></td>
                                        <td><a class="link" href="../../partners/<?= $h($row['slug']) ?>/" target="_blank" rel="noopener">/partners/<?= $h($row['slug']) ?>/</a><br><code>?source=<?= $h($row['source_code']) ?></code></td>
                                        <td><span class="badge <?= $status_badge[$row['status']] ?? 'badge-user' ?>"><?= $h(ucfirst($row['status'])) ?></span></td>
                                        <td>
                                            <?php if ($row['offer'] === 'code'): ?>
                                                Code <code><?= $h($row['discount_code'] ?? 'missing') ?></code>
                                            <?php else: ?>
                                                <?= (int) $row['offer_months'] ?> months of <?= $h(PARTNER_ADMIN_PLANS[$row['plan_tier']] ?? 'Premium') ?>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= number_format((int) $row['claims']) ?></td>
                                        <td><?= (int) $row['check_list'] === 1 ? number_format((int) $row['members']) : '<span class="pa-muted">Not used</span>' ?></td>
                                        <td><?= number_format((int) $row['accounts']) ?></td>
                                        <td>
                                            <div class="action-buttons">
                                                <a href="?tab=partners&amp;edit=<?= (int) $row['id'] ?>" class="btn btn-small btn-blue">Edit</a>
                                                <?php if ($row['offer'] === 'code' && empty($row['discount_code'])): ?>
                                                    <a href="?tab=codes&amp;new_code_for=<?= (int) $row['id'] ?>" class="btn btn-small btn-gray">Make code</a>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Dashboard accounts -->
    <div id="users" class="tab-content<?= $tab === 'users' ? ' active' : '' ?>">
        <div class="table-container">
            <h2>Link an account</h2>
            <p class="pa-muted">A linked Argo account opens the partner dashboard at /partners/dashboard/ once signed in. The person signs up on the site first.</p>
            <form method="POST" class="pa-inline-form">
                <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
                <input type="hidden" name="action" value="link_user">
                <select name="partner_id" required aria-label="Partner">
                    <option value="">Partner</option>
                    <?php foreach ($partner_options as $id => $name): ?>
                        <option value="<?= (int) $id ?>"><?= $h($name) ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="text" name="login" required placeholder="Email or username" aria-label="Email or username">
                <button type="submit" class="btn btn-blue">Link account</button>
            </form>
        </div>
        <div class="table-container">
            <h2>Linked accounts</h2>
            <?php if ($partner_users === []): ?>
                <p class="pa-muted">No accounts are linked to a partner yet.</p>
            <?php else: ?>
                <table class="table">
                    <thead><tr><th>Partner</th><th>Account</th><th>Email</th><th>Linked</th><th>Actions</th></tr></thead>
                    <tbody>
                        <?php foreach ($partner_users as $row): ?>
                            <tr>
                                <td><?= $h($row['partner_name']) ?></td>
                                <td><?= $h($row['username'] ?? 'Deleted account') ?></td>
                                <td><?= $h($row['email'] ?? '') ?></td>
                                <td><?= $h($date($row['created_at'])) ?></td>
                                <td>
                                    <form method="POST" onsubmit="return confirm('Unlink this account? It can no longer open the partner dashboard.');">
                                        <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
                                        <input type="hidden" name="action" value="unlink_user">
                                        <input type="hidden" name="partner_id" value="<?= (int) $row['partner_id'] ?>">
                                        <input type="hidden" name="user_id" value="<?= (int) $row['user_id'] ?>">
                                        <button type="submit" class="btn btn-small btn-red">Unlink</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>

    <!-- Checkout codes -->
    <div id="codes" class="tab-content<?= $tab === 'codes' ? ' active' : '' ?>">
        <div class="table-container">
            <details class="pa-form-panel"<?= $discount_form !== null ? ' open' : '' ?>>
                <summary><h2><?= !empty($d['id']) ? 'Edit code ' . $h($d['code']) : 'Add a checkout code' ?></h2></summary>
                <?php if ($form_errors !== [] && $tab === 'codes'): ?>
                    <div class="pa-alert" role="alert"><?= implode('<br>', array_map($h, $form_errors)) ?></div>
                <?php endif; ?>
                <p class="pa-muted">The buyer enters the code on the review page before Stripe. Free months come first, and the percentage's months count from checkout, free months included. Three free months then 30% off the first year is 3 free months, 30%, for 12 months.</p>
                <form method="POST" class="pa-form">
                    <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
                    <input type="hidden" name="action" value="save_discount">
                    <input type="hidden" name="discount_id" value="<?= $h($d['id'] ?? '') ?>">
                    <div class="pa-grid">
                        <div class="form-group">
                            <label for="dc-code">Code</label>
                            <input type="text" id="dc-code" name="code" maxlength="40" required value="<?= $h($d['code'] ?? '') ?>" placeholder="PRAIRIEBIZ" class="pa-mono">
                        </div>
                        <div class="form-group">
                            <label for="dc-type">Kind</label>
                            <select id="dc-type" name="code_type">
                                <?php foreach (checkout_discount_types() as $value => $type): ?>
                                    <option value="<?= $h($value) ?>"<?= $selected($d['code_type'] ?? 'partner', $value) ?>><?= $h($type['label']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="dc-partner">Partner</label>
                            <select id="dc-partner" name="partner_id">
                                <option value="">None</option>
                                <?php foreach ($partner_options as $id => $name): ?>
                                    <option value="<?= (int) $id ?>"<?= $selected($d['partner_id'] ?? '', $id) ?>><?= $h($name) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="dc-label">Label</label>
                            <input type="text" id="dc-label" name="label" maxlength="150" required value="<?= $h($d['label'] ?? '') ?>" placeholder="Prairie Business Advice Centre">
                        </div>
                        <div class="form-group">
                            <label for="dc-owner">Owner, for a code with no partner</label>
                            <input type="text" id="dc-owner" name="owner_ref" maxlength="100" value="<?= $h($d['owner_ref'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label for="dc-free">Free months</label>
                            <input type="number" id="dc-free" name="free_months" min="0" max="24" value="<?= $h($d['free_months'] ?? 0) ?>">
                        </div>
                        <div class="form-group">
                            <label for="dc-percent">Percent off</label>
                            <input type="number" id="dc-percent" name="percent_off" min="0" max="100" step="0.01" value="<?= $h(isset($d['percent_off']) ? rtrim(rtrim(number_format((float) $d['percent_off'], 2, '.', ''), '0'), '.') : 0) ?>">
                        </div>
                        <div class="form-group">
                            <label for="dc-months">Percent lasts (months from checkout)</label>
                            <input type="number" id="dc-months" name="percent_off_months" min="1" max="255" value="<?= $h($d['percent_off_months'] ?? '') ?>" placeholder="Blank for as long as they subscribe">
                        </div>
                        <div class="form-group">
                            <label for="dc-expires">Stops working after</label>
                            <input type="date" id="dc-expires" name="expires_at" value="<?= $h(!empty($d['expires_at']) ? substr((string) $d['expires_at'], 0, 10) : '') ?>">
                        </div>
                    </div>
                    <div class="pa-grid">
                        <?php foreach (PARTNER_ADMIN_PLANS as $value => $label): ?>
                            <label class="pa-check"><input type="checkbox" name="plans[]" value="<?= $value ?>"<?= in_array($value, $d_plans, true) ? ' checked' : '' ?>> Works on <?= $h($label) ?></label>
                        <?php endforeach; ?>
                        <label class="pa-check"><input type="checkbox" name="new_customers_only" value="1"<?= $checked($d['new_customers_only'] ?? 1) ?>> New subscribers only</label>
                        <label class="pa-check"><input type="checkbox" name="active" value="1"<?= $checked($d['active'] ?? 1) ?>> Active</label>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-blue"><?= !empty($d['id']) ? 'Save code' : 'Add code' ?></button>
                        <?php if ($discount_form !== null): ?><a href="?tab=codes" class="btn btn-gray">Cancel</a><?php endif; ?>
                    </div>
                </form>
            </details>
        </div>
        <div class="table-container">
            <h2>Checkout codes</h2>
            <?php if ($discounts === []): ?>
                <p class="pa-muted">No checkout codes yet.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table">
                        <thead><tr><th>Code</th><th>Whose offer</th><th>Monthly</th><th>Yearly</th><th>Buyers</th><th>Status</th><th>Actions</th></tr></thead>
                        <tbody>
                            <?php foreach ($discounts as $row):
                                $off = !(int) $row['active'] || ($row['expires_at'] !== null && strtotime($row['expires_at']) < time());
                            ?>
                                <tr>
                                    <td><code><?= $h($row['code']) ?></code><br><span class="pa-muted"><?= $h(checkout_discount_type($row['code_type'])['label']) ?></span></td>
                                    <td><?= $h($row['partner_name'] ?: $row['label']) ?><?= $row['owner_ref'] ? '<br><span class="pa-muted">' . $h($row['owner_ref']) . '</span>' : '' ?></td>
                                    <td class="pa-preview"><?= $h($discount_previews[$row['id']]['monthly'] ?? '') ?></td>
                                    <td class="pa-preview"><?= $h($discount_previews[$row['id']]['yearly'] ?? '') ?></td>
                                    <td><?= number_format((int) $row['uses']) ?></td>
                                    <td>
                                        <span class="badge <?= $off ? 'badge-user' : 'badge-success' ?>"><?= !(int) $row['active'] ? 'Off' : ($off ? 'Expired' : 'Active') ?></span>
                                        <?php if ($row['expires_at']): ?><br><span class="pa-muted">until <?= $h($date($row['expires_at'])) ?></span><?php endif; ?>
                                    </td>
                                    <td><a href="?tab=codes&amp;edit_code=<?= (int) $row['id'] ?>" class="btn btn-small btn-blue">Edit</a></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Claims -->
    <div id="claims" class="tab-content<?= $tab === 'claims' ? ' active' : '' ?>">
        <div data-live-region>
            <div class="table-container">
                <div class="table-header-actions pa-table-head">
                    <h2>Member claims</h2>
                    <form method="GET" class="pa-filters" data-live-filter>
                        <input type="hidden" name="status" value="<?= $h($status_filter) ?>">
                        <input type="hidden" name="claims_status" value="<?= $h($claims_status) ?>">
                        <select name="claims_partner" class="control-select" aria-label="Partner" onchange="this.form.requestSubmit()">
                            <option value="">All partners</option>
                            <?php foreach ($partner_options as $id => $name): ?>
                                <option value="<?= (int) $id ?>"<?= $selected($claims_partner, $id) ?>><?= $h($name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                    <div class="control-pills" data-live-filter>
                        <?php foreach (['' => 'All', 'key_sent' => 'Key sent', 'credit_applied' => 'Free year on', 'credit_pending' => 'Waiting'] as $value => $label): ?>
                            <a href="<?= $h($query(['claims_status' => $value])) ?>" class="control-pill<?= $claims_status === $value ? ' active' : '' ?>"><?= $label ?></a>
                        <?php endforeach; ?>
                    </div>
                </div>
                <p class="pa-muted">The latest 200. Partners see the membership number, date and key status, never the email.</p>
                <?php if ($claims === []): ?>
                    <p class="pa-muted">No claims match.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table">
                            <thead><tr><th>Claimed</th><th>Partner</th><th>Email</th><th>Number</th><th>Matched by</th><th>Status</th><th>Sent</th><th>Actions</th></tr></thead>
                            <tbody>
                                <?php foreach ($claims as $row): ?>
                                    <tr>
                                        <td><?= admin_time_html(strtotime($row['created_at'])) ?></td>
                                        <td><?= $h($row['partner_name']) ?></td>
                                        <td><?= $h($row['email']) ?></td>
                                        <td><code><?= $h(partner_claim_number($row)) ?></code></td>
                                        <td><?= $h($matched_labels[$row['matched_by']] ?? $row['matched_by']) ?></td>
                                        <td>
                                            <span class="badge <?= $claim_badge[$row['free_year_status']] ?? 'badge-user' ?>"><?= $h($claim_labels[$row['free_year_status']] ?? $row['free_year_status']) ?></span>
                                            <?php if ($row['free_year_status'] === 'key_sent'): ?>
                                                <br><span class="pa-muted"><?= $row['redeemed_at'] ? 'Entered ' . $h($date($row['redeemed_at'])) : 'Not entered yet' ?></span>
                                            <?php elseif ($row['free_year_ends_at']): ?>
                                                <br><span class="pa-muted">until <?= $h($date($row['free_year_ends_at'])) ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= (int) $row['sent_count'] ?></td>
                                        <td>
                                            <?php if ($row['free_year_status'] === 'credit_pending'): ?>
                                                <form method="POST">
                                                    <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
                                                    <input type="hidden" name="action" value="retry_credit">
                                                    <input type="hidden" name="claim_id" value="<?= (int) $row['id'] ?>">
                                                    <button type="submit" class="btn btn-small btn-blue">Retry</button>
                                                </form>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Agreements -->
    <div id="agreements" class="tab-content<?= $tab === 'agreements' ? ' active' : '' ?>">
        <div class="table-container">
            <h2>Signed data processing agreements</h2>
            <?php if ($signatures === []): ?>
                <p class="pa-muted">No agreements signed yet. Partners sign at /legal/dpa.php.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table">
                        <thead><tr><th>Signed</th><th>Organisation</th><th>Signer</th><th>Role</th><th>Email</th><th>Version</th><th>IP</th></tr></thead>
                        <tbody>
                            <?php foreach ($signatures as $row): ?>
                                <tr>
                                    <td><?= admin_time_html(strtotime($row['signed_at'])) ?></td>
                                    <td><?= $h($row['organisation']) ?><?= $row['partner_name'] && $row['partner_name'] !== $row['organisation'] ? '<br><span class="pa-muted">' . $h($row['partner_name']) . '</span>' : '' ?></td>
                                    <td><?= $h($row['signer_name']) ?></td>
                                    <td><?= $h($row['signer_role']) ?></td>
                                    <td><?= $h($row['signer_email']) ?></td>
                                    <td><?= $h($row['agreement_version']) ?></td>
                                    <td><code><?= $h($row['ip_address'] ?? '') ?></code></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Key orders -->
    <div id="orders" class="tab-content<?= $tab === 'orders' ? ' active' : '' ?>">
        <div class="table-container">
            <h2>Bulk key orders</h2>
            <?php if ($orders === []): ?>
                <p class="pa-muted">No key orders yet. Organisations buy them at /pricing/keys/.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table">
                        <thead><tr><th>Ordered</th><th>Organisation</th><th>Account</th><th>Keys</th><th>Per key</th><th>Total</th><th>Status</th><th>Sent</th></tr></thead>
                        <tbody>
                            <?php foreach ($orders as $row): ?>
                                <tr>
                                    <td><?= admin_time_html(strtotime($row['created_at'])) ?></td>
                                    <td><?= $h($row['organisation']) ?></td>
                                    <td><?= $h($row['username'] ?? 'Deleted account') ?><br><span class="pa-muted"><?= $h($row['email'] ?? '') ?></span></td>
                                    <td><?= number_format((int) $row['quantity']) ?></td>
                                    <td>$<?= number_format((float) $row['unit_price'], 2) ?></td>
                                    <td>$<?= number_format((float) $row['total'], 2) ?> CAD</td>
                                    <td>
                                        <span class="badge <?= $order_badge[$row['status']] ?? 'badge-user' ?>"><?= $h(ucfirst($row['status'])) ?></span>
                                        <?php if ($row['paid_at']): ?><br><span class="pa-muted"><?= $h($date($row['paid_at'])) ?></span><?php endif; ?>
                                    </td>
                                    <td><?= number_format((int) $row['keys_sent']) ?> of <?= number_format((int) $row['keys_made']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
