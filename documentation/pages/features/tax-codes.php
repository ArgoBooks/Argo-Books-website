<?php
require_once __DIR__ . '/../../../resources/icons.php';
$pageTitle = 'Tax Codes';
$pageDescription = 'Every sale, purchase and invoice line carries a tax code that says which taxes apply, at what rate and which agency they are owed to. See how codes are filled in and how to change one.';
$currentPage = 'tax-codes';
$pageCategory = 'features';

include __DIR__ . '/../../docs-header.php';
?>

        <div class="docs-content">
            <p>Every sale, purchase and invoice line in Argo Books carries a tax code. The code says which taxes apply, at what rate, and which agency each one is owed to. Argo Books fills the code in for you from where you and your customer or supplier are, so each tax lands on the right return on the <a class="link" href="sales-tax.php">Sales Tax</a> page.</p>

            <h2>What a Tax Code Holds</h2>
            <p>A code has a name, such as <strong>HST 13% (ON)</strong> or <strong>GST 5% + QST 9.975%</strong>, and one or more taxes, called parts. Each part has its rate and the agency it is owed to. A Quebec sale with GST and QST has two parts, so each one is counted and filed on its own.</p>
            <p>When you pick a code, its kind shows beside its name:</p>
            <ul>
                <li><strong>Standard</strong> and <strong>Reduced rate:</strong> tax is charged at the code's rate</li>
                <li><strong>Zero-rated</strong> and <strong>Exempt:</strong> no tax is charged, such as on zero-rated groceries in Canada</li>
                <li><strong>Out of scope:</strong> the sale or purchase has no sales tax at all, such as <strong>No tax</strong></li>
                <li><strong>Reverse charge:</strong> the buyer accounts for the tax rather than the seller. See <a class="link" href="reverse-charge-and-partly-claimable.php">Reverse Charge and Partly Claimable Purchases</a></li>
                <li><strong>Partly claimable:</strong> a purchase code where only part of the tax can be claimed back, such as meals</li>
            </ul>
            <p>Rates follow their own start dates. A sale dated before a rate changed uses the old rate, and one dated on or after the change uses the new one. A Nova Scotia sale dated before 1 April 2025 is taxed at 15% HST, and one dated on or after that day at 14%.</p>

            <h2>How a Code Is Filled In</h2>
            <h3>On a sale or invoice</h3>
            <p>Argo Books looks at:</p>
            <ul>
                <li><strong>Where your customer is:</strong> the country and province or state in the customer's address. A customer with no address is treated as being where you are.</li>
                <li><strong>The product's tax type:</strong> set in <strong>Tax type</strong> on the product, such as Groceries, Books or Children's clothing. A product left on Standard takes the usual rate.</li>
                <li><strong>Whether the customer is a business:</strong> a customer with a <strong>Tax number (VAT, GST or similar)</strong> counts as a business, which matters for services sold across borders.</li>
                <li><strong>Where you are registered:</strong> a sale owed somewhere you hold a registration gets that place's code. A sale owed somewhere you are not registered gets the code your own country uses for it, such as a zero-rated export or your usual rate, and is listed under <strong>Sales owed to countries you aren't registered in</strong> on the Sales Tax page. See <a class="link" href="tax-registrations.php">Tax Registrations</a>.</li>
            </ul>

            <h3>On a purchase</h3>
            <p>Argo Books looks at:</p>
            <ul>
                <li><strong>Where your supplier is:</strong> the country and province or state in the supplier's address.</li>
                <li><strong>The expense category:</strong> its <strong>Tax treatment</strong>, such as Meals, Entertainment or Equipment and other capital purchases, and its <strong>Tax code (optional)</strong> when you have chosen one. A category whose name says what it is, such as "Meals", is treated that way until you choose otherwise.</li>
                <li><strong>The product</strong> on the first line, and its category.</li>
            </ul>

            <h2>Example: An Ontario Business</h2>
            <p>An Ontario business invoices an Ontario customer for a CA$100.00 service and CA$50.00 of zero-rated groceries, with a 10% discount of CA$15.00. The service line gets <strong>HST 13% (ON)</strong> and the groceries line <strong>Zero-rated groceries</strong>. The discount is shared across both lines, so the HST is worked out on CA$90.00:</p>
            <div class="comparison-table-wrapper">
                <table class="comparison-table">
                    <tbody>
                        <tr><td>Subtotal</td><td>CA$150.00</td></tr>
                        <tr><td>Discount</td><td>&minus;CA$15.00</td></tr>
                        <tr><td>HST 13%</td><td>CA$11.70</td></tr>
                        <tr><td>Total</td><td>CA$146.70</td></tr>
                    </tbody>
                </table>
            </div>
            <p>If the customer is changed to one in Alberta, the service line changes to <strong>GST 5%</strong>, since GST is the tax charged there.</p>
            <p>When the same business records a purchase in its "Meals" category from an Ontario restaurant, the purchase gets <strong>HST 13% (ON, meals, 50% claimable)</strong>, so half of the HST is claimed back on its return.</p>

            <h2>Example: A Quebec Business</h2>
            <p>A Quebec business sells a CA$100.00 service to a Quebec customer. The sale gets <strong>GST 5% + QST 9.975%</strong>, with two parts:</p>
            <ul>
                <li><strong>GST:</strong> CA$5.00</li>
                <li><strong>QST:</strong> CA$9.98</li>
            </ul>
            <p>Both are owed to Revenu Québec, and the Sales Tax page shows each on its own line. If you need a different total tax, such as CA$13.01, type it in the tax amount. The code stays as it is and the amount is shared between the parts in proportion: GST CA$4.34 and QST CA$8.67.</p>

            <h2>Changing a Code</h2>
            <h3>On an invoice or quote</h3>
            <ul>
                <li>Each line shows its code in a small label under the line's amount. Click it and pick another code from the list.</li>
                <li>To give every line the same code, pick it under <strong>Tax code for all lines</strong> in the editor's side panel.</li>
                <li>Changing the customer picks each line's code again for the new customer's place, so check any code you chose by hand.</li>
            </ul>
            <p>The totals show one tax line for each part, such as GST 5% and QST 9.975%, and so does the invoice your customer receives.</p>

            <h3>On a sale or purchase</h3>
            <p>In the Add Revenue or Add Expense window, the <strong>Tax code</strong> menu sits beside the <strong>Tax</strong> amount. Pick another code and the tax is worked out again from the amount before tax. You can still type a tax amount yourself: the code stays, and its parts are shared out to match what you typed.</p>

            <h3>For a customer, category or product</h3>
            <ul>
                <li><strong>Customers:</strong> add their <strong>Tax number (VAT, GST or similar)</strong> to mark them as a business.</li>
                <li><strong>Expense categories:</strong> choose a <strong>Tax treatment</strong>, and optionally a <strong>Tax code</strong> that every purchase in the category starts with. Click <strong>Clear</strong> to go back to the treatment alone.</li>
                <li><strong>Products:</strong> choose a <strong>Tax type</strong> for products taxed at a different rate, such as books or groceries.</li>
            </ul>

            <h2>Adding a Code of Your Own</h2>
            <p>At the bottom of any tax code list, click <strong>Add a code</strong> to open <strong>Add a Tax Code</strong>:</p>
            <ol class="steps-list">
                <li>Enter a <strong>Tax name</strong>, such as Texas, Austin.</li>
                <li>For each tax, choose who it is <strong>Owed to</strong>, and enter the <strong>Rate %</strong> and the <strong>Claimable %</strong>, which is how much of this tax a purchase can claim back.</li>
                <li>Click <strong>Add a tax</strong> for a code with more than one tax.</li>
                <li>Save. The combined rate is added to the name, so two places with the same name read apart.</li>
            </ol>
            <p>In the United States, a code for a state starts from the state's own tax and rate. Change the rate to the combined state and local rate you charge in that city, and save one code for each city. For a customer in a state, Argo Books then uses the code you last used for that customer there.</p>

            <h2>Codes in Countries Not Yet Checked</h2>
            <p>If your company is in a country Argo Books hasn't checked, your codes are your own, named by their rate, such as <strong>Tax at 15%</strong>. Add more with <strong>Add a code</strong>. See <a class="link" href="../reference/supported-countries.php">Supported Countries</a> for the countries that are checked.</p>

            <h2>Sales and Purchases You Already Recorded</h2>
            <p>When you open your company, each sale, purchase, invoice and quote that has no code yet is given the one that matches its tax. Every amount stays exactly as you saved it. A tax that matches no code gets a code named by its rate, such as <strong>Tax at 12.5%</strong>.</p>

            <h2>Imports, Scans and Integrations</h2>
            <ul>
                <li><strong>Spreadsheet import:</strong> a <strong>Tax Code</strong> column picks the code it names. Rows without one get the code Argo Books would choose. See <a class="link" href="spreadsheet-import.php">Spreadsheet Import</a>.</li>
                <li><strong>Scanned receipts:</strong> each tax printed on the receipt is kept, and the code that matches them is picked. See <a class="link" href="receipt-scanning.php">AI Receipt Scanning</a>.</li>
                <li><strong>Stripe:</strong> each charge keeps the tax Stripe recorded, on the code for its place. See <a class="link" href="../integrations/stripe-integration.php">Stripe Integration</a>.</li>
                <li><strong>Shopify:</strong> the tax on each order is split by the agency it is owed to, such as GST and PST on a sale to British Columbia, using the amounts Shopify charged. See <a class="link" href="../integrations/shopify-integration.php">Shopify Integration</a>.</li>
            </ul>
            <p>In every case the tax amount that came in is kept, and the code's parts are shared out to match it.</p>

            <div class="page-navigation">
                <a href="sales-tax.php" class="nav-button prev">
                    <span class="nav-label">Previous</span>
                    <span class="nav-title">&larr; Sales Tax</span>
                </a>
                <a href="tax-registrations.php" class="nav-button next">
                    <span class="nav-label">Next</span>
                    <span class="nav-title">Tax Registrations &rarr;</span>
                </a>
            </div>
        </div>

<?php include __DIR__ . '/../../docs-footer.php'; ?>
