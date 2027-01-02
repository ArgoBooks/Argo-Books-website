<?php
// Emails for Argo accountants, all sent through send_styled_email() so they go out through Resend.

require_once __DIR__ . '/email_sender.php';
require_once __DIR__ . '/accountant_functions.php';

function accountant_email_h(?string $text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

function accountant_email_site(string $path): string
{
    return rtrim($_ENV['SITE_URL'] ?? 'https://argorobots.com', '/') . $path;
}

/** To the accountant after joining: the licence key, the set-password link for a new account, and what happens next. */
function send_accountant_welcome_email(array $affiliate, string $email, ?string $licenceKey, ?string $setPasswordUrl): bool
{
    $name = accountant_email_h($affiliate['full_name']);
    $keyHtml = $licenceKey === null ? '' : '<p>Your accountant licence key:</p><div class="license-key">' . accountant_email_h($licenceKey) . '</div>'
        . '<p>To use it, open Argo Books, click the blue upgrade button at the top right and enter the key. It works on up to three computers.</p>';
    $passwordHtml = $setPasswordUrl === null ? '' : '<p>We made a website account for you, where your accountant dashboard and your listing live. Set its password here (the link lasts 7 days):</p>'
        . '<div class="button-container"><a href="' . accountant_email_h($setPasswordUrl) . '" class="button">Set my password</a></div>';
    $dashboard = accountant_email_h(accountant_email_site('/community/affiliate/'));
    $body = <<<HTML
        <h1>Welcome to Argo accountants</h1>
        <p>Hi {$name},</p>
        <p>Accountant mode works straight away, so you can open your clients' copies today.</p>
        {$keyHtml}
        {$passwordHtml}
        <p>We check your membership by hand, usually within 2 working days. Once you are verified, your practice's own books get Premium, your referral link turns on, and you can appear in Find an Argo accountant.</p>
        <p>Your accountant dashboard: <a href="{$dashboard}">{$dashboard}</a></p>
        <p>The Argo Books team</p>
HTML;
    return send_styled_email($email, 'Welcome to Argo accountants', $body, 'purple');
}

/** To the owner, so the membership check happens: the body, the number and where to look it up. */
function send_accountant_admin_notification_email(array $affiliate, string $email): bool
{
    $body = accountant_body($affiliate['body_code']);
    $register = $body['register'] ?? null;
    $rows = [
        'Name' => $affiliate['full_name'],
        'Firm' => $affiliate['firm_name'],
        'Email' => $email,
        'Country' => $affiliate['country'] . ($affiliate['region'] ? ', ' . accountant_region_name((string) $affiliate['country'], (string) $affiliate['region']) : ''),
        'Body' => accountant_body_label($affiliate),
        'Number' => $affiliate['membership_number'],
        'Website' => $affiliate['website'] ?: '(none)',
    ];
    $list = '';
    foreach ($rows as $label => $value) {
        $list .= '<li><strong>' . $label . ':</strong> ' . accountant_email_h((string) $value) . '</li>';
    }
    $check = $register
        ? '<p>Look the number up on the register: <a href="' . accountant_email_h($register) . '">' . accountant_email_h($register) . '</a></p>'
        : '<p>This body has no public register, so ask for a copy of the membership certificate.</p>';
    $admin = accountant_email_h(accountant_email_site('/admin/affiliates/?tab=accountants'));
    $html = <<<HTML
        <p><strong>A new Argo accountants application is waiting for the membership check.</strong></p>
        <ul>{$list}</ul>
        {$check}
        <div class="button-container"><a href="{$admin}" class="button">Open the verification queue</a></div>
HTML;
    return send_styled_email('contact@argorobots.com', '[Argo Books] Accountant to verify: ' . $affiliate['full_name'], $html, 'purple', null, null, $email);
}

/** To the accountant once verified: the link, the code and the reward they chose. */
function send_accountant_verified_email(array $affiliate, string $email): bool
{
    $name = accountant_email_h($affiliate['full_name']);
    $code = (string) accountant_code_from_source($affiliate['source_code']);
    $link = accountant_email_h(accountant_referral_url($code));
    $reward = $affiliate['reward_mode'] === 'client_discount'
        ? 'Your clients who join through your link or code get Premium at half price for their first year.'
        : 'You earn 50% of each payment in a referred customer\'s first 12 months, paid by PayPal or Wise. Your clients get their first month free.';
    $dashboard = accountant_email_h(accountant_email_site('/community/affiliate/'));
    $codeHtml = accountant_email_h(strtoupper($code));
    $body = <<<HTML
        <h1>You are a verified Argo accountant</h1>
        <p>Hi {$name},</p>
        <p>We checked your membership. Your practice's own books now get Premium, and your referral link is on:</p>
        <p style="font-size:16px;"><strong><a href="{$link}">{$link}</a></strong></p>
        <p>Clients who are told rather than sent the link can type your code, <strong>{$codeHtml}</strong>, in the upgrade window.</p>
        <p>{$reward} You can change this on your accountant dashboard.</p>
        <div class="button-container"><a href="{$dashboard}" class="button">Open my accountant dashboard</a></div>
        <p>The Argo Books team</p>
HTML;
    return send_styled_email($email, 'You are a verified Argo accountant', $body, 'purple');
}

/** To the accountant when the membership could not be confirmed; accountant mode keeps working for 30 days. */
function send_accountant_declined_email(array $affiliate, string $email, string $reason = ''): bool
{
    $name = accountant_email_h($affiliate['full_name']);
    $until = accountant_email_h(date('j M Y', strtotime('+' . ACCOUNTANT_DECLINED_GRACE_DAYS . ' days')));
    $reasonHtml = trim($reason) !== '' ? '<p>' . accountant_email_h($reason) . '</p>' : '';
    $body = <<<HTML
        <h1>We could not confirm your membership</h1>
        <p>Hi {$name},</p>
        <p>We were not able to match your membership with your professional body's register, so your Argo accountants application is not verified.</p>
        {$reasonHtml}
        <p>Accountant mode keeps working until {$until}, so you can send back any work in progress. If your details have changed, reply to this email and we will look again.</p>
        <p>The Argo Books team</p>
HTML;
    return send_styled_email($email, 'Your Argo accountants application', $body, 'purple', null, null, 'contact@argorobots.com');
}

/** To an accountant a client invited: a free join link carrying the invite code. */
function send_accountant_invite_email(array $invite, ?array $existing): bool
{
    $owner = accountant_email_h($invite['owner_name'] ?: $invite['company_name']);
    $company = accountant_email_h($invite['company_name']);
    $greeting = $invite['accountant_name'] ? 'Hi ' . accountant_email_h($invite['accountant_name']) . ',' : 'Hello,';
    $note = trim((string) $invite['note']) !== '' ? '<p style="border-left:3px solid #ddd;padding-left:12px;">' . nl2br(accountant_email_h($invite['note'])) . '</p>' : '';
    if ($existing !== null) {
        $action = '<p>You are already in Argo accountants, so ' . $company . ' is on your client list. They can now send you their books to work on.</p>';
        $button = '<div class="button-container"><a href="' . accountant_email_h(accountant_email_site('/community/affiliate/')) . '" class="button">Open my accountant dashboard</a></div>';
    } else {
        $join = accountant_email_h(accountant_email_site('/accountants/join/?invite=' . rawurlencode($invite['invite_code'])));
        $action = '<p>Argo Books is free for accountants and bookkeepers. Join and ' . $company . ' appears on your client list, ready to send you a locked copy of their books to work on. You send your changes back and they accept them.</p>';
        $button = '<div class="button-container"><a href="' . $join . '" class="button">Join Argo accountants, free</a></div>';
    }
    $body = <<<HTML
        <h1>{$owner} would like you to keep their books in Argo Books</h1>
        <p>{$greeting}</p>
        <p>{$owner} at {$company} uses Argo Books and invited you as their accountant.</p>
        {$note}
        {$action}
        {$button}
        <p>The Argo Books team</p>
HTML;
    return send_styled_email($invite['accountant_email'], ($invite['owner_name'] ?: $invite['company_name']) . ' invited you to Argo Books', $body, 'purple');
}

/** To a client who invited their accountant: the accountant has joined and is ready for the books. */
function send_accountant_ready_email(array $affiliate, string $clientEmail, string $companyName): bool
{
    $accountant = accountant_email_h($affiliate['full_name']);
    $firm = $affiliate['firm_name'] ? ' at ' . accountant_email_h($affiliate['firm_name']) : '';
    $company = accountant_email_h($companyName);
    $body = <<<HTML
        <h1>{$accountant} is ready for your books</h1>
        <p>Hello,</p>
        <p>{$accountant}{$firm} has joined Argo accountants and is ready to work on the books for {$company}.</p>
        <p>To send them, open Argo Books, go to File, then Send to Accountant, and choose Books to work on.</p>
        <p>The Argo Books team</p>
HTML;
    return send_styled_email($clientEmail, $affiliate['full_name'] . ' is ready for your books', $body, 'purple');
}

/** The download link for a copy or a changes file sent through Argo; the password is never in it. */
function send_accountant_transfer_email(array $transfer, string $to, string $fromName): bool
{
    $from = accountant_email_h($fromName);
    $company = accountant_email_h($transfer['company_name'] ?: 'their company');
    $url = accountant_email_h(site_url('/api/accountant/transfer/download.php?token=' . $transfer['download_token']));
    $until = accountant_email_h(date('j M Y', strtotime((string) $transfer['expires_at'])));
    $size = accountant_email_h(number_format(max(1, (int) round($transfer['size_bytes'] / 1048576))) . ' MB');
    $note = trim((string) $transfer['note']) !== '' ? '<p style="border-left:3px solid #ddd;padding-left:12px;">' . nl2br(accountant_email_h($transfer['note'])) . '</p>' : '';
    if ($transfer['kind'] === 'copy') {
        $title = "{$from} sent you the books for {$company}";
        $subject = $fromName . ' sent you their books';
        $howTo = '<p>Open the file in Argo Books with accountant mode on. ' . $from . ' will tell you the copy\'s password separately, by phone or text.</p>';
        if (empty($transfer['affiliate_id'])) {
            $join = accountant_email_h(accountant_email_site('/accountants/join/'));
            $howTo .= '<p>Accountant\'s copies open in Argo Books for accountants, which is free. <a href="' . $join . '">Join Argo accountants</a> to open it.</p>';
        }
    } else {
        $title = "{$from} sent your books back";
        $subject = $fromName . ' sent your books back';
        $howTo = '<p>Open the file in Argo Books to review every change before you accept it. It uses the same password you chose for the copy.</p>';
    }
    $body = <<<HTML
        <h1>{$title}</h1>
        <p>Hello,</p>
        {$note}
        <div class="button-container"><a href="{$url}" class="button">Download the file ({$size})</a></div>
        <p>The link works until {$until}. The file is locked, and Argo cannot open it.</p>
        {$howTo}
        <p>The Argo Books team</p>
HTML;
    return send_styled_email($to, $subject, $body, 'purple');
}

/** A message from the directory's contact form; the accountant replies straight to the sender. */
function send_accountant_contact_email(array $affiliate, string $to, string $senderName, string $senderEmail, string $business, string $message): bool
{
    $accountant = accountant_email_h($affiliate['full_name']);
    $sender = accountant_email_h($senderName);
    $senderMail = accountant_email_h($senderEmail);
    $businessHtml = $business !== '' ? '<li><strong>Business:</strong> ' . accountant_email_h($business) . '</li>' : '';
    $text = nl2br(accountant_email_h($message));
    $body = <<<HTML
        <h1>A business found you in Find an Argo accountant</h1>
        <p>Hi {$accountant},</p>
        <ul>
            <li><strong>From:</strong> {$sender} ({$senderMail})</li>
            {$businessHtml}
        </ul>
        <p style="border-left:3px solid #ddd;padding-left:12px;">{$text}</p>
        <p>Reply to this email to answer them directly. We never show your email address on your listing.</p>
        <p>The Argo Books team</p>
HTML;
    return send_styled_email($to, 'New enquiry from ' . $senderName . ' through Argo Books', $body, 'purple', null, null, $senderEmail);
}
