<?php
// Sends a locked accountant's copy (from a Premium client), changes file (from an accountant) or franchise template or report through Argo, in chunks of up to 8 MB: start, chunk, finish.

require_once __DIR__ . '/../_accountant_api.php';
require_once __DIR__ . '/../../../accountant_transfers.php';
require_once __DIR__ . '/../../../accountant_emails.php';
require_once __DIR__ . '/../../../franchise_functions.php';

accountant_api_require_post();

if (($_GET['action'] ?? '') === 'chunk') {
    accountant_api_limit('accountant_transfer_ip', get_client_ip());
    $transfer = accountant_transfer_for_upload((string) ($_GET['transfer_id'] ?? ''), (string) ($_SERVER['HTTP_X_UPLOAD_TOKEN'] ?? ($_GET['upload_token'] ?? '')));
    if ($transfer === null) {
        accountant_api_fail(404, 'NOT_FOUND', 'This upload is not open. Start it again.');
    }
    $input = fopen('php://input', 'rb');
    $result = accountant_transfer_append($transfer, (int) ($_GET['offset'] ?? -1), $input);
    fclose($input);
    if (isset($result['error'])) {
        accountant_api_fail(409, 'BAD_CHUNK', $result['error'], ['received_bytes' => $result['received_bytes'] ?? (int) $transfer['received_bytes']]);
    }
    accountant_api_ok(['received_bytes' => $result['received_bytes'], 'size_bytes' => (int) $transfer['size_bytes']]);
}

$body = accountant_api_body();
$action = $body['action'] ?? 'start';

if ($action === 'finish' || $action === 'cancel') {
    $transfer = accountant_transfer_for_upload(accountant_api_string($body, 'transfer_id', 32), accountant_api_string($body, 'upload_token', 48));
    if ($transfer === null) {
        accountant_api_fail(404, 'NOT_FOUND', 'This upload is not open. Start it again.');
    }
    if ($action === 'cancel') {
        accountant_transfer_delete($transfer);
        accountant_api_ok(['state' => 'deleted']);
    }
    $finished = accountant_transfer_finish($transfer);
    if (isset($finished['error'])) {
        accountant_api_fail(409, 'INCOMPLETE', $finished['error'], ['received_bytes' => (int) $transfer['received_bytes']]);
    }
    $ready = $finished['transfer'];
    if (franchise_kind((string) $ready['kind'])) {
        $emailed = $ready['kind'] === 'template' ? send_franchise_template_email($ready) : send_franchise_report_email($ready);
        accountant_api_ok(['transfer' => accountant_transfer_public($ready), 'emailed' => $emailed]);
    }
    $sender = $ready['kind'] === 'copy' ? ($ready['owner_name'] ?: $ready['company_name'] ?: 'Your client') : null;
    if ($ready['kind'] === 'copy' && $ready['accountant_email']) {
        send_accountant_transfer_email($ready, (string) $ready['accountant_email'], (string) $sender);
    } elseif ($ready['kind'] === 'changes' && $ready['client_email']) {
        $accountant = $ready['affiliate_id'] ? get_affiliate_by_id((int) $ready['affiliate_id'], current_environment()) : null;
        send_accountant_transfer_email($ready, (string) $ready['client_email'], (string) ($accountant['full_name'] ?? 'Your accountant'));
    }
    accountant_api_ok(['transfer' => accountant_transfer_public($ready), 'emailed' => (bool) ($ready['kind'] === 'copy' ? $ready['accountant_email'] : $ready['client_email'])]);
}

if ($action !== 'start') {
    accountant_api_fail(400, 'INVALID', 'The action must be start, chunk, finish or cancel.');
}

[$key, $device] = accountant_api_credentials($body);
$licence = accountant_api_licence($key, $device);
if ($licence === null) {
    accountant_api_fail(401, 'UNAUTHORIZED', 'Sending books through Argo needs Premium on this computer.');
}
$kind = $body['kind'] ?? '';
$franchise = franchise_enabled() && franchise_kind((string) $kind);
// Head office hands a template to every location at once, so franchise files have their own, larger daily allowance.
accountant_api_limit($franchise ? 'franchise_transfer_start' : 'accountant_transfer_start', $key);
$companyId = accountant_api_string($body, 'company_id', 100);
$hash = $companyId !== '' ? accountant_company_hash($companyId) : strtolower(accountant_api_string($body, 'company_hash', 64));
$meta = [
    'kind' => $kind,
    'company_hash' => $hash,
    'company_name' => accountant_api_string($body, 'company_name', 200),
    'owner_name' => accountant_api_string($body, 'owner_name', 150),
    'copy_id' => accountant_api_string($body, 'copy_id', 64),
    'dividing_date' => accountant_api_string($body, 'dividing_date', 10),
    'size_bytes' => (int) ($body['size_bytes'] ?? 0),
    'sha256' => accountant_api_string($body, 'sha256', 64),
    'note' => accountant_api_string($body, 'note', 1000),
];

if ($kind === 'copy') {
    if ($licence['is_accountant']) {
        accountant_api_fail(403, 'NOT_A_CLIENT', 'Accountant\'s copies are sent from the client\'s own Premium.');
    }
    $accountantEmail = strtolower(accountant_api_string($body, 'accountant_email', 255));
    if (!filter_var($accountantEmail, FILTER_VALIDATE_EMAIL)) {
        accountant_api_fail(400, 'INVALID', 'Enter your accountant\'s email address.');
    }
    $subscription = $licence['subscription'];
    $accountant = accountant_by_email($accountantEmail);
    $clientEmail = accountant_api_string($body, 'client_email', 255);
    $meta += [
        'affiliate_id' => $accountant['id'] ?? null,
        'accountant_email' => $accountantEmail,
        'client_email' => filter_var($clientEmail, FILTER_VALIDATE_EMAIL) ? $clientEmail : ($subscription['email'] ?? null),
        'client_subscription_id' => $subscription['subscription_id'],
    ];
    if ($accountant !== null && accountant_company_hash_valid($hash)) {
        accountant_link_client((int) $accountant['id'], $hash, $meta['company_name'] ?: null, $meta['owner_name'] ?: null, 'copy', (string) $subscription['subscription_id']);
    }
} elseif ($kind === 'changes') {
    if (!$licence['is_accountant'] || $licence['affiliate'] === null) {
        accountant_api_fail(403, 'NOT_AN_ACCOUNTANT', 'Changes files are sent from an accountant licence.');
    }
    $affiliate = $licence['affiliate'];
    $copy = null;
    if ($meta['copy_id'] !== '') {
        $stmt = $pdo->prepare("SELECT client_email, client_subscription_id FROM accountant_transfers WHERE kind = 'copy' AND copy_id = ? AND company_hash = ? AND environment = ? ORDER BY id DESC LIMIT 1");
        $stmt->execute([$meta['copy_id'], $hash, current_environment()]);
        $copy = $stmt->fetch() ?: null;
    }
    $clientEmail = accountant_api_string($body, 'client_email', 255);
    $meta += [
        'affiliate_id' => $affiliate['id'],
        'accountant_email' => accountant_account_email($affiliate),
        'client_email' => filter_var($clientEmail, FILTER_VALIDATE_EMAIL) ? $clientEmail : ($copy['client_email'] ?? null),
        'client_subscription_id' => $copy['client_subscription_id'] ?? null,
    ];
} elseif ($franchise) {
    // Head office sends a template to a location's email and a location sends its report to head office's reports address; both go out under the sender's own Premium.
    if ($licence['is_accountant']) {
        accountant_api_fail(403, 'NOT_A_CLIENT', 'Franchise files are sent from the business\'s own Premium.');
    }
    $to = franchise_email(accountant_api_string($body, $kind === 'template' ? 'client_email' : 'accountant_email', 255));
    if ($to === null) {
        accountant_api_fail(400, 'INVALID', $kind === 'template' ? 'Enter the location\'s email address.' : 'Head office\'s reports address is missing from the template.');
    }
    if ($kind === 'report' && !franchise_reports_address_known($hash, $to)) {
        accountant_api_fail(403, 'NOT_A_LOCATION', 'Head office hasn\'t handed out its template through Argo, so reports can\'t reach it that way yet.');
    }
    if ($kind === 'template' && rate_limit_hit('franchise_email_to', $to)) {
        accountant_api_fail(429, 'RATE_LIMITED', 'This location has had several emails from Argo today.');
    }
    $other = franchise_email(accountant_api_string($body, $kind === 'template' ? 'accountant_email' : 'client_email', 255));
    $meta['note'] = '';
    $meta += [
        'accountant_email' => $kind === 'template' ? $other : $to,
        'client_email' => $kind === 'template' ? $to : $other,
        'client_subscription_id' => $licence['subscription']['subscription_id'],
    ];
}

$started = accountant_transfer_start($meta);
if (isset($started['error'])) {
    accountant_api_fail(400, 'INVALID', $started['error']);
}

accountant_api_ok([
    'transfer_id' => $started['transfer']['public_id'],
    'upload_token' => $started['upload_token'],
    'chunk_bytes' => ACCOUNTANT_TRANSFER_CHUNK_BYTES,
    'chunk_url' => site_url('/api/accountant/transfer/upload.php?action=chunk&transfer_id=' . $started['transfer']['public_id'] . '&offset='),
    'expires_at' => accountant_iso($started['transfer']['expires_at']),
]);
