<?php
/**
 * The plan review before Stripe: the billing choice, what is paid and when, and the checkout code box.
 *
 * @var string $email
 * @var string $plan
 * @var string $planName
 * @var string $cycle
 * @var array $cycles keyed by 'monthly' and 'yearly': price, schedule, summary, lines, url
 * @var array|null $discount
 * @var string $typedCode
 * @var string|null $codeError
 * @var string $currency
 * @var bool $taxIncluded
 * @var array $features
 * @var string $continueUrl
 */
$pageTitle = 'Review your plan';
$metaDescription = null;
$robots = 'noindex,nofollow';
$lightPage = true;
$extraCss = [];
include __DIR__ . '/pk-head.php';
$selected = $cycles[$cycle];
$lines = $selected['lines'];
$schedule = $selected['schedule'];
$type = $discount !== null ? checkout_discount_type((string) $discount['code_type']) : checkout_discount_type('partner');
?>
    <main class="pk-page pk-light-top pk-review">
        <div class="pk-container-narrow pk-review-wrap">
            <div class="pk-review-head">
                <span class="pk-eyebrow">Step 1 of 2</span>
                <h1 class="pk-page-title">Review your plan</h1>
                <p class="pk-page-sub">Signed in as <?= pk_e($email) ?>. <a class="pk-link" href="<?= $base ?>community/users/logout.php">Not you?</a></p>
            </div>

            <div class="pk-review-grid">
                <section class="pk-card pk-review-card">
                    <h2 class="pk-card-title">How would you like to pay?</h2>
                    <p class="pk-card-sub"><?= $discount !== null ? 'Both include the ' . pk_e($discount['partner_name'] ? 'partner offer' : 'offer') . '. ' : '' ?>You can switch later from your account.</p>
                    <div class="pk-choices pk-review-choices">
                        <?php foreach (['monthly' => 'Monthly', 'yearly' => 'Yearly'] as $option => $label): ?>
                        <a class="pk-choice<?= $option === $cycle ? ' is-selected' : '' ?>" href="<?= pk_e($cycles[$option]['url']) ?>" aria-current="<?= $option === $cycle ? 'true' : 'false' ?>">
                            <strong><?= $label ?></strong>
                            <span><?= pk_e($cycles[$option]['summary']) ?></span>
                        </a>
                        <?php endforeach; ?>
                    </div>

                    <h2 class="pk-card-title pk-review-subtitle">What you pay</h2>
                    <div class="pk-pay-rows">
                        <div class="pk-pay-row">
                            <div>
                                <strong>Today</strong>
                                <span><?= pk_e($lines['today_note']) ?></span>
                            </div>
                            <div class="pk-pay-amount pk-pay-today<?= $lines['today'] == 0 ? ' is-free' : '' ?>"><?= pk_e(checkout_discount_money($lines['today'], $currency)) ?></div>
                        </div>
                        <?php foreach ($lines['pay'] as [$title, $amount, $note, $struck]): ?>
                        <div class="pk-pay-row">
                            <div>
                                <strong><?= pk_e($title) ?></strong>
                                <span><?= pk_e($note) ?></span>
                            </div>
                            <div class="pk-pay-amount"><?php if ($struck !== null): ?><s><?= pk_e($struck) ?></s> <?php endif; ?><?= pk_e($amount) ?></div>
                        </div>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($schedule !== null && $schedule['reminder_at'] !== null): ?>
                    <div class="pk-note pk-review-note"><?= svg_icon('mail', 18) ?><span>We email you <?= CHECKOUT_DISCOUNT_REMINDER_DAYS ?> days before your first payment, on <?= pk_e(date('j F Y', $schedule['reminder_at'])) ?>.</span></div>
                    <?php endif; ?>
                    <div class="pk-note pk-review-note"><?= svg_icon('calendar', 18) ?><span>Cancel any time from your account page.<?= $schedule !== null && $schedule['free_months'] > 0 ? ' If you cancel during the free months, you pay nothing.' : '' ?></span></div>
                </section>

                <aside class="pk-card pk-review-card">
                    <h2 class="pk-card-title">Argo Books <?= pk_e($planName) ?></h2>

                    <?php if ($discount !== null): ?>
                    <div class="pk-field pk-review-code">
                        <span class="pk-label"><?= pk_e($type['field_label']) ?></span>
                        <div class="pk-input pk-input-mono pk-review-code-value"><?= pk_e($discount['code']) ?></div>
                    </div>
                    <div class="pk-note pk-note-green pk-review-applied">
                        <?= svg_icon('circle-check', 18) ?>
                        <span><?= pk_e(($type['applied'])($discount)) ?></span>
                        <a class="pk-link pk-review-remove" href="?<?= pk_e(http_build_query(['plan' => $plan, 'billing' => $cycle])) ?>">Remove</a>
                    </div>
                    <?php else: ?>
                    <form class="pk-field pk-review-code" method="get" action="">
                        <label class="pk-label" for="pk-code">Have a code?</label>
                        <input type="hidden" name="plan" value="<?= pk_e($plan) ?>">
                        <input type="hidden" name="billing" value="<?= pk_e($cycle) ?>">
                        <div class="pk-inline-field">
                            <input class="pk-input pk-input-mono" id="pk-code" name="code" type="text" maxlength="40" autocomplete="off" value="<?= pk_e($typedCode) ?>">
                            <button class="pk-btn pk-btn-outline" type="submit">Apply</button>
                        </div>
                        <?php if ($codeError !== null): ?>
                        <p class="pk-help pk-review-code-error" role="alert"><?= pk_e($codeError) ?></p>
                        <?php endif; ?>
                    </form>
                    <?php endif; ?>

                    <div class="pk-rows pk-review-summary">
                        <?php foreach ($lines['summary'] as [$label, $value]): ?>
                        <div><span><?= pk_e($label) ?></span><span><?= pk_e($value) ?></span></div>
                        <?php endforeach; ?>
                    </div>

                    <div class="pk-total">
                        <span>Due today</span>
                        <strong><?= pk_e(checkout_discount_money($lines['today'], $currency)) ?></strong>
                    </div>
                    <p class="pk-fine-print"><?= $taxIncluded ? 'Prices include tax.' : 'Sales tax, where it applies, is added on the next page.' ?></p>

                    <a class="pk-btn pk-btn-primary pk-btn-lg pk-btn-block pk-review-continue" href="<?= pk_e($continueUrl) ?>">Continue to payment <?= svg_icon('arrow-right', 16) ?></a>
                    <p class="pk-secure-line"><?= svg_icon('lock', 14) ?>You enter your card on Stripe's page. Argo Books never sees it.</p>

                    <?php if ($features !== []): ?>
                    <ul class="pk-ticks pk-review-features">
                        <?php foreach ($features as $feature): ?>
                        <li><?= svg_icon('check', 15) ?><span><?= render_feature_label($feature) ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                    <?php endif; ?>
                </aside>
            </div>
        </div>
    </main>

<?php include __DIR__ . '/pk-foot.php'; ?>
