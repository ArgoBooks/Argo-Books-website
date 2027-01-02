<?php
require_once __DIR__ . '/../../../resources/icons.php';
// The table below is built from the website's currency list, so it cannot drift
// from the pickers or from the desktop app's CurrencyInfo.cs that mirrors it.
require_once __DIR__ . '/../../../shared/currencies.php';
$currencies = argo_currencies_all();
$currencyCount = count($currencies);
$pageTitle = 'Supported Currencies';
$pageDescription = "View the list of {$currencyCount} supported currencies in Argo Books for import, export, and real-time conversion.";
$currentPage = 'supported-currencies';
$pageCategory = 'reference';

include __DIR__ . '/../../docs-header.php';
?>

        <div class="docs-content">
            <p>Argo Books supports <?php echo $currencyCount; ?> currencies with exchange rate conversion. You can set your company's default currency when creating a company, and the system will handle conversions automatically when importing, exporting, or displaying data in other currencies. Exchange rates are downloaded as you work and kept on your computer, so the ones you have used work offline too. A date whose rate hasn't been downloaded yet is converted once you are back online.</p>

            <h2>Supported Currencies</h2>
            <div class="comparison-table-wrapper">
                <table class="comparison-table">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Currency</th>
                            <th>Symbol</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($currencies as $code => $c): ?>
                        <tr><td><?php echo htmlspecialchars($code); ?></td><td><?php echo htmlspecialchars($c['name']); ?></td><td><?php echo htmlspecialchars($c['symbol']); ?></td></tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="info-box">
                <strong>Tip:</strong> USD, EUR, CAD and AUD are pinned to the top of every currency dropdown in the app, so the ones most people need are always the first four in the list.
            </div>

            <h2>How Currency Conversion Works</h2>
            <ul>
                <li><strong>Historical rates:</strong> every amount is converted using the exchange rate for that transaction's own date, so a conversion never silently changes because rates moved</li>
                <li><strong>Fetched when needed:</strong> rates are retrieved automatically as transactions are entered, imported, or exported, and when you open a company that is missing any</li>
                <li><strong>Local caching:</strong> rates are cached on your device to reduce internet requests and allow limited offline use</li>
            </ul>

            <p>If the rate for a transaction's date isn't available yet, the transaction is saved and marked <strong>Pending</strong> rather than converted at the wrong rate. See <a class="link" href="how-numbers-are-calculated.php#pending-conversion">How Numbers Are Calculated</a> for what that means for your totals.</p>

            <h2>Central Bank Rates on Invoices</h2>
            <p>In some countries, the tax law asks an invoice in another currency to show its tax in your own currency at a named central bank's rate. For a business in Poland, Czechia, Hungary, Slovakia, Croatia, Lithuania, Romania, Sweden, the United Arab Emirates or Saudi Arabia, those invoices use that bank's published rate and name the bank, and your sales tax return counts them at the same rate. See <a class="link" href="../features/invoicing.php#home-currency-tax">Tax in Your Own Currency</a>.</p>

            <div class="page-navigation">
                <a href="how-numbers-are-calculated.php" class="nav-button prev">
                    <span class="nav-label">Previous</span>
                    <span class="nav-title">&larr; How Numbers Are Calculated</span>
                </a>
                <a href="supported-countries.php" class="nav-button next">
                    <span class="nav-label">Next</span>
                    <span class="nav-title">Supported Countries &rarr;</span>
                </a>
            </div>
        </div>

<?php include __DIR__ . '/../../docs-footer.php'; ?>
