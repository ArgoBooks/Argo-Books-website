<?php
require_once __DIR__ . '/../../../resources/icons.php';
$pageTitle = 'Prices That Include Tax';
$pageDescription = 'Enter prices with the sales tax already inside them, as shops in the UK, Germany, Japan and many other countries show them, and Argo Books works out the tax from inside the price.';
$currentPage = 'prices-include-tax';
$pageCategory = 'features';

include __DIR__ . '/../../docs-header.php';
?>

        <div class="docs-content">
            <p>In many countries prices are shown with the sales tax already in them. With <strong>Prices include tax</strong> ticked, you enter the price your customer pays, and Argo Books works out the tax inside it. The total stays the price you entered.</p>

            <h2>Where to Find It</h2>
            <ul>
                <li><strong>Invoices and quotes:</strong> the <strong>Prices include tax</strong> box sits in the editor's side panel, under <strong>Tax code for all lines</strong>.</li>
                <li><strong>Sales and purchases:</strong> the box sits under the tax code in the Add Revenue and Add Expense windows.</li>
            </ul>
            <p>It starts ticked in countries where prices usually include tax, such as the United Kingdom, Germany and Japan, and unticked where tax is usually added at the till, such as Canada and the United States. You can change it on any invoice, quote, sale or purchase.</p>

            <h2>Example: a UK Price of £120</h2>
            <p>A UK business sells an item for £120.00 including VAT at 20%:</p>
            <div class="comparison-table-wrapper">
                <table class="comparison-table">
                    <tbody>
                        <tr><td>Price the customer pays</td><td>£120.00</td></tr>
                        <tr><td>VAT inside the price</td><td>£20.00</td></tr>
                        <tr><td>Before VAT</td><td>£100.00</td></tr>
                    </tbody>
                </table>
            </div>
            <p>The £20.00 goes on your VAT return, and your profit counts the £100.00. Without the box ticked, the same £120.00 would have £24.00 VAT added on top.</p>

            <h2>Example: More Than One Tax</h2>
            <p>When a code has more than one tax, each one is worked out from inside the price. A Quebec sale of CA$100.00 with <strong>GST 5% + QST 9.975%</strong> included holds CA$4.35 GST and CA$8.68 QST, CA$13.03 of tax on CA$86.97.</p>

            <h2>On Your Invoices</h2>
            <p>An invoice whose prices include tax has no separate tax line in its totals, since the tax is already in each line's price. Under the items it says "Prices include tax." with the tax inside the total listed beneath it, one line for each tax, so your customer can still see the VAT they paid.</p>

            <h2>Good to Know</h2>
            <ul>
                <li>Ticking or unticking the box works the tax out again from the amounts on the page.</li>
                <li>The Unit Price column on the Revenue and Expenses pages shows each record's price before tax, so records with and without tax in their prices compare evenly.</li>
                <li>A reverse charge is never inside the price, since the supplier doesn't charge it. See <a class="link" href="reverse-charge-and-partly-claimable.php">Reverse Charge and Partly Claimable Purchases</a>.</li>
                <li>A spreadsheet row with a total but no tax column, in a country where prices include tax, is saved with the box ticked and its tax worked out from inside the total. A UK row of £120.00 comes in as £100.00 plus £20.00 VAT. See <a class="link" href="spreadsheet-import.php">Spreadsheet Import</a>.</li>
            </ul>

            <div class="page-navigation">
                <a href="reverse-charge-and-partly-claimable.php" class="nav-button prev">
                    <span class="nav-label">Previous</span>
                    <span class="nav-title">&larr; Reverse Charge &amp; Partly Claimable</span>
                </a>
                <a href="payment-portal.php" class="nav-button next">
                    <span class="nav-label">Next</span>
                    <span class="nav-title">Payment Portal &rarr;</span>
                </a>
            </div>
        </div>

<?php include __DIR__ . '/../../docs-footer.php'; ?>
