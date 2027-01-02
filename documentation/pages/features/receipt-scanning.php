<?php
require_once __DIR__ . '/../../../config/pricing.php';
require_once __DIR__ . '/../../../resources/icons.php';
$pricing = get_pricing_config();
$pageTitle = 'AI Receipt Scanning';
$pageDescription = 'Transform paper receipts into digital records instantly with AI-powered scanning in Argo Books.';
$currentPage = 'receipt-scanning';
$pageCategory = 'features';

include __DIR__ . '/../../docs-header.php';
?>

        <div class="docs-content">
            <div class="info-box">
                <p><strong>Plan limits:</strong> The Free plan includes <?= (int) $pricing['free_receipt_scan_monthly_limit'] ?> AI receipt scans per month. Premium includes <?= (int) $pricing['receipt_scan_monthly_limit'] ?> per month.
                <a href="../getting-started/version-comparison.php" class="link">Compare versions</a></p>
            </div>

            <p>Turn any receipt into a digital record in under 5 seconds with our AI-powered scanner. It achieves 99.9% accuracy and lets you quickly make adjustments before saving.</p>

            <h2>What You Can Scan</h2>
            <p>The scanner isn't limited to paper. You can use:</p>
            <ul>
                <li><strong>Photos</strong> of printed or handwritten receipts</li>
                <li><strong>Screenshots</strong> of digital receipts and email invoices</li>
                <li><strong>Image files</strong> in JPG, PNG, WEBP, HEIC or HEIF</li>
                <li><strong>Scans</strong> from an office scanner saved as TIFF. A scan of several pages stays together as one receipt</li>
                <li><strong>PDFs</strong> of receipts or invoices</li>
            </ul>
            <p>HEIC is what iPhones save photos as by default, so a photo taken on an iPhone
               can be scanned as it is, with nothing to convert first.</p>
            <p>It also handles faded thermal paper, wrinkled receipts, and poor lighting, and supports multi-currency for international purchases.</p>
            <p>As a rule of thumb, if you can read the receipt in the image, Argo Books can too.</p>

            <h2>How It Works</h2>
            <ol class="steps-list">
                <li>Get the receipt onto your computer: photograph it with your phone and
                    copy the picture across, or use an image or PDF you already have</li>
                <li>Go to "Receipts" in the navigation menu, under Import, and click "Scan Receipt". You can also drop receipt files straight onto the Receipts page</li>
                <li>Drag and drop your receipts into the window, or click "Browse Files", then click "Scan All"</li>
                <li>Our AI analyzes the receipt and extracts all relevant information</li>
                <li>Review the extracted data and make any corrections. Fields the AI is unsure of are marked, and the confidence shows as High, Medium or Low</li>
                <li>Choose Expense or Revenue under "Transaction Type", then click "Create Expense" or "Create Revenue"</li>
            </ol>
            <p>When you scan several receipts at once, they are read together and you review them one by one. Click "Approve" on each one you want to keep, or "Skip" to leave it out, then click "Create All Approved" to save them all.</p>
            <p>If a product or supplier on the receipt is not in Argo Books yet, it is shown as suggested, and you can create it in one click. "Create All Suggested Products" creates every suggested product at once.</p>

            <h3>Getting a photo from your phone to your computer</h3>
            <p>Argo Books runs on your computer, so the photo needs to reach it first. Any of
               these work, whichever you already use:</p>
            <ul>
                <li>Email the photo to yourself and save the attachment</li>
                <li>Let your phone's photos sync automatically, through OneDrive, Google Photos,
                    iCloud or Dropbox, and pick the file from that folder</li>
                <li>Connect the phone with a USB cable and copy it across</li>
            </ul>

            <h2>What Gets Extracted</h2>
            <p>The AI automatically identifies and extracts:</p>
            <ul>
                <li><strong>Vendor Name:</strong> The business name from the receipt</li>
                <li><strong>Date:</strong> Transaction date</li>
                <li><strong>Line Items:</strong> Individual items with quantities and prices</li>
                <li><strong>Subtotal, Tax, & Total:</strong> All totals are captured</li>
                <li><strong>Each tax:</strong> Every tax printed on the receipt is kept with its amount, such as GST and PST, or TPS and TVQ</li>
                <li><strong>Discount and Shipping:</strong> If shown on the receipt</li>
                <li><strong>Currency:</strong> The currency the receipt is in</li>
                <li><strong>Payment Method:</strong> If shown on the receipt</li>
            </ul>

            <h2>Sales Tax on Scanned Receipts</h2>
            <p>Argo Books picks the tax code whose taxes match the ones printed, and keeps the printed amounts:</p>
            <ul>
                <li>A BC receipt with GST CA$5.00 and PST CA$7.00 on CA$100.00 gets <strong>GST 5% + PST 7%</strong>, with CA$5.00 and CA$7.00.</li>
                <li>A receipt with TPS CA$2.50 and TVQ CA$4.99 gets <strong>GST 5% + QST 9.975%</strong>, since TPS and TVQ are the French names of the GST and QST.</li>
                <li>A receipt with one line called "TAX" gets the code Argo Books would choose for the supplier, with the whole tax on it. On an Ontario receipt, CA$13.00 of tax becomes <strong>HST 13% (ON)</strong>.</li>
            </ul>
            <p>If you change the tax in the review, the taxes are shared out to match it. You can change the code on the saved sale or purchase like any other. See <a class="link" href="tax-codes.php">Tax Codes</a>.</p>

            <h2>Tips for Best Results</h2>
            <ul>
                <li><strong>Good Lighting:</strong> Ensure the receipt is well-lit without shadows</li>
                <li><strong>Full Frame:</strong> Capture the entire receipt in the photo</li>
                <li><strong>Flat Surface:</strong> Place the receipt on a flat surface to avoid distortion</li>
                <li><strong>Clear Focus:</strong> Make sure the text is sharp and readable</li>
            </ul>

            <h2>Privacy</h2>
            <p>AI processing uses a secure API call to extract the data, but your receipt images and all extracted information are stored locally on your computer. No receipt data is kept on third-party servers after processing.</p>

            <div class="page-navigation">
                <a href="receipts.php" class="nav-button prev">
                    <span class="nav-label">Previous</span>
                    <span class="nav-title">&larr; Receipt Management</span>
                </a>
                <a href="spreadsheet-import.php" class="nav-button next">
                    <span class="nav-label">Next</span>
                    <span class="nav-title">Spreadsheet Import &rarr;</span>
                </a>
            </div>
        </div>

<?php include __DIR__ . '/../../docs-footer.php'; ?>
