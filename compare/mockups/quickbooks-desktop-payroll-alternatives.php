<?php
// compare/mockups/quickbooks-desktop-payroll-alternatives.php
//
// Decorative timeline for the QuickBooks Desktop Payroll comparison, included by
// compare/compare-page.php inside .diff-mockup. The dates are Intuit's, as noted in competitors.json.

$events = [
    ['when' => 'Sep 30, 2024', 'what' => 'Enhanced Payroll and Desktop Plus', 'detail' => 'closed to new subscribers', 'color' => '#ef4444'],
    ['when' => 'At renewal',   'what' => 'Payroll Basic and Standard',        'detail' => 'moved to Enhanced', 'color' => '#ef4444'],
    ['when' => 'May 31, 2026', 'what' => 'Desktop 2023 loses support',        'detail' => 'paychecks stop calculating taxes', 'color' => '#ef4444'],
    ['when' => 'Today',        'what' => 'Desktop 2024 still supported',      'detail' => 'no end date published yet', 'color' => '#f59e0b'],
    ['when' => 'Argo Books',   'what' => 'Rates arrive as dated editions',    'detail' => 'no version to keep in support', 'color' => '#3f63e8', 'argo' => true],
];
?>
<!-- Decorative timeline. aria-hidden so it adds no
                             indexable text (no duplicate-content/SEO impact). -->
                        <svg viewBox="0 0 640 460" role="img" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg" font-family="'IBM Plex Sans', sans-serif">
                            <defs>
                                <clipPath id="dmClipQbDesk"><rect x="1" y="1" width="638" height="458" rx="18"/></clipPath>
                            </defs>
                            <g clip-path="url(#dmClipQbDesk)">
                                <rect x="0" y="0" width="640" height="460" fill="#ffffff"/>

                                <!-- Title -->
                                <text x="40" y="54" font-family="Fraunces, Georgia, serif" font-size="21" font-weight="700" fill="#0f172a">QuickBooks Desktop Payroll, by date</text>
                                <text x="40" y="80" font-size="14" fill="#0f172a">What Intuit has published, checked December 2026.</text>

                                <!-- Spine -->
                                <line x1="176" y1="118" x2="176" y2="300" stroke="#e2e8f0" stroke-width="2"/>
<?php
$y = 124;
foreach ($events as $event):
    if (!empty($event['argo'])) {
        $y += 18;
    }
?>
                                <text x="156" y="<?= $y + 5 ?>" font-size="13" font-weight="700" fill="#0f172a" text-anchor="end"><?= $event['when'] ?></text>
                                <circle cx="176" cy="<?= $y ?>" r="7" fill="<?= $event['color'] ?>"/>
                                <text x="198" y="<?= $y ?>" font-size="14" font-weight="600" fill="#0f172a"><?= $event['what'] ?></text>
                                <text x="198" y="<?= $y + 20 ?>" font-size="13" fill="#64748b"><?= $event['detail'] ?></text>
<?php
    $y += 58;
endforeach;
?>

                                <!-- Divider + footnote -->
                                <line x1="40" y1="410" x2="600" y2="410" stroke="#f1f5f9" stroke-width="1"/>
                                <text x="40" y="436" font-size="12" fill="#64748b">From Intuit's stop-sell notice, discontinuation policy and payroll FAQ.</text>
                            </g>
                            <rect x="1" y="1" width="638" height="458" rx="18" fill="none" stroke="#e2e8f0" stroke-width="1"/>
                        </svg>
