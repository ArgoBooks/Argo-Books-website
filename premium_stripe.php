<?php
// Argo Books Premium is sold on Stripe's own checkout page with Stripe as the seller of record; these functions start that checkout and turn what Stripe reports into premium_subscriptions rows.

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/license_functions.php';
require_once __DIR__ . '/config/pricing.php';
require_once __DIR__ . '/email_sender.php';
require_once __DIR__ . '/track_referral_event.php';
require_once __DIR__ . '/community/affiliate/affiliate_functions.php';
require_once __DIR__ . '/refer_friend.php';
require_once __DIR__ . '/checkout_discounts.php';

const PREMIUM_STRIPE_PRODUCT_ID = 'argo_books_premium';
const PREMIUM_PAYROLL_STRIPE_PRODUCT_ID = 'argo_books_premium_payroll';
const PREMIUM_STRIPE_TAX_CODE = 'txcd_10103001';
// Raise this when the billing page's settings change, so Stripe gets a page setup with the new settings.
const PREMIUM_PORTAL_VERSION = '3';

/** Stripe could not be reached or refused the call. */
class PremiumStripeUnavailable extends RuntimeException
{
}

/** The buyer is in a country Stripe Managed Payments can't sell to. */
class PremiumNotSoldThere extends RuntimeException
{
}

/** Whether Stripe counts $currency in whole units rather than hundredths. */
function premium_stripe_zero_decimal(string $currency): bool
{
    return in_array(strtoupper($currency), ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'], true);
}

/** An amount in $currency as Stripe's unit_amount, in the currency's smallest unit. */
function premium_stripe_minor(float $amount, string $currency): int
{
    return (int) round($amount * (premium_stripe_zero_decimal($currency) ? 1 : 100));
}

/** A Stripe amount in $currency's smallest unit back in whole units of the currency. */
function premium_stripe_major(int $amount, string $currency): float
{
    return premium_stripe_zero_decimal($currency) ? (float) $amount : $amount / 100;
}

/** Install (or with null remove) a stand-in for Stripe, called as fn($op, $arg) for every call premium_stripe() makes, so tests never touch the network. */
function premium_stripe_fake(?callable $fn = null): void
{
    $GLOBALS['premium_stripe_fake'] = $fn;
}

/** Install (or with null remove) a stand-in for the Premium emails, called as fn($function, $args), so tests never send mail. */
function premium_mail_fake(?callable $fn = null): void
{
    $GLOBALS['premium_mail_fake'] = $fn;
}

/** Send one of the Premium emails in email_sender.php by name. */
function premium_mail(string $function, mixed ...$args): bool
{
    $fake = $GLOBALS['premium_mail_fake'] ?? null;
    if ($fake !== null) {
        return (bool) $fake($function, $args);
    }
    return (bool) $function(...$args);
}

function premium_stripe_secret_key(): string
{
    if (current_environment() === 'production') {
        $key = (string) ($_ENV['STRIPE_LIVE_SECRET_KEY'] ?? '');
        // A production server must never hand out Premium for a test card, whatever was pasted into its .env.
        return preg_match('/^(sk|rk)_live_/', $key) ? $key : '';
    }
    $key = (string) ($_ENV['STRIPE_SANDBOX_SECRET_KEY'] ?? '');
    // A sandbox server must never charge real cards, whatever was pasted into its .env.
    return preg_match('/^(sk|rk)_live_/', $key) ? '' : $key;
}

function premium_stripe_webhook_secret(): string
{
    $name = current_environment() === 'production' ? 'STRIPE_LIVE_PREMIUM_WEBHOOK_SECRET' : 'STRIPE_SANDBOX_PREMIUM_WEBHOOK_SECRET';
    return (string) ($_ENV[$name] ?? '');
}

/** Whether a Stripe object was made with live money on a production server, or with test money on a sandbox one. */
function premium_stripe_mode_matches(array $object): bool
{
    return ($object['livemode'] ?? null) === (current_environment() === 'production');
}

/** Runs one Stripe call and returns what Stripe gave back as an array, or throws PremiumStripeUnavailable. */
function premium_stripe(string $op, mixed $arg = null): array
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
        error_log('premium: no Stripe secret key for ' . current_environment());
        throw new PremiumStripeUnavailable('No Stripe key');
    }

    try {
        $client = new \Stripe\StripeClient(['api_key' => $key, 'max_network_retries' => 1]);
        $result = match ($op) {
            'checkout.create' => $client->checkout->sessions->create($arg),
            'checkout.retrieve' => $client->checkout->sessions->retrieve($arg),
            'checkout.expire' => $client->checkout->sessions->expire($arg),
            'subscription.retrieve' => $client->subscriptions->retrieve($arg, ['expand' => ['latest_invoice', 'items.data.price.currency_options']]),
            'subscription.tag' => $client->subscriptions->update($arg['id'], ['metadata' => $arg['metadata']]),
            'subscription.cancel' => $client->subscriptions->cancel($arg),
            'subscription.cancel_at_period_end' => premium_stripe_cancel_at_period_end($client, $arg),
            'subscription.end_replaced' => premium_stripe_end_replaced($client, $arg['id'], $arg['replaced_by']),
            // Stripe moves a subscription's next payment to the end of a free trial, and proration_behavior none charges nothing for the days in between.
            'subscription.push_back' => $client->subscriptions->update(
                $arg['id'],
                ['trial_end' => $arg['trial_end'], 'proration_behavior' => 'none'],
                ['idempotency_key' => $arg['idempotency_key']]
            ),
            'invoice_payments.for_payment_intent' => $client->invoicePayments->all([
                'payment' => ['type' => 'payment_intent', 'payment_intent' => $arg],
                'limit' => 1,
                'expand' => ['data.invoice'],
            ]),
            'price.for' => premium_stripe_price_for($client, $arg['plan'], $arg['cycle'], $arg['group'] ?? 'cad'),
            'portal.create' => premium_stripe_portal_session($client, $arg),
            default => throw new InvalidArgumentException("Unknown Stripe call $op"),
        };
        return $result->toArray();
    } catch (\Stripe\Exception\ApiErrorException $e) {
        error_log("premium: Stripe $op failed: " . $e->getMessage());
        throw new PremiumStripeUnavailable("Stripe $op failed", 0, $e);
    }
}

/** Stop a subscription from renewing, dropping a plan change still waiting for the period end. */
function premium_stripe_cancel_at_period_end(\Stripe\StripeClient $client, string $subscriptionId): \Stripe\Subscription
{
    $scheduleId = premium_stripe_id($client->subscriptions->retrieve($subscriptionId)->toArray()['schedule'] ?? '');
    // Stripe refuses to change the cancel setting of a subscription that a schedule manages.
    if ($scheduleId !== '') {
        $client->subscriptionSchedules->release($scheduleId);
    }
    return $client->subscriptions->update($subscriptionId, ['cancel_at_period_end' => true]);
}

/** End a subscription that a plan change replaced: stop it now and refund the unused part of its last payment, once however often this runs. */
function premium_stripe_end_replaced(\Stripe\StripeClient $client, string $subscriptionId, string $replacedBy): \Stripe\Subscription
{
    $subscription = $client->subscriptions->retrieve($subscriptionId, ['expand' => ['latest_invoice']]);
    if ($subscription->status !== 'canceled') {
        $client->subscriptions->cancel($subscriptionId);
        $subscription = $client->subscriptions->retrieve($subscriptionId, ['expand' => ['latest_invoice']]);
    }
    $data = $subscription->toArray();
    $invoice = is_array($data['latest_invoice'] ?? null) ? $data['latest_invoice'] : [];
    if (premium_unused_refund($data, $invoice) <= 0 || ($invoice['id'] ?? '') === '') {
        return $subscription;
    }

    $payments = $client->invoicePayments->all(['invoice' => $invoice['id'], 'status' => 'paid', 'limit' => 1])->toArray();
    $paymentIntent = premium_stripe_id($payments['data'][0]['payment']['payment_intent'] ?? '');
    if ($paymentIntent === '') {
        return $subscription;
    }
    $alreadyRefunded = 0;
    foreach ($client->refunds->all(['payment_intent' => $paymentIntent, 'limit' => 100])->data as $earlier) {
        if (($earlier->metadata['argo_replaced_by'] ?? '') === $replacedBy) {
            return $subscription;
        }
        $alreadyRefunded += in_array($earlier->status, ['failed', 'canceled'], true) ? 0 : (int) $earlier->amount;
    }
    $refund = premium_unused_refund($data, $invoice, $alreadyRefunded);
    if ($refund <= 0) {
        return $subscription;
    }
    $client->refunds->create(
        ['payment_intent' => $paymentIntent, 'amount' => $refund, 'metadata' => ['argo_replaced_by' => $replacedBy]],
        ['idempotency_key' => 'argo-replaced-' . $subscriptionId]
    );
    return $subscription;
}

/** The unused part of what a stopped subscription's last invoice collected, in the currency's smallest unit, for the time left in its period, less what was already refunded from that payment. */
function premium_unused_refund(array $subscription, array $invoice, int $alreadyRefunded = 0): int
{
    $paid = (int) ($invoice['amount_paid'] ?? 0);
    $item = $subscription['items']['data'][0] ?? [];
    $start = (int) ($item['current_period_start'] ?? 0);
    $end = (int) ($item['current_period_end'] ?? 0);
    $stoppedAt = max($start, (int) ($subscription['ended_at'] ?? 0) ?: time());
    if ($paid <= 0 || $end <= $start || $stoppedAt >= $end) {
        return 0;
    }
    $refund = (int) floor($paid * ($end - $stoppedAt) / ($end - $start));
    // A refund of the whole charge reads as a full refund, and Stripe refuses more than is left, so the smallest unit always stays charged.
    return max(0, min($refund, $paid - $alreadyRefunded - 1));
}

/** The active Stripe price for a plan and billing cycle in a price group from premium_price_groups(), made on first use and again whenever an amount in config/pricing.php or config/local_prices.php changes: the CAD price, plus the group's own amount as a currency option. */
function premium_stripe_price_for(\Stripe\StripeClient $client, string $plan, string $cycle, string $groupKey = 'cad'): \Stripe\Price
{
    $payroll = $plan === 'premium_payroll';
    $yearly = $cycle === 'yearly';
    $planKey = $payroll ? 'premium_payroll' : 'premium';
    $cycleKey = $yearly ? 'yearly' : 'monthly';
    $group = premium_price_groups()[$groupKey] ?? null;
    $local = $group === null ? null : premium_group_price($group, $planKey, $cycleKey);
    if ($local === null) {
        throw new InvalidArgumentException("No $planKey $cycleKey price in price group $groupKey");
    }
    $amount = premium_stripe_minor(premium_plan_price($planKey, $cycleKey), 'CAD');
    $options = [];
    if ($groupKey !== 'cad') {
        $currency = strtolower($group['currency']);
        $options[$currency] = [
            'unit_amount' => premium_stripe_minor($local, $currency),
            'tax_behavior' => $group['tax_included'] ? 'inclusive' : 'exclusive',
        ];
    }
    $interval = $yearly ? 'year' : 'month';
    $lookupKey = 'argo_premium_' . ($payroll ? 'payroll_' : '') . $cycleKey . ($groupKey === 'cad' ? '' : '_' . $groupKey);
    $productId = $payroll ? PREMIUM_PAYROLL_STRIPE_PRODUCT_ID : PREMIUM_STRIPE_PRODUCT_ID;

    $found = $client->prices->all(['lookup_keys' => [$lookupKey], 'active' => true, 'limit' => 1, 'expand' => ['data.currency_options']]);
    $price = $found->data[0] ?? null;
    if ($price !== null && $price->unit_amount === $amount && $price->currency === 'cad'
        && ($price->recurring->interval ?? null) === $interval
        && premium_stripe_price_options($price->toArray()) === $options) {
        return $price;
    }

    try {
        $client->products->retrieve($productId);
    } catch (\Stripe\Exception\InvalidRequestException $e) {
        if ($e->getStripeCode() !== 'resource_missing') {
            throw $e;
        }
        $client->products->create([
            'id' => $productId,
            'name' => 'Argo Books ' . premium_plan_name($payroll ? 'premium_payroll' : 'premium'),
            'tax_code' => PREMIUM_STRIPE_TAX_CODE,
        ]);
    }

    // Moving the lookup key leaves existing subscribers on the price they signed up at; tax is added on top of the CAD price, and the group's own amount has tax inside it where shop prices there do.
    $params = [
        'product' => $productId,
        'currency' => 'cad',
        'unit_amount' => $amount,
        'recurring' => ['interval' => $interval],
        'tax_behavior' => 'exclusive',
        'lookup_key' => $lookupKey,
        'transfer_lookup_key' => true,
        'metadata' => ['argo_price_group' => $groupKey],
    ];
    if ($options !== []) {
        $params['currency_options'] = $options;
    }
    return $client->prices->create($params);
}

/** The price group a Stripe price was made for, from the metadata premium_stripe_price_for() gives it, or null for a CAD price made before price groups. */
function premium_stripe_price_group_of(array $price): ?string
{
    return ((string) ($price['metadata']['argo_price_group'] ?? '')) ?: null;
}

/** A price's currency options other than its CAD default, as currency => [unit_amount, tax_behavior], sorted by currency. */
function premium_stripe_price_options(array $price): array
{
    $options = [];
    foreach ($price['currency_options'] ?? [] as $currency => $option) {
        if ($currency !== 'cad') {
            $options[$currency] = ['unit_amount' => $option['unit_amount'] ?? null, 'tax_behavior' => $option['tax_behavior'] ?? null];
        }
    }
    ksort($options);
    return $options;
}

/** A Stripe billing page session for a customer, using a page setup that offers Premium from price group $arg['premium_group'] and Premium with payroll from $arg['payroll_group'] at their current prices, or no plan switching when $arg['plan_switching'] is false or the Premium group is unknown, opened at the confirm step of a plan switch when $arg['switch'] is given; $arg['current_price'] names the price the subscription is on. */
function premium_stripe_portal_session(\Stripe\StripeClient $client, array $arg): \Stripe\BillingPortal\Session
{
    $groups = premium_price_groups();
    $group = array_key_exists('premium_group', $arg) ? $groups[(string) $arg['premium_group']] ?? null : $groups['cad'];
    $switching = ($arg['plan_switching'] ?? true) && $group !== null ? '1' : '0';
    $priceIds = [];
    if ($switching === '1') {
        // A subscription can't change currency, so Premium with payroll is offered only from a group that prices it in the subscriber's currency.
        $payrollGroup = array_key_exists('payroll_group', $arg)
            ? $groups[(string) $arg['payroll_group']] ?? null
            : premium_payroll_price_group($group['currency']);
        if ($payrollGroup !== null && ($payrollGroup['currency'] !== $group['currency'] || $payrollGroup['payroll_monthly'] === null)) {
            $payrollGroup = null;
        }
        foreach (['monthly', 'yearly'] as $cycle) {
            $priceIds['premium'][$cycle] = premium_stripe_price_for($client, 'premium', $cycle, $group['key'])->id;
            if ($payrollGroup !== null) {
                $priceIds['premium_payroll'][$cycle] = premium_stripe_price_for($client, 'premium_payroll', $cycle, $payrollGroup['key'])->id;
            }
        }
        // Stripe lets a subscription change plan only from a price the page setup lists, so a subscriber kept on an older price gets it in place of the current one.
        $current = $arg['current_price'] ?? [];
        $currentPlan = match ($current['product'] ?? '') {
            PREMIUM_STRIPE_PRODUCT_ID => 'premium',
            PREMIUM_PAYROLL_STRIPE_PRODUCT_ID => 'premium_payroll',
            default => null,
        };
        $currentCycle = match ($current['interval'] ?? '') {
            'month' => 'monthly',
            'year' => 'yearly',
            default => null,
        };
        if ($currentPlan !== null && $currentCycle !== null && ($current['id'] ?? '') !== '') {
            // A payroll subscriber where payroll isn't offered keeps only their own payroll price, so they can still move down to Premium.
            if (isset($priceIds[$currentPlan])) {
                $priceIds[$currentPlan][$currentCycle] = $current['id'];
            } elseif ($currentPlan === 'premium_payroll') {
                $priceIds['premium_payroll'] = [$currentCycle => $current['id']];
            }
        }
    }
    $prices = implode(',', array_merge(...array_map('array_values', array_values($priceIds))));
    $products = [];
    foreach ([PREMIUM_STRIPE_PRODUCT_ID => 'premium', PREMIUM_PAYROLL_STRIPE_PRODUCT_ID => 'premium_payroll'] as $productId => $plan) {
        if (isset($priceIds[$plan])) {
            $products[] = ['product' => $productId, 'prices' => array_values($priceIds[$plan])];
        }
    }

    $configurationId = null;
    foreach ($client->billingPortal->configurations->all(['active' => true, 'limit' => 100])->autoPagingIterator() as $configuration) {
        // A page setup made before the settings below last changed has an older version, so a fresh one replaces it.
        if (($configuration->metadata['argo_premium_prices'] ?? '') === $prices
            && ($configuration->metadata['argo_portal_version'] ?? '') === PREMIUM_PORTAL_VERSION
            && ($configuration->metadata['argo_plan_switching'] ?? '1') === $switching) {
            $configurationId = $configuration->id;
            break;
        }
    }
    if ($configurationId === null) {
        $configurationId = $client->billingPortal->configurations->create([
            'business_profile' => ['headline' => 'Manage your Argo Books Premium subscription'],
            'features' => [
                'invoice_history' => ['enabled' => true],
                'payment_method_update' => ['enabled' => true],
                'subscription_cancel' => ['enabled' => true, 'mode' => 'at_period_end'],
                'subscription_update' => $switching === '0' ? ['enabled' => false] : [
                    'enabled' => true,
                    'default_allowed_updates' => ['price'],
                    'products' => $products,
                    'proration_behavior' => 'always_invoice',
                    // A move down keeps payroll to the end of the period already paid for, so switching up and straight back can't buy payroll for a few cents.
                    'schedule_at_period_end' => ['conditions' => [['type' => 'decreasing_item_amount']]],
                    // A plan switch during an affiliate's free month keeps the rest of the free days instead of charging at once.
                    'trial_update_behavior' => 'continue_trial',
                ],
            ],
            'metadata' => ['argo_premium_prices' => $prices, 'argo_portal_version' => PREMIUM_PORTAL_VERSION, 'argo_plan_switching' => $switching],
        // Stripe accepts trial_update_behavior only from this API version, which is newer than the one the SDK sends.
        ], ['stripe_version' => '2025-09-30.clover'])->id;
    }

    $params = [
        'customer' => $arg['customer'],
        'return_url' => $arg['return_url'],
        'configuration' => $configurationId,
    ];
    $switch = $arg['switch'] ?? null;
    $switchPrice = $switch === null ? null
        : $priceIds[$switch['plan'] === 'premium_payroll' ? 'premium_payroll' : 'premium'][$switch['cycle'] === 'yearly' ? 'yearly' : 'monthly'] ?? null;
    if ($switchPrice !== null) {
        $params['flow_data'] = [
            'type' => 'subscription_update_confirm',
            'subscription_update_confirm' => [
                'subscription' => $switch['subscription'],
                'items' => [[
                    'id' => $switch['item'],
                    'price' => $switchPrice,
                    'quantity' => 1,
                ]],
            ],
            'after_completion' => [
                'type' => 'redirect',
                'redirect' => ['return_url' => site_url('community/users/subscription.php')],
            ],
        ];
    }
    return $client->billingPortal->sessions->create($params);
}

/** The plan a subscription is on, from the Stripe product of its price; Premium bought before payroll had its own plan keeps Canadian payroll, which its row or its key records. */
function premium_stripe_tier(array $price, string $currentTier, string $keyTier = 'premium'): string
{
    if (premium_stripe_id($price['product'] ?? '') === PREMIUM_PAYROLL_STRIPE_PRODUCT_ID) {
        return 'premium_payroll';
    }
    return in_array('premium_payroll_ca', [$currentTier, $keyTier], true) ? 'premium_payroll_ca' : 'premium';
}

/** The plan a paid checkout gives; a checkout opened on the site before payroll had its own plan carries no argo_plan and keeps the Canadian payroll it was sold with. */
function premium_checkout_tier(array $meta, array $price): string
{
    return premium_stripe_tier($price, ($meta['argo_plan'] ?? '') === '' ? 'premium_payroll_ca' : 'premium');
}

/** The plan a checkout request asks for; anything but the payroll plan's exact id buys Premium. */
function premium_checkout_plan(?string $param): string
{
    return $param === 'premium_payroll' ? 'premium_payroll' : 'premium';
}

/** Free days for a first-time subscriber who arrived through an approved affiliate's link; 0 for everyone else, including the affiliate themselves. */
function premium_affiliate_trial_days(PDO $pdo, int $userId, string $sourceCode): int
{
    $days = affiliate_customer_trial_days();
    if ($days <= 0 || $sourceCode === '') {
        return 0;
    }
    $stmt = $pdo->prepare("SELECT user_id FROM affiliates WHERE source_code = ? AND status = 'approved' AND environment = ? LIMIT 1");
    $stmt->execute([$sourceCode, current_environment()]);
    $affiliateUserId = $stmt->fetchColumn();
    if ($affiliateUserId === false || (int) $affiliateUserId === $userId) {
        return 0;
    }
    // The free month is for new customers, so anyone who has had Premium before pays from the start.
    $stmt = $pdo->prepare('SELECT 1 FROM premium_subscriptions WHERE user_id = ? AND environment = ? LIMIT 1');
    $stmt->execute([$userId, current_environment()]);
    return $stmt->fetchColumn() ? 0 : $days;
}

/** The currency Stripe bills a subscription row in, which is CAD unless the row records another. */
function premium_billed_currency(array $row): string
{
    return strtoupper((string) ($row['charged_currency'] ?? '')) ?: 'CAD';
}

/** Whether a subscription changes plan and billing cycle through a new checkout instead of the billing page, which is how one billed in rupees changes, because its Indian e-mandate covers only the amount it was set up for. */
function premium_changes_by_new_checkout(array $row): bool
{
    return premium_billed_currency($row) === 'INR';
}

/** Whether a subscription can change plan or billing cycle now through a new checkout, from a visitor in $country. */
function premium_changes_by_checkout(array $row, ?string $country = null): bool
{
    return ($row['payment_method'] ?? '') === 'stripe'
        && !empty($row['stripe_subscription_id'])
        && premium_changes_by_new_checkout($row)
        && premium_sold_in($country)
        && in_array($row['status'] ?? '', ['active', 'cancelled'], true);
}

/** Start a Stripe checkout for a logged-in user and return the address of Stripe's page; $attribution carries what only the buyer's browser knows (visitor_id, source_code, ip, country), and $replaces is the subscription row a plan change ends once the new one is paid. */
function premium_start_checkout(PDO $pdo, int $userId, string $email, string $cycle, array $attribution, string $plan = 'premium', ?array $replaces = null): string
{
    $cycle = $cycle === 'yearly' ? 'yearly' : 'monthly';
    $plan = premium_checkout_plan($plan);
    $country = strtoupper((string) ($attribution['country'] ?? '')) ?: null;
    if (!premium_sold_in($country)) {
        throw new PremiumNotSoldThere("Premium is not sold in $country");
    }
    // A plan change stays in the currency of the subscription it replaces, since a Stripe customer can't hold subscriptions in two currencies.
    if ($replaces !== null) {
        $currency = premium_billed_currency($replaces);
        $group = premium_subscription_price_group($currency, ($replaces['price_group'] ?? null) ?: null, $country);
        if ($group !== null && premium_group_price($group, $plan, $cycle) === null) {
            $group = premium_payroll_price_group($currency);
        }
        if ($group === null) {
            throw new InvalidArgumentException("No $plan price in $currency for a plan change");
        }
        $chargeCurrency = $group['key'] === 'cad' ? null : $currency;
    } else {
        ['group' => $group, 'currency' => $chargeCurrency] = premium_checkout_price($country, $plan);
    }
    $price = premium_stripe('price.for', ['plan' => $plan, 'cycle' => $cycle, 'group' => $group['key']]);

    $metadata = array_filter([
        'argo_product' => 'premium',
        'argo_user_id' => (string) $userId,
        'environment' => current_environment(),
        'billing_cycle' => $cycle,
        'argo_plan' => $plan,
        'argo_price_group' => $group['key'],
        'argo_country' => (string) $country,
        'visitor_id' => (string) ($attribution['visitor_id'] ?? ''),
        'source_code' => (string) ($attribution['source_code'] ?? ''),
        'buyer_ip' => (string) ($attribution['ip'] ?? ''),
        'argo_replaces' => (string) ($replaces['subscription_id'] ?? ''),
        'argo_replaces_subscription' => (string) ($replaces['stripe_subscription_id'] ?? ''),
    ], fn($value) => $value !== '');

    $params = [
        'mode' => 'subscription',
        'line_items' => [['price' => $price['id'], 'quantity' => 1]],
        'managed_payments' => ['enabled' => true],
        'client_reference_id' => (string) $userId,
        'metadata' => $metadata,
        'subscription_data' => ['metadata' => $metadata],
        'success_url' => site_url('pricing/premium/thank-you/') . '?session_id={CHECKOUT_SESSION_ID}',
        'cancel_url' => site_url('pricing/'),
    ];
    // Naming the currency charges the group's own amount wherever the buyer's address is; without it, Stripe charges the CAD price in the buyer's currency where it can.
    if ($chargeCurrency !== null) {
        $params['currency'] = strtolower($chargeCurrency);
    }

    $trialDays = $replaces !== null ? 0 : premium_affiliate_trial_days($pdo, $userId, (string) ($attribution['source_code'] ?? ''));
    $referOffer = $replaces !== null ? null : refer_checkout_offer($pdo, $userId, $attribution);
    if ($referOffer !== null) {
        $trialDays = max($trialDays, $referOffer['days']);
        $params['metadata']['argo_refer_link'] = (string) $referOffer['link_id'];
        $params['subscription_data']['metadata']['argo_refer_link'] = (string) $referOffer['link_id'];
    }
    if ($trialDays > 0) {
        $params['subscription_data']['trial_period_days'] = $trialDays;
    }
    $params = checkout_discount_apply($pdo, $params, $userId, $plan, $cycle, $attribution, $group, $replaces);

    if ($replaces !== null) {
        $customerId = $replaces['stripe_customer_id'] ?? null;
    } else {
        // Stripe refuses a subscription in another currency than the customer's earlier ones, so only a customer billed in this checkout's currency is reused.
        $billed = strtoupper($chargeCurrency ?? 'CAD');
        $stmt = $pdo->prepare("
            SELECT stripe_customer_id FROM premium_subscriptions
            WHERE user_id = ? AND environment = ? AND payment_method = 'stripe' AND stripe_customer_id IS NOT NULL
                AND " . ($billed === 'CAD' ? 'charged_currency IS NULL' : 'charged_currency = ?') . "
            ORDER BY created_at DESC LIMIT 1
        ");
        $stmt->execute($billed === 'CAD' ? [$userId, current_environment()] : [$userId, current_environment(), $billed]);
        $customerId = $stmt->fetchColumn();
    }
    if ($customerId) {
        $params['customer'] = $customerId;
    } else {
        $params['customer_email'] = $email;
    }

    $session = premium_stripe('checkout.create', $params);
    return (string) $session['url'];
}

function premium_row_for_stripe_subscription(PDO $pdo, string $stripeSubscriptionId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM premium_subscriptions WHERE stripe_subscription_id = ? AND environment = ?');
    $stmt->execute([$stripeSubscriptionId, current_environment()]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row === false ? null : $row;
}

/** The id inside a field Stripe sends either as an id or as the expanded object. */
function premium_stripe_id(mixed $value): string
{
    return is_array($value) ? (string) ($value['id'] ?? '') : (string) $value;
}

/** The plan's price before tax as [amount, currency] in the currency Stripe bills the subscription in, which outside Canada is one of the price's currency options; null when Stripe's copy leaves it out, or leaves out the latest invoice that tells the tax inside a tax-inclusive price unless $beforeTax is false. */
function premium_subscription_plan_amount(array $subscription, bool $beforeTax = true): ?array
{
    $price = $subscription['items']['data'][0]['price'] ?? [];
    $priceCurrency = strtolower((string) ($price['currency'] ?? 'cad'));
    $currency = strtolower((string) ($subscription['currency'] ?? $priceCurrency));
    $option = $currency === $priceCurrency ? $price : ($price['currency_options'][$currency] ?? []);
    if (!isset($option['unit_amount'])) {
        return null;
    }
    $amount = (int) $option['unit_amount'];
    if ($beforeTax && ($option['tax_behavior'] ?? '') === 'inclusive') {
        $invoice = is_array($subscription['latest_invoice'] ?? null) ? $subscription['latest_invoice'] : [];
        $total = (int) ($invoice['total'] ?? 0);
        if ($total <= 0 || !isset($invoice['total_excluding_tax'])) {
            return null;
        }
        $amount = (int) round($amount * (int) $invoice['total_excluding_tax'] / $total);
    }
    return [premium_stripe_major($amount, $currency), strtoupper($currency)];
}

/** An amount Stripe charged, as [CAD amount, amount charged, currency charged], the last two null for CAD; every total in the admin adds up the CAD amount. */
function premium_charged_amounts(float $amount, string $currency, ?array $row = null): array
{
    $currency = strtoupper($currency);
    if ($currency === 'CAD') {
        return [$amount, null, null];
    }
    $cad = pricing_to_cad($amount, $currency);
    // Without today's rate the subscription's own CAD amount gives the rate it was last stored at.
    if ($cad === null && ($row['charged_currency'] ?? null) === $currency && (float) ($row['charged_amount'] ?? 0) > 0) {
        $cad = round($amount * (float) $row['amount'] / (float) $row['charged_amount'], 2);
    }
    if ($cad === null) {
        error_log("premium: no exchange rate for $currency, so $amount $currency is stored as 0 CAD");
    }
    return [$cad ?? 0.0, $amount, $currency];
}

/** Move a subscriber's row and license key onto the subscription their plan change bought, then end the one it replaces; null when there is no such row, so the checkout makes a new key instead. */
function premium_move_to_new_subscription(PDO $pdo, array $meta, string $stripeSubscriptionId, array $item, array $values, array $paid): ?array
{
    $replaced = (string) $meta['argo_replaces_subscription'];
    $stmt = $pdo->prepare("
        SELECT * FROM premium_subscriptions
        WHERE subscription_id = ? AND user_id = ? AND environment = ? AND payment_method = 'stripe' AND stripe_subscription_id = ?
    ");
    $stmt->execute([(string) ($meta['argo_replaces'] ?? ''), (int) ($meta['argo_user_id'] ?? 0), current_environment(), $replaced]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row === false) {
        $moved = premium_row_for_stripe_subscription($pdo, $stripeSubscriptionId);
        if ($moved !== null) {
            return $moved;
        }
        // A second plan change paid from another open checkout finds the row already moved, so its subscription is ended and refunded instead of making a second key.
        $stmt = $pdo->prepare("SELECT * FROM premium_subscriptions WHERE subscription_id = ? AND user_id = ? AND environment = ? AND payment_method = 'stripe'");
        $stmt->execute([(string) ($meta['argo_replaces'] ?? ''), (int) ($meta['argo_user_id'] ?? 0), current_environment()]);
        $current = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($current === false) {
            return null;
        }
        premium_stripe('subscription.end_replaced', ['id' => $stripeSubscriptionId, 'replaced_by' => (string) $current['stripe_subscription_id']]);
        return $current;
    }
    $keyTier = $pdo->prepare('SELECT plan_tier FROM premium_subscription_keys WHERE subscription_key = ?');
    $keyTier->execute([$row['subscription_id']]);
    $planTier = premium_stripe_tier($item['price'] ?? [], $row['plan_tier'], (string) $keyTier->fetchColumn());
    [$paidAmount, $chargedPaid, $chargedPaidCurrency] = $paid;

    $pdo->beginTransaction();
    try {
        $update = $pdo->prepare("
            UPDATE premium_subscriptions
            SET stripe_subscription_id = ?, stripe_customer_id = COALESCE(?, stripe_customer_id), billing_cycle = ?,
                amount = ?, currency = 'CAD', charged_amount = ?, charged_currency = ?, price_group = ?, plan_tier = ?,
                end_date = FROM_UNIXTIME(?), status = 'active', auto_renew = 1, cancelled_at = NULL,
                transaction_id = COALESCE(?, transaction_id), updated_at = NOW()
            WHERE id = ? AND stripe_subscription_id = ?
        ");
        $update->execute([
            $stripeSubscriptionId, $values['stripe_customer_id'] ?: null, $values['billing_cycle'],
            $values['amount'], $values['charged_amount'], $values['charged_currency'], $values['price_group'], $planTier,
            $values['end_date'], $values['transaction_id'] ?: null, $row['id'], $replaced,
        ]);
        // The success page and Stripe's notice can both get here, and only the first moves the row.
        if ($update->rowCount() === 0) {
            $pdo->rollBack();
            return premium_row_for_stripe_subscription($pdo, $stripeSubscriptionId);
        }
        $recorded = false;
        if ($values['transaction_id'] !== '' && ($chargedPaid ?? $paidAmount) > 0) {
            $insert = $pdo->prepare("
                INSERT INTO premium_subscription_payments (
                    subscription_id, amount, currency, charged_amount, charged_currency, payment_method, transaction_id, status, payment_type, environment, created_at
                ) VALUES (?, ?, 'CAD', ?, ?, 'stripe', ?, 'completed', 'cycle_change', ?, NOW())
                ON DUPLICATE KEY UPDATE id = id
            ");
            $insert->execute([$row['subscription_id'], $paidAmount, $chargedPaid, $chargedPaidCurrency, $values['transaction_id'], current_environment()]);
            $recorded = $insert->rowCount() === 1;
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    try {
        premium_stripe('subscription.tag', ['id' => $stripeSubscriptionId, 'metadata' => ['argo_license_key' => $row['subscription_id']]]);
    } catch (Throwable $e) {
        error_log("premium: could not tag Stripe subscription $stripeSubscriptionId: " . $e->getMessage());
    }
    if ($recorded) {
        track_subscription_event('premium_paid', $row['subscription_id'], [
            'amount' => $paidAmount, 'currency' => 'CAD', 'payment_type' => 'cycle_change', 'payment_method' => 'stripe',
        ]);
    }
    // A failure here reaches Stripe's notice, whose retry ends the old subscription through the early return in premium_fulfil_checkout().
    premium_stripe('subscription.end_replaced', ['id' => $replaced, 'replaced_by' => $stripeSubscriptionId]);
    return premium_row_for_stripe_subscription($pdo, $stripeSubscriptionId);
}

/** Record a paid Premium checkout once and return its row, or null when it is not a paid Premium checkout for this server; the success page and Stripe's notice both call it, and only the first creates the key. */
function premium_fulfil_checkout(PDO $pdo, array $session): ?array
{
    $meta = $session['metadata'] ?? [];
    if (($meta['argo_product'] ?? '') !== 'premium'
        || ($meta['environment'] ?? '') !== current_environment()
        || !premium_stripe_mode_matches($session)
        || ($session['mode'] ?? '') !== 'subscription'
        || ($session['status'] ?? '') !== 'complete'
        || !in_array($session['payment_status'] ?? '', ['paid', 'no_payment_required'], true)) {
        return null;
    }
    $stripeSubscriptionId = premium_stripe_id($session['subscription'] ?? '');
    if ($stripeSubscriptionId === '') {
        return null;
    }

    $replaced = (string) ($meta['argo_replaces_subscription'] ?? '');
    $existing = premium_row_for_stripe_subscription($pdo, $stripeSubscriptionId);
    if ($existing !== null) {
        // An earlier call that moved the row may have stopped before the old subscription ended.
        if ($replaced !== '') {
            premium_stripe('subscription.end_replaced', ['id' => $replaced, 'replaced_by' => $stripeSubscriptionId]);
        }
        return $existing;
    }

    $userId = (int) ($meta['argo_user_id'] ?? 0);
    $stmt = $pdo->prepare('SELECT id, email FROM community_users WHERE id = ?');
    $stmt->execute([$userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    $email = $user['email'] ?? (string) ($session['customer_details']['email'] ?? '');

    $subscription = premium_stripe('subscription.retrieve', $stripeSubscriptionId);
    $item = $subscription['items']['data'][0] ?? [];
    $cycle = ($item['price']['recurring']['interval'] ?? 'month') === 'year' ? 'yearly' : 'monthly';
    $replacedRow = $replaced === '' ? null : premium_row_for_stripe_subscription($pdo, $replaced);
    // A free trial's first invoice shows no tax, so a tax-inclusive price is stored with its tax until the first renewal syncs it.
    $plan = premium_subscription_plan_amount($subscription) ?? premium_subscription_plan_amount($subscription, false) ?? [0.0, 'CAD'];
    [$price, $chargedPrice, $chargedCurrency] = premium_charged_amounts($plan[0], $plan[1], $replacedRow);
    $periodEnd = (int) ($item['current_period_end'] ?? 0);
    $planTier = premium_checkout_tier($meta, $item['price'] ?? []);
    $priceGroup = premium_stripe_price_group_of($item['price'] ?? []);
    $invoice = is_array($subscription['latest_invoice'] ?? null) ? $subscription['latest_invoice'] : [];
    $invoiceId = (string) ($invoice['id'] ?? '');
    [$paidAmount, $chargedPaid, $chargedPaidCurrency] = premium_charged_amounts(
        premium_invoice_collected_before_tax($invoice),
        (string) ($invoice['currency'] ?? $session['currency'] ?? 'cad'),
        $replacedRow
    );
    $currency = 'CAD';
    $customerId = premium_stripe_id($session['customer'] ?? '');

    if ($replaced !== '') {
        $moved = premium_move_to_new_subscription($pdo, $meta, $stripeSubscriptionId, $item, [
            'billing_cycle' => $cycle, 'amount' => $price, 'charged_amount' => $chargedPrice, 'charged_currency' => $chargedCurrency,
            'price_group' => $priceGroup, 'end_date' => $periodEnd, 'transaction_id' => $invoiceId, 'stripe_customer_id' => $customerId,
        ], [$paidAmount, $chargedPaid, $chargedPaidCurrency]);
        if ($moved !== null) {
            return $moved;
        }
    }

    $licenseKey = generate_license_key('premium');

    try {
        $pdo->beginTransaction();

        $pdo->prepare("
            INSERT INTO premium_subscriptions (
                subscription_id, user_id, email, billing_cycle, amount, currency, charged_amount, charged_currency, price_group,
                start_date, end_date, status, payment_method, transaction_id,
                stripe_customer_id, stripe_subscription_id, auto_renew, plan_tier, environment, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), FROM_UNIXTIME(?), 'active', 'stripe', ?, ?, ?, 1, ?, ?, NOW())
        ")->execute([
            $licenseKey, $user['id'] ?? null, $email, $cycle, $price, $currency, $chargedPrice, $chargedCurrency, $priceGroup,
            $periodEnd, $invoiceId ?: null, $customerId ?: null, $stripeSubscriptionId, $planTier, current_environment(),
        ]);

        if ($invoiceId !== '' && ($chargedPaid ?? $paidAmount) > 0) {
            $pdo->prepare("
                INSERT INTO premium_subscription_payments (
                    subscription_id, amount, currency, charged_amount, charged_currency, payment_method, transaction_id, status, payment_type, environment, created_at
                ) VALUES (?, ?, ?, ?, ?, 'stripe', ?, 'completed', 'initial', ?, NOW())
            ")->execute([$licenseKey, $paidAmount, $currency, $chargedPaid, $chargedPaidCurrency, $invoiceId, current_environment()]);
        }

        // The desktop app redeems against premium_subscription_keys, so a paid key is refused without this row; device_id stays NULL so the first redemption binds to it.
        $pdo->prepare("
            INSERT INTO premium_subscription_keys (
                subscription_key, email, duration_months, plan_tier, redeemed_at, device_id, subscription_id, notes
            ) VALUES (?, ?, ?, ?, NOW(), NULL, ?, 'Auto-created for paid subscription')
        ")->execute([$licenseKey, $email, $cycle === 'yearly' ? 12 : 1, $planTier, $licenseKey]);

        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        // The other caller recorded this checkout between our check and our insert.
        if ($e->getCode() === '23000') {
            $row = premium_row_for_stripe_subscription($pdo, $stripeSubscriptionId);
            if ($row !== null) {
                return $row;
            }
        }
        throw $e;
    }

    $row = premium_row_for_stripe_subscription($pdo, $stripeSubscriptionId);
    premium_after_signup($pdo, $row, $meta, $paidAmount, $currency);
    return $row;
}

/** Everything a new subscription sets off once its rows are saved; none of it may undo the sale, so each part only logs its failure. */
function premium_after_signup(PDO $pdo, array $row, array $meta, float $paidAmount, string $currency): void
{
    $licenseKey = $row['subscription_id'];
    $visitorId = ($meta['visitor_id'] ?? '') !== '' ? $meta['visitor_id'] : null;
    $sourceCode = ($meta['source_code'] ?? '') !== '' ? $meta['source_code'] : null;
    $userId = $row['user_id'] !== null ? (int) $row['user_id'] : null;

    try {
        premium_stripe('subscription.tag', [
            'id' => $row['stripe_subscription_id'],
            'metadata' => ['argo_license_key' => $licenseKey],
        ]);
    } catch (Throwable $e) {
        error_log("premium: could not tag Stripe subscription {$row['stripe_subscription_id']}: " . $e->getMessage());
    }

    try {
        refer_record_join($pdo, $row, $meta);
    } catch (Throwable $e) {
        error_log('premium: could not record the Refer a friend join: ' . $e->getMessage());
    }

    if ($sourceCode !== null) {
        try {
            $pdo->prepare("UPDATE referral_visits SET converted = 1, license_key = ? WHERE source_code = ? AND converted = 0 ORDER BY visited_at DESC LIMIT 1")
                ->execute([$licenseKey, $sourceCode]);
        } catch (Throwable $e) {
            error_log('premium: could not mark referral conversion: ' . $e->getMessage());
        }
    }

    try {
        // The buyer's address is the one their browser came from at checkout, since this may run inside Stripe's notice.
        $common = [
            'visitor_id' => $visitorId,
            'source_code' => $sourceCode,
            'subscription_id' => $licenseKey,
            'user_id' => $userId,
            'allow_bot' => true,
            'ip_address' => ($meta['buyer_ip'] ?? '') !== '' ? $meta['buyer_ip'] : null,
            'page_url' => '/pricing/premium/checkout/',
        ];
        track_referral_event('premium_signup', $common + [
            'event_data' => ['amount' => (float) $row['amount'], 'currency' => $currency, 'billing_cycle' => $row['billing_cycle'], 'plan' => $row['plan_tier']],
        ]);
        // A free trial starts with nothing paid, so its first payment is tracked when the trial ends.
        if ($paidAmount > 0) {
            track_referral_event('premium_paid', $common + [
                'event_data' => ['amount' => $paidAmount, 'currency' => $currency, 'payment_type' => 'initial', 'payment_method' => 'stripe'],
            ]);
        }
        if ($visitorId !== null) {
            backfill_visitor_events($visitorId, $licenseKey, $userId);
        }
    } catch (Throwable $e) {
        error_log('premium: could not track signup events: ' . $e->getMessage());
    }

    try {
        premium_mail('send_premium_welcome_email', $row['email'], $licenseKey, $row['billing_cycle'], $row['end_date'], $row['plan_tier']);
    } catch (Throwable $e) {
        error_log("premium: could not send the license key email for $licenseKey: " . $e->getMessage());
    }

    try {
        premium_mail('send_premium_new_customer_admin_notification', $row['email'], $licenseKey, $row['billing_cycle'], $paidAmount, $currency);
    } catch (Throwable $e) {
        error_log('premium: could not send the new customer notification: ' . $e->getMessage());
    }
}

/** The service period an invoice paid for ends at the latest charged line's end; a credit line for unused time runs to the old period's end. */
function premium_invoice_period_end(array $invoice): int
{
    $end = 0;
    foreach ($invoice['lines']['data'] ?? [] as $line) {
        if ((int) ($line['amount'] ?? 0) < 0) {
            continue;
        }
        $end = max($end, (int) ($line['period']['end'] ?? 0));
    }
    return $end;
}

/** The pre-tax share of what Stripe collected for an invoice, in whole units of its currency; customer credit can pay part or all of an invoice, and that part is no new money. */
function premium_invoice_collected_before_tax(array $invoice): float
{
    $total = (int) ($invoice['total'] ?? 0);
    if ($total <= 0) {
        return 0.0;
    }
    $collected = (int) round(((int) ($invoice['total_excluding_tax'] ?? 0)) * ((int) ($invoice['amount_paid'] ?? 0)) / $total);
    return premium_stripe_major($collected, (string) ($invoice['currency'] ?? 'cad'));
}

/** Record a paid renewal or plan change, which moves end_date to the end of the paid period. */
function premium_record_invoice_paid(PDO $pdo, array $invoice): void
{
    if (!premium_stripe_mode_matches($invoice)) {
        return;
    }
    // The first invoice belongs to the checkout, which premium_fulfil_checkout() records.
    if (($invoice['billing_reason'] ?? '') === 'subscription_create') {
        return;
    }
    $stripeSubscriptionId = premium_stripe_id($invoice['parent']['subscription_details']['subscription'] ?? '');
    $row = $stripeSubscriptionId === '' ? null : premium_row_for_stripe_subscription($pdo, $stripeSubscriptionId);
    if ($row === null) {
        return;
    }

    $invoiceId = (string) ($invoice['id'] ?? '');
    [$amount, $chargedAmount, $chargedCurrency] = premium_charged_amounts(premium_invoice_collected_before_tax($invoice), (string) ($invoice['currency'] ?? 'cad'), $row);
    $collected = $chargedAmount ?? $amount;
    $currency = 'CAD';
    $planChange = ($invoice['billing_reason'] ?? '') === 'subscription_update';
    $paymentType = $planChange ? 'cycle_change' : 'renewal';
    // A subscription's first collected payment, such as the first charge after a free trial or a plan switch that ended one, is what the funnel and affiliate counts look for as 'initial'.
    if ($collected > 0) {
        $paidBefore = $pdo->prepare('SELECT 1 FROM premium_subscription_payments WHERE subscription_id = ? AND environment = ? AND (amount > 0 OR charged_amount > 0) LIMIT 1');
        $paidBefore->execute([$row['subscription_id'], current_environment()]);
        if (!$paidBefore->fetchColumn()) {
            $paymentType = 'initial';
        }
    }
    $periodEnd = premium_invoice_period_end($invoice);

    $pdo->beginTransaction();
    try {
        $recorded = false;
        if ($invoiceId !== '' && $collected > 0) {
            $stmt = $pdo->prepare("
                INSERT INTO premium_subscription_payments (
                    subscription_id, amount, currency, charged_amount, charged_currency, payment_method, transaction_id, status, payment_type, environment, created_at
                ) VALUES (?, ?, ?, ?, ?, 'stripe', ?, 'completed', ?, ?, NOW())
                ON DUPLICATE KEY UPDATE id = id
            ");
            $stmt->execute([$row['subscription_id'], $amount, $currency, $chargedAmount, $chargedCurrency, $invoiceId, $paymentType, current_environment()]);
            $recorded = $stmt->rowCount() === 1;
        }

        // A plan switch starts a new period that can end before the old one, and a payment Stripe collects while retrying brings back a subscription that ran past its grace.
        $pdo->prepare("
            UPDATE premium_subscriptions
            SET end_date = CASE
                    WHEN ? = 0 THEN end_date
                    WHEN ? = 1 THEN FROM_UNIXTIME(?)
                    ELSE GREATEST(end_date, FROM_UNIXTIME(?))
                END,
                status = IF(status IN ('past_due', 'expired'), 'active', status),
                updated_at = NOW()
            WHERE id = ?
        ")->execute([$periodEnd, $planChange ? 1 : 0, $periodEnd, $periodEnd, $row['id']]);

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    if ($recorded) {
        track_subscription_event('premium_paid', $row['subscription_id'], [
            'amount' => $amount,
            'currency' => $currency,
            'payment_type' => $paymentType,
            'payment_method' => 'stripe',
        ]);
    }
}

/** Bring a row in line with the subscription as Stripe holds it now, since Stripe's notices can arrive late and out of order; the notice's own copy stands in when Stripe can't be reached. */
function premium_sync_latest_subscription(PDO $pdo, array $subscription): void
{
    $id = (string) ($subscription['id'] ?? '');
    if ($id === '' || !premium_stripe_mode_matches($subscription) || premium_row_for_stripe_subscription($pdo, $id) === null) {
        return;
    }
    try {
        $subscription = premium_stripe('subscription.retrieve', $id);
    } catch (PremiumStripeUnavailable $e) {
        error_log("premium: subscription $id not fetched from Stripe, syncing from the notice instead: " . $e->getMessage());
    }
    premium_sync_subscription($pdo, $subscription);
}

/** Bring a premium_subscriptions row in line with Stripe's subscription, and send the emails a change of state calls for. */
function premium_sync_subscription(PDO $pdo, array $subscription): void
{
    if (!premium_stripe_mode_matches($subscription)) {
        return;
    }
    $row = premium_row_for_stripe_subscription($pdo, (string) ($subscription['id'] ?? ''));
    $stripeStatus = (string) ($subscription['status'] ?? '');
    // An incomplete subscription has not been paid for yet, so there is nothing to change.
    if ($row === null || in_array($stripeStatus, ['incomplete', ''], true)) {
        return;
    }

    $item = $subscription['items']['data'][0] ?? [];
    $cycle = ($item['price']['recurring']['interval'] ?? null) === 'year' ? 'yearly'
        : (isset($item['price']['recurring']['interval']) ? 'monthly' : $row['billing_cycle']);
    $plan = isset($item['price']) ? premium_subscription_plan_amount($subscription) : null;
    [$amount, $chargedAmount, $chargedCurrency] = $plan !== null
        ? premium_charged_amounts($plan[0], $plan[1], $row)
        : [(float) $row['amount'], $row['charged_amount'] ?? null, $row['charged_currency'] ?? null];
    // The key keeps the tier it was issued with through every plan switch, so it still shows Canadian payroll when the row moves to Premium with payroll and back.
    $keyTier = $pdo->prepare('SELECT plan_tier FROM premium_subscription_keys WHERE subscription_key = ?');
    $keyTier->execute([$row['subscription_id']]);
    $planTier = isset($item['price']) ? premium_stripe_tier($item['price'], $row['plan_tier'], (string) $keyTier->fetchColumn()) : $row['plan_tier'];
    $priceGroup = isset($item['price']) ? premium_stripe_price_group_of($item['price']) : ($row['price_group'] ?? null);
    $cancelling = !empty($subscription['cancel_at_period_end']) || !empty($subscription['cancel_at']);

    if (in_array($stripeStatus, ['canceled', 'incomplete_expired'], true)) {
        [$status, $autoRenew] = ['expired', 0];
    } elseif (in_array($stripeStatus, ['past_due', 'unpaid'], true)) {
        [$status, $autoRenew] = ['past_due', 1];
    } elseif ($cancelling) {
        [$status, $autoRenew] = ['cancelled', 0];
    } else {
        [$status, $autoRenew] = ['active', 1];
    }
    $endedAt = isset($subscription['ended_at']) ? (int) $subscription['ended_at'] : null;

    $pdo->prepare("
        UPDATE premium_subscriptions
        SET status = ?, auto_renew = ?, billing_cycle = ?, amount = ?, charged_amount = ?, charged_currency = ?, price_group = ?, plan_tier = ?,
            end_date = IF(? IS NULL, end_date, LEAST(end_date, FROM_UNIXTIME(?))),
            cancelled_at = IF(? IN ('cancelled', 'expired'), COALESCE(cancelled_at, NOW()), NULL),
            updated_at = NOW()
        WHERE id = ?
    ")->execute([$status, $autoRenew, $cycle, $amount, $chargedAmount, $chargedCurrency, $priceGroup, $planTier, $endedAt, $endedAt, $status, $row['id']]);

    $old = $row['status'];
    if ($old === $status) {
        return;
    }
    $fresh = premium_row_for_stripe_subscription($pdo, (string) $subscription['id']);
    $licenseKey = $row['subscription_id'];

    try {
        if ($status === 'cancelled') {
            premium_mail('send_premium_subscription_cancelled_email', $row['email'], $licenseKey, $fresh['end_date']);
            premium_mail('send_premium_subscription_cancelled_admin_notification', $row['email'], $licenseKey, $fresh['end_date'], 'Stripe billing page');
            track_subscription_event('premium_churned', $licenseKey, ['reason' => 'cancelled']);
        } elseif ($status === 'active' && $old === 'cancelled') {
            premium_mail('send_premium_subscription_reactivated_email', $row['email'], $licenseKey, $fresh['end_date'], $cycle);
        } elseif ($status === 'expired' && $old !== 'cancelled') {
            // A subscription that ends without a cancel first ran out of payment retries or was refunded.
            premium_mail('send_premium_subscription_cancelled_admin_notification', $row['email'], $licenseKey, $fresh['end_date'], 'Stripe ended it (payment not collected or refunded)');
            track_subscription_event('premium_churned', $licenseKey, ['reason' => 'ended_by_stripe']);
        }
    } catch (Throwable $e) {
        error_log("premium: follow-up for $licenseKey ($old to $status) failed: " . $e->getMessage());
    }
}

/** A full refund of a Premium payment marks it refunded and ends Premium now, as the refund policy says, unless the payment belongs to a subscription a plan change has since replaced; a partial refund only lowers the payment to what was kept. */
function premium_record_refund(PDO $pdo, array $charge): void
{
    if (!premium_stripe_mode_matches($charge)) {
        return;
    }
    $charged = (int) ($charge['amount'] ?? 0);
    $refunded = (int) ($charge['amount_refunded'] ?? 0);
    $paymentIntentId = premium_stripe_id($charge['payment_intent'] ?? '');
    if ($paymentIntentId === '') {
        return;
    }

    $invoicePayments = premium_stripe('invoice_payments.for_payment_intent', $paymentIntentId);
    $invoice = $invoicePayments['data'][0]['invoice'] ?? '';
    $invoiceId = premium_stripe_id($invoice);
    if ($invoiceId === '') {
        return;
    }

    $stmt = $pdo->prepare('SELECT id, subscription_id, amount, charged_amount FROM premium_subscription_payments WHERE transaction_id = ? AND environment = ?');
    $stmt->execute([$invoiceId, current_environment()]);
    $payment = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($payment === false) {
        return;
    }
    // A partial refund, such as the unused part a plan change gives back, is no return of the subscription.
    if ($refunded < $charged) {
        premium_record_partial_refund($pdo, $payment, is_array($invoice) ? $invoice : [], $refunded / max(1, $charged));
        return;
    }
    $pdo->prepare("UPDATE premium_subscription_payments SET status = 'refunded' WHERE id = ? AND status = 'completed'")
        ->execute([$payment['id']]);

    $stmt = $pdo->prepare('SELECT * FROM premium_subscriptions WHERE subscription_id = ? AND environment = ?');
    $stmt->execute([$payment['subscription_id'], current_environment()]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row === false || $row['status'] === 'expired') {
        return;
    }
    $invoiceSubscription = is_array($invoice) ? premium_stripe_id($invoice['parent']['subscription_details']['subscription'] ?? '') : '';
    if ($invoiceSubscription !== '' && $invoiceSubscription !== (string) $row['stripe_subscription_id']) {
        return;
    }

    $pdo->prepare("
        UPDATE premium_subscriptions
        SET status = 'expired', auto_renew = 0, end_date = LEAST(end_date, NOW()),
            cancelled_at = COALESCE(cancelled_at, NOW()), updated_at = NOW()
        WHERE id = ?
    ")->execute([$row['id']]);
    track_subscription_event('premium_churned', $row['subscription_id'], ['reason' => 'refunded']);

    if (!empty($row['stripe_subscription_id'])) {
        try {
            premium_stripe('subscription.cancel', $row['stripe_subscription_id']);
        } catch (PremiumStripeUnavailable $e) {
            // Cancelling from the dashboard together with the refund leaves nothing for this call to cancel.
            error_log("premium: refund of {$row['subscription_id']}: Stripe subscription not cancelled here: " . $e->getMessage());
        }
    }
}

/** Lower a payment to the share of its invoice that was kept, worked out from the invoice each time so a repeated notice changes nothing, and keep its CAD amount at the rate it was first stored at. */
function premium_record_partial_refund(PDO $pdo, array $payment, array $invoice, float $refundedShare): void
{
    if (!isset($invoice['total'], $invoice['total_excluding_tax'], $invoice['amount_paid'])) {
        return;
    }
    $kept = round(premium_invoice_collected_before_tax($invoice) * (1 - $refundedShare), 2);
    if ($payment['charged_amount'] === null) {
        [$amount, $chargedAmount] = [$kept, null];
    } else {
        $rate = (float) $payment['charged_amount'] > 0 ? (float) $payment['amount'] / (float) $payment['charged_amount'] : 0.0;
        [$amount, $chargedAmount] = [round($kept * $rate, 2), $kept];
    }
    $pdo->prepare('UPDATE premium_subscription_payments SET amount = ?, charged_amount = ? WHERE id = ?')
        ->execute([$amount, $chargedAmount, $payment['id']]);
}

/** Whether a subscription can move to Premium with payroll on Stripe's billing page from a visitor in $country, which needs Premium sold there and payroll priced in the currency the subscription is billed in. */
function premium_can_add_payroll(array $row, ?string $country = null): bool
{
    return ($row['payment_method'] ?? '') === 'stripe'
        && !empty($row['stripe_customer_id'])
        && ($row['status'] ?? '') !== 'expired'
        && !premium_changes_by_new_checkout($row)
        && premium_sold_in($country)
        && premium_payroll_price_group(premium_billed_currency($row)) !== null
        && in_array($row['plan_tier'] ?? 'premium', ['premium', 'premium_payroll_ca'], true);
}

/** The price group keys a subscription switches between on Stripe's billing page: Premium at the price of the country it was bought from when that is in the subscription's currency, else of the group its Stripe price names, and Premium with payroll at the payroll price in that currency. */
function premium_billing_page_groups(array $row, array $subscription): array
{
    $currency = strtoupper((string) ($subscription['currency'] ?? premium_billed_currency($row)));
    $own = premium_country_price_group(($subscription['metadata']['argo_country'] ?? null) ?: null);
    $premium = $own !== null && $own['currency'] === $currency
        ? $own
        : premium_subscription_price_group($currency, premium_stripe_price_group_of($subscription['items']['data'][0]['price'] ?? []) ?? (($row['price_group'] ?? null) ?: null));
    $payroll = premium_payroll_price_group($currency);
    return ['premium' => $premium['key'] ?? null, 'payroll' => $payroll['key'] ?? null];
}

/** The address of Stripe's billing page for a subscription's customer visiting from $country, opened at the confirm step of a switch to Premium with payroll when $switchTo asks for it. */
function premium_billing_portal_url(array $row, ?string $switchTo = null, ?string $country = null): string
{
    $arg = [
        'customer' => $row['stripe_customer_id'],
        'return_url' => site_url('community/users/subscription.php'),
        'plan_switching' => !premium_changes_by_new_checkout($row) && premium_sold_in($country),
    ];
    $subscription = [];
    if (!empty($row['stripe_subscription_id'])) {
        try {
            $subscription = premium_stripe('subscription.retrieve', $row['stripe_subscription_id']);
        } catch (PremiumStripeUnavailable $e) {
            error_log("premium: subscription {$row['stripe_subscription_id']} not fetched for the billing page: " . $e->getMessage());
        }
    }
    $item = $subscription['items']['data'][0] ?? [];
    ['premium' => $arg['premium_group'], 'payroll' => $arg['payroll_group']] = premium_billing_page_groups($row, $subscription);
    if (isset($item['price']['id'])) {
        $arg['current_price'] = [
            'id' => (string) $item['price']['id'],
            'product' => premium_stripe_id($item['price']['product'] ?? ''),
            'interval' => (string) ($item['price']['recurring']['interval'] ?? ''),
        ];
    }
    $itemId = (string) ($item['id'] ?? '');
    if ($switchTo === 'premium_payroll' && premium_can_add_payroll($row, $country) && $itemId !== '') {
        try {
            $session = premium_stripe('portal.create', $arg + ['switch' => [
                'subscription' => $row['stripe_subscription_id'],
                'item' => $itemId,
                'plan' => 'premium_payroll',
                'cycle' => $row['billing_cycle'] === 'yearly' ? 'yearly' : 'monthly',
            ]]);
            return (string) $session['url'];
        } catch (PremiumStripeUnavailable $e) {
            // The plain billing page still lets the customer switch plans when Stripe refuses to open the confirm step.
            error_log("premium: payroll switch page for {$row['subscription_id']} failed, opening the plain billing page: " . $e->getMessage());
        }
    }
    $session = premium_stripe('portal.create', $arg);
    return (string) $session['url'];
}
