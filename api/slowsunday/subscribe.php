<?php
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../slowsunday/lib/news.php';

$body = slowsunday_body();
slowsunday_rate_limit('slowsunday_subscribe_ip', get_client_ip());
$email = slowsunday_require_email($body);
slowsunday_rate_limit('slowsunday_subscribe_email', $email);

// The answer is the same whoever is on the list, so the form never reveals an address's status.
slowsunday_subscribe(slowsunday_pdo(), $email, slowsunday_news_source($body['from'] ?? null));
slowsunday_respond(200, ['sent' => true]);
