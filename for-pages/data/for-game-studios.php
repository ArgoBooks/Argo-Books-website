<?php
// for-pages/data/for-game-studios.php
//
// Content for the /for-game-studios/ paid-ad landing page.
// Layout lives in for-pages/lp-page.php.
//
// The FAQ entries drive both the visible accordion and the FAQPage JSON-LD,
// so the two cannot drift apart.

if (!defined('ARGO_TEMPLATE_RENDER')) {
    http_response_code(404);
    exit;
}

$steam_page  = '../integrations/steam/';
$steam_docs  = '../documentation/pages/integrations/steam-integration.php';

return [
    'track_event' => 'paid_lp_game_studios',
    'cta_source' => 'paid-lp-game-studios',

    'breadcrumb' => 'For Game Studios',
    'title' => 'Argo Books for Indie Game Studios: Steam Sales Straight Into Your Books',
    'meta_description' => 'Accounting software for indie game studios. Connect Steam with a key that only reads your sales reports and import each game\'s sales, Steam\'s share, and refunds straight into your books. Free desktop app for Windows, macOS, and Linux.',
    'meta_keywords' => 'accounting software for game studios, indie game developer bookkeeping, steam accounting software, steam sales to accounting import, game studio bookkeeping software, steam revenue bookkeeping',
    'og_title' => 'Argo Books for Indie Game Studios: Steam Sales Straight Into Your Books',
    'og_description' => 'Connect Steam with a key that only reads your sales reports. Each game\'s sales, Steam\'s share, and refunds land in your books without a spreadsheet.',
    'twitter_description' => 'Connect Steam with a read-only key and stop copying sales reports into a spreadsheet.',
    'features_id' => 'steam',
    'hero_link_label' => 'See the Steam Integration',

    'h1' => 'Accounting software for indie game studios',
    'hero_sub' => 'Your game revenue already lives in Steam. Connect it with a key that only reads your sales reports and Argo Books turns each day of sales into a proper book entry: one sale per game per day, Steam\'s share, and refunds.',
    'hero_facts' => 'Free desktop app for Windows, macOS, and Linux. No account, no credit card.',
    'demo' => 'expenses',

    'features_label' => 'Made for Game Studios',
    'features_h2' => 'You made the game. The bookkeeping should not be the hard part',
    'features_desc' => 'A studio\'s income often arrives as one payment a month from Steam, with hundreds of small sales behind it, a share taken out of every one, refunds, and tax Steam handles for you. Most developers end up copying sales reports into a spreadsheet at the end of the quarter. Argo Books reads them straight from Steam instead, so the books keep up with the game.',
    'benefits' => [
        ['icon' => 'gamepad', 'h3' => 'Every Steam day, for every game', 'p' => 'Each game\'s sales come in per day, as one sale with a line for each package and the units sold. In-game purchases get their own sale per game and day. Steam reports in US dollars, so each day is shown in your currency at that day\'s exchange rate.'],
        ['icon' => 'pie-chart', 'h3' => 'Steam\'s share, recorded as an expense', 'p' => 'Steam\'s share is recorded as an expense from the supplier Steam, at the rate Steam marks on each sale: 30%, 25%, or 20%. Revenue stays gross and your margin is honest, even when a game moves to a lower rate.'],
        ['icon' => 'shield-check', 'h3' => 'Tax Steam collects stays out of your sales', 'p' => 'Sales tax and VAT that Steam collects are kept out of your sales, because Steam pays that tax itself. A sync can be undone in one step, and days that fall in a sales tax return you have filed are left out, so your books keep matching what you filed.'],
        ['icon' => 'receipt-scan-detail', 'h3' => 'The cost side of a game studio', 'p' => 'Art and audio contractors, engines and tools, the Steam Direct fee, ads. Snap or drop in the receipt and Argo pulls the vendor, date, and amount automatically. Tag it once and your real cost of making the game sits next to its Steam revenue.'],
    ],
    'features_intro_2' => [
        'label' => 'The Steam Integration',
        'h2' => 'Connect once with a key that only reads',
        'desc' => 'Create a Financial API group in Steamworks and copy its key. Paste it into Settings, Integrations, choose the first day to bring in, and click Connect. Sync when you want new sales pulled in, review the summary, and confirm. Nothing is imported until you do.',
    ],
    'features_note' => 'See the <a href="' . $steam_page . '" class="link">full Steam integration walkthrough</a>, or jump straight to the <a href="' . $steam_docs . '" class="link">setup steps in the docs</a>.',

    'honest_h3' => 'What Argo Books isn\'t',
    'honest' => [
        'Argo Books reads Steam only. It does not import sales from itch.io, Epic, or consoles, so those are entered by hand or from a bank statement. It does not bring in wishlist reports either, because those are not money. Valve pays you once a month, and when you import your bank statement you mark that deposit as a transfer yourself, because its sales are already in your books. Steam does the selling and reporting, you click sync when you want new days pulled in, and what Argo does is turn a pile of Steam reports into books you can hand to an accountant, free, on your own computer.',
    ],

    'pricing_h2' => 'Start free, upgrade only if you need more',
    'pricing_intro' => 'The Steam import is on the free plan. It is part of the core app, not a paid tier. Premium adds predictive analytics, unlimited invoicing, and priority support if you grow into them.',

    'related' => [
        ['href' => '../for-software-companies/', 'icon' => 'code-window', 'h3' => 'Software companies', 'p' => 'Subscriptions, contractor costs and runway.'],
        ['href' => '../for-solo-operators/', 'icon' => 'user', 'h3' => 'Solo operators', 'p' => 'One person, one price, books that need no bookkeeper.'],
        ['href' => '../for-resellers/', 'icon' => 'tag', 'h3' => 'Resellers', 'p' => 'Cost, margin and stock across everything you list.'],
        ['href' => '../for-rental-businesses/', 'icon' => 'calendar', 'h3' => 'Rental businesses', 'p' => 'Bookings, availability and returns on one calendar.'],
    ],

    'faqs' => [
        ['q_html' => 'How does the Steam connection work?', 'a_html' => '<p>You create a Financial API group in Steamworks, copy its key, and paste it into Settings, Integrations, Steam in Argo Books. Only a Steamworks admin can create the group.</p>
                            <p>The key can only read your sales reports, so Argo can see your Steam sales but can never change anything in Steamworks.</p>'],
        ['q_html' => 'What actually gets imported from Steam?', 'a_html' => '<p>Each game\'s sales become one sale per game per day, with a line for each package and the units sold. In-game purchases become their own sale for each game and day. Steam\'s share is recorded as an expense at the rate Steam marks on each sale: 30%, 25%, or 20%.</p>
                            <p>Sales tax and VAT that Steam collects are left out of your sales, because Steam pays that tax itself.</p>'],
        ['q_html' => 'How are refunds handled?', 'a_html' => '<p>A refund is recorded as a return against that day\'s sale. When a day\'s refunds are more than its sales, they are recorded as an expense instead.</p>
                            <p>If Steam adds a late refund to a day you already imported, the next sync brings that day in again with Steam\'s latest figures, so nothing is counted twice.</p>'],
        ['q_html' => 'What about Valve\'s monthly payment?', 'a_html' => '<p>Valve pays you once a month. When you import your bank statement, mark that deposit as a transfer, because its sales are already in your books.</p>
                            <p>Withholding tax is not part of Steam\'s sales data, so record it yourself if it applies to you.</p>'],
        ['q_html' => 'Is the sync automatic, and can I undo it?', 'a_html' => '<p>No, and that is deliberate. You click Sync now and Argo shows you a summary of the sales, refunds, and Steam\'s share before anything is written.</p>
                            <p>Nothing is imported until you confirm, and a sync can be undone in one step. Days that fall in a sales tax return you have filed are left out, so your books keep matching what you filed.</p>'],
        ['q_html' => 'Is it really free?', 'a_html' => '<p>Yes, forever. The Steam import is on the free plan, and the free tier includes ' . $free_invoices . ' invoices per month.</p>
                            <p>Premium adds predictive analytics, unlimited invoicing, and priority support. No credit card to start.</p>'],
    ],

    'cta_h2' => 'Ready to stop copying Steam reports into a spreadsheet?',
    'cta_p' => 'Download Argo Books for free. Create a Steam Financial API key, run your first sync, and see your game\'s sales land as real book entries in under ten minutes.',
];
