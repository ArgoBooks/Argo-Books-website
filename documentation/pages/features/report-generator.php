<?php
require_once __DIR__ . '/../../../resources/icons.php';
$pageTitle = 'Report Generator';
$pageDescription = 'Learn how to generate professional single and multi-page reports with charts, accounting tables, and analytics in Argo Books using the 3-step wizard.';
$currentPage = 'report-generator';
$pageCategory = 'features';

include __DIR__ . '/../../docs-header.php';
?>

        <div class="docs-content">
            <p>Create professional, customized reports with charts, accounting tables, and analytics for presentations and financial analysis. The Report Generator uses a simple 3-step wizard to guide you through the process and supports multi-page reports for more detailed documents.</p>

            <h2>How to Generate a Report</h2>
            <ol class="steps-list">
                <li>Go to "Reports" in the navigation menu, under Main</li>
                <li>Follow the 3-step wizard to create your custom report</li>
            </ol>

            <h2>Step 1: Template & Settings</h2>
            <p>Choose a starting point for your report.</p>
            <ul>
                <li><strong>Pick a Report:</strong> Every report is listed by topic, such as Business overview, Who owes you, Taxes and For your accountant. Type in "Search reports..." to find one by name</li>
                <li><strong>Favorites:</strong> Click the star on a report to add it to Favorites at the top of the list. Click it again to remove it</li>
                <li><strong>Your Own Reports:</strong> Under "Your custom reports", choose "New blank report" to start from scratch, "New report from charts" to pick the charts you want, or a template you saved earlier</li>
                <li><strong>Name Your Report:</strong> Enter a name for your report</li>
                <li><strong>Set Date Range:</strong> Use quick presets (This Month, Last Quarter, This Year, etc.) or choose start and end dates</li>
            </ul>

            <h3>Accounting Report Templates</h3>
            <p>The following accounting report templates are available with pre-configured layouts and structured financial tables:</p>
            <ul>
                <li><strong>Income Statement:</strong> Revenue, expenses, and net income over the selected period. In the Layout Designer, select its table and use "Comparison" to show last year beside it, or a column for each month</li>
                <li><strong>Balance Sheet:</strong> Assets, liabilities, and equity at a point in time</li>
                <li><strong>Cash Flow:</strong> Cash coming in from sales and invoice payments, and going out on expenses, over the selected period, with buying and selling fixed assets shown separately as investing activities</li>
                <li><strong>General Ledger:</strong> Every transaction, listed by category with its debit or credit and a running balance</li>
                <li><strong>Trial Balance:</strong> Every account's balance, for your accountant</li>
                <li><strong>AR Aging:</strong> Outstanding customer payments grouped by age</li>
                <li><strong>Open Invoices:</strong> Every invoice still waiting to be paid</li>
                <li><strong>Customer Statement:</strong> What one customer owes you, ready to send to them (see below)</li>
                <li><strong>Sales Tax Summary:</strong> Your sales tax for the selected period, grouped by agency and then by each tax, with what was collected, refunded, claimable and owed under the reverse charge, and what each agency is owed</li>
                <li><strong>Sales by Product:</strong> Revenue and units sold, broken down per product</li>
                <li><strong>Sales Tax Liability:</strong> The sales tax owed for each filing period</li>
                <li><strong>Sales by Customer:</strong> Each customer's sales before tax, less refunds, and their share of the total. It adds up to the Income Statement's revenue. Choose a customer under Report Settings to list each of their sales instead</li>
                <li><strong>Expenses by Supplier:</strong> How many expenses each supplier had and what you spent with them, before and after tax</li>
                <li><strong>AP Aging:</strong> The bills you owe, grouped by how overdue they are</li>
                <li><strong>Unpaid Bills:</strong> Every bill you still have to pay</li>
                <li><strong>Payroll Remittance:</strong> What you owe for your payroll over the selected period to each agency, such as the CRA in Canada, the IRS and your state in the US, the EPFO and ESIC in India, Revenue and MyFutureFund in Ireland, the CPF Board in Singapore, or SARS in South Africa (available on any plan; running payroll needs Premium with payroll)</li>
                <li><strong>Payroll Summary:</strong> Each employee's gross pay, deductions and net pay, with the employer's contributions and the total payroll cost. In Canada the columns are CPP or QPP, EI or QPIP and income tax; in the US they are federal, state and local income tax, Social Security, Medicare and other taxes; in India, Ireland, Singapore and South Africa they are each country's own deductions, such as PF and ESI, USC and PRSI, CPF, or PAYE and UIF (available on any plan; running payroll needs Premium with payroll)</li>
                <li><strong>Inventory Valuation:</strong> What your stock is worth</li>
                <li><strong>Rentals:</strong> What is rented out today with the deposit held on each, what came back in the selected period and what it earned, and the deposits held in total</li>
                <li><strong>Asset Register:</strong> Every fixed asset you hold with what it cost, its depreciation in the selected period and so far, and what it's worth now, plus any sold or disposed of in the period. See <a class="link" href="assets.php">Fixed Assets</a></li>
            </ul>

            <h3>Customer Statements</h3>
            <p>A Customer Statement shows one customer what they owe you. After choosing the template, pick the customer under Report Settings, then export the statement as a PDF in step 3 and send it to them.</p>
            <ul>
                <li><strong>What they owe today:</strong> By default, the statement lists every unpaid invoice with its issue date, due date, amount, anything already paid on it, and the balance due. Overdue invoices are marked, and the amount due is totalled at the bottom</li>
                <li><strong>Activity between two dates:</strong> Tick "Show activity between two dates instead" to list what was invoiced and paid in a period. The statement starts from the balance before the period, keeps a running balance, and says on the page which dates it covers</li>
                <li><strong>Payments made since:</strong> If the customer has paid since the period ended, the statement shows that payment and what is still owed today, and marks invoices that are now paid, so an older statement does not look like money is still owed</li>
            </ul>
            <p>Draft and cancelled invoices are left out. Quotes do not appear until they become invoices.</p>

            <div class="info-box">
                <strong>Tip:</strong> Accounting reports are generated directly from your transaction records, with no Chart of Accounts setup required.
            </div>

            <div class="info-box">
                <strong>Note:</strong> Reports use the accrual basis, counting all invoiced revenue whether or not it has been paid, while the Dashboard and Analytics count only money collected. That is why the two can disagree. See <a class="link" href="../reference/how-numbers-are-calculated.php#cash-vs-accrual">How Numbers Are Calculated</a>.
            </div>

            <h2>Step 2: Layout Designer</h2>
            <p>Design your report using drag-and-drop functionality.</p>
            <ul>
                <li><strong>Add Charts:</strong> Choose from 30+ chart types across categories like Revenue, Expenses, Financial, Geographic, Customers, Returns, and more</li>
                <li><strong>Add Elements:</strong> Include text labels, images, date ranges, summary statistics, and tables</li>
                <li><strong>Add Accounting Tables:</strong> Insert structured financial tables with section headers, subtotals, and grand totals, available when using accounting report templates</li>
                <li><strong>Drag and Drop:</strong> Click and drag elements to position them on the canvas</li>
                <li><strong>Resize:</strong> Select an element and drag the corner handles to resize</li>
                <li><strong>Customize:</strong> Use the properties panel to adjust colors, fonts, borders, and alignment</li>
                <li><strong>Alignment Tools:</strong> Align and distribute multiple elements using the toolbar</li>
                <li><strong>Undo/Redo:</strong> Use Ctrl+Z and Ctrl+Y (Cmd+Z and Cmd+Y on a Mac) to undo or redo changes. See <a class="link" href="../reference/keyboard_shortcuts.php">Keyboard Shortcuts</a> for the rest</li>
            </ul>

            <h3>Multi-Page Reports</h3>
            <p>Reports can span multiple pages for more detailed documents.</p>
            <ul>
                <li><strong>Add Page:</strong> Use the "Add Page" button in the bottom toolbar to add a new page, or right-click a page and choose "Add new page" to add one right after it</li>
                <li><strong>Delete Page:</strong> Right-click a page and choose "Delete page"</li>
                <li><strong>Page Navigation:</strong> Scroll through pages in the designer. All pages are stacked vertically</li>
            </ul>

            <h2>Step 3: Preview and Export</h2>
            <p>Review your report and export in your preferred format.</p>
            <ul>
                <li><strong>Preview:</strong> See how your finished report will look. All pages are displayed in a scrollable view</li>
                <li><strong>Page Numbers:</strong> Multi-page reports automatically display "Page X of Y" for easy reference</li>
                <li><strong>Export Format:</strong> Choose PNG, JPEG, or PDF</li>
                <li><strong>Export:</strong> Select your save location and click "Create Report"</li>
            </ul>

            <p>For your yearly tax figures, choose "Tax Return Summary" under Taxes in the report list instead. See <a class="link" href="tax-return-summary.php">Tax Return Summary</a>. To send your books to your accountant, choose "Send to Accountant" under For your accountant. See <a class="link" href="send-to-accountant.php">Send to Accountant</a>.</p>

            <div class="page-navigation">
                <a href="predictive-analytics.php" class="nav-button prev">
                    <span class="nav-label">Previous</span>
                    <span class="nav-title">&larr; Predictive Analytics</span>
                </a>
                <a href="sales-tracking.php" class="nav-button next">
                    <span class="nav-label">Next</span>
                    <span class="nav-title">Expense/Revenue Tracking &rarr;</span>
                </a>
            </div>
        </div>

<?php include __DIR__ . '/../../docs-footer.php'; ?>
