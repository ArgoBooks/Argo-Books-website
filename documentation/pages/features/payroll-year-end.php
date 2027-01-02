<?php
require_once __DIR__ . '/../../../resources/icons.php';
$pageTitle = 'Payroll Year-End';
$pageDescription = 'Produce T4 slips and CRA XML, Quebec RL-1 slips and Records of Employment in Canada, or W-2s, the SSA file and quarterly return worksheets in the US, and see what you owe and when.';
$currentPage = 'payroll-year-end';
$pageCategory = 'features';

include __DIR__ . '/../../docs-header.php';
?>

        <div class="docs-content">
            <p>Once your pay runs are recorded, Argo Books produces the forms you have to give employees and
            file with the government. In Canada that means T4 slips, the T4 summary, Quebec RL-1 slips, and the
            Record of Employment file. In the US it means W-2s with the W-3, the file for the Social Security
            Administration (SSA), and worksheets for your quarterly and annual federal, state and local returns.
            You need employees and approved pay runs first; see <a class="link" href="payroll.php">Payroll</a>. Year-end forms need the Premium with payroll plan; without it, the Year end button opens the upgrade window.</p>

            <div class="info-box">
                <p><strong>Note:</strong> Argo Books does not file on your behalf. It generates the files, then you submit them through the CRA, Revenu Québec or ROE Web yourself. In the US, you upload the SSA file through Business Services Online and file your returns with the IRS, your state and any local tax collector yourself.</p>
            </div>

            <h2>Remittance Due</h2>
            <p>The payroll dashboard shows what has to reach CRA next and by when. This is deliberately
            <strong>last month's withholdings against this month's due date</strong>, not the current
            month's running total. A regular remitter pays by the 15th of the month following the month the
            deductions were withheld, so the figure you need is the one that has already closed.</p>
            <p>When you have paid, go to "Pay Runs", click "Record remittance" and confirm with "Record
            payment" on the day the payment leaves your bank. Argo Books records what you owe CRA, and Revenu
            Québec for Quebec employees, as an expense paid today, and takes it off what the Balance Sheet
            shows as owed.</p>
            <p>For a US company, the dashboard shows the next payment due, and what you owe is tracked for
            each agency: the IRS, your state's tax and unemployment agencies, and each local tax collector,
            plus anything owed to your 401(k), SIMPLE IRA, health insurance and HSA providers. The due dates
            follow the deposit schedules you set in "Payroll setup", including the IRS next-day rule when a
            pay run's taxes reach $100,000. To record a payment, go to "Pay Runs", click "Record payments",
            set the date you paid, and click "Record" beside the agency. Argo Books records it as an expense,
            such as "Payroll remittance - IRS".</p>

            <h2>T4 Slips and Summary</h2>
            <p>At year end, Argo Books produces both the slips your employees need and the file CRA needs:</p>
            <ol class="steps-list">
                <li>Go to "Pay Runs" and click "Year end"</li>
                <li>Select the tax year</li>
                <li>Enter your filing details, including your CRA payroll account number</li>
                <li>Clear anything listed under "Fix these before filing"</li>
                <li>Click "Download slips" for the PDFs to distribute, and "Export for filing" for the XML to upload</li>
            </ol>
            <p>The XML is wrapped in the T619 transmittal that CRA's electronic filing expects, so it can be
            uploaded as-is.</p>

            <div class="info-box">
                <p><strong>Deadline:</strong> T4s are due to CRA and to your employees by the last day of February.</p>
            </div>

            <div class="info-box">
                <p><strong>Note:</strong> The payroll account number is the one ending in <strong>RP</strong>, not RC. It is on your CRA statement of account. Quebec employers also need their Revenu Québec identification number, which is a different number found on your Revenu Québec statement.</p>
            </div>

            <h2>Amendments and Cancellations</h2>
            <p>If something was wrong on a slip you have already filed, regenerate it as an amendment rather
            than a new original. Argo Books supports all three types:</p>
            <ul>
                <li><strong>Original:</strong> The first filing for that employee and year</li>
                <li><strong>Amended:</strong> A correction to a slip already filed</li>
                <li><strong>Cancelled:</strong> A slip that should not have been filed at all</li>
            </ul>
            <p>Slips are selected per employee, so you can amend one person without regenerating the whole
            year. Tick only the employees whose slips changed.</p>

            <div class="info-box">
                <p><strong>Important:</strong> Send an amended return on its own. CRA rejects a return that mixes amended and original slips.</p>
            </div>

            <h2>Quebec RL-1</h2>
            <p>Employers in Quebec file with Revenu Québec as well as CRA. Argo Books produces RL-1 slips
            and the RL-1 summary as PDFs alongside the federal T4 package, covering QPP, QPIP and Quebec
            tax. They do not include the health services fund.</p>

            <h2>Record of Employment</h2>
            <p>An ROE is due within five days of an interruption of earnings, not at year end, so it is
            offered from the employee's row rather than from the year-end tool. Argo Books fills in what
            your pay runs already know, including the last day paid and the insurable hours and earnings for
            each pay period, and saves the file ROE Web accepts as an upload.</p>
            <ol class="steps-list">
                <li>On the Employees page, click the Record of Employment button on the employee's row</li>
                <li>Check the figures under "From your pay runs"</li>
                <li>Choose the reason for issuing, and whether you expect them back</li>
                <li>Enter who Service Canada should call about this ROE: someone at your company, not the employee</li>
                <li>Click "Save ROE XML" and upload the file to ROE Web</li>
            </ol>

            <div class="info-box">
                <p><strong>Tip:</strong> Not ready to submit? "Save as draft" makes a file ROE Web loads without submitting it, so you can check it there first. If you would rather key the figures in by hand, "View worksheet" shows them on one sheet.</p>
            </div>

            <h2>US: W-2s and the SSA File</h2>
            <p>For a US company, the year-end window has three tabs: "W-2s", "Quarterly" and "Annual". At
            year end, start with the W-2s:</p>
            <ol class="steps-list">
                <li>Go to "Pay Runs" and click "Year end"</li>
                <li>Select the tax year</li>
                <li>On the "W-2s" tab, check each employee's wages, federal tax, Social Security, Medicare and state wages</li>
                <li>Click "Download W-2s" for a PDF with each employee's W-2 and the W-3 summary</li>
                <li>Under "Sending the file to the SSA", enter the BSO user ID of the person who uploads the file, and who the SSA should contact about it</li>
                <li>Click "Create SSA file" and upload the file through the SSA's Business Services Online</li>
            </ol>
            <p>Each employee gets Copies B, C, 2, 1 and D of their W-2. Copy A and the W-3 go to the SSA as the
            file, so the W-3 in the PDF is a summary for your records. The file follows the SSA's EFW2 format.
            If it can't be created yet, the reason shows under the buttons, such as a missing EIN or company
            address.</p>

            <div class="info-box">
                <p><strong>Deadline:</strong> W-2s are due to your employees and to the SSA by January 31.</p>
            </div>

            <h2>US: W-2c Corrections</h2>
            <p>If a W-2 changes after you created the SSA file, it is listed under "W-2c corrections" with the
            boxes that changed. Click "Create W-2c" to make the corrected form for that employee, then click
            "Create SSA correction file" and upload it through Business Services Online. When only state or
            local figures changed, the SSA needs no correction file: give the employee their W-2c and send it to
            the state or locality.</p>

            <h2>US: Quarterly and Annual Returns</h2>
            <p>The "Quarterly" tab shows the figures for the quarter you choose:</p>
            <ul>
                <li><strong>Form 941 worksheet:</strong> Your quarterly federal return, with the Schedule B figures if you deposit semiweekly</li>
                <li><strong>State figures:</strong> For each state, the withholding return and the unemployment wage report</li>
                <li><strong>Local taxes:</strong> For each local tax collector, the wages and tax for each area</li>
            </ul>
            <p>The "Annual" tab shows the Form 940 worksheet for federal unemployment, with the Schedule A
            figures when you pay wages in more than one state or in a state with a credit reduction, and each
            state's withholding reconciliation. If you file Form 944 once a year instead of Form 941 each
            quarter, its worksheet is here too. Tick that option in "Payroll setup".</p>
            <p>Each worksheet lists the form's line numbers with the amounts, ready to copy onto the form or
            into your e-file provider. Wages entered under "Earlier this year" count in the quarter their "Paid
            up to" date falls in.</p>

            <div class="info-box">
                <p><strong>Deadline:</strong> Form 941 is due by the last day of the month after each quarter. Form 940 is due by January 31.</p>
            </div>

            <h3>Marking a Return as Filed</h3>
            <p>Once you have filed a return, click "Mark as filed" on it, and Argo Books keeps the figures as
            filed. Creating the SSA file does the same for the W-2s. If you later void a pay run or add one
            dated in that period, the return shows "Changed since filed", with the filed and current figures
            side by side on each line. Those are the figures an amended return asks for.</p>

            <h2>Before You File</h2>
            <p>The year-end tool lists anything that would stop a filing under "Fix these before filing",
            so work through that first. It also shows your total employment income and tax for the year,
            which is worth comparing against what you actually remitted to CRA over the twelve months.</p>
            <p>Two details that are easy to miss:</p>
            <ul>
                <li><strong>Dental coverage codes</strong> are required on every T4, so an employee missing one will hold up the filing</li>
                <li><strong>Social insurance numbers</strong> are not strictly required for a T4, and one will file without them, but the contributions are then not credited to that employee. An RL-1 or a Record of Employment does require one</li>
            </ul>
            <p>In the US, the four Form 941 worksheets are worth comparing against what you deposited with the
            IRS over the year before you create the SSA file.</p>

            <div class="page-navigation">
                <a href="payroll.php" class="nav-button prev">
                    <span class="nav-label">Previous</span>
                    <span class="nav-title">&larr; Payroll</span>
                </a>
                <a href="contractor-slips.php" class="nav-button next">
                    <span class="nav-label">Next</span>
                    <span class="nav-title">Contractor Slips &rarr;</span>
                </a>
            </div>
        </div>

<?php include __DIR__ . '/../../docs-footer.php'; ?>
