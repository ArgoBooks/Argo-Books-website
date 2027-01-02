<?php
require_once __DIR__ . '/../../../resources/icons.php';
$pageTitle = 'Payroll';
$pageDescription = 'Run payroll in Argo Books for Canada, the US, India, Ireland, Singapore or South Africa: add employees, calculate each country\'s deductions, approve pay runs, and keep rate tables current.';
$currentPage = 'payroll';
$pageCategory = 'features';

require_once __DIR__ . '/../../../config/pricing.php';

include __DIR__ . '/../../docs-header.php';
?>

        <div class="docs-content">
            <p>Argo Books includes a payroll engine for employers in Canada, India, Ireland, Singapore, South Africa and the United States. Add your
            employees, run a pay period, and Argo Books calculates the withholdings, then posts the net pay
            straight into your books as an expense. In Canada that means CPP, EI and income tax. In the US it
            means federal income tax, Social Security and Medicare, plus state and local taxes. In India it
            means PF, ESI, Professional Tax, Labour Welfare Fund and income tax (TDS) on salaries. In Ireland
            it means income tax (PAYE), USC, PRSI and MyFutureFund auto-enrolment. In Singapore it means CPF,
            the Skills Development Levy and the community funds. In South Africa it means PAYE, UIF, SDL and
            the Employment Tax Incentive.</p>

            <div class="info-box">
                <p><strong>Note:</strong> Payroll is part of the Premium with payroll plan, which covers companies in Canada, India, Ireland, Singapore, South Africa and the US with any number of employees for $<?= number_format(premium_plan_price('premium_payroll', 'monthly'), 0) ?> CAD a month or $<?= number_format(premium_plan_price('premium_payroll', 'yearly'), 0) ?> CAD a year. Your company's country decides which payroll you run. A Canadian company follows CRA and Revenu Québec rules and produces T4, RL-1 and ROE forms. A US company follows IRS and state rules and produces W-2s and quarterly returns. An Indian company follows the Labour Codes and the Income-tax Act and produces Form V payslips, the EPFO and ESIC files and the Form 138 quarterly TDS file. An Irish company follows Revenue and MyFutureFund rules and produces payslips, the payroll submission file for ROS and the MyFutureFund contribution file. A Singapore company follows CPF Board, MOM and IRAS rules and produces itemised payslips, the CPF EZPay file and the IR8A file. A South African company follows SARS and Department of Employment and Labour rules and produces payslips, the EMP201 figures, the UIF declaration file, the e@syFile import file and IRP5 certificates. Each company pays employees in its own country. <a href="../getting-started/version-comparison.php" class="link">See the version comparison</a> for what each plan includes.</p>
                <p>Without the payroll plan, your existing employees and pay runs stay listed, you can view and download pay stubs, open the payroll reports, and void a pay run. Running payroll, recording a remittance, payroll setup, year-end forms, and adding, editing, archiving or recording a Record of Employment for an employee open the upgrade window instead.</p>
            </div>

            <h2>Adding Employees</h2>
            <p>Everything payroll needs about a person lives on the Employees page.</p>
            <h3>Canada</h3>
            <ol class="steps-list">
                <li>Go to "Employees" in the navigation menu</li>
                <li>Click "Add employee"</li>
                <li>Enter their name, SIN, and start date</li>
                <li>Select their province of employment, which determines the tax tables used</li>
                <li>Choose salary or hourly, and set the pay frequency</li>
                <li>Enter their TD1 federal and provincial claim amounts from the forms they filled in</li>
                <li>Set any CPP or EI exemptions that apply</li>
                <li>Select the dental coverage code, which becomes box 45 on their T4</li>
            </ol>

            <h3>United States</h3>
            <ol class="steps-list">
                <li>Go to "Employees" in the navigation menu</li>
                <li>Click "Add employee"</li>
                <li>On the "Details" tab, enter their name, Social Security number and start date, choose salary or hourly, and set the pay frequency</li>
                <li>Enter the address under "Where they work" and "Where they live". Argo Books uses them to choose the state and local taxes (see <a href="#local-taxes" class="link">Local Taxes</a> below)</li>
                <li>On the "Tax forms" tab, enter what they filled in on their federal W-4, either the 2020 or later form or the one from before 2020, and on their state's withholding form</li>
                <li>Tick anything under "Other tax settings" that applies, such as "Exempt from FUTA" or "Statutory employee"</li>
                <li>Add any deductions taken before tax on the "Deductions" tab, and set up paid sick leave on the "Sick leave" tab</li>
            </ol>
            <p>When you add a US employee, Argo Books shows how many days you have to report the new hire to
            your state, with a button that opens the state's new hire page.</p>

            <div class="info-box">
                <p><strong>Note:</strong> Employees are archived rather than deleted. The Archive button on an employee's row archives them, and the same button restores them. Archived employees stay in the list; use the Filter to show only active or only archived employees.</p>
            </div>

            <h2>Starting Partway Through the Year</h2>
            <p>If you start using Argo Books after January, enter what each employee was already paid this
            year under "Earlier this year" on their employee form. Give the "Paid up to" date, the gross pay,
            and what was withheld:</p>
            <ul>
                <li><strong>Canada:</strong> Pensionable and insurable earnings, CPP, CPP2, EI, QPIP, and federal and provincial tax</li>
                <li><strong>US:</strong> The taxable wages and the amount withheld for each tax, and the total of each deduction</li>
            </ul>
            <p>These amounts count toward every annual maximum and wage base, and into the year-end forms, so
            withholding stops at the right point and the totals are complete. If an employee started before
            this year and nothing is entered, the pay run reminds you.</p>

            <h2>Running Payroll</h2>
            <p>US companies fill in "Payroll setup" once before the first pay run. On the "Pay Runs" page,
            click "Payroll setup" and enter your EIN, your IRS deposit schedule, and for each state you have
            employees in, the withholding and unemployment account numbers, your unemployment rate and how
            often you deposit. Some local taxes, such as Pennsylvania's, also ask for an account number under
            "Local tax accounts".</p>
            <p>Pay runs live on their own page. Go to "Pay Runs" and click "Run payroll" to start one. It
            is three steps:</p>
            <ol class="steps-list">
                <li><strong>Period:</strong> Set the period dates and pay date, and choose who is being paid</li>
                <li><strong>Amounts:</strong> Enter hours or pay, plus any bonus, mileage and other earnings: vacation pay in Canada, or overtime and sick hours in the US</li>
                <li><strong>Review:</strong> Check the calculated deductions and net pay, then approve</li>
            </ol>
            <p>The review step also shows the total net pay, the total to remit to the CRA, your own share of
            CPP and EI (which you pay on top of wages, matching each employee's CPP and paying 1.4 times their
            EI), and your total cost: gross pay plus that share.</p>
            <p>For a US company, the review step shows your share of taxes instead: the Social Security and
            Medicare you match, federal and state unemployment, and any state program with an employer share.
            The total to remit covers every agency the run owes.</p>
            <p>Approving the run writes one expense per employee at their <strong>net pay</strong>. The
            withheld amounts are not written as separate expenses, because the money has not left your
            business yet. It leaves when you make your remittance, which keeps the expense from being
            counted twice.</p>

            <h2>Warnings and Blocks</h2>
            <p>Argo Books checks a pay run before it is approved. Some problems stop the run, others just
            flag it:</p>
            <ul>
                <li><strong>Blocked:</strong> A pay period that runs backwards, where the end date is before the start date</li>
                <li><strong>Blocked:</strong> Starting a US pay run before "Payroll setup" has the EIN and each state's unemployment rate. Argo Books opens Payroll setup instead</li>
                <li><strong>Blocked:</strong> A US local tax area that a new rate edition changed. Pick it again on the employee</li>
                <li><strong>Warning:</strong> A period that overlaps one an employee has already been paid for</li>
                <li><strong>Warning:</strong> A pay date more than 90 days after the period ends</li>
                <li><strong>Warning:</strong> An employee reaching a CPP, CPP2, EI or QPIP annual maximum partway through the period</li>
                <li><strong>Warning:</strong> A missing TD1 claim amount</li>
                <li><strong>Warning:</strong> An employee who started before this year with nothing entered under "Earlier this year"</li>
            </ul>
            <p>Warnings appear on the review step and can be accepted. They are usually mistakes, but each
            one is occasionally exactly right, so the decision stays with you.</p>

            <h2>Voiding a Pay Run</h2>
            <p>An approved run is not deleted. Voiding it writes a reversing run and removes the associated
            wage expenses, so the correction is visible in your history rather than the original run simply
            disappearing.</p>

            <h2>Deduction Tables</h2>
            <p>No tax rates are built into Argo Books. Every rate, bracket and annual ceiling lives in a
            dated edition file. CRA and Revenu Québec reissue their figures twice a year, in January and
            July, and Argo Books downloads the matching edition when a pay run needs one it does not
            already have.</p>
            <p>US rates work the same way. Each US edition covers half a year and holds the federal, state
            and local figures, including any change a state makes partway through. New rates reach you from
            the Argo Books server, with no app update to install.</p>
            <p>Downloaded editions are checked before they are trusted. An edition is only kept if it
            parses, its identifier matches the one requested, and every derived maximum reproduces from its
            own rate with brackets meeting cleanly at each boundary. Anything that fails those checks is
            discarded and changes nothing.</p>

            <h2>Quebec</h2>
            <p>Quebec is calculated separately, because none of its figures appear in CRA's tables. Argo
            Books implements Revenu Québec's own method, including QPP, QPIP and the federal abatement.
            Quebec employers also get RL-1 slips at year end alongside their T4s.</p>

            <h2>US Federal and State Taxes</h2>
            <p>For each US employee, Argo Books calculates federal income tax from their W-4 using the IRS
            percentage method, Social Security up to the year's wage base, and Medicare, including the
            Additional Medicare Tax on wages over $200,000. It also works out your federal unemployment tax
            (FUTA).</p>
            <p>State income tax is calculated in every state that has one, by that state's own method and
            from its own employee form, such as California's DE 4 or New York's IT-2104. States that use the
            federal W-4 read it instead. Argo Books also works out state unemployment, and state programs such
            as California SDI, New Jersey disability and family leave insurance, New York paid family leave
            and Washington paid family and medical leave.</p>
            <ul>
                <li><strong>Unemployment rate:</strong> Your state assigns your rate each year. Enter it in "Payroll setup", which starts you at the state's rate for new employers</li>
                <li><strong>Living in another state:</strong> Withholding follows the state they work in. If their home state has an agreement with that state and they gave you its exemption certificate, tick that under "Where they live" and Argo Books withholds for their home state instead</li>
                <li><strong>Bonuses:</strong> Taxed as supplemental wages, following the IRS rules and each state's own rules for bonuses</li>
            </ul>

            <h2 id="local-taxes">Local Taxes</h2>
            <p>Many US cities, counties and school districts tax wages too. Argo Books carries the rate for
            every local income tax an employer withholds, including New York City and Yonkers, Pennsylvania's
            earned income and local services taxes, Ohio cities and school districts, Michigan cities, Indiana
            and Maryland counties, Kentucky occupational taxes, and Oregon's transit taxes. You never type a
            local rate.</p>
            <p>Argo Books looks up the local tax areas from each address's ZIP code. If the ZIP code falls in
            one area, it is chosen for you. If it touches several, pick from the short list, or click "Find
            from address" to look up the exact area. That button sends the one street address to the US Census
            Bureau, and only when you click it. Without internet, pick from the list.</p>

            <h2>Deductions Before Tax</h2>
            <p>Each US employee can have deductions taken from every pay before tax: 401(k), SIMPLE IRA,
            health insurance (Section 125) and HSA. Set each one as a percentage of gross or a dollar amount
            each pay. Argo Books lowers each tax as the rules allow, stops each deduction at its annual limit,
            and shows it on the pay stub and the W-2.</p>
            <ul>
                <li><strong>Catch-up amounts:</strong> Tick "Age 50 or older" for 401(k) and SIMPLE IRA, or "Age 55 or older" for an HSA</li>
                <li><strong>Employer HSA contribution:</strong> Enter what you add to their HSA each pay</li>
                <li><strong>Retirement plan:</strong> "Covered by a retirement plan (W-2 box 13)" ticks itself when they have a 401(k) or SIMPLE IRA deduction</li>
            </ul>

            <h2>Paid Sick Leave</h2>
            <p>On a US employee's "Sick leave" tab, tick "Tracks paid sick leave" and choose how they earn it:
            1 hour for every so many hours worked, or a set number of hours each pay period. You can also set
            a cap on the balance and an opening balance. Set it to match your state's sick leave law.</p>
            <p>Enter sick hours on the pay run. An hourly employee is paid for them at their rate. A salaried
            employee's pay stays the same and their balance goes down. The pay stub shows the hours earned,
            the hours taken and the hours available.</p>

            <h2>Tips</h2>
            <p>For a US employee who gets tips, tick "Gets tips" under "Other tax settings" on the "Tax forms"
            tab and choose their tipped job. Each pay run then has boxes for their card tips and their cash
            tips.</p>
            <ul>
                <li><strong>Card tips:</strong> Paid out to them with their wages</li>
                <li><strong>Cash tips:</strong> Tips they already received in cash. They are taxed, but not paid to them again</li>
                <li><strong>The $20 rule:</strong> Tips count as wages once an employee's tips for the calendar month reach $20</li>
                <li><strong>Tax a pay cannot cover:</strong> If a pay is too small to take all the Social Security and Medicare due on tips, a later pay can collect it until the 10th of the next month, or December 31 for tips paid in December. Anything still owed after that goes on their W-2</li>
            </ul>
            <p>Tips appear on the pay stub, the W-2 and the Form 941 worksheet.</p>

            <h2>Ireland</h2>
            <p>Irish employees can be paid weekly, fortnightly, four-weekly or monthly. Income tax (PAYE) and USC
            follow each employee's Revenue Payroll Notification (RPN), with their tax credits, rate band and USC
            bands. PRSI is worked out week by week for the employee's class, and MyFutureFund contributions are
            taken for the employees enrolled in auto-enrolment, up to the yearly cap. Benefits in kind, pensions,
            Local Property Tax and statutory sick pay are included.</p>
            <ul>
                <li><strong>RPNs:</strong> Argo Books makes the RPN request files you upload in ROS, one for your current employees and one for new ones, and reads the RPN file ROS gives back. An employee without an RPN pays emergency tax until one arrives</li>
                <li><strong>Payroll submissions:</strong> Each approved pay run makes the payroll submission file you upload in ROS on or before the pay date. Import the response ROS gives you, and fix a payslip Revenue refused with a correction file</li>
                <li><strong>Each month:</strong> The monthly totals let you check Revenue's statement before you accept it and pay Revenue</li>
                <li><strong>MyFutureFund:</strong> Import the AEPN file from the MyFutureFund employer portal, then each pay run makes the contribution file you upload there by 18:30 on the pay date</li>
                <li><strong>Enhanced Reporting:</strong> Small benefits, the remote working allowance and tax-free travel and subsistence go in the Enhanced Reporting file for ROS</li>
                <li><strong>Payslips:</strong> Each payslip shows income tax, USC, PRSI and MyFutureFund for this pay and the year to date, as the Payment of Wages Act asks</li>
                <li><strong>Leaving employees:</strong> Work out the final pay with untaken leave, and the leave date goes to Revenue on the final payroll submission. There is no P45 or P60: each employee sees their year in Revenue's myAccount</li>
            </ul>

            <h2>Singapore</h2>
            <p>Each Singapore employee's CPF follows their age and whether they are a citizen or a permanent
            resident, and permanent residents in their first two years get the lower rates. Ordinary wages are
            capped each month, and bonuses count toward the yearly ceiling, with any top-up worked out in December
            or in the employee's last month.</p>
            <ul>
                <li><strong>Community funds:</strong> The CDAC, ECF, MBMF or SINDA contribution is taken for each employee who belongs to that community, unless they opt out</li>
                <li><strong>CPF payment file:</strong> Each approved pay run makes the file you upload to CPF EZPay, with CPF, the Skills Development Levy and the funds. Payment is due by the 14th of the next month, and Argo Books works out the interest if you pay late</li>
                <li><strong>Year end:</strong> Enter benefits in kind for Appendix 8A, then make the IR8A file to upload to IRAS and give each employee their IR8A by 1 March</li>
                <li><strong>Leaving employees:</strong> For an employee who isn't a citizen, Argo Books tells you whether IR21 tax clearance is needed, holds their pay from the notice date, and works out their final pay</li>
            </ul>

            <h2>South Africa</h2>
            <p>South African employees can be paid weekly, fortnightly or monthly. PAYE follows the SARS tables
            with the tax rebates and medical credits, and each pay is checked against the tax year so far. UIF
            is worked out up to its monthly ceiling, and SDL is added once your yearly payroll is above the
            limit.</p>
            <ul>
                <li><strong>Employment Tax Incentive:</strong> For qualifying young employees, Argo Books works out the incentive each month and takes it off what you pay SARS, carrying any unused amount forward</li>
                <li><strong>Each month:</strong> Copy the EMP201 figures into eFiling, record the payment with its PRN, and make the UIF declaration file to email or upload</li>
                <li><strong>Year end:</strong> The EMP501 check compares your EMP201s, payments and certificates, then Argo Books makes the e@syFile import file and prints each IRP5 or IT3(a)</li>
                <li><strong>Leaving employees:</strong> Work out the final pay with unused leave, then print the UI-19, their certificate and a certificate of service</li>
            </ul>

            <h2>What Payroll Does Not Cover</h2>
            <p>Argo Books handles the common case for small employers. It does not currently support:</p>
            <ul>
                <li>Registered pension plan contributions or union dues</li>
                <li>The Quebec health services fund or labour standards contributions</li>
                <li>After-tax deductions such as a Roth 401(k) or wage garnishments</li>
                <li>A US employee working in more than one state in the same pay</li>
                <li>US territories, household employees, or farm workers filed on Form 943</li>
                <li>Indian payroll for tax years before 2026-27, weekly or fortnightly pay in India, employees who aren't resident in India, and minimum wage tables</li>
                <li>Irish pay dates before 2027, twice-monthly pay, PRSI Classes B, C, D, H, K and P, redundancy and ex gratia lump sums, share-based pay, and more than one employer registration number</li>
                <li>The Foreign Worker Levy, Appendix 8B, pensionable or voluntary CPF, weekly or fortnightly pay in Singapore, and more than one CPF Submission Number</li>
                <li>South African tax directive applications, defined benefit pension funds, share schemes, employer-provided accommodation, sick leave balances, and more than one PAYE reference</li>
                <li>Direct deposit or paying employees from within the app</li>
                <li>Filing or paying taxes for you, with CRA, Revenu Québec, the IRS, the SSA, a state, a local tax collector, the EPFO, ESIC, the Income Tax Department, Ireland's Revenue, MyFutureFund, the CPF Board, IRAS, SARS or the Department of Employment and Labour</li>
            </ul>
            <p>Year-end forms are generated for you to file yourself. See <a href="payroll-year-end.php" class="link">Payroll Year-End</a>.</p>

            <div class="page-navigation">
                <a href="invoicing.php" class="nav-button prev">
                    <span class="nav-label">Previous</span>
                    <span class="nav-title">&larr; Invoicing & Payments</span>
                </a>
                <a href="payroll-year-end.php" class="nav-button next">
                    <span class="nav-label">Next</span>
                    <span class="nav-title">Payroll Year-End &rarr;</span>
                </a>
            </div>
        </div>

<?php include __DIR__ . '/../../docs-footer.php'; ?>
