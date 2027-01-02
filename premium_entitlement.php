<?php
// The app's launch check and every server-backed Premium feature read Premium through these, all on the database's clock, so they never disagree about one subscription.

require_once __DIR__ . '/config/pricing.php';

/** Statuses that keep Premium until end_date: a cancelled subscription runs out the time paid for. */
const PREMIUM_ENTITLED_STATUSES = ['active', 'cancelled'];

/** Days an auto-renewing subscription keeps Premium past end_date while Stripe collects the renewal or retries a declined card. */
const PREMIUM_RENEWAL_GRACE_DAYS = 3;

/** The plan ids premium_subscriptions.plan_tier and premium_subscription_keys.plan_tier hold. */
const PREMIUM_PLAN_TIERS = ['premium', 'premium_payroll', 'premium_payroll_ca'];

/** The free Argo accountants licence, kept out of PREMIUM_PLAN_TIERS because it is issued only by joining the programme. */
const PREMIUM_ACCOUNTANT_TIER = 'accountant';

function premium_plan_tier(?string $tier): string
{
    return in_array($tier, PREMIUM_PLAN_TIERS, true) || $tier === PREMIUM_ACCOUNTANT_TIER ? $tier : 'premium';
}

function premium_plan_name(string $tier): string
{
    return match (premium_plan_tier($tier)) {
        'premium_payroll' => 'Premium with payroll',
        'premium_payroll_ca' => 'Premium with Canadian payroll',
        PREMIUM_ACCOUNTANT_TIER => 'Argo accountants licence',
        default => 'Premium',
    };
}

/** A subscription's or payment's amount in the currency it was charged in, such as "₹338.14 INR" or "¥891 JPY", or in CAD when that is how it was charged. */
function premium_amount_text(array $row): string
{
    if (($row['charged_currency'] ?? null) !== null && ($row['charged_amount'] ?? null) !== null) {
        $currency = strtoupper((string) $row['charged_currency']);
        return premium_money_with_code((float) $row['charged_amount'], $currency, argo_currencies_all()[$currency]['decimals'] ?? 2);
    }
    return '$' . number_format((float) $row['amount'], 2) . ' ' . $row['currency'];
}

/** The price a subscription row is billed at each cycle: a local price with the tax inside it as the buyer pays it, and any other price as stored, before tax. */
function premium_subscription_price_text(array $row): string
{
    $currency = strtoupper((string) ($row['charged_currency'] ?? ''));
    if ($currency === '' || ($row['charged_amount'] ?? null) === null) {
        return premium_amount_text($row);
    }
    $group = premium_subscription_price_group($currency, ($row['price_group'] ?? null) ?: null);
    $plan = ($row['plan_tier'] ?? '') === 'premium_payroll' ? 'premium_payroll' : 'premium';
    $listed = $group === null ? null : premium_group_price($group, $plan, ($row['billing_cycle'] ?? '') === 'yearly' ? 'yearly' : 'monthly');
    if ($group !== null && $group['tax_included'] && $listed !== null) {
        return premium_money_with_code($listed, $currency, argo_currencies_all()[$currency]['decimals'] ?? 2);
    }
    $taxInsideSomewhere = array_filter(premium_price_groups(), fn(array $g) => $g['currency'] === $currency && $g['tax_included']) !== [];
    return premium_amount_text($row) . ($group === null && $taxInsideSomewhere ? ' before tax' : '');
}

/** The rule as a SQL condition over premium_subscriptions; $alias is a table prefix such as 's.'. */
function premium_entitled_sql(string $alias = ''): string
{
    $statuses = "'" . implode("', '", PREMIUM_ENTITLED_STATUSES) . "'";
    return "(({$alias}status IN ($statuses) AND {$alias}end_date > NOW()) OR " . premium_in_renewal_grace_sql($alias) . ")";
}

/** An auto-renewing subscription past end_date whose renewal is still being retried, as a SQL condition. */
function premium_in_renewal_grace_sql(string $alias = ''): string
{
    $graceDays = PREMIUM_RENEWAL_GRACE_DAYS;
    return "({$alias}status IN ('active', 'past_due') AND COALESCE({$alias}auto_renew, 0) = 1 AND {$alias}end_date > NOW() - INTERVAL $graceDays DAY)";
}

/** The rule and whether an ended row may be marked expired, as the SELECT columns premium_entitled and premium_expirable. */
function premium_entitlement_columns(string $alias = ''): string
{
    return "COALESCE(" . premium_entitled_sql($alias) . ", 0) AS premium_entitled, "
        . "COALESCE({$alias}status NOT IN ('expired', 'past_due') AND {$alias}end_date <= NOW() AND NOT " . premium_in_renewal_grace_sql($alias) . ", 0) AS premium_expirable";
}

/** Whether a row selected with premium_entitlement_columns() carries Premium now. */
function premium_subscription_entitled(array $subscription): bool
{
    return premium_entitlement_flag($subscription, 'premium_entitled');
}

/** Whether a row selected with premium_entitlement_columns() has ended and may be marked expired: a renewal inside its grace and one Stripe is still retrying stay as they are. */
function premium_subscription_may_expire(array $subscription): bool
{
    return premium_entitlement_flag($subscription, 'premium_expirable');
}

function premium_entitlement_flag(array $subscription, string $column): bool
{
    // Deciding in PHP would use PHP's clock, which can differ from the database's NOW() by hours.
    if (!array_key_exists($column, $subscription)) {
        throw new LogicException("Select the subscription with premium_entitlement_columns() to read $column.");
    }
    return (int) $subscription[$column] === 1;
}
