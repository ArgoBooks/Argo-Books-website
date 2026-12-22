<?php
// AppSumo Licensing webhook: purchases, activations, upgrades, downgrades and refunds of Argo Books lifetime deals.

require_once __DIR__ . '/../appsumo/appsumo_functions.php';

header('Content-Type: application/json');

function appsumo_webhook_reply(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body);
    exit;
}

// AppSumo checks the URL is reachable with a plain GET before it sends any events.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    appsumo_webhook_reply(200, ['success' => true]);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    appsumo_webhook_reply(405, ['success' => false]);
}

$privateKey = appsumo_config('APPSUMO_PRIVATE_KEY');
if ($privateKey === '') {
    error_log('appsumo webhook: APPSUMO_PRIVATE_KEY is not set');
    appsumo_webhook_reply(500, ['success' => false]);
}

$rawBody = (string) file_get_contents('php://input');
$timestamp = trim((string) ($_SERVER['HTTP_X_APPSUMO_TIMESTAMP'] ?? ''));
$signature = (string) ($_SERVER['HTTP_X_APPSUMO_SIGNATURE'] ?? '');

if (!appsumo_timestamp_fresh($timestamp) || !appsumo_signature_matches($privateKey, $timestamp, $rawBody, $signature)) {
    error_log('appsumo webhook: rejected a request with a bad signature or timestamp');
    appsumo_webhook_reply(401, ['success' => false, 'error' => 'Invalid signature']);
}

$payload = json_decode($rawBody, true);
if (!is_array($payload)) {
    appsumo_webhook_reply(400, ['success' => false, 'error' => 'Invalid JSON']);
}
$event = is_string($payload['event'] ?? null) ? $payload['event'] : '';

if (!$pdo instanceof PDO) {
    error_log('appsumo webhook: no database connection');
    appsumo_webhook_reply(503, ['success' => false]);
}

try {
    appsumo_apply_event($pdo, $payload);
} catch (InvalidArgumentException $e) {
    appsumo_webhook_reply(400, ['success' => false, 'error' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('appsumo webhook: ' . $event . ' failed: ' . $e->getMessage());
    appsumo_webhook_reply(500, ['success' => false]);
}

appsumo_webhook_reply(200, ['success' => true, 'event' => $event]);
