<?php
/**
 * The claim form and, once a claim is made, where the key went and what to do next.
 *
 * @var array $partner
 * @var string $state 'form' or 'sent'
 * @var string|null $status 'sent', 'already', 'credited' or 'credit_pending' on the sent page
 * @var array|null $claim
 * @var array $form ['email' => ..., 'number' => ...]
 * @var array $numberField from partner_number_field()
 * @var string $csrf
 * @var string|null $error
 * @var string|null $notice
 */
$months = max(1, (int) $partner['offer_months']);
$period = checkout_months_text($months);
$yearWord = $months === 12 ? 'free year' : 'free months';
$planName = premium_plan_name((string) $partner['plan_tier']);
$the = partner_name_ref($partner);
$The = partner_name_ref($partner, true);
$credit = in_array($status, ['credited', 'credit_pending'], true);
$heading = match (true) {
    $state === 'form' => $months === 12 ? "Claim your free year of $planName" : "Claim your $period of $planName",
    $status === 'credited' => "Your next $period are free",
    $status === 'credit_pending' => 'We are adding your free months',
    $status === 'already' => 'You have already claimed',
    default => 'Your key is on its way',
};
$pageTitle = ($state === 'form' ? 'Claim your ' . $yearWord : $heading) . ' - ' . $partner['name'];
$metaDescription = null;
$robots = 'noindex,follow';
$lightPage = true;
$extraCss = [];
include __DIR__ . '/pk-head.php';
$claimNumber = $claim !== null ? partner_claim_number($claim) : '';
?>
    <main class="pk-page pk-light-top pk-claim">
        <div class="pk-container-narrow">
            <div class="pk-page-head">
                <?= partner_badge_html($partner) ?>
                <div>
                    <span class="pk-eyebrow"><?= pk_e($partner['name']) ?> member offer</span>
                    <h1 class="pk-page-title"><?= pk_e($heading) ?></h1>
                </div>
            </div>

            <?php if ($state === 'form'): ?>
            <div class="pk-claim-grid">
                <form class="pk-card pk-claim-card" method="post" action="" novalidate>
                    <h2 class="pk-card-title">Confirm you're a member</h2>
                    <p class="pk-card-sub"><?= pk_e((int) $partner['check_list'] === 1 ? "We check your details against the member list $the gave us." : ((int) $partner['check_domain'] === 1 ? "We check your email against the addresses $the gave us." : "We record your details for $the to check.")) ?></p>

                    <?php if ($error !== null): ?>
                    <div class="pk-note pk-note-red pk-claim-error" role="alert"><?= svg_icon('alert-circle', 18) ?><span><?= pk_e($error) ?></span></div>
                    <?php endif; ?>

                    <input type="hidden" name="csrf" value="<?= pk_e($csrf) ?>">
                    <input type="hidden" name="action" value="claim">
                    <?php bot_trap_field(); ?>

                    <div class="pk-field">
                        <label class="pk-label" for="pk-email">Practice email</label>
                        <input class="pk-input" id="pk-email" name="email" type="email" autocomplete="email" required maxlength="100" value="<?= pk_e($form['email']) ?>" placeholder="you@yourpractice.ca">
                        <p class="pk-help">Your key is sent here and tied to this address.</p>
                    </div>

                    <?php if ($numberField['asked']): ?>
                    <div class="pk-field">
                        <label class="pk-label" for="pk-number"><?= pk_e($numberField['label']) ?><?php if (!$numberField['required']): ?> <span class="pk-optional">(optional)</span><?php endif; ?></label>
                        <input class="pk-input" id="pk-number" name="number" type="text" maxlength="40" autocomplete="off" value="<?= pk_e($form['number']) ?>"<?= $partner['number_example'] ? ' placeholder="' . pk_e($partner['number_example']) . '"' : '' ?><?= $numberField['required'] ? ' required' : '' ?>>
                        <p class="pk-help"><?= pk_e($numberField['required'] ? 'It is on your membership card.' : "Needed only if $the has a different email for you. It is on your membership card.") ?></p>
                    </div>
                    <?php endif; ?>

                    <label class="pk-check pk-claim-confirm">
                        <input type="checkbox" name="confirm" value="1"<?= !empty($_POST['confirm']) ? ' checked' : '' ?>>
                        <span>I'm a member of <?= pk_e($the) ?>, and this key is for my own practice.</span>
                    </label>

                    <button class="pk-btn pk-btn-primary pk-btn-lg pk-btn-block" type="submit">Send my key</button>

                    <div class="pk-note pk-claim-privacy"><?= svg_icon('lock', 18) ?><span><?= pk_e($The) ?> sees that you claimed the offer. It doesn't see your books, and we don't add you to any mailing list.</span></div>
                </form>

                <aside class="pk-card pk-claim-card">
                    <h2 class="pk-card-title">What happens next</h2>
                    <ol class="pk-steps pk-claim-steps">
                        <li>
                            <span class="pk-step-num">1</span>
                            <div>
                                <h3><?= (int) $partner['check_list'] === 1 ? 'We check the member list' : 'We check your details' ?></h3>
                                <p>It takes a few seconds. If we can't find you, we say so here and you can ask <?= pk_e($the) ?> to check your details.</p>
                            </div>
                        </li>
                        <li>
                            <span class="pk-step-num">2</span>
                            <div>
                                <h3>We email your key</h3>
                                <p>To your practice email. The subject starts with "Your Argo Books Premium".</p>
                            </div>
                        </li>
                        <li>
                            <span class="pk-step-num">3</span>
                            <div>
                                <h3>You enter it in Argo Books</h3>
                                <p>Click the upgrade button at the top right, then Enter a Key.</p>
                            </div>
                        </li>
                        <li>
                            <span class="pk-step-num">4</span>
                            <div>
                                <h3>Your <?= pk_e($yearWord) ?> starts</h3>
                                <p><?= pk_e($planName) ?> runs for <?= pk_e($period) ?> from that day. No card, and nothing to cancel.</p>
                            </div>
                        </li>
                    </ol>
                    <div class="pk-note pk-note-blue"><?= svg_icon('download', 18) ?><span>Don't have Argo Books yet? <a class="pk-link" href="<?= $base ?>downloads/">Download it free</a> for Windows, macOS or Linux while you wait for the email.</span></div>
                </aside>
            </div>

            <?php else: ?>
            <div class="pk-claim-grid">
                <div class="pk-card pk-claim-card">
                    <span class="pk-claim-icon"><?= svg_icon($credit ? 'calendar' : 'mail', 24) ?></span>
                    <?php if ($status === 'credited'): ?>
                    <h2 class="pk-card-title pk-claim-big">Nothing to do</h2>
                    <p class="pk-claim-lead">You already pay for <?= pk_e($planName) ?>, so we made your next <?= pk_e($period) ?> free on your subscription<?= !empty($claim['free_year_ends_at']) ? '. Billing picks up again on <strong>' . pk_e(date('j F Y', strtotime($claim['free_year_ends_at']))) . '</strong>' : '' ?>. We sent the details to <strong><?= pk_e($claim['email']) ?></strong>.</p>
                    <p class="pk-claim-lead">Your key and your company files stay as they are.</p>
                    <div class="pk-hero-actions">
                        <a class="pk-btn pk-btn-primary pk-btn-lg" href="<?= $base ?>community/users/subscription.php">See your subscription</a>
                    </div>
                    <?php elseif ($status === 'credit_pending'): ?>
                    <h2 class="pk-card-title pk-claim-big">Almost done</h2>
                    <p class="pk-claim-lead">You already pay for <?= pk_e($planName) ?>, so your <?= pk_e($yearWord) ?> comes as <?= pk_e($period) ?> free on your subscription. We are adding them now and will email <strong><?= pk_e($claim['email']) ?></strong> when it is done, usually within a day.</p>
                    <p class="pk-claim-lead">There is nothing you need to do.</p>
                    <?php else: ?>
                    <h2 class="pk-card-title pk-claim-big">Check your inbox</h2>
                    <p class="pk-claim-lead"><?= $status === 'already' ? 'You claimed this offer before, so there is one key for you. We sent it to' : 'We sent a ' . pk_e($months) . '-month ' . pk_e($planName) . ' key to' ?> <strong><?= pk_e($status === 'already' ? partner_mask_email($claim['email']) : $claim['email']) ?></strong>.</p>
                    <h3 class="pk-claim-subhead">To start your <?= pk_e($yearWord) ?></h3>
                    <ol class="pk-claim-list">
                        <li>Open Argo Books.</li>
                        <li>Click the blue upgrade button at the top right.</li>
                        <li>Click Enter a Key at the bottom of the plans window.</li>
                        <li>Paste your key and click Verify Key.</li>
                    </ol>
                    <div class="pk-hero-actions">
                        <a class="pk-btn pk-btn-primary pk-btn-lg" href="<?= $base ?>downloads/">Download Argo Books</a>
                        <a class="pk-btn pk-btn-outline pk-btn-lg" href="<?= $base ?>documentation/pages/getting-started/redeem-license-key.php">Read the guide</a>
                    </div>
                    <?php endif; ?>
                </div>

                <aside class="pk-card pk-claim-card">
                    <h2 class="pk-card-title">Where you are</h2>
                    <ol class="pk-steps pk-claim-steps">
                        <li>
                            <span class="pk-step-num is-done"><?= svg_icon('check', 16) ?></span>
                            <div>
                                <h3>Membership confirmed</h3>
                                <p><?= $claimNumber !== '' ? pk_e($numberField['label'] . ' ' . $claimNumber . '.') : 'Your email is one ' . pk_e($the) . ' gave us.' ?></p>
                            </div>
                        </li>
                        <?php if ($credit): ?>
                        <li>
                            <span class="pk-step-num<?= $status === 'credited' ? ' is-done' : '' ?>"><?= $status === 'credited' ? svg_icon('check', 16) : '2' ?></span>
                            <div>
                                <h3><?= $status === 'credited' ? 'Free months added' : 'Adding your free months' ?></h3>
                                <p>To the subscription you already pay for.</p>
                            </div>
                        </li>
                        <li>
                            <span class="pk-step-num">3</span>
                            <div>
                                <h3>Billing picks up again</h3>
                                <p>After <?= pk_e($period) ?>. You can cancel before then from your account page.</p>
                            </div>
                        </li>
                        <?php else: ?>
                        <li>
                            <span class="pk-step-num is-done"><?= svg_icon('check', 16) ?></span>
                            <div>
                                <h3>Key sent</h3>
                                <p><?= !empty($claim['last_sent_at']) && strtotime($claim['last_sent_at']) > time() - 600 ? 'Just now' : 'On ' . pk_e(date('j F Y', strtotime($claim['last_sent_at'] ?? 'now'))) ?>, to your practice email.</p>
                            </div>
                        </li>
                        <li>
                            <span class="pk-step-num">3</span>
                            <div>
                                <h3>Enter it in Argo Books</h3>
                                <p>Your <?= pk_e($period) ?> start when you do.</p>
                            </div>
                        </li>
                        <?php endif; ?>
                    </ol>
                    <?php if ($notice !== null): ?>
                    <div class="pk-note pk-note-green" role="status"><?= svg_icon('circle-check', 18) ?><span><?= pk_e($notice) ?></span></div>
                    <?php elseif (!$credit): ?>
                    <form class="pk-note" method="post" action="">
                        <?= svg_icon('info', 18) ?>
                        <input type="hidden" name="csrf" value="<?= pk_e($csrf) ?>">
                        <input type="hidden" name="action" value="resend">
                        <span>No email after 10 minutes? Check your spam folder, or <button class="pk-text-btn pk-link" type="submit">send it again</button>.</span>
                    </form>
                    <?php endif; ?>
                </aside>
            </div>
            <?php endif; ?>
        </div>
    </main>

<?php include __DIR__ . '/pk-foot.php'; ?>
