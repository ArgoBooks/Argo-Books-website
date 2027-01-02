<?php
// Returns an import batch's orders, refunds and payouts to pending, when the merchant undoes the import in Argo Books.

require_once __DIR__ . '/../portal/portal-helper.php';
require_once __DIR__ . '/../../shopify/lib/desktop_api.php';

set_portal_headers();
require_method(['POST']);
header('Cache-Control: no-store');

$pdo = shopify_desktop_pdo();
['shop' => $shop] = shopify_desktop_auth($pdo);
$body = shopify_desktop_body(SHOPIFY_DESKTOP_BODY_MAX_BYTES);

$batchId = is_string($body['batch_id'] ?? null) ? $body['batch_id'] : '';
if (!shopify_release($pdo, $shop, $batchId)) {
    send_error_response(404, "That import wasn't found.", 'NOT_FOUND');
}

send_json_response(200, ['success' => true]);
