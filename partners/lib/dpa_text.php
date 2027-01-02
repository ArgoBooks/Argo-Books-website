<?php
// The data processing agreement's words, kept in one place so the page, the PDF and the signed copy never differ.

require_once __DIR__ . '/pdf.php';

/** The agreement's version, which is the date it was last updated; a signature records the version it agreed to. */
const DPA_VERSION = '2026-12-30';

function dpa_updated_label(): string
{
    return date('j F Y', strtotime(DPA_VERSION));
}

function dpa_lede(): string
{
    return 'For partner organisations that share a member list with Argo Books. Last updated ' . dpa_updated_label() . '.';
}

function dpa_in_short(): string
{
    return 'You give us a member list so we can check who qualifies for your offer. We use it for that and nothing else, keep it encrypted, tell you within 72 hours if anything goes wrong, and delete it within 30 days of the partnership ending.';
}

/**
 * The twelve sections, each ['title' => ..., 'blocks' => [['p', text] or ['ul', [text, ...]], ...]].
 * Text may hold **bold** and [a link](/path/), which the page turns into HTML and the PDF into plain text.
 */
function dpa_sections(): array
{
    return [
        ['title' => '1. Who this agreement is between', 'blocks' => [
            ['p', 'This agreement is between Argo Books ("we") and the organisation that signs it below ("the partner"). It forms part of the partner terms agreed when the member offer started.'],
        ]],
        ['title' => '2. Who is responsible for what', 'blocks' => [
            ['p', 'The partner decides what goes in its member list and why it is shared. Under data protection law, the partner is the controller of the list and we are its processor. When a member claims the offer and creates an Argo Books account, we are the controller of that account, under our [Privacy Policy](/legal/privacy.php).'],
        ]],
        ['title' => '3. The data', 'blocks' => [
            ['ul', [
                '**What:** membership numbers and email addresses. Any other columns are dropped when the list is uploaded and never stored.',
                '**Whose:** the people the partner lists as members.',
            ]],
        ]],
        ['title' => '4. What we do with it', 'blocks' => [
            ['ul', [
                'Check each claim against the list.',
                'Count claims for the partner\'s dashboard and monthly report.',
            ]],
            ['p', 'Nothing else. We don\'t email members from the list, sell it, or combine it with other data.'],
        ]],
        ['title' => '5. How we keep it safe', 'blocks' => [
            ['p', 'The list is encrypted with AES-256-GCM before it is stored. Only Argo Books staff who need it can reach it, and admin sign-in needs a code from an authenticator app. The [security page](/security/) has the details.'],
        ]],
        ['title' => '6. Other companies', 'blocks' => [
            ['ul', [
                '**Our web host** stores the list.',
                '**Resend** sends the key email to a member who claims.',
            ]],
            ['p', 'We tell the partner at least 30 days before another company would receive the list. If the partner objects, it may end this agreement.'],
        ]],
        ['title' => '7. If something goes wrong', 'blocks' => [
            ['p', 'If anyone who shouldn\'t have seen the list may have seen it, we tell the partner within 72 hours of finding out, with what we know and what we are doing about it.'],
        ]],
        ['title' => '8. Requests from members', 'blocks' => [
            ['p', 'If a member asks the partner to see or delete their data, we help within 10 working days. If a member asks us about the list, we pass the request to the partner.'],
        ]],
        ['title' => '9. Where the data is kept', 'blocks' => [
            ['p', 'Argo Books is based in Canada. The EU and the UK recognise Canada as protecting data held by businesses. Where that doesn\'t cover a transfer, the EU Standard Contractual Clauses and the UK Addendum apply and form part of this agreement.'],
        ]],
        ['title' => '10. When the partnership ends', 'blocks' => [
            ['p', 'We delete the member list within 30 days and confirm it in writing. Keys already given to members keep running until their 12 months end.'],
        ]],
        ['title' => '11. Questions from the partner', 'blocks' => [
            ['p', 'Once a year, or after anything under section 7, the partner may send written questions about how we handle the list. We answer within 30 days.'],
        ]],
        ['title' => '12. Law', 'blocks' => [
            ['p', 'This agreement is governed by the laws of Canada, as our [Terms of Service](/legal/terms.php) are, unless the partner\'s own data protection law requires otherwise.'],
        ]],
    ];
}

/** Agreement text as HTML: escaped, with **bold** and [links](/path/) made into tags; $base is the site's base path, such as "/". */
function dpa_inline_html(string $text, string $base = '/'): string
{
    $html = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    $html = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $html);
    return preg_replace_callback('/\[([^\]]+)\]\(\/([^)]*)\)/', fn(array $m) => '<a class="link" href="' . rtrim($base, '/') . '/' . $m[2] . '">' . $m[1] . '</a>', $html);
}

/** Agreement text as plain words for the PDF, with each link's address written after it. */
function dpa_inline_plain(string $text): string
{
    $text = preg_replace('/\*\*(.+?)\*\*/', '$1', $text);
    return preg_replace_callback('/\[([^\]]+)\]\(\/([^)]*)\)/', fn(array $m) => $m[1] . ' (argorobots.com/' . $m[2] . ')', $text);
}

/** Checks a signing form's fields and returns them trimmed with an 'errors' list, keyed by field, of what to fix. */
function dpa_signature_fields(array $input): array
{
    $fields = [
        'organisation' => trim((string) ($input['organisation'] ?? '')),
        'signer_name' => trim((string) ($input['signer_name'] ?? '')),
        'signer_role' => trim((string) ($input['signer_role'] ?? '')),
        'signer_email' => strtolower(trim((string) ($input['signer_email'] ?? ''))),
        'agree' => !empty($input['agree']),
    ];
    $errors = [];
    $limits = ['organisation' => 150, 'signer_name' => 100, 'signer_role' => 100];
    $labels = ['organisation' => 'the organisation', 'signer_name' => 'your name', 'signer_role' => 'your role'];
    foreach ($limits as $key => $max) {
        if ($fields[$key] === '') {
            $errors[$key] = 'Enter ' . $labels[$key] . '.';
        } elseif (mb_strlen($fields[$key]) > $max) {
            $errors[$key] = 'Keep ' . $labels[$key] . " to $max characters.";
        }
    }
    if (!filter_var($fields['signer_email'], FILTER_VALIDATE_EMAIL) || strlen($fields['signer_email']) > 255) {
        $errors['signer_email'] = 'Enter an email address we can send the signed copy to.';
    }
    if (!$fields['agree']) {
        $errors['agree'] = 'Tick the box to confirm you can sign for the organisation.';
    }
    $fields['errors'] = $errors;
    return $fields;
}

/**
 * The agreement as a PDF. With a signature (organisation, signer_name, signer_role, signer_email, signed_at, ip_address) it carries the signature block; without one it has blank lines to sign by hand.
 */
function dpa_pdf(?array $signature = null): string
{
    $blocks = [
        ['title', 'Data Processing Agreement'],
        ['small', dpa_lede()],
    ];
    // The signature sits at the top of a signed copy, so its block is never split across two pages.
    if ($signature !== null) {
        $blocks[] = ['h2', 'Signed for the partner'];
        $blocks[] = ['kv', [
            ['Organisation', $signature['organisation']],
            ['Signed by', $signature['signer_name'] . ', ' . $signature['signer_role']],
            ['Email', $signature['signer_email']],
            ['Signed', date('j F Y, H:i T', strtotime($signature['signed_at']))],
            ['Signed from', (string) ($signature['ip_address'] ?? '') ?: 'Not recorded'],
            ['Agreement version', DPA_VERSION],
        ]];
        $blocks[] = ['small', 'The signer confirmed online that they can sign for this organisation and agreed to this Data Processing Agreement. Argo Books agrees to it as published, and it takes effect on the date above.'];
    }
    $blocks[] = ['rule'];
    $blocks[] = ['h2', 'In short'];
    $blocks[] = ['p', dpa_in_short()];
    foreach (dpa_sections() as $section) {
        $blocks[] = ['h2', $section['title']];
        foreach ($section['blocks'] as [$type, $content]) {
            if ($type === 'ul') {
                foreach ($content as $item) {
                    $blocks[] = ['li', dpa_inline_plain($item)];
                }
            } else {
                $blocks[] = ['p', dpa_inline_plain($content)];
            }
        }
    }
    if ($signature === null) {
        $blocks[] = ['rule'];
        $blocks[] = ['h2', 'Signed for the partner'];
        $blocks[] = ['kv', [
            ['Organisation', '______________________________'],
            ['Name', '______________________________'],
            ['Role', '______________________________'],
            ['Signature', '______________________________'],
            ['Date', '______________________________'],
        ]];
        $blocks[] = ['small', 'You can also sign online at argorobots.com/legal/dpa.php, and we email you a signed copy.'];
    }
    $footer = $signature !== null ? 'Data Processing Agreement, signed for ' . $signature['organisation'] : 'Argo Books Data Processing Agreement, version ' . DPA_VERSION;
    return pdf_document($blocks, ['title' => 'Argo Books Data Processing Agreement', 'footer' => $footer]);
}

/** The signed copy's file name, such as "argo-books-dpa-prairie-bookkeepers-association.pdf". */
function dpa_pdf_filename(?string $organisation = null): string
{
    $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower((string) $organisation)), '-');
    return 'argo-books-dpa' . ($slug !== '' ? '-' . substr($slug, 0, 60) : '') . '.pdf';
}
