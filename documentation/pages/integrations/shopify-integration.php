<?php
require_once __DIR__ . '/../../../resources/icons.php';
$pageTitle = 'Shopify Integration';
$pageDescription = 'Install Argo Books from the Shopify App Store to bring your Shopify orders, refunds, fees and payouts into your books, with sales tax split by agency.';
$currentPage = 'shopify-integration';
$pageCategory = 'integrations';

include __DIR__ . '/../../docs-header.php';
?>

        <div class="docs-content">
            <p>Argo Books for Shopify brings your store's orders, refunds, Shopify fees and payouts into your books, with the sales tax on each order split by the agency it is owed to. It also shows this month's sales, sales tax and payouts right inside your Shopify admin. The app only reads from your store: it never changes your orders and can never move money.</p>

            <h2>Install from the Shopify App Store</h2>
            <p>Find <a href="https://apps.shopify.com/argo-books" class="link" target="_blank" rel="noopener">Argo Books on the Shopify App Store</a> and click <strong>Install</strong>. The app opens inside your Shopify admin, on its Connect page. Argo Books itself is free for Windows and Mac, and the Connect page has a download button for each if you don't have it yet.</p>

            <h2>Connect Your Store</h2>
            <ol class="steps-list">
                <li>In Shopify, the app's Connect page shows a six-character code, such as K7Q-4PX. The code works for 15 minutes; if it runs out, click <strong>Get a new code</strong>.</li>
                <li>In Argo Books, open <strong>Settings</strong>, then <strong>Integrations</strong>, then <strong>Shopify</strong>. Type the code and click <strong>Connect</strong>.</li>
                <li>Back in Shopify, choose how far back to bring in orders: the start of this year, today, or a date you choose. Then click <strong>Start syncing</strong>.</li>
            </ol>
            <p>Until Shopify approves access to your full order history, Argo Books can read your orders from the last 60 days. Older orders, back to the date you chose, come in on their own once Shopify approves it.</p>
            <p>Argo Books checks your store as soon as it connects and shows you what is ready to bring in. To add older orders later, open the app's <strong>Settings</strong> page in Shopify, choose an earlier date under <strong>Add older orders</strong> and click <strong>Add orders</strong>.</p>

            <h2>What You See in Shopify</h2>
            <p>The app's Overview shows this month so far, in your store's currency:</p>
            <ul>
                <li><strong>Sales, Refunds, Shopify fees and Paid out:</strong> four cards with this month's totals.</li>
                <li><strong>Sales tax you've collected:</strong> the tax Shopify charged on this month's orders, less tax refunded. Once Argo Books is connected and knows your sales tax registrations, it shows what you owe each agency for the current return, when it is due, and the tax paid on purchases that you can claim back. The full return, ready to file, is in Argo Books under Sales Tax.</li>
                <li><strong>Selling where you aren't registered:</strong> a warning for each place you sell to without charging tax, once this year's sales there reach half the amount at which you have to register.</li>
                <li><strong>Recent payouts:</strong> your five latest payouts, each marked <em>Not in the bank yet</em>, <em>Sent to your bank</em>, or <em>Matched to bank</em> once Argo Books has matched it to a deposit.</li>
            </ul>
            <p>On Windows and Mac, the <strong>Open in Argo Books</strong> button opens Argo Books on the Revenue page and checks for new orders.</p>

            <h2>Sync to Your Books</h2>
            <p>When orders, refunds or payouts are waiting, the Revenue page in Argo Books shows a banner such as "18 new Shopify orders, 2 refunds and 1 payout are ready to bring in." Click <strong>Sync now</strong> on the banner, or on the Shopify tab in Settings.</p>
            <p>A preview lists what will come in and where each part goes, with totals in your company's currency. Nothing is saved until you choose <strong>Import</strong>.</p>

            <h3>What Gets Imported</h3>
            <ul>
                <li><strong>Orders</strong> become paid revenue entries on the day of the order, with the products, the customer, shipping, discounts and sales tax. Products are matched by SKU and then by name, and new ones are added under a "Shopify sales" category. A new customer is added by name.</li>
                <li><strong>Sales tax</strong> on each order is split by agency, such as GST and PST on a sale to British Columbia, using the amounts Shopify charged, so each part lands on the right return.</li>
                <li><strong>Shopify Payments fees</strong> become expenses from the supplier "Shopify", with any tax on the fee recorded on the expense.</li>
                <li><strong>Refunds</strong> become completed returns linked to the original sale, with their tax.</li>
                <li><strong>Payouts</strong> are kept for bank matching. When you later import your bank statement, the matching deposit is skipped, so your revenue is never counted twice.</li>
            </ul>

            <h2>Plans</h2>
            <p>Prices are in Canadian dollars. Shopify bills apps in US dollars, so each paid plan also shows the amount Shopify charges.</p>
            <ul>
                <li><strong>Free:</strong> up to 50 orders a month. Later orders in the month wait for a paid plan, and the preview tells you how many.</li>
                <li><strong>Premium:</strong> CA$15 a month, billed by Shopify as US$11 every 30 days. Unlimited orders and everything in Argo Books Premium.</li>
                <li><strong>Premium with payroll:</strong> CA$30 a month, billed by Shopify as US$22 every 30 days. Everything in Premium, plus payroll for Canada, the US, India, Ireland, Singapore and South Africa.</li>
            </ul>
            <p>Both paid plans start with a 14-day free trial. The plan goes on your Shopify bill, and you can change or cancel it any time from the app's Plan page in Shopify. The Overview works on every plan.</p>
            <p>A paid plan also unlocks the same plan in Argo Books on the connected computer, with no key to type. If that computer already has a Premium key that works, Argo Books keeps it, unless your Shopify plan includes payroll and the key does not.</p>

            <h2>Good to Know</h2>
            <ul>
                <li>Nothing is saved until you choose Import in the preview.</li>
                <li>An import can be undone in one step, and its orders are offered again at the next sync.</li>
                <li>Orders and refunds dated in a sales tax return you have filed are left out, so your books keep matching what you filed. They stay waiting, and come in if you unlock that period on the Sales Tax page.</li>
                <li>A store connects to one Argo Books company at a time. Typing a new code in another company or on another computer moves the connection there.</li>
                <li>To disconnect, click <strong>Disconnect</strong> on the Shopify tab in Argo Books Settings, or on the app's Settings page in Shopify. New orders stop coming in until you connect again, and everything already in your books stays.</li>
                <li>Uninstalling the app ends the connection and any paid plan, and the store's data on our server is deleted within 30 days. Records already in your books stay. The <a href="../../../legal/privacy.php" class="link">privacy policy</a> has the details.</li>
            </ul>

            <div class="page-navigation">
                <a href="stripe-integration.php" class="nav-button prev">
                    <span class="nav-label">Previous</span>
                    <span class="nav-title">&larr; Stripe Integration</span>
                </a>
                <a href="../api/overview.php" class="nav-button next">
                    <span class="nav-label">Next</span>
                    <span class="nav-title">API Overview &rarr;</span>
                </a>
            </div>
        </div>

<?php include __DIR__ . '/../../docs-footer.php'; ?>
