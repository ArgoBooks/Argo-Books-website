<?php
require_once __DIR__ . '/../../../api/feeds/lib/switch.php';
feeds_guide_page_or_404();
require_once __DIR__ . '/../../../resources/icons.php';
$pageTitle = 'Qonto Integration';
$pageDescription = 'Connect your Qonto account to Argo Books so each account\'s transactions arrive in Bank Matching by themselves, with the receipts and VAT your team added in Qonto.';
$currentPage = 'qonto-integration';
$pageCategory = 'integrations';

include __DIR__ . '/../../docs-header.php';
?>

        <div class="docs-content">
            <p>Connect your Qonto account and the transactions of each account you hold with Qonto arrive in Argo Books by themselves, ready to match in Bank Matching. The receipts your team attached in Qonto come with them, and so does the VAT set in Qonto. Argo Books only reads from Qonto: it can't make payments or move money.</p>

            <h2>Connect Qonto</h2>
            <ol class="steps-list">
                <li>In Argo Books, open <strong>Settings</strong>, then <strong>Integrations</strong>, then <strong>Qonto</strong>, and click <strong>Connect Qonto</strong>.</li>
                <li>Qonto's sign-in page opens in your browser. Sign in, choose your company and allow Argo Books to read it.</li>
                <li>When the page says you're connected, go back to Argo Books. Your accounts appear on the Qonto tab.</li>
            </ol>
            <p>Argo Books can read your company, its accounts, their transactions and the receipts attached to them. Nothing else.</p>

            <h2>Choose What Comes In</h2>
            <p>On the Qonto tab, tick the accounts to bring in and check the name each one has in Bank Matching. Choose the date transactions are brought in from, and whether to attach the receipts added in Qonto and to use the VAT set in Qonto. You can also bring in card payments that are still pending; they are marked Pending until Qonto completes them.</p>

            <h2>Match in Bank Matching</h2>
            <p>Each Qonto account is its own account in <strong>Bank Matching</strong>, in the Account picker at the top right. New transactions are matched to your records the way an imported bank statement is.</p>
            <ul>
                <li><strong>Receipts:</strong> a line with a receipt in Qonto shows a receipt mark. When the line is matched, the receipt is attached to its expense; when you record an expense from the line, the receipt goes with it.</li>
                <li><strong>VAT:</strong> an expense recorded from a line starts with the VAT amount and rate set in Qonto.</li>
                <li><strong>Qonto's fees</strong> are offered as expenses in the category you choose, with Qonto as the supplier.</li>
            </ul>

            <h2>Good to Know</h2>
            <ul>
                <li>Qonto connections are available for businesses in France, Germany, Italy, Spain, Austria, Belgium, the Netherlands and Portugal.</li>
                <li>Argo Books checks Qonto every hour while it is open, and when you open Bank Matching.</li>
                <li>Qonto ends a connection that goes 90 days without a sync. Click <strong>Connect again</strong> on the Qonto tab and everything since the last sync comes in.</li>
                <li>To disconnect, click <strong>Disconnect</strong> on the Qonto tab. If you remove Argo Books in Qonto instead, the Qonto tab tells you and offers to connect again. Everything already in your books stays.</li>
            </ul>

            <div class="page-navigation">
                <a href="wise-integration.php" class="nav-button prev">
                    <span class="nav-label">Previous</span>
                    <span class="nav-title">&larr; Wise Integration</span>
                </a>
                <a href="../api/overview.php" class="nav-button next">
                    <span class="nav-label">Next</span>
                    <span class="nav-title">API Overview &rarr;</span>
                </a>
            </div>
        </div>

<?php include __DIR__ . '/../../docs-footer.php'; ?>
