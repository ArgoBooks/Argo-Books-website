<?php
require_once __DIR__ . '/../../../resources/icons.php';
$pageTitle = 'Tax Return Summary';
$pageDescription = 'See your year of business income and expenses on the lines of form T2125 in Canada, Schedule C in the US, the self-employment pages in the UK or the business and professional items schedule in Australia, and download a PDF worksheet.';
$currentPage = 'tax-return-summary';
$pageCategory = 'features';

include __DIR__ . '/../../docs-header.php';
?>

        <div class="docs-content">
            <p>If you are self-employed, you report your business income and expenses on a form that goes in with your
            personal tax return. Argo Books puts your year's figures on the lines of that form, in the form's order, ready
            to type into your tax software or hand to your accountant. It is available for companies in Canada, the US,
            the UK and Australia.</p>

            <table>
                <thead>
                    <tr><th>Country</th><th>Form</th><th>Tax year</th></tr>
                </thead>
                <tbody>
                    <tr><td>Canada</td><td>Form T2125</td><td>Your financial year, named by the year it ends in</td></tr>
                    <tr><td>US</td><td>Schedule C</td><td>Your financial year, named by the year it ends in</td></tr>
                    <tr><td>UK</td><td>The Self Assessment self-employment pages: the short version (SA103S), or the full version (SA103F) when your turnover is &pound;90,000 or more</td><td>6 April to 5 April, named like "2025-26"</td></tr>
                    <tr><td>Australia</td><td>The business and professional items schedule, item P8</td><td>1 July to 30 June, named like "2025-26"</td></tr>
                </tbody>
            </table>

            <div class="info-box">
                <p><strong>Note:</strong> Argo Books does not file the form or work out the tax you owe. It gives you the figures. You enter them with your personal return. If your business is a company, it files its own company return instead of these forms.</p>
            </div>

            <p>The form follows the country and business type in Edit Company. Some businesses file a different return, so the window names that return instead and points you to the Income Statement for your accountant:</p>
            <ul>
                <li><strong>Canada:</strong> A corporation, co-operative or non-profit</li>
                <li><strong>US:</strong> A partnership, S corporation, C corporation or non-profit</li>
                <li><strong>UK:</strong> A partnership or LLP, a limited company or a charity</li>
                <li><strong>Australia:</strong> A partnership, company, trust or non-profit</li>
            </ul>

            <h2>Opening the Window</h2>
            <ol class="steps-list">
                <li>Go to "Reports" and choose "Tax Return Summary" under Taxes in the report list</li>
                <li>Pick the "Tax year". The window opens on the latest year that has ended. In Canada and the US, if your financial year starts in a month other than January, each tax year runs from that month and is named by the year it ends in. In the UK and Australia, the year is always the country's tax year</li>
                <li>Check the Summary tab</li>
                <li>Choose a line for each category on the Categories tab if any are missing one</li>
                <li>Fill in the "Business use" boxes if they show</li>
                <li>Click "Download PDF"</li>
            </ol>

            <h2>The Summary Tab</h2>
            <p>The Summary tab lists your figures under the form's own line numbers, box numbers or labels, and its wording:</p>
            <ul>
                <li><strong>Income:</strong> Your sales for the year, less returns and refunds</li>
                <li><strong>Cost of goods sold:</strong> Shown only if you have any. It uses your opening and closing inventory and your purchases. On the UK pages, the cost of stock you sold goes on the box for goods bought for resale</li>
                <li><strong>Expenses:</strong> One line for each kind of expense. Click a line to see the categories on it</li>
                <li><strong>Totals:</strong> Your total expenses and net income, with gross profit and the home office amount where the form has them. On the UK pages, the capital allowances and your profit for tax purposes follow</li>
            </ul>
            <p>Your figures match the Income Statement for the same year, apart from the form's own rules, such as meals at 50% on the T2125, or entertainment left out in the UK and Australia. Anything left out or reduced is named under "Worth knowing" at the bottom. The figures are on the accrual basis, the same as the Income Statement.</p>
            <p>Amounts are in Canadian dollars on the T2125, US dollars on Schedule C, pounds on the UK pages and Australian dollars on the Australian schedule. If your books are kept in another currency, each amount is converted at its own day's rate.</p>

            <h2>The UK Self-Employment Pages</h2>
            <p>Your turnover for the tax year decides which pages you fill in. Under &pound;90,000, the window shows the short pages (SA103S). From &pound;90,000, it shows the full pages (SA103F). A line at the top of the window says which and why, and the year list switches between them as you change years.</p>
            <ul>
                <li><strong>Turnover:</strong> Your sales less refunds. If you are on the VAT Flat Rate Scheme, the VAT you keep is added to it</li>
                <li><strong>Accounting basis:</strong> The figures count sales when you make them and costs when you are billed, so a note asks you to put "X" in the traditional accounting box: box 8 on the short pages, box 10 on the full pages</li>
                <li><strong>Entertainment:</strong> Left out, since it is not an allowable expense. Meals while you travel for work go with your travel costs</li>
                <li><strong>Capital allowances:</strong> The depreciation in your books is left out. Equipment you bought in the tax year is claimed at its full cost as the Annual Investment Allowance. A car gets a writing-down allowance instead, so a note asks you to work it out. Land and buildings get no allowance</li>
                <li><strong>A different financial year:</strong> If your financial year is not the tax year, the figures still cover 6 April to 5 April, and a note tells you the dates to enter</li>
            </ul>
            <p>On the short pages, several kinds of cost share one box, such as interest and bank charges in box 17. The window adds them up for you. Your choice of line for each category carries over between the short and full pages.</p>

            <h2>The Australian Schedule</h2>
            <p>Item P8 of the business and professional items schedule has columns for primary production and other businesses. Argo Books fills in the non-primary production column.</p>
            <ul>
                <li><strong>Income:</strong> Your sales less refunds go on label J, other business income</li>
                <li><strong>GST:</strong> Amounts leave out GST, as the schedule asks when you are registered for GST</li>
                <li><strong>Cost of sales:</strong> Your opening stock, purchases and closing stock go on labels K, L and M</li>
                <li><strong>Entertainment:</strong> Left out, since it is not deductible. Meals while you travel for work go with all other expenses</li>
                <li><strong>Depreciation:</strong> The depreciation in your books goes on the depreciation label. A note reminds you that a small business can claim the instant asset write-off or use simplified depreciation instead</li>
                <li><strong>A different financial year:</strong> If your financial year is not the income year, the figures still cover 1 July to 30 June, and a note says so</li>
            </ul>

            <h2>The Categories Tab</h2>
            <p>The Categories tab lists every expense category that has spending in the year, with a line to put it on. Each category goes on one line of the form.</p>
            <ul>
                <li>Argo Books picks a line for most categories from the category's name. You only need to correct the ones that are wrong</li>
                <li>A category with spending and no line has to get one before you can download. Categories such as "Travel &amp; Entertainment" that mix two kinds of expense need you to choose</li>
                <li>Choose "Leave out (not deductible)" for spending the form does not allow. It is listed under "Worth knowing"</li>
                <li>Changing a line updates the Summary tab straight away</li>
            </ul>

            <h2>Where the Other Figures Come From</h2>
            <ul>
                <li><strong>Wages:</strong> Taken from your pay runs</li>
                <li><strong>Bad debts:</strong> Invoices you have written off go on the bad debts line</li>
                <li><strong>Depreciation:</strong> Capital cost allowance (CCA) in Canada, or depreciation in the US and Australia, comes from the <a class="link" href="assets.php">Fixed Assets</a> page. In Canada, only assets with a CCA class are counted. Open an asset and choose its class if the window names it. The UK pages use capital allowances instead, as described above</li>
                <li><strong>Meals:</strong> On the T2125, only 50% of what you spent counts. The line shows the full amount and the 50% share</li>
            </ul>

            <h2>Business Use</h2>
            <p>Some costs are partly personal. Tell Argo Books the business share for the year:</p>
            <ul>
                <li><strong>Vehicle used for business:</strong> The percentage of your vehicle categories, vehicle assets, vehicle loan interest and vehicle leasing that counts. Business parking, and parking and tolls on the other forms, are added at their full amount. If you keep a <a class="link" href="mileage-log.php">Mileage Log</a>, Argo Books works it out from your trips and you do not type it</li>
                <li><strong>Canada, Home used for business:</strong> The percentage of your home costs that counts. It applies to categories you put on the business-use-of-home line. It can reduce your income to zero but cannot create a loss</li>
                <li><strong>US, home office:</strong> Enter the square feet of your home and the square feet used for business. The simplified method allows $5 for each square foot, up to 300 square feet, and never more than your profit. Leave home costs out of your categories when you use it</li>
                <li><strong>UK and Australia, Home used for business:</strong> The percentage of your home costs that counts. It applies to categories you put on the home costs line, which sits inside the rent, rates, power and insurance box in the UK, and inside all other expenses in Australia. A note names the flat rate you can claim instead: HMRC's &pound;10, &pound;18 or &pound;26 a month, or the ATO's fixed rate for each hour you work from home</li>
            </ul>
            <p>Each year keeps its own numbers, and a new year starts from the latest earlier year's numbers. For the vehicle, it starts from that year's mileage log percentage when the log gives one.</p>

            <h2>Mileage Rates</h2>
            <p>Instead of your actual car costs, you can claim a rate for each business mile or kilometre you drive in your business cars. Tick the box under business use. It takes your trips from the <a class="link" href="mileage-log.php">Mileage Log</a> and uses the rate for each trip's date.</p>
            <ul>
                <li><strong>US, "Use the standard mileage rate":</strong> The IRS rate, plus your parking and tolls. See <a class="link" href="mileage-log.php">Mileage Log</a> for the rates</li>
                <li><strong>UK, "Use the simplified expenses mileage rate":</strong> 45p a mile (55p from 6 April 2026) for the first 10,000 business miles in each vehicle, then 25p, plus your other travel costs. It replaces your car and van running costs, hire or lease payments, loan interest and capital allowances on the vehicle. You cannot switch to it for a vehicle you have already claimed capital allowances on</li>
                <li><strong>Australia, "Use the cents per kilometre method":</strong> 88c a kilometre (91c from 1 July 2026), for at most 5,000 business km in each car. Anything past that is not claimed, and a note says how much. It replaces your actual car costs, lease payments, loan interest and the car's depreciation. Write S in the type box at label N</li>
            </ul>

            <h2>Before You Can Download</h2>
            <p>Clear anything shown at the top of the window:</p>
            <ul>
                <li>A category with spending and no line: choose one on the Categories tab</li>
                <li>An amount waiting for an exchange rate: the line shows "Pending". Argo Books fetches the rate, so wait a moment</li>
                <li>Trips that add up to more than the odometer readings show: check the readings and trips on the <a class="link" href="mileage-log.php">Mileage</a> page</li>
                <li>A mileage rate is on but no trips are logged for the year: log your trips on the Mileage page, or turn the rate off</li>
                <li>A mileage rate is on for a year whose rate Argo Books does not have yet: turn the rate off or update Argo Books</li>
            </ul>
            <p>Other notes under "Worth knowing" are for your information and do not stop you.</p>

            <h2>The PDF Worksheet</h2>
            <p>"Download PDF" saves a worksheet with the form and year in its name, such as T2125-2026.pdf, ScheduleC-2026.pdf, SA103S-2025-26.pdf, SA103F-2025-26.pdf or BPI-2025-26.pdf. It lists each line with its number and amount, the categories under each expense line, your business use numbers and the notes. Type the figures into your tax software with your personal return, or give the PDF to your accountant.</p>

            <h2>What It Does Not Do</h2>
            <ul>
                <li>It does not file the form for you</li>
                <li>It does not work out the tax you owe</li>
                <li>It does not do the CCA schedule by class. It takes the year's CCA from your assets, so a sale of an asset belongs in your tax software</li>
                <li>It does not work out UK writing-down allowances, balancing charges or the Australian instant asset write-off</li>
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
