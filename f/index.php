<?php
// A friend's Refer a friend link lands here: it remembers the link so checkout gives the free month, then opens the home page the way an affiliate's link does.

session_start();
require_once __DIR__ . '/../refer_friend.php';

$link = null;
if ($pdo instanceof PDO) {
    try {
        $link = refer_link_by_code($pdo, $_GET['code'] ?? null);
        if ($link !== null) {
            refer_ensure_source_link($pdo);
        }
    } catch (PDOException $e) {
        error_log('refer: landing for a friend link failed: ' . $e->getMessage());
    }
}

if ($link === null) {
    header('Location: ' . site_url('/'), true, 302);
    exit;
}

$_SESSION['refer_code'] = $link['code'];
setcookie(REFER_COOKIE, $link['code'], [
    'expires' => time() + affiliate_attribution_days() * 86400,
    'path' => '/',
    'secure' => current_environment() === 'production',
    'httponly' => true,
    'samesite' => 'Lax',
]);
header('Location: ' . site_url('/') . '?source=' . rawurlencode(REFER_SOURCE_CODE), true, 302);
exit;
