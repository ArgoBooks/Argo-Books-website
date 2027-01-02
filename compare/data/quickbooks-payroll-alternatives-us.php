<?php
// compare/data/quickbooks-payroll-alternatives-us.php
//
// Content for /compare/quickbooks-payroll-alternatives-us/. Layout lives in
// compare/compare-page.php; the price chart in compare/mockups/.
//
// The Canadian edition has its own page at /compare/quickbooks-payroll-alternatives/, and competitors.json holds every US price converted to CAD.

if (!defined('ARGO_TEMPLATE_RENDER')) {
    http_response_code(404);
    exit;
}

$us = get_competitors();
$qb = $us['quickbooks-payroll-us']['plans'];

// Also read by compare/mockups/quickbooks-payroll-alternatives-us.php.
$qbus_base       = competitor_price('quickbooks-payroll-us', 'payroll');
$qbus_per        = number_format($qb['payroll']['per_employee'], 2);
$qbus_prem       = competitor_price('quickbooks-payroll-us', 'premium');
$qbus_prem_per   = number_format($qb['premium']['per_employee'], 2);
$qbus_elite      = competitor_price('quickbooks-payroll-us', 'elite');
$qbus_elite_per  = number_format($qb['elite']['per_employee'], 2);
$qbus_state      = competitor_price('quickbooks-payroll-us', 'extra_state');
$qbus_one        = payroll_monthly_cost('quickbooks-payroll-us', 'payroll', 1);
$qbus_five       = payroll_monthly_cost('quickbooks-payroll-us', 'payroll', 5);
$qbus_prem_five  = payroll_monthly_cost('quickbooks-payroll-us', 'premium', 5);
$qbus_elite_five = payroll_monthly_cost('quickbooks-payroll-us', 'elite', 5);
$qbus_gap_year   = ($qbus_five - $argo_payroll_monthly) * 12;

$gusto_base      = competitor_price('gusto', 'simple');
$gusto_per       = number_format($us['gusto']['plans']['simple']['per_employee'], 2);
$gusto_five      = payroll_monthly_cost('gusto', 'simple', 5);

$onpay_base      = competitor_price('onpay', 'payroll');
$onpay_per       = number_format($us['onpay']['plans']['payroll']['per_employee'], 2);
$onpay_five      = payroll_monthly_cost('onpay', 'payroll', 5);

$pat             = $us['patriot']['plans'];
$pat_basic       = competitor_price('patriot', 'basic');
$pat_basic_per   = number_format($pat['basic']['per_employee'], 2);
$pat_full        = competitor_price('patriot', 'full');
$pat_full_per    = number_format($pat['full']['per_employee'], 2);
$pat_basic_one   = payroll_monthly_cost('patriot', 'basic', 1);
$pat_basic_five  = payroll_monthly_cost('patriot', 'basic', 5);
$pat_full_five   = payroll_monthly_cost('patriot', 'full', 5);

$usd_rate        = $us['quickbooks-payroll-us']['exchange_rate'];
$usd_rate_date   = date('F j, Y', strtotime($us['quickbooks-payroll-us']['rate_checked']));

return [
    'competitor' => 'QuickBooks Payroll',

    'breadcrumb' => 'QuickBooks Payroll alternatives (US)',
    'title' => 'QuickBooks Payroll Alternatives US: Gusto, ADP, OnPay, Patriot',
    'meta_description' => 'QuickBooks Workforce Payroll is $' . $qbus_base . ' a month plus $' . $qbus_per . ' per employee (CAD). Compare Gusto, ADP, OnPay, Patriot and Argo Books Premium with payroll: US payroll in all 50 states for $' . $argo_payroll_monthly . ' CAD a month flat.',
    'meta_keywords' => 'QuickBooks Payroll alternatives, QuickBooks Payroll alternative US, QuickBooks Payroll pricing, QuickBooks Workforce pricing, QuickBooks Workforce alternatives, QuickBooks Payroll Core, QuickBooks Payroll Premium, QuickBooks Payroll Elite, cheaper than QuickBooks Payroll, QuickBooks Payroll vs Gusto, small business payroll software, US payroll software, flat rate payroll, payroll without per employee fees, W-2 software',
    'og_title' => 'QuickBooks Payroll alternatives for US small businesses',
    'og_description' => 'QuickBooks charges a monthly fee, then a fee for every employee, then more for each extra state. Argo Books runs US payroll in all 50 states and DC for one flat price. Compared on price, taxes and what each one files for you.',

    'hero_h1' => 'QuickBooks Payroll alternatives in the US',
    'hero_subtitle' => 'QuickBooks sells US payroll as QuickBooks Workforce, and its Workforce Payroll plan is $' . $qbus_base . ' a month plus $' . $qbus_per . ' for every employee. Here is how Gusto, ADP, OnPay, Patriot and Argo Books compare, with Argo Books Premium with payroll doing your books and US payroll in every state for $' . $argo_payroll_monthly . ' CAD a month flat.',

    'differences_h2' => 'What does QuickBooks Payroll cost in the US?',
    'differences_desc' => 'Workforce Payroll is $' . $qbus_base . ' a month plus $' . $qbus_per . ' per employee, which is $' . number_format($qbus_five) . ' a month at five staff. Workforce Premium is $' . $qbus_prem . ' plus $' . $qbus_prem_per . ', and Workforce Elite is $' . $qbus_elite . ' plus $' . $qbus_elite_per . '. On Payroll and Premium each extra state is another $' . $qbus_state . ' a month, and QuickBooks Online for your books is a separate subscription. These are the regular prices, not the introductory offer. Argo Books Premium with payroll is $' . $argo_payroll_monthly . ' a month at five staff and at fifty, books included. All amounts on this page are in Canadian dollars, converted from the US dollar prices each company publishes at the Bank of Canada rate of ' . $usd_rate . ' on ' . $usd_rate_date . '.',
    'why_h3' => 'Why look at Argo Books instead?',
    'why_list' => [
        '<strong>Hiring does not change the bill.</strong> QuickBooks charges $' . $qbus_per . ' per employee every month on Workforce Payroll, and more on the higher plans. Argo Books has no per-employee fee, so the gap widens with every person you take on.',
        '<strong>Roughly $' . number_format($qbus_gap_year) . ' a year less at five employees</strong>, against the regular Workforce Payroll rate.',
        '<strong>Every state on one plan, at no extra charge.</strong> All 50 states and Washington, DC, with staff in different states on the same pay run and no fee for each added state.',
        '<strong>Local taxes on every plan.</strong> New York City, Pennsylvania, Ohio and other local taxes are worked out from the ZIP code, with nothing to upgrade.',
        '<strong>Your books and payroll in one place.</strong> Approving a pay run records the wages in your books, so there is no second subscription for the accounting.',
    ],

    // Feature, Argo Free, Argo Premium with payroll, QuickBooks Workforce Payroll.
    'table_argo_label' => 'Argo Books Premium with payroll',
    'table_argo_sub' => '$' . $argo_payroll_monthly . ' CAD/month, books + payroll',
    'table_competitor_sub' => 'Workforce Payroll: $' . $qbus_base . ' + $' . $qbus_per . '/employee',
    'table_rows' => [
        ['Federal income tax, Social Security &amp; Medicare', 'no', 'yes', 'yes'],
        ['State payroll taxes', 'no', 'yes', 'yes'],
        ['Local taxes worked out', 'no', 'yes', 'yes'],
        ['Staff in more than one state', 'no', 'yes', '$' . $qbus_state . '/month per extra state'],
        ['Pay stubs', 'no', 'yes', 'yes'],
        ['W-2s and the W-3', 'no', 'yes', 'yes'],
        ['1099-NEC forms for contractors', 'yes', 'yes', 'yes'],
        ['Form 941, 940 &amp; state return figures', 'no', 'Worksheets', 'yes'],
        ['Files and pays federal and state taxes for you', 'no', 'no', 'yes'],
        ['Files and pays local taxes for you', 'no', 'no', 'From Premium'],
        ['Direct deposit to staff', 'no', 'no', 'Next day'],
        ['Tax penalty protection', 'no', 'no', 'Elite only'],
        ['Accounting included, not a separate plan', 'yes', 'yes', 'no'],
        ['Flat price, unlimited employees', 'yes', 'yes', 'no'],
        ['Works offline', 'yes', 'yes', 'no'],
        ['Staff data stored locally', 'yes', 'yes', 'no'],
    ],

    'pros_cons_h2' => 'Argo Books vs QuickBooks Payroll: pros &amp; cons',
    'argo_pros' => [
        '<strong>One flat $' . $argo_payroll_monthly . ' CAD a month</strong> on Premium with payroll, covering the books and US payroll together',
        '<strong>No per-employee or per-state fee</strong>, so hiring or a second state does not change the bill',
        '<strong>Federal, state and local taxes</strong> in all 50 states and DC, with new rates arriving without an app update',
        '<strong>Staff records held locally</strong> rather than in a cloud account',
        '<strong>Runs offline</strong> as a native desktop app for Windows, macOS, and Linux',
    ],
    'argo_cons' => [
        'You file the returns and make the tax deposits yourself, using its W-2s, SSA file and return worksheets',
        'No direct deposit, so paying staff is still a transfer from your bank',
        'No after-tax deductions such as a Roth 401(k) or wage garnishments',
        'An employee who works in more than one state in the same pay is not covered',
        'No benefits or HR tools, and no mobile app',
    ],
    'competitor_cons' => [
        '<strong>Priced per employee</strong> on top of the base fee, so the monthly bill grows with every hire',
        '<strong>$' . $qbus_state . ' a month for each extra state</strong> on Workforce Payroll and Premium',
        '<strong>Local taxes are not paid or filed</strong> on Workforce Payroll, only calculated, so filing them for you means moving to Premium',
    ],
    'competitor_pros' => [
        'Files Forms 941 and 940 and the W-2s for you, and pays your federal and state payroll taxes',
        'Direct deposit built in: next day on Workforce Payroll, same day on Premium and Elite',
        'Tax penalty protection on Elite, up to US$25,000 a year',
        'Time tracking and HR tools on the higher plans, and an app where your team sees their pay and W-2s',
    ],

    'key_h2' => 'The same paycheck, priced per head',
    'key_desc' => 'QuickBooks works out US payroll taxes and files them for you, and for many businesses that is worth paying for. What brings people to a comparison page is usually the bill: a base fee, then more for every employee, then more for every extra state.',
    'key_cards' => [
        ['icon' => 'subscription', 'h3' => 'One price, whatever the headcount', 'p' => 'Books, payroll and staff are the same $' . $argo_payroll_monthly . ' a month on Argo Books Premium with payroll. There is no plan tier tied to how many people you employ or where they work.'],
        ['icon' => 'users', 'h3' => 'Hiring is free', 'p' => 'At $' . $qbus_per . ' per employee a month, taking on four people adds about $' . number_format($qb['payroll']['per_employee'] * 4 * 12) . ' a year to a QuickBooks Workforce Payroll bill. In Argo Books it adds nothing.'],
        ['icon' => 'map-pin', 'h3' => 'Every state, and the local taxes', 'p' => 'State income tax, state unemployment, programs such as California SDI and New York paid family leave, and city, county and school district taxes, each stopping at its own wage base.'],
    ],

    'honest' => [
        'QuickBooks Payroll does one thing Argo Books does not: it files your federal and state returns, deposits the taxes and pays your staff by direct deposit, and from Workforce Premium it handles local taxes too. Workforce Elite adds tax penalty protection and a personal HR advisor. Argo Books works out every figure, prints the W-2s, builds the file the SSA accepts and fills in worksheets for Form 941, Form 940 and your state returns, then tells you what is owed and when. You file and pay yourself.',
        'If you already keep your books in QuickBooks Online and would rather a missed deposit was somebody else\'s problem, staying is reasonable. If it is the per-employee fee you want to leave, Gusto, OnPay and Patriot Full Service also file for you, and the closest match to how Argo Books works is Patriot Basic Payroll, which leaves the filing to you, at $' . number_format($pat_basic_one, 2) . ' a month for one employee plus $' . $pat_basic_per . ' for each person after that.',
        'Argo Books is the better fit if you are comfortable filing and paying yourself, you want your books and payroll in the same place, and the growing monthly bill is what actually bothers you.',
    ],

    'related' => [
        'gusto-alternatives',
        'adp-alternatives',
        'quickbooks-desktop-payroll-alternatives',
        'argo-books-vs-quickbooks',
        'quickbooks-payroll-alternatives',
        'zipbooks-alternatives',
    ],

    'faqs' => [
        ['q_html' => 'How much does QuickBooks Payroll cost in the US?', 'a_html' => '<p>QuickBooks sells US payroll as QuickBooks Workforce, at a monthly fee plus a fee for every employee:</p>
                            <ul>
                            <li><strong>Workforce Payroll:</strong> $' . $qbus_base . ' a month plus $' . $qbus_per . ' per employee, which is $' . number_format($qbus_five) . ' a month at five staff. Next-day direct deposit.</li>
                            <li><strong>Workforce Premium:</strong> $' . $qbus_prem . ' a month plus $' . $qbus_prem_per . ' per employee, adding same-day direct deposit, time tracking and local tax filing. $' . number_format($qbus_prem_five) . ' at five staff.</li>
                            <li><strong>Workforce Elite:</strong> $' . $qbus_elite . ' a month plus $' . $qbus_elite_per . ' per employee, adding tax penalty protection and a personal HR advisor. $' . number_format($qbus_elite_five) . ' at five staff.</li>
                            </ul>
                            <p>Each extra state is $' . $qbus_state . ' a month on Payroll and Premium, and QuickBooks Online is a separate subscription. Argo Books Premium with payroll is $' . $argo_payroll_monthly . ' CAD a month for the books and payroll together, with no per-employee fee.</p>'],
        ['q_html' => 'What are the best QuickBooks Payroll alternatives for a small business?', 'a_html' => '<p>These are the main US payroll options for a small business, with regular monthly prices:</p>
                            <ul>
                            <li><strong>Gusto:</strong> Simple is $' . $gusto_base . ' a month plus $' . $gusto_per . ' per person, for payroll in one state. Full service. <a href="../gusto-alternatives/">Gusto alternatives</a> compares it in more detail.</li>
                            <li><strong>ADP RUN:</strong> full service, priced by quote only. See <a href="../adp-alternatives/">ADP alternatives</a>.</li>
                            <li><strong>OnPay:</strong> one plan at $' . $onpay_base . ' a month plus $' . $onpay_per . ' per person, full service.</li>
                            <li><strong>Patriot Payroll:</strong> Basic is $' . $pat_basic . ' plus $' . $pat_basic_per . ' per worker, and you file and deposit the taxes yourself. Full Service is $' . $pat_full . ' plus $' . $pat_full_per . ' per worker for one state.</li>
                            <li><strong>Argo Books:</strong> Premium with payroll is $' . $argo_payroll_monthly . ' a month flat for accounting and payroll, however many people you pay.</li>
                            </ul>
                            <p>At five employees that works out to $' . number_format($qbus_five) . ' for QuickBooks Workforce Payroll, $' . number_format($gusto_five) . ' for Gusto Simple, $' . number_format($onpay_five) . ' for OnPay, $' . number_format($pat_full_five) . ' for Patriot Full Service and $' . number_format($pat_basic_five) . ' for Patriot Basic.</p>'],
        ['q_html' => 'Does QuickBooks Payroll file local taxes?', 'a_html' => '<p>On Workforce Premium and Elite, yes. On Workforce Payroll, QuickBooks calculates local taxes but does not pay or file them, so you do that yourself or upgrade.</p>
                            <p>Argo Books works out local taxes on its one plan, including New York City and Yonkers, Pennsylvania\'s earned income and local services taxes, Ohio cities and school districts, Michigan cities, Indiana and Maryland counties, Kentucky occupational taxes and Oregon\'s transit taxes, found from each address\'s ZIP code. As with its federal and state figures, you file and pay them yourself.</p>'],
        ['q_html' => 'Will Argo Books file my payroll taxes and W-2s?', 'a_html' => '<p>No. It prints the W-2s and W-3, builds the file the SSA accepts for upload through Business Services Online, makes W-2c corrections, and fills in worksheets for Form 941, Form 940 and your state withholding and unemployment returns with the form\'s line numbers. You file the returns and make the deposits with the IRS, your state and any local tax collector yourself.</p>
                            <p>It also tells you what each agency is owed and the date it is due, from the deposit schedules you set, so the deposit is not a number you have to work out.</p>'],
        ['q_html' => 'Do I need QuickBooks Online to use Argo Books payroll?', 'a_html' => '<p>No. Payroll is part of Argo Books itself, and approving a pay run records the wages in your Argo Books accounts. Premium with payroll is one subscription for the books and payroll, with nothing else to connect.</p>'],
        ['q_html' => 'Can I switch from QuickBooks Payroll partway through the year?', 'a_html' => '<p>Yes. Enter what each employee was already paid this year under "Earlier this year" on their employee record, and Argo Books counts it toward every wage base and annual limit and into the W-2s and quarterly worksheets. The start of a quarter is the tidiest point, because your Form 941 for that quarter then comes from one system.</p>
                            <p>Whichever point you pick, run one pay period in both and compare before you cancel anything.</p>'],
        ['q_html' => 'Can Argo Books pay my staff by direct deposit?', 'a_html' => '<p>No. Argo Books works out the pay, prints the pay stubs and records the wages in your books, and you pay each person from your own bank. If direct deposit from the payroll tool matters to you, that is a genuine reason to stay with QuickBooks or choose Gusto, OnPay or Patriot.</p>'],
    ],

    'cta_h2' => 'Add up what payroll is really costing you',
    'cta_p' => 'Take your headcount, the per-employee fee and any extra states on your QuickBooks plan, then download Argo Books free and run a pay period you have already run.',
];
