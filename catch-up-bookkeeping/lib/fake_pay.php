<?php
// A stand-in for Stripe on a sandbox server with CATCHUP_FAKE_PAY=1, so the page can be worked on with no Stripe key: "paying" sends the buyer straight back as paid.

/** Answers the Stripe calls a catch-up payment makes, in the shape premium_stripe_fake() expects. */
function cu_fake_pay_answer(string $op, mixed $arg): ?array
{
    $path = fn(string $id): string => sys_get_temp_dir() . '/catchup-fake-pay-' . preg_replace('/[^a-zA-Z0-9_]/', '', $id) . '.json';
    if ($op === 'checkout.create') {
        $id = 'cs_test_fake_' . bin2hex(random_bytes(8));
        $session = [
            'id' => $id,
            'livemode' => false,
            'mode' => 'payment',
            'status' => 'complete',
            'payment_status' => 'paid',
            'payment_intent' => 'pi_test_fake_' . bin2hex(random_bytes(8)),
            'created' => time(),
            'metadata' => $arg['metadata'],
            'currency' => $arg['line_items'][0]['price_data']['currency'],
            'amount_total' => $arg['line_items'][0]['price_data']['unit_amount'],
            'customer_details' => ['email' => 'buyer@example.com'],
            'success_url' => $arg['success_url'],
        ];
        file_put_contents($path($id), json_encode($session));
        return ['id' => $id, 'url' => str_replace('{CHECKOUT_SESSION_ID}', $id, $arg['success_url'])];
    }
    if ($op === 'checkout.retrieve' && is_string($arg) && is_file($path($arg))) {
        return json_decode((string) file_get_contents($path($arg)), true);
    }
    return null;
}
