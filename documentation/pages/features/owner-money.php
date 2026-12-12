<?php
require_once __DIR__ . '/../../../resources/icons.php';
$pageTitle = 'Owner Money';
$pageDescription = 'Record money you put into the business or take out of it for yourself. Owner Money keeps your bank balance and Balance Sheet right without ever counting as income or an expense.';
$currentPage = 'owner-money';
$pageCategory = 'features';

include __DIR__ . '/../../docs-header.php';
?>

        <div class="docs-content">
            <p>Owner Money records the money you move between your own pocket and the business. Money In is cash you put into the business, such as a transfer from a personal account to cover a slow month. Money Out is cash you take out for yourself. Recording it keeps your bank balance and your Balance Sheet right, without touching your income, expenses, profit or tax.</p>

            <p>Owner Money is free on every plan. Find it under the <strong>Expenses</strong> section of the sidebar, right after Expenses.</p>

            <div class="info-box">
                <strong>Opening bank balance:</strong> the opening balance in Edit Company is the figure for the day your books start. Owner Money records what moves after that day.
            </div>

            <h2>The Owner Money Page</h2>
            <p>Three cards at the top show this year's totals in your company currency:</p>
            <ul>
                <li><strong>Money In:</strong> the total you put in</li>
                <li><strong>Money Out:</strong> the total you took out</li>
                <li><strong>Net:</strong> Money In minus Money Out</li>
            </ul>
            <p>Below them, the table lists every entry with its ID, Date, Type (an In or Out badge), Description and Amount. Money in shows with a plus sign and money out with a minus sign. The Bank column shows a check once the entry is matched to a bank statement line. The newest entries are first.</p>

            <h2>Recording Money In or Money Out</h2>
            <ol class="steps-list">
                <li>Open <strong>Owner Money</strong> from the sidebar</li>
                <li>Click <strong>Money In</strong> for money you put in, or <strong>Money Out</strong> for money you took out</li>
                <li>Check the date, which is today by default, and enter the <strong>Amount</strong></li>
                <li>Add a <strong>Description</strong> and <strong>Notes</strong> if you like, such as "Transfer from personal account"</li>
                <li>Click <strong>Save</strong></li>
            </ol>
            <p>The form has a Money In and Money Out switch at the top, so if you opened the wrong one you can change it before saving. Enter the amount as a positive number either way. The entry is kept in your company currency.</p>

            <div class="info-box">
                <strong>Never income or an expense:</strong> Owner Money does not count as revenue, an expense or profit. It stays out of the Income Statement, sales tax, the Tax Summary, the Dashboard, Analytics and Insights.
            </div>

            <h2>Editing, Deleting and Undo</h2>
            <p>Use the edit and delete buttons in the Actions column to change or remove an entry. Every add, edit and delete is one step you can undo and redo, and each one is listed under Owner in <a href="history-modal.php" class="link">Version History</a>. Deleting an entry that was matched to a bank statement line frees that line again, and undoing the delete matches it again.</p>

            <h2>Search and Filter</h2>
            <p>The search box finds entries by ID, description or notes. Click the filter button to open <strong>Filter Owner Money</strong>, where you can narrow the list by:</p>
            <ul>
                <li><strong>Type:</strong> All, Money In or Money Out</li>
                <li><strong>Date Range:</strong> From and To</li>
                <li><strong>Amount Range:</strong> Min and Max</li>
            </ul>
            <p>Click <strong>Apply Filters</strong> to apply them, or <strong>Clear filters</strong> to start over.</p>

            <h2>In Your Reports</h2>
            <ul>
                <li><strong>Balance Sheet:</strong> cash includes the money you put in and leaves out the money you took out. Under Equity, <strong>Owner Contributions</strong> lists what you put in and <strong>Owner Draws</strong> lists what you took out, shown as a negative. They appear before Owner's Equity, which is what is left over.</li>
                <li><strong>Cash Flow statement:</strong> Owner Contributions and Owner Draws appear under <strong>Financing Activities</strong>, and Net Change in Cash includes them.</li>
                <li><strong>Trial Balance and General Ledger:</strong> Owner Contributions and Owner Draws are listed in their own groups.</li>
            </ul>
            <p>If an entry's exchange rate is not available yet, the report lines that depend on it show <strong>Pending</strong> until it is. See <a href="../reference/how-numbers-are-calculated.php" class="link">How Numbers Are Calculated</a> for more.</p>

            <h2>From Your Bank Statement</h2>
            <p>There are two ways to record owner money straight from a statement:</p>
            <ul>
                <li><strong>Bank Matching:</strong> on an unmatched line, click the <strong>Record as owner money</strong> button. It creates the entry from the line's date, amount and description and matches it in one step. A deposit also matches an existing Money In entry, and a withdrawal matches a Money Out entry. See <a href="bank-matching.php" class="link">Bank Matching</a>.</li>
                <li><strong>Bank Statement Import:</strong> click <strong>Owner money</strong> on a row to import it as owner money instead of a sale or expense. A deposit becomes Money In and a withdrawal becomes Money Out. See <a href="bank-statement-import.php" class="link">Bank Statement Import</a>.</li>
            </ul>

            <h2>Owner Money in Spreadsheets</h2>
            <p>Exporting to a spreadsheet adds an <strong>Owner Money</strong> sheet with these columns: ID, Date, Type, Description, Amount, Currency and Notes. It covers the date range you chose for the export. Importing reads the sheet back, so a workbook you exported comes back the same. See <a href="spreadsheet-export.php" class="link">Spreadsheet Export</a> and <a href="spreadsheet-import.php" class="link">Spreadsheet Import</a>.</p>
            <p>The <strong>Type</strong> column understands these words:</p>
            <ul>
                <li><strong>In</strong>, <strong>Contribution</strong> or <strong>Deposit</strong> for money in</li>
                <li><strong>Out</strong>, or any word containing "draw" such as <strong>Draw</strong>, <strong>Drawings</strong> or <strong>Withdrawal</strong>, for money out</li>
                <li>Leave Type empty and a positive amount is money in and a negative amount is money out</li>
            </ul>
            <p>A row with any other word in Type is skipped and counted in the import summary.</p>

            <div class="page-navigation">
                <a href="sales-tracking.php" class="nav-button prev">
                    <span class="nav-label">Previous</span>
                    <span class="nav-title">&larr; Expense/Revenue Tracking</span>
                </a>
                <a href="loans.php" class="nav-button next">
                    <span class="nav-label">Next</span>
                    <span class="nav-title">Loans &rarr;</span>
                </a>
            </div>
        </div>

<?php include __DIR__ . '/../../docs-footer.php'; ?>
