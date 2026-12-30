<?php
require_once __DIR__ . '/store.php';
require_once __DIR__ . '/../../pixeltwin/lib/gifts.php';

/**
 * Takes back what a charge bought once it is fully refunded: a photo pet order, a photo pet gift, or the store purchases its payment made.
 */
function slowsunday_record_charge_refund(PDO $pdo, array $charge): void
{
    // The charge carries the metadata its Checkout Session gave the payment, which names a photo pet order or gift.
    if (isset($charge['metadata']['pixeltwin_order'])) {
        pixeltwin_record_stripe_refund($pdo, $charge);
        return;
    }
    if (isset($charge['metadata']['pixeltwin_gift'])) {
        pixeltwin_record_gift_refund($pdo, $charge);
        return;
    }
    slowsunday_record_refund($pdo, $charge);
}

/**
 * Takes back what a charge bought once its dispute is lost, as a full refund does, and leaves a dispute that is open, won or only a warning alone.
 *
 * @return bool whether the dispute was lost and its charge was taken back
 */
function slowsunday_record_lost_dispute(PDO $pdo, array $dispute): bool
{
    $chargeId = $dispute['charge'] ?? null;
    if (is_array($chargeId)) {
        $chargeId = $chargeId['id'] ?? null;
    }
    if (($dispute['status'] ?? null) !== 'lost' || !is_string($chargeId) || $chargeId === '' || !slowsunday_stripe_mode_matches($dispute)) {
        return false;
    }
    // A dispute does not carry its charge's metadata, which says what was bought and for which environment.
    $charge = slowsunday_stripe_call('charge', $chargeId);
    // The bank has taken the whole payment back, so the charge is settled exactly as a full refund of it would be.
    slowsunday_record_charge_refund($pdo, ['refunded' => true] + $charge);
    return true;
}
