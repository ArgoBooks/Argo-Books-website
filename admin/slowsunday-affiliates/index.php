<?php
require_once __DIR__ . '/../admin_session.php';
require_once __DIR__ . '/../../db_connect.php';
require_once __DIR__ . '/../../slowsunday/lib/affiliates.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: ../login.php');
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$page_title = 'Slow Sunday affiliates';
$page_description = 'Creator applications, what each affiliate has earned, and payouts.';

$affiliates = [];
$tableMissing = false;
try {
    $affiliates = slowsunday_affiliates_overview($pdo);
} catch (PDOException $e) {
    $tableMissing = true;
    error_log('admin slowsunday-affiliates: ' . $e->getMessage());
}
$waiting = array_values(array_filter($affiliates, fn (array $a): bool => $a['status'] === 'pending'));
$decided = array_values(array_filter($affiliates, fn (array $a): bool => $a['status'] !== 'pending'));

function ssa_h(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function ssa_money(int $cents): string
{
    return 'CA$' . number_format($cents / 100, 2);
}

// Only a web address becomes a link, so nothing an applicant typed can run as script.
function ssa_channel(?string $url): string
{
    if ((string) $url === '') {
        return '<span class="ssa-note">none</span>';
    }
    return preg_match('#^https?://#i', $url) === 1
        ? '<a href="' . ssa_h($url) . '" target="_blank" rel="noopener noreferrer nofollow">' . ssa_h($url) . '</a>'
        : ssa_h($url);
}

include __DIR__ . '/../admin_header.php';
?>

<meta name="csrf-token" content="<?= ssa_h($_SESSION['csrf_token']) ?>">
<link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">

<?php if ($tableMissing): ?>
    <div class="empty-state">
        <strong>The affiliate tables were not found.</strong>
        Run the HeidiSQL block in read-me/Slow-sunday-store.md.
    </div>
<?php else: ?>

<div class="ssa-notice" id="ssaNotice" role="status" hidden></div>

<div data-live-region>
<div class="table-container">
    <h2>Applications waiting (<?= count($waiting) ?>)</h2>
    <div class="table-responsive">
        <table class="ssa-table">
            <thead>
                <tr><th>Name</th><th>Channel</th><th>What they wrote</th><th>Applied</th><th></th></tr>
            </thead>
            <tbody>
            <?php if (!$waiting): ?>
                <tr><td colspan="5" class="ssa-note">No applications are waiting.</td></tr>
            <?php endif; ?>
            <?php foreach ($waiting as $a): ?>
                <tr data-affiliate="<?= (int) $a['id'] ?>">
                    <td><strong><?= ssa_h($a['name']) ?></strong><div class="ssa-note"><?= ssa_h($a['email']) ?></div></td>
                    <td class="ssa-wrap"><?= ssa_channel($a['channel_url']) ?></td>
                    <td class="ssa-wrap ssa-pitch"><?= ssa_h($a['pitch']) ?></td>
                    <td><?= ssa_h(substr((string) $a['created_at'], 0, 10)) ?></td>
                    <td class="ssa-actions">
                        <button type="button" class="btn ssa-btn" data-do="approve" data-ask="Approve and email them their link?">Approve</button>
                        <button type="button" class="btn ssa-btn ssa-btn-ghost" data-do="decline" data-ask="Turn them down by email?">Turn down</button>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="table-container">
    <h2>Affiliates</h2>
    <p class="ssa-note">A sale is pending for <?= SLOWSUNDAY_PAYOUT_WAIT_DAYS ?> days, then payable. Send the money by PayPal first, then press Mark paid. The least you can pay is <?= ssa_money(SLOWSUNDAY_PAYOUT_MINIMUM_CENTS) ?>.</p>
    <div class="table-responsive">
        <table class="ssa-table">
            <thead>
                <tr><th>Code</th><th>Name</th><th>Status</th><th>Clicks</th><th>Sales</th><th>Pending</th><th>Payable</th><th>Paid</th><th>PayPal email</th><th></th></tr>
            </thead>
            <tbody>
            <?php if (!$decided): ?>
                <tr><td colspan="10" class="ssa-note">No affiliates yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($decided as $a): ?>
                <tr data-affiliate="<?= (int) $a['id'] ?>" data-cents="<?= $a['payable'] ?>">
                    <td class="ssa-code"><?= ssa_h($a['code']) ?></td>
                    <td><?= ssa_h($a['name']) ?><div class="ssa-note"><?= ssa_h($a['email']) ?></div></td>
                    <td><span class="badge <?= $a['status'] === 'active' ? 'badge-success' : 'badge-pending' ?>"><?= $a['status'] === 'active' ? 'Active' : 'Turned down' ?></span></td>
                    <td><?= number_format($a['clicks']) ?></td>
                    <td><?= number_format($a['sales']) ?></td>
                    <td><?= ssa_money($a['pending']) ?></td>
                    <td><?= ssa_money($a['payable']) ?></td>
                    <td><?= ssa_money($a['paid']) ?></td>
                    <td><?= $a['paypal_email'] ? ssa_h($a['paypal_email']) : '<span class="ssa-note">not given</span>' ?></td>
                    <td class="ssa-actions">
                        <?php if ($a['payable'] >= SLOWSUNDAY_PAYOUT_MINIMUM_CENTS): ?>
                        <button type="button" class="btn ssa-btn" data-do="mark_paid" data-ask="Record <?= ssa_money($a['payable']) ?> as sent?">Mark paid</button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
</div>

<script src="affiliates.js?v=<?= filemtime(__DIR__ . '/affiliates.js') ?>"></script>

<?php endif; ?>
</body>
</html>
