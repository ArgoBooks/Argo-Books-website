<?php
// Passes one of the desktop's reads through to Square or Qonto with the business's token, and returns the provider's answer unchanged.

require_once __DIR__ . '/../portal/portal-helper.php';
require_once __DIR__ . '/lib/endpoint.php';

$pdo = feeds_endpoint(['POST']);
$row = feeds_connection_request($pdo);
if ($row['status'] !== 'connected') {
    feeds_send_ended($row['provider'], feeds_ended_reason($row));
}

$body = feeds_body();
$op = is_string($body['op'] ?? null) ? $body['op'] : '';
$params = $body['params'] ?? [];
if (!is_array($params)) {
    send_error_response(400, 'params must be a JSON object.', 'INVALID_REQUEST');
}

try {
    $raw = feeds_read($pdo, $row, $op, $params);
} catch (FeedsBadRequest $e) {
    send_error_response(400, $e->getMessage(), 'INVALID_REQUEST');
} catch (FeedsConnectionEnded $e) {
    feeds_send_ended($row['provider'], $e->reason);
} catch (FeedsProviderError $e) {
    feeds_send_provider_error($row['provider'], $e);
}

feeds_send_data($raw);
