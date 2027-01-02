<?php
// The Refer a friend card on My Account, drawn from refer_summary() in $refer.
if (!isset($refer)) {
    return;
}
$refer_date = function (?string $day, bool $with_year = true): string {
    $date = $day !== null ? DateTimeImmutable::createFromFormat('!Y-m-d', $day) : false;
    return $date ? $date->format($with_year ? 'F j, Y' : 'F j') : '';
};
$refer_badges = [
    'free_month' => 'Free month',
    'paying' => 'Paying',
    'month_earned' => 'Month earned',
    'not_paying' => 'Not paying',
    'no_month' => 'No free month',
];
$refer_panel = null;
$months = $refer['months'];
$count = max(1, (int) $months['count']);
$free_months = $count === 1 ? '1 free month' : "$count free months";
if ($months['state'] === 'moved') {
    $refer_panel = "$free_months added to your plan. Your next payment moves from "
        . $refer_date($months['moved_from'], false) . ' to ' . $refer_date($months['moved_to']) . '.';
} elseif ($months['state'] === 'premium_on') {
    $refer_panel = 'Premium is on until ' . $refer_date($months['premium_until']) . '. '
        . ($count === 1 ? "That's your free month." : "That's your $count free months, one after the other.")
        . ' Then you go back to the Free plan, with nothing to cancel.';
} elseif ($months['state'] === 'saved') {
    $refer_panel = "$free_months waiting. " . ($count === 1 ? 'It starts' : 'They start') . ' when your current Premium ends.';
}
?>
        <section class="account-card account-refer">
            <h2>Refer a friend</h2>
            <p class="account-refer-intro">Your friend gets their first month of Premium free. When they have paid for a full month, you get a month free too.</p>

            <div class="account-refer-link">
                <input type="text" readonly value="<?php echo htmlspecialchars($refer['link']); ?>" aria-label="Your link">
                <button type="button" class="btn btn-blue" id="refer-copy" data-url="<?php echo htmlspecialchars($refer['url']); ?>">Copy link</button>
            </div>

            <div class="account-refer-counts">
                <div><strong><?php echo (int) $refer['joined']; ?></strong><span>Friends joined</span></div>
                <div><strong><?php echo (int) $refer['paying']; ?></strong><span>Paying</span></div>
                <div><strong><?php echo (int) $refer['months_earned']; ?></strong><span>Free months earned</span></div>
            </div>

            <?php if ($refer_panel !== null): ?>
                <p class="account-refer-panel"><?= svg_icon('check', 18) ?><span><?php echo htmlspecialchars($refer_panel); ?></span></p>
            <?php else: ?>
                <p class="account-refer-how">Each free month turns on Premium in Argo Books, with no card needed. If you pay for Premium, your next payment moves back a month instead.</p>
            <?php endif; ?>

            <?php if ($refer['friends'] !== []): ?>
                <h3>Friends who joined</h3>
                <ul class="account-refer-friends">
                    <?php foreach ($refer['friends'] as $friend):
                        $friend_status = $friend['status'];
                        if ($friend_status === 'free_month') {
                            $detail = $friend['free_month_until'] ? 'On their free month until ' . $refer_date($friend['free_month_until'], false) . '.' : '';
                        } elseif ($friend_status === 'paying') {
                            $detail = 'Paying since ' . $refer_date($friend['paying_since'], false) . '. Your free month comes on ' . $refer_date($friend['month_on'], false) . '.';
                        } elseif ($friend_status === 'month_earned') {
                            $detail = 'Paying since ' . $refer_date($friend['paying_since'], false) . '. Your free month came on ' . $refer_date($friend['month_on'], false) . '.';
                        } elseif ($friend_status === 'no_month') {
                            $detail = "Referring yourself doesn't earn a free month.";
                        } else {
                            $detail = $friend['free_month_until'] ? 'Their free month ended on ' . $refer_date($friend['free_month_until'], false) . '.' : '';
                        }
                    ?>
                        <li>
                            <span class="account-refer-friend-text">
                                <span class="account-refer-friend-title">Joined <?php echo htmlspecialchars($refer_date($friend['joined'])); ?></span>
                                <?php if ($detail !== ''): ?>
                                    <span class="account-refer-friend-detail"><?php echo htmlspecialchars($detail); ?></span>
                                <?php endif; ?>
                            </span>
                            <span class="account-refer-badge refer-<?php echo htmlspecialchars($friend_status); ?>"><?php echo htmlspecialchars($refer_badges[$friend_status] ?? ''); ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <p class="account-refer-footer">Friends show here by the day they joined, never by name. <a href="<?php echo htmlspecialchars($refer['terms_url']); ?>">Referral terms</a></p>
            <?php else: ?>
                <p class="account-refer-footer">Nobody has joined through your link yet. Friends show here by the day they joined, never by name. <a href="<?php echo htmlspecialchars($refer['terms_url']); ?>">Referral terms</a></p>
            <?php endif; ?>
        </section>
        <script>
            (function () {
                const button = document.getElementById('refer-copy');
                button.addEventListener('click', function () {
                    navigator.clipboard.writeText(button.dataset.url).then(function () {
                        button.textContent = 'Copied';
                        setTimeout(function () { button.textContent = 'Copy link'; }, 2000);
                    });
                });
            })();
        </script>
