<?php
// The partner kit's emails: a member's key or free year, the reminder before a discounted first payment, and the layout the monthly report, bulk keys and signed agreement share.

require_once __DIR__ . '/../../env_helper.php';
require_once __DIR__ . '/../../smtp_mailer.php';
require_once __DIR__ . '/../../premium_stripe.php';
require_once __DIR__ . '/../../checkout_discounts.php';

/** The line at the foot of an email that names Argo Books and where it is. */
const PARTNER_MAIL_ADDRESS = 'Argo Books, Saskatoon, Saskatchewan, Canada';

/** A whole email in the site's email style, with an optional small-print footer under the content. */
function partner_email_layout(string $title, string $bodyHtml, string $footerHtml = '', string $preheader = ''): string
{
    $css = (string) @file_get_contents(__DIR__ . '/../../email.css');
    $siteUrl = site_url();
    $titleHtml = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    $preheaderHtml = $preheader === '' ? '' : '<div style="display:none;max-height:0;overflow:hidden;font-size:1px;line-height:1px;color:transparent;mso-hide:all;">' . htmlspecialchars($preheader, ENT_QUOTES, 'UTF-8') . '</div>';
    $footer = $footerHtml === '' ? '' : '<div class="footer"><p>' . $footerHtml . '</p></div>';
    return <<<HTML
        <!DOCTYPE html>
        <html>
        <head>
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
            <title>{$titleHtml}</title>
            <style>
                {$css}
            </style>
        </head>
        <body>
            {$preheaderHtml}
            <div class="container">
                <div class="header header-premium">
                    <img src="{$siteUrl}/resources/images/argo-logo/argo-logo-white.png" alt="Argo Logo" width="140">
                </div>
                <div class="content">
                    {$bodyHtml}
                </div>
                {$footer}
            </div>
        </body>
        </html>
        HTML;
}

/** Sends one partner kit email through Resend, with mail() as the fallback; $opts are argo_send_html_email()'s, such as attachments. */
function partner_send_email(string $to, string $subject, string $html, array $opts = []): bool
{
    return argo_send_html_email($to, $subject, $html, $opts)['success'];
}

/** Sends a partner kit email through premium_mail(), so tests catch it with premium_mail_fake(). */
function partner_mail(string $to, string $subject, string $html, array $opts = []): bool
{
    return premium_mail('partner_send_email', $to, $subject, $html, $opts);
}

function partner_e(?string $text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

/** The four clicks that enter a key in Argo Books, from the key guide. */
function partner_key_steps_html(): string
{
    return '<ol class="styled-list">'
        . '<li>Open Argo Books. <a href="' . partner_e(site_url('downloads/')) . '">Download it here</a> if you haven\'t yet.</li>'
        . '<li>Click the blue upgrade button in the top right of the window.</li>'
        . '<li>At the bottom of the plans window, click <strong>Enter a Key</strong>.</li>'
        . '<li>Paste your key into the <strong>License Key</strong> box and click <strong>Verify Key</strong>.</li>'
        . '</ol>';
}

/** The email that carries a member's key, as [subject, html]. */
function partner_claim_key_email(array $partner, string $key, int $months): array
{
    $name = partner_e($partner['name']);
    $period = $months === 12 ? '12 months' : $months . ' months';
    $body = '<h1>Your free year of Argo Books Premium</h1>'
        . "<p>Here is your Premium key from the {$name} member offer. It gives you {$period} of Premium for your own practice, starting the day you enter it.</p>"
        . '<div class="license-key">' . partner_e($key) . '</div>'
        . '<h2>Enter it in four clicks</h2>'
        . partner_key_steps_html()
        . "<p>When the {$period} end, Argo Books moves to the free plan unless you choose Premium. Nothing is charged, because we never asked for a card.</p>"
        . '<p class="text-muted">The key works for this email address. Keep this email somewhere safe in case you move to a new computer.</p>';
    return ["Your Argo Books Premium key from {$partner['name']}", partner_email_layout('Your Premium key', $body, partner_member_footer($partner), 'Your free year starts when you enter the key.')];
}

/** The email that tells a member who already pays that their next 12 months are free, as [subject, html]. */
function partner_credit_email(array $partner, string $endsOn): array
{
    $name = partner_e($partner['name']);
    $body = '<h1>Your next 12 months are free</h1>'
        . "<p>You already pay for Argo Books Premium, so the {$name} member offer takes the form of 12 free months on your subscription. Your renewals until " . partner_e($endsOn) . ' are free, and billing picks up again after that.</p>'
        . '<p>There is nothing to do in Argo Books. Your key and your company files stay as they are.</p>'
        . '<div class="button-container"><a class="button" href="' . partner_e(site_url('community/users/subscription.php')) . '">See your subscription</a></div>';
    return ["Your next 12 months of Argo Books are free", partner_email_layout('Your free year', $body, partner_member_footer($partner))];
}

/** The small print under a member's email: why it came and that nothing else will. */
function partner_member_footer(array $partner): string
{
    return 'You get this email because you claimed the ' . partner_e($partner['name']) . ' member offer for Argo Books. It is the only email the claim sends, and you are not added to any mailing list.<br>' . PARTNER_MAIL_ADDRESS;
}

/** The reminder a week before the first payment after a checkout code's free months, as [subject, html]. */
function checkout_discount_reminder_email(array $use): array
{
    $currency = (string) $use['first_payment_currency'];
    $amount = checkout_discount_money((float) $use['first_payment_amount'], $currency);
    $date = date('j F Y', strtotime($use['first_payment_at']));
    $per = ($use['billing_cycle'] ?? 'monthly') === 'yearly' ? 'for your first paid year' : 'a month';
    $offer = $use['partner_name'] ? ' from the ' . partner_e($use['partner_name']) . ' offer' : '';
    $body = '<h1>Your free months end on ' . partner_e($date) . '</h1>'
        . "<p>Your free months of Argo Books Premium{$offer} end in a week. On " . partner_e($date) . ', your card is charged ' . partner_e($amount) . " {$per}, plus sales tax where it applies.</p>"
        . '<p>To keep Premium, there is nothing to do. To stop before you pay anything, cancel from your account page before ' . partner_e($date) . '.</p>'
        . '<div class="button-container"><a class="button" href="' . partner_e(site_url('community/users/subscription.php')) . '">Open your account</a></div>';
    $footer = 'You get this email because you started Argo Books Premium with free months, and we tell you a week before the first payment.<br>' . PARTNER_MAIL_ADDRESS;
    return ['Your first Argo Books payment is on ' . $date, partner_email_layout('Your free months end soon', $body, $footer)];
}
