<?php
require_once __DIR__ . '/../../../resources/icons.php';
$pageTitle = 'Tax Return Summary';
$pageDescription = 'See your year of business income and expenses on the lines of form T2125 in Canada or Schedule C in the US, and download a PDF worksheet.';
$currentPage = 'tax-return-summary';
$pageCategory = 'features';

include __DIR__ . '/../../docs-header.php';
?>

        <div class="docs-content">
            <p>If you are self-employed, you report your business income and expenses on a form that goes in with your
            personal tax return: form T2125 in Canada, or Schedule C in the US. Argo Books puts your year's figures on
            the lines of that form, in the form's order, ready to type into your tax software or hand to your accountant.
            It is available for companies in Canada and the US.</p>

            <div class="info-box">
                <p><strong>Note:</strong> Argo Books does not file the form or work out the tax you owe. It gives you the figures. You enter them with your personal return. If your business is a corporation, you file a T2 instead of these forms.</p>
            </div>

            <p>The form follows the business type in Edit Company. A corporation, co-operative or non-profit, or a US partnership, files a different return, so the window names that return instead and points you to the Income Statement for your accountant.</p>

            <h2>Opening the Window</h2>
            <ol class="steps-list">
                <li>Go to "Reports" and choose "Tax Return Summary" under Taxes in the report list</li>
                <li>Pick the "Tax year". The window opens on the latest year that has ended. If your financial year starts in a month other than January, each tax year runs from that month and is named by the year it ends in</li>
                <li>Check the Summary tab</li>
                <li>Choose a line for each category on the Categories tab if any are missing one</li>
                <li>Fill in the "Business use" boxes if they show</li>
                <li>Click "Download PDF"</li>
            </ol>

            <h2>The Summary Tab</h2>
            <p>The Summary tab lists your figures under the form's own line numbers and wording:</p>
            <ul>
                <li><strong>Income:</strong> Your sales for the year, less returns and refunds</li>
                <li><strong>Cost of goods sold:</strong> Shown only if you have any. It uses your opening and closing inventory and your purchases</li>
                <li><strong>Expenses:</strong> One line for each kind of expense. Click a line to see the categories on it</li>
                <li><strong>Totals:</strong> Gross profit, total expenses and your net income, with the home office amount taken off</li>
            </ul>
            <p>Your figures match the Income Statement for the same year, apart from the form's own rules, such as meals at 50%. Anything left out or reduced is named under "Worth knowing" at the bottom. The figures are on the accrual basis, the same as the Income Statement.</p>
            <p>Amounts are in Canadian dollars on the T2125 and US dollars on Schedule C. If your books are kept in another currency, each amount is converted at its own day's rate.</p>

            <h2>The Categories Tab</h2>
            <p>The Categories tab lists every expense category that has spending in the year, with a line to put it on. Each category goes on one line of the form.</p>
            <ul>
                <li>Argo Books picks a line for most categories from the category's name. You only need to correct the ones that are wrong</li>
                <li>A category with spending and no line has to get one before you can download. Categories such as "Travel &amp; Meals" that mix two kinds of expense need you to choose</li>
                <li>Choose "Leave out (not deductible)" for spending the form does not allow. It is listed under "Worth knowing"</li>
                <li>Changing a line updates the Summary tab straight away</li>
            </ul>

            <h2>Where the Other Figures Come From</h2>
            <ul>
                <li><strong>Wages:</strong> Taken from your pay runs</li>
                <li><strong>Bad debts:</strong> Invoices you have written off go on the bad debts line</li>
                <li><strong>Depreciation:</strong> Capital cost allowance (CCA) in Canada, or depreciation in the US, comes from the <a class="link" href="assets.php">Fixed Assets</a> page. In Canada, only assets with a CCA class are counted. Open an asset and choose its class if the window names it</li>
                <li><strong>Meals:</strong> Only 50% of what you spent counts. The line shows the full amount and the 50% share</li>
            </ul>

            <h2>Business Use</h2>
            <p>Some costs are partly personal. Tell Argo Books the business share for the year:</p>
            <ul>
                <li><strong>Vehicle used for business:</strong> The percentage of your vehicle categories, vehicle assets, vehicle loan interest and vehicle leasing that counts. Business parking, and parking and tolls on Schedule C, are added at their full amount. If you keep a <a class="link" href="mileage-log.php">Mileage Log</a>, Argo Books works it out from your trips and you do not type it</li>
                <li><strong>Canada, Home used for business:</strong> The percentage of your home costs that counts. It applies to categories you put on the business-use-of-home line. It can reduce your income to zero but cannot create a loss</li>
                <li><strong>US, home office:</strong> Enter the square feet of your home and the square feet used for business. The simplified method allows $5 for each square foot, up to 300 square feet, and never more than your profit. Leave home costs out of your categories when you use it</li>
            </ul>
            <p>Each year keeps its own numbers, and a new year starts from the latest earlier year's numbers. For the vehicle, it starts from that year's mileage log percentage when the log gives one.</p>

            <h2>Before You Can Download</h2>
            <p>Clear anything shown at the top of the window:</p>
            <ul>
                <li>A category with spending and no line: choose one on the Categories tab</li>
                <li>An amount waiting for an exchange rate: the line shows "Pending". Argo Books fetches the rate, so wait a moment</li>
                <li>Trips that add up to more than the odometer readings show: check the readings and trips on the <a class="link" href="mileage-log.php">Mileage</a> page</li>
                <li>The standard mileage rate is on but no trips are logged for the year: log your trips on the Mileage page, or turn the rate off</li>
                <li>The standard mileage rate is on for a year whose rate Argo Books does not have yet: turn the rate off or update Argo Books</li>
            </ul>
            <p>Other notes under "Worth knowing" are for your information and do not stop you.</p>

            <h2>The PDF Worksheet</h2>
            <p>"Download PDF" saves a worksheet named T2125-2026.pdf or ScheduleC-2026.pdf, with the year in the name. It lists each line with its number and amount, the categories under each expense line, your business use numbers and the notes. Type the figures into your tax software with your personal return, or give the PDF to your accountant.</p>

            <h2>What It Does Not Do</h2>
            <ul>
                <li>It does not file the form for you</li>
                <li>It does not work out the tax you owe</li>
                <li>It does not do the CCA schedule by class. It takes the year's CCA from your assets, so a sale of an asset belongs in your tax software</li>
                <li>It uses the accrual basis only. If you file on the cash basis, you need other totals</li>
            </ul>

            <div class="page-navigation">
                <a href="contractor-slips.php" class="nav-button prev">
                    <span class="nav-label">Previous</span>
                    <span class="nav-title">&larr; Contractor Slips</span>
                </a>
                <a href="mileage-log.php" class="nav-button next">
                    <span class="nav-label">Next</span>
                    <span class="nav-title">Mileage Log &rarr;</span>
                </a>
            </div>
        </div>

<?php include __DIR__ . '/../../docs-footer.php'; ?>
