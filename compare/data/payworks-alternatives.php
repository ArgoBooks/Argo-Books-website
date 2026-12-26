<?php
// compare/data/payworks-alternatives.php
//
// Content for /compare/payworks-alternatives/. Layout lives in
// compare/compare-page.php; the price chart in compare/mockups/.
//
// Payworks bills per pay run, so competitors.json also holds the monthly equivalent for paying every two weeks.

if (!defined('ARGO_TEMPLATE_RENDER')) {
    http_response_code(404);
    exit;
}

// Also read by compare/mockups/payworks-alternatives.php.
$pw          = get_competitors()['payworks']['plans']['payroll'];
$pw_run      = number_format($pw['per_run'], 2);
$pw_run_per  = number_format($pw['per_employee_per_run'], 2);
$pw_base     = competitor_price('payworks', 'payroll');
$pw_per      = number_format($pw['per_employee'], 2);

$pw_two      = payroll_monthly_cost('payworks', 'payroll', 2);
$pw_five     = payroll_monthly_cost('payworks', 'payroll', 5);
$pw_run_two  = $pw['per_run'] + $pw['per_employee_per_run'] * 2;
$pw_run_five = $pw['per_run'] + $pw['per_employee_per_run'] * 5;
$pw_two_share = round($pw['per_run'] / $pw_run_two * 100);

$wp            = get_competitors()['wagepoint']['plans'];
$wp_lite_base  = $wp['solo']['monthly'];
$wp_lite_per   = $wp['solo']['per_employee'];
$wp_core_base  = $wp['unlimited']['monthly'];
$wp_core_per   = $wp['unlimited']['per_employee'];
$wp_lite_five  = payroll_monthly_cost('wagepoint', 'solo', 5);
$wp_core_five  = payroll_monthly_cost('wagepoint', 'unlimited', 5);

$knit_base     = competitor_price('knit', 'lite');
$knit_per      = get_competitors()['knit']['plans']['lite']['per_employee'];
$knit_five     = payroll_monthly_cost('knit', 'lite', 5);

$wave_base     = competitor_price('wave-payroll', 'payroll');
$wave_per      = get_competitors()['wave-payroll']['plans']['payroll']['per_employee'];
$wave_five     = payroll_monthly_cost('wave-payroll', 'payroll', 5);

// competitors.json stores QuickBooks payroll as bundles, so the payroll-only fee is the bundle less the accounting plan inside it.
$qbp_core      = competitor_price('quickbooks-payroll', 'core-easystart') - competitor_price('quickbooks', 'easystart');
$qbp_per       = get_competitors()['quickbooks-payroll']['plans']['core-easystart']['per_employee'];

return [
    'competitor' => 'Payworks',

    'breadcrumb' => 'Payworks alternatives',
    'title' => 'Payworks Alternatives & Pricing: Wagepoint, Knit, Wave',
    'meta_description' => 'Payworks costs $' . number_format($pw['per_run']) . ' a pay run plus $' . $pw_run_per . ' per employee. Compare Wagepoint, Knit, Wave Payroll, QuickBooks Payroll and Argo Books Premium with payroll at $' . $argo_payroll_monthly . ' CAD a month flat.',
    'meta_keywords' => 'Payworks alternatives, Payworks alternative, Payworks pricing, how much does Payworks cost, Payworks cost per pay run, Payworks vs Wagepoint, Wagepoint alternatives, Canadian payroll software small business, flat rate payroll Canada, T4 software',
    'og_title' => 'Payworks alternatives, and what Payworks costs',
    'og_description' => 'Payworks bills $' . $pw_run . ' a pay run plus $' . $pw_run_per . ' per employee. Here is how Wagepoint, Knit, Wave Payroll, QuickBooks Payroll and Argo Books compare for a small Canadian payroll.',

    'hero_h1' => 'Payworks alternatives',
    'hero_subtitle' => 'Payworks charges $' . $pw_run . ' for every pay run plus $' . $pw_run_per . ' per employee on it, about $' . number_format($pw_five) . ' a month for five people paid every two weeks. Wagepoint, Knit, Wave Payroll and QuickBooks Payroll price by the month instead, and Argo Books Premium with payroll runs Canadian payroll, T4s and Quebec included, for $' . $argo_payroll_monthly . ' CAD a month flat.',

    'differences_h2' => 'How much does Payworks cost?',
    'differences_desc' => 'Payworks charges $' . $pw_run . ' for every pay run plus $' . $pw_run_per . ' for each employee paid on that run, according to the instant quote on its own website, before a one-time setup fee and tax. Paid every two weeks, that works out to about $' . number_format($pw_base) . ' a month plus $' . $pw_per . ' per employee, or $' . number_format($pw_five) . ' a month for five people. Argo Books is software rather than a service: Premium with payroll is $' . $argo_payroll_monthly . ' CAD a month however many people you pay and however often you run payroll, with the filing and the remittance left to you.',
    'why_h3' => 'Why look at Argo Books instead?',
    'why_list' => [
        '<strong>No charge per pay run.</strong> Paying weekly, every two weeks or running a one-off bonus costs the same $' . $argo_payroll_monthly . ' CAD a month. Payworks charges its run fee and its per-employee fee every time payroll runs.',
        '<strong>No headcount component.</strong> Hiring a fifth or a fifteenth person does not change the bill.',
        '<strong>No setup fee and no onboarding.</strong> Download it, add your people, run a period. There is no sales process between you and finding out whether it works.',
        '<strong>Payroll is not a separate service.</strong> The same price covers invoicing, expenses, receipt scanning, reports and inventory, so payday and the books are one system.',
        '<strong>Right-sized for a very small payroll.</strong> For two people, Payworks\' run fee is about ' . $pw_two_share . '% of what each run costs, so most of the bill pays for the run rather than for your staff.',
        '<strong>Staff records stay on your machine</strong>, rather than being held by a payroll provider.',
    ],

    // Feature, Argo Free, Argo Premium with payroll, Payworks.
    'table_argo_label' => 'Argo Books Premium with payroll',
    'table_argo_sub' => '$' . $argo_payroll_monthly . ' CAD/month, unlimited employees',
    'table_competitor_sub' => '$' . $pw_run . ' a pay run + $' . $pw_run_per . '/employee',
    'table_rows' => [
        ['CPP, EI &amp; income tax from CRA tables', 'no', 'yes', 'yes'],
        ['Every province and territory', 'no', 'yes', 'yes'],
        ['Quebec deductions (QPP, QPIP)', 'no', 'yes', 'yes'],
        // Revenu Quebec accepts a software-printed RL-1 only from software it has certified, and requires XML above five slips.
        ['RL-1 slips filed with Revenu Quebec', 'no', 'no', 'yes'],
        ['Pay stubs', 'no', 'yes', 'yes'],
        ['T4 slips &amp; summary (PDF)', 'no', 'yes', 'yes'],
        ['T4 XML for CRA filing', 'no', 'yes', 'yes'],
        ['Files the T4s for you', 'no', 'no', 'yes'],
        ['Remits source deductions for you', 'no', 'no', 'yes'],
        ['Direct deposit to staff', 'no', 'no', 'yes'],
        ['Time tracking &amp; scheduling', 'no', 'no', 'Add-on'],
        ['HR administration', 'no', 'no', 'Add-on'],
        ['Price shown online, no sales call', 'yes', 'yes', 'Instant quote'],
        ['Flat price, unlimited employees', 'yes', 'yes', 'no'],
        ['No setup fee', 'yes', 'yes', 'no'],
        ['Accounting included in the price', 'yes', 'yes', 'no'],
        ['Works offline', 'yes', 'yes', 'no'],
    ],

    'pros_cons_h2' => 'Argo Books vs Payworks: pros &amp; cons',
    'argo_pros' => [
        '<strong>One flat price</strong>, $' . $argo_payroll_monthly . ' CAD a month, whatever your headcount or pay schedule',
        '<strong>No sales process</strong>, so you can test it against a period you have already run before speaking to anyone',
        '<strong>Payroll and accounting together</strong>, rather than a payroll service alongside separate books',
        '<strong>Sized for two or three staff</strong>, where a run fee charged every payday dominates the bill',
        '<strong>Staff records held locally</strong> on your own computer',
    ],
    'argo_cons' => [
        'No managed service, so remittances and T4 filing stay your responsibility',
        'No direct deposit, time tracking, scheduling or HR administration',
        'No account manager to call, which established employers often want',
        'Desktop only, with no mobile app for running payroll away from your computer',
        'A Canadian company\'s payroll covers Canadian staff only',
    ],
    'competitor_cons' => [
        '<strong>Charged on every pay run</strong>, so paying weekly costs twice as much as paying every two weeks',
        '<strong>A fee for each employee on each run</strong>, so the bill grows with headcount',
        '<strong>A one-time setup fee</strong> on top of the quoted price, and time tracking and HR cost extra per employee',
    ],
    'competitor_pros' => [
        'A full service: remittances and year-end slips are filed with the CRA and Revenu Quebec for you',
        'Direct deposit, with time tracking, scheduling and HR available as add-ons in the same system',
        'An instant price on its website, no long-term contract, and extra runs priced the same as regular ones',
        '24/7 chat support and a self-service app for employees',
        'A long-established Canadian provider, with member discounts through CFIB',
    ],

    'key_h2' => 'Two very different purchases',
    'key_desc' => 'This is less a feature comparison than a choice about what you are buying. A managed payroll service takes the work away. Software leaves the filing with you, and it costs less for most teams, though a very small team paid once a month can pay less on a per-run service. Neither is the right answer in general, and the deciding factors are usually headcount and how often you pay.',
    'key_cards' => [
        ['icon' => 'users', 'h3' => 'Where the run fee bites', 'p' => 'For two people, Payworks\' $' . $pw_run . ' run fee is about ' . $pw_two_share . '% of each run\'s cost. Paid every two weeks, two people come to about $' . number_format($pw_two) . ' a month on Payworks, against $' . $argo_payroll_monthly . ' for Argo Books Premium with payroll.'],
        ['icon' => 'calendar', 'h3' => 'Pay as often as you like', 'p' => 'Payworks charges for every run, so weekly pay costs twice as much as every two weeks, and a bonus run costs the same as a regular one. Argo Books charges nothing per run.'],
        ['icon' => 'map-pin', 'h3' => 'Quebec done properly', 'p' => 'QPP, QPIP, Quebec income tax and the federal abatement calculated separately, and the RL-1 figures worked out at year end.'],
    ],

    'honest' => [
        'Payworks is a well-regarded Canadian provider and it does considerably more than payroll: time tracking, scheduling, HR and benefits administration, plus remittances and filings handled on your behalf. If you employ enough people that those things are jobs rather than tasks, a managed service is the right purchase and Argo Books is not competing for it.',
        'Argo Books is aimed at the other end: a business paying two, three or five people, where a run fee plus a per-head charge on every payday buys mostly arithmetic you could do yourself if the software were reliable. If you want somebody else responsible for the CRA deadline, stay with the service.',
    ],

    'related' => [
        'argo-books-vs-wagepoint',
        'quickbooks-payroll-alternatives',
        'sage-50-alternatives',
        'argo-books-vs-quickbooks',
        'argo-books-vs-xero',
    ],

    'faqs' => [
        ['q_html' => 'What are the best alternatives to Payworks?', 'a_html' => '<p>These are the main payroll options for a small Canadian business, with regular monthly prices in CAD. None of the payroll services has a free plan:</p>
                            <ul>
                            <li><strong>Wagepoint:</strong> Core is $' . $wp_core_base . ' a month plus $' . $wp_core_per . ' per employee with unlimited pay runs, and Lite is $' . $wp_lite_base . ' plus $' . $wp_lite_per . ' with one run a month. Best for a full service at a published monthly price: it files and remits for you.</li>
                            <li><strong>Knit:</strong> Lite is $' . $knit_base . ' a month plus $' . $knit_per . ' per employee. Best for payroll and HR together from a Canadian provider.</li>
                            <li><strong>Wave Payroll:</strong> $' . $wave_base . ' a month plus $' . $wave_per . ' per employee. Best if you already keep your books in Wave. Not available in Quebec.</li>
                            <li><strong>QuickBooks Payroll:</strong> Core is $' . $qbp_core . ' a month plus $' . $qbp_per . ' per employee, added to a QuickBooks Online plan. Best if your books are already in QuickBooks. See <a href="../quickbooks-payroll-alternatives/">QuickBooks Payroll alternatives</a>.</li>
                            <li><strong>ADP Canada:</strong> priced by quote. Best for larger employers that want a full service.</li>
                            <li><strong>Argo Books:</strong> Premium with payroll is $' . $argo_payroll_monthly . ' a month flat for accounting and payroll, however many people you pay. The free plan covers the books but not payroll. Best for a small team whose owner is happy to upload the T4 file and make the remittance.</li>
                            </ul>
                            <p>For five employees paid every two weeks, that is $' . number_format($pw_five) . ' a month for Payworks, $' . number_format($wp_core_five) . ' for Wagepoint Core, $' . number_format($knit_five) . ' for Knit Lite, $' . number_format($wave_five) . ' for Wave Payroll and $' . $argo_payroll_monthly . ' for Argo Books Premium with payroll. Our <a href="../../payroll/">payroll page</a> has a calculator for your own headcount.</p>'],
        ['q_html' => 'How much does Payworks cost if I pay weekly or monthly?', 'a_html' => '<p>Payworks charges per pay run, so how often you pay matters as much as how many people you pay. For five employees, one run is $' . $pw_run . ' plus 5 &times; $' . $pw_run_per . ', or $' . number_format($pw_run_five, 2) . ', which comes to:</p>
                            <ul>
                            <li><strong>Monthly (12 runs a year):</strong> about $' . number_format($pw_run_five) . ' a month.</li>
                            <li><strong>Twice a month (24 runs):</strong> about $' . number_format($pw_run_five * 2) . ' a month.</li>
                            <li><strong>Every two weeks (26 runs):</strong> about $' . number_format($pw_run_five * 26 / 12) . ' a month.</li>
                            <li><strong>Weekly (52 runs):</strong> about $' . number_format($pw_run_five * 52 / 12) . ' a month.</li>
                            </ul>
                            <p>Those are the rates its online quote shows, before a one-time setup fee and tax, and Payworks says prices are subject to approval. Time tracking, HR and absence management are add-ons charged per employee on each run. CFIB members get 35% off the run fee and 40% off the per-employee fee. Argo Books Premium with payroll is $' . $argo_payroll_monthly . ' CAD a month on any schedule.</p>'],
        ['q_html' => 'Is Wagepoint cheaper than Payworks?', 'a_html' => '<p>If you pay every two weeks or weekly, yes for a small payroll. Wagepoint Core is $' . $wp_core_base . ' a month plus $' . $wp_core_per . ' per employee with unlimited runs, so five people cost $' . number_format($wp_core_five) . ' a month on any schedule. Payworks charges per run, so the same five people cost about $' . number_format($pw_five) . ' a month paid every two weeks and about $' . number_format($pw_run_five * 52 / 12) . ' paid weekly.</p>
                            <p>Paid once a month the order flips: Payworks is about $' . number_format($pw_run_five) . ', against $' . number_format($wp_lite_five) . ' on Wagepoint Lite. If you are looking for alternatives to Wagepoint itself, we compare it line by line in <a href="../argo-books-vs-wagepoint/">Argo Books vs Wagepoint</a>.</p>'],
        ['q_html' => 'Is Argo Books a payroll service or payroll software?', 'a_html' => '<p>Software. It calculates CPP, EI and income tax from the CRA\'s own tables on your computer, produces pay stubs, posts the wages to your books, and prepares T4 slips with the XML file the CRA accepts. You upload that file and make the remittance yourself.</p>
                            <p>Payworks is a service: it does the remitting and the filing for you. That is the difference the price reflects.</p>'],
        ['q_html' => 'I only pay two people. Is a payroll service worth it?', 'a_html' => '<p>That is the size where it is worth doing the arithmetic. Paid every two weeks, two people cost about $' . number_format($pw_two) . ' a month on Payworks, and $' . $pw_run . ' of every $' . number_format($pw_run_two, 2) . ' run is the run fee rather than anything to do with your staff. The actual task is a calculation, a pay stub and a remittance on a known date.</p>
                            <p>If you are comfortable making that payment yourself, software is a reasonable answer at that size. If payroll is the thing you most want off your desk, it is not.</p>'],
        ['q_html' => 'Does Argo Books handle Quebec?', 'a_html' => '<p>Yes. Quebec administers its own income tax, pension plan and parental insurance, so Argo Books calculates QPP, QPIP, Quebec income tax and the federal abatement separately from the federal system, and works out the RL-1 figures at year end. One pay run can include staff in different provinces.</p>'],
        ['q_html' => 'What about time tracking and scheduling?', 'a_html' => '<p>Argo Books does not do either. Payworks sells them as an add-on charged per employee on each run, and if your crew\'s hours come from a scheduling system that feeds payroll directly, that integration is worth real money and Argo Books will not replace it.</p>
                            <p>Argo Books takes hours as an entry on the pay run, which suits a small team whose hours you already know.</p>'],
        ['q_html' => 'Can I try it before committing?', 'a_html' => '<p>Yes, and it is the right way to evaluate any payroll change. Download Argo Books free, add your people, and enter a pay period you have already run through Payworks. Compare the deductions line by line. Payroll is the one category where a feature list tells you nothing and a matching net pay figure tells you everything.</p>'],
    ],

    'cta_h2' => 'Compare it against a period you have already run',
    'cta_p' => 'Download Argo Books free, enter a pay period you have run through Payworks, and check the deductions line by line before you change anything.',
];
