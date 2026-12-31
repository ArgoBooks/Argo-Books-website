<?php
// The Settings tab: who gets the monthly report and whether it goes out.

require_once __DIR__ . '/../lib/dashboard.php';

['pdo' => $pdo, 'partner' => $partner, 'partners' => $partners] = partner_dashboard_start();

$self = partner_dashboard_link('settings.php', $partner, $partners);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!partner_dashboard_csrf_ok()) {
        partner_dashboard_redirect($self, null, 'That form was open too long. Please try again.');
    }
    if (($_POST['action'] ?? '') === 'report') {
        $name = trim(preg_replace('/\s+/', ' ', (string) ($_POST['report_name'] ?? '')));
        $email = strtolower(trim((string) ($_POST['report_email'] ?? '')));
        $enabled = empty($_POST['report_enabled']) ? 0 : 1;
        if ($email !== '' && (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 255)) {
            partner_dashboard_redirect($self, null, "That email isn't a valid address.");
        }
        if ($enabled === 1 && $email === '') {
            partner_dashboard_redirect($self, null, 'Add an email for the report, or untick Send the monthly report.');
        }
        $pdo->prepare('UPDATE partners SET report_name = ?, report_email = ?, report_enabled = ? WHERE id = ? AND environment = ?')
            ->execute([$name === '' ? null : mb_substr($name, 0, 100), $email === '' ? null : $email, $enabled, (int) $partner['id'], current_environment()]);
        partner_dashboard_redirect($self, $enabled === 1 ? 'Saved. The next report goes to ' . $email . ' on the 1st.' : 'Saved. The monthly report is off.');
    }
    partner_dashboard_redirect($self);
}

partner_dashboard_render('settings.php', 'dashboard-settings.php', [
    'partner' => $partner,
    'partners' => $partners,
    'flash' => partner_dashboard_flash(),
    'lastSend' => partner_last_report_send($pdo, $partner),
]);
