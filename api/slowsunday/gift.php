<?php
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../pixeltwin/lib/gifts.php';

$body = slowsunday_body();
slowsunday_rate_limit('pixeltwin_gift_checkout_ip', get_client_ip());
$pets = $body['pets'] ?? null;
if (!in_array($pets, PIXELTWIN_GIFT_SIZES, true)) {
    slowsunday_fail(400, 'BAD_REQUEST', 'pets must be 1 or 3.');
}

slowsunday_respond(200, ['url' => pixeltwin_create_gift_checkout(slowsunday_pdo(), $pets)]);
