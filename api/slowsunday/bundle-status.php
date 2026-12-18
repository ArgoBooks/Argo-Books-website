<?php
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../slowsunday/lib/bundle.php';

$body = slowsunday_body();
slowsunday_rate_limit('slowsunday_bundle_status_ip', get_client_ip());
$session = $body['session'] ?? null;
if (!is_string($session) || preg_match('/^cs_[A-Za-z0-9_]{1,250}\z/', $session) !== 1) {
    slowsunday_fail(400, 'BAD_REQUEST', 'session must be a Checkout Session id.');
}

$status = slowsunday_bundle_status(slowsunday_pdo(), $session);
if ($status === null) {
    slowsunday_fail(404, 'NOT_FOUND', 'That bundle was not found.');
}
slowsunday_respond(200, ['status' => $status]);
