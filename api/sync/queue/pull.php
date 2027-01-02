<?php
// POST /api/sync/queue/pull (desktop owner): { company_uid, after_id?, receiver_key, receiver_label } answers { success, items: [{ id, ciphertext }], remaining }, oldest first after after_id; remaining counts the items after this batch. Any file but the company's receiver gets 409 NOT_RECEIVER.
require_once __DIR__ . '/../_bootstrap.php';

$data = sync_read_json_body();
$companyUid = sync_field($data, 'company_uid');
$owner = sync_require_owner($companyUid);

if ($companyUid === '' || strlen($companyUid) > 64) {
    sync_fail(400, 'INVALID_COMPANY', 'company_uid (max 64 chars) is required.');
}

$afterId = $data['after_id'] ?? 0;
if (!is_int($afterId) && !(is_string($afterId) && ctype_digit($afterId))) {
    sync_fail(400, 'INVALID_INPUT', 'after_id must be a whole number of 0 or more.');
}
$afterId = max(0, (int) $afterId);
$receiver = sync_receiver_from_request($data);

$answer = sync_as_receiver($companyUid, $owner, $receiver, static function () use ($companyUid, $owner, $afterId, $receiver): array {
    $items = sync_pull_queue($companyUid, $owner, SYNC_PULL_BYTE_BUDGET, $afterId, $receiver['key'] ?? null);
    $lastId = $items === [] ? $afterId : (int) $items[count($items) - 1]['id'];
    return ['items' => $items, 'remaining' => sync_queue_count($companyUid, $owner, $lastId)];
}, pulling: true);

sync_respond(200, ['success' => true] + $answer);
