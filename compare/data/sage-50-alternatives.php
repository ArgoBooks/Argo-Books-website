<?php
// compare/data/sage-50-alternatives.php
//
// Content for /compare/sage-50-alternatives/. The layout lives in
// compare/compare-page.php; everything that makes this page itself is here.
//
// The FAQ entries feed both the visible accordion and the FAQPage JSON-LD, so
// the two cannot drift apart.

if (!defined('ARGO_TEMPLATE_RENDER')) {
    http_response_code(404);
    exit;
}

// Competitor pricing, also read by compare/mockups/sage-50-alternatives.php.
$argo_yearly  = (int) $pricing['premium_yearly_price'];
$sage_pro     = competitor_price('sage', 'pro');     // monthly equivalent of the annual price, 1 user
$sage_premium = competitor_price('sage', 'premium'); // 2 users
$sage_quantum = competitor_price('sage', 'quantum'); // 5 users
$sage_pro_yr     = number_format(competitor_price('sage', 'pro', 'yearly'));
$sage_premium_yr = number_format(competitor_price('sage', 'premium', 'yearly'));
$sage_quantum_yr = number_format(competitor_price('sage', 'quantum', 'yearly'));
$qbo_easystart = competitor_price('quickbooks', 'easystart');
$qbo_plus      = competitor_price('quickbooks', 'plus');
$qbo_advanced  = competitor_price('quickbooks', 'advanced');
$xero_starter  = competitor_price('xero', 'starter');
$xero_standard = competitor_price('xero', 'standard');
$zoho_standard = competitor_price('zoho-books', 'standard');
$manager_cloud = competitor_price('manager', 'cloud');
$sage_autoentry = competitor_price('sage', 'autoentry'); // 145 (AutoEntry document-capture add-on, 500 credits)

return [
    'competitor' => 'Sage 50',

    'breadcrumb' => 'Sage 50 alternatives',
    'title' => 'Sage 50 Alternatives (2026): QuickBooks, Xero, Zoho & More',
    'meta_description' => 'Sage 50 Pro is $' . $sage_pro_yr . ' CAD a year and Windows only. Compare QuickBooks Online, Xero, Zoho Books, Manager.io, GnuCash and Argo Books, free or $' . $argo_monthly . ' a month.',
    'meta_keywords' => 'Sage 50 alternatives, Sage 50 alternative, alternative to Sage 50, Sage Line 50 alternatives, Sage 50 replacement Canada, Sage 50 alternative Canada, Sage 50 pricing Canada, Sage 50 for Linux, desktop accounting software, cross-platform accounting software',
    'og_title' => 'Sage 50 Alternatives: A Fraction of the Price',
    'og_description' => 'Sage 50 is powerful, expensive and Windows-only. Here are the modern cross-platform alternatives, minus the complexity.',

    'hero_h1' => 'Sage 50 alternatives',
    'hero_subtitle' => 'Sage 50 Pro is $' . $sage_pro_yr . ' CAD a year for one user on Windows. QuickBooks Online, Xero and Zoho Books move you to the cloud, Manager.io and GnuCash stay on your desktop for free, and Argo Books keeps your books on your own computer on Windows, macOS or Linux, free or $' . $argo_monthly . ' a month.',

    'differences_h2' => 'What\'s the difference between Argo Books and Sage 50?',
    'differences_desc' => 'Sage 50 is deep, mature desktop accounting built for established or complex businesses, but it\'s pricey, Windows-only, and has a steep learning curve. Argo Books is a fraction of the cost, modern and simple, cross-platform, with AI built in, for owners who don\'t need Sage\'s depth.',
    'why_h3' => 'What changes when you move from Sage 50 to Argo Books',
    'why_list' => [
        '<strong>Everything in one clean app.</strong> Invoicing, expenses, receipts, inventory, and forecasting together, with no accounting jargon and no double-entry to learn.',
        '<strong>A genuinely free plan.</strong> All the core features forever, no trial and no credit card. Sage 50 has no free plan, only a time-limited trial.',
        '<strong>Modern and cross-platform.</strong> A native desktop app that runs on Windows, macOS, and Linux, with a clean modern interface. Sage 50 is powerful, but it\'s Windows-only and its interface looks and feels its age.',
        '<strong>AI that\'s included, not upsold.</strong> Receipt scanning, bank-statement import, and spreadsheet import are built into Premium at $' . $argo_monthly . '/mo. On Sage 50 that same document capture is a paid add-on, AutoEntry, at about $' . $sage_autoentry . ' CAD/month for 500 credits.',
        '<strong>One predictable price.</strong> Everything in Premium for $' . $argo_monthly . ' CAD/month. No annual lock-in and none of Sage\'s four-figure yearly bills.',
    ],

    // Feature, Argo Free, Argo Premium, Sage 50.
    // 'yes' and 'no' render the tick and cross; any other string is a grey pill.
    'table_argo_sub' => '$' . $argo_monthly . ' CAD/month',
    'table_competitor_sub' => 'Pro: $' . $sage_pro . ' CAD/mo (billed annually)',
    'table_rows' => [
        ['Expense &amp; revenue tracking', 'yes', 'yes', 'yes'],
        ['Financial reports', 'yes', 'yes', 'yes'],
        ['Invoicing &amp; payments', 'yes', 'yes', 'yes'],
        ['Inventory management', 'yes', 'yes', 'yes'],
        ['Desktop app (offline-capable)', 'yes', 'yes', 'yes'],
        ['Runs on Windows, macOS &amp; Linux', 'yes', 'yes', 'no'],
        ['No accounting knowledge required', 'yes', 'yes', 'no'],
        ['AI receipt scanning', 'yes', 'yes', 'no'],
        ['AI spreadsheet import', 'yes', 'yes', 'no'],
        ['Predictive analytics', 'no', 'yes', 'no'],
        ['Biometric login security', 'no', 'yes', 'no'],
        ['Advanced inventory (serial/BOM) &amp; job costing', 'no', 'no', 'yes'],
        ['Payroll', 'no', 'Premium with payroll', 'yes'],
    ],

    'pros_cons_h2' => 'Argo Books vs Sage 50: pros &amp; cons',
    'argo_pros' => [
        '<strong>Free forever plan</strong> with every core feature, no trial and no credit card',
        '<strong>One flat price</strong>, Premium is $' . $argo_monthly . ' CAD/month vs Sage from around $' . $sage_pro . '/month (billed yearly)',
        '<strong>Modern and simple</strong>, built for business owners with no accounting degree required',
        '<strong>Truly cross-platform</strong>, runs on Windows, macOS, and Linux from one app',
        '<strong>AI built in</strong>: receipt scanning, spreadsheet import, and predictive analytics included',
    ],
    'argo_cons' => [
        'Not as deep as Sage for complex accounting: no job or project costing',
        'No serial-number or bill-of-materials inventory for advanced stock control',
        'No departmental accounting',
    ],
    'competitor_cons' => [
        '<strong>Expensive</strong>: from $' . $sage_pro_yr . ' a year for one user up to $' . $sage_quantum_yr . ' a year for Quantum, with a one-year commitment',
        '<strong>Windows-only</strong>, so Mac and Linux users are left out',
        '<strong>Steep learning curve and a dated interface</strong>: dense menus and toolbars that feel a decade or two behind, built for accountants rather than owners',
        '<strong>No free plan</strong>, only a time-limited trial',
        '<strong>Document capture costs extra</strong>: receipt and statement capture (AutoEntry) is a usage-based add-on at about $' . $sage_autoentry . ' CAD/month for 500 credits, and there\'s no predictive analytics',
    ],
    'competitor_pros' => [
        'Extremely deep, mature accounting that scales to complex businesses',
        'Advanced inventory with serial numbers, bill of materials, and multiple locations',
        'Job and project costing, departmental accounting, and payroll add-ons',
    ],

    'key_h2' => 'Desktop accounting without Sage 50\'s price or learning curve',
    'key_desc' => 'Both tools are desktop accounting apps, but they focus on different things. Sage 50 shines at deep, complex accounting for established businesses. Argo Books focuses on being simple, affordable, and cross-platform.',
    'key_cards' => [
        ['icon' => 'dollar', 'h3' => 'A fraction of the cost', 'p' => 'Sage 50 runs from $' . $sage_pro_yr . ' a year up to $' . $sage_quantum_yr . ' a year, with a one-year commitment. Argo Books has a free version with core features, and Premium is just $' . $argo_monthly . ' CAD/month.'],
        ['icon' => 'bolt', 'h3' => 'Modern &amp; cross-platform', 'p' => 'Sage 50 is powerful but Windows-only with a steep learning curve. Argo Books is the opposite: so simple that anyone can keep their own books from day one, with no training and no accounting background, on Windows, macOS, or Linux.'],
        ['icon' => 'map-pin', 'h3' => 'Made in Canada', 'p' => 'Built in Saskatchewan for Canadian small businesses, with pricing in CAD.'],
    ],

    'honest' => [
        'Sage 50 is deep, mature desktop accounting: advanced inventory, job costing, departmental accounting, and payroll. If you run an established or complex business that genuinely needs that depth, Sage 50 is a powerful tool.',
        'But if you\'re a small business that wants clean, simple books without the four-figure yearly bill, the steep learning curve, or the Windows-only limits, and you\'d like AI and a free plan, Argo Books is built for you.',
    ],


    // Ordered; labels come from argo_compare_index() in compare/compare-lib.php.
    'related' => [
        'argo-books-vs-quickbooks',
        'argo-books-vs-wave',
        'argo-books-vs-freshbooks',
        'argo-books-vs-xero',
        'zipbooks-alternatives',
        'odoo-accounting-alternatives',
        'honeybook-alternatives',
    ],

    'faqs' => [
        ['q_html' => 'What are the best Sage 50 alternatives?', 'a_html' => '<p>The main alternatives, with regular monthly prices in CAD:</p>
                            <ul>
                            <li><strong>QuickBooks Online:</strong> EasyStart $' . $qbo_easystart . ', Plus $' . $qbo_plus . ', Advanced $' . $qbo_advanced . '. Cloud, with live bank feeds and the most accountants who know it.</li>
                            <li><strong>Xero:</strong> Starter $' . $xero_starter . ' (20 invoices a month), Standard $' . $xero_standard . '. Cloud, with strong bank feeds.</li>
                            <li><strong>Zoho Books:</strong> free under $50,000 revenue a year, Standard $' . $zoho_standard . ' billed yearly. Cloud.</li>
                            <li><strong>Manager.io:</strong> the desktop edition is free on Windows, macOS and Linux; the cloud edition is about $' . $manager_cloud . '. Double-entry, like Sage.</li>
                            <li><strong>GnuCash:</strong> free and open source on Windows, macOS and Linux. Double-entry, aimed at people who know accounting.</li>
                            <li><strong>Argo Books:</strong> free, or $' . $argo_monthly . ' for Premium. A desktop app on Windows, macOS and Linux that needs no accounting knowledge.</li>
                            </ul>
                            <p>If you want to stay on the desktop like Sage 50, look at Argo Books, Manager.io and GnuCash. If you are happy to move to the cloud, QuickBooks Online and Xero are the closest in depth. Sage also sells its own cloud product, Sage Accounting, which is lighter than Sage 50.</p>'],
        ['q_html' => 'How much does Sage 50 cost in Canada?', 'a_html' => '<p>Sage 50 is sold as a subscription with a one-year commitment. In Canadian dollars:</p>
                            <ul>
                            <li><strong>Pro Accounting:</strong> $' . $sage_pro_yr . ' a year for one user, about $' . $sage_pro . ' a month.</li>
                            <li><strong>Premium Accounting:</strong> $' . $sage_premium_yr . ' a year for two users, about $' . $sage_premium . ' a month.</li>
                            <li><strong>Quantum Accounting:</strong> from $' . $sage_quantum_yr . ' a year for five users, about $' . $sage_quantum . ' a month.</li>
                            </ul>
                            <p>Paying month by month on the same 12-month term costs more. There is no free plan, only a trial. Argo Books has a free plan, and Premium is <strong>$' . $argo_monthly . ' CAD a month</strong> (or $' . $argo_yearly . ' a year).</p>'],
        ['q_html' => 'What is a good Sage 50 replacement in Canada?', 'a_html' => '<p>QuickBooks Online, Xero and Zoho Books all sell Canadian editions with GST/HST tracking and prices in CAD, so any of them can replace Sage 50 if you are ready to move to the cloud.</p>
                            <p>If the reason you chose Sage 50 was a desktop app with your books on your own computer, Argo Books is the Canadian option that keeps that. It is built in Saskatchewan, tracks GST/HST, and is priced in CAD. Our guide to <a href="../../free-accounting-software-canada/">free accounting software in Canada</a> covers the free options in more detail.</p>'],
        ['q_html' => 'What about a Sage 50 alternative for a growing business?', 'a_html' => '<p>If you are growing past one or two people, the questions are how many users you need, whether you need job costing or departments, and whether your accountant wants to log in. QuickBooks Online Plus and Advanced, and Xero Standard and Premium, handle several users and accountant access well.</p>
                            <p>Argo Books is built for owners who do their own books. It is a better fit if you are a small business that found Sage 50 more than you needed, and a worse fit if you need Sage\'s job costing, departmental accounting or serial-number inventory.</p>'],
        ['q_html' => 'Is Sage Line 50 the same as Sage 50?', 'a_html' => '<p>Sage Line 50 is the old UK name for what Sage now calls Sage 50 Accounts. The Canadian Sage 50, which grew out of Simply Accounting, is a separate product with its own Canadian tax features. Both are Windows desktop programs sold on yearly subscriptions, so the same alternatives apply.</p>'],
        ['q_html' => 'Is there Linux accounting software compatible with Sage 50?', 'a_html' => '<p>Sage 50 itself is Windows only, and no Linux program opens a Sage 50 company file directly. What you can do is export your lists and reports from Sage 50 to CSV or Excel and bring them into an app that runs on Linux.</p>
                            <p>Argo Books, GnuCash and Manager.io all run natively on Linux. Argo Books\' AI spreadsheet import works out which column is which, so a Sage 50 export can be brought in without mapping every field by hand. See our guide to <a href="../../accounting-software-for-linux/">accounting software for Linux</a>.</p>'],
        ['q_html' => 'Is Argo Books really free?', 'a_html' => '<p>Yes. Argo Books has a free tier you can use forever, with no credit card, no trial period, and no strings attached. The Free plan includes all core features, ' . (int) $pricing['free_invoice_monthly_limit'] . ' invoices per month, and AI receipt scanning.</p>
                            <p>Sage 50 has no free plan, only a time-limited trial before paid plans that start at $' . $sage_pro_yr . ' CAD a year.</p>'],
        ['q_html' => 'Is Argo Books as powerful as Sage 50?', 'a_html' => '<p>It depends on what you need. Sage 50 is deeper for complex accounting: advanced inventory with serial numbers and bill of materials, job and project costing, departmental accounting, and payroll add-ons.</p>
                            <p>Argo Books is deliberately simpler. For most owners who want clean books, invoicing, expenses, inventory, and reports without an accounting degree, Argo Books does the job at a fraction of the price. If you run a large or complex operation that needs Sage\'s depth, Sage 50 may be the better fit.</p>'],
        ['q_html' => 'What platforms does Argo Books run on?', 'a_html' => '<p>Argo Books runs natively on <strong>Windows</strong>, <strong>macOS</strong> and <strong>Linux</strong>. Because it\'s a desktop app, it\'s fast and responsive, and it works offline.</p>
                            <p>Sage 50 is also a desktop app, but it\'s Windows only, so Mac and Linux users need another option.</p>'],
    ],

    'cta_h2' => 'Ready to try a simpler alternative?',
    'cta_p' => 'Download Argo Books for free and see the difference for yourself.',
];
