<?php
require_once __DIR__ . '/../../../resources/icons.php';
$pageTitle = 'Receipt Management';
$pageDescription = 'Learn how to manage receipts in Argo Books. Add, digitize, and export receipts for all your transactions.';
$currentPage = 'receipts';
$pageCategory = 'features';

include __DIR__ . '/../../docs-header.php';
?>

        <div class="docs-content">
            <p>Keep your records organized by attaching and managing digital receipts for all transactions. The Receipts page lives under <strong>Import</strong> in the sidebar, and shows your total receipts, expense receipts, revenue receipts, and how many were scanned with AI.</p>
            <p>For faster entry, Argo Books can read details straight off a receipt photo and create the transaction for you. See <a class="link" href="receipt-scanning.php">AI Receipt Scanning</a> for how to use it.</p>

            <h2>Adding Receipts</h2>
            <p>When adding an expense or revenue entry, click the "Attach" button under Documents, then select the receipt from your computer. You can pick several files at once, and a record can hold more than one receipt or document. Click the cross on a file to remove it.</p>
            <p>To add receipts to existing transactions, click the edit button in the actions column, and click the "Attach" button.</p>

            <h2>Digitizing Physical Receipts</h2>
            <p>You can quickly digitize paper receipts by taking a photo with your phone:</p>
            <ol class="steps-list">
                <li>Open a document scanner on your phone, such as the scanner in the Notes app on iPhone or in Google Drive on Android. Both are free</li>
                <li>Position your phone's camera over the receipt</li>
                <li>The scanner detects the receipt's edges and straightens the image</li>
                <li>Save the digitized receipt as a PDF or image file</li>
                <li>Copy the digital copy to your computer</li>
            </ol>
            <p>Receipts from an office scanner work too, including TIFF files. A scan of several pages stays together as one receipt.</p>

            <h2>Exporting Receipts from the Receipts page</h2>
            <ol class="steps-list">
                <li>Go to "Receipts" in the navigation menu, under Import</li>
                <li>Filter the receipts you want to export (optional)</li>
                <li>Select the receipts you want to export with their checkboxes, or Ctrl+click them in grid view. Click "Select All" to choose every receipt shown</li>
                <li>Click "Export" and choose the folder to save them in. The files are saved in a new folder named after your company and today's date</li>
            </ol>

            <div class="page-navigation">
                <a href="lost-damaged.php" class="nav-button prev">
                    <span class="nav-label">Previous</span>
                    <span class="nav-title">&larr; Lost & Damaged Inventory</span>
                </a>
                <a href="receipt-scanning.php" class="nav-button next">
                    <span class="nav-label">Next</span>
                    <span class="nav-title">AI Receipt Scanning &rarr;</span>
                </a>
            </div>
        </div>

<?php include __DIR__ . '/../../docs-footer.php'; ?>
