<?php
require_once __DIR__ . '/../../../config/pricing.php';
require_once __DIR__ . '/../../../resources/icons.php';
$pricing = get_pricing_config();
$pageTitle = 'Invoicing & Payments';
$pageDescription = 'Create professional invoices, track payments, and accept online payments with Argo Books invoicing and payment features.';
$currentPage = 'invoicing';
$pageCategory = 'features';

include __DIR__ . '/../../docs-header.php';
?>

        <div class="docs-content">
            <p>Create professional invoices in seconds, track payment status, and get paid faster with
            integrated payment processing. Argo Books makes invoicing simple and efficient.</p>

            <div class="info-box">
                <p><strong>Note:</strong> The free version includes up to <?= (int) $pricing['free_invoice_monthly_limit'] ?> invoices per month. <a href="../getting-started/version-comparison.php" class="link">Upgrade to Premium</a> for unlimited invoices. Online payments work on either plan, once you connect Stripe or Square.</p>
            </div>

            <p>To let customers pay online, connect Stripe or Square first. See
            <a class="link" href="payment-portal.php">Payment Portal</a> for that one-time setup.</p>

            <h2>Creating Invoices</h2>
            <p>Generate professional invoices with just a few clicks:</p>
            <ol class="steps-list">
                <li>Go to "Invoices" in the navigation menu, under Revenue</li>
                <li>Click "Create Invoice"</li>
                <li>Select a customer or create a new one (see <a class="link" href="customers.php">Customer Management</a>)</li>
                <li>Add line items from your product catalog (see <a class="link" href="product-management.php">Product Management</a>)</li>
                <li>Set payment terms and due date</li>
                <li>Preview and send</li>
            </ol>

            <h2 id="sales-tax">Sales Tax on Invoices</h2>
            <p>Each line gets a tax code from where your customer is and the line's product, shown in a small label under the line's amount. Click the label to pick another code, or choose one under <strong>Tax code for all lines</strong> in the side panel to set every line at once. Changing the customer picks each line's code again for the new customer's place. See <a class="link" href="tax-codes.php">Tax Codes</a>.</p>
            <ul>
                <li>The totals show one line for each tax, such as GST 5% and QST 9.975%, and so does the invoice your customer receives.</li>
                <li>Tick <strong>Prices include tax</strong> when your prices already hold the tax. See <a class="link" href="prices-include-tax.php">Prices That Include Tax</a>.</li>
                <li>To charge a different total tax, type it in the tax amount. Each line keeps its code, and the amount is shared between the taxes.</li>
                <li>Your registration numbers print under your address, and any note a code needs, such as for the reverse charge, prints under the items.</li>
                <li>Where your country asks for them, the invoice also shows your customer's tax number, the tax rate on each line, the date of supply when it differs from the issue date, and the title your country uses, such as Tax Invoice.</li>
                <li>The tax wording on an invoice is printed in English, like the rest of the invoice's labels, whatever language you use Argo Books in.</li>
                <li>Each invoice a recurring schedule makes charges the rates in force on its own date.</li>
            </ul>

            <h3 id="home-currency-tax">Tax in Your Own Currency</h3>
            <p>Some countries ask an invoice in another currency to show its tax in your own currency too. For a business in the United Kingdom, Poland, Czechia, Hungary, Slovakia, Croatia, Lithuania, Romania, Sweden, the United Arab Emirates or Saudi Arabia, the invoice adds a line with the tax in your currency and the exchange rate it used. Your sales tax return counts that invoice's tax at the same rate.</p>
            <p>Outside the United Kingdom, the tax law in each of these countries names the central bank whose rate to use, so the invoice uses that bank's published rate and prints the bank's name and the date of the rate, for example "NBP rate on December 18, 2026". In the United Arab Emirates and Saudi Arabia this is the central bank's fixed rate for invoices in US dollars. When the bank's rate isn't available yet, or the bank doesn't publish one for that currency, the invoice uses Argo Books' own exchange rate for the day.</p>

            <h2>Payment Tracking</h2>
            <p>Keep track of all your invoices and their payment status:</p>
            <ul>
                <li><strong>Draft:</strong> Invoice being prepared, never sent</li>
                <li><strong>Pending:</strong> Invoice is ready but has not been sent yet</li>
                <li><strong>Sent:</strong> Invoice delivered to customer, awaiting payment</li>
                <li><strong>Viewed:</strong> The customer opened it on the payment portal</li>
                <li><strong>Partial:</strong> Customer has made a partial payment</li>
                <li><strong>Paid:</strong> Invoice fully paid</li>
                <li><strong>Overdue:</strong> Payment is past the due date and not fully paid</li>
                <li><strong>Cancelled:</strong> Invoice has been cancelled</li>
                <li><strong>Written Off:</strong> You've stopped trying to collect what's left on it</li>
                <li><strong>Refunded:</strong> Invoice was paid, then fully refunded</li>
                <li><strong>Partially Refunded:</strong> Invoice was paid, then refunded in part</li>
            </ul>
            <p>See <a class="link" href="../reference/how-numbers-are-calculated.php#invoice-status">How Numbers Are Calculated</a> for how each status affects your revenue and profit figures.</p>

            <div class="info-box">
                <p><strong>Note:</strong> When you record a payment manually, link it to an invoice or to a revenue so it stays tied to your income. Payments made through the online portal are linked to their invoice automatically.</p>
                <p>When the customer has other unpaid invoices in the same currency, the Record Payment window lists them and splits the payment across them, oldest first.</p>
            </div>

            <p>Processing fees, and whether your customer or you pays them, are covered on
            <a class="link" href="payment-portal.php">Payment Portal</a>.</p>

            <h2 id="write-off">Writing Off an Unpaid Invoice</h2>
            <p>If a customer isn't going to pay, you can write off what they still owe so it stops counting as money coming in:</p>
            <ol class="steps-list">
                <li>On the Invoices page, click the Write off button on the invoice</li>
                <li>Pick the date you're writing it off</li>
                <li>Click "Write off"</li>
            </ol>
            <p>The invoice shows as Written Off, and any sales tax on the unpaid part comes off your next sales tax return. Anything the customer already paid stays as paid.</p>
            <p>If the customer pays after all, open the invoice's History, delete the "Written off" line, then record their payment.</p>

            <div class="page-navigation">
                <a href="quotes.php" class="nav-button prev">
                    <span class="nav-label">Previous</span>
                    <span class="nav-title">&larr; Quotes</span>
                </a>
                <a href="payroll.php" class="nav-button next">
                    <span class="nav-label">Next</span>
                    <span class="nav-title">Payroll &rarr;</span>
                </a>
            </div>
        </div>

<?php include __DIR__ . '/../../docs-footer.php'; ?>
