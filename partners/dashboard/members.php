<?php
// The Member list tab: the member checks, the partner's own list, and uploading a new one, which waits in the session until the partner checks its columns and saves it.

require_once __DIR__ . '/../lib/dashboard.php';
require_once __DIR__ . '/../../rate_limit_helper.php';

['pdo' => $pdo, 'user_id' => $userId, 'partner' => $partner, 'partners' => $partners] = partner_dashboard_start();

$self = partner_dashboard_link('members.php', $partner, $partners);
$previewKey = 'partner_list_preview_' . (int) $partner['id'];

if (($_GET['download'] ?? '') === 'csv') {
    partner_dashboard_send_file(member_list_csv($pdo, $partner), $partner['slug'] . '-member-list.csv', 'text/csv; charset=UTF-8');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!partner_dashboard_csrf_ok()) {
        partner_dashboard_redirect($self, null, 'That form was open too long. Please try again.');
    }
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'checks') {
        $checks = [];
        foreach (['check_list', 'check_number', 'check_domain'] as $name) {
            $checks[$name] = empty($_POST[$name]) ? 0 : 1;
        }
        $domains = [];
        foreach (preg_split('/[\s,;]+/', strtolower((string) ($_POST['email_domains'] ?? ''))) as $domain) {
            $domain = ltrim(trim($domain), '@');
            if ($domain !== '' && preg_match('/^(?=.{3,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $domain)) {
                $domains[$domain] = true;
            }
        }
        if (array_sum($checks) === 0) {
            partner_dashboard_redirect($self, null, "Turn on at least one check, or members can't claim.");
        }
        $pdo->prepare('UPDATE partners SET check_list = ?, check_number = ?, check_domain = ?, email_domains = ? WHERE id = ? AND environment = ?')
            ->execute([$checks['check_list'], $checks['check_number'], $checks['check_domain'], $domains === [] ? null : mb_substr(implode(',', array_keys($domains)), 0, 500), (int) $partner['id'], current_environment()]);
        if ($checks['check_domain'] === 1 && $domains === []) {
            partner_dashboard_redirect($self, null, 'Add the email domain your staff use, such as yourassociation.ca, then save.');
        }
        partner_dashboard_redirect($self, 'Saved how we check members.');
    }

    if ($action === 'delete') {
        $deleted = member_list_delete($pdo, $partner);
        unset($_SESSION[$previewKey]);
        partner_dashboard_redirect($self, 'Deleted the member list of ' . number_format($deleted) . ' members.');
    }

    if ($action === 'cancel') {
        unset($_SESSION[$previewKey]);
        partner_dashboard_redirect($self);
    }

    if ($action === 'upload') {
        if (rate_limit_hit('partner_list_upload', 'user:' . $userId)) {
            partner_dashboard_redirect($self, null, 'Too many uploads. Please try again in ' . rate_limit_wait_phrase('partner_list_upload') . '.');
        }
        $file = $_FILES['list'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            partner_dashboard_redirect($self, null, 'Choose a CSV or Excel file to upload.');
        }
        if ($file['size'] > MEMBER_LIST_MAX_BYTES) {
            partner_dashboard_redirect($self, null, 'That file is larger than ' . (MEMBER_LIST_MAX_BYTES / 1024 / 1024) . ' MB. Save just the membership number and email columns and try again.');
        }
        $fileName = basename((string) $file['name']);
        $list = member_list_read($file['tmp_name'], $fileName);
        @unlink($file['tmp_name']);
        if ($list === null) {
            partner_dashboard_redirect($self, null, "We couldn't read that file. Save it as CSV or as an Excel workbook (.xlsx) with a header row, then try again.");
        }
        $guess = member_list_guess_columns($list['headers'], $list['rows']);
        $_SESSION[$previewKey] = member_list_preview($partner, $list, $fileName, (string) ($_POST['mode'] ?? 'replace'), $guess['number'], $guess['email']);
        partner_dashboard_redirect($self . '#pkd-preview');
    }

    $preview = $_SESSION[$previewKey] ?? null;
    if ($preview === null || (int) $preview['partner_id'] !== (int) $partner['id']) {
        partner_dashboard_redirect($self, null, 'That upload has expired. Please upload the file again.');
    }

    if ($action === 'remap') {
        $number = null;
        $email = null;
        $count = count($preview['list']['headers']);
        foreach ((array) ($_POST['column'] ?? []) as $column => $role) {
            $column = (int) $column;
            if ($column < 0 || $column >= $count) {
                continue;
            }
            if ($role === 'number' && $number === null) {
                $number = $column;
            } elseif ($role === 'email' && $email === null) {
                $email = $column;
            }
        }
        $_SESSION[$previewKey] = member_list_preview($partner, $preview['list'], $preview['file_name'], (string) ($_POST['mode'] ?? $preview['mode']), $number, $email);
        partner_dashboard_redirect($self . '#pkd-preview');
    }

    if ($action === 'save') {
        if ($preview['ready'] === []) {
            partner_dashboard_redirect($self, null, 'No rows are ready. Choose the membership number or email column first.');
        }
        $user = get_user($userId);
        member_list_save($pdo, $partner, $preview, $userId, (string) ($user['username'] ?? ''));
        unset($_SESSION[$previewKey]);
        partner_dashboard_redirect($self, 'Saved your member list. Claims are checked against it from now on.');
    }

    partner_dashboard_redirect($self);
}

$preview = $_SESSION[$previewKey] ?? null;
$stmt = $pdo->prepare('SELECT COUNT(*) FROM partner_claims WHERE partner_id = ? AND environment = ?');
$stmt->execute([(int) $partner['id'], current_environment()]);

partner_dashboard_render('members.php', 'dashboard-members.php', [
    'partner' => $partner,
    'partners' => $partners,
    'flash' => partner_dashboard_flash(),
    'memberCount' => partner_member_count($pdo, $partner),
    'latestUpload' => member_list_latest_upload($pdo, $partner),
    'claimCount' => (int) $stmt->fetchColumn(),
    'preview' => $preview,
    'diff' => $preview === null ? null : member_list_diff($pdo, $partner, $preview['ready'], $preview['mode']),
]);
