<?php
require_once __DIR__ . '/../resources/icons.php';
require_once __DIR__ . '/../partials/fonts.php';
require_once __DIR__ . '/../shared/currencies.php';
require_once __DIR__ . '/../api/feeds/lib/switch.php';
require_once __DIR__ . '/../salla/lib/switch.php';
$pageTitle = 'Documentation & User Guide';
$pageDescription = 'Complete Argo Books documentation and user guide. Learn installation, expense and revenue tracking, invoicing, payroll, analytics, imports and exports, and security settings.';
$currentPage = 'index';
$isDocsLanding = true;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="author" content="Argo">

    <!-- SEO Meta Tags -->
    <meta name="description" content="<?php echo htmlspecialchars($pageDescription); ?>">
    <meta name="keywords" content="argo books documentation, argo books tutorial, business software guide, user manual">

    <!-- Open Graph Meta Tags -->
    <meta property="og:title" content="<?php echo htmlspecialchars($pageTitle); ?> - Argo Books">
    <meta property="og:description" content="<?php echo htmlspecialchars($pageDescription); ?>">
    <meta property="og:url" content="https://argorobots.com/documentation/">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Argo Books">
    <meta property="og:locale" content="en_CA">

    <!-- Twitter Meta Tags -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?php echo htmlspecialchars($pageTitle); ?> - Argo Books">
    <meta name="twitter:description" content="<?php echo htmlspecialchars($pageDescription); ?>">
    <meta property="og:image" content="https://argorobots.com/resources/images/og/og-home.png">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="twitter:image" content="https://argorobots.com/resources/images/og/og-home.png">

    <!-- Canonical URL -->
    <link rel="canonical" href="https://argorobots.com/documentation/">

    <link rel="shortcut icon" type="image/x-icon" href="../resources/images/argo-logo/argo-icon.ico">
    <title><?php echo htmlspecialchars($pageTitle); ?> - Argo Books</title>

    <script src="../resources/scripts/main.js"></script>
    <script src="../resources/scripts/ScrollToCenter.js"></script>
    <script src="../resources/scripts/levenshtein.js"></script>
    <script src="../resources/scripts/site-search.js"></script>
    <script src="search.js"></script>

    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="../resources/styles/site-search.css">
    <link rel="stylesheet" href="../resources/styles/custom-colors.css">
    <link rel="stylesheet" href="../resources/styles/link.css">
    <link rel="stylesheet" href="../resources/styles/button.css">
    <link rel="stylesheet" href="../resources/header/style.css">
    <link rel="stylesheet" href="../resources/footer/style.css">
    <!-- Brand typefaces (Fraunces display + IBM Plex Sans body), matched to the rest of the site -->
    <?= argo_font_links('default', '    ') ?>
    <link rel="stylesheet" href="../resources/styles/typography.css">
</head>

<body class="docs-landing">
    <header>
        <?php include __DIR__ . '/../resources/header/header.php'; ?>
    </header>
    <main>

    <!-- Hero Section -->
    <section class="hero">
        <div class="hero-content">
            <h1>How can we help you?</h1>
            <p class="hero-subtitle">Setup guides, feature walkthroughs, and reference tables for Argo Books</p>

            <!-- Search Bar -->
            <div class="hero-search">
                <div class="search-input-wrapper">
                    <?= svg_icon('search', 20, 'search-icon') ?>
                    <input type="text" id="docSearchInput" placeholder="Search for topics, features, tutorials..." aria-label="Search documentation">
                    <kbd class="search-shortcut">Ctrl+K</kbd>
                </div>
                <div id="searchResults" class="search-results"></div>
            </div>

            <!-- Quick Links -->
            <nav class="quick-links" aria-label="Quick links">
                <a href="pages/getting-started/quick-start.php" class="quick-link">
                    <?= svg_icon('bolt', 18) ?>
                    Quick Start
                </a>
                <a href="../downloads/" class="quick-link">
                    <?= svg_icon('download', 18) ?>
                    Download
                </a>
                <a href="../contact-us/" class="quick-link">
                    <?= svg_icon('chat', 18) ?>
                    Contact Support
                </a>
            </nav>
        </div>
    </section>

    <!-- Main Content -->
    <div class="docs-main">
        <!-- Getting Started Section -->
        <section class="docs-category" data-category="getting-started">
            <div class="category-header">
                <div class="category-icon getting-started">
                    <?= svg_icon('play-circle', 24) ?>
                </div>
                <div class="category-info">
                    <h2>Getting Started</h2>
                    <p>Install and set up Argo Books</p>
                </div>
            </div>
            <div class="category-cards">
                <a href="pages/getting-started/system-requirements.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('monitor', 20) ?>
                    </div>
                    <h3>System Requirements</h3>
                    <p>Windows, macOS, and Linux requirements</p>
                </a>
                <a href="pages/getting-started/installation.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('download', 20) ?>
                    </div>
                    <h3>Installation Guide</h3>
                    <p>Download and install on your computer</p>
                </a>
                <a href="pages/getting-started/quick-start.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('bolt', 20) ?>
                    </div>
                    <h3>Quick Start Tutorial</h3>
                    <p>Get up and running in minutes</p>
                </a>
                <a href="pages/getting-started/version-comparison.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('clipboard-check', 20) ?>
                    </div>
                    <h3>Free vs. Paid Version</h3>
                    <p>Compare what each plan includes</p>
                </a>
                <a href="pages/getting-started/redeem-license-key.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('key', 20) ?>
                    </div>
                    <h3>Redeem a License Key</h3>
                    <p>Activate Premium with your license key</p>
                </a>
            </div>
        </section>

        <!-- Core Features Section -->
        <section class="docs-category" data-category="features">
            <div class="category-header">
                <div class="category-icon features">
                    <?= svg_icon('grid', 24) ?>
                </div>
                <div class="category-info">
                    <h2>Core Features</h2>
                    <p>How each part of Argo Books works</p>
                </div>
            </div>
            <div class="category-cards">
                <a href="pages/features/dashboard.php" class="doc-card">
                    <div class="card-icon">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="3" y="3" width="7" height="7"></rect>
                            <rect x="14" y="3" width="7" height="7"></rect>
                            <rect x="14" y="14" width="7" height="7"></rect>
                            <rect x="3" y="14" width="7" height="7"></rect>
                        </svg>
                    </div>
                    <h3>Dashboard</h3>
                    <p>Business overview and key metrics</p>
                </a>
                <a href="pages/features/analytics.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('analytics', 20) ?>
                    </div>
                    <h3>Analytics</h3>
                    <p>Interactive charts and business insights</p>
                </a>
                <a href="pages/features/predictive-analytics.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('analytics', 20) ?>
                    </div>
                    <h3>Predictive Analytics</h3>
                    <p>ML-powered forecasting and insights</p>
                </a>
                <a href="pages/features/report-generator.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('pie-chart', 20) ?>
                    </div>
                    <h3>Report Generator</h3>
                    <p>Create charts, tables, and analytics</p>
                </a>
                <a href="pages/features/sales-tracking.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('bar-chart', 20) ?>
                    </div>
                    <h3>Expense/Revenue Tracking</h3>
                    <p>Track all business transactions</p>
                </a>
                <a href="pages/features/owner-money.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('dollar', 20) ?>
                    </div>
                    <h3>Owner Money</h3>
                    <p>Record money you put in or take out of the business</p>
                </a>
                <a href="pages/features/loans.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('credit-card', 20) ?>
                    </div>
                    <h3>Loans</h3>
                    <p>Track what you owe and split payments into interest and principal</p>
                </a>
                <a href="pages/features/sales-tax.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('receipt-scan', 20) ?>
                    </div>
                    <h3>Sales Tax</h3>
                    <p>See what you owe each period and record your returns</p>
                </a>
                <a href="pages/features/tax-codes.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('tag', 20) ?>
                    </div>
                    <h3>Tax Codes</h3>
                    <p>The taxes on each sale, purchase and invoice line</p>
                </a>
                <a href="pages/features/tax-registrations.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('flag', 20) ?>
                    </div>
                    <h3>Tax Registrations</h3>
                    <p>The agencies you file with and how often</p>
                </a>
                <a href="pages/features/simplified-tax-schemes.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('pie-chart', 20) ?>
                    </div>
                    <h3>Simplified Tax Schemes</h3>
                    <p>Quick Method, Flat Rate Scheme and cash basis</p>
                </a>
                <a href="pages/features/reverse-charge-and-partly-claimable.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('refresh', 20) ?>
                    </div>
                    <h3>Reverse Charge &amp; Partly Claimable</h3>
                    <p>Meals, entertainment and services from abroad</p>
                </a>
                <a href="pages/features/prices-include-tax.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('receipt', 20) ?>
                    </div>
                    <h3>Prices That Include Tax</h3>
                    <p>Work out the tax inside a price</p>
                </a>
                <a href="pages/features/payment-portal.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('dollar', 20) ?>
                    </div>
                    <h3>Payment Portal</h3>
                    <p>Connect Stripe or Square so customers can pay and answer online</p>
                </a>
                <a href="pages/features/quotes.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('document-lines', 20) ?>
                    </div>
                    <h3>Quotes</h3>
                    <p>Price work up front, then turn it into an invoice</p>
                </a>
                <a href="pages/features/invoicing.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('document', 20) ?>
                    </div>
                    <h3>Invoicing & Payments</h3>
                    <p>Create invoices, accept payments</p>
                </a>
                <a href="pages/features/payroll.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('users', 20) ?>
                    </div>
                    <h3>Payroll</h3>
                    <p>Run payroll in Canada, the US, India, Ireland, Singapore or South Africa and post net pay to your books</p>
                </a>
                <a href="pages/features/payroll-year-end.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('clipboard-check', 20) ?>
                    </div>
                    <h3>Payroll Year-End</h3>
                    <p>T4s and RL-1 in Canada, W-2s and quarterly returns in the US</p>
                </a>
                <a href="pages/features/contractor-slips.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('clipboard-check', 20) ?>
                    </div>
                    <h3>Contractor Slips</h3>
                    <p>T4A and 1099-NEC slips, and Australia's taxable payments report</p>
                </a>
                <a href="pages/features/tax-return-summary.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('clipboard-check', 20) ?>
                    </div>
                    <h3>Tax Return Summary</h3>
                    <p>Your year on the lines of your self-employment tax form</p>
                </a>
                <a href="pages/features/mileage-log.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('map-pin', 20) ?>
                    </div>
                    <h3>Mileage Log</h3>
                    <p>Log business trips and work out your vehicle business use</p>
                </a>
                <a href="pages/features/bank-statement-import.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('document-download', 20) ?>
                    </div>
                    <h3>Bank Statement Import</h3>
                    <p>Turn a bank statement into categorized transactions</p>
                </a>
                <a href="pages/features/bank-matching.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('credit-card', 20) ?>
                    </div>
                    <h3>Bank Matching</h3>
                    <p>Match a bank statement to your books</p>
                </a>
                <a href="pages/features/rental.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('calendar', 20) ?>
                    </div>
                    <h3>Rental Management</h3>
                    <p>Bookings and availability calendar</p>
                </a>
                <a href="pages/features/customers.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('users', 20) ?>
                    </div>
                    <h3>Customer Management</h3>
                    <p>Track profiles and expense history</p>
                </a>
                <a href="pages/features/product-management.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('shopping-bag', 20) ?>
                    </div>
                    <h3>Product Management</h3>
                    <p>Organize categories and inventory</p>
                </a>
                <a href="pages/features/suppliers.php" class="doc-card">
                    <div class="card-icon">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path>
                            <circle cx="9" cy="7" r="4"></circle>
                            <path d="M22 21v-2a4 4 0 0 0-3-3.87"></path>
                            <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                        </svg>
                    </div>
                    <h3>Supplier Management</h3>
                    <p>Manage vendors and purchase sources</p>
                </a>
                <a href="pages/features/assets.php" class="doc-card">
                    <div class="card-icon">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18Z"></path>
                            <path d="M6 12H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2"></path>
                            <path d="M18 9h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2"></path>
                            <path d="M10 6h4"></path>
                            <path d="M10 10h4"></path>
                            <path d="M10 14h4"></path>
                            <path d="M10 18h4"></path>
                        </svg>
                    </div>
                    <h3>Fixed Assets</h3>
                    <p>Depreciate buildings, vehicles and equipment</p>
                </a>
                <a href="pages/features/inventory.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('package', 20) ?>
                    </div>
                    <h3>Inventory Management</h3>
                    <p>Track stock levels and reorder points</p>
                </a>
                <a href="pages/features/purchase-orders.php" class="doc-card">
                    <div class="card-icon">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                            <polyline points="14 2 14 8 20 8"></polyline>
                            <path d="M12 18v-6"></path>
                            <path d="M9 15l3-3 3 3"></path>
                        </svg>
                    </div>
                    <h3>Purchase Orders</h3>
                    <p>Track orders placed with suppliers</p>
                </a>
                <a href="pages/features/returns.php" class="doc-card">
                    <div class="card-icon">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="1 4 1 10 7 10"></polyline>
                            <path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"></path>
                        </svg>
                    </div>
                    <h3>Returns</h3>
                    <p>Process and track product returns</p>
                </a>
                <a href="pages/features/lost-damaged.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('alert-triangle', 20) ?>
                    </div>
                    <h3>Lost &amp; Damaged Inventory</h3>
                    <p>Record lost, stolen or damaged stock</p>
                </a>
                <a href="pages/features/receipts.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('document', 20) ?>
                    </div>
                    <h3>Receipt Management</h3>
                    <p>Attach and manage digital receipts</p>
                </a>
                <a href="pages/features/receipt-scanning.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('receipt-scan', 20) ?>
                    </div>
                    <h3>Receipt Scanning</h3>
                    <p>Extract data from receipts with AI</p>
                </a>
                <a href="pages/features/spreadsheet-import.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('document-plus', 20) ?>
                    </div>
                    <h3>Spreadsheet Import</h3>
                    <p>Import from any Excel or CSV file with AI</p>
                </a>
                <a href="pages/features/quickbooks-import.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('document-download', 20) ?>
                    </div>
                    <h3>Import from QuickBooks</h3>
                    <p>Move your books over from QuickBooks Online or Desktop</p>
                </a>
                <a href="pages/features/spreadsheet-export.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('document-upload', 20) ?>
                    </div>
                    <h3>Spreadsheet Export</h3>
                    <p>Export data to Excel for backup</p>
                </a>
                <a href="pages/features/send-to-accountant.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('mail', 20) ?>
                    </div>
                    <h3>Send to Accountant</h3>
                    <p>A year of books as one package, saved or emailed</p>
                </a>
            </div>
        </section>

        <!-- Integrations Section -->
        <section class="docs-category" data-category="integrations">
            <div class="category-header">
                <div class="category-icon integrations">
                    <?= svg_icon('credit-card', 24) ?>
                </div>
                <div class="category-info">
                    <h2>Integrations</h2>
                    <p>Bring the tools you already use into your books</p>
                </div>
            </div>
            <div class="category-cards">
                <a href="pages/integrations/stripe-integration.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('credit-card', 20) ?>
                    </div>
                    <h3>Stripe Integration</h3>
                    <p>Import your Stripe revenue, fees, tax, and customers</p>
                </a>
                <a href="pages/integrations/shopify-integration.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('shopping-bag', 20) ?>
                    </div>
                    <h3>Shopify Integration</h3>
                    <p>Bring your Shopify orders, refunds, fees, and payouts into your books</p>
                </a>
                <?php if (salla_enabled()): ?>
                <a href="pages/integrations/salla-integration.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('shopping-bag', 20) ?>
                    </div>
                    <h3>Salla Integration</h3>
                    <p>Bring your Salla orders, refunds, and fees into your books</p>
                </a>
                <?php endif; ?>
                <?php if (feeds_enabled()): ?>
                <a href="pages/integrations/square-integration.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('credit-card', 20) ?>
                    </div>
                    <h3>Square Integration</h3>
                    <p>Bring each day's Square sales, tips, refunds, and card fees into your books</p>
                </a>
                <a href="pages/integrations/wise-integration.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('credit-card', 20) ?>
                    </div>
                    <h3>Wise Integration</h3>
                    <p>Import your Wise statements, one account for each currency</p>
                </a>
                <a href="pages/integrations/qonto-integration.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('credit-card', 20) ?>
                    </div>
                    <h3>Qonto Integration</h3>
                    <p>Bring your Qonto transactions and receipts into bank matching</p>
                </a>
                <?php endif; ?>
            </div>
        </section>

        <!-- Developer API Section -->
        <section class="docs-category" data-category="api">
            <div class="category-header">
                <div class="category-icon api">
                    <?= svg_icon('bolt', 24) ?>
                </div>
                <div class="category-info">
                    <h2>Developer API</h2>
                    <p>Send data into your books from your own systems</p>
                </div>
            </div>
            <div class="category-cards">
                <a href="pages/api/overview.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('book-open', 20) ?>
                    </div>
                    <h3>Overview</h3>
                    <p>What the API is for and the conventions it follows</p>
                </a>
                <a href="pages/api/authentication.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('key', 20) ?>
                    </div>
                    <h3>Authentication</h3>
                    <p>Keys, scopes, and keeping them safe</p>
                </a>
                <a href="pages/api/resources.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('database', 20) ?>
                    </div>
                    <h3>Resources</h3>
                    <p>Every object and field the API accepts</p>
                </a>
                <a href="pages/api/imports.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('clipboard-check', 20) ?>
                    </div>
                    <h3>Imports</h3>
                    <p>How your data reaches the books, and when</p>
                </a>
                <a href="pages/api/webhooks.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('bell', 20) ?>
                    </div>
                    <h3>Webhooks</h3>
                    <p>Signed callbacks when an owner acts on what you sent</p>
                </a>
                <a href="pages/api/errors.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('alert-circle', 20) ?>
                    </div>
                    <h3>Errors</h3>
                    <p>Every error code, its cause, and what to do</p>
                </a>
            </div>
        </section>

        <!-- Reference Section -->
        <section class="docs-category" data-category="reference">
            <div class="category-header">
                <div class="category-icon reference">
                    <?= svg_icon('book-question', 24) ?>
                </div>
                <div class="category-info">
                    <h2>Reference</h2>
                    <p>Detailed tables and specifications</p>
                </div>
            </div>
            <div class="category-cards">
                <a href="pages/reference/how-numbers-are-calculated.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('bar-chart', 20) ?>
                    </div>
                    <h3>How Numbers Are Calculated</h3>
                    <p>Revenue, profit, tax, refunds explained</p>
                </a>
                <a href="pages/reference/supported-currencies.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('dollar', 20) ?>
                    </div>
                    <h3>Supported Currencies</h3>
                    <p><?= count(argo_currencies_all()) ?> currencies available</p>
                </a>
                <a href="pages/reference/supported-countries.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('globe', 20) ?>
                    </div>
                    <h3>Supported Countries</h3>
                    <p>Sales tax, payroll and mileage rates by country</p>
                </a>
                <a href="pages/reference/supported-languages.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('translate', 20) ?>
                    </div>
                    <h3>Supported Languages</h3>
                    <p>54 languages supported</p>
                </a>
                <a href="pages/reference/keyboard_shortcuts.php" class="doc-card">
                    <div class="card-icon">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="2" y="4" width="20" height="16" rx="2"></rect>
                            <path d="M6 8h.01M10 8h.01M14 8h.01M18 8h.01M8 12h.01M12 12h.01M16 12h.01M7 16h10"></path>
                        </svg>
                    </div>
                    <h3>Keyboard Shortcuts</h3>
                    <p>Shortcuts across the app</p>
                </a>
            </div>
        </section>

        <!-- Security Section -->
        <section class="docs-category" data-category="security">
            <div class="category-header">
                <div class="category-icon security">
                    <?= svg_icon('shield-check', 24) ?>
                </div>
                <div class="category-info">
                    <h2>Security</h2>
                    <p>Encryption, passwords, and backups</p>
                </div>
            </div>
            <div class="category-cards">
                <a href="pages/security/encryption.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('lock', 20) ?>
                    </div>
                    <h3>Encryption</h3>
                    <p>AES-256 encryption for your data</p>
                </a>
                <a href="pages/security/password.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('key', 20) ?>
                    </div>
                    <h3>Password Protection</h3>
                    <p>Setup password and biometric login</p>
                </a>
                <a href="pages/security/backups.php" class="doc-card">
                    <div class="card-icon">
                        <?= svg_icon('save', 20) ?>
                    </div>
                    <h3>Regular Backups</h3>
                    <p>Create backups to prevent data loss</p>
                </a>
            </div>
        </section>
    </div>
    <!-- Help Banner -->
    <section class="help-banner">
        <div class="help-content">
            <div class="help-icon">
                <?= svg_icon('help-circle', 32) ?>
            </div>
            <div class="help-text">
                <h3>Still have questions?</h3>
                <p>Send a message and I'll get back to you</p>
            </div>
            <a href="../contact-us/" class="help-button">Contact Support</a>
        </div>
    </section>

    </main>

    <footer class="footer">
        <?php include __DIR__ . '/../resources/footer/footer.php'; ?>
    </footer>

    <script>
        if (/Mac/.test(navigator.userAgentData?.platform || navigator.platform)) {
            document.querySelector('.hero-search .search-shortcut').textContent = '⌘K';
        }

        // Keyboard shortcut for search
        document.addEventListener('keydown', (e) => {
            if ((e.ctrlKey || e.metaKey) && e.key === 'k') {
                e.preventDefault();
                document.getElementById('docSearchInput').focus();
            }
        });
    </script>
</body>

</html>
