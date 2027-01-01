<?php
// Qonto's v1/consent-revocations: the business removed Argo Books in Qonto. Each connection has its own subscription and secret.

require_once __DIR__ . '/../db_connect.php';
require_once __DIR__ . '/../api/feeds/lib/feeds.php';

const QONTO_FEED_WEBHOOK_MAX_BYTES = 65536;

if (!feeds_enabled()) {
    http_response_code(404);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}

$rawBody = (string) file_get_contents('php://input', false, null, 0, QONTO_FEED_WEBHOOK_MAX_BYTES + 1);
if (strlen($rawBody) > QONTO_FEED_WEBHOOK_MAX_BYTES) {
    http_response_code(413);
    exit;
}
if (!$pdo instanceof PDO) {
    error_log('feeds qonto webhook: no database connection');
    http_response_code(500);
    exit;
}

$event = json_decode($rawBody, true);
$subscriptionId = is_array($event) && is_string($event['subscription_id'] ?? null) ? $event['subscription_id'] : '';
$row = $subscriptionId !== '' ? feeds_row_by_qonto_subscription($pdo, $subscriptionId) : null;

// A subscription this site no longer holds a secret for belongs to a connection that has already ended, so its deliveries are acknowledged and dropped.
if ($row !== null && $row['webhook_secret_enc'] !== null) {
    $header = (string) ($_SERVER['HTTP_X_QONTO_SIGNATURE'] ?? '');
    if (!feeds_qonto_signature_valid($header, $rawBody, portal_decrypt($row['webhook_secret_enc']))) {
        http_response_code(401);
        exit;
    }

    $clientId = $event['data']['client_id'] ?? null;
    $ours = !is_string($clientId) || $clientId === feeds_config('qonto')['client_id'];
    if (($event['type'] ?? '') === FEEDS_QONTO_WEBHOOK_TYPE && $ours) {
        try {
            feeds_end($pdo, (int) $row['id'], 'revoked');
        } catch (Throwable $e) {
            error_log('feeds qonto webhook: ending connection ' . $row['id'] . ' failed: ' . $e->getMessage());
            http_response_code(500);
            exit;
        }
    }
}

http_response_code(200);
header('Content-Type: application/json');
echo json_encode(['received' => true]);
