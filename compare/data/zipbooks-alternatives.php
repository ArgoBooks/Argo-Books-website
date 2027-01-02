<?php
// compare/data/zipbooks-alternatives.php
//
// Content for /compare/zipbooks-alternatives/. The layout lives in
// compare/compare-page.php; everything that makes this page itself is here.
//
// The FAQ entries feed both the visible accordion and the FAQPage JSON-LD, so
// the two cannot drift apart.

if (!defined('ARGO_TEMPLATE_RENDER')) {
    http_response_code(404);
    exit;
}

// Competitor pricing, also read by compare/mockups/zipbooks-alternatives.php.
$zb_smarter         = competitor_price('zipbooks', 'smarter');
$zb_sophisticated   = competitor_price('zipbooks', 'sophisticated');
$zb_smarter_usd     = get_competitors()['zipbooks']['plans']['smarter']['usd_monthly'];
$zb_soph_usd        = get_competitors()['zipbooks']['plans']['sophisticated']['usd_monthly'];

// The other alternatives the FAQ names.
$wave_pro       = competitor_price('wave', 'pro');
$zoho_standard  = competitor_price('zoho-books', 'standard');
$qbo_easystart  = competitor_price('quickbooks', 'easystart');
$fb_lite        = competitor_price('freshbooks', 'lite');
$fb_lite_limit  = get_competitors()['freshbooks']['plans']['lite']['client_limit'];
$argo_bank_imports = (int) $pricing['bank_import_monthly_limit'];

return [
    'competitor' => 'ZipBooks',

    'breadcrumb' => 'ZipBooks alternatives',
    'title' => 'ZipBooks Alternatives (2026): Wave, Zoho, FreshBooks & More',
    'meta_description' => 'ZipBooks alternatives with CAD prices: Wave, Zoho Books, QuickBooks, FreshBooks and Argo Books. Plus what ZipBooks integrates with and what it costs.',
    'meta_keywords' => 'ZipBooks alternatives, ZipBooks alternative, ZipBooks integrations, ZipBooks pricing, ZipBooks Canada, ZipBooks vs Wave, free accounting software, small business accounting software',
    'og_title' => 'ZipBooks alternatives, with prices in CAD',
    'og_description' => 'Comparing ZipBooks with Wave, Zoho Books, QuickBooks Online, FreshBooks and Argo Books on free plans, price and what each one connects to.',

    'hero_h1' => 'ZipBooks alternatives',
    'hero_subtitle' => 'ZipBooks is free to start, and Smarter is about $' . $zb_smarter . ' CAD a month. Wave, Zoho Books, QuickBooks Online and FreshBooks are the usual alternatives, and Argo Books keeps your books on your own computer, free or $' . $argo_monthly . ' a month.',

    'differences_h2' => 'What\'s the difference between Argo Books and ZipBooks?',
    'differences_desc' => 'Both are simple, and both are free to start. The difference is where your data lives, what\'s built in, and what you pay to unlock more. ZipBooks runs in your browser and connects to your bank; Argo Books runs on your computer, works offline, includes AI receipt scanning, and costs less to upgrade.',
    'why_h3' => 'What changes when you move from ZipBooks to Argo Books',
    'why_list' => [
        '<strong>Everything in one clean app.</strong> Invoicing, expenses, receipts, inventory, and forecasting together, with no accounting jargon and no double-entry to learn.',
        '<strong>A more capable free plan.</strong> Both are free to start, but Argo\'s Free tier adds AI receipt scanning and inventory that ZipBooks\' free plan doesn\'t include.',
        '<strong>Yours, and offline.</strong> A native desktop app for Windows, macOS, and Linux. Your books open instantly and keep working with no internet, and your data stays on your machine. ZipBooks is cloud-only.',
        '<strong>AI that\'s built in.</strong> Receipt scanning, spreadsheet import, and predictive analytics come included, features ZipBooks doesn\'t offer.',
        '<strong>One predictable price.</strong> Everything in Premium for $' . $argo_monthly . ' CAD/month, less than ZipBooks Smarter at about $' . $zb_smarter . ', with no per-client fees.',
    ],

    // Feature, Argo Free, Argo Premium, ZipBooks.
    // 'yes' and 'no' render the tick and cross; any other string is a grey pill.
    'table_argo_sub' => '$' . $argo_monthly . ' CAD/month',
    'table_competitor_sub' => 'Free, or about $' . $zb_smarter . ' CAD/month',
    'table_rows' => [
        ['Expense &amp; revenue tracking', 'yes', 'yes', 'yes'],
        ['Financial reports', 'yes', 'yes', 'yes'],
        ['Invoicing &amp; payments', 'yes', 'yes', 'yes'],
        ['Desktop app (offline-capable)', 'yes', 'yes', 'no'],
        ['No accounting knowledge required', 'yes', 'yes', 'yes'],
        ['Unlimited products', 'yes', 'yes', 'yes'],
        ['Inventory management', 'yes', 'yes', 'no'],
        ['AI receipt scanning', 'yes', 'yes', 'no'],
        ['AI spreadsheet import', 'yes', 'yes', 'no'],
        ['Predictive analytics', 'no', 'yes', 'no'],
        ['Live bank connection', 'no', 'no', 'yes'],
        ['Time tracking', 'no', 'no', 'Paid plans'],
        ['Biometric login security', 'no', 'yes', 'no'],
        ['Local data storage', 'yes', 'yes', 'no'],
    ],

    'pros_cons_h2' => 'Argo Books vs ZipBooks: pros &amp; cons',
    'argo_pros' => [
        '<strong>Free forever plan</strong> with every core feature, no trial and no credit card',
        '<strong>No accounting jargon</strong>, built for business owners rather than accountants',
        '<strong>Works offline</strong> as a native desktop app for Windows, macOS, and Linux, with your data stored locally',
        '<strong>AI built in</strong>: receipt scanning, spreadsheet import, and predictive analytics included',
        '<strong>One flat price</strong>, Premium is $' . $argo_monthly . ' CAD/month, cheaper than ZipBooks Smarter',
    ],
    'argo_cons' => [
        'Desktop-first, so there\'s no browser or mobile-web access the way a cloud tool offers',
        'No live bank connection: you import statement files instead',
        'A newer platform with a smaller ecosystem than longer-established tools',
    ],
    'competitor_cons' => [
        '<strong>Cloud-only</strong>, no offline access, so no internet means no access to your books',
        '<strong>No AI</strong> receipt scanning or spreadsheet import, and no predictive analytics',
        '<strong>No inventory management</strong>, and your data lives on their servers rather than your machine',
        '<strong>No mobile app</strong>: ZipBooks discontinued it and points phone users to its website',
    ],
    'competitor_pros' => [
        'Free Starter plan with unlimited invoices and one live bank connection',
        'Simple and clean, with no accounting knowledge required',
        'Time tracking and team members on the paid plans',
        'Cloud-based and accessible from any browser',
    ],

    'key_h2' => 'What does ZipBooks integrate with?',
    'key_desc' => 'ZipBooks connects to a short list of services: Square, PayPal and Stripe for invoice payments, your bank for daily transaction imports, Gusto for payroll, and Slack. Square, PayPal and Slack work on the free Starter plan; Stripe needs a paid plan, and Starter links one bank account where Smarter links several. Here is how that compares with Argo Books.',
    'key_cards' => [
        ['icon' => 'credit-card', 'h3' => 'Getting paid', 'p' => 'ZipBooks takes card payments through Square or PayPal on every plan, and Stripe on paid plans. Argo Books connects to your own Stripe or Square account on the free plan.'],
        ['icon' => 'bank', 'h3' => 'Bank transactions', 'p' => 'ZipBooks pulls transactions daily from most US and Canadian banks. Argo Books has no live bank feed: you import statement files instead, ' . $argo_bank_imports . ' a month on the free plan.'],
        ['icon' => 'users', 'h3' => 'Payroll', 'p' => 'ZipBooks connects to <a href="../gusto-alternatives/">Gusto</a>, a separate payroll service for US businesses that pays staff by direct deposit and files the payroll taxes for you, so a Canadian employer needs a different provider. Argo Books has payroll built in for Canada and the US on Premium with payroll, with T4s and Quebec or W-2s and state and local taxes, and you file and pay the taxes yourself.'],
    ],

    'honest' => [
        'ZipBooks is a simple, friendly bookkeeping app with a genuinely useful free plan: unlimited invoices and a live bank connection cost nothing, which few free plans offer. If you want your books in a browser and your bank transactions to arrive on their own, that is a real reason to stay.',
        'If you would rather keep your books on your own computer, scan receipts with AI, track stock, or run payroll for Canada or the US in the same app, Argo Books covers those, with Premium at $' . $argo_monthly . ' a month, less than ZipBooks Smarter, and payroll on Premium with payroll at $' . $argo_payroll_monthly . '. It works offline, so you are never locked out of your own data.',
    ],


    // Ordered; labels come from argo_compare_index() in compare/compare-lib.php.
    'related' => [
        'argo-books-vs-quickbooks',
        'argo-books-vs-wave',
        'argo-books-vs-freshbooks',
        'argo-books-vs-xero',
        'zoho-books-alternatives',
    ],

    'faqs' => [
        ['q_html' => 'What are the best ZipBooks alternatives?', 'a_html' => '<p>The main alternatives, with regular monthly prices in CAD:</p>
                            <ul>
                            <li><strong>Wave:</strong> free plan, yes. Pro is $' . $wave_pro . ' and adds automatic bank imports. Best for free invoicing and simple books in a browser.</li>
                            <li><strong>Zoho Books:</strong> free plan, yes, for businesses under $50,000 in revenue a year with one user. Standard is $' . $zoho_standard . ' billed yearly. Best if you want room to grow inside one company\'s apps.</li>
                            <li><strong>QuickBooks Online:</strong> no free plan. EasyStart is $' . $qbo_easystart . '. Best if your accountant already works in QuickBooks.</li>
                            <li><strong>FreshBooks:</strong> no free plan, 30-day trial. Lite is $' . $fb_lite . ' for up to ' . $fb_lite_limit . ' billable clients. Best for service businesses that bill their time.</li>
                            <li><strong>Argo Books:</strong> free plan, yes. Premium is $' . $argo_monthly . '. Best if you want your books on your own computer, with AI receipt scanning and inventory, on Windows, macOS or Linux.</li>
                            </ul>
                            <p>If a live bank connection on a free plan is what you use most in ZipBooks, Wave and Zoho Books start charging for that, so check which plan you would need. Our guide to <a href="../../wave-accounting-alternatives/">Wave alternatives</a> compares the free options in more depth.</p>'],
        ['q_html' => 'How much does ZipBooks cost?', 'a_html' => '<p>ZipBooks has a free plan and two paid plans. It is a US company and its pricing page shows dollar amounts without naming a currency, so the CAD figures here are converted from US dollars:</p>
                            <ul>
                            <li><strong>Starter:</strong> free, with unlimited invoices, one bank connection and card payments through Square or PayPal.</li>
                            <li><strong>Smarter:</strong> US$' . $zb_smarter_usd . ' a month, about $' . $zb_smarter . ' CAD. Adds recurring invoices, payment reminders, several bank connections, time tracking and up to 5 team members.</li>
                            <li><strong>Sophisticated:</strong> US$' . $zb_soph_usd . ' a month, about $' . $zb_sophisticated . ' CAD. Adds tagging, account reconciliation, document sharing and unlimited users.</li>
                            </ul>
                            <p>Argo Books Premium is <strong>$' . $argo_monthly . ' CAD a month</strong>, and its free plan includes AI receipt scanning and inventory.</p>'],
        ['q_html' => 'Does ZipBooks work in Canada?', 'a_html' => '<p>Yes. ZipBooks says it supports Canadian businesses, connects to most Canadian banks, and lets you set Canadian dollars as your default currency. Some of its features are built around US bookkeeping, such as 1099 tracking, and its payroll connection, Gusto, is designed for US businesses.</p>
                            <p>Argo Books is built in Saskatchewan, prices in CAD, and includes Canadian payroll on Premium with payroll.</p>'],
        ['q_html' => 'Is Argo Books really free?', 'a_html' => '<p>Yes. Argo Books has a free tier you can use forever, with no credit card, no trial period, and no strings attached. The Free plan includes all core features, ' . (int) $pricing['free_invoice_monthly_limit'] . ' invoices per month, and AI receipt scanning.</p>
                            <p>ZipBooks also has a free tier with unlimited invoices and one bank connection, but no AI receipt scanning, no inventory management, and no offline access.</p>'],
        ['q_html' => 'Does Argo Books work offline?', 'a_html' => '<p>Yes. Argo Books is a desktop application that runs natively on your computer, so it works even without an internet connection. Your data is stored locally with AES-256 encryption, giving you full control and privacy.</p>
                            <p>ZipBooks is cloud-only and requires an internet connection to access your data.</p>'],
        ['q_html' => 'How is Argo Books different from ZipBooks?', 'a_html' => '<p>Both are simple, non-accountant-friendly tools with free tiers. Argo Books\' key advantages are local data storage for privacy, offline access, AI receipt scanning, predictive analytics, and inventory management, all at a lower premium price.</p>
                            <p>ZipBooks is cloud-based, with live bank connections and time tracking, and suits freelancers who bill by the hour.</p>'],
        ['q_html' => 'What platforms does Argo Books run on?', 'a_html' => '<p>Argo Books runs natively on <strong>Windows</strong>, <strong>macOS</strong> and <strong>Linux</strong>. Because it\'s a desktop app, it\'s fast and responsive, with no browser tabs and no loading spinners.</p>
                            <p>ZipBooks is web-based and runs in any browser, including on a phone.</p>'],
    ],

    'cta_h2' => 'Ready to try a more capable free option?',
    'cta_p' => 'Download Argo Books for free and see the difference for yourself.',
];
