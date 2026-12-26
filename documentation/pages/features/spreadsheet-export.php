<?php
require_once __DIR__ . '/../../../resources/icons.php';
$pageTitle = 'Spreadsheet Export';
$pageDescription = 'Learn how to export your Argo Books data to Excel spreadsheets for backup, analysis, or sharing with others.';
$currentPage = 'spreadsheet-export';
$pageCategory = 'features';

include __DIR__ . '/../../docs-header.php';
?>

        <div class="docs-content">
            <p>Export your data to Excel spreadsheets for backup, analysis, or sharing with business partners.</p>

            <h2>Exporting Your Data</h2>
            <ol class="steps-list">
                <li>Click "File > Export As..."</li>
                <li>Select the "Spreadsheet (XLSX)" tab</li>
                <li>Set a date range to filter which records to include</li>
                <li>Select which data categories to export</li>
                <li>Click "Export" and select a location to save your file</li>
            </ol>

            <h2>Owner Money, Loans, Sales Tax and Trips Sheets</h2>
            <p>The export includes sheets for the money you put in or take out of the business, your loans, your sales tax returns and your business trips. Each covers the date range you chose:</p>
            <ul>
                <li><strong>Owner Money:</strong> ID, Date, Type (In or Out), Description, Amount, Currency and Notes. See <a class="link" href="owner-money.php">Owner Money</a>.</li>
                <li><strong>Loans:</strong> ID, Name, Lender, Rate, Currency, the amount owed at the end of the date range, and Notes.</li>
                <li><strong>Loan Entries:</strong> ID, Loan ID, Date, Type, Amount, Interest, Principal, Description and Notes. See <a class="link" href="loans.php">Loans</a>.</li>
                <li><strong>Sales Tax Filings:</strong> Each return you filed, with its period, due and paid dates, the tax collected, refunded and claimed back, the amount paid, and what each tax owed. See <a class="link" href="sales-tax.php">Sales Tax</a>.</li>
                <li><strong>Trips:</strong> ID, Date, Car, Driver, Where to, Purpose, Distance, Unit, and whether a trip in a personal car has been paid back. See <a class="link" href="mileage-log.php">Mileage Log</a>.</li>
            </ul>

            <h2>Currencies</h2>
            <p>Amounts are exported in the currency each record was entered in, and a Currency column on each sheet shows which one. See <a class="link" href="../reference/supported-currencies.php">Supported Currencies</a>.</p>

            <div class="info-box">
                <strong>Multi-Item Transactions:</strong> Each expense and sale is one row. The lines of invoices and purchase orders have their own sheets, Invoice Line Items and Purchase Order Line Items, which list each line with the ID of the invoice or order it belongs to.
            </div>

            <h2>Chart Export</h2>
            <p>Charts from the Analytics Dashboard can also be exported to Excel with full data:</p>
            <ol class="steps-list">
                <li>Right-click any chart in the Analytics Dashboard</li>
                <li>Select "Export to Excel", or "Export to Google Sheets" to open it in Google Sheets</li>
                <li>Choose a save location</li>
            </ol>

            <div class="page-navigation">
                <a href="quickbooks-import.php" class="nav-button prev">
                    <span class="nav-label">Previous</span>
                    <span class="nav-title">&larr; Import from QuickBooks</span>
                </a>
                <a href="send-to-accountant.php" class="nav-button next">
                    <span class="nav-label">Next</span>
                    <span class="nav-title">Send to Accountant &rarr;</span>
                </a>
            </div>
        </div>

<?php include __DIR__ . '/../../docs-footer.php'; ?>
