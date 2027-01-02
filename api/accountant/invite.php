<?php
// A client invites their accountant: emails a free join link carrying an invite code, or links them at once when they are already in Argo accountants.

require_once __DIR__ . '/_accountant_api.php';
require_once __DIR__ . '/../../accountant_emails.php';

accountant_api_require_post();
$body = accountant_api_body();

$hash = strtolower(accountant_api_string($body, 'company_hash', 64));
$email = strtolower(accountant_api_string($body, 'accountant_email', 255));
$companyName = accountant_api_string($body, 'company_name', 200);
if (!accountant_company_hash_valid($hash) || $companyName === '') {
    accountant_api_fail(400, 'INVALID', 'The company is missing.');
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    accountant_api_fail(400, 'INVALID', 'Enter your accountant\'s email address.');
}

accountant_api_limit('accountant_invite_ip', get_client_ip());
accountant_api_limit('accountant_invite_email', $email . '|' . $hash);

// The client's own key, when they send it, says who to tell once the accountant is ready and whether they already pay.
$clientEmail = null;
$clientSubscription = null;
$clientKey = accountant_api_string($body, 'client_license_key', 50);
if ($clientKey !== '') {
    $stmt = $pdo->prepare('SELECT k.subscription_id, COALESCE(s.email, k.customer_email, k.email) AS email FROM premium_subscription_keys k
        LEFT JOIN premium_subscriptions s ON s.subscription_id = k.subscription_id AND s.environment = ?
        WHERE k.subscription_key = ? AND k.redeemed_at IS NOT NULL AND k.disabled_at IS NULL');
    $stmt->execute([current_environment(), $clientKey]);
    if ($row = $stmt->fetch()) {
        $clientSubscription = $row['subscription_id'];
        $clientEmail = filter_var((string) $row['email'], FILTER_VALIDATE_EMAIL) ? $row['email'] : null;
    }
}

$invite = [
    'invite_code' => strtoupper(bin2hex(random_bytes(8))),
    'company_hash' => $hash,
    'company_name' => $companyName,
    'owner_name' => accountant_api_string($body, 'owner_name', 150) ?: null,
    'accountant_name' => accountant_api_string($body, 'accountant_name', 150) ?: null,
    'accountant_email' => $email,
    'note' => mb_substr(trim((string) ($body['note'] ?? '')), 0, 1000) ?: null,
    'client_email' => $clientEmail,
    'client_subscription_id' => $clientSubscription,
];
$pdo->prepare('INSERT INTO accountant_invites (invite_code, company_hash, company_name, owner_name, accountant_name, accountant_email, note, client_email, client_subscription_id, environment)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
    ->execute([$invite['invite_code'], $hash, $companyName, $invite['owner_name'], $invite['accountant_name'], $email, $invite['note'], $clientEmail, $clientSubscription, current_environment()]);

$existing = accountant_by_email($email);
if ($existing !== null && accountant_state_for($existing)['state'] !== 'ended') {
    accountant_accept_invite($existing, $invite['invite_code']);
} else {
    $existing = null;
}
send_accountant_invite_email($invite, $existing);

accountant_api_ok([
    'invite_code' => $invite['invite_code'],
    'linked' => $existing !== null,
    'message' => $existing !== null ? 'Your accountant is already in Argo accountants, so they can receive your books now.' : 'We emailed your accountant a link to join free.',
]);
