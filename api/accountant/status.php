<?php
// The licence screen's figures: standing, level, counts, money, computers and listing, field names as the app's AccountantServerClient reads them.

require_once __DIR__ . '/_accountant_api.php';

accountant_api_require_post();
$auth = accountant_api_accountant(accountant_api_body(), true);
$affiliate = $auth['affiliate'];

accountant_api_ok(accountant_status_payload($affiliate, $auth['key']));
