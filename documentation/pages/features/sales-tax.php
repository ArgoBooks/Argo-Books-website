<?php
require_once __DIR__ . '/../../../resources/icons.php';
$pageTitle = 'Sales Tax';
$pageDescription = 'See what sales tax you owe for each filing period, record your return and payment, and get a reminder before it is due.';
$currentPage = 'sales-tax';
$pageCategory = 'features';

include __DIR__ . '/../../docs-header.php';
?>

        <div class="docs-content">
            <p>The Sales Tax page shows what you owe in sales tax for each period you file, and records the returns you file. Argo Books works out each period's figures from your recorded sales, refunds and purchases, so you can copy them onto your return and then record the payment.</p>

            <p>Open <strong>Sales Tax</strong> from the sidebar, in the main section with Dashboard, Analytics, Insights and Reports.</p>

            <div class="info-box">
                <strong>Argo Books does not send your return.</strong> File with your tax authority as usual, then record the return here so your books show it as paid.
            </div>

            <h2>The Sales Tax Page</h2>
            <p>Four cards at the top show:</p>
            <ul>
                <li><strong>Owed now:</strong> what you owe across your periods that are not filed yet</li>
                <li><strong>Next filing due:</strong> the earliest return still to file, and how many days away it is</li>
                <li><strong>This period so far:</strong> what the current period owes up to today</li>
                <li><strong>Paid this year:</strong> what your filed returns paid this year</li>
            </ul>
            <p>The <strong>Filing periods</strong> table has one row for each period, with its Period, Tax collected, Claimed back, Net owed, Due date, Status and Actions. Periods start at your first sale or purchase, going back no further than two years.</p>

            <h2>Choosing How Often You File</h2>
            <p>Use the <strong>I file</strong> menu above the table to choose <strong>Monthly</strong>, <strong>Quarterly</strong> or <strong>Yearly</strong>. Until you choose, the periods are listed quarterly and the menu reads Choose. Pick the frequency your tax authority gave you, and the dashboard will remind you before each return is due.</p>
            <p>If you change how often you file later, returns you already filed stay in the list. A period that a filed return covers only part of is listed for the rest of its dates.</p>

            <h2>Tax Year Start Month</h2>
            <p>Yearly and quarterly periods count from the month your tax year starts. Choose it in <strong>Tax year starts in</strong>, beside the frequency. If you have not chosen one, it is July for Australia, where the financial year runs July to June, and January everywhere else. A year that starts after January is named by both its years, such as 2024-25, and a quarter that is not a calendar quarter is named by its months.</p>

            <h2>Periods and Statuses</h2>
            <ul>
                <li><strong>Open:</strong> the period has not ended yet</li>
                <li><strong>Due:</strong> the period has ended and the return is not late yet</li>
                <li><strong>Overdue:</strong> the due date has passed and the return is not filed</li>
                <li><strong>Filed:</strong> you recorded a return for the period</li>
                <li><strong>Nothing to pay:</strong> the period owes nothing, so it is not chased</li>
            </ul>

            <h2>What a Period Owes</h2>
            <p>Each period's net amount is worked out like this:</p>
            <ul>
                <li><strong>Tax collected:</strong> the sales tax on sales dated in the period</li>
                <li>less the tax on refunds you gave customers in the period</li>
                <li>less the tax you paid on purchases in the period that you can claim back</li>
            </ul>
            <p>This matches the Tax Summary report for the same dates, with each part rounded to the cent as a return reports it. Every amount is converted at the rate on its own date. If a sale, purchase or refund in the period is waiting for its exchange rate, the period shows <strong>Pending</strong> and cannot be filed until it converts.</p>

            <h2>When a Return Is Due</h2>
            <p>Argo Books uses the usual deadline for your company's country:</p>
            <ul>
                <li><strong>Canada:</strong> the last day of the month after the period ends, or three months after for a yearly return</li>
                <li><strong>United States:</strong> the 20th of the next month, as most states set it</li>
                <li><strong>United Kingdom:</strong> a month and seven days after the period ends, or two months after for a yearly return</li>
                <li><strong>Australia:</strong> the 28th of the next month for a quarter (28 February for the October to December quarter), the 21st for a month, and 31 October after a year</li>
                <li><strong>Anywhere else:</strong> the end of the next month</li>
            </ul>
            <p>Check your own due date with your tax authority. The date shown is a guide.</p>

            <h2>Filing a Return</h2>
            <ol class="steps-list">
                <li>Click <strong>File and pay</strong> on a Due or Overdue period</li>
                <li>Check the amounts: <strong>Tax collected on sales</strong>, <strong>Less tax on refunds</strong> and <strong>Less tax paid on purchases</strong>. The total shows as <strong>Amount to pay</strong></li>
                <li>Enter the date in <strong>Paid on</strong>. It has to be after the period ends</li>
                <li>Choose <strong>Paid by</strong>: Bank transfer, Cheque, Credit card or Cash</li>
                <li>Add your <strong>Confirmation number</strong> if you have one</li>
                <li>Click <strong>Record payment</strong></li>
            </ol>
            <p>The return records what the period owed as it stood, in your company currency. The paid date and method are saved with it, and the row shows Filed.</p>

            <h2>Taking a Return Back</h2>
            <p>Click <strong>Undo filing</strong> on a filed period to remove the return. If you had matched its payment to a bank statement line, that line becomes unmatched. Filing and taking back a return can both be undone with Undo.</p>

            <h2>Nothing to Pay, and Refunds</h2>
            <p>A period that owes nothing shows <strong>Nothing to pay</strong> and is not chased, but you can still record a nil return for it with <strong>File and pay</strong>.</p>
            <p>If your purchases carried more tax than your sales, the government owes you the difference. The period shows <strong>Refund due</strong>, and the form says <strong>Refund due to you</strong>. Enter the date in <strong>Received on</strong> and click <strong>Record refund</strong> when it arrives.</p>

            <h2>Changed Since Filed</h2>
            <p>A filed period is not locked. If you add or change a sale or purchase dated inside it afterward, its row shows <strong>Changed since filed</strong> and tells you how much more or less it now owes than the return paid. That difference is included in Owed now, so you can put it right on your next return.</p>

            <h2>Due-Date Reminder</h2>
            <p>Once you have chosen how often you file, the Dashboard shows a banner for the earliest return that is due within 14 days or is overdue, with a <strong>File now</strong> button that opens the Sales Tax page. It goes away when you file that return.</p>

            <h2>Matching the Payment in Bank Matching</h2>
            <p>In <a href="bank-matching.php" class="link">Bank Matching</a>, a filed return's payment can be matched to a withdrawal on your statement, and a refund you received to a deposit. This only marks the return as matched to the line.</p>

            <h2>In Your Reports</h2>
            <ul>
                <li><strong>Sales Tax Liability report:</strong> in Reports, it lists each filing period with what it owes and what its return paid. Periods that ended before the date range are brought forward as one line. The total matches the Sales Tax Payable on the Balance Sheet.</li>
                <li><strong>Balance Sheet:</strong> Sales Tax Payable goes down by each return you paid, and Cash goes down by the same amount on the day you paid. A refund you received does the opposite.</li>
                <li><strong>Cash Flow statement:</strong> the payment appears as <strong>Sales Tax Paid</strong> under operating activities.</li>
            </ul>
            <p>The payment is never an expense. The tax was never your money, so your profit does not change.</p>
            <p>Exporting to a spreadsheet adds a <strong>Sales Tax Filings</strong> sheet listing each return paid in the date range. It is export only, and importing a workbook skips it.</p>

            <div class="page-navigation">
                <a href="loans.php" class="nav-button prev">
                    <span class="nav-label">Previous</span>
                    <span class="nav-title">&larr; Loans</span>
                </a>
                <a href="payment-portal.php" class="nav-button next">
                    <span class="nav-label">Next</span>
                    <span class="nav-title">Payment Portal &rarr;</span>
                </a>
            </div>
        </div>

<?php include __DIR__ . '/../../docs-footer.php'; ?>
