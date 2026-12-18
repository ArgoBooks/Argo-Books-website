<?php
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../slowsunday/lib/creators.php';
require_once __DIR__ . '/../../slowsunday/lib/news.php';

slowsunday_rate_limit('slowsunday_unsubscribe_ip', get_client_ip());

// A mail client's one-click unsubscribe carries the token in the query string and only List-Unsubscribe=One-Click in the body.
$token = $_POST['t'] ?? $_GET['t'] ?? '';
$token = is_string($token) ? $token : '';
$pdo = slowsunday_pdo();

// Link scanners open every link in an email, so only the button's POST unsubscribes.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    // The token is a creator's from an outreach email, or a news subscriber's.
    $inner = slowsunday_unsubscribe($pdo, $token) || slowsunday_news_unsubscribe($pdo, $token)
        ? '<p>You will not get any more emails from Slow Sunday Games.</p>'
        : '<p>This link is not recognised.</p>';
} elseif (slowsunday_creator_by_token($pdo, $token) !== null || slowsunday_subscriber_by_token($pdo, $token, 'unsubscribe') !== null) {
    $inner = '<p>Stop getting emails from Slow Sunday Games?</p>'
        . '<form method="post" action="?t=' . slowsunday_h(rawurlencode($token)) . '">'
        . '<input type="hidden" name="t" value="' . slowsunday_h($token) . '">'
        . '<button type="submit" style="font:inherit;padding:8px 18px;cursor:pointer;">Unsubscribe</button>'
        . '</form>';
} else {
    $inner = '<p>This link is not recognised.</p>';
}

header('Content-Type: text/html; charset=utf-8');
echo slowsunday_mail_html($inner);
