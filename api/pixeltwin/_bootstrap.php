<?php
require_once __DIR__ . '/../portal/portal-helper.php';
require_once __DIR__ . '/../../db_connect.php';
require_once __DIR__ . '/../../pixeltwin/lib/config.php';
require_once __DIR__ . '/../../pixeltwin/lib/http.php';
require_once __DIR__ . '/../../pixeltwin/lib/session.php';

set_portal_headers();

function pixeltwin_body(): array
{
    $decoded = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($decoded)) {
        send_error_response(400, 'Request body must be JSON', 'BAD_JSON');
    }
    return $decoded;
}
