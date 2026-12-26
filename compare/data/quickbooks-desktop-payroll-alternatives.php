<?php
// compare/data/quickbooks-desktop-payroll-alternatives.php
//
// Content for /compare/quickbooks-desktop-payroll-alternatives/. Layout lives in
// compare/compare-page.php; the timeline in compare/mockups/.
//
// For people running QuickBooks Desktop and its payroll add-on on their own computer. QuickBooks Workforce, the online
// payroll, has its own page at /compare/quickbooks-payroll-alternatives-us/, and competitors.json notes where each Intuit fact came from.

if (!defined('ARGO_TEMPLATE_RENDER')) {
    http_response_code(404);
    exit;
}

$qbd = get_competitors()['quickbooks-desktop-payroll'];

$qbd_enh_per       = number_format($qbd['plans']['enhanced']['per_employee'], 2);
$qbd_ast_per       = number_format($qbd['plans']['assisted']['per_pay_period'], 2);
$qbd_enh_five_year = number_format($qbd['plans']['enhanced']['per_employee'] * 5 * 12);
$qbd_ast_five_year = number_format($qbd['plans']['assisted']['per_pay_period'] * 5 * 26);

$usd_rate      = $qbd['exchange_rate'];
$usd_rate_date = date('F j, Y', strtotime($qbd['rate_checked']));

return [
    'competitor' => 'QuickBooks Desktop Payroll',

    'breadcrumb' => 'QuickBooks Desktop Payroll alternatives',
    'title' => 'QuickBooks Desktop Payroll Alternatives: Keep Payroll on Your PC',
    'meta_description' => 'QuickBooks Desktop Enhanced Payroll is closed to new subscribers outside Enterprise, and payroll stops calculating taxes when a Desktop version loses support. Argo Books runs US payroll on your own computer for $' . $argo_payroll_monthly . ' CAD a month flat.',
    'meta_keywords' => 'QuickBooks Desktop payroll alternative, QuickBooks Desktop Payroll Enhanced replacement, QuickBooks Desktop Payroll Enhanced alternative, QuickBooks Desktop Payroll discontinued, QuickBooks Enhanced Payroll discontinued, QuickBooks Desktop Payroll Basic replacement, QuickBooks Assisted Payroll alternative, desktop payroll software, offline payroll software, payroll software for Windows, payroll software for Mac, US payroll software, W-2 software, Form 941 worksheet',
    'og_title' => 'QuickBooks Desktop Payroll alternatives: payroll that stays on your computer',
    'og_description' => 'What has changed for QuickBooks Desktop Payroll Basic, Enhanced and Assisted, and how a desktop app that keeps payroll on your own computer compares.',

    'hero_h1' => 'QuickBooks Desktop Payroll alternatives',
    'hero_subtitle' => 'You run QuickBooks Desktop on your own computer and pay your staff with its payroll add-on. Intuit stopped selling Enhanced Payroll to new subscribers after September 30, 2024, and a Desktop version that loses support stops calculating payroll taxes. Argo Books is a desktop app that keeps payroll on your computer too, with US payroll in every state for $' . $argo_payroll_monthly . ' CAD a month flat.',

    'differences_h2' => 'What is happening to QuickBooks Desktop Payroll?',
    'differences_desc' => 'Intuit stopped selling QuickBooks Desktop Pro Plus, Premier Plus, Mac Plus and Enhanced Payroll to new US subscribers after September 30, 2024. People who already subscribe can keep renewing. Payroll Basic and Standard are no longer offered, and their subscribers are moved to Enhanced at renewal. For a new customer, Desktop payroll now comes only inside QuickBooks Enterprise: Enhanced with Gold and Platinum, at up to $' . $qbd_enh_per . ' per employee a month, and Assisted with Diamond, at $' . $qbd_ast_per . ' per employee per pay period. Payroll is also tied to your Desktop version. The 2023 versions lost support after May 31, 2026, and from then their paychecks stopped calculating taxes. The 2024 version is still supported, and Intuit has not published an end date for it. All amounts on this page are in Canadian dollars, converted from Intuit\'s US dollar prices at the Bank of Canada rate of ' . $usd_rate . ' on ' . $usd_rate_date . '.',
    'why_h3' => 'Why a desktop payroll app still fits',
    'why_list' => [
        '<strong>Your payroll stays on your computer.</strong> Staff records, pay runs and pay history are kept in your company file on your own machine, the way QuickBooks Desktop has always worked.',
        '<strong>No yearly version to keep in support.</strong> Tax rates come as dated rate editions from the Argo Books server, so a new rate arrives without an app update, and there is no version cutoff that stops your paychecks calculating.',
        '<strong>Every state and the local taxes on one plan.</strong> All 50 states and Washington, DC, with city, county and school district taxes found from each address\'s ZIP code.',
        '<strong>One flat price.</strong> $' . $argo_payroll_monthly . ' CAD a month or $' . $argo_payroll_yearly . ' a year for your books and payroll together, with no fee per employee or per state.',
        '<strong>Windows, macOS and Linux.</strong> The same app on each, and it keeps working without an internet connection.',
    ],

    // Feature, Argo Free, Argo Premium with payroll, QuickBooks Desktop Payroll Enhanced.
    'table_argo_label' => 'Argo Books Premium with payroll',
    'table_argo_sub' => '$' . $argo_payroll_monthly . ' CAD/month, books + payroll',
    'table_competitor_sub' => 'Enhanced, in Enterprise Gold or Platinum',
    'table_rows' => [
        ['Runs on your own computer', 'yes', 'yes', 'yes'],
        ['Accounting in the same program', 'yes', 'yes', 'yes'],
        ['Federal income tax, Social Security &amp; Medicare', 'no', 'yes', 'yes'],
        ['State payroll taxes', 'no', 'yes', 'yes'],
        ['Pay stubs', 'no', 'yes', 'yes'],
        ['W-2s and the W-3', 'no', 'yes', 'yes'],
        ['Form 941 &amp; 940 figures', 'no', 'Worksheets', 'yes'],
        ['E-file and e-pay from inside the app', 'no', 'no', 'Federal, some states'],
        ['Files and pays the taxes for you', 'no', 'no', 'Assisted only'],
        ['Direct deposit to staff', 'no', 'no', 'yes'],
        ['Sold to new customers on its own', 'yes', 'yes', 'With Enterprise only'],
        ['No fee per employee', 'yes', 'yes', 'no'],
        ['Tax rates keep coming without a version upgrade', 'no', 'yes', 'Supported versions only'],
        ['Runs on Linux', 'yes', 'yes', 'no'],
    ],

    'pros_cons_h2' => 'Argo Books vs QuickBooks Desktop Payroll: pros &amp; cons',
    'argo_pros' => [
        '<strong>Payroll on your own computer</strong>, in the same app as your books, with no cloud account holding your staff records',
        '<strong>One flat $' . $argo_payroll_monthly . ' CAD a month</strong>, or $' . $argo_payroll_yearly . ' a year, however many people you pay',
        '<strong>New rates arrive without an app update</strong>, so there is no yearly version to move to before payroll keeps calculating',
        '<strong>Federal, state and local taxes</strong> in all 50 states and DC, plus 401(k), SIMPLE IRA, HSA and Section 125 deductions, tips and paid sick leave',
        '<strong>W-2s, the SSA file and W-2c corrections</strong>, with Form 941, 940 and 944 worksheets that list each line number',
    ],
    'argo_cons' => [
        'You file the returns and make the tax deposits yourself, using its W-2s, SSA file and return worksheets',
        'No direct deposit, so paying staff is still a transfer or cheque from your bank',
        'No after-tax deductions such as a Roth 401(k) or wage garnishments',
        'An employee who works in more than one state in the same pay is not covered, nor are household employees or farm workers filed on Form 943',
        'Pay history does not import from QuickBooks Desktop, so a mid-year switch means entering each person\'s year to date',
    ],
    'competitor_cons' => [
        '<strong>Closed to new subscribers on its own.</strong> Enhanced Payroll has not been sold to new subscribers since September 30, 2024, and new customers get Desktop payroll only with Enterprise',
        '<strong>Tied to your Desktop version.</strong> When a version loses support, its paychecks stop calculating taxes and the payroll subscription is switched off, as happened to the 2023 versions after May 31, 2026',
        '<strong>Priced per employee</strong>: up to $' . $qbd_enh_per . ' a month each on Enhanced and $' . $qbd_ast_per . ' each per pay period on Assisted, on top of the Enterprise subscription',
        '<strong>Assisted is not available in Indiana or Wyoming</strong>',
    ],
    'competitor_pros' => [
        'Direct deposit built in, and next-day direct deposit on Assisted',
        'Assisted files and pays your payroll taxes for you, and Intuit pays the penalty if a filing is late or wrong, provided your data was right and the account had the funds',
        'Enhanced e-files federal forms and e-pays the taxes from inside QuickBooks, and does the same for state forms in selected states',
        'If you already subscribe, your pay history is in your company file, and the 2024 version is still supported with no end date published',
    ],

    'key_h2' => 'Desktop payroll without the version clock',
    'key_desc' => 'Most people looking for a QuickBooks Desktop Payroll replacement are not tired of desktop software. They like having the company file on their own computer and doing payroll in the same program as the books. What has changed is the product around it: no new standalone payroll subscriptions, payroll that depends on the version you run, and Intuit\'s other US payroll, QuickBooks Workforce, sold as a separate online service.',
    'key_cards' => [
        ['icon' => 'monitor', 'h3' => 'Payroll in your own company file', 'p' => 'Argo Books installs on Windows, macOS or Linux and keeps your employees, pay runs and year-end forms on that computer. Payroll is part of the same app as your invoices, expenses and reports, so approving a pay run records the wages in your books.'],
        ['icon' => 'refresh', 'h3' => 'Rates by edition, not by version', 'p' => 'Each US rate edition covers half a year and holds the federal, state and local figures, including a change a state makes partway through. Argo Books downloads the edition a pay run needs and checks it before using it, with no app update to install.'],
        ['icon' => 'users', 'h3' => 'One price for the whole team', 'p' => 'For five people paid every two weeks, the per-employee fees alone come to about $' . $qbd_enh_five_year . ' a year on Enhanced and $' . $qbd_ast_five_year . ' on Assisted, before the Enterprise subscription. Argo Books Premium with payroll is $' . $argo_payroll_yearly . ' a year in total, books included.'],
    ],

    'honest' => [
        'If you are on QuickBooks Desktop 2024 with an active payroll subscription, nothing forces you to move today. Intuit still supports the 2024 version and has not set an end date, and if you rely on direct deposit, or on Assisted Payroll filing and paying for you, staying is reasonable. Check Intuit\'s discontinuation policy once a year, because payroll stops calculating taxes on the day a version loses support.',
        'Argo Books does not file or pay anything for you, and it does not pay your staff by direct deposit. It works out every figure, prints the W-2s, builds the file the SSA accepts and fills in worksheets for Form 941, Form 940 and your state returns, then shows what each agency is owed and when. You file and deposit yourself.',
        'Argo Books fits if you want to keep payroll on your own computer, you are comfortable filing and depositing, and you would rather not buy Enterprise to get Desktop payroll or pay more each time you hire.',
    ],

    'related' => [
        'quickbooks-payroll-alternatives-us',
        'gusto-alternatives',
        'adp-alternatives',
        'argo-books-vs-quickbooks',
        'sage-50-alternatives',
    ],

    'faqs' => [
        ['q_html' => 'Is QuickBooks Desktop Payroll being discontinued?', 'a_html' => '<p>Not switched off, but no longer sold on its own to new customers. Intuit stopped selling Enhanced Payroll, along with Desktop Pro Plus, Premier Plus and Mac Plus, to new US subscribers after September 30, 2024, and existing subscribers can keep renewing. Payroll Basic and Standard are no longer offered, and Intuit moves their subscribers to Enhanced at renewal, with notice about 30 days before.</p>
                            <p>New customers can still get Desktop payroll inside QuickBooks Enterprise: Enhanced is included with Gold and Platinum, and Assisted with Diamond. Our guide on <a href="/quickbooks-desktop-discontinued/">QuickBooks Desktop being discontinued</a> covers the rest of the Desktop range.</p>'],
        ['q_html' => 'What happens to my payroll when my QuickBooks Desktop version loses support?', 'a_html' => '<p>Intuit\'s payroll FAQ says:</p>
                            <ul>
                            <li><strong>Basic and Enhanced:</strong> paychecks stop calculating taxes, you cannot send payroll or direct deposits, Enhanced can no longer e-file and e-pay, and the subscription is switched off with a refund for the unused part.</li>
                            <li><strong>Assisted:</strong> payroll and direct deposits stop, Intuit files and pays the taxes for the final quarter, and after that it is not responsible for that year\'s returns or W-2s. There is no refund.</li>
                            </ul>
                            <p>The 2023 versions lost support after May 31, 2026. The 2024 version is still supported, with no end date published.</p>'],
        ['q_html' => 'How much does QuickBooks Desktop Payroll cost?', 'a_html' => '<p>For a new customer, Desktop payroll comes with QuickBooks Enterprise, and the payroll fees are charged per employee on top of the Enterprise subscription:</p>
                            <ul>
                            <li><strong>Enhanced, with Enterprise Gold or Platinum:</strong> $' . $qbd_enh_per . ' per employee a month for 1 to 9 employees, falling at higher headcounts. You file the taxes yourself.</li>
                            <li><strong>Assisted, with Enterprise Diamond:</strong> $' . $qbd_ast_per . ' per employee per pay period. Intuit files and pays the taxes. Diamond is sold monthly only.</li>
                            </ul>
                            <p>Existing Enhanced subscribers renewing on their own pay a base subscription plus a fee for each active employee each month. Argo Books Premium with payroll is $' . $argo_payroll_monthly . ' CAD a month or $' . $argo_payroll_yearly . ' a year, with no fee per employee.</p>'],
        ['q_html' => 'Is there payroll software that runs on my computer instead of in the cloud?', 'a_html' => '<p>Yes. Argo Books is a desktop app for Windows, macOS and Linux, and its payroll keeps your employees, pay runs and year-end forms in the company file on your computer. It runs US payroll in all 50 states and Washington, DC, with federal, state and local taxes, on the $' . $argo_payroll_monthly . ' CAD a month Premium with payroll plan.</p>
                            <p>Pay runs work offline once the rate edition for the period is downloaded. The only other time payroll goes online is if you click "Find from address" to look up a local tax area, which sends that one street address to the US Census Bureau.</p>'],
        ['q_html' => 'Can I move from QuickBooks Desktop to Argo Books?', 'a_html' => '<p>Yes. Export your customer and supplier contact lists, item listing, open invoices and a sales or transaction detail report from QuickBooks Desktop to Excel, then choose QuickBooks in Argo Books\' Import menu and add them all at once. The <a href="/documentation/pages/features/quickbooks-import.php">Import from QuickBooks documentation</a> lists each report.</p>
                            <p>Pay history does not come across. Add each employee with their W-4 and state form details, and enter what they were already paid this year under "Earlier this year", which counts toward every wage base and into the W-2s. The start of a quarter is the tidiest point to switch, because that quarter\'s Form 941 then comes from one program. Run one pay period in both and compare before you cancel anything.</p>'],
        ['q_html' => 'Will Argo Books file my payroll taxes or pay my staff by direct deposit?', 'a_html' => '<p>No. It prints the W-2s and W-3, builds the file the SSA accepts for upload through Business Services Online, makes W-2c corrections, and fills in worksheets for Form 941, Form 940 and your state and local returns with the form\'s line numbers. It also shows what each agency is owed and the date it is due, from the deposit schedules you set. You file, deposit and pay your staff from your own bank.</p>
                            <p>If you want the taxes filed for you, Assisted Payroll does that, and <a href="../quickbooks-payroll-alternatives-us/">QuickBooks Payroll alternatives (US)</a> compares the online services that do too.</p>'],
    ],

    'cta_h2' => 'Keep payroll on your own computer',
    'cta_p' => 'Download Argo Books free. Premium, payroll included, is free to try for 14 days with no card, so you can add your staff and run a pay period you have already run in QuickBooks Desktop, then compare the two.',
];
