<?php
require_once __DIR__ . '/../../../api/feeds/lib/switch.php';
feeds_guide_page_or_404();
require_once __DIR__ . '/../../../resources/icons.php';
$pageTitle = 'Square Integration';
$pageDescription = 'Connect your Square account to Argo Books to bring in each day\'s sales with items, discounts, sales tax, tips, refunds and card fees, and match every payout to its bank deposit.';
$currentPage = 'square-integration';
$pageCategory = 'integrations';

include __DIR__ . '/../../docs-header.php';
?>

        <div class="docs-content">
            <p>Connect your Square account and each day's sales arrive in Argo Books by themselves: the items sold, discounts, sales tax, tips, refunds and Square's card fees. Each payout is kept so it can be matched to its deposit on your bank statement, and your revenue is never counted twice. Argo Books only reads from Square: it can't take payments, change your items or move money.</p>

            <h2>Connect Square</h2>
            <ol class="steps-list">
                <li>In Argo Books, open <strong>Settings</strong>, then <strong>Integrations</strong>, then <strong>Square</strong>, and click <strong>Connect Square</strong>.</li>
                <li>Square's sign-in page opens in your browser. Sign in to the Square account you sell with and choose <strong>Allow</strong>.</li>
                <li>When the page says you're connected, go back to Argo Books. The Square tab changes by itself.</li>
            </ol>
            <p>Argo Books can read your business profile and locations, your orders, payments and refunds, and your payouts. Nothing else.</p>

            <h2>Choose What Comes In</h2>
            <p>On the Square tab, tick the locations to bring in, choose the date sales are brought in from, and pick the categories for daily sales, tips and card fees. Each setting says where its part lands in your books.</p>

            <h2>Bring In Your Sales</h2>
            <p>When new days are ready, the Revenue page shows a banner such as "Square has 6 days of sales and 4 payouts ready to bring in." Click <strong>Review</strong> to see each day's orders, gross sales, discounts, refunds, net sales, sales tax, tips and card fees, with the payouts below them. Nothing goes into your books until you choose <strong>Import</strong>.</p>

            <h3>What Gets Imported</h3>
            <ul>
                <li><strong>Sales:</strong> one sale a day for each location, with a line for each item sold, discounts taken off and the sales tax on your own tax codes.</li>
                <li><strong>Tips:</strong> a line of their own on each day's sale.</li>
                <li><strong>Refunds:</strong> returns on the day the refund was given.</li>
                <li><strong>Card fees:</strong> one expense a day from the supplier Square.</li>
                <li><strong>Payouts:</strong> kept for Bank Matching. When you import your bank statement, the matching deposit is set aside, since the sales behind it are already in your books.</li>
            </ul>

            <h2>Good to Know</h2>
            <ul>
                <li>Square connections are available for businesses in Canada, the United States, the United Kingdom, Ireland, France, Spain, Australia and Japan.</li>
                <li>Argo Books checks Square every hour while it is open. Orders taken offline can reach Square up to three days later, so each check looks at the last three days again and adds any late orders to their day.</li>
                <li>To disconnect, click <strong>Disconnect</strong> on the Square tab. If you remove Argo Books in your Square Dashboard instead, the Square tab tells you and offers to connect again. Everything already in your books stays.</li>
                <li>You can connect the same Square account to more than one company.</li>
            </ul>

            <div class="page-navigation">
                <a href="shopify-integration.php" class="nav-button prev">
                    <span class="nav-label">Previous</span>
                    <span class="nav-title">&larr; Shopify Integration</span>
                </a>
                <a href="wise-integration.php" class="nav-button next">
                    <span class="nav-label">Next</span>
                    <span class="nav-title">Wise Integration &rarr;</span>
                </a>
            </div>
        </div>

<?php include __DIR__ . '/../../docs-footer.php'; ?>
