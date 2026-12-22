<?php
// Argo Books Premium is sold on Stripe's own checkout page with Stripe as the seller of record; these functions start that checkout and turn what Stripe reports into premium_subscriptions rows.

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/license_functions.php';
require_once __DIR__ . '/config/pricing.php';
require_once __DIR__ . '/email_sender.php';
require_once __DIR__ . '/track_referral_event.php';
require_once __DIR__ . '/community/affiliate/affiliate_functions.php';

const PREMIUM_STRIPE_PRODUCT_ID = 'argo_books_premium';
const PREMIUM_STRIPE_TAX_CODE = 'txcd_10103001';

/** Stripe could not be reached or refused the call. */
class PremiumStripeUnavailable extends RuntimeException
{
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
            'subscription.retrieve' => $client->subscriptions->retrieve($arg, ['expand' => ['latest_invoice']]),
            'subscription.tag' => $client->subscriptions->update($arg['id'], ['metadata' => $arg['metadata']]),
            'subscription.cancel' => $client->subscriptions->cancel($arg),
            'subscription.cancel_at_period_end' => $client->subscriptions->update($arg, ['cancel_at_period_end' => true]),
            'invoice_payments.for_payment_intent' => $client->invoicePayments->all([
                'payment' => ['type' => 'payment_intent', 'payment_intent' => $arg],
                'limit' => 1,
            ]),
            'price.for_cycle' => premium_stripe_price_for_cycle($client, $arg),
            'portal.create' => premium_stripe_portal_session($client, $arg),
            default => throw new InvalidArgumentException("Unknown Stripe call $op"),
        };
        return $result->toArray();
    } catch (\Stripe\Exception\ApiErrorException $e) {
        error_log("premium: Stripe $op failed: " . $e->getMessage());
        throw new PremiumStripeUnavailable("Stripe $op failed", 0, $e);
    }
}

/** The active price for a billing cycle at the amount in config/pricing.php, made on first use and again whenever that amount changes. */
function premium_stripe_price_for_cycle(\Stripe\StripeClient $client, string $cycle): \Stripe\Price
{
    $pricing = get_pricing_config();
    $yearly = $cycle === 'yearly';
    $amount = (int) round(($yearly ? $pricing['premium_yearly_price'] : $pricing['premium_monthly_price']) * 100);
    $interval = $yearly ? 'year' : 'month';
    $lookupKey = $yearly ? 'argo_premium_yearly' : 'argo_premium_monthly';

    $found = $client->prices->all(['lookup_keys' => [$lookupKey], 'active' => true, 'limit' => 1]);
    $price = $found->data[0] ?? null;
    if ($price !== null && $price->unit_amount === $amount && $price->currency === 'cad'
        && ($price->recurring->interval ?? null) === $interval) {
        return $price;
    }

    try {
        $client->products->retrieve(PREMIUM_STRIPE_PRODUCT_ID);
    } catch (\Stripe\Exception\InvalidRequestException $e) {
        if ($e->getStripeCode() !== 'resource_missing') {
            throw $e;
        }
        $client->products->create([
            'id' => PREMIUM_STRIPE_PRODUCT_ID,
            'name' => 'Argo Books Premium',
            'tax_code' => PREMIUM_STRIPE_TAX_CODE,
        ]);
    }

    // Moving the lookup key leaves existing subscribers on the price they signed up at.
    return $client->prices->create([
        'product' => PREMIUM_STRIPE_PRODUCT_ID,
        'currency' => 'cad',
        'unit_amount' => $amount,
        'recurring' => ['interval' => $interval],
        'tax_behavior' => 'exclusive',
        'lookup_key' => $lookupKey,
        'transfer_lookup_key' => true,
    ]);
}

/** A Stripe billing page session for a customer, using a page setup that offers both current prices. */
function premium_stripe_portal_session(\Stripe\StripeClient $client, array $arg): \Stripe\BillingPortal\Session
{
    $monthly = premium_stripe_price_for_cycle($client, 'monthly')->id;
    $yearly = premium_stripe_price_for_cycle($client, 'yearly')->id;
    $prices = "$monthly,$yearly";

    $configurationId = null;
    foreach ($client->billingPortal->configurations->all(['active' => true, 'limit' => 100])->data as $configuration) {
        if (($configuration->metadata['argo_premium_prices'] ?? '') === $prices) {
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
                'subscription_update' => [
                    'enabled' => true,
                    'default_allowed_updates' => ['price'],
                    'products' => [['product' => PREMIUM_STRIPE_PRODUCT_ID, 'prices' => [$monthly, $yearly]]],
                    'proration_behavior' => 'always_invoice',
                ],
            ],
            'metadata' => ['argo_premium_prices' => $prices],
        ])->id;
    }

    return $client->billingPortal->sessions->create([
        'customer' => $arg['customer'],
        'return_url' => $arg['return_url'],
        'configuration' => $configurationId,
    ]);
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

/** Start a Stripe checkout for a logged-in user and return the address of Stripe's page; $attribution carries what only the buyer's browser knows (visitor_id, source_code, ip). */
function premium_start_checkout(PDO $pdo, int $userId, string $email, string $cycle, array $attribution): string
{
    $cycle = $cycle === 'yearly' ? 'yearly' : 'monthly';
    $price = premium_stripe('price.for_cycle', $cycle);

    $metadata = array_filter([
        'argo_product' => 'premium',
        'argo_user_id' => (string) $userId,
        'environment' => current_environment(),
        'billing_cycle' => $cycle,
        'visitor_id' => (string) ($attribution['visitor_id'] ?? ''),
        'source_code' => (string) ($attribution['source_code'] ?? ''),
        'buyer_ip' => (string) ($attribution['ip'] ?? ''),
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

    $trialDays = premium_affiliate_trial_days($pdo, $userId, (string) ($attribution['source_code'] ?? ''));
    if ($trialDays > 0) {
        $params['subscription_data']['trial_period_days'] = $trialDays;
    }

    $stmt = $pdo->prepare("
        SELECT stripe_customer_id FROM premium_subscriptions
        WHERE user_id = ? AND environment = ? AND payment_method = 'stripe' AND stripe_customer_id IS NOT NULL
        ORDER BY created_at DESC LIMIT 1
    ");
    $stmt->execute([$userId, current_environment()]);
    $customerId = $stmt->fetchColumn();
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

    $existing = premium_row_for_stripe_subscription($pdo, $stripeSubscriptionId);
    if ($existing !== null) {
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
    $price = ((int) ($item['price']['unit_amount'] ?? 0)) / 100;
    $periodEnd = (int) ($item['current_period_end'] ?? 0);
    $invoice = is_array($subscription['latest_invoice'] ?? null) ? $subscription['latest_invoice'] : [];
    $invoiceId = (string) ($invoice['id'] ?? '');
    $paidAmount = ((int) ($invoice['total_excluding_tax'] ?? 0)) / 100;
    $currency = strtoupper((string) ($invoice['currency'] ?? $session['currency'] ?? 'cad'));
    $customerId = premium_stripe_id($session['customer'] ?? '');

    $licenseKey = generate_license_key('premium');

    try {
        $pdo->beginTransaction();

        $pdo->prepare("
            INSERT INTO premium_subscriptions (
                subscription_id, user_id, email, billing_cycle, amount, currency,
                start_date, end_date, status, payment_method, transaction_id,
                stripe_customer_id, stripe_subscription_id, auto_renew, environment, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, NOW(), FROM_UNIXTIME(?), 'active', 'stripe', ?, ?, ?, 1, ?, NOW())
        ")->execute([
            $licenseKey, $user['id'] ?? null, $email, $cycle, $price, $currency,
            $periodEnd, $invoiceId ?: null, $customerId ?: null, $stripeSubscriptionId, current_environment(),
        ]);

        if ($invoiceId !== '' && $paidAmount > 0) {
            $pdo->prepare("
                INSERT INTO premium_subscription_payments (
                    subscription_id, amount, currency, payment_method, transaction_id, status, payment_type, environment, created_at
                ) VALUES (?, ?, ?, 'stripe', ?, 'completed', 'initial', ?, NOW())
            ")->execute([$licenseKey, $paidAmount, $currency, $invoiceId, current_environment()]);
        }

        // The desktop app redeems against premium_subscription_keys, so a paid key is refused without this row; device_id stays NULL so the first redemption binds to it.
        $pdo->prepare("
            INSERT INTO premium_subscription_keys (
                subscription_key, email, duration_months, redeemed_at, device_id, subscription_id, notes
            ) VALUES (?, ?, ?, NOW(), NULL, ?, 'Auto-created for paid subscription')
        ")->execute([$licenseKey, $email, $cycle === 'yearly' ? 12 : 1, $licenseKey]);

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
            'event_data' => ['amount' => (float) $row['amount'], 'currency' => $currency, 'billing_cycle' => $row['billing_cycle']],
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
        premium_mail('send_premium_welcome_email', $row['email'], $licenseKey, $row['billing_cycle'], $row['end_date']);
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
    $amount = ((int) ($invoice['total_excluding_tax'] ?? 0)) / 100;
    $currency = strtoupper((string) ($invoice['currency'] ?? 'cad'));
    $paymentType = ($invoice['billing_reason'] ?? '') === 'subscription_update' ? 'cycle_change' : 'renewal';
    // The first charge after a free trial is the customer's first payment, which the funnel and affiliate counts look for as 'initial'.
    if ($paymentType === 'renewal' && $amount > 0) {
        $paidBefore = $pdo->prepare('SELECT 1 FROM premium_subscription_payments WHERE subscription_id = ? AND environment = ? AND amount > 0 LIMIT 1');
        $paidBefore->execute([$row['subscription_id'], current_environment()]);
        if (!$paidBefore->fetchColumn()) {
            $paymentType = 'initial';
        }
    }
    $periodEnd = premium_invoice_period_end($invoice);

    $pdo->beginTransaction();
    try {
        $recorded = false;
        if ($invoiceId !== '' && $amount > 0) {
            $stmt = $pdo->prepare("
                INSERT INTO premium_subscription_payments (
                    subscription_id, amount, currency, payment_method, transaction_id, status, payment_type, environment, created_at
                ) VALUES (?, ?, ?, 'stripe', ?, 'completed', ?, ?, NOW())
                ON DUPLICATE KEY UPDATE id = id
            ");
            $stmt->execute([$row['subscription_id'], $amount, $currency, $invoiceId, $paymentType, current_environment()]);
            $recorded = $stmt->rowCount() === 1;
        }

        // A plan switch starts a new period that can end before the old one, and a payment Stripe collects while retrying brings back a subscription that ran past its grace.
        $pdo->prepare("
            UPDATE premium_subscriptions
            SET end_date = CASE
                    WHEN ? = 0 THEN end_date
                    WHEN ? = 'cycle_change' THEN FROM_UNIXTIME(?)
                    ELSE GREATEST(end_date, FROM_UNIXTIME(?))
                END,
                status = IF(status IN ('past_due', 'expired'), 'active', status),
                updated_at = NOW()
            WHERE id = ?
        ")->execute([$periodEnd, $paymentType, $periodEnd, $periodEnd, $row['id']]);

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
    $amount = isset($item['price']['unit_amount']) ? ((int) $item['price']['unit_amount']) / 100 : (float) $row['amount'];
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
        SET status = ?, auto_renew = ?, billing_cycle = ?, amount = ?,
            end_date = IF(? IS NULL, end_date, LEAST(end_date, FROM_UNIXTIME(?))),
            cancelled_at = IF(? IN ('cancelled', 'expired'), COALESCE(cancelled_at, NOW()), NULL),
            updated_at = NOW()
        WHERE id = ?
    ")->execute([$status, $autoRenew, $cycle, $amount, $endedAt, $endedAt, $status, $row['id']]);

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

/** A full refund of a Premium payment marks it refunded and ends Premium now, as the refund policy says. */
function premium_record_refund(PDO $pdo, array $charge): void
{
    if (!premium_stripe_mode_matches($charge)) {
        return;
    }
    // A partial refund is a goodwill credit, not a return of the subscription.
    if ((int) ($charge['amount_refunded'] ?? 0) < (int) ($charge['amount'] ?? 0)) {
        return;
    }
    $paymentIntentId = premium_stripe_id($charge['payment_intent'] ?? '');
    if ($paymentIntentId === '') {
        return;
    }

    $invoicePayments = premium_stripe('invoice_payments.for_payment_intent', $paymentIntentId);
    $invoiceId = premium_stripe_id($invoicePayments['data'][0]['invoice'] ?? '');
    if ($invoiceId === '') {
        return;
    }

    $stmt = $pdo->prepare('SELECT id, subscription_id FROM premium_subscription_payments WHERE transaction_id = ? AND environment = ?');
    $stmt->execute([$invoiceId, current_environment()]);
    $payment = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($payment === false) {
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

/** The address of Stripe's billing page for a subscription's customer. */
function premium_billing_portal_url(array $row): string
{
    $session = premium_stripe('portal.create', [
        'customer' => $row['stripe_customer_id'],
        'return_url' => site_url('community/users/subscription.php'),
    ]);
    return (string) $session['url'];
}
