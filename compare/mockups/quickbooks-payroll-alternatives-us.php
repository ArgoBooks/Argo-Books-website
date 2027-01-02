<?php
// compare/mockups/quickbooks-payroll-alternatives-us.php
//
// Decorative cost chart for the US QuickBooks Payroll comparison, included by
// compare/compare-page.php inside .diff-mockup. Reads $argo_payroll_monthly,
// set by the template, and prices from competitors.json.

$employees = 5;

$bars = [
    ['label' => 'Argo Books Premium with payroll', 'cost' => (float) $argo_payroll_monthly, 'argo' => true],
    ['label' => 'Patriot Full Service',            'cost' => payroll_monthly_cost('patriot', 'full', $employees)],
    ['label' => 'Gusto Simple',                    'cost' => payroll_monthly_cost('gusto', 'simple', $employees)],
    ['label' => 'QuickBooks Workforce Payroll',    'cost' => payroll_monthly_cost('quickbooks-payroll-us', 'payroll', $employees)],
    ['label' => 'QuickBooks Workforce Premium',    'cost' => payroll_monthly_cost('quickbooks-payroll-us', 'premium', $employees)],
];

$scale = 400 / max(max(array_column($bars, 'cost')), 1); // Widest bar fills the usable width.
?>
<!-- Decorative cost comparison. aria-hidden so it adds no
                             indexable text (no duplicate-content/SEO impact). -->
                        <svg viewBox="0 0 640 460" role="img" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg" font-family="'IBM Plex Sans', sans-serif">
                            <defs>
                                <clipPath id="dmClipQbUs"><rect x="1" y="1" width="638" height="458" rx="18"/></clipPath>
                            </defs>
                            <g clip-path="url(#dmClipQbUs)">
                                <rect x="0" y="0" width="640" height="460" fill="#ffffff"/>

                                <!-- Title -->
                                <text x="40" y="54" font-family="Fraunces, Georgia, serif" font-size="21" font-weight="700" fill="#0f172a">Per month, with <?= $employees ?> employees</text>
                                <text x="40" y="80" font-size="14" fill="#0f172a">A flat price, against a base fee plus a fee per person.</text>
<?php
$y = 124;
foreach ($bars as $bar):
    $w = max(4, $bar['cost'] * $scale);
?>
                                <text x="40" y="<?= $y ?>" font-size="13" font-weight="600" fill="#0f172a"><?= $bar['label'] ?></text>
                                <rect x="40" y="<?= $y + 10 ?>" width="<?= $w ?>" height="26" rx="5" fill="<?= !empty($bar['argo']) ? '#3f63e8' : '#ef4444' ?>"/>
                                <text x="<?= 40 + $w + 12 ?>" y="<?= $y + 28 ?>" font-size="14" font-weight="700" fill="#0f172a">$<?= number_format($bar['cost']) ?></text>
<?php
    $y += 58;
endforeach;
?>

                                <!-- Divider + footnote -->
                                <line x1="40" y1="410" x2="600" y2="410" stroke="#f1f5f9" stroke-width="1"/>
                                <text x="40" y="436" font-size="12" fill="#64748b">Published regular rates in CAD, converted from USD, not introductory offers.</text>
                            </g>
                            <rect x="1" y="1" width="638" height="458" rx="18" fill="none" stroke="#e2e8f0" stroke-width="1"/>
                        </svg>
