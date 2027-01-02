<?php
// Square's oauth.authorization.revoked for the sales sync application: the business removed Argo Books in its Square Dashboard.

require_once __DIR__ . '/../db_connect.php';
require_once __DIR__ . '/../api/feeds/lib/feeds.php';

if (!feeds_enabled()) {
    http_response_code(404);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}

$signatureKey = feeds_config('square')['webhook_key'];
if ($signatureKey === '') {
    error_log('feeds square webhook: the webhook signature key for ' . current_environment() . ' is not set');
    http_response_code(500);
    exit;
}

$rawBody = (string) file_get_contents('php://input');
$signature = (string) ($_SERVER['HTTP_X_SQUARE_HMACSHA256_SIGNATURE'] ?? '');
if (!feeds_square_signature_valid(site_url('/webhooks/square-feed.php'), $rawBody, $signatureKey, $signature)) {
    http_response_code(401);
    exit;
}

$event = json_decode($rawBody, true);
$merchantId = is_array($event) && is_string($event['merchant_id'] ?? null) ? $event['merchant_id'] : '';
if (($event['type'] ?? '') === 'oauth.authorization.revoked' && $merchantId !== '') {
    if (!$pdo instanceof PDO) {
        error_log('feeds square webhook: no database connection');
        http_response_code(500);
        exit;
    }
    // Square can deliver the event late, so a connection made after the removal stays.
    $revokedAt = strtotime((string) ($event['data']['object']['revocation']['revoked_at'] ?? $event['created_at'] ?? '')) ?: time();
    try {
        feeds_square_revoked($pdo, $merchantId, $revokedAt);
    } catch (Throwable $e) {
        error_log('feeds square webhook: ending the connections of merchant ' . $merchantId . ' failed: ' . $e->getMessage());
        http_response_code(500);
        exit;
    }
}

http_response_code(200);
header('Content-Type: application/json');
echo json_encode(['received' => true]);
