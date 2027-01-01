<?php
// Counts app store badge clicks, because those links leave the site and would otherwise look like the visitor left.
require_once __DIR__ . '/../../track_referral_event.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'POST required']);
    exit;
}

const STORE_CLICK_STORES = ['microsoft-store', 'mac-app-store', 'flathub', 'snap-store'];

$input = json_decode((string) file_get_contents('php://input'), true);
$store = is_array($input) ? (string) ($input['store'] ?? '') : '';
if (!in_array($store, STORE_CLICK_STORES, true)) {
    echo json_encode(['ok' => false]);
    exit;
}

$referer_path = parse_url($_SERVER['HTTP_REFERER'] ?? '', PHP_URL_PATH);

$ok = track_referral_event('store_click', [
    'event_data' => ['store' => $store],
    'page_url'   => is_string($referer_path) ? substr($referer_path, 0, 500) : null,
]);

echo json_encode(['ok' => $ok]);
