<?php
// The download link in a transfer email: streams the locked file while it lasts. The file is encrypted with a password Argo never sees.

require_once __DIR__ . '/../../../accountant_transfers.php';
require_once __DIR__ . '/../../../rate_limit_helper.php';
require_once __DIR__ . '/../../../franchise_functions.php';

$token = (string) ($_GET['token'] ?? '');
if (!preg_match('/^[a-f0-9]{48}$/', $token) || $pdo === null) {
    http_response_code(404);
    exit('This link is not valid.');
}
$stmt = $pdo->prepare("SELECT * FROM accountant_transfers WHERE download_token = ? AND environment = ? AND state = 'ready'");
$stmt->execute([$token, current_environment()]);
$transfer = $stmt->fetch();

// Head office picks up every location's report at once, so those downloads have their own, larger allowance.
$limit = $transfer && $transfer['kind'] === 'report' && franchise_enabled() ? 'franchise_report_download' : 'accountant_download';
if (rate_limit_hit($limit, get_client_ip())) {
    http_response_code(429);
    header('Retry-After: ' . rate_limit_window($limit));
    exit('Too many downloads. Please try again in ' . rate_limit_wait_phrase($limit) . '.');
}
$path = $transfer ? accountant_transfer_path($transfer['stored_name']) : null;
if (!$transfer || strtotime((string) $transfer['expires_at']) <= time() || !is_file($path)) {
    http_response_code(410);
    exit('This file is no longer available. Ask for it to be sent again.');
}

$pdo->prepare('UPDATE accountant_transfers SET downloaded_at = COALESCE(downloaded_at, NOW()) WHERE id = ?')->execute([$transfer['id']]);

$name = str_replace(['"', '\\'], '', (string) $transfer['file_name']);
header('Content-Type: application/octet-stream');
header('Content-Length: ' . filesize($path));
header('Content-Disposition: attachment; filename="' . (preg_replace('/[^\x20-\x7E]/', '_', $name) ?? 'books') . '"; filename*=UTF-8\'\'' . rawurlencode($name));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
while (ob_get_level() > 0) {
    ob_end_clean();
}
readfile($path);
