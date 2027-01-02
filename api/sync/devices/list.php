<?php
// POST /api/sync/devices/list (desktop owner): { company_uid } answers { success, devices: [{ id, device_label, last_seen_at, last_seen_at_utc }] }; last_seen_at keeps the database's own format for desktop 2.0.27.
require_once __DIR__ . '/../_bootstrap.php';

$data = sync_read_json_body();
$companyUid = sync_field($data, 'company_uid');
$owner = sync_require_owner($companyUid);

if ($companyUid === '') {
    sync_fail(400, 'INVALID_COMPANY', 'company_uid is required.');
}

global $pdo;
$stmt = $pdo->prepare(
    'SELECT id, device_label, last_seen_at, UNIX_TIMESTAMP(last_seen_at) AS last_seen_unix FROM mobile_sync_devices
     WHERE environment = ? AND company_uid = ? AND owner_identity_hash = ? ORDER BY created_at ASC'
);
$stmt->execute([sync_env(), $companyUid, $owner]);

$devices = [];
foreach ($stmt->fetchAll() as $row) {
    $devices[] = [
        'id' => (int) $row['id'],
        'device_label' => $row['device_label'],
        'last_seen_at' => $row['last_seen_at'],
        'last_seen_at_utc' => sync_utc($row['last_seen_unix'] === null ? null : (int) $row['last_seen_unix']),
    ];
}

sync_respond(200, ['success' => true, 'devices' => $devices]);
