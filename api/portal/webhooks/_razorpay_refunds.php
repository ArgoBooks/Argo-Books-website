<?php
// Razorpay refund events for the portal, called from webhooks/razorpay.php once the signature and the company are known.

require_once __DIR__ . '/../_razorpay.php';

/** Settles the portal refund that a refund.processed or refund.failed event reports. */
function razorpay_webhook_refund_event(PDO $pdo, array $company, array $event): void
{
}
