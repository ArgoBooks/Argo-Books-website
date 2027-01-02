<?php
require_once __DIR__ . '/../../../resources/icons.php';
$pageTitle = 'Expense/Revenue Tracking';
$pageDescription = 'Learn how to track expenses and revenue in Argo Books. Add transactions, manage orders, and keep accurate records.';
$currentPage = 'sales-tracking';
$pageCategory = 'features';

include __DIR__ . '/../../docs-header.php';
?>

        <div class="docs-content">
            <p>Track all your business transactions with Argo Books. The Expenses and Revenue pages let you record, organize, and review every financial transaction in your business.</p>

            <h2>Expenses Overview</h2>
            <p>The Expenses page displays five summary cards at the top:</p>
            <ul>
                <li><strong>Monthly Expenses:</strong> Total spending for the current month</li>
                <li><strong>Transactions:</strong> Number of expense transactions</li>
                <li><strong>Receipts on File:</strong> Number of receipts attached to expenses</li>
                <li><strong>Returns:</strong> Number of expense returns</li>
                <li><strong>Bills to Pay:</strong> How much you owe on unpaid bills, and how much of it is overdue</li>
            </ul>

            <h2>Revenue Overview</h2>
            <p>The Revenue page displays four summary cards at the top:</p>
            <ul>
                <li><strong>Monthly Revenue:</strong> Total income for the current month</li>
                <li><strong>Transactions:</strong> Number of revenue transactions</li>
                <li><strong>Unique Customers:</strong> Number of distinct customers</li>
                <li><strong>Returns:</strong> Number of customer returns</li>
            </ul>

            <h2>Adding a Transaction</h2>
            <ol class="steps-list">
                <li>Go to "Expenses" (under the Expenses section) or "Revenue" (under the Revenue section) in the navigation menu</li>
                <li>Click the "Add Expense" or "Add Revenue" button</li>
                <li>On each line, pick an item or type a new one, pick or type its category, then enter the quantity and price</li>
                <li>Choose the date, and optionally assign a customer or supplier</li>
                <li>Attach a receipt if available (optional)</li>
                <li>Click "Add Expense" or "Add Revenue" to record the transaction</li>
            </ol>

            <div class="info-box">
                <strong>Sales tax:</strong> the <strong>Tax code</strong> beside the <strong>Tax</strong> amount is filled in from the customer or supplier, the product and its category. Pick another code, or type the tax amount yourself, and tick <strong>Prices include tax</strong> when the amounts already hold the tax. See <a class="link" href="tax-codes.php">Tax Codes</a>.
            </div>

            <div class="info-box">
                <strong>New items:</strong> An item or category you type that doesn't exist yet is created when you save, so there's no need to set up products first. A new item takes the price from its line.
            </div>

            <div class="info-box">
                <strong>Things you'll keep for years:</strong> For a purchase like a vehicle or equipment, tick "This is an asset I'll keep for years (depreciate it)" on the expense form. Your reports then spread its cost over the years you use it instead of counting it all at once. See <a class="link" href="assets.php">Fixed Assets</a>.
            </div>

            <h2>Multi-Item Transactions</h2>
            <p>A single transaction can include multiple products. Click the "Add Item" button to add additional line items to the same transaction. This is useful for recording orders or invoices that contain several products at once.</p>

            <h2>Bills</h2>
            <p>A bill is an expense you pay after it arrives, such as a supplier invoice. To record one, untick <strong>Paid</strong> on the expense form. A <strong>Due date</strong> field appears, set to 30 days after the expense date. Change it if the bill is due on another day.</p>
            <ul>
                <li><strong>Unpaid:</strong> the bill has not been paid yet</li>
                <li><strong>Overdue:</strong> the due date has passed and the bill is still unpaid</li>
            </ul>
            <p>The <strong>Bills to Pay</strong> card on the Expenses page shows how much you owe and how much of it is overdue.</p>

            <h3>Paying a bill</h3>
            <p>There are three ways to mark a bill as paid:</p>
            <ul>
                <li>Click <strong>Mark as paid</strong> on its row on the Expenses page</li>
                <li>Edit the expense and tick <strong>Paid</strong>, then set the <strong>Paid on</strong> date</li>
                <li>Match it to a withdrawal in <a class="link" href="bank-matching.php">Bank Matching</a>, which marks it paid on the date of the bank line. If you undo the match, the bill is owed again</li>
            </ul>
            <p>A paid bill keeps its due date.</p>

            <h3>How bills show in your numbers</h3>
            <ul>
                <li>An unpaid bill counts as a cost on its own date in the Income Statement, General Ledger and Sales Tax Summary</li>
                <li>It counts as money out in the Cash Flow statement and in Balance Sheet cash only once you pay it, on the day you paid it</li>
                <li>Until then it shows as <strong>Accounts Payable</strong> on the Balance Sheet, and in the <strong>AP Aging</strong> report, which shows which bills you owe and how overdue they are. The <strong>Unpaid Bills</strong> report lists every bill you still have to pay</li>
                <li>The Dashboard and Analytics leave an unpaid bill out until it is paid</li>
            </ul>

            <h2>Editing and Deleting Transactions</h2>
            <p>To modify an existing transaction, click the edit button in the actions column on the Expenses or Revenue page. You can update any field, add or remove line items, and attach or replace receipts, then click "Save Changes". To delete a transaction, click the delete button and confirm.</p>

            <h2>Filtering and Searching</h2>
            <p>Use the date range filter at the top of the page to view transactions within a specific period. You can also search by product name, category, or customer to quickly find the records you need.</p>

            <h2>Transaction Details</h2>
            <p>Each transaction records the following information:</p>
            <ul>
                <li><strong>Product(s):</strong> The items involved in the transaction</li>
                <li><strong>Amount:</strong> Quantity and unit price per item</li>
                <li><strong>Date:</strong> When the transaction occurred</li>
                <li><strong>Category:</strong> For organizing and reporting</li>
                <li><strong>Customer/Supplier:</strong> The party involved (optional)</li>
                <li><strong>Receipt:</strong> An attached image or document (optional)</li>
            </ul>

            <div class="info-box">
                <strong>Tip:</strong> Transactions automatically update your analytics dashboard, and the stock of any product with Track Inventory on. When that product is stocked at more than one location, the line asks which <a class="link" href="locations.php">location</a> to take stock from or add it to. See <a class="link" href="inventory.php">Inventory Management</a>.
            </div>

            <div class="page-navigation">
                <a href="report-generator.php" class="nav-button prev">
                    <span class="nav-label">Previous</span>
                    <span class="nav-title">&larr; Report Generator</span>
                </a>
                <a href="owner-money.php" class="nav-button next">
                    <span class="nav-label">Next</span>
                    <span class="nav-title">Owner Money &rarr;</span>
                </a>
            </div>
        </div>

<?php include __DIR__ . '/../../docs-footer.php'; ?>
