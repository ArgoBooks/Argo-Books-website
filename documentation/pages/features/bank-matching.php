<?php
require_once __DIR__ . '/../../../resources/icons.php';
$pageTitle = 'Bank Matching';
$pageDescription = 'Import a bank statement and match each line against your recorded revenue and expenses to verify your books and catch anything missing or duplicated.';
$currentPage = 'bank-matching';
$pageCategory = 'features';

include __DIR__ . '/../../docs-header.php';
?>

        <div class="docs-content">
            <p>Bank Matching lets you import a bank statement and check it against what you have recorded in Argo Books. Each line on the statement is matched to your recorded revenue and expenses, so you can confirm your books are complete and catch anything that is missing or entered twice. There are no bank connections to set up. You import a statement that you download from your bank.</p>

            <p>Bank statement lines are reference data only. Importing a statement never creates expenses or revenue, and it never changes your transactions. The only thing matching does is mark a record as matched to a statement line.</p>

            <div class="info-box">
                <strong>Looking to add transactions instead?</strong> Bank Matching only verifies your books. To <em>create</em> expenses and revenue from a statement, use <a href="bank-statement-import.php" class="link">Bank Statement Import</a>.
            </div>

            <h2>How Bank Matching Works</h2>
            <ol class="steps-list">
                <li>Open <strong>Bank Matching</strong> from the sidebar, under Import</li>
                <li>Click <strong>Import statement</strong>, then <strong>Choose statement</strong>, and pick the statement file from your bank</li>
                <li>Argo Books reads the columns and automatically matches each line against your books</li>
                <li>Review the results: confident matches are confirmed for you, likely matches are suggested for you to accept, and anything left over is flagged as unmatched</li>
            </ol>

            <h2>Importing a Statement</h2>
            <p>The importer reads CSV and Excel statements, PDF statements, the OFX, QFX and QBO files most banks offer for Quicken and QuickBooks, and photos or scans of a paper statement (JPG, PNG, WebP, HEIC or TIFF). For a CSV or Excel statement, it maps the columns to the fields Bank Matching needs:</p>
            <div class="two-column-list">
                <ul>
                    <li>Date</li>
                    <li>Description</li>
                    <li>Amount (signed)</li>
                </ul>
                <ul>
                    <li>Debit / Credit (separate columns)</li>
                    <li>Balance</li>
                    <li>Reference</li>
                </ul>
            </div>
            <p>Column detection happens locally and instantly, recognizing common header names (and tolerating a few preamble rows). If your statement uses unusual or cryptic headers that can't be recognized, the AI smart importer is used as a backup to map the columns. A PDF statement or a photo is always read with AI. Whenever AI reads a statement, it counts as one of your monthly bank statement imports. A statement only needs a date and either an Amount column or Debit/Credit columns.</p>
            <p>If most lines on a statement are money in, as on a card statement that lists purchases as positive amounts, Argo Books asks whether to make them money out before adding them.</p>
            <p>Lines you have already imported from an earlier statement are left out, so overlapping statements are safe to import. In the sample company, <strong>Use a sample statement</strong> lets you try Bank Matching without a file of your own.</p>

            <h3>Keeping Statements Up to Date</h3>
            <p>The top of the Bank Matching page shows the date your statements are imported up to. If that date is more than five weeks ago, Argo Books reminds you when you open your company, and clicking the reminder takes you straight to the import.</p>

            <h2>Match Statuses</h2>
            <ul>
                <li><strong>Matched:</strong> Confirmed and linked to a recorded transaction.</li>
                <li><strong>Suggested:</strong> One or more records were found. Accept the best one or choose another.</li>
                <li><strong>Unmatched:</strong> No matching record was found. This usually means a transaction you forgot to record.</li>
                <li><strong>Ignored:</strong> A line you have set aside (for example an internal transfer) that you do not want to track.</li>
            </ul>

            <h2>Owner Money, Loans and Sales Tax</h2>
            <p>Not every line on a statement is a sale or an expense. Bank Matching can match a line to these records too:</p>
            <ul>
                <li><strong>Owner money:</strong> a deposit can match a Money In entry and a withdrawal a Money Out entry. See <a href="owner-money.php" class="link">Owner Money</a>.</li>
                <li><strong>Loan entries:</strong> a deposit can match money you borrowed and a withdrawal a loan payment. See <a href="loans.php" class="link">Loans</a>.</li>
                <li><strong>Sales tax:</strong> a withdrawal can match a return you filed and a deposit a refund you received. See <a href="sales-tax.php" class="link">Sales Tax</a>.</li>
            </ul>
            <p>These show as their own record types when you choose a match, and in the type filter on the Missing from statement tab.</p>

            <h3>Recording a line that has no record yet</h3>
            <p>On an unmatched line, use the buttons in the Actions column:</p>
            <ul>
                <li><strong>Record as owner money:</strong> creates an owner money entry from the line's date, amount and description and matches it in one step. A deposit becomes Money In and a withdrawal becomes Money Out.</li>
                <li><strong>Record as loan:</strong> shows once you have at least one loan. A withdrawal opens the Record Payment form and a deposit opens the Borrow More form, filled in from the line. Saving creates the entry and matches it.</li>
            </ul>
            <p>A deposit that pays several invoices at once matches the whole payment.</p>
            <p>Deleting a matched entry frees its statement line, and undoing the delete matches it again.</p>

            <h2>Missing from Statement Tab</h2>
            <p>The <strong>Missing from statement</strong> tab is the other side of the check: it lists your recorded revenue and expenses that no statement line matched. These are entries that may be missing from your bank statement, or that you may have recorded twice. Records with the same amount around the same date are flagged as a <strong>possible duplicate</strong>. You can search these records and filter them by date range and record type.</p>

            <h2>List and Calendar Views</h2>
            <p>Both tabs have a <strong>List</strong> and a <strong>Calendar</strong> toggle in the top right of the table, next to the search and filter buttons. List is the detailed table described above. Calendar gives you a year-at-a-glance overview, so you can see which months are fully checked and which still need attention.</p>
            <p>The calendar shows a grid of all twelve months for one year. Use the arrows beside the year to step between years. Each month tile shows a count of how many lines (or records) are matched out of the total for that month, and is colored by status:</p>
            <ul>
                <li><strong>Green (Fully matched):</strong> every line that month is matched, or set aside.</li>
                <li><strong>Amber (Partially matched):</strong> some lines that month are still outstanding.</li>
                <li><strong>Red (Not matched):</strong> nothing that month is matched yet.</li>
                <li><strong>Grey:</strong> nothing recorded for that month.</li>
            </ul>

            <div class="page-navigation">
                <a href="bank-statement-import.php" class="nav-button prev">
                    <span class="nav-label">Previous</span>
                    <span class="nav-title">&larr; Bank Statement Import</span>
                </a>
                <a href="rental.php" class="nav-button next">
                    <span class="nav-label">Next</span>
                    <span class="nav-title">Rental Management &rarr;</span>
                </a>
            </div>
        </div>

<?php include __DIR__ . '/../../docs-footer.php'; ?>
