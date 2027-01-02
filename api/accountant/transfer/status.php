<?php
// What has been sent through Argo. An accountant licence gets its client list's server side; a client's Premium gets the files for its company and can accept changes or take a copy back.

require_once __DIR__ . '/../_accountant_api.php';
require_once __DIR__ . '/../../../accountant_transfers.php';
require_once __DIR__ . '/../../../franchise_functions.php';

accountant_api_require_post();
$body = accountant_api_body();
[$key, $device] = accountant_api_credentials($body);
if (rate_limit_exceeded('accountant_api_auth', get_client_ip())) {
    accountant_api_fail(429, 'RATE_LIMITED', 'Too many requests. Please try again in ' . rate_limit_wait_phrase('accountant_api_auth') . '.');
}
$licence = accountant_api_licence($key, $device);
if ($licence === null) {
    rate_limit_record('accountant_api_auth', get_client_ip());
    accountant_api_fail(401, 'UNAUTHORIZED', 'This licence is not active on this computer.');
}

$action = $body['action'] ?? 'list';
$companyId = accountant_api_string($body, 'company_id', 100);
$hash = $companyId !== '' ? accountant_company_hash($companyId) : strtolower(accountant_api_string($body, 'company_hash', 64));
$env = current_environment();

if ($action === 'accept' || $action === 'withdraw') {
    $transfer = accountant_transfer_by_public_id(accountant_api_string($body, 'transfer_id', 32));
    $isSender = $transfer !== null && ($transfer['kind'] === 'copy'
        ? !$licence['is_accountant'] && $transfer['client_subscription_id'] === $licence['subscription']['subscription_id']
        : $licence['is_accountant'] && (int) $transfer['affiliate_id'] === (int) ($licence['affiliate']['id'] ?? 0));
    $isClient = $transfer !== null && !$licence['is_accountant'] && $transfer['company_hash'] === $hash
        && ($transfer['kind'] === 'changes'
            || $transfer['kind'] === 'report' && franchise_enabled() && franchise_head_office_owns($hash, (string) $licence['subscription']['subscription_id']));

    if ($action === 'accept' && $isClient) {
        $pdo->prepare('UPDATE accountant_transfers SET accepted_at = COALESCE(accepted_at, NOW()), accepted_by = COALESCE(accepted_by, ?) WHERE id = ?')
            ->execute([accountant_api_string($body, 'accepted_by', 150) ?: null, $transfer['id']]);
        accountant_api_ok(['transfer' => accountant_transfer_public(accountant_transfer_by_public_id($transfer['public_id']))]);
    }
    if ($action === 'withdraw' && $isSender) {
        accountant_transfer_delete($transfer);
        accountant_api_ok(['transfer' => accountant_transfer_public(accountant_transfer_by_public_id($transfer['public_id']))]);
    }
    accountant_api_fail(404, 'NOT_FOUND', 'We could not find that file.');
}

if ($licence['is_accountant']) {
    $affiliate = $licence['affiliate'];
    $stmt = $pdo->prepare("SELECT * FROM accountant_transfers WHERE environment = ? AND state <> 'uploading'
        AND (affiliate_id = ? OR (kind = 'copy' AND accountant_email = ?)) ORDER BY id DESC LIMIT 200");
    $stmt->execute([$env, $affiliate['id'], accountant_account_email($affiliate)]);
    accountant_api_ok([
        'clients' => accountant_client_statuses($affiliate),
        'transfers' => array_map('accountant_transfer_public', $stmt->fetchAll()),
    ]);
}

if (!accountant_company_hash_valid($hash)) {
    accountant_api_fail(400, 'INVALID', 'The company is missing.');
}
$subscriptionId = (string) $licence['subscription']['subscription_id'];
$copiesOnly = franchise_enabled() ? " AND kind IN ('copy', 'changes')" : '';
$stmt = $pdo->prepare("SELECT * FROM accountant_transfers WHERE environment = ? AND company_hash = ? AND state <> 'uploading'
    AND (kind = 'changes' OR client_subscription_id = ?){$copiesOnly} ORDER BY id DESC LIMIT 50");
$stmt->execute([$env, $hash, $subscriptionId]);
$transfers = $stmt->fetchAll();
// Only the head office that handed the company's template out lists its locations' reports; each is locked with that location's key, which only head office holds.
if (franchise_enabled() && franchise_head_office_owns($hash, $subscriptionId)) {
    $stmt = $pdo->prepare("SELECT * FROM accountant_transfers WHERE environment = ? AND company_hash = ? AND state <> 'uploading'
        AND kind = 'report' ORDER BY id DESC LIMIT 100");
    $stmt->execute([$env, $hash]);
    $transfers = array_merge($transfers, $stmt->fetchAll());
}
$names = [];
foreach ($transfers as $t) {
    if ($t['kind'] === 'changes' && $t['affiliate_id'] && !isset($names[$t['affiliate_id']])) {
        $names[$t['affiliate_id']] = get_affiliate_by_id((int) $t['affiliate_id'], $env)['full_name'] ?? null;
    }
}
accountant_api_ok(['transfers' => array_map(fn($t) => accountant_transfer_public($t) + [
    'from' => $t['kind'] === 'changes' ? ($names[$t['affiliate_id']] ?? null) : null,
    'note' => $t['kind'] === 'changes' ? $t['note'] : null,
], $transfers)]);
