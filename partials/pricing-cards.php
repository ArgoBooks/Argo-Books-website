<?php
/**
 * Shared pricing cards partial.
 *
 * Renders the billing-cycle toggle plus the Free, Premium and Premium with
 * payroll pricing cards. Included from both the landing page and the pricing
 * page so the two stay in sync.
 *
 * Monthly is the default cycle. The paid CTAs carry the selected cycle
 * through as ?billing=monthly|yearly so /pricing/premium/ can hand it straight
 * to checkout instead of asking again, and the payroll CTA adds
 * &plan=premium_payroll from its data-plan. The toggle script at the end of
 * this file rewrites the href on every [data-premium-cta] when the cycle changes.
 *
 * Optional caller-provided overrides (set $pricingCardsOptions before include):
 *   - free_cta_url, free_cta_text
 *   - premium_cta_url, premium_cta_text
 *   - trial_days: free days checkout will give this visitor, from premium_referral_trial_days()
 *   - half_price: an accountant's half price for the first year, from premium_referral_half_price()
 */

require_once __DIR__ . '/../config/pricing.php';
require_once __DIR__ . '/../statistics.php';
require_once __DIR__ . '/../resources/icons.php';
require_once __DIR__ . '/../resources/includes/i18n.php';

$pcPlans  = get_plan_features();
$pcPrices = premium_display_prices(visitor_country());
$pcSellable = $pcPrices['sellable'];
// A visitor sent here for Premium with payroll, as the app's payroll button does, sees its card wherever they are.
$pcPayroll = $pcPrices['payroll_offered'] || ($_GET['plan'] ?? '') === 'premium_payroll';
$pcFree = $pcPrices['plans']['premium'];
$pcAbout = fn(bool $exact, string $amount) => $exact ? $amount : t_raw('pricing.about_amount', ['{amount}' => $amount]);
$pcSavings = $pcPayroll
    ? $pcAbout($pcPrices['yearly_savings_exact'], premium_display_amount($pcPrices, $pcPrices['yearly_savings']))
    : $pcAbout($pcFree['exact'], premium_display_amount($pcFree, $pcFree['savings']));
$pcCards = [];
foreach ($pcPayroll ? ['premium', 'premium_payroll'] : ['premium'] as $pcPlan) {
    $pcPlanPrices = $pcPrices['plans'][$pcPlan];
    $pcCurrency = $pcPlanPrices['currency'];
    $pcYearlyAmount = premium_money_with_code($pcPlanPrices['yearly'], $pcCurrency);
    $pcCards[$pcPlan] = [
        // A symbol written after the number, as in 19 zł/month, moves into the period text.
        'prefix' => ($pcPlanPrices['exact'] ? '' : '&asymp; ') . ($pcPlanPrices['symbol_after'] ? '' : htmlspecialchars($pcPlanPrices['symbol'])),
        'monthly' => number_format($pcPlanPrices['monthly'], 0),
        'per_month' => number_format($pcPlanPrices['yearly_per_month'], $pcPlanPrices['per_month_decimals']),
        'period' => htmlspecialchars(($pcPlanPrices['symbol_after'] ? trim($pcPlanPrices['symbol']) : $pcPlanPrices['code_label']) . t_raw('pricing.per_month')),
        'strike' => htmlspecialchars(premium_money($pcPlanPrices['monthly'], $pcCurrency, 0) . t_raw('pricing.per_month')),
        'billed_monthly' => $pcPlanPrices['exact']
            ? t_raw('pricing.billed_monthly')
            : t_raw('pricing.billed_monthly_cad', ['{amount}' => premium_cad_amount($pcPlanPrices['cad_monthly'])]),
        'billed_yearly' => $pcPlanPrices['exact']
            ? t_raw('pricing.billed_yearly', ['{amount}' => $pcYearlyAmount])
            : t_raw('pricing.billed_yearly_cad', ['{amount}' => premium_cad_amount($pcPlanPrices['cad_yearly']), '{local}' => $pcYearlyAmount]),
        // A converted price already says the sales tax is added, in its billed lines.
        'tax_note' => $pcPlanPrices['exact'] && $pcPlanPrices['tax_note'] !== null ? t_text($pcPlanPrices['tax_note']) : null,
    ];
}

$pcOpts        = $pricingCardsOptions ?? [];
$pcFreeUrl     = $pcOpts['free_cta_url']     ?? '/downloads/';
$pcFreeText    = $pcOpts['free_cta_text']    ?? t_raw('pricing.free_cta');
$pcPremiumUrl  = $pcOpts['premium_cta_url']  ?? '/pricing/premium/';
$pcPremiumText = $pcOpts['premium_cta_text'] ?? t_raw('pricing.premium_cta');

// Base URL without a billing param; the toggle script appends the live cycle.
$pcPremiumBase = $pcPremiumUrl;

$pcTrialDays = $pcSellable ? (int) ($pcOpts['trial_days'] ?? 0) : 0;
$pcTrial = null;
if ($pcTrialDays > 0) {
    require_once __DIR__ . '/../premium_referral_offer.php';
    $pcTrial = premium_referral_offer_text($pcTrialDays);
    foreach (array_keys($pcCards) as $pcPlan) {
        $pcPlanPrices = $pcPrices['plans'][$pcPlan];
        // A converted price is set in CAD, so the charge after the free days is stated in CAD.
        $pcThen = fn(string $cycle) => $pcPlanPrices['exact']
            ? premium_money_with_code($pcPlanPrices[$cycle], $pcPlanPrices['currency'])
            : premium_cad_amount($pcPlanPrices['cad_' . $cycle]);
        $pcTrial[$pcPlan] = [
            'monthly' => t_raw('offer.then_monthly', ['{amount}' => $pcThen('monthly')]),
            'yearly' => t_raw('offer.then_yearly', ['{amount}' => $pcThen('yearly')]),
        ];
    }
    $pcPremiumText = $pcTrial['button'];
}

$pcHalf = null;
if ($pcSellable && $pcTrial === null && !empty($pcOpts['half_price'])) {
    require_once __DIR__ . '/../premium_referral_offer.php';
    $pcHalf = premium_referral_half_price_text();
    $pcShare = (100 - (int) $pcOpts['half_price']['percent']) / 100;
    $pcFmt = fn(float $n) => number_format($n, round($n) == $n ? 0 : 2);
    foreach (array_keys($pcCards) as $pcPlan) {
        $pcPlanPrices = $pcPrices['plans'][$pcPlan];
        $pcThen = fn(string $cycle) => $pcPlanPrices['exact']
            ? premium_money_with_code($pcPlanPrices[$cycle], $pcPlanPrices['currency'])
            : premium_cad_amount($pcPlanPrices['cad_' . $cycle]);
        $pcCards[$pcPlan]['monthly'] = $pcFmt(round($pcPlanPrices['monthly'] * $pcShare, 2));
        $pcCards[$pcPlan]['per_month'] = $pcFmt(round($pcPlanPrices['yearly_per_month'] * $pcShare, 2));
        $pcCards[$pcPlan]['strike_monthly'] = htmlspecialchars(premium_money($pcPlanPrices['monthly'], $pcPlanPrices['currency'], 0) . t_raw('pricing.per_month'));
        $pcCards[$pcPlan]['strike'] = htmlspecialchars(premium_money($pcPlanPrices['yearly_per_month'], $pcPlanPrices['currency'], $pcPlanPrices['per_month_decimals']) . t_raw('pricing.per_month'));
        $pcHalf[$pcPlan] = [
            'monthly' => t_raw('offer.half_then_monthly', ['{amount}' => $pcThen('monthly')]),
            'yearly' => t_raw('offer.half_then_yearly', ['{amount}' => $pcThen('yearly')]),
        ];
    }
}
$pcOffer = $pcTrial ?? $pcHalf;
?>
<?php if ($pcSellable): ?>
<div class="pcards-toggle" role="tablist" aria-label="<?= t('pricing.cycle') ?>">
    <button type="button" class="pcards-cycle-btn active" data-cycle="monthly" role="tab" aria-selected="true"><?= t('pricing.monthly') ?></button>
    <button type="button" class="pcards-cycle-btn" data-cycle="yearly" role="tab" aria-selected="false">
        <?= t('pricing.annual') ?>
        <span class="pcards-save"><?= t('pricing.save_up_to', ['{amount}' => htmlspecialchars($pcSavings)]) ?></span>
    </button>
</div>
<?php endif; ?>

<!-- Each card's direct children are its six aligned rows: name, pitch, price,
     CTA, list lead-in, features. The grid lines them up across all three cards
     via subgrid (see pricing-cards.css), so the CTAs stay level no matter how
     many lines the pitch wraps to. Keep the cards' child counts equal, hence
     the hidden lead-in on the Free card. -->
<div class="pcards-grid<?= $pcSellable && !$pcPayroll ? ' pcards-grid-two' : '' ?>" data-active-cycle="monthly">
    <!-- Free -->
    <div class="pcard pcard-free">
        <p class="pcard-name"><?= t('pricing.free_name', ['{chip}' => '<span class="pcard-chip">', '{/chip}' => '</span>']) ?></p>
        <p class="pcard-pitch"><?= t('pricing.free_pitch') ?></p>
        <div class="pcard-price-block">
            <?php if ($pcOffer): ?>
            <p class="pcard-trial pcard-trial-spacer" aria-hidden="true"><?= htmlspecialchars($pcOffer['headline']) ?></p>
            <?php endif; ?>
            <div class="pcard-price">
                <div class="pcard-amount-row">
                    <span class="pcard-currency"><?= $pcFree['symbol_after'] ? '' : htmlspecialchars($pcFree['symbol']) ?></span>
                    <span class="pcard-number">0</span>
                    <?php if ($pcFree['symbol_after']): ?>
                    <span class="pcard-period"><?= htmlspecialchars(trim($pcFree['symbol'])) ?></span>
                    <?php endif; ?>
                </div>
                <!-- Invisible copy of the Premium card's struck-out price line,
                     so the two price blocks are the same height. -->
                <div class="pcard-strike pcard-strike-spacer" aria-hidden="true">&nbsp;</div>
            </div>
            <p class="pcard-alt"><?= t('pricing.free_forever') ?></p>
        </div>
        <a href="<?= htmlspecialchars($pcFreeUrl) ?>" class="pcard-cta pcard-cta-free"><?= htmlspecialchars($pcFreeText) ?></a>
        <p class="pcard-plus pcard-plus-spacer" aria-hidden="true">&nbsp;</p>
        <ul class="pcard-features">
            <?php foreach ($pcPlans['free']['features'] as $feature): ?>
            <li>
                <?= svg_icon('check', 20) ?>
                <span><?= render_feature_label(t_feature($feature)) ?></span>
            </li>
            <?php endforeach; ?>
        </ul>
    </div>

    <?php if (!$pcSellable): ?>
    <!-- Stripe can't sell to the visitor's country, so the paid plans give way to a note beside the Free plan. -->
    <div class="pcard pcard-unavailable">
        <p class="pcard-name"><?= t('pricing.unavailable_name', ['{chip}' => '<span class="pcard-chip pcard-chip-premium">', '{/chip}' => '</span>']) ?></p>
        <p class="pcard-pitch"><?= t('pricing.unavailable_pitch') ?></p>
        <div class="pcard-price-block" aria-hidden="true"></div>
        <a href="<?= htmlspecialchars($pcFreeUrl) ?>" class="pcard-cta pcard-cta-free"><?= htmlspecialchars($pcFreeText) ?></a>
        <p class="pcard-plus pcard-plus-spacer" aria-hidden="true">&nbsp;</p>
        <ul class="pcard-features"></ul>
    </div>
    <?php else: ?>
    <!-- Premium -->
    <div class="pcard pcard-premium">
        <span class="pcard-badge"><?= t('pricing.recommended') ?></span>
        <p class="pcard-name"><?= t('pricing.premium_name', ['{chip}' => '<span class="pcard-chip pcard-chip-premium">', '{/chip}' => '</span>']) ?></p>
        <p class="pcard-pitch"><?= t('pricing.premium_pitch') ?></p>
        <div class="pcard-price-block">
            <!-- One price block for both cycles rather than two swapped blocks:
                 only the number changes, and the struck-out line below always
                 occupies its row (hidden on monthly), so switching cycle never
                 shifts the CTA underneath. -->
            <?php if ($pcOffer): ?>
            <p class="pcard-trial"><?= htmlspecialchars($pcOffer['headline']) ?></p>
            <?php endif; ?>
            <div class="pcard-price">
                <div class="pcard-amount-row">
                    <span class="pcard-currency"><?= $pcCards['premium']['prefix'] ?></span>
                    <span class="pcard-number" data-cycle="monthly"><?= $pcCards['premium']['monthly'] ?></span>
                    <span class="pcard-number" data-cycle="yearly"><?= $pcCards['premium']['per_month'] ?></span>
                    <span class="pcard-period"><?= $pcCards['premium']['period'] ?></span>
                </div>
                <div class="pcard-strike" data-cycle="yearly"><?= $pcCards['premium']['strike'] ?></div>
                <?php if ($pcHalf): ?>
                <div class="pcard-strike" data-cycle="monthly"><?= $pcCards['premium']['strike_monthly'] ?></div>
                <?php else: ?>
                <div class="pcard-strike pcard-strike-spacer" data-cycle="monthly" aria-hidden="true"><?= $pcCards['premium']['strike'] ?></div>
                <?php endif; ?>
            </div>
            <?php if ($pcOffer): ?>
            <p class="pcard-alt" data-cycle="monthly"><?= htmlspecialchars($pcOffer['premium']['monthly']) ?></p>
            <p class="pcard-alt" data-cycle="yearly"><?= htmlspecialchars($pcOffer['premium']['yearly']) ?></p>
            <?php else: ?>
            <p class="pcard-alt" data-cycle="monthly"><?= htmlspecialchars($pcCards['premium']['billed_monthly']) ?></p>
            <!-- The headline figure is the per-month equivalent so it compares
                 like-for-like against the monthly plan, but the amount actually
                 charged today has to be stated or checkout comes as a surprise. -->
            <p class="pcard-alt" data-cycle="yearly"><?= htmlspecialchars($pcCards['premium']['billed_yearly']) ?></p>
            <?php endif; ?>
            <?php if ($pcCards['premium']['tax_note'] !== null): ?>
            <p class="pcard-alt"><?= htmlspecialchars($pcCards['premium']['tax_note']) ?></p>
            <?php endif; ?>
        </div>
        <a href="<?= htmlspecialchars($pcPremiumBase) ?>?billing=monthly"
           class="pcard-cta pcard-cta-premium"
           data-premium-cta
           data-base-url="<?= htmlspecialchars($pcPremiumBase) ?>"><?= htmlspecialchars($pcPremiumText) ?></a>
        <p class="pcard-plus"><?= t('pricing.premium_plus') ?></p>
        <ul class="pcard-features">
            <?php foreach ($pcPlans['premium']['features'] as $feature): ?>
            <li>
                <?= svg_icon('check', 20) ?>
                <span><?= render_feature_label(t_feature($feature)) ?></span>
            </li>
            <?php endforeach; ?>
        </ul>
    </div>

    <?php if ($pcPayroll): ?>
    <!-- Premium with payroll; the desktop app links straight to this card by its id. -->
    <div class="pcard pcard-payroll" id="premium-payroll">
        <p class="pcard-name"><?= t('pricing.payroll_name', ['{chip}' => '<span class="pcard-chip pcard-chip-premium">', '{/chip}' => '</span>']) ?></p>
        <p class="pcard-pitch"><?= t('pricing.payroll_pitch') ?></p>
        <div class="pcard-price-block">
            <?php if ($pcOffer): ?>
            <p class="pcard-trial"><?= htmlspecialchars($pcOffer['headline']) ?></p>
            <?php endif; ?>
            <div class="pcard-price">
                <div class="pcard-amount-row">
                    <span class="pcard-currency"><?= $pcCards['premium_payroll']['prefix'] ?></span>
                    <span class="pcard-number" data-cycle="monthly"><?= $pcCards['premium_payroll']['monthly'] ?></span>
                    <span class="pcard-number" data-cycle="yearly"><?= $pcCards['premium_payroll']['per_month'] ?></span>
                    <span class="pcard-period"><?= $pcCards['premium_payroll']['period'] ?></span>
                </div>
                <div class="pcard-strike" data-cycle="yearly"><?= $pcCards['premium_payroll']['strike'] ?></div>
                <?php if ($pcHalf): ?>
                <div class="pcard-strike" data-cycle="monthly"><?= $pcCards['premium_payroll']['strike_monthly'] ?></div>
                <?php else: ?>
                <div class="pcard-strike pcard-strike-spacer" data-cycle="monthly" aria-hidden="true"><?= $pcCards['premium_payroll']['strike'] ?></div>
                <?php endif; ?>
            </div>
            <?php if ($pcOffer): ?>
            <p class="pcard-alt" data-cycle="monthly"><?= htmlspecialchars($pcOffer['premium_payroll']['monthly']) ?></p>
            <p class="pcard-alt" data-cycle="yearly"><?= htmlspecialchars($pcOffer['premium_payroll']['yearly']) ?></p>
            <?php else: ?>
            <p class="pcard-alt" data-cycle="monthly"><?= htmlspecialchars($pcCards['premium_payroll']['billed_monthly']) ?></p>
            <p class="pcard-alt" data-cycle="yearly"><?= htmlspecialchars($pcCards['premium_payroll']['billed_yearly']) ?></p>
            <?php endif; ?>
            <?php if ($pcCards['premium_payroll']['tax_note'] !== null): ?>
            <p class="pcard-alt"><?= htmlspecialchars($pcCards['premium_payroll']['tax_note']) ?></p>
            <?php endif; ?>
        </div>
        <a href="<?= htmlspecialchars($pcPremiumBase) ?>?billing=monthly&amp;plan=premium_payroll"
           class="pcard-cta pcard-cta-payroll"
           data-premium-cta
           data-base-url="<?= htmlspecialchars($pcPremiumBase) ?>"
           data-plan="premium_payroll"><?= htmlspecialchars($pcPremiumText) ?></a>
        <p class="pcard-plus"><?= t('pricing.payroll_plus') ?></p>
        <ul class="pcard-features">
            <?php foreach ($pcPlans['premium_payroll']['features'] as $feature): ?>
            <li>
                <?= svg_icon('check', 20) ?>
                <span><?= render_feature_label(t_feature($feature)) ?></span>
            </li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>
    <?php endif; ?>
</div>
<?php
// The script is printed once per page, and its click listener covers every set of cards on it.
if (!defined('ARGO_PRICING_CARDS_SCRIPT')):
    define('ARGO_PRICING_CARDS_SCRIPT', true);
?>
<script>
document.addEventListener('click', function (e) {
    const btn = e.target.closest('.pcards-cycle-btn');
    if (!btn) return;
    e.preventDefault();
    const cycle = btn.dataset.cycle;
    document.querySelectorAll('.pcards-cycle-btn').forEach(b => {
        const isActive = b.dataset.cycle === cycle;
        b.classList.toggle('active', isActive);
        b.setAttribute('aria-selected', isActive ? 'true' : 'false');
    });
    document.querySelectorAll('[data-active-cycle]').forEach(c => {
        c.dataset.activeCycle = cycle;
    });
    // Carry the chosen cycle and plan through so /pricing/premium/ can hand them straight to checkout.
    document.querySelectorAll('[data-premium-cta]').forEach(a => {
        a.href = a.dataset.baseUrl + '?billing=' + cycle + (a.dataset.plan ? '&plan=' + a.dataset.plan : '');
    });
    // Slide the new price in from the side the toggle moved toward; the free card's $0 never changes.
    const from = cycle === 'yearly' ? 'price-swap-right' : 'price-swap-left';
    document.querySelectorAll('.pcard-premium .pcard-price, .pcard-payroll .pcard-price').forEach(p => {
        p.classList.remove('price-swap-right', 'price-swap-left');
        void p.offsetWidth; // reflow, so the animation restarts on repeat switches
        p.classList.add(from);
    });
});
</script>
<?php endif; ?>
