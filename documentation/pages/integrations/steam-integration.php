<?php
require_once __DIR__ . '/../../../resources/icons.php';
$pageTitle = 'Steam Integration';
$pageDescription = 'Connect your Steam account to Argo Books to import your game sales, in-game purchases, refunds, and Steam\'s share with a key that only reads your sales reports.';
$currentPage = 'steam-integration';
$pageCategory = 'integrations';

include __DIR__ . '/../../docs-header.php';
?>

        <div class="docs-content">
            <p>Connect your Steam account to Argo Books to bring in your game sales, in-game purchases, refunds, and Steam's share. Each game's sales come in one day at a time. You connect with a Financial API key that can only read your sales reports, so Argo Books can never change anything in Steamworks.</p>

            <h2>Create a Steam Financial API Key</h2>
            <p>Sign in to Steamworks and open <strong>Users &amp; Permissions</strong>, then <strong>Manage Groups</strong>. Create a new group and choose <strong>Financial API Group</strong>. Open the group and the key is shown on its page. Copy it.</p>
            <p>Only a Steamworks admin can create this group. If the group lists IP addresses, add your computer's so Steam accepts the key from it.</p>

            <h2>Connect It in Argo Books</h2>
            <ol class="steps-list">
                <li>Open <strong>Settings</strong>, then <strong>Integrations</strong>, then <strong>Steam</strong>.</li>
                <li>Under <strong>Bring in sales from</strong>, choose the first day to bring in. It starts at the first day of the current year.</li>
                <li>Paste your key and click <strong>Connect</strong>.</li>
            </ol>

            <h2>Sync Your Sales</h2>
            <p>Click <strong>Sync now</strong> on the Steam tab, or use the banner on the Revenue page when Steam has new sales waiting. Argo Books shows a summary of the sales, refunds, and Steam's share for you to confirm. Nothing is imported until you confirm.</p>

            <h2>What Gets Imported</h2>
            <ul>
                <li><strong>Game sales</strong> become one sale per game per day. Steam reports in US dollars, so each sale is shown in your currency at that day's exchange rate. The sale has a line for each package, with the units sold.</li>
                <li><strong>In-game purchases</strong> become their own sale for each game and day, with a line for each item.</li>
                <li><strong>Refunds</strong> are recorded as a return against that day's sale. When a day's refunds are more than its sales, they are recorded as an expense instead.</li>
                <li><strong>Steam's share</strong> is recorded as an expense from the supplier "Steam", at the rate Steam marks on each sale: 30%, 25%, or 20%.</li>
                <li><strong>Sales tax and VAT</strong> that Steam collected are left out of your sales, because Steam pays that tax itself.</li>
            </ul>

            <h2>When Steam Updates a Day</h2>
            <p>Steam sometimes adds a late refund or adjusts a day after it has been imported. The next sync brings that day in again, and Steam's latest figures replace the whole day. A late refund is never counted twice. This includes a return you entered by hand on a Steam sale: it is replaced by what Steam reports for that day.</p>

            <h2>Steam's Monthly Payment</h2>
            <p>Steam pays you once a month in US dollars. When you import your bank statement, mark that deposit as a transfer, because its sales are already in your books. Withholding tax is not part of Steam's sales data, so record it yourself if it applies to you.</p>

            <h2>Good to Know</h2>
            <ul>
                <li>Dates follow Steam's own days, which run on Pacific Time.</li>
                <li>A sync can be undone in one step.</li>
                <li>Days that fall in a sales tax return you have filed are left out, so your books keep matching what you filed.</li>
                <li>To disconnect, click <strong>Disconnect</strong> on the Steam tab. Everything already in your books stays.</li>
                <li>The Steam integration is included on every plan.</li>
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
