<?php
// Every api/sync endpoint starts here, so the JSON guard is in place before anything that could fail is loaded.
require_once __DIR__ . '/_guard.php';
sync_guard_install();

require_once __DIR__ . '/sync-helper.php';

set_portal_headers();
sync_require_post();
sync_require_database();
