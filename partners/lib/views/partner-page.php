<?php
/**
 * A partner's page for its members. Variables come from partner_page_vars().
 *
 * @var array $partner
 * @var bool $isCode
 * @var string $title
 * @var string $sub HTML
 */
$robots = 'index,follow';
$lightPage = false;
$extraCss = [];
include __DIR__ . '/pk-head.php';
?>
    <main class="pk-page">
        <section class="pk-hero pk-partner-hero">
            <div class="pk-hero-grid"></div>
            <div class="pk-container">
                <div class="pk-partner-hero-grid">
                    <div>
                        <span class="pk-partner-chip">
                            <?= partner_badge_html($partner, 'sm') ?>
                            <?= pk_e($partner['name']) ?>
                            <span class="pk-sep" aria-hidden="true"></span>
                            <?= $isCode ? 'Partner offer' : 'Member offer' ?>
                        </span>
                        <h1 class="pk-hero-title pk-partner-title"><?= pk_e($title) ?></h1>
                        <p class="pk-hero-sub"><?= $sub ?></p>
                        <div class="pk-hero-actions">
                            <a class="pk-btn pk-btn-primary pk-btn-lg" href="<?= pk_e($ctaUrl) ?>"><?= pk_e($ctaLabel) ?> <?= svg_icon('arrow-right', 16) ?></a>
                            <a class="pk-btn pk-btn-ghost pk-btn-lg" href="#premium">What Premium includes</a>
                        </div>
                        <ul class="pk-ticks pk-ticks-inline">
                            <?php foreach ($ticks as $tick): ?>
                            <li><?= svg_icon('circle-check', 15) ?><?= pk_e($tick) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>

                    <aside class="pk-offer" aria-label="The offer">
                        <div class="pk-offer-kicker">The offer</div>
                        <div class="pk-offer-big"><strong><?= pk_e($offerBig) ?></strong><span><?= pk_e($offerUnit) ?></span></div>
                        <div class="pk-offer-usual"><?= pk_e($offerUsual) ?></div>
                        <dl>
                            <?php foreach ($offerRows as [$label, $value]): ?>
                            <dt><?= pk_e($label) ?></dt>
                            <dd<?= $label === 'Code' ? ' class="pk-mono"' : '' ?>><?= pk_e($value) ?></dd>
                            <?php endforeach; ?>
                        </dl>
                    </aside>
                </div>
            </div>
        </section>

        <section class="pk-section pk-section-alt">
            <div class="pk-container">
                <div class="pk-grid-2">
                    <div class="pk-card">
                        <h2 class="pk-card-title pk-display">Who qualifies</h2>
                        <ul class="pk-ticks pk-card-list">
                            <?php foreach ($qualifies as $line): ?>
                            <li><?= svg_icon('check', 16) ?><span><?= pk_e($line) ?></span></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <div class="pk-card">
                        <h2 class="pk-card-title pk-display">What you need</h2>
                        <ul class="pk-ticks pk-card-list">
                            <?php foreach ($needs as $line): ?>
                            <li><?= svg_icon('check', 16) ?><span><?= pk_e($line) ?></span></li>
                            <?php endforeach; ?>
                            <?php if (!empty($needsDownload)): ?>
                            <li><?= svg_icon('check', 16) ?><span>Argo Books, which is free to <a class="pk-link" href="<?= $base ?>downloads/">download</a>.</span></li>
                            <?php endif; ?>
                        </ul>
                    </div>
                </div>
            </div>
        </section>

        <section class="pk-section pk-section-white">
            <div class="pk-container">
                <h2 class="pk-section-title"><?= $isCode ? 'How to start' : 'How to claim' ?></h2>
                <div class="pk-step-cards">
                    <?php foreach ($steps as $i => [$heading, $text]): ?>
                    <div class="pk-step-card">
                        <span class="pk-step-num"><?= $i + 1 ?></span>
                        <h3><?= pk_e($heading) ?></h3>
                        <p><?= pk_e($text) ?></p>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <section class="pk-section pk-section-alt" id="premium">
            <div class="pk-container">
                <h2 class="pk-section-title">What Premium includes</h2>
                <p class="pk-section-lede">Everything in the free plan, with higher limits and a few extras.</p>
                <div class="pk-feature-grid">
                    <?php foreach ($features as [$icon, $heading, $text]): ?>
                    <div class="pk-feature">
                        <span class="pk-feature-icon"><?= svg_icon($icon, 22) ?></span>
                        <h3><?= pk_e($heading) ?></h3>
                        <p><?= pk_e($text) ?></p>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <section class="pk-section pk-section-white">
            <div class="pk-container">
                <h2 class="pk-section-title">Questions</h2>
                <div class="pk-faq pk-faq-list">
                    <?php foreach ($faqs as $i => [$question, $answer]): ?>
                    <details<?= $i < 2 ? ' open' : '' ?>>
                        <summary><?= pk_e($question) ?><?= svg_icon('chevron-down', 16) ?></summary>
                        <p><?= pk_e($answer) ?></p>
                    </details>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <section class="pk-cta-band">
            <div class="pk-container">
                <h2><?= pk_e($bandTitle) ?></h2>
                <p><?= pk_e($bandText) ?></p>
                <a class="pk-btn pk-btn-primary pk-btn-lg" href="<?= pk_e($ctaUrl) ?>"><?= pk_e($ctaLabel) ?> <?= svg_icon('arrow-right', 16) ?></a>
                <p class="pk-fine">Questions about <?= $isCode ? 'the offer' : 'your membership' ?> go to <?= pk_e(partner_name_ref($partner)) ?>. Questions about Argo Books go to <a href="<?= $base ?>contact-us/">Argo Books support</a>.</p>
            </div>
        </section>
    </main>

<?php include __DIR__ . '/pk-foot.php'; ?>
