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
 */

require_once __DIR__ . '/../config/pricing.php';
require_once __DIR__ . '/../statistics.php';
require_once __DIR__ . '/../resources/icons.php';

$pcPlans  = get_plan_features();
$pcPrices = premium_display_prices(visitor_country());
$pcExact  = $pcPrices['exact'];
$pcSymbol = htmlspecialchars($pcPrices['symbol']);
$pcCode   = htmlspecialchars($pcPrices['currency']);
$pcCad    = $pcPrices['cad'];
$pcSavings = premium_display_amount($pcPrices, $pcPrices['yearly_savings']);
// An exact yearly price shows its monthly share to the cent, while a converted one is only ever an estimate in whole units.
$pcPerMonthDecimals = $pcExact ? 2 : 0;
$pcCards = [];
foreach (['premium', 'premium_payroll'] as $pcPlan) {
    $pcYearlyAmount = premium_display_amount($pcPrices, $pcPrices[$pcPlan . '_yearly_price']);
    $pcCards[$pcPlan] = [
        'monthly' => number_format($pcPrices[$pcPlan . '_monthly_price'], 0),
        'per_month' => number_format($pcPrices[$pcPlan . '_yearly_per_month'], $pcPerMonthDecimals),
        'billed_monthly' => $pcExact
            ? 'Billed monthly'
            : premium_cad_amount($pcCad[$pcPlan . '_monthly_price']) . " a month, charged in your currency at Stripe's rate, plus any sales tax",
        'billed_yearly' => $pcExact
            ? 'Billed annually at ' . $pcYearlyAmount . ' ' . $pcPrices['currency']
            : 'Billed annually at ' . premium_cad_amount($pcCad[$pcPlan . '_yearly_price']) . ', about ' . $pcYearlyAmount . ' ' . $pcPrices['currency'],
    ];
}

$pcOpts        = $pricingCardsOptions ?? [];
$pcFreeUrl     = $pcOpts['free_cta_url']     ?? '/downloads/';
$pcFreeText    = $pcOpts['free_cta_text']    ?? 'Get Started';
$pcPremiumUrl  = $pcOpts['premium_cta_url']  ?? '/pricing/premium/';
$pcPremiumText = $pcOpts['premium_cta_text'] ?? 'Buy now';

// Base URL without a billing param; the toggle script appends the live cycle.
$pcPremiumBase = $pcPremiumUrl;
?>
<div class="pcards-toggle" role="tablist" aria-label="Billing cycle">
    <button type="button" class="pcards-cycle-btn active" data-cycle="monthly" role="tab" aria-selected="true">Monthly</button>
    <button type="button" class="pcards-cycle-btn" data-cycle="yearly" role="tab" aria-selected="false">
        Annual
        <span class="pcards-save">Save up to <?= $pcExact ? '' : 'about ' ?><?= htmlspecialchars($pcSavings) ?></span>
    </button>
</div>

<!-- Each card's direct children are its six aligned rows: name, pitch, price,
     CTA, list lead-in, features. The grid lines them up across all three cards
     via subgrid (see pricing-cards.css), so the CTAs stay level no matter how
     many lines the pitch wraps to. Keep the cards' child counts equal, hence
     the hidden lead-in on the Free card. -->
<div class="pcards-grid" data-active-cycle="monthly">
    <!-- Free -->
    <div class="pcard pcard-free">
        <p class="pcard-name"><span class="pcard-chip">Free</span> Plan</p>
        <p class="pcard-pitch">Just starting out, or you only need the basics? This is the place.</p>
        <div class="pcard-price-block">
            <div class="pcard-price">
                <div class="pcard-amount-row">
                    <span class="pcard-currency"><?= $pcSymbol ?></span>
                    <span class="pcard-number">0</span>
                </div>
                <!-- Invisible copy of the Premium card's struck-out price line,
                     so the two price blocks are the same height. -->
                <div class="pcard-strike pcard-strike-spacer" aria-hidden="true">&nbsp;</div>
            </div>
            <p class="pcard-alt">Free forever</p>
        </div>
        <a href="<?= htmlspecialchars($pcFreeUrl) ?>" class="pcard-cta pcard-cta-free"><?= htmlspecialchars($pcFreeText) ?></a>
        <p class="pcard-plus pcard-plus-spacer" aria-hidden="true">&nbsp;</p>
        <ul class="pcard-features">
            <?php foreach ($pcPlans['free']['features'] as $feature): ?>
            <li>
                <?= svg_icon('check', 20) ?>
                <span><?= render_feature_label($feature) ?></span>
            </li>
            <?php endforeach; ?>
        </ul>
    </div>

    <!-- Premium -->
    <div class="pcard pcard-premium">
        <span class="pcard-badge">Recommended</span>
        <p class="pcard-name"><span class="pcard-chip pcard-chip-premium">Premium</span> Plan</p>
        <p class="pcard-pitch">Want unlimited invoicing, bigger monthly limits, and forecasts you can act on? Go Premium.</p>
        <div class="pcard-price-block">
            <!-- One price block for both cycles rather than two swapped blocks:
                 only the number changes, and the struck-out line below always
                 occupies its row (hidden on monthly), so switching cycle never
                 shifts the CTA underneath. -->
            <div class="pcard-price">
                <div class="pcard-amount-row">
                    <span class="pcard-currency"><?= $pcExact ? '' : '&asymp; ' ?><?= $pcSymbol ?></span>
                    <span class="pcard-number" data-cycle="monthly"><?= $pcCards['premium']['monthly'] ?></span>
                    <span class="pcard-number" data-cycle="yearly"><?= $pcCards['premium']['per_month'] ?></span>
                    <span class="pcard-period"><?= $pcCode ?>/month</span>
                </div>
                <div class="pcard-strike" data-cycle="yearly"><?= $pcSymbol . $pcCards['premium']['monthly'] ?>/month</div>
                <div class="pcard-strike pcard-strike-spacer" data-cycle="monthly" aria-hidden="true"><?= $pcSymbol . $pcCards['premium']['monthly'] ?>/month</div>
            </div>
            <p class="pcard-alt" data-cycle="monthly"><?= htmlspecialchars($pcCards['premium']['billed_monthly']) ?></p>
            <!-- The headline figure is the per-month equivalent so it compares
                 like-for-like against the monthly plan, but the amount actually
                 charged today has to be stated or checkout comes as a surprise. -->
            <p class="pcard-alt" data-cycle="yearly"><?= htmlspecialchars($pcCards['premium']['billed_yearly']) ?></p>
            <?php if ($pcPrices['tax_included']): ?>
            <p class="pcard-alt">GST included</p>
            <?php endif; ?>
        </div>
        <a href="<?= htmlspecialchars($pcPremiumBase) ?>?billing=monthly"
           class="pcard-cta pcard-cta-premium"
           data-premium-cta
           data-base-url="<?= htmlspecialchars($pcPremiumBase) ?>"><?= htmlspecialchars($pcPremiumText) ?></a>
        <p class="pcard-plus">Everything in Free, plus&hellip;</p>
        <ul class="pcard-features">
            <?php foreach ($pcPlans['premium']['features'] as $feature): ?>
            <li>
                <?= svg_icon('check', 20) ?>
                <span><?= render_feature_label($feature) ?></span>
            </li>
            <?php endforeach; ?>
        </ul>
    </div>

    <!-- Premium with payroll; the desktop app links straight to this card by its id. -->
    <div class="pcard pcard-payroll" id="premium-payroll">
        <p class="pcard-name"><span class="pcard-chip pcard-chip-premium">Premium</span> with payroll</p>
        <p class="pcard-pitch">Run payroll yourself, right in your books, for one price with no per-employee fees. Argo Books prepares the figures and forms; you pay your employees and file.</p>
        <div class="pcard-price-block">
            <div class="pcard-price">
                <div class="pcard-amount-row">
                    <span class="pcard-currency"><?= $pcExact ? '' : '&asymp; ' ?><?= $pcSymbol ?></span>
                    <span class="pcard-number" data-cycle="monthly"><?= $pcCards['premium_payroll']['monthly'] ?></span>
                    <span class="pcard-number" data-cycle="yearly"><?= $pcCards['premium_payroll']['per_month'] ?></span>
                    <span class="pcard-period"><?= $pcCode ?>/month</span>
                </div>
                <div class="pcard-strike" data-cycle="yearly"><?= $pcSymbol . $pcCards['premium_payroll']['monthly'] ?>/month</div>
                <div class="pcard-strike pcard-strike-spacer" data-cycle="monthly" aria-hidden="true"><?= $pcSymbol . $pcCards['premium_payroll']['monthly'] ?>/month</div>
            </div>
            <p class="pcard-alt" data-cycle="monthly"><?= htmlspecialchars($pcCards['premium_payroll']['billed_monthly']) ?></p>
            <p class="pcard-alt" data-cycle="yearly"><?= htmlspecialchars($pcCards['premium_payroll']['billed_yearly']) ?></p>
            <?php if ($pcPrices['tax_included']): ?>
            <p class="pcard-alt">GST included</p>
            <?php endif; ?>
        </div>
        <a href="<?= htmlspecialchars($pcPremiumBase) ?>?billing=monthly&amp;plan=premium_payroll"
           class="pcard-cta pcard-cta-payroll"
           data-premium-cta
           data-base-url="<?= htmlspecialchars($pcPremiumBase) ?>"
           data-plan="premium_payroll"><?= htmlspecialchars($pcPremiumText) ?></a>
        <p class="pcard-plus">Everything in Premium, plus&hellip;</p>
        <ul class="pcard-features">
            <?php foreach ($pcPlans['premium_payroll']['features'] as $feature): ?>
            <li>
                <?= svg_icon('check', 20) ?>
                <span><?= render_feature_label($feature) ?></span>
            </li>
            <?php endforeach; ?>
        </ul>
    </div>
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
