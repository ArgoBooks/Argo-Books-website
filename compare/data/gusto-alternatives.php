<?php
// compare/data/gusto-alternatives.php
//
// Content for /compare/gusto-alternatives/. Layout lives in
// compare/compare-page.php; the price chart in compare/mockups/.
//
// Every provider here publishes in USD, and competitors.json holds their prices converted to CAD.

if (!defined('ARGO_TEMPLATE_RENDER')) {
    http_response_code(404);
    exit;
}

$us = get_competitors();

// Also read by compare/mockups/gusto-alternatives.php.
$gusto_base     = competitor_price('gusto', 'simple');
$gusto_per      = number_format($us['gusto']['plans']['simple']['per_employee'], 2);
$gusto_plus     = competitor_price('gusto', 'plus');
$gusto_plus_per = number_format($us['gusto']['plans']['plus']['per_employee'], 2);
$gusto_prem     = competitor_price('gusto', 'premium');
$gusto_prem_per = number_format($us['gusto']['plans']['premium']['per_employee'], 2);
$gusto_one      = payroll_monthly_cost('gusto', 'simple', 1);
$gusto_five     = payroll_monthly_cost('gusto', 'simple', 5);
$gusto_plus_five = payroll_monthly_cost('gusto', 'plus', 5);
$gusto_gap_year = ($gusto_five - $argo_payroll_monthly) * 12;

$qbus_base      = competitor_price('quickbooks-payroll-us', 'payroll');
$qbus_per       = number_format($us['quickbooks-payroll-us']['plans']['payroll']['per_employee'], 2);
$qbus_prem      = competitor_price('quickbooks-payroll-us', 'premium');
$qbus_prem_per  = number_format($us['quickbooks-payroll-us']['plans']['premium']['per_employee'], 2);
$qbus_five      = payroll_monthly_cost('quickbooks-payroll-us', 'payroll', 5);

$onpay_base     = competitor_price('onpay', 'payroll');
$onpay_per      = number_format($us['onpay']['plans']['payroll']['per_employee'], 2);
$onpay_five     = payroll_monthly_cost('onpay', 'payroll', 5);

$pat            = $us['patriot']['plans'];
$pat_basic      = competitor_price('patriot', 'basic');
$pat_basic_per  = number_format($pat['basic']['per_employee'], 2);
$pat_full       = competitor_price('patriot', 'full');
$pat_full_per   = number_format($pat['full']['per_employee'], 2);
$pat_state      = competitor_price('patriot', 'extra_state');
$pat_basic_one  = payroll_monthly_cost('patriot', 'basic', 1);
$pat_basic_five = payroll_monthly_cost('patriot', 'basic', 5);
$pat_full_five  = payroll_monthly_cost('patriot', 'full', 5);

$usd_rate       = $us['gusto']['exchange_rate'];
$usd_rate_date  = date('F j, Y', strtotime($us['gusto']['rate_checked']));

return [
    'competitor' => 'Gusto',

    'breadcrumb' => 'Gusto alternatives',
    'title' => 'Gusto Alternatives: QuickBooks Payroll, ADP RUN, OnPay, Patriot',
    'meta_description' => 'Gusto Simple is $' . $gusto_base . ' a month plus $' . $gusto_per . ' per person (CAD). Compare QuickBooks Payroll, ADP RUN, OnPay, Patriot and Argo Books Premium with payroll: US payroll in all 50 states for $' . $argo_payroll_monthly . ' CAD a month flat.',
    'meta_keywords' => 'Gusto alternatives, Gusto alternative, Gusto pricing, cheaper than Gusto, Gusto vs OnPay, Gusto vs QuickBooks Payroll, ADP RUN alternatives, Patriot Payroll, OnPay payroll, small business payroll software, US payroll software, payroll without per employee fees, flat rate payroll, W-2 software, Form 941 worksheet',
    'og_title' => 'Gusto alternatives for US small businesses',
    'og_description' => 'Gusto, QuickBooks, OnPay and Patriot all charge a monthly fee plus a fee for every person you pay. Argo Books runs US payroll in all 50 states and DC for one flat price. Compared on price, taxes and what each one files for you.',

    'hero_h1' => 'Gusto alternatives',
    'hero_subtitle' => 'Gusto Simple is $' . $gusto_base . ' a month plus $' . $gusto_per . ' for every person you pay. Here is how QuickBooks Payroll, ADP RUN, OnPay, Patriot and Argo Books compare, with Argo Books Premium with payroll doing your books and US payroll in every state for $' . $argo_payroll_monthly . ' CAD a month flat.',

    'differences_h2' => 'What does Gusto cost?',
    'differences_desc' => 'Gusto Simple is $' . $gusto_base . ' a month plus $' . $gusto_per . ' per person, which is $' . number_format($gusto_five) . ' a month at five staff. Paying people in more than one state, time tracking and next-day pay start at Plus, which is $' . $gusto_plus . ' plus $' . $gusto_plus_per . ' per person. Argo Books Premium with payroll is $' . $argo_payroll_monthly . ' a month at five staff and at fifty, books included. All amounts on this page are in Canadian dollars, converted from the US dollar prices each company publishes at the Bank of Canada rate of ' . $usd_rate . ' on ' . $usd_rate_date . '.',
    'why_h3' => 'Why look at Argo Books instead?',
    'why_list' => [
        '<strong>Hiring does not change the bill.</strong> Gusto charges $' . $gusto_per . ' per person every month on top of the base fee. Argo Books has no per-employee fee, so the gap widens with every person you take on.',
        '<strong>Roughly $' . number_format($gusto_gap_year) . ' a year less at five employees</strong>, against Gusto Simple\'s published rate.',
        '<strong>Every state on one plan.</strong> All 50 states and Washington, DC, with local taxes such as New York City, Pennsylvania and Ohio found from the ZIP code, and staff in different states on the same pay run.',
        '<strong>Your books and payroll in one place.</strong> Approving a pay run records the wages in your books, so there is no second subscription for the accounting.',
        '<strong>Your staff records stay on your computer.</strong> Social Security numbers and salaries are written locally instead of held in a cloud account.',
    ],

    // Feature, Argo Free, Argo Premium with payroll, Gusto Simple.
    'table_argo_label' => 'Argo Books Premium with payroll',
    'table_argo_sub' => '$' . $argo_payroll_monthly . ' CAD/month, books + payroll',
    'table_competitor_sub' => 'Simple: $' . $gusto_base . ' + $' . $gusto_per . '/person',
    'table_rows' => [
        ['Federal income tax, Social Security &amp; Medicare', 'no', 'yes', 'yes'],
        ['All 50 states and Washington, DC', 'no', 'yes', 'yes'],
        ['Local taxes (New York City, Pennsylvania, Ohio and more)', 'no', 'yes', 'yes'],
        ['Staff in different states on one plan', 'no', 'yes', 'From Plus'],
        ['401(k), SIMPLE IRA, HSA &amp; Section 125 before tax', 'no', 'yes', 'yes'],
        ['Cash and card tips', 'no', 'yes', 'yes'],
        ['Paid sick leave hours on the pay stub', 'no', 'yes', 'yes'],
        ['Pay stubs', 'no', 'yes', 'yes'],
        ['W-2s and the SSA file', 'no', 'yes', 'yes'],
        ['Form 941, 940 &amp; state return figures', 'no', 'Worksheets', 'yes'],
        ['1099-NEC forms for contractors', 'yes', 'yes', 'yes'],
        ['Files and pays your payroll taxes for you', 'no', 'no', 'yes'],
        ['Direct deposit to staff', 'no', 'no', 'yes'],
        ['Accounting included, not a separate plan', 'yes', 'yes', 'no'],
        ['Flat price, unlimited employees', 'yes', 'yes', 'no'],
        ['Works offline', 'yes', 'yes', 'no'],
        ['Staff data stored locally', 'yes', 'yes', 'no'],
    ],

    'pros_cons_h2' => 'Argo Books vs Gusto: pros &amp; cons',
    'argo_pros' => [
        '<strong>One flat $' . $argo_payroll_monthly . ' CAD a month</strong> on Premium with payroll, covering the books and US payroll together',
        '<strong>No per-employee fee</strong>, so hiring does not change the bill',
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
        '<strong>Priced per person</strong> on top of the base fee, so the monthly bill grows with every hire',
        '<strong>One state on Simple</strong>, so staff in a second state mean moving to Plus at $' . $gusto_plus . ' plus $' . $gusto_plus_per . ' per person',
        '<strong>Payroll only</strong>, so your books are a separate subscription that Gusto connects to',
    ],
    'competitor_pros' => [
        'Files and pays your federal, state and local payroll taxes for you, including Forms 940 and 941',
        'Direct deposit built in, so staff are paid without a separate transfer',
        'W-2s and 1099s filed for you at year end',
        'HR tools and same-day pay on its higher plans',
    ],

    'key_h2' => 'The same paycheck, priced per head',
    'key_desc' => 'Gusto works out US payroll taxes correctly and files them for you, and for many businesses that is worth paying for. What brings people to a comparison page is usually the bill: a base fee, then more for every person, every month.',
    'key_cards' => [
        ['icon' => 'subscription', 'h3' => 'One price, whatever the headcount', 'p' => 'Books, payroll and staff are the same $' . $argo_payroll_monthly . ' a month on Argo Books Premium with payroll. There is no plan tier tied to how many people you employ.'],
        ['icon' => 'users', 'h3' => 'Hiring is free', 'p' => 'At $' . $gusto_per . ' per person a month, taking on four people adds about $' . number_format($us['gusto']['plans']['simple']['per_employee'] * 4 * 12) . ' a year to a Gusto bill. In Argo Books it adds nothing.'],
        ['icon' => 'map-pin', 'h3' => 'Every state, and the local taxes', 'p' => 'State income tax, state unemployment, programs such as California SDI and New York paid family leave, and city, county and school district taxes, each stopping at its own wage base.'],
    ],

    'honest' => [
        'Gusto, OnPay, QuickBooks Payroll, ADP RUN and Patriot Full Service all do one thing Argo Books does not: they file your returns and deposit your payroll taxes with the IRS, your state and, on most plans, your local tax collectors, and they pay your staff by direct deposit. Argo Books works out every figure, prints the W-2s, builds the file the SSA accepts and fills in worksheets for Form 941, Form 940 and your state returns, then tells you what is owed and when. You file and pay yourself.',
        'If you would rather a missed deposit was somebody else\'s problem, a full-service provider is worth its per-person fee. The closest match to how Argo Books works is Patriot Basic Payroll, which also leaves the filing to you. With one employee it costs $' . number_format($pat_basic_one, 2) . ' a month against $' . $argo_payroll_monthly . ' for Argo Books, and each person after that adds $' . $pat_basic_per . '.',
        'Argo Books is the better fit if you are comfortable filing and paying yourself, you want your books and payroll in the same place, and the growing monthly bill is what actually bothers you.',
    ],

    'related' => [
        'adp-alternatives',
        'quickbooks-payroll-alternatives-us',
        'quickbooks-payroll-alternatives',
        'argo-books-vs-quickbooks',
        'zipbooks-alternatives',
        'argo-books-vs-wagepoint',
        'payworks-alternatives',
    ],

    'faqs' => [
        ['q_html' => 'How much does Gusto cost?', 'a_html' => '<p>Gusto charges a monthly fee plus a fee for every person you pay:</p>
                            <ul>
                            <li><strong>Simple:</strong> $' . $gusto_base . ' a month plus $' . $gusto_per . ' per person, which is $' . number_format($gusto_five) . ' a month at five staff. Payroll in one state.</li>
                            <li><strong>Plus:</strong> $' . $gusto_plus . ' a month plus $' . $gusto_plus_per . ' per person, adding payroll in several states, time tracking and next-day pay. $' . number_format($gusto_plus_five) . ' at five staff.</li>
                            <li><strong>Premium:</strong> $' . $gusto_prem . ' a month plus $' . $gusto_prem_per . ' per person, adding HR tools and premium support.</li>
                            </ul>
                            <p>Contractors paid through Gusto are billed at the same per-person fee. Argo Books Premium with payroll is $' . $argo_payroll_monthly . ' CAD a month for the books and payroll together, with no per-employee fee.</p>'],
        ['q_html' => 'What are the best Gusto alternatives for a small business?', 'a_html' => '<p>These are the main US payroll options for a small business, with regular monthly prices:</p>
                            <ul>
                            <li><strong>QuickBooks Payroll:</strong> Workforce Payroll is $' . $qbus_base . ' a month plus $' . $qbus_per . ' per employee, and Workforce Premium is $' . $qbus_prem . ' plus $' . $qbus_prem_per . '. Full service, with QuickBooks Online as a separate subscription. <a href="../quickbooks-payroll-alternatives-us/">QuickBooks Payroll alternatives (US)</a> compares it in more detail, and the Canadian edition is covered in <a href="../quickbooks-payroll-alternatives/">QuickBooks Payroll alternatives</a>.</li>
                            <li><strong>ADP RUN:</strong> full service, priced by quote only, so you learn the cost after talking to sales. See <a href="../adp-alternatives/">ADP alternatives</a>.</li>
                            <li><strong>OnPay:</strong> one plan at $' . $onpay_base . ' a month plus $' . $onpay_per . ' per person, full service.</li>
                            <li><strong>Patriot Payroll:</strong> Basic is $' . $pat_basic . ' plus $' . $pat_basic_per . ' per worker, and you file and deposit the taxes yourself. Full Service is $' . $pat_full . ' plus $' . $pat_full_per . ' per worker for one state, and $' . $pat_state . ' a month for each extra state.</li>
                            <li><strong>Argo Books:</strong> Premium with payroll is $' . $argo_payroll_monthly . ' a month flat for accounting and payroll, however many people you pay.</li>
                            </ul>
                            <p>At five employees that works out to $' . number_format($gusto_five) . ' for Gusto Simple, $' . number_format($onpay_five) . ' for OnPay, $' . number_format($qbus_five) . ' for QuickBooks Workforce Payroll, $' . number_format($pat_full_five) . ' for Patriot Full Service and $' . number_format($pat_basic_five) . ' for Patriot Basic.</p>'],
        ['q_html' => 'What is the cheapest payroll software for a small US business?', 'a_html' => '<p>It depends on how many people you pay, because nearly every provider adds a fee per person.</p>
                            <ul>
                            <li><strong>One employee:</strong> Patriot Basic Payroll is $' . number_format($pat_basic_one, 2) . ' a month and Gusto Simple is $' . number_format($gusto_one, 2) . '. Argo Books Premium with payroll is $' . $argo_payroll_monthly . ' with your books included.</li>
                            <li><strong>Five employees:</strong> Patriot Basic is $' . number_format($pat_basic_five) . ', Gusto Simple is $' . number_format($gusto_five) . ', and Argo Books Premium with payroll is still $' . $argo_payroll_monthly . '.</li>
                            </ul>
                            <p>What changes between them is how much is done for you. Gusto, OnPay and Patriot Full Service file and pay your taxes; Patriot Basic and Argo Books work everything out and leave the filing and the deposits to you.</p>'],
        ['q_html' => 'Will Argo Books file my payroll taxes and W-2s?', 'a_html' => '<p>No. It prints the W-2s and W-3, builds the file the SSA accepts for upload through Business Services Online, and fills in worksheets for Form 941, Form 940 and your state withholding and unemployment returns with the form\'s line numbers. You file the returns and make the deposits with the IRS, your state and any local tax collector yourself.</p>
                            <p>It also tells you what each agency is owed and the date it is due, from the deposit schedules you set, so the deposit is not a number you have to work out.</p>'],
        ['q_html' => 'Does Argo Books handle state and local payroll taxes?', 'a_html' => '<p>Yes. It calculates state income tax in every state that has one, by that state\'s own method and withholding form, plus state unemployment and programs such as California SDI, New Jersey disability and family leave insurance, New York paid family leave and Washington paid family and medical leave.</p>
                            <p>Local taxes are covered too, including New York City and Yonkers, Pennsylvania\'s earned income and local services taxes, Ohio cities and school districts, Michigan cities, Indiana and Maryland counties, Kentucky occupational taxes and Oregon\'s transit taxes. Argo Books finds the local tax areas from each address\'s ZIP code, so you never type a local rate.</p>'],
        ['q_html' => 'Can I switch from Gusto partway through the year?', 'a_html' => '<p>Yes. Enter what each employee was already paid this year under "Earlier this year" on their employee record, and Argo Books counts it toward every wage base and annual limit and into the W-2s and quarterly worksheets. The start of a quarter is the tidiest point, because your Form 941 for that quarter then comes from one system.</p>
                            <p>Whichever point you pick, run one pay period in both and compare before you cancel anything.</p>'],
        ['q_html' => 'Can Argo Books pay my staff by direct deposit?', 'a_html' => '<p>No. Argo Books works out the pay, prints the pay stubs and records the wages in your books, and you pay each person from your own bank. If direct deposit from the payroll tool matters to you, that is a genuine reason to choose Gusto, OnPay or Patriot.</p>'],
    ],

    'cta_h2' => 'Add up what payroll is really costing you',
    'cta_p' => 'Take your headcount and the per-person fee on your current plan, then download Argo Books free and run a pay period you have already run.',
];
