<?php
// POST /api/sync/devices/revoke (desktop owner): { company_uid, device_id } unpairs the phone and answers { success, remaining_devices, queue_count }; what it already sent stays queued.
require_once __DIR__ . '/../_bootstrap.php';

$data = sync_read_json_body();
$companyUid = sync_field($data, 'company_uid');
$owner = sync_require_owner($companyUid);

$deviceId = (int) sync_field($data, 'device_id');
if ($companyUid === '' || $deviceId <= 0) {
    sync_fail(400, 'INVALID_INPUT', 'company_uid and device_id are required.');
}

sync_respond(200, ['success' => true] + sync_revoke_device($companyUid, $owner, $deviceId));
