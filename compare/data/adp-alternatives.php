<?php
// compare/data/adp-alternatives.php
//
// Content for /compare/adp-alternatives/. Layout lives in
// compare/compare-page.php; the price chart in compare/mockups/.
//
// ADP publishes no price for RUN, so the only ADP figure on this page is Roll by ADP's, and competitors.json holds every US price converted to CAD.

if (!defined('ARGO_TEMPLATE_RENDER')) {
    http_response_code(404);
    exit;
}

$us = get_competitors();

// Also read by compare/mockups/adp-alternatives.php.
$roll_base      = competitor_price('roll-by-adp', 'payroll');
$roll_per       = number_format($us['roll-by-adp']['plans']['payroll']['per_employee'], 2);
$roll_five      = payroll_monthly_cost('roll-by-adp', 'payroll', 5);
$roll_gap_year  = ($roll_five - $argo_payroll_monthly) * 12;

$gusto_base     = competitor_price('gusto', 'simple');
$gusto_per      = number_format($us['gusto']['plans']['simple']['per_employee'], 2);
$gusto_five     = payroll_monthly_cost('gusto', 'simple', 5);

$qbus_base      = competitor_price('quickbooks-payroll-us', 'payroll');
$qbus_per       = number_format($us['quickbooks-payroll-us']['plans']['payroll']['per_employee'], 2);
$qbus_five      = payroll_monthly_cost('quickbooks-payroll-us', 'payroll', 5);

$onpay_base     = competitor_price('onpay', 'payroll');
$onpay_per      = number_format($us['onpay']['plans']['payroll']['per_employee'], 2);
$onpay_five     = payroll_monthly_cost('onpay', 'payroll', 5);

$pat            = $us['patriot']['plans'];
$pat_basic      = competitor_price('patriot', 'basic');
$pat_basic_per  = number_format($pat['basic']['per_employee'], 2);
$pat_full       = competitor_price('patriot', 'full');
$pat_full_per   = number_format($pat['full']['per_employee'], 2);
$pat_basic_one  = payroll_monthly_cost('patriot', 'basic', 1);
$pat_basic_five = payroll_monthly_cost('patriot', 'basic', 5);
$pat_full_five  = payroll_monthly_cost('patriot', 'full', 5);

$usd_rate       = $us['roll-by-adp']['exchange_rate'];
$usd_rate_date  = date('F j, Y', strtotime($us['roll-by-adp']['rate_checked']));

return [
    'competitor' => 'ADP RUN',

    'breadcrumb' => 'ADP alternatives',
    'title' => 'ADP Alternatives: RUN Powered by ADP vs Gusto, QuickBooks, OnPay',
    'meta_description' => 'ADP gives RUN prices by quote only. Compare it with Gusto, QuickBooks Payroll, OnPay, Patriot and Argo Books Premium with payroll: US payroll in all 50 states for $' . $argo_payroll_monthly . ' CAD a month flat.',
    'meta_keywords' => 'ADP alternatives, ADP alternative, ADP RUN alternatives, RUN Powered by ADP alternatives, ADP payroll pricing, ADP RUN pricing, cheaper than ADP, ADP vs Gusto, ADP vs QuickBooks Payroll, Roll by ADP, small business payroll software, US payroll software, flat rate payroll, payroll without per employee fees, W-2 software',
    'og_title' => 'ADP alternatives for US small businesses',
    'og_description' => 'RUN Powered by ADP is priced by quote. Gusto, QuickBooks, OnPay and Patriot publish a monthly fee plus a fee per person. Argo Books runs US payroll in all 50 states and DC for one flat price. Compared on price, taxes and what each one files for you.',

    'hero_h1' => 'ADP alternatives',
    'hero_subtitle' => 'ADP does not publish a price for RUN, its small-business payroll, so you find out the cost from a sales quote. Here is how Gusto, QuickBooks Payroll, OnPay, Patriot and Argo Books compare, with Argo Books Premium with payroll doing your books and US payroll in every state for $' . $argo_payroll_monthly . ' CAD a month flat.',

    'differences_h2' => 'What does ADP RUN cost?',
    'differences_desc' => 'ADP lists four RUN packages for businesses with 1 to 49 employees, and every one of them leads to a quote request rather than a price. ADP says the cost depends on how often you pay, how many people you pay and what you add, and W-2 and 1099 forms carry an additional fee. Its one published price is for Roll by ADP, a separate chat-based payroll app, at $' . $roll_base . ' a month plus $' . $roll_per . ' per worker, which is $' . number_format($roll_five) . ' a month at five staff. Argo Books Premium with payroll is $' . $argo_payroll_monthly . ' a month at five staff and at fifty, books included. All amounts on this page are in Canadian dollars, converted from the US dollar prices each company publishes at the Bank of Canada rate of ' . $usd_rate . ' on ' . $usd_rate_date . '.',
    'why_h3' => 'Why look at Argo Books instead?',
    'why_list' => [
        '<strong>A price you can read before you sign up.</strong> Argo Books Premium with payroll is $' . $argo_payroll_monthly . ' a month on the pricing page, with no quote, no sales call and no per-employee fee.',
        '<strong>Roughly $' . number_format($roll_gap_year) . ' a year less at five employees</strong>, against the published rate for Roll by ADP.',
        '<strong>Every state on one plan.</strong> All 50 states and Washington, DC, with local taxes such as New York City, Pennsylvania and Ohio found from the ZIP code, and staff in different states on the same pay run.',
        '<strong>Your books and payroll in one place.</strong> Approving a pay run records the wages in your books, so there is no second subscription for the accounting.',
        '<strong>W-2s at no extra charge.</strong> The W-2s, W-3 and the file the SSA accepts are part of the plan, along with W-2c corrections.',
    ],

    // Feature, Argo Free, Argo Premium with payroll, ADP RUN Essential Payroll.
    'table_argo_label' => 'Argo Books Premium with payroll',
    'table_argo_sub' => '$' . $argo_payroll_monthly . ' CAD/month, books + payroll',
    'table_competitor_sub' => 'Essential Payroll: price by quote',
    'table_rows' => [
        ['Federal income tax, Social Security &amp; Medicare', 'no', 'yes', 'yes'],
        ['State and local payroll taxes', 'no', 'yes', 'yes'],
        ['Pay stubs', 'no', 'yes', 'yes'],
        ['W-2s and the SSA file', 'no', 'yes', 'Extra fee'],
        ['1099-NEC forms for contractors', 'yes', 'yes', 'Extra fee'],
        ['Form 941, 940 &amp; state return figures', 'no', 'Worksheets', 'yes'],
        ['Files and pays your payroll taxes for you', 'no', 'no', 'yes'],
        ['Direct deposit to staff', 'no', 'no', 'yes'],
        ['Wage garnishments', 'no', 'no', 'From Enhanced'],
        ['HR support and employee handbook', 'no', 'no', 'From Complete'],
        ['Mobile app', 'no', 'no', 'yes'],
        ['Price published on the website', 'yes', 'yes', 'no'],
        ['Accounting included, not a separate plan', 'yes', 'yes', 'no'],
        ['Flat price, unlimited employees', 'yes', 'yes', 'no'],
        ['Works offline', 'yes', 'yes', 'no'],
        ['Staff data stored locally', 'yes', 'yes', 'no'],
    ],

    'pros_cons_h2' => 'Argo Books vs ADP RUN: pros &amp; cons',
    'argo_pros' => [
        '<strong>One flat $' . $argo_payroll_monthly . ' CAD a month</strong> on Premium with payroll, covering the books and US payroll together',
        '<strong>A published price</strong>, so you know the cost before you start',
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
        '<strong>No published price</strong>, so the cost comes from a quote after a conversation with sales',
        '<strong>W-2 and 1099 forms cost extra</strong> on top of the package',
        '<strong>Payroll only</strong>, so your books are a separate product that RUN connects to',
    ],
    'competitor_pros' => [
        'Calculates, files, deposits and reconciles your payroll taxes for you on every package',
        'Direct deposit built in, so staff are paid without a separate transfer',
        '24/7 live payroll support, and a mobile app for running payroll',
        'HR support, wage garnishment service and hiring tools on the higher packages',
    ],

    'key_h2' => 'Full service, priced by quote',
    'key_desc' => 'RUN calculates, files and deposits your payroll taxes on every package, and for many businesses that is worth paying for. What brings people to a comparison page is usually the bill, and with RUN the bill is something you only learn from a quote.',
    'key_cards' => [
        ['icon' => 'subscription', 'h3' => 'One price, written down', 'p' => 'Books, payroll and staff are the same $' . $argo_payroll_monthly . ' a month on Argo Books Premium with payroll. There is no package to negotiate and no plan tier tied to how many people you employ.'],
        ['icon' => 'users', 'h3' => 'Hiring is free', 'p' => 'At $' . $roll_per . ' per worker a month on Roll by ADP, taking on four people adds about $' . number_format($us['roll-by-adp']['plans']['payroll']['per_employee'] * 4 * 12) . ' a year. In Argo Books it adds nothing.'],
        ['icon' => 'map-pin', 'h3' => 'Every state, and the local taxes', 'p' => 'State income tax, state unemployment, programs such as California SDI and New York paid family leave, and city, county and school district taxes, each stopping at its own wage base.'],
    ],

    'honest' => [
        'ADP RUN, Gusto, OnPay, QuickBooks Payroll and Patriot Full Service all do one thing Argo Books does not: they file your returns and deposit your payroll taxes with the IRS, your state and, on most plans, your local tax collectors, and they pay your staff by direct deposit. ADP adds live support around the clock and HR help on its higher packages. Argo Books works out every figure, prints the W-2s, builds the file the SSA accepts and fills in worksheets for Form 941, Form 940 and your state returns, then tells you what is owed and when. You file and pay yourself.',
        'If you would rather hand payroll to a large provider and never think about a deposit date, RUN is built for that, and the quote may be worth it. If you want full service at a price you can see first, Gusto, OnPay, QuickBooks Payroll and Patriot Full Service all publish theirs. The closest match to how Argo Books works is Patriot Basic Payroll, which also leaves the filing to you, at $' . number_format($pat_basic_one, 2) . ' a month for one employee plus $' . $pat_basic_per . ' for each person after that.',
        'Argo Books is the better fit if you are comfortable filing and paying yourself, you want your books and payroll in the same place, and you would rather read a price than ask for one.',
    ],

    'related' => [
        'gusto-alternatives',
        'quickbooks-payroll-alternatives-us',
        'argo-books-vs-quickbooks',
        'zipbooks-alternatives',
        'quickbooks-payroll-alternatives',
    ],

    'faqs' => [
        ['q_html' => 'How much does ADP RUN cost?', 'a_html' => '<p>ADP does not publish prices for RUN Powered by ADP. Its four packages for businesses with 1 to 49 employees are:</p>
                            <ul>
                            <li><strong>Essential Payroll:</strong> payroll, tax filing, direct deposit and 24/7 live payroll support.</li>
                            <li><strong>Enhanced Payroll:</strong> adds State Unemployment Insurance management, wage garnishment payments, background checks and hiring through ZipRecruiter.</li>
                            <li><strong>Complete Payroll &amp; HR+:</strong> adds live HR support, an employee handbook wizard and salary benchmarks.</li>
                            <li><strong>HR Pro Payroll &amp; HR:</strong> adds legal help, an applicant tracking system and workplace training.</li>
                            </ul>
                            <p>Each one leads to a "Get pricing" request. ADP says the price depends on how often you run payroll, how many people you pay and what you add, and W-2 and 1099 forms are an additional fee. Argo Books Premium with payroll is $' . $argo_payroll_monthly . ' CAD a month for the books and payroll together, with no per-employee fee.</p>'],
        ['q_html' => 'Is Roll by ADP cheaper than RUN?', 'a_html' => '<p>Roll by ADP is the one ADP payroll product with a published price: $' . $roll_base . ' a month plus $' . $roll_per . ' per worker, which is $' . number_format($roll_five) . ' a month at five staff. It is a separate app that you run payroll through by chat, and ADP describes its HR help as basic guidance by chat, against the HR packages RUN offers.</p>
                            <p>RUN has no published price to compare it with, so the only way to know which costs less for your business is to get a RUN quote.</p>'],
        ['q_html' => 'What are the best ADP alternatives for a small business?', 'a_html' => '<p>These are the main US payroll options for a small business, with regular monthly prices:</p>
                            <ul>
                            <li><strong>Gusto:</strong> Simple is $' . $gusto_base . ' a month plus $' . $gusto_per . ' per person, for payroll in one state. Full service. <a href="../gusto-alternatives/">Gusto alternatives</a> compares it in more detail.</li>
                            <li><strong>QuickBooks Payroll:</strong> Workforce Payroll is $' . $qbus_base . ' a month plus $' . $qbus_per . ' per employee, full service, with QuickBooks Online as a separate subscription. See <a href="../quickbooks-payroll-alternatives-us/">QuickBooks Payroll alternatives (US)</a>.</li>
                            <li><strong>OnPay:</strong> one plan at $' . $onpay_base . ' a month plus $' . $onpay_per . ' per person, full service.</li>
                            <li><strong>Patriot Payroll:</strong> Basic is $' . $pat_basic . ' plus $' . $pat_basic_per . ' per worker, and you file and deposit the taxes yourself. Full Service is $' . $pat_full . ' plus $' . $pat_full_per . ' per worker for one state.</li>
                            <li><strong>Argo Books:</strong> Premium with payroll is $' . $argo_payroll_monthly . ' a month flat for accounting and payroll, however many people you pay.</li>
                            </ul>
                            <p>At five employees that works out to $' . number_format($roll_five) . ' for Roll by ADP, $' . number_format($qbus_five) . ' for QuickBooks Workforce Payroll, $' . number_format($gusto_five) . ' for Gusto Simple, $' . number_format($onpay_five) . ' for OnPay, $' . number_format($pat_full_five) . ' for Patriot Full Service and $' . number_format($pat_basic_five) . ' for Patriot Basic.</p>'],
        ['q_html' => 'Will Argo Books file my payroll taxes and W-2s like ADP?', 'a_html' => '<p>No. It prints the W-2s and W-3, builds the file the SSA accepts for upload through Business Services Online, and fills in worksheets for Form 941, Form 940 and your state withholding and unemployment returns with the form\'s line numbers. You file the returns and make the deposits with the IRS, your state and any local tax collector yourself.</p>
                            <p>It also tells you what each agency is owed and the date it is due, from the deposit schedules you set, so the deposit is not a number you have to work out.</p>'],
        ['q_html' => 'Does Argo Books handle state and local payroll taxes?', 'a_html' => '<p>Yes. It calculates state income tax in every state that has one, by that state\'s own method and withholding form, plus state unemployment and programs such as California SDI, New Jersey disability and family leave insurance, New York paid family leave and Washington paid family and medical leave.</p>
                            <p>Local taxes are covered too, including New York City and Yonkers, Pennsylvania\'s earned income and local services taxes, Ohio cities and school districts, Michigan cities, Indiana and Maryland counties, Kentucky occupational taxes and Oregon\'s transit taxes. Argo Books finds the local tax areas from each address\'s ZIP code, so you never type a local rate.</p>'],
        ['q_html' => 'Can I switch from ADP partway through the year?', 'a_html' => '<p>Yes. Enter what each employee was already paid this year under "Earlier this year" on their employee record, and Argo Books counts it toward every wage base and annual limit and into the W-2s and quarterly worksheets. The start of a quarter is the tidiest point, because your Form 941 for that quarter then comes from one system.</p>
                            <p>Whichever point you pick, run one pay period in both and compare before you cancel anything.</p>'],
        ['q_html' => 'Can Argo Books pay my staff by direct deposit?', 'a_html' => '<p>No. Argo Books works out the pay, prints the pay stubs and records the wages in your books, and you pay each person from your own bank. If direct deposit from the payroll tool matters to you, that is a genuine reason to choose ADP, Gusto, OnPay or Patriot.</p>'],
    ],

    'cta_h2' => 'See a payroll price without asking for one',
    'cta_p' => 'Download Argo Books free, set up your staff and run a pay period you have already run, then compare it with your ADP quote.',
];
