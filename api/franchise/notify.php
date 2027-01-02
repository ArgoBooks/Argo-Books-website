<?php
// Head office's emails to its locations, sent from Argo's address with head office's reports address to reply to: a reminder that a month's report hasn't arrived, and the brand fund's yearly report.

require_once __DIR__ . '/../accountant/_accountant_api.php';
require_once __DIR__ . '/../../franchise_functions.php';

accountant_api_require_post();
if (!franchise_enabled()) {
    accountant_api_fail(404, 'NOT_FOUND', 'This is not available yet.');
}
$body = accountant_api_body();
[$key, $device] = accountant_api_credentials($body);
if (rate_limit_exceeded('accountant_api_auth', get_client_ip())) {
    accountant_api_fail(429, 'RATE_LIMITED', 'Too many requests. Please try again in ' . rate_limit_wait_phrase('accountant_api_auth') . '.');
}
$licence = accountant_api_licence($key, $device);
if ($licence === null || $licence['is_accountant']) {
    rate_limit_record('accountant_api_auth', get_client_ip());
    accountant_api_fail(401, 'UNAUTHORIZED', 'Emailing your locations through Argo needs Premium on this computer.');
}

$system = accountant_api_string($body, 'system_name', 200) ?: 'Your franchise system';
$replyTo = franchise_email(accountant_api_string($body, 'reply_to', 255));
$action = $body['action'] ?? '';

if ($action === 'reminder') {
    accountant_api_limit('franchise_reminder', $key);
    $to = franchise_email(accountant_api_string($body, 'to_email', 255));
    $month = accountant_api_string($body, 'month', 7);
    $due = accountant_api_string($body, 'due', 10);
    if ($to === null || !preg_match('/^\d{4}-\d{2}$/', $month) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $due)) {
        accountant_api_fail(400, 'INVALID', 'The location\'s email address or the month is missing.');
    }
    if (!send_franchise_reminder_email($to, $system, accountant_api_string($body, 'location', 200), $month, $due, $replyTo)) {
        accountant_api_fail(502, 'NOT_SENT', 'The email could not be sent. Please try again later.');
    }
    accountant_api_ok(['sent' => 1]);
}

if ($action === 'brand_fund') {
    accountant_api_limit('franchise_brand_fund', $key);
    $year = (int) ($body['year'] ?? 0);
    $locations = is_array($body['locations'] ?? null) ? array_slice($body['locations'], 0, 250) : [];
    $spending = [];
    foreach (is_array($body['spending'] ?? null) ? array_slice($body['spending'], 0, 100) : [] as $line) {
        if (is_array($line) && trim((string) ($line['purpose'] ?? '')) !== '') {
            $spending[] = ['purpose' => mb_substr(trim((string) $line['purpose']), 0, 200), 'amount' => (float) ($line['amount'] ?? 0)];
        }
    }
    if ($year < 2000 || $year > 2100 || $locations === [] || $spending === []) {
        accountant_api_fail(400, 'INVALID', 'The year, the locations or what the fund paid for is missing.');
    }
    $figures = [
        'opening' => (float) ($body['opening'] ?? 0),
        'collected' => (float) ($body['collected'] ?? 0),
        'closing' => (float) ($body['closing'] ?? 0),
    ];
    $sent = 0;
    foreach ($locations as $location) {
        $to = is_array($location) ? franchise_email((string) ($location['email'] ?? '')) : null;
        if ($to === null) {
            continue;
        }
        $name = mb_substr((string) ($location['location'] ?? ''), 0, 200);
        if (send_franchise_brand_fund_email($to, $system, $year, $name, $figures + ['contributed' => (float) ($location['contributed'] ?? 0)], $spending, $replyTo)) {
            $sent++;
        }
    }
    if ($sent === 0) {
        accountant_api_fail(502, 'NOT_SENT', 'The emails could not be sent. Please try again later.');
    }
    accountant_api_ok(['sent' => $sent]);
}

accountant_api_fail(400, 'INVALID', 'The action must be reminder or brand_fund.');
