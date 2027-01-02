<?php
// POST /api/sync/devices/unpair (phone device token): removes the calling phone from its company, as the desktop's revoke does, answering { success }; what it already sent stays queued.
require_once __DIR__ . '/../_bootstrap.php';

$device = sync_require_device();
sync_revoke_device($device['company_uid'], $device['owner_identity_hash'], $device['device_id']);
sync_respond(200, ['success' => true]);
