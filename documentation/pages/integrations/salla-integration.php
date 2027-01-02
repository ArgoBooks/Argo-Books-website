<?php
require_once __DIR__ . '/../../../salla/lib/switch.php';
salla_page_or_404();
require_once __DIR__ . '/../../../resources/icons.php';
$pageTitle = 'Salla Integration';
$pageDescription = 'Install Argo Books from the Salla App Store to bring your Salla orders, refunds and Salla Payments fees into your books, with the ZATCA invoice Salla issued for each order.';
$currentPage = 'salla-integration';
$pageCategory = 'integrations';

include __DIR__ . '/../../docs-header.php';
?>

        <div class="docs-content">
            <p>Argo Books for Salla brings your store's orders, refunds and Salla Payments fees into your books, with the VAT on each order. Salla already issues and reports a ZATCA invoice for every order, so Argo Books keeps Salla's invoice number on each sale and never reports it to ZATCA a second time. The app only reads from your store: it never changes your orders and can never move money.</p>

            <h2>Connect Your Store</h2>
            <ol class="steps-list">
                <li>Install <strong>Argo Books</strong> from the Salla App Store.</li>
                <li>We email a six-character code to your store's email address, such as K7Q-4MX. It works for 72 hours.</li>
                <li>In Argo Books, open <strong>Settings</strong>, then <strong>Integrations</strong>, then <strong>Salla</strong>, type the code and click <strong>Connect</strong>.</li>
            </ol>
            <p>Need a new code? Open the Argo Books app in your Salla dashboard and save its settings, and a new code is emailed to you.</p>
            <p>The Salla tab shows for companies in Saudi Arabia, since Argo Books works out Salla Payments fees from the rates Salla publishes for Saudi stores.</p>

            <h2>Bring In Your Orders</h2>
            <p>When new orders are ready, the Revenue page shows a banner such as "14 new Salla orders and 1 refund are ready to bring in." Click it, or <strong>Sync</strong> on the Salla tab, to see the orders and their VAT, refunds, fees and what your payouts will carry. Nothing goes into your books until you choose <strong>Import</strong>.</p>

            <h3>What Gets Imported</h3>
            <ul>
                <li><strong>Orders:</strong> a paid sale for each completed order, with its items, shipping, discount and 15% VAT, the shopper as a customer, and the number of the ZATCA invoice Salla issued.</li>
                <li><strong>Refunds:</strong> a return linked to its sale, with the number of Salla's credit note.</li>
                <li><strong>Salla Payments fees:</strong> an expense from the supplier Salla for each order paid by mada, card, Apple Pay or STC Pay, with the VAT on the fee, which you can claim back.</li>
                <li><strong>Payouts:</strong> what each online order leaves in your Salla balance is kept, so when you import your bank statement the Salla payout is matched and set aside, since the sales behind it are already in your books.</li>
            </ul>

            <h2>Good to Know</h2>
            <ul>
                <li>Orders count from the first day of the month you installed the app.</li>
                <li>Salla doesn't share its fees, so Argo Books works them out from Salla's published rates: mada 1 SAR plus 1%, credit cards 1 SAR plus 2.2%, STC Pay 1 SAR plus 1.3%, and Apple Pay at the rate of the card behind it, each with 15% VAT. Check them against your Salla Payments statement.</li>
                <li>Tabby and Tamara pay you directly, and cash on delivery and bank transfers reach you outside Salla Payments, so those orders carry no Salla fee.</li>
                <li>You can undo an import with Undo. The orders go back to waiting and come in again on the next sync.</li>
                <li>To disconnect, click <strong>Disconnect</strong> on the Salla tab. If you remove Argo Books from your Salla store instead, the Salla tab tells you. Everything already in your books stays.</li>
            </ul>

            <div class="page-navigation">
                <a href="shopify-integration.php" class="nav-button prev">
                    <span class="nav-label">Previous</span>
                    <span class="nav-title">&larr; Shopify Integration</span>
                </a>
                <a href="../api/overview.php" class="nav-button next">
                    <span class="nav-label">Next</span>
                    <span class="nav-title">API Overview &rarr;</span>
                </a>
            </div>
        </div>

<?php include __DIR__ . '/../../docs-footer.php'; ?>
