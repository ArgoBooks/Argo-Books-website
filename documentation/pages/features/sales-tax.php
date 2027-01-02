<?php
require_once __DIR__ . '/../../../resources/icons.php';
$pageTitle = 'Sales Tax';
$pageDescription = 'See what sales tax you owe each agency for each filing period, record your return and payment, and get a reminder before it is due.';
$currentPage = 'sales-tax';
$pageCategory = 'features';

include __DIR__ . '/../../docs-header.php';
?>

        <div class="docs-content">
            <p>The Sales Tax page shows what you owe in sales tax for each period you file, with each agency you are registered with, and records the returns you file. Argo Books works out each period's figures from your recorded sales, refunds and purchases, so you can copy them onto your return and then record the payment.</p>

            <p>Open <strong>Sales Tax</strong> from the sidebar, in the main section with Dashboard, Analytics, Insights and Reports.</p>

            <div class="info-box">
                <strong>Argo Books does not send your return.</strong> File with your tax authority as usual, then record the return here so your books show it as paid.
            </div>

            <h2>Before You Start</h2>
            <p>The page lists a group of periods for each agency you are registered with, such as the Canada Revenue Agency, or the Canada Revenue Agency and the British Columbia Ministry of Finance for a BC business. Your registrations, how often you file with each, and when your tax year starts are set in Edit Company. See <a class="link" href="tax-registrations.php">Tax Registrations</a>.</p>
            <p>Each sale and purchase carries a tax code that says which taxes it holds and which agency each is owed to. See <a class="link" href="tax-codes.php">Tax Codes</a>.</p>
            <p>A US company with no state set sees "Add your state in Edit Company so Argo Books can work out your sales tax and when each return is due." at the top of the page. Click <strong>Add your state</strong> to set it.</p>

            <h2>The Sales Tax Page</h2>
            <p>Four cards at the top show:</p>
            <ul>
                <li><strong>Owed now:</strong> what you owe across your periods that are not filed yet</li>
                <li><strong>Next filing due:</strong> the earliest return still to file, and how many days away it is</li>
                <li><strong>This period so far:</strong> what the current period owes up to today</li>
                <li><strong>Paid this year:</strong> what your filed returns paid this year</li>
            </ul>
            <p>The <strong>Filing periods</strong> table has a group for each registration, headed by the agency's name with its filing method, how often you file and its currency. Each period's figures are in that registration's currency. Periods start at your first sale or purchase, going back no further than two years.</p>

            <h2>What Each Column Means</h2>
            <ul>
                <li><strong>Collected:</strong> the tax on sales dated in the period</li>
                <li><strong>Refunded:</strong> the tax you handed back on refunds you gave customers in the period</li>
                <li><strong>Claimable:</strong> the tax you paid on purchases in the period that you can claim back</li>
                <li><strong>Reverse charge:</strong> the tax you account for yourself on purchases under the reverse charge. See <a class="link" href="reverse-charge-and-partly-claimable.php">Reverse Charge and Partly Claimable Purchases</a></li>
                <li><strong>Owed:</strong> what the period owes: collected, plus reverse charge, less refunded, less claimable</li>
            </ul>
            <p>When a period holds more than one tax, a line for each one follows under the row, such as the GST and QST of a Quebec business, so you can copy each figure onto its own line of the return. Where the agency adds surcharges on top of the tax, such as in China, each surcharge has its own line too. Tax typed on a sale or purchase without a tax code shows on a line of its own, <strong>Tax without a tax code</strong>. Under a simplified scheme, one more line shows what your sales owe under the scheme. See <a class="link" href="simplified-tax-schemes.php">Simplified Tax Schemes</a>.</p>
            <p>Every amount is converted at the rate on its own date. If a sale, purchase or refund in the period is waiting for its exchange rate, the period shows <strong>Pending</strong> and can be filed once it converts.</p>

            <h3>Example</h3>
            <p>A BC business makes one CA$100.00 sale in the quarter. The Canada Revenue Agency group shows CA$5.00 GST collected and owed, and the British Columbia Ministry of Finance group shows CA$7.00 PST collected and owed. Together they make up the CA$12.00 of sales tax payable on the Balance Sheet.</p>

            <h2>Periods and Statuses</h2>
            <ul>
                <li><strong>Open:</strong> the period has not ended yet</li>
                <li><strong>Due:</strong> the period has ended and the return is not late yet</li>
                <li><strong>Overdue:</strong> the due date has passed and the return is not filed</li>
                <li><strong>Filed:</strong> you recorded a return for the period</li>
                <li><strong>Nothing to pay:</strong> the period owes nothing, so it is not chased</li>
            </ul>
            <p>A year that starts after January is named by both its years, such as 2024-25, and a period that is not a calendar month, quarter or year is named by its months. If you change how often you file, returns you already filed stay in the list, and a period that a filed return covers only part of is listed for the rest of its dates.</p>

            <h2>When a Return Is Due</h2>
            <p>Each period's due date comes from its agency's rules for how often you file. With the Canada Revenue Agency, a quarter ending 31 March 2027 is due 30 April 2027. Where the agency asks for the tax to be paid each month ahead of the return, such as in Sri Lanka, the period shows <strong>Paid monthly</strong> under its due date. Point to it to see each month's payment date, and <strong>Next filing due</strong> shows the next payment. <a class="link" href="../reference/supported-countries.php">Supported Countries</a> lists the countries whose rules Argo Books knows.</p>

            <h2>Seeing the Return Form</h2>
            <p>If you are registered for sales tax in Canada, Australia or New Zealand, each period has a <strong>See the form</strong> button. It opens the period's figures laid out like the government's return, with the same line numbers and names, so you can copy each amount into your return when you file online.</p>
            <ul>
                <li><strong>Canada:</strong> the GST/HST return. If you use the Quick Method, the lines follow it, including the 1% credit.</li>
                <li><strong>Quebec:</strong> the GST/HST and QST return, with the QST lines in their own section. Check the QST line names against the Revenu Québec return before you copy them.</li>
                <li><strong>Australia:</strong> the business activity statement, with G1, 1A and 1B in whole dollars as the ATO asks for Simpler BAS. If you use full reporting, choose <strong>Full reporting</strong> at the top of the form to add G2, G3, G10 and G11, with the ATO's GST calculation worksheet (G1 to G20) behind them. Argo Books remembers your choice for the registration. Fill in G13, the purchases you use to make input-taxed sales, yourself. PAYG amounts on the same statement are not covered.</li>
                <li><strong>New Zealand:</strong> the GST return, boxes 5 to 15. Refunds on sales from earlier periods go in box 11, as Inland Revenue asks. Add any adjustments beyond the ones listed in boxes 9 and 13 yourself.</li>
            </ul>
            <p>Each line has a copy button that puts its amount on your clipboard. Click a line to see where its amount comes from, such as your sales, refunds or purchases with each tax code. The bottom of the form shows what you owe or the refund due to you, and <strong>Download PDF</strong> saves the return to keep with your records.</p>
            <p>The form shows your books as they are now. Once you have filed online, click <strong>File and pay</strong> to record the return.</p>
            <h2>Filing a Return</h2>
            <p>Each registration files its own return. Filing the Canada Revenue Agency's quarter leaves the British Columbia Ministry of Finance's quarter open until you file that one too.</p>
            <ol class="steps-list">
                <li>Click <strong>File and pay</strong> on a Due or Overdue period</li>
                <li>Check the amounts: <strong>Tax collected on sales</strong>, <strong>Less tax on refunds</strong>, <strong>Plus tax you account for under the reverse charge</strong> when there is any, and <strong>Less tax paid on purchases</strong>. Under a simplified scheme the first line is <strong>Owed on sales under the</strong> scheme's name. The year's last return can also show <strong>Less the advance already paid for the year</strong>, and in Italy a quarterly return adds <strong>Plus interest the agency adds for this frequency</strong>. See <a class="link" href="tax-registrations.php">Tax Registrations</a>. The total shows as <strong>Amount to pay</strong></li>
                <li>Enter the date in <strong>Paid on</strong>. It has to be after the period ends</li>
                <li>Choose <strong>Paid by</strong>: Bank transfer, Cheque, Credit card or Cash</li>
                <li>Add your <strong>Confirmation number</strong> if you have one</li>
                <li>Click <strong>Record Payment</strong></li>
            </ol>
            <p>The return records what each tax collected, refunded, claimed back and owed under the reverse charge, in the registration's currency, with the filing method and what the return owed. The paid date and method are saved with it, and the row shows Filed. A return that covers more than one registration says so under the period, such as "Filed as one return with" the other agency.</p>

            <h2>Taking a Return Back</h2>
            <p>Click <strong>Undo filing</strong> on a filed period to remove the return. If you had matched its payment to a bank statement line, that line becomes unmatched. Filing and taking back a return can both be undone with Undo.</p>

            <h2>Nothing to Pay, and Refunds</h2>
            <p>A period that owes nothing shows <strong>Nothing to pay</strong> and is not chased, but you can still record a nil return for it with <strong>File and pay</strong>.</p>
            <p>If your purchases carried more tax than your sales, the government owes you the difference. The period shows <strong>Refund due</strong>, and its button becomes <strong>File and claim refund</strong>. The form says <strong>Refund due to you</strong>. Enter the date in <strong>Received on</strong> and click <strong>Record Refund</strong> when it arrives.</p>

            <h2>Filed Periods Stay as You Filed Them</h2>
            <p>A filed return locks the sales, purchases and refunds it reported, so your books keep matching what you sent. A sale is locked by the first return that reported any of its taxes, so a BC sale with GST and PST is locked once either return is filed.</p>
            <p>To change something in a filed period, click <strong>Unlock</strong>, the lock button on the period. The row shows <strong>Unlocked</strong> until you lock it again. If a sale or purchase in an unlocked period changes, its row shows <strong>Changed since filed</strong> and tells you how much more or less it now owes than the return paid. That difference is included in Owed now, so you can put it right on your next return.</p>

            <h2>Countries Argo Books Hasn't Checked</h2>
            <p>If your company is in a country whose rules Argo Books hasn't checked, the page shows "Argo Books hasn't checked [country]'s rules. Confirm this amount before you file." above the list. The figures are still worked out from your records, and the periods show no due date, so check yours with your tax authority. A registration in another such country shows the same note in its own group.</p>

            <h2>Sales Owed to Countries You Aren't Registered In</h2>
            <p>Below the filing periods, Argo Books lists each place you sold to this year where you hold no registration, with your sales there beside the amount at which that place asks you to register. See <a class="link" href="tax-registrations.php#unregistered">Tax Registrations</a>.</p>

            <h2>Due-Date Reminder</h2>
            <p>The Dashboard shows a banner for the earliest return that is due within 14 days or is overdue, naming the agency, such as "British Columbia Ministry of Finance Q1 2027 is due 30 April 2027." Its <strong>File now</strong> button opens the Sales Tax page. The banner goes away when you file that return.</p>

            <h2>Matching the Payment in Bank Matching</h2>
            <p>In <a href="bank-matching.php" class="link">Bank Matching</a>, a filed return's payment can be matched to a withdrawal on your statement, and a refund you received to a deposit. This only marks the return as matched to the line.</p>

            <h2>In Your Reports</h2>
            <ul>
                <li><strong>Sales Tax Summary:</strong> groups your tax by agency, then by each tax, with what was collected, refunded, claimable and owed under the reverse charge, and what each agency is owed.</li>
                <li><strong>Sales Tax Liability report:</strong> in Reports, it lists each filing period with what it owes and what its return paid, named by agency when you have more than one registration. Periods that ended before the date range are brought forward as one line. The total matches the Sales Tax Payable on the Balance Sheet.</li>
                <li><strong>Balance Sheet:</strong> Sales Tax Payable goes down by each return you paid, and Cash goes down by the same amount on the day you paid. A refund you received does the opposite.</li>
                <li><strong>Cash Flow statement:</strong> the payment appears as <strong>Sales Tax Paid</strong> under operating activities.</li>
            </ul>
            <p>The payment is never an expense. The tax was never your money, so your profit does not change.</p>
            <p>Exporting to a spreadsheet adds a <strong>Sales Tax Filings</strong> sheet listing each return paid in the date range, with a <strong>Tax Parts</strong> column giving each tax by agency. It is export only, and importing a workbook skips it.</p>

            <div class="page-navigation">
                <a href="loans.php" class="nav-button prev">
                    <span class="nav-label">Previous</span>
                    <span class="nav-title">&larr; Loans</span>
                </a>
                <a href="tax-codes.php" class="nav-button next">
                    <span class="nav-label">Next</span>
                    <span class="nav-title">Tax Codes &rarr;</span>
                </a>
            </div>
        </div>

<?php include __DIR__ . '/../../docs-footer.php'; ?>
