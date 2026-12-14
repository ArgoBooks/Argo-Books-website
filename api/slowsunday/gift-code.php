<?php
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../pixeltwin/lib/gifts.php';

$body = slowsunday_body();
slowsunday_rate_limit('pixeltwin_gift_code_ip', get_client_ip());
$session = $body['session'] ?? null;
if (!is_string($session) || preg_match('/^cs_[A-Za-z0-9_]{1,250}\z/', $session) !== 1) {
    slowsunday_fail(400, 'BAD_REQUEST', 'session must be a Checkout Session id.');
}

$gift = pixeltwin_gift_for_thanks(slowsunday_pdo(), $session);
if ($gift === null) {
    slowsunday_fail(404, 'NOT_FOUND', 'That gift was not found.');
}
slowsunday_respond(200, $gift);
