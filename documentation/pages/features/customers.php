<?php
require_once __DIR__ . '/../../../resources/icons.php';
$pageTitle = 'Customer Management';
$pageDescription = 'Learn how to manage customer profiles, track expense history, and build lasting relationships with Argo Books customer management features.';
$currentPage = 'customers';
$pageCategory = 'features';

include __DIR__ . '/../../docs-header.php';
?>

        <div class="docs-content">
            <p>Build lasting relationships with your customers using Argo Books' customer management features.
            Keep track of customer information, purchase history, and preferences to deliver personalized
            service that keeps them coming back.</p>

            <p>Customers live under the <strong>Revenue</strong> section of the sidebar, alongside Revenue, Invoices, and your revenue categories and products.</p>

            <h2>Customer Profiles</h2>
            <p>Create detailed customer profiles that store all the information you need:</p>
            <ul>
                <li><strong>Contact Information:</strong> First name, last name, email, and phone number</li>
                <li><strong>Company Name:</strong> The customer's business or company name (optional)</li>
                <li><strong>Address:</strong> Street, city, state or province, postal code, and country. The country and province or state decide the tax code your sales to the customer get (see <a class="link" href="tax-codes.php">Tax Codes</a>)</li>
                <li><strong>Tax number (VAT, GST or similar):</strong> For business customers. A customer with a tax number counts as a business for sales tax, such as for the reverse charge on services sold abroad</li>
                <li><strong>Photo:</strong> An optional profile photo, shown in lists so you can pick people out at a glance</li>
                <li><strong>Status:</strong> Active or Inactive. New customers are Active, and the Status column of a <a class="link" href="spreadsheet-import.php">spreadsheet import</a> can mark a customer Inactive. Filter Customers can show either</li>
                <li><strong>Tags:</strong> Labels you choose, such as "Top customer" or "Do not serve" (see below)</li>
                <li><strong>Notes:</strong> Add personal notes about preferences or special requirements</li>
            </ul>

            <h2>Tags</h2>
            <p>Tags are labels you give a customer so you can see at a glance what kind of customer they are. You can add as many as you like and type any words you want, such as "Red Flag", "Top customer" or "MLC Jan".</p>
            <ol class="steps-list">
                <li>Add or edit a customer</li>
                <li>In the <strong>Tags</strong> field, below Phone, click the <strong>Add a tag</strong> box</li>
                <li>Pick one of your existing tags, or type a new one and choose <strong>Create new tag</strong>. In the <strong>Add Tag</strong> window, pick its color and click <strong>Add Tag</strong></li>
                <li>Click <strong>Save</strong></li>
            </ol>
            <p>Tags can be up to 30 characters. Capital letters don't matter, so typing "red flag" adds "Red Flag" if you already have it. Click the x on a tag to remove it. Tag changes take effect when you save, and Cancel discards them.</p>

            <h3>Tag colors</h3>
            <p>Click a tag in the customer form to choose its color: <strong>Gray</strong>, <strong>Red</strong>, <strong>Yellow</strong>, <strong>Green</strong> or <strong>Blue</strong>. A tag with no color chosen is gray. A tag has one color across your whole company, so changing it changes it on every customer who has that tag.</p>

            <h3>Managing tags</h3>
            <p>Click <strong>Manage Tags</strong> on the Customers page to see every tag with how many customers have it. From there you can add a tag, change its color, rename it or delete it. Renaming a tag to the name of another tag combines the two, and deleting a tag removes it from every customer who has it. Each change can be undone.</p>

            <h3>Seeing tags and finding customers</h3>
            <ul>
                <li>A customer's tags show as small colored chips under their name in the customer list. A customer with no tags looks the same as before.</li>
                <li>The search box also finds tags, so typing "red flag" lists every customer with that tag.</li>
                <li>In <strong>Filter Customers</strong>, the <strong>Tag</strong> dropdown lists every tag in use, in alphabetical order. Choose one to show only customers with that tag.</li>
            </ul>

            <h3>Warning on invoices and sales</h3>
            <p>When you pick a customer with a red tag on an invoice, a quote, a sale or a rental, a warning line names the tag, for example "This customer is tagged Red Flag." The warning never stops you from saving. It disappears when you pick a customer without a red tag.</p>

            <div class="info-box">
                <strong>Private to you:</strong> tags never appear on invoices, quotes, PDFs, emails or the payment portal. Your customers cannot see them.
            </div>

            <h3>Tags in spreadsheets</h3>
            <p>The Customers sheet has a <strong>Tags</strong> column after Notes. When you export, a customer's tags are joined with commas. When you import, separate tags with commas or semicolons. Colors are not in the sheet: an imported tag takes the color your company already uses for it, or gray. When an import updates an existing customer, its tags are only replaced if the sheet has a Tags column. See <a class="link" href="spreadsheet-import.php">Spreadsheet Import</a>.</p>

            <h2>Transaction History</h2>
            <p>Click <strong>View History</strong> on a customer's row to open <strong>Customer History</strong>, a list of everything you have recorded with that customer:</p>
            <ul>
                <li>Invoices, payments, refunds and credit notes</li>
                <li>Invoices you have written off</li>
                <li>Rentals and returns</li>
                <li>The date, type, description, amount and status of each one</li>
            </ul>
            <p>Click <strong>Filter</strong> to narrow the list by transaction type, status, date range or amount. On the Customers page itself, <strong>Filter Customers</strong> can also find customers by payment status, outstanding amount or last rental date.</p>

            <div class="info-box">
                <strong>Tip:</strong> The Customers tab in <a class="link" href="analytics.php">Analytics</a> turns these profiles into retention, lifetime value and top-customer figures, and a customer counts as active only if they bought something inside the selected date range.
            </div>

            <h2>Linking Transactions</h2>
            <p>When recording a revenue entry, you can link it to a customer profile. Expenses are linked to a <a class="link" href="suppliers.php">supplier</a> instead.</p>
            <ol class="steps-list">
                <li>Start creating a new revenue entry (see <a class="link" href="sales-tracking.php">Expense/Revenue Tracking</a>)</li>
                <li>Click the "Customer" field</li>
                <li>Select an existing customer</li>
                <li>The transaction will be automatically added to their transaction history</li>
            </ol>

            <div class="page-navigation">
                <a href="rental.php" class="nav-button prev">
                    <span class="nav-label">Previous</span>
                    <span class="nav-title">&larr; Rental Management</span>
                </a>
                <a href="product-management.php" class="nav-button next">
                    <span class="nav-label">Next</span>
                    <span class="nav-title">Product Management &rarr;</span>
                </a>
            </div>
        </div>

<?php include __DIR__ . '/../../docs-footer.php'; ?>
