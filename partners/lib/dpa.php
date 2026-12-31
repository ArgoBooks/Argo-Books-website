<?php
// Signing the data processing agreement online: the signed PDF, the record kept of it, and the email that carries the copy.

require_once __DIR__ . '/../../db_connect.php';
require_once __DIR__ . '/dpa_text.php';
require_once __DIR__ . '/partner_mail.php';

/** The partner a signer's account is linked to: the one whose name matches the organisation typed, otherwise the first, or null for a signer with no linked partner. */
function dpa_partner_for_signer(PDO $pdo, ?int $userId, string $organisation): ?int
{
    if ($userId === null) {
        return null;
    }
    require_once __DIR__ . '/partners.php';
    $partners = partners_for_user($pdo, $userId);
    foreach ($partners as $partner) {
        if (strcasecmp(trim($partner['name']), trim($organisation)) === 0) {
            return (int) $partner['id'];
        }
    }
    return isset($partners[0]) ? (int) $partners[0]['id'] : null;
}

/** The email that carries a signed copy, as [subject, html]. */
function dpa_signed_email(array $signature): array
{
    $e = fn(?string $text): string => htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    $first = explode(' ', trim($signature['signer_name']))[0];
    $body = '<h1>Your signed data processing agreement</h1>'
        . '<p>Hello ' . $e($first) . ',</p>'
        . '<p>Thank you for signing the Argo Books data processing agreement for ' . $e($signature['organisation']) . '. The signed copy is attached as a PDF. Keep it with your records.</p>'
        . '<table class="details-table">'
        . '<tr><td class="label">Organisation</td><td class="value">' . $e($signature['organisation']) . '</td></tr>'
        . '<tr><td class="label">Signed by</td><td class="value">' . $e($signature['signer_name']) . ', ' . $e($signature['signer_role']) . '</td></tr>'
        . '<tr><td class="label">Signed</td><td class="value">' . $e(date('j F Y, H:i T', strtotime($signature['signed_at']))) . '</td></tr>'
        . '<tr><td class="label">Agreement version</td><td class="value">' . $e(DPA_VERSION) . '</td></tr>'
        . '</table>'
        . '<p>To read the agreement again, or to see how we look after data, visit the <a href="' . $e(site_url('security/')) . '">security page</a>.</p>'
        . '<p>Evan<br>Argo Books</p>';
    $footer = 'You get this email because you signed the Argo Books data processing agreement at argorobots.com/legal/dpa.php.<br>' . PARTNER_MAIL_ADDRESS;
    return ['Your signed Argo Books data processing agreement', partner_email_layout('Your signed agreement', $body, $footer)];
}

/**
 * Signs the agreement for checked form fields: builds the signed PDF, records the signature with the PDF's SHA-256, and emails the copy to the signer.
 * Returns ['id' => row id, 'pdf' => the PDF's bytes, 'sha256' => ..., 'emailed' => whether the email went, 'signature' => the details signed].
 */
function dpa_sign(PDO $pdo, array $fields, ?int $partnerId, string $ip, string $userAgent): array
{
    $signature = [
        'organisation' => $fields['organisation'],
        'signer_name' => $fields['signer_name'],
        'signer_role' => $fields['signer_role'],
        'signer_email' => $fields['signer_email'],
        'signed_at' => date('Y-m-d H:i:s'),
        'ip_address' => mb_substr($ip, 0, 45),
    ];
    $pdf = dpa_pdf($signature);
    $sha256 = hash('sha256', $pdf);

    $pdo->prepare('
        INSERT INTO partner_dpa_signatures (partner_id, organisation, signer_name, signer_role, signer_email, agreement_version, pdf_sha256, ip_address, user_agent, signed_at, environment)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ')->execute([
        $partnerId, $signature['organisation'], $signature['signer_name'], $signature['signer_role'], $signature['signer_email'],
        DPA_VERSION, $sha256, $signature['ip_address'] ?: null, mb_substr($userAgent, 0, 255) ?: null, $signature['signed_at'], current_environment(),
    ]);
    $id = (int) $pdo->lastInsertId();

    [$subject, $html] = dpa_signed_email($signature);
    $emailed = partner_mail($signature['signer_email'], $subject, $html, [
        'attachments' => [['data' => $pdf, 'name' => dpa_pdf_filename($signature['organisation']), 'mime' => 'application/pdf']],
    ]);
    if (!$emailed) {
        error_log("dpa: the signed copy for signature $id did not send");
    }
    return ['id' => $id, 'pdf' => $pdf, 'sha256' => $sha256, 'emailed' => $emailed, 'signature' => $signature];
}
