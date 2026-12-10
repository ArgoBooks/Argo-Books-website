<?php
require_once __DIR__ . '/_bootstrap.php';

$body = slowsunday_body();
slowsunday_rate_limit('slowsunday_links_ip', get_client_ip());
$email = slowsunday_require_email($body);
slowsunday_rate_limit('slowsunday_links_email', $email);

$purchases = slowsunday_purchases_for_email(slowsunday_pdo(), $email);
if ($purchases !== []) {
    slowsunday_send_links($email, $purchases);
}
slowsunday_respond(200, ['sent' => true]);
