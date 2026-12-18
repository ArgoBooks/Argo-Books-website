<?php
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../slowsunday/lib/news.php';

slowsunday_rate_limit('slowsunday_confirm_ip', get_client_ip());

$token = $_POST['t'] ?? $_GET['t'] ?? '';
$token = is_string($token) ? $token : '';
$pdo = slowsunday_pdo();
$onList = '<p>You\'re on the list.</p><p>We will email you when the next game comes out. Every email has a link to unsubscribe.</p>';

// Link scanners open every link in an email, so only the button's POST confirms.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $inner = slowsunday_confirm_subscriber($pdo, $token) ? $onList : '<p>This link is not recognised.</p>';
} else {
    $subscriber = slowsunday_subscriber_by_token($pdo, $token, 'confirm');
    if ($subscriber === null || $subscriber['status'] === 'unsubscribed') {
        $inner = '<p>This link is not recognised.</p>';
    } elseif ($subscriber['status'] === 'confirmed') {
        $inner = $onList;
    } else {
        $inner = '<p>Get an email from Slow Sunday Games when a new game comes out?</p>'
            . '<form method="post" action="?t=' . slowsunday_h(rawurlencode($token)) . '">'
            . '<input type="hidden" name="t" value="' . slowsunday_h($token) . '">'
            . '<button type="submit" style="font:inherit;padding:8px 18px;cursor:pointer;">Confirm</button>'
            . '</form>';
    }
}

header('Content-Type: text/html; charset=utf-8');
echo slowsunday_mail_html($inner);
