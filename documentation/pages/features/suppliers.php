<?php
require_once __DIR__ . '/../../../resources/icons.php';
$pageTitle = 'Supplier Management';
$pageDescription = 'Learn how to manage suppliers in Argo Books. Add vendor details, track purchases, and link suppliers to products and transactions.';
$currentPage = 'suppliers';
$pageCategory = 'features';

include __DIR__ . '/../../docs-header.php';
?>

        <div class="docs-content">
            <p>Keep track of your vendors and where your products come from. The Suppliers page lets you store contact details, link suppliers to products, and see what you spend with each vendor.</p>

            <h2>Adding a Supplier</h2>
            <ol class="steps-list">
                <li>Go to "Suppliers" in the navigation menu, under Expenses</li>
                <li>Click "Add Supplier"</li>
                <li>Enter the supplier's name and contact information</li>
                <li>Add address details if applicable</li>
                <li>Click "Add Supplier" to save the supplier</li>
            </ol>

            <h2>Supplier Details</h2>
            <p>Each supplier profile can include:</p>
            <ul>
                <li><strong>ID:</strong> Filled in for you, or enter your own</li>
                <li><strong>Supplier Name:</strong> The business or vendor name</li>
                <li><strong>Contact Information:</strong> Phone number, email address</li>
                <li><strong>Website:</strong> The supplier's website URL</li>
                <li><strong>Address:</strong> Street address, city, state or province, postal code, country</li>
                <li><strong>Photo:</strong> An optional logo or photo shown in supplier lists</li>
                <li><strong>Notes:</strong> Any additional information about the supplier</li>
            </ul>

            <h2>Linking Suppliers to Products</h2>
            <p>When adding or editing a product, you can assign a supplier to it. This helps you track which vendor supplies each product and makes it easier to manage reordering. See <a class="link" href="product-management.php">Product Management</a>.</p>

            <h2>Linking Suppliers to Transactions</h2>
            <p>When recording an expense, you can select a supplier to associate with the transaction. The Expenses by Supplier report then shows how many expenses each supplier had and what you spent with them. See <a class="link" href="sales-tracking.php">Expense/Revenue Tracking</a>.</p>

            <h2>Contractors</h2>
            <p>If you pay a person or business for their work and you are in Canada or the US, tick the "Contractor (gets a T4A slip)" box on the supplier form, or "Contractor (gets a 1099-NEC)" in the US, and choose whether they are a person, a business or a corporation. At year end, click the "Contractor Slips" button on the Suppliers page and Argo Books makes their T4A or 1099-NEC slip from what you paid them. In Australia, the box reads "Contractor (goes on the taxable payments annual report)", and the "Taxable Payments" button makes the yearly report for the ATO instead. See <a class="link" href="contractor-slips.php">Contractor Slips</a>.</p>

            <h2>Managing Existing Suppliers</h2>
            <p>From the Suppliers page, you can edit or delete any supplier using the action buttons in each row. Editing a supplier updates their information across all linked products and future transactions.</p>

            <div class="page-navigation">
                <a href="product-management.php" class="nav-button prev">
                    <span class="nav-label">Previous</span>
                    <span class="nav-title">&larr; Product Management</span>
                </a>
                <a href="assets.php" class="nav-button next">
                    <span class="nav-label">Next</span>
                    <span class="nav-title">Fixed Assets &rarr;</span>
                </a>
            </div>
        </div>

<?php include __DIR__ . '/../../docs-footer.php'; ?>
