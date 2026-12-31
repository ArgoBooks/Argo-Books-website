<?php
// The Accountants tab of the affiliates admin: the membership check queue, verified accountants and each one's clients.
require_once __DIR__ . '/../../accountant_functions.php';
require_once __DIR__ . '/../../accountant_emails.php';

/** Verifies or declines an accountant, then returns to the Accountants tab. */
function accountants_tab_handle_post(string $action, array $affiliate, string $admin_username): void
{
    global $pdo;
    $env = current_environment();
    if ($action === 'accountant_approve' && $affiliate['status'] !== 'approved') {
        $pdo->prepare("UPDATE affiliates SET status = 'approved', verified_at = COALESCE(verified_at, NOW()), reviewed_at = NOW(), reviewed_by = ?, review_notes = NULL WHERE id = ? AND environment = ?")
            ->execute([$admin_username, $affiliate['id'], $env]);
        $fresh = get_affiliate_by_id((int) $affiliate['id'], $env);
        accountant_ensure_referral_link($fresh);
        accountant_refresh_level($fresh);
        send_accountant_verified_email($fresh, accountant_account_email($fresh));
        $_SESSION['success_message'] = $affiliate['full_name'] . ' is verified. Their link, code and listing are live, and they have been emailed.';
    } elseif ($action === 'accountant_decline' && $affiliate['status'] !== 'rejected') {
        $notes = mb_substr(trim((string) ($_POST['review_notes'] ?? '')), 0, 1000);
        $pdo->prepare("UPDATE affiliates SET status = 'rejected', level = NULL, reviewed_at = NOW(), reviewed_by = ?, review_notes = ? WHERE id = ? AND environment = ?")
            ->execute([$admin_username, $notes ?: null, $affiliate['id'], $env]);
        $pdo->prepare('UPDATE referral_links SET is_active = 0 WHERE source_code = ?')->execute([$affiliate['source_code']]);
        send_accountant_declined_email($affiliate, accountant_account_email($affiliate), $notes);
        $_SESSION['success_message'] = $affiliate['full_name'] . ' is declined and has been emailed. Accountant mode keeps working for ' . ACCOUNTANT_DECLINED_GRACE_DAYS . ' days.';
    }
    header('Location: index.php?tab=accountants');
    exit;
}

/** The register link for an accountant's body, or null when the certificate has to be asked for. */
function accountants_tab_register(array $affiliate): ?string
{
    return accountant_body($affiliate['body_code'])['register'] ?? null;
}

function accountants_tab_render(string $csrf): void
{
    global $pdo;
    $env = current_environment();
    $stmt = $pdo->prepare("SELECT a.*, cu.email FROM affiliates a JOIN community_users cu ON cu.id = a.user_id
        WHERE a.environment = ? AND a.kind = 'accountant' ORDER BY a.status = 'pending' DESC, a.applied_at ASC");
    $stmt->execute([$env]);
    $rows = $stmt->fetchAll();
    $queue = array_values(array_filter($rows, fn($a) => $a['status'] === 'pending'));
    $members = array_values(array_filter($rows, fn($a) => $a['status'] !== 'pending'));

    $clientCounts = [];
    $counts = $pdo->prepare("SELECT c.affiliate_id, COUNT(*) AS linked, SUM(ps.subscription_id IS NOT NULL AND " . premium_entitled_sql('ps.') . ") AS premium
        FROM accountant_clients c LEFT JOIN premium_subscriptions ps ON ps.subscription_id = c.subscription_id AND ps.environment = c.environment
        WHERE c.environment = ? GROUP BY c.affiliate_id");
    $counts->execute([$env]);
    foreach ($counts->fetchAll() as $row) {
        $clientCounts[(int) $row['affiliate_id']] = ['linked' => (int) $row['linked'], 'premium' => (int) $row['premium']];
    }
    $verified = count(array_filter($members, fn($a) => $a['status'] === 'approved'));
    $gold = count(array_filter($members, fn($a) => $a['status'] === 'approved' && $a['level'] === 'gold'));
    $silver = count(array_filter($members, fn($a) => $a['status'] === 'approved' && $a['level'] === 'silver'));
    $linked = array_sum(array_column($clientCounts, 'linked'));
    $h = fn($text) => htmlspecialchars((string) $text);
    ?>
    <div class="stats-grid">
        <div class="stat-card"><h3>Waiting for the check</h3><div class="value"><?= count($queue) ?></div></div>
        <div class="stat-card"><h3>Verified</h3><div class="value"><?= $verified ?></div></div>
        <div class="stat-card"><h3>Gold</h3><div class="value"><?= $gold ?></div><div class="subtext"><?= ACCOUNTANT_GOLD_CLIENTS ?>+ clients on Premium</div></div>
        <div class="stat-card"><h3>Silver</h3><div class="value"><?= $silver ?></div><div class="subtext"><?= ACCOUNTANT_SILVER_CLIENTS ?>+ clients on Premium</div></div>
        <div class="stat-card"><h3>Clients linked</h3><div class="value"><?= $linked ?></div></div>
    </div>

    <div class="table-container">
        <div class="table-header-actions"><h2>Membership check</h2></div>
        <p class="subtext">Look each number up on the body's register before verifying. Where there is no register, ask for the membership certificate by replying to the application email.</p>
        <?php if (!$queue): ?>
            <p class="subtext">No accountants are waiting.</p>
        <?php else: ?>
        <table class="table">
            <thead><tr><th>Accountant</th><th>Country</th><th>Body</th><th>Number</th><th>Register</th><th>Joined</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($queue as $a): $register = accountants_tab_register($a); ?>
                <tr>
                    <td><a href="index.php?id=<?= (int) $a['id'] ?>" class="link"><?= $h($a['full_name']) ?></a><div class="subtext"><?= $h($a['firm_name']) ?> · <?= $h($a['email']) ?></div><?php if ($a['website']): ?><div class="subtext"><?= $h($a['website']) ?></div><?php endif; ?></td>
                    <td><?= $h($a['country']) ?><?= $a['region'] ? ', ' . $h(accountant_region_name((string) $a['country'], (string) $a['region'])) : '' ?></td>
                    <td><?= $h(accountant_body_label($a)) ?></td>
                    <td><code><?= $h($a['membership_number']) ?></code></td>
                    <td><?php if ($register): ?><a href="<?= $h($register) ?>" class="link" target="_blank" rel="noopener noreferrer">Open the register</a><?php else: ?><span class="badge badge-pending">Ask for the certificate</span><?php endif; ?></td>
                    <td><?= $h(date('M j, Y', strtotime((string) $a['applied_at']))) ?></td>
                    <td>
                        <div class="action-buttons">
                            <button type="button" class="btn btn-small btn-green" onclick="accountantVerify(<?= (int) $a['id'] ?>, <?= $h(json_encode($a['full_name'])) ?>)">Verify</button>
                            <button type="button" class="btn btn-small btn-red" onclick="accountantDecline(<?= (int) $a['id'] ?>)">Decline</button>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>

    <div class="table-container">
        <div class="table-header-actions"><h2>Accountants</h2></div>
        <?php if (!$members): ?>
            <p class="subtext">No accountants have been checked yet.</p>
        <?php else: ?>
        <table class="table">
            <thead><tr><th>Accountant</th><th>Status</th><th>Level</th><th>Code</th><th>Clients</th><th>On Premium</th><th>Reward</th><th>Listed</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($members as $a): $c = $clientCounts[(int) $a['id']] ?? ['linked' => 0, 'premium' => 0]; $state = accountant_state_for($a); ?>
                <tr>
                    <td><a href="index.php?id=<?= (int) $a['id'] ?>" class="link"><?= $h($a['full_name']) ?></a><div class="subtext"><?= $h($a['firm_name']) ?> · <?= $h(accountant_body_label($a)) ?></div></td>
                    <td><span class="badge <?= affiliate_status_badge_class($a['status']) ?>"><?= $h(ucfirst($state['state'])) ?></span><?php if ($state['state'] === 'declined'): ?><div class="subtext">access until <?= $h(date('M j, Y', strtotime((string) $state['declined_until']))) ?></div><?php endif; ?></td>
                    <td><?= $h($a['status'] === 'approved' ? accountant_level_label($a['level']) : '') ?></td>
                    <td><code><?= $h(accountant_code_from_source($a['source_code'])) ?></code></td>
                    <td><?= $c['linked'] ?></td>
                    <td><?= $c['premium'] ?></td>
                    <td><?= $a['reward_mode'] === 'client_discount' ? 'Half price for clients' : $h('Paid by ' . (payout_is_wise($a) ? 'Wise, ' . $a['payout_currency'] : 'PayPal')) ?></td>
                    <td><?= accountant_is_listed($a) ? '<a href="' . $h(accountant_profile_url($a)) . '" class="link" target="_blank" rel="noopener">Yes</a>' : 'No' ?></td>
                    <td>
                        <div class="action-buttons">
                            <a href="index.php?id=<?= (int) $a['id'] ?>" class="btn btn-small btn-blue">View</a>
                            <?php if ($a['status'] === 'rejected'): ?>
                            <button type="button" class="btn btn-small btn-green" onclick="accountantVerify(<?= (int) $a['id'] ?>, <?= $h(json_encode($a['full_name'])) ?>)">Verify</button>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>

    <div id="accountantDeclineModal" class="modal" style="display:none;">
        <div class="modal-content">
            <span class="modal-close" onclick="document.getElementById('accountantDeclineModal').style.display='none'">&times;</span>
            <h2>Decline accountant</h2>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <input type="hidden" name="action" value="accountant_decline">
                <input type="hidden" name="affiliate_id" id="accountantDeclineId">
                <div class="form-group">
                    <label for="accountant_review_notes">Reason (included in the email)</label>
                    <textarea name="review_notes" id="accountant_review_notes" rows="3" placeholder="We could not find your membership number on the register."></textarea>
                </div>
                <p class="subtext">Accountant mode keeps working for <?= ACCOUNTANT_DECLINED_GRACE_DAYS ?> days, then stops.</p>
                <div class="form-actions">
                    <button type="submit" class="btn btn-red">Decline &amp; email</button>
                    <button type="button" class="btn btn-gray" onclick="document.getElementById('accountantDeclineModal').style.display='none'">Cancel</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function accountantVerify(id, name) {
            if (!confirm('Verify ' + name + '? Their link, code and listing go live and they will be emailed.')) return;
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = '<input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="accountant_approve"><input type="hidden" name="affiliate_id" value="' + id + '">';
            document.body.appendChild(form);
            form.submit();
        }
        function accountantDecline(id) {
            document.getElementById('accountantDeclineId').value = id;
            document.getElementById('accountantDeclineModal').style.display = 'block';
        }
    </script>
    <?php
}

/** The accountant part of one affiliate's detail page: the membership details and the clients. */
function accountants_tab_render_detail(array $affiliate): void
{
    $clients = accountant_clients($affiliate);
    $register = accountants_tab_register($affiliate);
    $h = fn($text) => htmlspecialchars((string) $text);
    $via = ['link' => 'Link or code', 'invite' => 'Invited them', 'copy' => 'Sent them books', 'kept' => 'They keep the books'];
    ?>
    <div class="table-container">
        <h3>Argo accountants</h3>
        <p><?= $h($affiliate['full_name']) ?>, <?= $h($affiliate['firm_name']) ?> · <?= $h(accountant_body_label($affiliate)) ?>, number <code><?= $h($affiliate['membership_number']) ?></code>
            <?php if ($register): ?>· <a href="<?= $h($register) ?>" class="link" target="_blank" rel="noopener noreferrer">register</a><?php endif; ?></p>
        <p class="subtext">State: <?= $h(accountant_state_for($affiliate)['state']) ?> · level: <?= $h(accountant_level_label($affiliate['level'])) ?> · reward: <?= $affiliate['reward_mode'] === 'client_discount' ? 'half price for clients' : 'paid to them' ?> · licence <code><?= $h($affiliate['licence_key']) ?></code> on <?= count($affiliate['licence_key'] ? accountant_devices((string) $affiliate['licence_key']) : []) ?> of <?= ACCOUNTANT_MAX_COMPUTERS ?> computers</p>
        <?php if (!$clients): ?>
            <p class="subtext">No clients linked yet.</p>
        <?php else: ?>
        <table class="table">
            <thead><tr><th>Client</th><th>Linked</th><th>How</th><th>Plan</th><th>Credited</th><th>Reward</th></tr></thead>
            <tbody>
            <?php foreach ($clients as $c): ?>
                <tr>
                    <td><?= $h($c['company_name'] ?: '(no name)') ?><div class="subtext"><?= $h($c['owner_name']) ?></div></td>
                    <td><?= $h(date('M j, Y', strtotime((string) $c['linked_at']))) ?></td>
                    <td><?= $h($via[$c['linked_via']] ?? $c['linked_via']) ?></td>
                    <td><?= $c['on_premium'] ? $h(premium_plan_name((string) $c['plan_tier']) . ', ' . $c['billing_cycle']) : 'Free' ?></td>
                    <td><?= (int) $c['credited'] === 1 ? 'Yes' : ((int) $c['paying_before_link'] === 1 ? 'Paying before link' : 'No') ?></td>
                    <td><?= $c['money'] !== null ? '$' . number_format((float) $c['money'], 2) . ($c['reward_mode_at_start'] === 'client_discount' ? ' saved' : ' earned') : '' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
    <?php
}
