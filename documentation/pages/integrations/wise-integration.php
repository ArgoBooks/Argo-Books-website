<?php
require_once __DIR__ . '/../../../api/feeds/lib/switch.php';
feeds_guide_page_or_404();
require_once __DIR__ . '/../../../resources/icons.php';
$pageTitle = 'Wise Integration';
$pageDescription = 'Download a statement from Wise Business as CAMT.053 or CSV and import it into Argo Books, with each currency balance as its own account in Bank Matching.';
$currentPage = 'wise-integration';
$pageCategory = 'integrations';

include __DIR__ . '/../../docs-header.php';
?>

        <div class="docs-content">
            <p>Bring your Wise Business balances into Argo Books by importing the statements Wise gives you. Each currency balance becomes its own account in Bank Matching, in its own currency, so your pounds, euros and dollars are each matched to your records on their own.</p>

            <h2>Download a Statement from Wise</h2>
            <ol class="steps-list">
                <li>Sign in to Wise on the website. Open the currency balance you want, click the three dots and choose <strong>Statements and reports</strong>. You can also click your initials and choose <strong>Statements and reports</strong>, then <strong>Statements</strong>.</li>
                <li>Choose the dates. One statement covers up to 365 days, so a longer stretch needs more than one download.</li>
                <li>Choose <strong>CAMT.053</strong> (an XML file) or <strong>CSV</strong> as the format, and download it. You can pick several currencies at once; Wise then sends a zip file with one statement for each, so open it and keep the files inside.</li>
            </ol>
            <p>The Wise phone app offers CSV statements too. CAMT.053 is only on the website.</p>

            <h2>Import It in Argo Books</h2>
            <ol class="steps-list">
                <li>Open <strong>Settings</strong>, then <strong>Integrations</strong>, then <strong>Wise</strong>.</li>
                <li>Click <strong>Import a Wise statement</strong> and choose the file.</li>
                <li>Open <strong>Bank Matching</strong> and pick the Wise balance in the Account picker at the top right to match its lines to your records.</li>
            </ol>

            <h2>What Gets Imported</h2>
            <ul>
                <li><strong>Each currency</strong> becomes its own account in Bank Matching, such as Wise GBP or Wise EUR.</li>
                <li><strong>Wise's fees</strong> are offered as expenses in the category you choose, with Wise as the supplier.</li>
                <li><strong>Conversions</strong> between your balances are set aside as transfers, so they are never counted as income or spending.</li>
            </ul>

            <h2>Good to Know</h2>
            <ul>
                <li>A Wise statement file counts as one of your bank statement imports for the month.</li>
                <li>Statements only cover what happened in your Wise currency balances.</li>
                <li>Connecting your Wise account directly isn't available yet. Importing a statement brings in the same lines.</li>
            </ul>

            <div class="page-navigation">
                <a href="square-integration.php" class="nav-button prev">
                    <span class="nav-label">Previous</span>
                    <span class="nav-title">&larr; Square Integration</span>
                </a>
                <a href="qonto-integration.php" class="nav-button next">
                    <span class="nav-label">Next</span>
                    <span class="nav-title">Qonto Integration &rarr;</span>
                </a>
            </div>
        </div>

<?php include __DIR__ . '/../../docs-footer.php'; ?>
