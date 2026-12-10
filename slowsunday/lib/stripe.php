<?php
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../db_connect.php';

/** Stripe could not be reached or refused the call, so the store cannot answer right now. */
class SlowSundayUnavailable extends RuntimeException
{
}

/**
 * Install (or with null remove) a stand-in for Stripe, called as fn('create', $params) or fn('retrieve', $sessionId), so tests never touch the network.
 */
function slowsunday_stripe_fake(?callable $fn = null): void
{
    $GLOBALS['slowsunday_stripe_fake'] = $fn;
}

function slowsunday_stripe_secret_key(): string
{
    if (current_environment() === 'production') {
        return (string) ($_ENV['SLOWSUNDAY_STRIPE_LIVE_SECRET_KEY'] ?? '');
    }
    $key = (string) ($_ENV['SLOWSUNDAY_STRIPE_SANDBOX_SECRET_KEY'] ?? '');
    if ($key === '') {
        // The store's own Stripe account may not exist yet, so local testing borrows Argo Books' test key.
        $key = (string) ($_ENV['STRIPE_SANDBOX_SECRET_KEY'] ?? '');
    }
    // A sandbox server must never charge real cards, whatever was pasted into its .env.
    return preg_match('/^(sk|rk)_live_/', $key) ? '' : $key;
}

function slowsunday_stripe_webhook_secret(): string
{
    $name = current_environment() === 'production' ? 'SLOWSUNDAY_STRIPE_LIVE_WEBHOOK_SECRET' : 'SLOWSUNDAY_STRIPE_SANDBOX_WEBHOOK_SECRET';
    return (string) ($_ENV[$name] ?? '');
}

/**
 * Runs one Stripe call and returns the Checkout Session it gives back as an array.
 */
function slowsunday_stripe_call(string $op, mixed $arg): array
{
    $fake = $GLOBALS['slowsunday_stripe_fake'] ?? null;
    if ($fake !== null) {
        $result = $fake($op, $arg);
        if (!is_array($result)) {
            throw new SlowSundayUnavailable('Stripe stand-in failed');
        }
        return $result;
    }

    $key = slowsunday_stripe_secret_key();
    if ($key === '') {
        error_log('slowsunday: no Stripe secret key for ' . current_environment());
        throw new SlowSundayUnavailable('No Stripe key');
    }

    try {
        $client = new \Stripe\StripeClient(['api_key' => $key, 'max_network_retries' => 1]);
        $session = $op === 'create'
            ? $client->checkout->sessions->create($arg)
            : $client->checkout->sessions->retrieve($arg);
        return $session->toArray();
    } catch (\Stripe\Exception\ApiErrorException $e) {
        error_log("slowsunday: Stripe $op failed: " . $e->getMessage());
        throw new SlowSundayUnavailable('Stripe failed', 0, $e);
    }
}
