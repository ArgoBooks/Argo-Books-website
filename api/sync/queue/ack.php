<?php
// POST /api/sync/queue/ack (desktop owner): { company_uid, ids: [1, 2, 3], receiver_key, receiver_label } deletes those items once they are safely in the company file, answering { success, deleted }. Any file but the company's receiver gets 409 NOT_RECEIVER.
require_once __DIR__ . '/../_bootstrap.php';

$data = sync_read_json_body();
$companyUid = sync_field($data, 'company_uid');
$owner = sync_require_owner($companyUid);

$ids = $data['ids'] ?? [];
if ($companyUid === '' || strlen($companyUid) > 64 || !is_array($ids) || $ids === []) {
    sync_fail(400, 'INVALID_INPUT', 'company_uid (max 64 chars) and non-empty ids are required.');
}
$ids = array_values(array_filter(array_map('intval', array_filter($ids, 'is_scalar')), fn ($n) => $n > 0));
$ids = array_slice($ids, 0, 500);
$receiver = sync_receiver_from_request($data);
if ($ids === []) {
    sync_respond(200, ['success' => true, 'deleted' => 0]);
}

$deleted = sync_as_receiver($companyUid, $owner, $receiver, static function () use ($companyUid, $owner, $ids): int {
    global $pdo;
    $in = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare(
        "DELETE FROM mobile_sync_queue WHERE environment = ? AND company_uid = ? AND owner_identity_hash = ? AND id IN ($in)"
    );
    $stmt->execute(array_merge([sync_env(), $companyUid, $owner], $ids));
    return $stmt->rowCount();
});
sync_respond(200, ['success' => true, 'deleted' => $deleted]);
