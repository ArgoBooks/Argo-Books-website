<?php
// Checkout codes turn an offer, such as a partner's three free months and 30% off, into the Stripe Checkout settings that bill it and the schedule the review page shows.

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/config/pricing.php';
require_once __DIR__ . '/premium_stripe.php';

/** Days before the first payment that the reminder email goes out. */
const CHECKOUT_DISCOUNT_REMINDER_DAYS = 7;

/** The Stripe coupon a member who already pays gets for their free year. */
const CHECKOUT_DISCOUNT_FREE_YEAR_COUPON = 'argo_partner_free_year_12';

/**
 * Every kind of checkout code, keyed by checkout_discounts.code_type.
 *
 * Add an entry to sell another kind of code through the same review page and checkout:
 * - label: the name the admin page shows for the type.
 * - field_label: the label above the code box on the review page.
 * - applied: fn(array $discount): string, the line the review page shows once the code is accepted.
 * - eligible: optional fn(PDO $pdo, array $discount, int $userId): ?string, a reason the signed-in buyer can't use the code, or null.
 */
function checkout_discount_types(): array
{
    return [
        'partner' => [
            'label' => 'Partner offer',
            'field_label' => 'Partner code',
            'applied' => fn(array $discount): string => ($discount['partner_name'] ?: $discount['label']) . ' offer applied',
        ],
        'accountant' => [
            'label' => 'Accountant offer',
            'field_label' => "Accountant's code",
            'applied' => fn(array $discount): string => $discount['label'] . ' applied',
        ],
    ];
}

function checkout_discount_type(string $type): array
{
    $types = checkout_discount_types();
    return $types[$type] ?? $types['partner'];
}

/** A code as typed, uppercased with spaces removed, or '' when it holds anything but letters, digits and hyphens. */
function checkout_discount_normalise_code(?string $code): string
{
    $code = strtoupper(preg_replace('/\s+/', '', (string) $code));
    return preg_match('/^[A-Z0-9-]{2,40}$/', $code) ? $code : '';
}

/** The live discount a code names in this environment, with its partner's name, or null when there is none. */
function checkout_discount_find(PDO $pdo, string $code): ?array
{
    $code = checkout_discount_normalise_code($code);
    if ($code === '') {
        return null;
    }
    $stmt = $pdo->prepare("
        SELECT d.*, p.name AS partner_name, p.status AS partner_status
        FROM checkout_discounts d
        LEFT JOIN partners p ON p.id = d.partner_id
        WHERE d.code = ? AND d.environment = ? AND d.active = 1
            AND (d.expires_at IS NULL OR d.expires_at > NOW())
        LIMIT 1
    ");
    $stmt->execute([$code, current_environment()]);
    $discount = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($discount === false || ($discount['partner_id'] !== null && $discount['partner_status'] !== 'live')) {
        return null;
    }
    return $discount;
}

/** The reason a signed-in buyer can't use a discount on a plan, or null when they can. */
function checkout_discount_refusal(PDO $pdo, array $discount, ?int $userId, string $plan): ?string
{
    $plans = array_filter(array_map('trim', explode(',', (string) $discount['plans'])));
    if (!in_array($plan, $plans, true)) {
        return $plan === 'premium_payroll' ? "This code isn't for Premium with payroll." : "This code isn't for this plan.";
    }
    if ($userId === null) {
        return null;
    }
    if ((int) $discount['new_customers_only'] === 1) {
        $stmt = $pdo->prepare('SELECT 1 FROM premium_subscriptions WHERE user_id = ? AND environment = ? LIMIT 1');
        $stmt->execute([$userId, current_environment()]);
        if ($stmt->fetchColumn()) {
            return 'This code is for new subscribers, and this account has had Premium before.';
        }
    }
    $eligible = checkout_discount_type((string) $discount['code_type'])['eligible'] ?? null;
    return $eligible === null ? null : $eligible($pdo, $discount, $userId);
}

/** A timestamp $months calendar months after $from. */
function checkout_discount_add_months(int $from, int $months): int
{
    return (new DateTimeImmutable('@' . $from))->setTimezone(new DateTimeZone(date_default_timezone_get()))
        ->modify("+$months months")->getTimestamp();
}

/** The price after a percentage off, rounded to the currency's smallest unit as Stripe rounds it. */
function checkout_discount_reduced(float $price, float $percentOff, string $currency): float
{
    $minor = premium_stripe_minor($price, $currency);
    return premium_stripe_major((int) round($minor * (100 - $percentOff) / 100), $currency);
}

/**
 * What a buyer pays under a discount, starting at $start:
 * - free_months, free_until: the months with nothing to pay and when they end;
 * - first_payment_at, first_payment_amount: the first charge;
 * - reminder_at: when the reminder email goes out, or null when the first charge is today;
 * - phases: each run of payments at one amount, as [from, until (null for ever), amount, payments (null for ever), percent_off].
 * Free months count towards a percentage that lasts a set number of months, as Stripe counts a repeating coupon from the day the subscription starts.
 */
function checkout_discount_schedule(array $discount, float $price, string $cycle, string $currency, int $start): array
{
    $free = max(0, (int) $discount['free_months']);
    $percent = max(0.0, min(100.0, (float) $discount['percent_off']));
    $lasts = $discount['percent_off_months'] === null ? null : (int) $discount['percent_off_months'];
    $step = $cycle === 'yearly' ? 12 : 1;
    $freeUntil = checkout_discount_add_months($start, $free);

    $phases = [];
    $reducedPayments = 0;
    if ($percent > 0) {
        if ($lasts === null) {
            $reducedPayments = null;
        } else {
            for ($month = $free; $month < $lasts; $month += $step) {
                $reducedPayments++;
            }
        }
    }
    $reduced = checkout_discount_reduced($price, $percent, $currency);
    if ($reducedPayments === null) {
        $phases[] = [$freeUntil, null, $reduced, null, $percent];
    } else {
        $fullFrom = $freeUntil;
        if ($reducedPayments > 0) {
            $fullFrom = checkout_discount_add_months($start, $free + $reducedPayments * $step);
            $phases[] = [$freeUntil, $fullFrom, $reduced, $reducedPayments, $percent];
        }
        $phases[] = [$fullFrom, null, $price, null, 0.0];
    }

    return [
        'free_months' => $free,
        'free_until' => $freeUntil,
        'first_payment_at' => $freeUntil,
        'first_payment_amount' => $phases[0][2],
        'today' => $free > 0 ? 0.0 : $phases[0][2],
        'reminder_at' => $free > 0 ? $freeUntil - CHECKOUT_DISCOUNT_REMINDER_DAYS * 86400 : null,
        'cycle' => $cycle,
        'currency' => strtoupper($currency),
        'price' => $price,
        'phases' => $phases,
    ];
}

/** An amount as the review page writes it, such as "CA$10.50", or the local price's own format in another currency. */
function checkout_discount_money(float $amount, string $currency, bool $cents = true): string
{
    $currency = strtoupper($currency);
    if ($currency === 'CAD') {
        return 'CA$' . number_format($amount, $cents || floor($amount) != $amount ? 2 : 0);
    }
    $decimals = argo_currencies_all()[$currency]['decimals'] ?? 2;
    return premium_money_with_code($amount, $currency, $cents ? $decimals : -1);
}

/** One sentence for a billing choice, such as "3 months free, then CA$10.50 a month for the rest of your first year. Then CA$15 a month." */
function checkout_discount_summary(array $schedule): string
{
    $per = $schedule['cycle'] === 'yearly' ? 'a year' : 'a month';
    $money = fn(float $amount): string => checkout_discount_money($amount, $schedule['currency'], false);
    $parts = [];
    $free = $schedule['free_months'];
    $lead = $free > 0 ? ($free === 1 ? '1 month free' : "$free months free") . ', then ' : '';
    $phases = $schedule['phases'];
    if (count($phases) === 2) {
        [$reduced, $full] = $phases;
        if ($schedule['cycle'] === 'yearly' && $reduced[3] === 1) {
            $parts[] = $lead . $money($reduced[2]) . ' for your first ' . ($free > 0 ? 'paid ' : '') . 'year.';
        } else {
            $endsFirstYear = $free + $reduced[3] * ($schedule['cycle'] === 'yearly' ? 12 : 1) === 12;
            $parts[] = $lead . $money($reduced[2]) . " $per " . ($endsFirstYear ? 'for the rest of your first year.' : 'for ' . $reduced[3] . ($schedule['cycle'] === 'yearly' ? ' years.' : ' months.'));
        }
        $parts[] = 'Then ' . $money($full[2]) . " $per.";
    } elseif ($phases[0][3] === null && $phases[0][4] > 0) {
        $parts[] = $lead . $money($phases[0][2]) . " $per for as long as you keep Premium.";
    } else {
        $parts[] = $lead . $money($phases[0][2]) . " $per.";
    }
    return implode(' ', $parts);
}

/** The Stripe coupon id for a discount's percentage, which names its terms so a changed percentage gets a coupon of its own; every accountant's half price shares one. */
function checkout_discount_coupon_id(array $discount): string
{
    $percent = rtrim(rtrim(number_format((float) $discount['percent_off'], 2, '_', ''), '0'), '_');
    $months = $discount['percent_off_months'] === null ? 'forever' : (string) (int) $discount['percent_off_months'];
    $owner = ($discount['code_type'] ?? '') === 'accountant' ? 'argo_acct' : 'argo_d' . (int) $discount['id'];
    return $owner . '_' . $percent . '_' . $months;
}

/** An accountant's half price for a buyer they referred, shaped like a checkout code, or null when accountant_checkout_offer() gives none. */
function checkout_discount_accountant(PDO $pdo, ?int $userId, ?string $sourceCode): ?array
{
    require_once __DIR__ . '/accountant_functions.php';
    $offer = accountant_checkout_offer($pdo, $userId, $sourceCode);
    if ($offer === null || $offer['type'] !== 'percent_off') {
        return null;
    }
    return [
        'id' => null,
        'code' => '',
        'code_type' => 'accountant',
        'partner_name' => null,
        'label' => 'Half price through your accountant',
        'free_months' => 0,
        'percent_off' => (float) $offer['percent'],
        'percent_off_months' => (int) $offer['months'],
        'affiliate_id' => (int) $offer['affiliate_id'],
        'source_code' => (string) $offer['source_code'],
    ];
}

/** Runs one Stripe call for checkout codes and returns Stripe's answer as an array, through the same stand-in tests install with premium_stripe_fake(). */
function checkout_discount_stripe(string $op, array $arg): array
{
    $fake = $GLOBALS['premium_stripe_fake'] ?? null;
    if ($fake !== null) {
        $result = $fake($op, $arg);
        if (!is_array($result)) {
            throw new PremiumStripeUnavailable("Stripe stand-in failed for $op");
        }
        return $result;
    }
    $key = premium_stripe_secret_key();
    if ($key === '') {
        throw new PremiumStripeUnavailable('No Stripe key');
    }
    try {
        $client = new \Stripe\StripeClient(['api_key' => $key, 'max_network_retries' => 1]);
        $result = match ($op) {
            'coupon.for' => checkout_discount_coupon_for($client, $arg),
            'subscription.free_year' => $client->subscriptions->update($arg['id'], [
                'discounts' => [['coupon' => checkout_discount_coupon_for($client, $arg['coupon'])->id]],
                'metadata' => ['argo_partner_free_year' => (string) $arg['partner_id']],
            ]),
            default => throw new InvalidArgumentException("Unknown Stripe call $op"),
        };
        return $result->toArray();
    } catch (\Stripe\Exception\ApiErrorException $e) {
        error_log("checkout discount: Stripe $op failed: " . $e->getMessage());
        throw new PremiumStripeUnavailable("Stripe $op failed", 0, $e);
    }
}

/** The coupon with $coupon['id'], made with its terms the first time it is asked for. */
function checkout_discount_coupon_for(\Stripe\StripeClient $client, array $coupon): \Stripe\Coupon
{
    try {
        return $client->coupons->retrieve($coupon['id']);
    } catch (\Stripe\Exception\InvalidRequestException $e) {
        if ($e->getStripeCode() !== 'resource_missing') {
            throw $e;
        }
    }
    $params = [
        'id' => $coupon['id'],
        'name' => mb_substr($coupon['name'], 0, 40),
        'percent_off' => $coupon['percent_off'],
        'duration' => $coupon['months'] === null ? 'forever' : 'repeating',
    ];
    if ($coupon['months'] !== null) {
        $params['duration_in_months'] = $coupon['months'];
    }
    return $client->coupons->create($params);
}

/**
 * Adds a checkout code's free months and percentage to the Stripe Checkout settings premium_start_checkout() built, and records the use.
 * With no code that applies, an accountant's half price for a buyer they referred goes on in the same way.
 * Returns $params unchanged when neither applies, or the checkout changes an existing plan.
 */
function checkout_discount_apply(PDO $pdo, array $params, int $userId, string $plan, string $cycle, array $attribution, array $group, ?array $replaces): array
{
    if ($replaces !== null) {
        return $params;
    }
    $code = (string) ($attribution['discount_code'] ?? '');
    $discount = $code === '' ? null : checkout_discount_find($pdo, $code);
    if ($discount !== null && checkout_discount_refusal($pdo, $discount, $userId, $plan) !== null) {
        $discount = null;
    }
    // A code the buyer typed is their own choice, so it wins over the accountant who referred them, who is still credited through the source.
    if ($discount === null) {
        $discount = checkout_discount_accountant($pdo, $userId, $attribution['source_code'] ?? null);
        if ($discount === null) {
            return $params;
        }
    }
    $price = premium_group_price($group, $plan, $cycle);
    if ($price === null) {
        return $params;
    }
    $currency = $group['currency'];
    $schedule = checkout_discount_schedule($discount, $price, $cycle, $currency, time());

    // The code's own free months take the place of an affiliate's free month, since Stripe allows one trial.
    unset($params['subscription_data']['trial_period_days']);
    if ($schedule['free_months'] > 0) {
        $params['subscription_data']['trial_end'] = $schedule['free_until'];
    }
    if ((float) $discount['percent_off'] > 0) {
        $coupon = checkout_discount_stripe('coupon.for', [
            'id' => checkout_discount_coupon_id($discount),
            'name' => $discount['label'],
            'percent_off' => (float) $discount['percent_off'],
            'months' => $discount['percent_off_months'] === null ? null : (int) $discount['percent_off_months'],
        ]);
        $params['discounts'] = [['coupon' => $coupon['id']]];
    }
    if ($discount['code_type'] === 'accountant') {
        $params['metadata']['argo_accountant_offer'] = 'half_price';
        $params['subscription_data']['metadata']['argo_accountant_offer'] = 'half_price';
        return $params;
    }
    $params['metadata']['argo_discount'] = $discount['code'];
    $params['subscription_data']['metadata']['argo_discount'] = $discount['code'];

    $pdo->prepare('
        INSERT INTO checkout_discount_uses (discount_id, user_id, plan, billing_cycle, first_payment_at, first_payment_amount, first_payment_currency, environment, created_at)
        VALUES (?, ?, ?, ?, FROM_UNIXTIME(?), ?, ?, ?, NOW())
    ')->execute([
        $discount['id'], $userId, $plan, $cycle, $schedule['first_payment_at'], $schedule['first_payment_amount'], $currency, current_environment(),
    ]);
    return $params;
}

/** Makes a Stripe subscription's next 12 months free, for a member who already pays when they claim a partner's free year; throws PremiumStripeUnavailable when Stripe refuses. */
function checkout_discount_free_year(string $stripeSubscriptionId, int $partnerId): array
{
    return checkout_discount_stripe('subscription.free_year', [
        'id' => $stripeSubscriptionId,
        'partner_id' => $partnerId,
        'coupon' => ['id' => CHECKOUT_DISCOUNT_FREE_YEAR_COUPON, 'name' => 'Free year through a partner', 'percent_off' => 100.0, 'months' => 12],
    ]);
}

/**
 * Checkout code uses whose first payment is $days days away or less, not yet reminded, and whose buyer finished the checkout and still renews, so a missed run is caught up the next day.
 * A buyer who opened checkout more than once is listed once, with their latest use.
 */
function checkout_discount_due_reminders(PDO $pdo, int $days = CHECKOUT_DISCOUNT_REMINDER_DAYS): array
{
    $stmt = $pdo->prepare("
        SELECT u.*, d.code, d.label, d.percent_off, d.percent_off_months, d.free_months, p.name AS partner_name,
            s.subscription_id, s.email, s.billing_cycle AS subscription_cycle
        FROM checkout_discount_uses u
        JOIN checkout_discounts d ON d.id = u.discount_id
        LEFT JOIN partners p ON p.id = d.partner_id
        JOIN premium_subscriptions s ON s.user_id = u.user_id AND s.environment = u.environment
            AND s.payment_method = 'stripe' AND s.status = 'active' AND s.auto_renew = 1
            AND s.created_at >= u.created_at AND s.created_at < u.created_at + INTERVAL 1 DAY
        WHERE u.environment = ? AND u.reminder_sent_at IS NULL
            AND u.first_payment_at > NOW() + INTERVAL 1 DAY
            AND u.first_payment_at <= NOW() + INTERVAL ? DAY
            AND u.first_payment_at > u.created_at + INTERVAL 1 DAY
            AND NOT EXISTS (
                SELECT 1 FROM checkout_discount_uses later
                WHERE later.user_id = u.user_id AND later.environment = u.environment AND later.id > u.id
                    AND later.created_at <= s.created_at
            )
        ORDER BY u.first_payment_at
    ");
    $stmt->execute([current_environment(), $days]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/** Marks a buyer's reminder sent, on every use of theirs with that first payment, so a second checkout they opened never sends it again. */
function checkout_discount_mark_reminded(PDO $pdo, array $use): void
{
    $pdo->prepare('UPDATE checkout_discount_uses SET reminder_sent_at = NOW() WHERE user_id = ? AND environment = ? AND reminder_sent_at IS NULL AND DATE(first_payment_at) = DATE(?)')
        ->execute([$use['user_id'], $use['environment'], $use['first_payment_at']]);
}

/**
 * The lines the plan review shows for a billing cycle, with a discount's schedule or at the usual price when $schedule is null:
 * - today, today_note: what is paid today and why;
 * - pay: rows of [title, amount, note, struck] for "What you pay", struck being the usual price a discounted amount replaces;
 * - summary: rows of [label, value] for the order card.
 */
function checkout_review_lines(?array $schedule, float $price, string $cycle, string $currency, string $planName, int $start): array
{
    $per = $cycle === 'yearly' ? 'a year' : 'a month';
    $money = fn(float $amount): string => checkout_discount_money($amount, $currency);
    $date = fn(int $ts): string => date('j F Y', $ts);
    $summary = [['Plan', $planName . ', ' . $cycle]];
    if ($schedule === null) {
        return [
            'today' => $price,
            'today_note' => $cycle === 'yearly' ? 'Your first year' : 'Your first month',
            'pay' => [['From ' . $date(checkout_discount_add_months($start, $cycle === 'yearly' ? 12 : 1)), $money($price) . " $per", "The usual $planName price", null]],
            'summary' => array_merge($summary, [['Price', $money($price) . " $per"]]),
        ];
    }

    $free = $schedule['free_months'];
    $pay = [];
    if ($free > 0) {
        $summary[] = ['Free months', (string) $free];
    }
    foreach ($schedule['phases'] as $i => [$from, $until, $amount, $payments, $percent]) {
        $title = $until === null ? 'From ' . $date($from) : $date($from) . ' to ' . $date($until);
        $percentText = rtrim(rtrim(number_format($percent, 2), '0'), '.') . '% off';
        if ($percent > 0) {
            $note = $payments === null ? "$percentText for as long as you keep $planName" : $percentText . ', ' . $payments . ' ' . ($cycle === 'yearly' ? 'yearly' : 'monthly') . ' payment' . ($payments === 1 ? '' : 's');
            $label = $payments === null ? ($free > 0 ? 'Then' : 'Price') : ($cycle === 'yearly' && $payments === 1 ? 'Then, for your first ' . ($free > 0 ? 'paid ' : '') . 'year' : 'Then, for ' . $payments . ($cycle === 'yearly' ? ' years' : ' months'));
            $pay[] = [$title, $money($amount) . ($cycle === 'yearly' && $payments === 1 ? '' : " $per"), $note, $money($price)];
            $summary[] = [$label, $money($amount) . ($cycle === 'yearly' && $payments === 1 ? '' : " $per")];
        } else {
            $pay[] = [$title, $money($amount) . " $per", "The usual $planName price", null];
            $endsFirstYear = $i > 0 && checkout_discount_add_months($start, 12) === $from;
            $summary[] = [$i === 0 ? ($free > 0 ? 'Then' : 'Price') : ($endsFirstYear ? 'After your first year' : 'After that'), $money($amount) . " $per"];
        }
    }
    return [
        'today' => $schedule['today'],
        'today_note' => $free > 0 ? checkout_months_text($free) . ' free, until ' . $date($schedule['free_until']) : ($cycle === 'yearly' ? 'Your first year' : 'Your first month'),
        'pay' => $pay,
        'summary' => $summary,
    ];
}

/** "3 months" or "1 month". */
function checkout_months_text(int $months): string
{
    return $months === 1 ? '1 month' : "$months months";
}
