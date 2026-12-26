<?php
require_once __DIR__ . '/_bootstrap.php';

// The Stripe address is private to this buyer, so it is not passed on to other sites as a referrer.
header('Referrer-Policy: no-referrer');

$token = $_GET['c'] ?? '';
// A person opens this in a browser, so a database failure sends them to the home page instead of a JSON answer.
try {
    $url = slowsunday_open_buy(slowsunday_pdo(), is_string($token) ? $token : '', $_COOKIE['ssg_ref'] ?? null);
} catch (PDOException | SlowSundayUnavailable $e) {
    error_log('slowsunday buy link: ' . $e->getMessage());
    $url = null;
}

header('Location: ' . ($url ?? slowsunday_site_url() . '/'), true, 302);
