<?php
// A partner's reports: the claims as the partner sees them, the month by month figures as CSV and PDF, and the monthly report email.

require_once __DIR__ . '/partners.php';
require_once __DIR__ . '/member_list.php';
require_once __DIR__ . '/pdf.php';

/**
 * A claim as the dashboard and reports show it: ['claimed_on' => 'Y-m-d H:i:s', 'number' => ..., 'label' => ..., 'pill' => css modifier, 'ends' => datetime or null, 'ends_text' => ...].
 * A member who already pays reads the same as a key in use, because a partner sees paying only as a count.
 */
function partner_claim_display(array $claim, ?string $number = null): array
{
    $state = partner_claim_state($claim);
    $number ??= partner_claim_number($claim);
    if ($claim['free_year_status'] === 'credit_applied' || $state['key'] === 'in_use') {
        $ends = $state['ends'];
        return ['claimed_on' => $claim['created_at'], 'number' => $number, 'label' => 'In use', 'pill' => 'green', 'ends' => $ends, 'ends_text' => $ends ? date('j F Y', strtotime($ends)) : ''];
    }
    if ($claim['free_year_status'] === 'credit_pending') {
        return ['claimed_on' => $claim['created_at'], 'number' => $number, 'label' => 'Being set up', 'pill' => 'amber', 'ends' => null, 'ends_text' => 'Starts once it is set up'];
    }
    return ['claimed_on' => $claim['created_at'], 'number' => $number, 'label' => 'Key sent', 'pill' => '', 'ends' => null, 'ends_text' => 'Starts when the key is entered'];
}

/** A partner's claims made in one month ('Y-m'), as partner_claim_display() rows, newest first. */
function partner_month_claim_rows(PDO $pdo, array $partner, string $month): array
{
    $from = $month . '-01 00:00:00';
    $to = date('Y-m-d 00:00:00', strtotime($from . ' +1 month'));
    return array_values(array_map('partner_claim_display', array_filter(
        partner_claims($pdo, $partner),
        fn($claim) => $claim['created_at'] >= $from && $claim['created_at'] < $to
    )));
}

/** Whether a 'Y-m' month is a finished month inside a partner's time, so it has a report. */
function partner_report_month_valid(array $partner, string $month): bool
{
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
        return false;
    }
    return $month < date('Y-m') && $month >= date('Y-m', strtotime(partner_since($partner)));
}

/** A report's file name, such as "pba-argo-books-2027-05.csv"; $month is 'Y-m' or 'all'. */
function partner_report_filename(array $partner, string $month, string $extension): string
{
    return $partner['slug'] . '-argo-books-' . ($month === 'all' ? 'all-months' : $month) . '.' . $extension;
}

/** "Since 15 January 2027", from a partner's start. */
function partner_since_label(array $partner, bool $withYear = true): string
{
    return 'Since ' . date($withYear ? 'j F Y' : 'j F', strtotime(partner_since($partner)));
}

/** The claimed share of a member list, such as "64 of 1,240 (5.2%)", or just the count without a list. */
function partner_claimed_text(int $claimed, int $members): string
{
    if ($members <= 0) {
        return number_format($claimed);
    }
    return number_format($claimed) . ' of ' . number_format($members) . ' (' . number_format($claimed / $members * 100, 1) . '%)';
}

/** One month's report as CSV: the month's four numbers, then that month's claims by membership number. */
function partner_month_report_csv(array $monthRow, array $claimRows): string
{
    $rows = [
        ['Month', 'Visits', 'Claimed', 'Installed', 'New paying'],
        [$monthRow['label'], $monthRow['visits'], $monthRow['claimed'], $monthRow['installed'], $monthRow['paying']],
        [],
        ['Claimed on', 'Membership number', 'Key', 'Free year ends'],
    ];
    foreach ($claimRows as $claim) {
        $rows[] = [date('Y-m-d', strtotime($claim['claimed_on'])), $claim['number'], $claim['label'], $claim['ends'] ? date('Y-m-d', strtotime($claim['ends'])) : $claim['ends_text']];
    }
    return member_list_csv_text($rows);
}

/** Every month's figures as CSV, oldest first, with the total since launch. */
function partner_all_months_csv(array $partner, array $monthRows): string
{
    $rows = [['Month', 'Visits', 'Claimed', 'Installed', 'New paying']];
    foreach (array_reverse($monthRows) as $row) {
        $rows[] = [$row['label'] . ($row['finished'] ? '' : ' (so far)'), $row['visits'], $row['claimed'], $row['installed'], $row['paying']];
    }
    $totals = partner_month_totals($monthRows);
    $rows[] = [partner_since_label($partner), $totals['visits'], $totals['claimed'], $totals['installed'], $totals['paying']];
    return member_list_csv_text($rows);
}

/** The sum of each figure across month rows. */
function partner_month_totals(array $monthRows): array
{
    $totals = ['visits' => 0, 'claimed' => 0, 'installed' => 0, 'paying' => 0];
    foreach ($monthRows as $row) {
        foreach ($totals as $key => $value) {
            $totals[$key] = $value + (int) $row[$key];
        }
    }
    return $totals;
}

/** One month's report as a PDF: the month's numbers, the totals since launch and the month's claims. */
function partner_month_report_pdf(array $partner, array $monthRow, array $totals, int $members, array $claimRows): string
{
    $claims = array_map(fn($c) => [date('j M Y', strtotime($c['claimed_on'])), $c['number'] !== '' ? $c['number'] : 'None given', $c['label'], $c['ends_text']], $claimRows);
    $blocks = [
        ['title', $monthRow['label'] . ' report for ' . $partner['name']],
        ['small', 'Argo Books member offer. Made ' . date('j F Y') . '.'],
        ['h2', $monthRow['label']],
        ['kv', [
            ['Visits', number_format($monthRow['visits'])],
            ['Claimed', number_format($monthRow['claimed'])],
            ['Installed', number_format($monthRow['installed'])],
            ['New paying', number_format($monthRow['paying'])],
        ]],
        ['h2', partner_since_label($partner)],
        ['table', ['rows' => [
            ['Visits to your page and tracking link', number_format($totals['visits'])],
            ['Members who claimed', partner_claimed_text((int) $totals['claimed'], $members)],
            ['Members who entered their key', number_format($totals['installed'])],
            ['Paying members', number_format($totals['paying'])],
        ], 'align' => ['l', 'r'], 'widths' => [3, 1]]],
        ['h2', 'Claims in ' . $monthRow['label']],
    ];
    $blocks[] = $claims === []
        ? ['p', 'No claims this month.']
        : ['table', ['headers' => ['Claimed on', 'Membership number', 'Key', 'Free year ends'], 'rows' => $claims, 'widths' => [1.1, 1.4, 0.9, 1.8]]];
    $blocks[] = ['small', 'Membership numbers only. You never see a member\'s books or whether they pay.'];
    return pdf_document($blocks, ['title' => $monthRow['label'] . ' report for ' . $partner['name'], 'footer' => $partner['name'] . ', ' . $monthRow['label']]);
}

/** Every month's figures as a PDF. */
function partner_all_months_pdf(array $partner, array $monthRows): string
{
    $rows = [];
    foreach (array_reverse($monthRows) as $row) {
        $rows[] = [$row['label'] . ($row['finished'] ? '' : ' (so far)'), number_format($row['visits']), number_format($row['claimed']), number_format($row['installed']), number_format($row['paying'])];
    }
    $totals = partner_month_totals($monthRows);
    $rows[] = [partner_since_label($partner, false), number_format($totals['visits']), number_format($totals['claimed']), number_format($totals['installed']), number_format($totals['paying'])];
    return pdf_document([
        ['title', 'Argo Books member offer for ' . $partner['name']],
        ['small', 'Every month since launch. Made ' . date('j F Y') . '.'],
        ['table', ['headers' => ['Month', 'Visits', 'Claimed', 'Installed', 'Paying'], 'rows' => $rows, 'align' => ['l', 'r', 'r', 'r', 'r'], 'widths' => [2, 1, 1, 1, 1], 'total_last' => true]],
    ], ['title' => 'Argo Books member offer for ' . $partner['name'], 'footer' => $partner['name']]);
}

/** The monthly report email, as [subject, html]. */
function partner_report_email(array $partner, array $monthRow, array $totals, int $members, string $attachmentName): array
{
    $e = fn($text) => htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    $monthName = date('F', strtotime($monthRow['month'] . '-01'));
    $first = trim(explode(' ', trim((string) $partner['report_name']))[0] ?? '');
    $tiles = '';
    foreach ([['visits', 'Visits'], ['claimed', 'Claimed'], ['installed', 'Installed'], ['paying', 'New paying']] as [$key, $label]) {
        $tiles .= '<td style="width:25%;padding:4px;"><div class="info-box info-box-gray" style="text-align:center;margin:0;"><p style="font-size:26px;font-weight:700;margin:4px 0;">' . number_format((int) $monthRow[$key]) . '</p><p style="font-size:13px;margin:0;">' . $label . '</p></div></td>';
    }
    $since = [
        ['Visits to your page and tracking link', number_format((int) $totals['visits'])],
        ['Members who claimed', partner_claimed_text((int) $totals['claimed'], $members)],
        ['Members who entered their key', number_format((int) $totals['installed'])],
        ['Paying members', number_format((int) $totals['paying'])],
    ];
    $sinceRows = '';
    foreach ($since as [$label, $value]) {
        $sinceRows .= '<tr><td class="label">' . $e($label) . '</td><td class="value">' . $e($value) . '</td></tr>';
    }
    $body = '<h1>' . $e($monthRow['label'] . ' report for ' . $partner['name']) . '</h1>'
        . '<p>Hello' . ($first !== '' ? ' ' . $e($first) : '') . ',</p>'
        . '<p>Here is how your members used the Argo Books offer in ' . $e($monthName) . '.</p>'
        . '<table role="presentation" style="width:100%;border-collapse:collapse;margin:8px 0 20px;"><tr>' . $tiles . '</tr></table>'
        . '<p><strong>' . $e(partner_since_label($partner)) . '</strong></p>'
        . '<table class="details-table">' . $sinceRows . '</table>'
        . '<p class="text-muted">Attached: ' . $e($attachmentName) . '</p>'
        . '<p>The dashboard has every month and the list of claims by membership number.</p>'
        . '<div class="button-container"><a class="button" href="' . $e(site_url('partners/dashboard/')) . '">Open the dashboard</a></div>'
        . '<p>Evan<br>Argo Books</p>';
    $footer = 'You get this email because you\'re the report contact for the ' . $e($partner['name']) . '\'s member offer. To change who gets it, or to stop it, open Monthly report on the dashboard.<br>' . PARTNER_MAIL_ADDRESS;
    return ['Your Argo Books member report for ' . $monthRow['label'], partner_email_layout($monthRow['label'] . ' report', $body, $footer, 'Visits, claims, installs and paying members for ' . $monthRow['label'] . '.')];
}

/** The last monthly report sent to a partner, or null. */
function partner_last_report_send(PDO $pdo, array $partner): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM partner_report_sends WHERE partner_id = ? ORDER BY report_month DESC LIMIT 1');
    $stmt->execute([(int) $partner['id']]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** "1 June 2027, for May", for the dashboard's Last sent line. */
function partner_report_send_text(?array $send): string
{
    if ($send === null) {
        return 'Not sent yet';
    }
    return date('j F Y', strtotime($send['sent_at'])) . ', for ' . date('F', strtotime($send['report_month']));
}

/** The figures, totals and attachment for one partner's report on a finished month, all the cron and the download need. */
function partner_month_report(PDO $pdo, array $partner, string $month): array
{
    $from = $month . '-01 00:00:00';
    $to = date('Y-m-d 00:00:00', strtotime($from . ' +1 month'));
    $monthRow = ['month' => $month, 'label' => date('F Y', strtotime($from)), 'finished' => true] + partner_figures($pdo, $partner, $from, $to);
    $totals = partner_figures($pdo, $partner);
    $claims = partner_month_claim_rows($pdo, $partner, $month);
    return [
        'month' => $monthRow,
        'totals' => $totals,
        'members' => partner_member_count($pdo, $partner),
        'claims' => $claims,
        'csv' => partner_month_report_csv($monthRow, $claims),
        'csv_name' => partner_report_filename($partner, $month, 'csv'),
    ];
}
