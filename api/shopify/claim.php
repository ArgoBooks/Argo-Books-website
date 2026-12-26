<?php
// Marks what the desktop brought into its books as imported, as one batch it can release when the merchant undoes the import.

require_once __DIR__ . '/../portal/portal-helper.php';
require_once __DIR__ . '/../../shopify/lib/desktop_api.php';

set_portal_headers();
require_method(['POST']);
header('Cache-Control: no-store');

$pdo = shopify_desktop_pdo();
['connection' => $connection, 'shop' => $shop] = shopify_desktop_auth($pdo);
$body = shopify_desktop_body(SHOPIFY_CLAIM_MAX_BYTES);

try {
    $batchId = shopify_claim(
        $pdo,
        $shop,
        $connection,
        [
            'order_ids' => $body['order_ids'] ?? [],
            'refund_ids' => $body['refund_ids'] ?? [],
            'payout_ids' => $body['payout_ids'] ?? [],
        ],
        is_string($body['idempotency_key'] ?? null) ? $body['idempotency_key'] : ''
    );
} catch (ShopifyBatchReleased $e) {
    send_error_response(409, 'That import was undone. Sync again to bring it back in.', 'BATCH_RELEASED');
} catch (ShopifyAlreadyClaimed $e) {
    send_error_response(409, 'Some of these are already in your books. Sync again to see what is left.', 'ALREADY_CLAIMED');
} catch (InvalidArgumentException $e) {
    send_error_response(400, $e->getMessage(), 'INVALID_REQUEST');
}

send_json_response(200, ['success' => true, 'batch_id' => $batchId]);
