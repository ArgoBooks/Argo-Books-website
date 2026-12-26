<?php
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../slowsunday/lib/bundle.php';

$body = slowsunday_body();
slowsunday_rate_limit('slowsunday_bundle_checkout_ip', get_client_ip());

$ref = slowsunday_valid_ref($_COOKIE['ssg_ref'] ?? null) ?? '';

slowsunday_respond(200, ['url' => slowsunday_create_bundle_checkout(slowsunday_pdo(), slowsunday_bundle_from($body['from'] ?? null), $ref)]);
