<?php
// features/data/payroll.php
//
// Content for /features/payroll/. Layout lives in
// features/feature-page.php.

if (!defined('ARGO_TEMPLATE_RENDER')) {
    http_response_code(404);
    exit;
}

return [
    'breadcrumb' => 'Payroll',
    'title' => 'Payroll for Canada, the US, India, Ireland, Singapore and South Africa | Argo Books',
    'meta_description' => 'Run payroll in Argo Books for Canada, the US, India, Ireland, Singapore or South Africa. CPP, EI and T4s in Canada, federal, state and local taxes and W-2s in the US, PF, ESI and TDS in India, PAYE, USC and PRSI in Ireland, CPF in Singapore, and PAYE and UIF in South Africa, with pay stubs for your staff.',
    'meta_keywords' => 'Canadian payroll software, small business payroll Canada, CPP EI calculator, T4 software, payroll deductions Canada, RL-1 Quebec payroll, record of employment, US payroll software, small business payroll USA, W-2 software, state payroll tax, Form 941 worksheet, desktop payroll software, T4 XML filing, India payroll software, PF ESI calculator, Irish payroll software, PAYE USC PRSI calculator, Singapore payroll software, CPF calculator, South Africa payroll software, PAYE UIF calculator',
    'og_title' => 'Payroll for Canada, the US, India, Ireland, Singapore and South Africa | Argo Books',
    'og_description' => 'Pay your staff without a separate payroll service. CPP, EI and income tax in Canada, federal, state and local taxes in the US, and each country\'s own deductions in India, Ireland, Singapore and South Africa, with pay stubs and year-end forms.',
    'offer_price' => $argo_payroll_monthly,
    'offer_description' => 'Payroll is on Premium with payroll at $' . $argo_payroll_monthly . '/month. Free plan available for the rest of Argo Books.',
    'feature_list' => 'Canadian payroll deductions, US federal, state and local payroll taxes, Pay stubs, T4 slips and XML, RL-1 worksheet for Quebec, Record of Employment XML for ROE Web, W-2s and the SSA file, Form 941, 940 and state return worksheets, Indian payroll with PF, ESI, Professional Tax and TDS, Irish payroll with PAYE, USC, PRSI and MyFutureFund, Singapore payroll with CPF and the CPF EZPay file, South African payroll with PAYE, UIF and IRP5 certificates',

    'h1' => 'Pay your staff,<br>without a payroll service.',
    'hero_sub' => 'Argo Books works out CPP, EI and income tax from the CRA\'s own tables, or federal, state and local taxes for US staff, prints the pay stubs, posts the wages to your books, and has your T4s or W-2s ready in January.',
    'hero_facts' => 'Payroll for Canada, the US, India, Ireland, Singapore and South Africa, on Premium with payroll at $' . $argo_payroll_monthly . ' CAD a month. Every figure is worked out on your own computer.',
    'demo' => 'payroll',

    'steps_h2' => 'Three steps, every payday',
    'steps_lede' => 'You enter what someone earned. Everything after that is arithmetic, and the arithmetic is the part you are paying somebody else for today.',
    'steps' => [
        ['h3' => 'Add your people once', 'p' => 'Province or state, salary or hourly rate, how often they are paid, and what they claimed on their TD1 or W-4. That is the setup, and it is the last time you type it.'],
        ['h3' => 'Enter the pay period', 'p' => 'Hours for anyone hourly, plus any bonus, overtime or vacation pay. Deductions and net pay appear as you type, for everyone on the run at once.'],
        ['h3' => 'Approve it', 'p' => 'Pay stubs are ready to hand over, the wages land in your books as expenses, and you are told what each tax agency is owed and when.'],
    ],

    'splits_before_cta' => [
        [
            'banner' => 'PRODUCT BLOCK: the deduction engine',
            'bg' => true,
            'eyebrow' => 'The figures',
            'h2' => 'Every province and territory, and every US state',
            'lede' => 'Quebec administers its own income tax, pension plan and parental insurance, so it is a second calculation rather than a variation on the first one. Argo Books does both. Everywhere else in Canada, CPP and the second CPP contribution, EI, federal tax and provincial tax are each tracked against their annual maximums, so contributions stop in the period they are meant to stop rather than at the end of the year. In the US, it works out federal income tax, Social Security and Medicare, state income tax in every state that has one, and the local taxes that cities, counties and school districts charge, each stopping at its own wage base.',
            'list' => [
                'Every province and territory, and Quebec\'s separate QPP and QPIP',
                'All 50 states and DC, with local taxes such as New York City, Pennsylvania and Ohio found from the ZIP code',
                '401(k), SIMPLE IRA, HSA and Section 125 health deductions taken before tax, plus paid sick leave',
                'Cash and card tips for US staff, with the taxes on them worked out',
                'Annual maximums tracked, so a ceiling reached mid-period is handled',
                'Salaried or hourly, weekly through to monthly, mixed in one run',
                'Bonuses taxed as one-off pay rather than as a raise',
            ],
            'img' => '../../resources/images/features/payroll-deductions.svg',
            'img_alt' => 'An Argo Books pay stub showing gross pay, the CPP, EI, federal and provincial tax deducted, and the resulting net pay',
            'img_w' => 600, 'img_h' => 500,
        ],
    ],

    // Points at /payroll/ rather than /pricing/, because that page has the calculator for a per- employee bill against a flat one.
    'midcta_h2' => 'Payroll without the per-employee bill',
    'midcta_p' => 'On Premium with payroll at $' . $argo_payroll_monthly . ' a month, however many people you pay. See what you are paying per head today.',
    'midcta_href' => '../../payroll/',
    'midcta_label' => 'Compare the cost',

    'benefits_h2' => 'The parts of payroll that go wrong quietly',
    'benefits' => [
        ['icon' => 'calendar-dots', 'h3' => 'You are told what is due, and when', 'p' => 'A regular remitter pays by the 15th of the month after payday. Argo Books names that date and the amount that belongs to it, rather than leaving you to work out which month you are paying for. In the US it does the same for the IRS, your state and each local tax, from your deposit schedules.'],
        ['icon' => 'refresh', 'h3' => 'Rate changes arrive on their own', 'p' => 'The CRA reissues its tables every January and July, and the US federal, state and local rates are updated on the same schedule. The new edition is fetched the first time you need it, so there is nothing to install and no chance of running January on last year\'s figures.'],
        ['icon' => 'shield-check', 'h3' => 'It stops rather than guesses', 'p' => 'If it does not hold the table covering a pay date, it says so and refuses to calculate. A wrong deduction on someone\'s pay is the kind of error nothing downstream catches.'],
        ['icon' => 'dollar', 'h3' => 'The wages are already in your books', 'p' => 'Approving a run records what each person was actually paid as an expense, so payday matches your bank statement instead of being a figure you copy across from somewhere else.'],
    ],

    'splits_after_benefits' => [
        [
            'banner' => 'PRODUCT BLOCK: year end',
            'bg' => true,
            'flip' => true,
            'eyebrow' => 'Year end',
            'h2' => 'Nothing to add up in January',
            'lede' => 'The slips are built from the pay runs you already approved, so there is no year to reassemble: T4s as PDFs to hand out and as the XML file the CRA accepts, and an RL-1 worksheet for Quebec staff from the same screen. For US staff, the same screen has the W-2s, the file the SSA accepts, and worksheets for your quarterly and annual returns. You still upload the file and make the payment yourself.',
            'list' => [
                'T4 slips and summary as PDFs, plus the CRA\'s XML with its transmittal record',
                'An RL-1 worksheet and summary for Quebec staff, to key into My Account',
                'Amendments and cancellations chosen per employee, not all or nothing',
                'A Record of Employment file for ROE Web when somebody leaves',
                'W-2s with the W-3, the SSA file for Business Services Online, and W-2c corrections',
                'Form 941, Form 940 and state return worksheets with the form\'s line numbers',
            ],
            'img' => '../../resources/images/features/payroll-year-end.svg',
            'img_alt' => 'An Argo Books year end screen showing a T4 slip with its boxes filled in, and the slips, summary and CRA XML file ready to export',
            'img_w' => 600, 'img_h' => 500,
        ],
        [
            'banner' => 'PRIVACY',
            'eyebrow' => 'Privacy',
            'h2' => 'Your staff records stay on your computer',
            'lede' => 'Payroll holds the most sensitive data in the business: names, social insurance or Social Security numbers and what everyone earns. Argo Books is a desktop application, so those records are written to your own machine rather than uploaded to a payroll provider, and the deduction figures are calculated there too.',
            'list' => [
                'Employee records and pay history stored locally',
                'No third-party payroll provider holding your staff data',
                'Your data moves and backs up like any other file',
            ],
            'img' => '../../resources/images/privacy-local-storage.svg',
            'img_alt' => 'The Argo Books folder open on a local disk, showing receipts, invoices and the database file stored on this computer',
            'img_w' => 600, 'img_h' => 500,
        ],
    ],

    'who_h2' => 'Built for a small payroll',
    'who' => [
        ['icon' => 'users', 'h3' => 'Two or three staff', 'p' => 'Where a payroll service\'s monthly base fee is most of what you would pay.'],
        ['icon' => 'user', 'h3' => 'Owner-managers', 'p' => 'Paying yourself a salary, with the CPP and EI exemptions that go with it.'],
        ['icon' => 'wrench', 'h3' => 'Trades and services', 'p' => 'Hourly crews whose hours change every period.'],
        ['icon' => 'map-pin', 'h3' => 'Staff in more than one province or state', 'p' => 'Different provinces or states on the same pay run, Quebec included.'],
    ],

    'related_eyebrow' => 'Works with',
    'related_h2' => 'What payroll touches',
    'related' => [
        ['href' => '../expense-revenue-tracking/', 'icon' => 'dollar', 'h3' => 'Expense &amp; revenue tracking', 'p' => 'Where the wages land once a run is approved.'],
        ['href' => '../bank-statement-import/', 'icon' => 'bank', 'h3' => 'Bank statement import', 'p' => 'Payday shows up on the statement already recorded.'],
        ['href' => '../report-builder/', 'icon' => 'report', 'h3' => 'Report builder', 'p' => 'Wages counted in your income statement like any other cost.'],
        ['href' => '../predictive-analytics/', 'icon' => 'analytics', 'h3' => 'Predictive analytics', 'p' => 'Your largest recurring outgoing, in the forecast.'],
    ],

    // Drives both the visible accordion and the FAQPage JSON-LD.
    'faqs' => [
    [
        'q' => 'Which provinces and states does payroll cover?',
        'a' => 'All of them. In Canada, Argo Books calculates federal and provincial income tax, CPP and EI for every province and territory, and Quebec is handled through its own system: QPP, QPIP, Quebec income tax and the federal abatement, and an RL-1 worksheet at year end. In the US, it covers all 50 states and Washington, DC: federal income tax, Social Security and Medicare, state income tax, state unemployment and programs such as California SDI and New York paid family leave, and local income taxes. Payroll follows your company\'s country, so a Canadian company pays Canadian staff, a US company pays US staff, and the same goes for India, Ireland, Singapore and South Africa.',
    ],
    [
        'q' => 'Does payroll work in India, Ireland, Singapore or South Africa?',
        'a' => 'Yes, on the same plan. In India, Argo Books works out PF, ESI, Professional Tax, Labour Welfare Fund and TDS on salaries from the 2026-27 tax year, with Form V payslips, the EPFO ECR file, the ESIC file and the Form 138 quarterly TDS file, plus bonus, gratuity and full and final settlement. In Ireland, it reads each employee\'s Revenue Payroll Notification from ROS and works out income tax (PAYE), USC, PRSI and MyFutureFund auto-enrolment contributions, with payslips, the payroll submission file you upload in ROS on or before each pay date, and the contribution file for the MyFutureFund employer portal. In Singapore, it works out CPF for citizens and permanent residents, with lower rates in a permanent resident\'s first two years, the Skills Development Levy and the CDAC, ECF, MBMF and SINDA funds, makes itemised payslips and the monthly CPF EZPay file, prepares the IR8A file and Appendix 8A at year end, and tells you when a leaver who isn\'t a citizen needs IR21 tax clearance. In South Africa, it works out PAYE, UIF, SDL and the Employment Tax Incentive, with payslips, the EMP201 figures, the UIF declaration file, the EMP501 check, the e@syFile import file, IRP5 and IT3(a) certificates, the UI-19 and a certificate of service for leavers, and the COIDA figures.',
    ],
    [
        'q' => 'Is payroll included in the Free plan?',
        'a_html' => '<p>No, payroll is on Premium with payroll. It is $' . $argo_payroll_monthly . ' CAD a month, or $' . $argo_payroll_yearly . ' a year, with everything in Premium included, and it is not priced per employee or per pay run. Most payroll services charge a monthly base fee plus a few dollars per person on top, so the comparison is worth doing with your own headcount.</p><p>In the US, <a href="../../compare/gusto-alternatives/">Gusto alternatives</a>, <a href="../../compare/adp-alternatives/">ADP alternatives</a> and <a href="../../compare/quickbooks-payroll-alternatives-us/">QuickBooks Payroll alternatives (US)</a> compare it with the main US providers, and <a href="../../compare/quickbooks-desktop-payroll-alternatives/">QuickBooks Desktop Payroll alternatives</a> with the payroll add-on for QuickBooks Desktop.</p>',
    ],
    [
        'q' => 'Where do the tax figures come from?',
        'a' => 'From the CRA\'s own payroll deduction formulas, and from Revenu Quebec for Quebec. US figures come from the IRS\'s Publication 15-T and each state\'s own withholding guide. None of the rates are written into the app: each edition is a data file that Argo Books checks and loads, and every figure is verified against the published tables before it ships.',
    ],
    [
        'q' => 'Payroll rates change every year. What do I have to do?',
        'a' => 'Nothing. Canadian rates take effect on 1 January and 1 July each year, US rates are updated on the same schedule, and Argo Books fetches the new edition the first time you run a pay run that needs it. There is no update to install and no table to type in. If it cannot get the new edition, it tells you and declines to calculate rather than quietly using last period\'s figures.',
    ],
    [
        'q' => 'Does Argo Books file my T4s or W-2s, or send money to the CRA or the IRS?',
        'a' => 'No. It prepares the T4 slips and summary as PDFs and builds the XML file the CRA accepts, so the figures are worked out and the file is ready, but you upload it and you make the payment yourself. For US staff it prints the W-2s, builds the file the SSA accepts, and fills in worksheets for Form 941, Form 940 and your state returns, and again you file and pay. Argo Books also tells you what is owed and the date it is due, so the remittance is not a number you have to work out.',
    ],
    [
        'q' => 'Can it produce a Record of Employment?',
        'a' => 'Yes. When somebody stops being paid, Argo Books builds the ROE file that ROE Web accepts as an upload. It gathers the earnings and hours for the right number of pay periods, which is the part that otherwise means adding up 27 periods by hand on a five day deadline. You choose the reason for issuing, since only you know why they left, and you upload the file yourself.',
    ],
    [
        'q' => 'Can I pay hourly staff, or people on different schedules?',
        'a' => 'Yes. In Canada and the US, each employee is salaried or hourly, on a weekly, biweekly, semi-monthly or monthly schedule, and one pay run can include people in different provinces or states and on different rates. Bonuses are entered on the run itself, along with vacation pay in Canada, or overtime, sick hours and tips in the US. Staff in India and Singapore are paid monthly, staff in Ireland weekly, fortnightly, four-weekly or monthly, and staff in South Africa weekly, fortnightly or monthly.',
    ],
    ],

    'outro_h2' => 'Run your next payday in Argo Books',
    'outro_p' => 'Download it free, add your people during the 14-day free trial, and see the deductions before you pay for anything. Payroll is on Premium with payroll at $' . $argo_payroll_monthly . ' CAD a month.',
];
