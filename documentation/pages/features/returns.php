<?php
require_once __DIR__ . '/../../../resources/icons.php';
$pageTitle = 'Returns';
$pageDescription = 'Learn how to process and track product returns in Argo Books.';
$currentPage = 'returns';
$pageCategory = 'features';

include __DIR__ . '/../../docs-header.php';
?>

        <div class="docs-content">
            <p>Track product returns to keep your financial records and inventory levels accurate. Argo Books supports both expense returns (returning items to a supplier) and customer returns (customers returning items to you).</p>

            <h2>Returns Dashboard</h2>
            <p>The Returns page (under Tracking in the sidebar) displays four summary cards at the top:</p>
            <ul>
                <li><strong>Total Returns:</strong> All returns across both types</li>
                <li><strong>Expense Returns:</strong> Items returned to suppliers</li>
                <li><strong>Customer Returns:</strong> Items returned by customers</li>
                <li><strong>Total Refunded:</strong> Total value of all refunds issued</li>
            </ul>
            <p>The page has two tabs: <strong>Expense Returns</strong> and <strong>Customer Returns</strong>, letting you view each type separately.</p>
            <p>A return is recorded from the expense or revenue transaction it belongs to, so that transaction needs to exist first. See <a class="link" href="sales-tracking.php">Expense/Revenue Tracking</a>.</p>

            <h2>Recording an Expense Return</h2>
            <p>To return items from an expense transaction back to a supplier:</p>
            <ol class="steps-list">
                <li>Go to "Expenses" in the navigation menu, under Expenses</li>
                <li>Find the expense transaction containing the items to return</li>
                <li>Click "Mark as Returned" in the action buttons</li>
                <li>Choose how much of each item came back. See <a class="link" href="#return-form">The Return Form</a> below</li>
                <li>Select a return reason: Wrong item received, Quality issues, Not as Described, Duplicate order, Changed Mind, Better price elsewhere, or Other</li>
                <li>Add any notes and click "Record Return"</li>
            </ol>

            <h2>Recording a Customer Return</h2>
            <p>To process a return from a customer:</p>
            <ol class="steps-list">
                <li>Go to "Revenue" in the navigation menu, under Revenue</li>
                <li>Find the revenue transaction containing the items being returned</li>
                <li>Click "Mark as Returned" in the action buttons</li>
                <li>Choose how much of each item came back. See <a class="link" href="#return-form">The Return Form</a> below</li>
                <li>Select a return reason: Customer return, Wrong item sent, Quality issues, Not as Described, Changed Mind, Defective, or Other</li>
                <li>Add any notes and click "Record Return"</li>
            </ol>

            <h2 id="return-form">The Return Form</h2>
            <p>The form lists every item on the transaction with all of it chosen, so returning the whole order is one click. To return only part of it, lower the number in the "Return" column for each item. Whatever is left can be returned later, so the "Mark as Returned" button stays on the row until everything has come back.</p>
            <ul>
                <li><strong>Shipping and fees:</strong> If the transaction had shipping or a fee, tick "Refund the shipping" or "Refund the fee" to include it in the refund</li>
                <li><strong>Return Date:</strong> Starts as today. It cannot be in a sales tax period you have already filed</li>
                <li><strong>Restocking fee:</strong> Enter any amount kept back from the refund</li>
            </ul>
            <p>The summary at the bottom shows the items, tax, shipping and fees, restocking fee and the refund, with a note saying where the money goes.</p>

            <h2>What Happens When You Record a Return</h2>
            <ul>
                <li><strong>Stock:</strong> For products with Track Inventory on, "Put the returned items back in stock" (customer returns) or "Take the returned items out of stock" (expense returns) is ticked. Untick it if the stock should stay as it is, for example when a returned item cannot be sold again. See <a class="link" href="inventory.php">Inventory Management</a>.</li>
                <li><strong>Paid transactions:</strong> The refund is recorded on the return date, as money back from the supplier or money paid back to the customer</li>
                <li><strong>Unpaid bills and sales:</strong> The return comes off what you owe the supplier, or what the customer owes you, as a credit note. If a sale is partly paid, the return comes off what the customer still owes first, and anything more is refunded to them</li>
                <li><strong>Sales paid online:</strong> If the customer paid through the <a class="link" href="payment-portal.php">Payment Portal</a>, refund them through your payment provider. The refund arrives in Argo Books with the next payment sync</li>
                <li><strong>Audit Trail:</strong> A complete history of returns is maintained for reference</li>
            </ul>
            <p>A purchase recorded as an asset is not returned here. Sell or dispose of the asset on the <a class="link" href="assets.php">Assets</a> page instead.</p>

            <h2>Viewing Return History</h2>
            <p>Each return record shows the product, supplier or customer name, date, reason, refund amount, and any notes. Use the search and filter options to find specific returns by type, reason, or date range.</p>

            <h2>Undoing a Return</h2>
            <p>If a return was recorded by mistake, click "Undo Return" on the transaction's row and enter a reason. This removes the latest return on that transaction, takes out its refund and puts back any stock it moved. A return in a sales tax period you have filed cannot be undone until you unlock the period on the <a class="link" href="sales-tax.php">Sales Tax</a> page.</p>

            <div class="page-navigation">
                <a href="purchase-orders.php" class="nav-button prev">
                    <span class="nav-label">Previous</span>
                    <span class="nav-title">&larr; Purchase Orders</span>
                </a>
                <a href="lost-damaged.php" class="nav-button next">
                    <span class="nav-label">Next</span>
                    <span class="nav-title">Lost & Damaged Inventory &rarr;</span>
                </a>
            </div>
        </div>

<?php include __DIR__ . '/../../docs-footer.php'; ?>
