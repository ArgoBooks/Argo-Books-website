<?php
// compare/data/quickbooks-payroll-alternatives.php
//
// Content for /compare/quickbooks-payroll-alternatives/. Layout lives in
// compare/compare-page.php; the price chart in compare/mockups/.
//
// QuickBooks sells the books and payroll as one bundle, so the figures here are a
// bundle price plus the per-employee fee. An earlier version of this page added an
// Online plan to a separate payroll plan and overstated them by $15 a month at five
// staff, which is the direction that gets a comparison page called out.

if (!defined('ARGO_TEMPLATE_RENDER')) {
    http_response_code(404);
    exit;
}

// Also read by compare/mockups/quickbooks-payroll-alternatives.php.
$qbp_base    = competitor_price('quickbooks-payroll', 'core-easystart');
$qbp_per     = get_competitors()['quickbooks-payroll']['plans']['core-easystart']['per_employee'];
$qbp_top     = competitor_price('quickbooks-payroll', 'premium-plus');
$qbp_top_per = get_competitors()['quickbooks-payroll']['plans']['premium-plus']['per_employee'];

$qb_five     = payroll_monthly_cost('quickbooks-payroll', 'core-easystart', 5);
$qb_gap_year = ($qb_five - $argo_payroll_monthly) * 12;

// competitors.json stores QuickBooks payroll as bundles, so the payroll-only fee is the bundle less the accounting plan inside it.
$qbp_core      = $qbp_base - competitor_price('quickbooks', 'easystart');
$qbp_premium   = $qbp_top - competitor_price('quickbooks', 'plus');
$qbp_core_five = $qbp_core + $qbp_per * 5;

$wp            = get_competitors()['wagepoint']['plans'];
$wp_lite_base  = $wp['solo']['monthly'];
$wp_lite_per   = $wp['solo']['per_employee'];
$wp_core_base  = $wp['unlimited']['monthly'];
$wp_core_per   = $wp['unlimited']['per_employee'];
$wp_core_five  = payroll_monthly_cost('wagepoint', 'unlimited', 5);

$wave_base     = competitor_price('wave-payroll', 'payroll');
$wave_per      = get_competitors()['wave-payroll']['plans']['payroll']['per_employee'];
$wave_one      = payroll_monthly_cost('wave-payroll', 'payroll', 1);
$wave_five     = payroll_monthly_cost('wave-payroll', 'payroll', 5);

$knit_base     = competitor_price('knit', 'lite');
$knit_per      = get_competitors()['knit']['plans']['lite']['per_employee'];
$knit_five     = payroll_monthly_cost('knit', 'lite', 5);

return [
    'competitor' => 'QuickBooks Payroll',

    'breadcrumb' => 'QuickBooks Payroll alternatives',
    'title' => 'QuickBooks Payroll Alternatives Canada: Wagepoint, Wave, Knit',
    'meta_description' => 'QuickBooks Payroll Canada: $' . $qbp_core . ' a month plus $' . $qbp_per . ' per employee, on top of QuickBooks Online. Compare Wagepoint, Wave, Knit, ADP and Argo Books Premium with payroll, $' . $argo_payroll_monthly . ' CAD flat.',
    'meta_keywords' => 'QuickBooks Payroll alternatives, QuickBooks Payroll alternative Canada, QuickBooks Payroll pricing Canada, QuickBooks Online Payroll Canada, payroll options Canada, cheapest payroll software Canada, free Canadian payroll software, Wagepoint alternatives, ADP vs QuickBooks Payroll, Canadian payroll software, T4 software, flat rate payroll',
    'og_title' => 'QuickBooks Payroll alternatives for Canadian small businesses',
    'og_description' => 'QuickBooks charges for the books, then for payroll, then per employee. Argo Books charges once. Compared on deductions, T4s, Quebec and what each one files for you.',

    'hero_h1' => 'QuickBooks Payroll alternatives',
    'hero_subtitle' => 'QuickBooks Payroll Core is $' . $qbp_core . ' a month plus $' . $qbp_per . ' per employee, and the cheapest bundle with QuickBooks Online is $' . $qbp_base . ' plus $' . $qbp_per . '. Here is how Wagepoint, Wave Payroll, Knit, ADP and Argo Books compare, with Argo Books Premium with payroll doing the books and Canadian payroll for $' . $argo_payroll_monthly . ' CAD flat.',

    'differences_h2' => 'What does QuickBooks Payroll actually cost in Canada?',
    'differences_desc' => 'QuickBooks Payroll Core is $' . $qbp_core . ' a month plus $' . $qbp_per . ' per employee, and Payroll Premium is $' . $qbp_premium . ' plus $' . $qbp_top_per . '. Payroll sits on top of a QuickBooks Online plan, so the like-for-like figure is the bundle: Payroll Core with EasyStart is $' . $qbp_base . ' a month plus $' . $qbp_per . ' per employee, which is $' . number_format($qb_five) . ' at five staff. Argo Books Premium with payroll is $' . $argo_payroll_monthly . ' at five staff and $' . $argo_payroll_monthly . ' at fifty, books included, because there is no per-employee component.',
    'why_h3' => 'Why look at Argo Books instead?',
    'why_list' => [
        '<strong>Hiring does not change the bill.</strong> QuickBooks charges $' . $qbp_per . ' per employee per month on top of the bundle. Argo Books has no headcount component at all, so the gap widens with every person you take on.',
        '<strong>Roughly $' . number_format($qb_gap_year) . ' a year less at five employees</strong>, against QuickBooks\' own regular published rate rather than its introductory offer.',
        '<strong>Quebec handled as its own system.</strong> QPP, QPIP, Quebec income tax and the federal abatement, rather than an approximation of the federal calculation.',
        '<strong>Your staff records stay on your computer.</strong> Social insurance numbers and salaries are written locally instead of held in a cloud account.',
        '<strong>No price creep.</strong> The pattern people leave QuickBooks over is the annual increase on a plan they are already deep into. A flat desktop price is a different arrangement.',
    ],

    // Feature, Argo Free, Argo Premium with payroll, QuickBooks Payroll.
    'table_argo_label' => 'Argo Books Premium with payroll',
    'table_argo_sub' => '$' . $argo_payroll_monthly . ' CAD/month, books + payroll',
    'table_competitor_sub' => '$' . $qbp_base . ' + $' . $qbp_per . '/employee',
    'table_rows' => [
        ['CPP, EI &amp; income tax from CRA tables', 'no', 'yes', 'yes'],
        ['Every province and territory', 'no', 'yes', 'yes'],
        ['Quebec deductions (QPP, QPIP)', 'no', 'yes', 'yes'],
        // Revenu Quebec accepts a software-printed RL-1 only from software it has certified, and requires XML above five slips.
        ['RL-1 slips accepted by Revenu Quebec', 'no', 'no', 'yes'],
        ['Pay stubs', 'no', 'yes', 'yes'],
        ['T4 slips &amp; summary (PDF)', 'no', 'yes', 'yes'],
        ['T4 XML for CRA filing', 'no', 'yes', 'yes'],
        ['Files the T4s for you', 'no', 'no', 'no'],
        ['Pays source deductions to the CRA from the app', 'no', 'no', 'yes'],
        ['Direct deposit to staff', 'no', 'no', 'yes'],
        ['Accounting included, not a separate plan', 'yes', 'yes', 'no'],
        ['Flat price, unlimited employees', 'yes', 'yes', 'no'],
        ['Works offline', 'yes', 'yes', 'no'],
        ['Staff data stored locally', 'yes', 'yes', 'no'],
        ['Auto bank transaction import', 'no', 'no', 'yes'],
        ['Mobile app', 'no', 'no', 'yes'],
    ],

    'pros_cons_h2' => 'Argo Books vs QuickBooks Payroll: pros &amp; cons',
    'argo_pros' => [
        '<strong>One flat $' . $argo_payroll_monthly . ' CAD a month</strong> on Premium with payroll, covering the books and Canadian payroll together',
        '<strong>No per-employee fee</strong>, so hiring does not change the bill',
        '<strong>No headcount component</strong>, so there is no bill that grows when you take on staff',
        '<strong>Staff records held locally</strong> rather than in a cloud account',
        '<strong>Runs offline</strong> as a native desktop app for Windows, macOS, and Linux',
    ],
    'argo_cons' => [
        'You upload the T4 XML and remit the source deductions yourself',
        'No direct deposit, so paying staff is still a bank transfer you make',
        'No automatic bank transaction import yet, which QuickBooks does well',
        'No mobile app, so payroll runs on a desktop',
        'A Canadian company\'s payroll covers Canadian staff only',
    ],
    'competitor_cons' => [
        '<strong>Priced per employee</strong> on top of the bundle, so the monthly bill grows with every hire',
        '<strong>Payroll is an add-on</strong> to a QuickBooks Online plan, so you pay for both',
        '<strong>Known for price increases</strong> on plans people have already committed their books to',
    ],
    'competitor_pros' => [
        'Pays your source deductions to the CRA from inside the app',
        'Direct deposit built in, so staff are paid without a separate transfer',
        'Automatic bank feeds, which Argo Books does not have yet',
        'A large accountant network, so most Canadian bookkeepers already know it',
    ],

    'key_h2' => 'The same job, priced per head',
    'key_desc' => 'QuickBooks calculates Canadian deductions correctly and pays your staff by direct deposit, and for many businesses that is worth paying for. What people bring to a comparison page is rarely the payroll itself. It is that the bill goes up every time they hire.',
    'key_cards' => [
        ['icon' => 'subscription', 'h3' => 'One price, whatever the headcount', 'p' => 'Books, payroll and staff are the same $' . $argo_payroll_monthly . ' a month on Argo Books Premium with payroll. There is no plan tier tied to how many people you employ.'],
        ['icon' => 'users', 'h3' => 'Hiring is free', 'p' => 'At $' . $qbp_per . ' per employee a month, taking on four people adds about $' . number_format($qbp_per * 4 * 12) . ' a year to a QuickBooks bill. In Argo Books it adds nothing.'],
        ['icon' => 'map-pin', 'h3' => 'Quebec done properly', 'p' => 'QPP, QPIP, Quebec income tax and the federal abatement calculated separately, and the RL-1 figures worked out at year end.'],
    ],

    'honest' => [
        'QuickBooks Payroll does two things Argo Books does not: it pays your staff by direct deposit, and it sends your source deduction payments to the CRA from inside the app. For T4s the two work the same way: each builds the XML file and you upload it to the CRA. If you want a service that files and remits everything for you, full-service providers such as Wagepoint and ADP go further than either.',
        'It is also the software most Canadian bookkeepers already know, and automatic bank feeds are genuinely useful. If your bookkeeper works in QuickBooks and bank feeds are central to how you close a month, switching to save money is likely to cost you more than it saves.',
        'Argo Books is the better fit if you are comfortable uploading the file and making the payment yourself, and the growing monthly bill is what actually bothers you.',
    ],

    'related' => [
        'argo-books-vs-wagepoint',
        'payworks-alternatives',
        'argo-books-vs-quickbooks',
        'sage-50-alternatives',
        'argo-books-vs-wave',
        'gusto-alternatives',
    ],

    'faqs' => [
        ['q_html' => 'How much is QuickBooks Payroll in Canada?', 'a_html' => '<p>QuickBooks Payroll is priced as a monthly fee plus a fee for every employee you pay, at regular rates in Canadian dollars:</p>
                            <ul>
                            <li><strong>Payroll Core:</strong> $' . $qbp_core . ' a month plus $' . $qbp_per . ' per employee, which is $' . number_format($qbp_core_five) . ' a month at five staff.</li>
                            <li><strong>Payroll Premium:</strong> $' . $qbp_premium . ' a month plus $' . $qbp_top_per . ' per employee, adding time tracking and faster direct deposit.</li>
                            </ul>
                            <p>Payroll is added to a QuickBooks Online plan, so the cheapest bundle is <strong>Payroll Core with EasyStart</strong> at $' . $qbp_base . ' a month plus $' . $qbp_per . ' per employee, $' . number_format($qb_five) . ' at five staff. Payroll Premium with Plus is $' . $qbp_top . ' plus $' . $qbp_top_per . ' per employee.</p>
                            <p>Watch the headline figure: QuickBooks often advertises 90% off for the first six months, and a six-month discount is not the price you pay in year two. Argo Books Premium with payroll is $' . $argo_payroll_monthly . ' CAD a month for the books and payroll together, with no per-employee fee. See <a href="../../how-much-does-quickbooks-cost/">how much QuickBooks costs</a> for the accounting plans on their own.</p>'],
        ['q_html' => 'What are the alternatives to QuickBooks Payroll in Canada?', 'a_html' => '<p>These are the main payroll options for a small Canadian business, with regular monthly prices in CAD:</p>
                            <ul>
                            <li><strong>Wagepoint:</strong> Lite is $' . $wp_lite_base . ' plus $' . $wp_lite_per . ' per employee with one pay run a month; Core is $' . $wp_core_base . ' plus $' . $wp_core_per . ' per employee with unlimited runs. It files and remits for you. Compared in detail in <a href="../argo-books-vs-wagepoint/">Argo Books vs Wagepoint</a>.</li>
                            <li><strong>Wave Payroll:</strong> $' . $wave_base . ' plus $' . $wave_per . ' per employee, paired with Wave\'s accounting. Not available in Quebec.</li>
                            <li><strong>Knit:</strong> Lite is $' . $knit_base . ' plus $' . $knit_per . ' per employee, from a Canadian payroll and HR service.</li>
                            <li><strong>Payworks:</strong> charges a fee on every pay run plus a fee per employee on each run, so paying every two weeks costs about twice as much as paying monthly. See <a href="../payworks-alternatives/">Payworks alternatives</a>.</li>
                            <li><strong>ADP Canada:</strong> full service, priced by quote only.</li>
                            <li><strong>Argo Books:</strong> Premium with payroll is $' . $argo_payroll_monthly . ' a month flat for accounting and payroll, however many people you pay.</li>
                            </ul>
                            <p>At five employees that works out to $' . number_format($wave_five) . ' for Wave, $' . number_format($wp_core_five) . ' for Wagepoint Core, $' . number_format($knit_five) . ' for Knit Lite and $' . number_format($qb_five) . ' for QuickBooks with EasyStart. Our <a href="../../payroll/">payroll page</a> has a calculator for your own headcount.</p>
                            <p>Argo Books also runs US payroll for a US company. <a href="../quickbooks-payroll-alternatives-us/">QuickBooks Payroll alternatives (US)</a> compares it with the US edition of QuickBooks Payroll, and <a href="../gusto-alternatives/">Gusto alternatives</a> and <a href="../adp-alternatives/">ADP alternatives</a> with other US providers.</p>'],
        ['q_html' => 'What is the cheapest payroll software in Canada?', 'a_html' => '<p>It depends on how many people you pay. With per-employee pricing, the cheapest option for one person is rarely the cheapest for ten.</p>
                            <ul>
                            <li><strong>One employee:</strong> Wagepoint Lite is $' . ($wp_lite_base + $wp_lite_per) . ' a month if you pay once a month, and Wave Payroll is $' . number_format($wave_one) . '. Argo Books Premium with payroll is $' . $argo_payroll_monthly . ' with your books included.</li>
                            <li><strong>Five employees:</strong> Wave Payroll is $' . number_format($wave_five) . ', QuickBooks Payroll Core alone is $' . number_format($qbp_core_five) . ' before the QuickBooks Online plan it sits on, and Argo Books Premium with payroll is still $' . $argo_payroll_monthly . '.</li>
                            </ul>
                            <p>What changes between them is how much is done for you. Wagepoint, for example, files and remits for you, while Argo Books works everything out and leaves the upload and the payment to you.</p>'],
        ['q_html' => 'Is there free Canadian payroll software?', 'a_html' => '<p>The CRA\'s own Payroll Deductions Online Calculator is free and works out CPP, EI and income tax for a single pay. It does not keep records, print pay stubs or build T4s, so you are keeping the payroll in a spreadsheet alongside it.</p>
                            <p>Argo Books has a free tier covering invoicing, expenses, receipt scanning and reports, but Canadian payroll is on Premium with payroll at $' . $argo_payroll_monthly . ' CAD a month. Be sceptical of anything advertising free payroll with no catch: keeping up with two CRA rate editions a year, Quebec\'s separate system and the T4 filing rules is ongoing work, and someone has to pay for it.</p>'],
        ['q_html' => 'ADP vs QuickBooks Payroll: which is better for a small business?', 'a_html' => '<p>They suit different owners. ADP Canada is a full-service provider: it runs payroll, remits source deductions and files year-end slips for you, and it prices by quote, so you only learn the cost after talking to sales. QuickBooks publishes its prices and keeps payroll next to your books, but you upload the T4 file to the CRA yourself.</p>
                            <p>If you want the most done for you, ADP. If you want published prices and payroll inside your accounting, QuickBooks or Argo Books, where Argo Books is the one with no per-employee fee.</p>'],
        ['q_html' => 'Will Argo Books file my T4s with the CRA?', 'a_html' => '<p>No. It prepares the T4 slips and summary as PDFs and builds the XML submission file the CRA accepts, including the T619 transmittal record, so the figures are worked out and the file is ready. You upload it through My Business Account and you make the remittance yourself.</p>
                            <p>QuickBooks Online Payroll works the same way for T4s: it builds the XML file and you upload it to the CRA. What QuickBooks adds is direct deposit and paying your remittances from inside the app. If you want somebody else to file and remit for you, that is what Wagepoint and ADP sell.</p>'],
        ['q_html' => 'Can I move my QuickBooks data into Argo Books?', 'a_html' => '<p>Partly. Argo Books imports spreadsheets with AI-assisted column matching, so customers, products, and transaction history exported from QuickBooks as CSV can be brought across. Payroll year-to-date figures are the part to be careful with: they have to carry over exactly or your T4s will be wrong at year end, so enter them under "Earlier this year" on each employee before your first pay run.</p>
                            <p>The start of a calendar year is still the simplest time to switch payroll.</p>'],
        ['q_html' => 'Does Argo Books handle Quebec?', 'a_html' => '<p>Yes. Quebec runs its own income tax, pension plan and parental insurance, so Argo Books calculates QPP, QPIP, Quebec income tax and the federal abatement as a separate system, and works out the RL-1 figures at year end. Employees in different provinces can sit on the same pay run.</p>'],
        ['q_html' => 'What about bank feeds?', 'a_html' => '<p>QuickBooks has automatic bank transaction import and Argo Books does not yet. What Argo Books has is AI-assisted bank statement import, so you bring the statement in as a file rather than connecting the account.</p>
                            <p>If automatic feeds are central to how you work, that is a genuine reason to stay with QuickBooks.</p>'],
    ],

    'cta_h2' => 'Add up what payroll is really costing you',
    'cta_p' => 'Put your headcount into the calculator on our payroll page, including the QuickBooks Online plan underneath it, then download Argo Books free and run a period you have already run.',
];
