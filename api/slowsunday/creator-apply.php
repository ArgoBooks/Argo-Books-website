<?php
require_once __DIR__ . '/_bootstrap.php';

$body = slowsunday_body();
slowsunday_rate_limit('slowsunday_creator_apply_ip', get_client_ip());

$result = slowsunday_apply_affiliate(slowsunday_pdo(), $body);
if (!$result['ok']) {
    slowsunday_fail(400, 'BAD_REQUEST', [
        'bad_name' => 'Please enter your name, 2 to 120 characters.',
        'bad_email' => 'Please enter a valid email address.',
        'bad_channel' => 'Please enter your channel address, starting with https://.',
        'bad_pitch' => 'Please keep your message to 500 characters.',
    ][$result['error']]);
}
slowsunday_respond(200, ['sent' => true]);
