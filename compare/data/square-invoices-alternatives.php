<?php
// compare/data/square-invoices-alternatives.php
//
// Content for /compare/square-invoices-alternatives/. The layout lives in
// compare/compare-page.php; everything that makes this page itself is here.
//
// The FAQ entries feed both the visible accordion and the FAQPage JSON-LD, so
// the two cannot drift apart.

if (!defined('ARGO_TEMPLATE_RENDER')) {
    http_response_code(404);
    exit;
}

// Competitor pricing, also read by compare/mockups/square-invoices-alternatives.php.
$sq_plus     = competitor_price('square-invoices', 'plus');
$sq_card_fee = get_competitors()['square-invoices']['plans']['free']['card_fee'];

// The other alternatives the FAQ names.
$zoho_invoice_cap = number_format(get_competitors()['zoho-invoice']['plans']['free']['invoice_limit_yearly']);
$wave_pro         = competitor_price('wave', 'pro');
$i2g_starter      = competitor_price('invoice2go', 'starter');
$i2g_starter_cap  = get_competitors()['invoice2go']['plans']['starter']['invoice_limit_yearly'];
$i2g_premium      = competitor_price('invoice2go', 'premium');
$fb_lite          = competitor_price('freshbooks', 'lite');
$fb_lite_limit    = get_competitors()['freshbooks']['plans']['lite']['client_limit'];
$argo_free_invoices = (int) $pricing['free_invoice_monthly_limit'];

return [
    'competitor' => 'Square Invoices',

    'breadcrumb' => 'Square Invoices alternatives',
    'title' => 'Square Invoices Plus Pricing in Canada & Alternatives',
    'meta_description' => 'Square Invoices Plus is $' . $sq_plus . ' CAD a month and Free has unlimited invoices. See what Plus adds, and compare Zoho Invoice, Wave, FreshBooks and Argo Books.',
    'meta_keywords' => 'Square Invoices Plus, Square Invoices Plus price, Square Invoices Plus Canada, Square Invoices pricing, Square Invoices alternatives, Square Invoices alternative, free invoicing software, invoicing and accounting software',
    'og_title' => 'Square Invoices Plus in Canada, and the alternatives',
    'og_description' => 'What Square Invoices Plus costs and adds over the free plan, and the alternatives that also keep your books.',

    'hero_h1' => 'Square Invoices alternatives',
    'hero_subtitle' => 'Square Invoices is free for unlimited invoicing, and Plus is $' . $sq_plus . ' CAD a month for milestone payments, batch invoices and custom templates. If you need more than invoicing, Zoho Invoice, Wave, FreshBooks and Argo Books are the usual alternatives.',

    'differences_h2' => 'What does Square Invoices Plus cost in Canada?',
    'differences_desc' => 'Square Invoices Plus costs $' . $sq_plus . ' CAD a month after a 30-day free trial, and the Free plan has no monthly fee. Card processing costs the same on both: ' . $sq_card_fee . ' for an invoice paid online. Plus adds milestone payment schedules, batch invoices, custom invoice layouts and reusable templates, custom fields and multi-package estimates. It does not add bookkeeping: on either plan your expenses and your profit and loss live somewhere else, which is the part Argo Books covers.',
    'why_h3' => 'What changes when you move from Square Invoices to Argo Books',
    'why_list' => [
        '<strong>Your whole books, not just billing.</strong> Expenses, receipts, inventory, reports and forecasting are built in, where Square Invoices covers the invoice and the payment.',
        '<strong>Yours, and offline.</strong> A native desktop app for Windows, macOS, and Linux. Your records open instantly with no internet, and your data stays on your machine rather than on Square\'s servers.',
        '<strong>AI that\'s built in.</strong> Receipt scanning turns a photo into a filed expense, and spreadsheet import brings your history across in one go.',
        '<strong>You are not tied to one processor.</strong> Argo Books connects to your own Stripe or Square account, so you keep your rates and your relationship.',
        '<strong>Free to start, and honest about it.</strong> Both are free. Argo\'s free tier includes AI receipt scanning and inventory, which invoicing tools generally do not.',
    ],

    // Feature, Argo Free, Argo Premium, Square Invoices.
    // 'yes' and 'no' render the tick and cross; any other string is a grey pill.
    'table_argo_sub' => '$' . $argo_monthly . ' CAD/month',
    'table_competitor_sub' => 'Free, or $' . $sq_plus . ' CAD/month for Plus',
    'table_rows' => [
        ['Unlimited invoices', $argo_free_invoices . ' a month', 'yes', 'yes'],
        ['Expense tracking', 'yes', 'yes', 'no'],
        ['Financial reports', 'yes', 'yes', 'Sales only'],
        ['Invoicing &amp; payments', 'yes', 'yes', 'yes'],
        ['Desktop app (offline-capable)', 'yes', 'yes', 'no'],
        ['No accounting knowledge required', 'yes', 'yes', 'yes'],
        ['Unlimited products', 'yes', 'yes', 'yes'],
        ['Inventory management', 'yes', 'yes', 'In Square POS'],
        ['AI receipt scanning', 'yes', 'yes', 'no'],
        ['AI spreadsheet import', 'yes', 'yes', 'no'],
        ['Predictive analytics', 'no', 'yes', 'no'],
        ['Biometric login security', 'no', 'yes', 'no'],
        ['Local data storage', 'yes', 'yes', 'no'],
    ],

    'pros_cons_h2' => 'Argo Books vs Square Invoices: pros &amp; cons',
    'argo_pros' => [
        '<strong>Free forever plan</strong> with every core feature, no trial and no credit card',
        '<strong>Full bookkeeping</strong>: expenses, revenue, inventory, reports and forecasting',
        '<strong>Works offline</strong> as a native desktop app for Windows, macOS, and Linux, with your data stored locally',
        '<strong>AI built in</strong>: receipt scanning, spreadsheet import, and predictive analytics',
        '<strong>Bring your own processor</strong>, including Square itself, so you keep your own rates',
    ],
    'argo_cons' => [
        'The free plan caps invoices at ' . $argo_free_invoices . ' a month, where Square Invoices does not cap them',
        'Desktop-first, so there\'s no browser or mobile-web access the way a cloud tool offers',
        'No point-of-sale hardware, which is Square\'s core strength',
    ],
    'competitor_cons' => [
        '<strong>Invoicing only</strong>: no expense tracking or profit and loss, so the books live somewhere else',
        '<strong>Cloud-only</strong>, so no internet means no access to your invoices',
        '<strong>Tied to Square processing</strong> rather than letting you choose a provider',
        '<strong>Templates, batch invoices and payment schedules</strong> need Plus at $' . $sq_plus . ' CAD a month',
    ],
    'competitor_pros' => [
        '<strong>Genuinely free</strong> with unlimited invoices, estimates and contracts',
        'Projects, e-signed contracts, deposits and recurring invoices on the free plan',
        'Excellent if you already use Square for point of sale',
        'Strong mobile apps, and the same card rates on Free and Plus',
    ],

    'key_h2' => 'Free either way, so compare what you get',
    'key_desc' => 'Square Invoices costs nothing and sends unlimited invoices, so the honest comparison is about scope. Argo Books is also free to start, and covers the bookkeeping that has to happen after the invoice is paid.',
    'key_cards' => [
        ['icon' => 'document', 'h3' => 'Books, not just invoices', 'p' => 'Square Invoices ends at the payment. Argo Books tracks the expense side, scans receipts, manages stock, and produces the reports your accountant asks for.'],
        ['icon' => 'bolt', 'h3' => 'Works offline', 'p' => 'Square Invoices is cloud-only. Argo Books is a desktop app that works without a connection, with your data stored locally on your device.'],
        ['icon' => 'map-pin', 'h3' => 'Made in Canada', 'p' => 'Built in Saskatchewan for Canadian small businesses, with pricing in CAD.'],
    ],

    'honest' => [
        'Square Invoices is a strong free product, and we are not going to invent a price gap that does not exist. If you already run Square for point of sale, unlimited free invoicing inside the same account is hard to argue with, and their mobile apps and payment hardware are better than anything a desktop bookkeeping tool will offer you.',
        'What it does not do is keep your books. There is no expense tracking, no profit and loss, and nothing works without a connection. If invoicing is genuinely all you need, use Square. If you also need to know what you spent, what you hold, and whether you made money, that is the gap Argo Books fills, and it is free to start too.',
    ],


    // Ordered; labels come from argo_compare_index() in compare/compare-lib.php.
    'related' => [
        'argo-books-vs-quickbooks',
        'argo-books-vs-wave',
        'argo-books-vs-freshbooks',
        'invoice2go-alternatives',
        'zipbooks-alternatives',
    ],

    'faqs' => [
        ['q_html' => 'What does Square Invoices Plus add over the free plan?', 'a_html' => '<p>Plus adds tools for billing bigger or repeat jobs. Unlimited invoices, estimates, contracts, recurring invoices, deposits, reminders, late fees and projects are already on the free plan.</p>
                            <ul>
                            <li><strong>Milestone payment schedules:</strong> split one invoice into up to 12 payments tied to stages of a job.</li>
                            <li><strong>Batch invoices:</strong> email the same invoice to many customers at once.</li>
                            <li><strong>Custom layouts and saved templates:</strong> reuse an invoice with its items, payment settings and notes already filled in.</li>
                            <li><strong>Custom fields:</strong> add your terms or cancellation policy to any invoice or contract, and rename invoice and estimate fields.</li>
                            <li><strong>Multi-package estimates:</strong> offer several options on one estimate, and turn the accepted one into an invoice automatically.</li>
                            </ul>'],
        ['q_html' => 'Is Square Invoices Plus worth it?', 'a_html' => '<p>It is worth $' . $sq_plus . ' CAD a month if you bill large jobs in stages, send the same invoice to many customers, or quote in packages. If you send ordinary one-off or recurring invoices, the free plan already does that without a limit. Plus has a 30-day free trial, so you can try it on a real job before paying.</p>
                            <p>Either way, Square Invoices stops at the invoice: neither plan tracks your expenses or produces a profit and loss, which is the part Argo Books covers.</p>'],
        ['q_html' => 'What are the best Square Invoices alternatives?', 'a_html' => '<p>The main alternatives, with regular monthly prices in CAD:</p>
                            <ul>
                            <li><strong>Zoho Invoice:</strong> free plan, yes, with no paid tier, up to ' . $zoho_invoice_cap . ' invoices a year and two users. Best for free invoicing that is not tied to one card processor.</li>
                            <li><strong>Wave:</strong> free plan, yes, with unlimited invoices and basic bookkeeping. Pro is $' . $wave_pro . '. Best if you want free invoicing and simple books in a browser.</li>
                            <li><strong>Invoice2go:</strong> no free plan. Starter is $' . $i2g_starter . ' for ' . $i2g_starter_cap . ' invoices a year, and Premium is $' . $i2g_premium . '. Best for invoicing from your phone.</li>
                            <li><strong>FreshBooks:</strong> no free plan, 30-day trial. Lite is $' . $fb_lite . ' for up to ' . $fb_lite_limit . ' billable clients. Best for service businesses that bill their time.</li>
                            <li><strong>Argo Books:</strong> free plan, yes, with ' . $argo_free_invoices . ' invoices a month. Premium is $' . $argo_monthly . ' with unlimited invoices. Best if you also need expenses, receipts, inventory and reports, kept on your own computer.</li>
                            </ul>
                            <p>If you only need to send the odd invoice, our <a href="../../free-invoice-generator/">free invoice generator</a> makes one in your browser. For a wider roundup, see the <a href="../../best-invoicing-software-for-small-business/">best invoicing software for small business</a>.</p>'],
        ['q_html' => 'Is Square Invoices really free?', 'a_html' => '<p>Yes. The free plan has no monthly fee and no cap on invoices, estimates or contracts. You pay only when a customer pays by card: ' . $sq_card_fee . ' for an invoice paid online.</p>
                            <p>Plus is $' . $sq_plus . ' CAD a month and charges the same card fees.</p>'],
        ['q_html' => 'So why use Argo Books instead?', 'a_html' => '<p>Because invoicing is one part of running the books. Argo Books adds expense and revenue tracking, AI receipt scanning, inventory management, financial reports and predictive analytics.</p>
                            <p>It also works offline and keeps your data on your own computer, which Square Invoices does not do.</p>'],
        ['q_html' => 'Can I still take card payments with Argo Books?', 'a_html' => '<p>Yes. Argo Books connects to your own Stripe or Square account, so you keep your existing rates and payout schedule rather than being tied to one processor.</p>'],
        ['q_html' => 'Does Argo Books work offline?', 'a_html' => '<p>Yes. Argo Books is a desktop application that runs natively on your computer, so it works even without an internet connection. Your data is stored locally with AES-256 encryption.</p>
                            <p>Square Invoices is cloud-based and needs a connection.</p>'],
        ['q_html' => 'Is Argo Books free as well?', 'a_html' => '<p>Yes. Argo Books has a free tier you can use forever, with no credit card and no trial period. It includes ' . $argo_free_invoices . ' invoices a month plus AI receipt scanning and inventory.</p>
                            <p>Premium is $' . $argo_monthly . ' CAD/month and adds unlimited invoices, predictive analytics, higher limits and biometric login.</p>'],
    ],

    'cta_h2' => 'Ready for the rest of your books?',
    'cta_p' => 'Download Argo Books for free and see the difference for yourself.',
];
