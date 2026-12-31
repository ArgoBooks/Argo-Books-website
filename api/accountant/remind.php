<?php
// The accountant tells an invited client they are ready for the books, by email to the address on the client's Premium.

require_once __DIR__ . '/_accountant_api.php';
require_once __DIR__ . '/../../accountant_emails.php';

accountant_api_require_post();
$body = accountant_api_body();
$auth = accountant_api_accountant($body);
$affiliate = $auth['affiliate'];

$hash = strtolower(accountant_api_string($body, 'company_hash', 64));
if (!accountant_company_hash_valid($hash)) {
    accountant_api_fail(400, 'INVALID', 'The company is missing.');
}

$stmt = $pdo->prepare('SELECT * FROM accountant_invites WHERE affiliate_id = ? AND company_hash = ? AND environment = ? AND client_email IS NOT NULL ORDER BY sent_at DESC LIMIT 1');
$stmt->execute([$affiliate['id'], $hash, current_environment()]);
$invite = $stmt->fetch();
if (!$invite) {
    accountant_api_fail(404, 'NO_EMAIL', 'We do not have an email address for this client. Ask them to send you their books from File, then Send to Accountant.');
}

accountant_api_limit('accountant_remind', $affiliate['id'] . '|' . $hash);
send_accountant_ready_email($affiliate, (string) $invite['client_email'], (string) $invite['company_name']);
$pdo->prepare('UPDATE accountant_invites SET reminded_at = NOW() WHERE id = ?')->execute([$invite['id']]);
accountant_api_ok(['message' => 'We let your client know you are ready for their books.']);
