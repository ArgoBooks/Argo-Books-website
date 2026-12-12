<?php
require_once __DIR__ . '/../../../resources/icons.php';
$pageTitle = 'Loans';
$pageDescription = 'Record bank loans, vehicle loans and lines of credit. Split each payment into interest and principal so your Balance Sheet shows what you owe and only the interest counts as a cost.';
$currentPage = 'loans';
$pageCategory = 'features';

include __DIR__ . '/../../docs-header.php';
?>

        <div class="docs-content">
            <p>Loans records money your business has borrowed: a bank loan, a vehicle or equipment loan, or a line of credit. Each loan keeps track of what you borrowed, every payment you make and what you still owe. Each payment is split into interest and principal, so your Balance Sheet shows the debt and only the interest counts as a business cost.</p>

            <p>Loans is free on every plan. Find it under the <strong>Expenses</strong> section of the sidebar, right after Owner Money.</p>

            <div class="info-box">
                <strong>Not income, not an expense:</strong> money you borrow is not revenue, and the principal you pay back is not an expense. Only the interest counts as a cost.
            </div>

            <h2>The Loans Page</h2>
            <p>Three cards at the top show:</p>
            <ul>
                <li><strong>Owed:</strong> what all your loans owe today</li>
                <li><strong>Paid this year:</strong> payments dated this calendar year, interest included</li>
                <li><strong>Interest this year:</strong> the interest part of those payments</li>
            </ul>
            <p>The table has one row per loan, with its ID, Name, Lender, Rate, Owed, Last Payment and Status. Status is <strong>Owing</strong>, or <strong>Paid off</strong> once a loan owes nothing after at least one payment. Loans you still owe come first. The search box finds loans by ID, name, lender or notes, and the filter narrows the list to All, Owing or Paid off.</p>

            <h2>Adding a New Loan</h2>
            <ol class="steps-list">
                <li>Open <strong>Loans</strong> from the sidebar and click <strong>New Loan</strong></li>
                <li>Enter a <strong>Name</strong>, such as "Truck loan", and the <strong>Lender</strong> if you like</li>
                <li>Enter the <strong>Yearly rate (%)</strong>. This is optional, but it lets Argo Books fill in each payment's interest for you</li>
                <li>Enter the <strong>Amount borrowed</strong> and the <strong>Date borrowed</strong></li>
                <li>Add <strong>Notes</strong> if you like, then save</li>
            </ol>
            <p>The money you borrowed counts as cash in your bank on that date.</p>

            <h3>A loan you already owed before your books started</h3>
            <p>If you already owed the loan when you began using Argo Books, tick <strong>I already owed this before these books started</strong>. The two fields change to <strong>Balance owed</strong> and <strong>Owed on</strong>. Enter what you still owed on that date. The balance shows as owed, but it does not add to your cash, because your opening bank balance already reflects it.</p>

            <h2>Recording a Payment</h2>
            <ol class="steps-list">
                <li>Click <strong>Record Payment</strong> at the top of the page, or the record payment button on the loan's row</li>
                <li>Pick the <strong>Loan</strong> and check the <strong>Date</strong></li>
                <li>Enter the <strong>Amount</strong>, which is the whole payment that left your bank</li>
                <li>Check <strong>Interest in this payment</strong>. Beneath it, <strong>Taken off what you owe</strong> shows the principal and <strong>Owed after this</strong> shows what you will still owe</li>
                <li>Save the payment</li>
            </ol>
            <p>When the loan has an interest rate, Argo Books fills in Interest from what you owed, the rate and the days since the loan's last entry. This is only an estimate. <strong>Check the lender's statement and type in their figure</strong> if it is different. Your own figure is kept when you change the date or amount.</p>
            <p>The interest must be between zero and the amount paid, and the principal cannot be more than the loan owes on the payment's date or any later date.</p>

            <h3>Interest shows as an expense</h3>
            <p>A payment with interest adds one expense to your Expenses page in a <strong>Loan Interest</strong> category, dated on the payment date. That is the only place the interest is counted, so it lowers your profit once. This expense is changed on the Loans page: on the Expenses page it cannot be edited, deleted, returned or made into an asset. Edit the payment in the loan's History window and the expense changes with it.</p>

            <h2>Borrowing More on a Line of Credit</h2>
            <p>For a line of credit, open the loan's History window and click <strong>Borrow More</strong>. Enter the Date and Amount, add a Description or Notes if you like, and save. The new money adds to what you owe and to your cash.</p>

            <h2>History</h2>
            <p>Click the history button on a loan to open its History window. It lists every entry, newest first, with the date, type (<strong>Opening balance</strong>, <strong>Borrowed</strong> or <strong>Payment</strong>), amount, interest, principal, what was owed after it and a check when it is matched to a bank line. From here you can click <strong>Record Payment</strong> or <strong>Borrow More</strong>, and edit or delete any entry. The first entry can be edited but not deleted. A change that would leave later payments paying more than is owed is not saved.</p>
            <p>To change a loan's name, lender, rate or notes, use the edit button on its row. To change an amount, edit the entry in History.</p>
            <p>When a loan owes nothing after at least one payment, its status changes to <strong>Paid off</strong>. It stays in the list so you can still open its History. Deleting a loan removes it and all its entries, and asks you to confirm first. Every add, edit and delete can be undone, and appears under Loans in <a href="history-modal.php" class="link">Version History</a>.</p>

            <h2>In Your Reports</h2>
            <ul>
                <li><strong>Balance Sheet:</strong> a <strong>Loans</strong> liability shows what you owed on the report date. Cash goes up when you borrow and down by the principal you repay.</li>
                <li><strong>Cash Flow statement:</strong> under Financing Activities, <strong>Loans Received</strong> and <strong>Loan Principal Repaid</strong> (shown as a negative) list the borrowing and the principal paid back. The interest stays with your other expenses.</li>
                <li><strong>Income Statement:</strong> only the interest appears, as a Loan Interest row in your expenses. Borrowing and principal are left out.</li>
                <li><strong>Trial Balance and General Ledger:</strong> loans are listed in their own Loans line and group.</li>
            </ul>
            <p>If a loan entry's exchange rate is not available yet, the lines that depend on it show <strong>Pending</strong> until it is. See <a href="../reference/how-numbers-are-calculated.php" class="link">How Numbers Are Calculated</a>.</p>

            <h2>From Your Bank Statement</h2>
            <p>In <a href="bank-matching.php" class="link">Bank Matching</a>, once you have at least one loan, an unmatched line shows a <strong>Record as loan</strong> button. A withdrawal opens the Record Payment form and a deposit opens the Borrow More form, already filled in with the line's date, amount and description. Saving creates the entry and matches it to the line in one step.</p>

            <h2>Loans in Spreadsheets</h2>
            <p>Exporting to a spreadsheet adds two sheets. <strong>Loans</strong> lists each loan with its ID, Name, Lender, Rate, Currency, what is owed at the end of the date range, and Notes. <strong>Loan Entries</strong> lists each entry in the date range with its ID, Loan ID, Date, Type, Amount, Interest, Principal, Description and Notes. Both sheets are export only: importing a workbook skips them. See <a href="spreadsheet-export.php" class="link">Spreadsheet Export</a>.</p>

            <div class="page-navigation">
                <a href="owner-money.php" class="nav-button prev">
                    <span class="nav-label">Previous</span>
                    <span class="nav-title">&larr; Owner Money</span>
                </a>
                <a href="sales-tax.php" class="nav-button next">
                    <span class="nav-label">Next</span>
                    <span class="nav-title">Sales Tax &rarr;</span>
                </a>
            </div>
        </div>

<?php include __DIR__ . '/../../docs-footer.php'; ?>
