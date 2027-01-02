<?php
require_once __DIR__ . '/../resources/icons.php';
/**
 * Documentation Sidebar Component
 *
 * Usage: Include this file in documentation pages
 * Set $currentPage variable before including to highlight the active page
 * Example: $currentPage = 'installation'; include __DIR__ . '/sidebar.php';
 */

// Get current page from variable or URL
if (!isset($currentPage)) {
    $currentPage = basename($_SERVER['PHP_SELF'], '.php');
}

// Define sidebar navigation structure with category folders
$sidebarSections = [
    'Getting Started' => [
        'folder' => 'pages/getting-started',
        'pages' => [
            'system-requirements' => ['title' => 'System Requirements'],
            'installation' => ['title' => 'Installation Guide'],
            'quick-start' => ['title' => 'Quick Start Tutorial'],
            'version-comparison' => ['title' => 'Free vs. Paid Version'],
            'redeem-license-key' => ['title' => 'Redeem a License Key']
        ]
    ],
    'Core Features' => [
        'folder' => 'pages/features',
        'pages' => [
            'dashboard' => ['title' => 'Dashboard'],
            'analytics' => ['title' => 'Analytics'],
            'predictive-analytics' => ['title' => 'Predictive Analytics'],
            'report-generator' => ['title' => 'Report Generator'],
            'sales-tracking' => ['title' => 'Expense/Revenue Tracking'],
            'owner-money' => ['title' => 'Owner Money'],
            'loans' => ['title' => 'Loans'],
            'sales-tax' => ['title' => 'Sales Tax'],
            'tax-codes' => ['title' => 'Tax Codes'],
            'tax-registrations' => ['title' => 'Tax Registrations'],
            'simplified-tax-schemes' => ['title' => 'Simplified Tax Schemes'],
            'reverse-charge-and-partly-claimable' => ['title' => 'Reverse Charge & Partly Claimable'],
            'prices-include-tax' => ['title' => 'Prices That Include Tax'],
            'payment-portal' => ['title' => 'Payment Portal'],
            'quotes' => ['title' => 'Quotes'],
            'invoicing' => ['title' => 'Invoicing & Payments'],
            'payroll' => ['title' => 'Payroll'],
            'payroll-year-end' => ['title' => 'Payroll Year-End'],
            'contractor-slips' => ['title' => 'Contractor Slips'],
            'tax-return-summary' => ['title' => 'Tax Return Summary'],
            'mileage-log' => ['title' => 'Mileage Log'],
            'bank-statement-import' => ['title' => 'Bank Statement Import'],
            'bank-matching' => ['title' => 'Bank Matching'],
            'rental' => ['title' => 'Rental Management'],
            'customers' => ['title' => 'Customer Management'],
            'product-management' => ['title' => 'Product Management'],
            'suppliers' => ['title' => 'Supplier Management'],
            'assets' => ['title' => 'Fixed Assets'],
            'inventory' => ['title' => 'Inventory Management'],
            'locations' => ['title' => 'Locations'],
            'purchase-orders' => ['title' => 'Purchase Orders'],
            'returns' => ['title' => 'Returns'],
            'lost-damaged' => ['title' => 'Lost & Damaged Inventory'],
            'receipts' => ['title' => 'Receipt Management'],
            'receipt-scanning' => ['title' => 'AI Receipt Scanning'],
            'spreadsheet-import' => ['title' => 'Spreadsheet Import'],
            'quickbooks-import' => ['title' => 'Import from QuickBooks'],
            'spreadsheet-export' => ['title' => 'Spreadsheet Export'],
            'send-to-accountant' => ['title' => 'Send to Accountant']
        ]
    ],
    'Integrations' => [
        'folder' => 'pages/integrations',
        'pages' => [
            'stripe-integration' => ['title' => 'Stripe Integration'],
            'shopify-integration' => ['title' => 'Shopify Integration']
        ]
    ],
    'Developer API' => [
        'folder' => 'pages/api',
        'pages' => [
            'overview' => ['title' => 'Overview'],
            'authentication' => ['title' => 'Authentication'],
            'resources' => ['title' => 'Resources'],
            'imports' => ['title' => 'Imports'],
            'webhooks' => ['title' => 'Webhooks'],
            'errors' => ['title' => 'Errors']
        ]
    ],
    'Reference' => [
        'folder' => 'pages/reference',
        'pages' => [
            'how-numbers-are-calculated' => ['title' => 'How Numbers Are Calculated'],
            'supported-currencies' => ['title' => 'Supported Currencies'],
            'supported-countries' => ['title' => 'Supported Countries'],
            'supported-languages' => ['title' => 'Supported Languages'],
            'keyboard_shortcuts' => ['title' => 'Keyboard Shortcuts']
        ]
    ],
    'Security' => [
        'folder' => 'pages/security',
        'pages' => [
            'encryption' => ['title' => 'Encryption'],
            'password' => ['title' => 'Password Protection'],
            'backups' => ['title' => 'Regular Backups']
        ]
    ]
];

// The Square, Wise and Qonto guides answer 404 while the feeds are switched off, so they are listed only when the feeds are on.
require_once __DIR__ . '/../api/feeds/lib/switch.php';
if (feeds_enabled()) {
    $sidebarSections['Integrations']['pages'] += [
        'square-integration' => ['title' => 'Square Integration'],
        'wise-integration' => ['title' => 'Wise Integration'],
        'qonto-integration' => ['title' => 'Qonto Integration'],
    ];
}

// The Salla guide answers 404 while the Salla app is switched off, so it is listed only when it is on.
require_once __DIR__ . '/../salla/lib/switch.php';
if (salla_enabled()) {
    $sidebarSections['Integrations']['pages'] += [SALLA_GUIDE_PAGE => ['title' => 'Salla Integration']];
}

// Determine base path based on current file location
$docBasePath = isset($pageCategory) ? '../../' : '';

// Function to check if a page is active
function isActivePage($page, $currentPage) {
    return $page === $currentPage;
}
?>

<!-- Mobile Sidebar Toggle Button -->
<button id="sidebarToggle" class="sidebar-toggle" aria-label="Toggle navigation menu">
    <span class="hamburger-line"></span>
    <span class="hamburger-line"></span>
    <span class="hamburger-line"></span>
</button>

<!-- Sidebar Navigation -->
<aside class="sidebar" id="docsSidebar">
    <nav class="sidebar-nav">
        <?php foreach ($sidebarSections as $sectionTitle => $section): ?>
        <?php
            $isSectionActive = false;
            foreach ($section['pages'] as $pageSlug => $pageData) {
                if (isActivePage($pageSlug, $currentPage)) {
                    $isSectionActive = true;
                    break;
                }
            }
        ?>
        <div class="nav-section <?php echo $isSectionActive ? 'expanded' : ''; ?>">
            <button class="nav-section-toggle" type="button" aria-expanded="<?php echo $isSectionActive ? 'true' : 'false'; ?>">
                <span><?php echo htmlspecialchars($sectionTitle); ?></span>
                <svg class="nav-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <polyline points="9 18 15 12 9 6"/>
                </svg>
            </button>
            <ul class="nav-links">
                <?php foreach ($section['pages'] as $pageSlug => $pageData): ?>
                <li>
                    <a href="<?php echo $docBasePath . $section['folder'] . '/' . $pageSlug; ?>.php"
                       class="<?php echo isActivePage($pageSlug, $currentPage) ? 'active' : ''; ?>">
                        <?php echo htmlspecialchars($pageData['title']); ?>
                    </a>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endforeach; ?>
    </nav>
</aside>
