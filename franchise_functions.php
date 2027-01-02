<?php
// The franchise pack's side of the site: template and report files sent through the accountant transfer, and head office's emails to its locations, all switched on by FRANCHISE_ENABLED in .env.

require_once __DIR__ . '/env_helper.php';
require_once __DIR__ . '/email_sender.php';

const FRANCHISE_KINDS = ['template', 'report'];

// Every franchise file starts with these eight bytes and then one byte for its kind, as the app writes them.
const FRANCHISE_FILE_MAGIC = 'ARGOFRN1';
const FRANCHISE_FILE_KIND_BYTES = ['template' => 1, 'report' => 2];

// A template or a month's report is a few kilobytes, so anything near this size is not one.
const FRANCHISE_TRANSFER_MAX_BYTES = 5 * 1024 * 1024;

/** Whether the franchise pack is switched on for this site, from FRANCHISE_ENABLED in .env. */
function franchise_enabled(): bool
{
    return filter_var(env('FRANCHISE_ENABLED', 'false'), FILTER_VALIDATE_BOOLEAN);
}

/** Whether a transfer kind belongs to the franchise pack. */
function franchise_kind(string $kind): bool
{
    return in_array($kind, FRANCHISE_KINDS, true);
}

/** Whether the file starts the way the app writes a franchise file of this kind. */
function franchise_file_looks_right(string $path, string $kind): bool
{
    if (!isset(FRANCHISE_FILE_KIND_BYTES[$kind])) {
        return false;
    }
    $handle = @fopen($path, 'rb');
    if ($handle === false) {
        return false;
    }
    $start = fread($handle, strlen(FRANCHISE_FILE_MAGIC) + 1);
    fclose($handle);
    return $start === FRANCHISE_FILE_MAGIC . chr(FRANCHISE_FILE_KIND_BYTES[$kind]);
}

/** Whether this subscription handed out a template for the company through Argo, which makes it that company's head office here. */
function franchise_head_office_owns(string $hash, string $subscriptionId): bool
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT 1 FROM accountant_transfers WHERE kind = 'template' AND company_hash = ? AND client_subscription_id = ?
        AND completed_at IS NOT NULL AND environment = ? LIMIT 1");
    $stmt->execute([$hash, $subscriptionId, current_environment()]);
    return (bool) $stmt->fetchColumn();
}

/** The location addresses this subscription handed a template to through Argo, the only ones Argo emails for it. */
function franchise_location_emails(string $subscriptionId): array
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT DISTINCT client_email FROM accountant_transfers WHERE kind = 'template' AND client_subscription_id = ?
        AND completed_at IS NOT NULL AND client_email IS NOT NULL AND environment = ?");
    $stmt->execute([$subscriptionId, current_environment()]);
    return array_map('strtolower', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

/** Whether head office named this reports address in a template for the company that it handed out through Argo. */
function franchise_reports_address_known(string $hash, string $email): bool
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT 1 FROM accountant_transfers WHERE kind = 'template' AND company_hash = ? AND accountant_email = ?
        AND completed_at IS NOT NULL AND environment = ? LIMIT 1");
    $stmt->execute([$hash, $email, current_environment()]);
    return (bool) $stmt->fetchColumn();
}

function franchise_h(?string $text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

/** An email address, or null when it isn't one. */
function franchise_email(?string $email): ?string
{
    $email = strtolower(trim((string) $email));
    return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
}

/** The download link for a template head office handed out, sent to the location. */
function send_franchise_template_email(array $transfer): bool
{
    $system = franchise_h($transfer['company_name'] ?: 'your franchise system');
    $from = franchise_h($transfer['owner_name'] ?: 'Head office');
    $url = franchise_h(site_url('/api/accountant/transfer/download.php?token=' . $transfer['download_token']));
    $until = franchise_h(date('j M Y', strtotime((string) $transfer['expires_at'])));
    $body = <<<HTML
        <h1>{$from} sent you the {$system} company template</h1>
        <p>Hello,</p>
        <div class="button-container"><a href="{$url}" class="button">Download the template</a></div>
        <p>The link works until {$until}. Open the file in Argo Books: choose "Start from a franchise template" on the welcome screen for a new company, or Settings, Features, "Apply a template file" for the company you already run.</p>
        <p>The file holds your location's key, so only {$from} can open the monthly reports you send.</p>
        <p>The Argo Books team</p>
HTML;
    return send_styled_email((string) $transfer['client_email'], ($transfer['owner_name'] ?: 'Head office') . ' sent you your company template', $body, 'purple',
        null, null, franchise_email($transfer['accountant_email']));
}

/** The notice to head office's reports address that a location's monthly report has arrived. */
function send_franchise_report_email(array $transfer): bool
{
    $from = franchise_h($transfer['owner_name'] ?: 'A location');
    $month = $transfer['dividing_date'] ? date('F Y', strtotime((string) $transfer['dividing_date'])) : 'the month';
    $monthHtml = franchise_h($month);
    $number = explode('-', (string) $transfer['copy_id'])[0];
    $location = franchise_h($number);
    $body = <<<HTML
        <h1>Location {$location}'s {$monthHtml} report has arrived</h1>
        <p>Hello,</p>
        <p>{$from} sent the monthly report through Argo. Open the Royalty roll-up in Argo Books and it is picked up, checked against the location's agreement and invoiced.</p>
        <p>The report is locked with the location's key, so only your Argo Books can open it.</p>
        <p>The Argo Books team</p>
HTML;
    $reply = franchise_email($transfer['client_email']);
    return send_styled_email((string) $transfer['accountant_email'], "Location {$number} sent its {$month} report", $body, 'purple', null, null, $reply);
}

/** A reminder to a location that its month's report has not reached head office. */
function send_franchise_reminder_email(string $to, string $system, string $location, string $month, string $due, ?string $replyTo): bool
{
    $monthText = date('F Y', strtotime($month . '-01'));
    $dueText = date('l, F j', strtotime($due));
    $systemHtml = franchise_h($system);
    $body = '<h1>' . franchise_h($monthText) . ' report for ' . franchise_h($location) . '</h1>'
        . '<p>Hello,</p>'
        . '<p>' . $systemHtml . ' head office hasn\'t received your ' . franchise_h($monthText) . ' report yet. It was due ' . franchise_h($dueText) . '.</p>'
        . '<p>In Argo Books, open Royalties, check the month\'s statement and choose Send to head office.</p>'
        . '<p>The Argo Books team, for ' . $systemHtml . '</p>';
    return send_styled_email($to, $system . ': your ' . $monthText . ' report', $body, 'purple', null, null, $replyTo);
}

/** The brand fund's year to one location: what the fund paid for, and what the location paid in. */
function send_franchise_brand_fund_email(string $to, string $system, int $year, string $location, array $figures, array $spending, ?string $replyTo): bool
{
    $money = fn($amount) => '$' . number_format((float) $amount, 2);
    $rows = '';
    foreach ($spending as $line) {
        $rows .= '<tr><td style="padding:4px 12px 4px 0;">' . franchise_h($line['purpose']) . '</td><td style="padding:4px 0;text-align:right;">' . franchise_h($money($line['amount'])) . '</td></tr>';
    }
    $systemHtml = franchise_h($system);
    $body = '<h1>' . $systemHtml . ' brand fund, ' . $year . '</h1>'
        . '<p>Hello,</p>'
        . '<p>Here is what the brand fund paid for in ' . $year . '. ' . franchise_h($location) . ' paid in ' . franchise_h($money($figures['contributed'])) . '.</p>'
        . '<table style="border-collapse:collapse;margin:12px 0;">'
        . '<tr><td style="padding:4px 12px 4px 0;">Balance at the start of the year</td><td style="text-align:right;">' . franchise_h($money($figures['opening'])) . '</td></tr>'
        . '<tr><td style="padding:4px 12px 4px 0;">Paid in by every location</td><td style="text-align:right;">' . franchise_h($money($figures['collected'])) . '</td></tr>'
        . $rows
        . '<tr><td style="padding:4px 12px 4px 0;"><strong>Balance at the end of the year</strong></td><td style="text-align:right;"><strong>' . franchise_h($money($figures['closing'])) . '</strong></td></tr>'
        . '</table>'
        . '<p>The Argo Books team, for ' . $systemHtml . '</p>';
    return send_styled_email($to, $system . ' brand fund report for ' . $year, $body, 'purple', null, null, $replyTo);
}
