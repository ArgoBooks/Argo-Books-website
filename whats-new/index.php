<?php
require_once __DIR__ . '/../resources/icons.php';
require_once __DIR__ . '/../config/pricing.php';
require_once __DIR__ . '/../partials/fonts.php';
$pricing = get_pricing_config();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="author" content="Argo">

    <!-- SEO Meta Tags -->
    <meta name="description"
        content="Latest updates and new features in Argo Books. Download the latest release.">
    <meta name="keywords"
        content="argo books updates, new features, version history, changelog, release notes, software updates, latest version, product improvements, software updates">

    <!-- Open Graph Meta Tags -->
    <meta property="og:title" content="What's New - Argo Books | Latest Features & Updates">
    <meta property="og:description"
        content="Latest updates and new features in Argo Books. Download the latest release.">
    <meta property="og:url" content="https://argorobots.com/whats-new/">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Argo Books">
    <meta property="og:locale" content="en_CA">

    <!-- Twitter Meta Tags -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="What's New - Argo Books | Latest Features & Updates">
    <meta name="twitter:description"
        content="Latest updates and new features in Argo Books. Download the latest release.">
    <meta property="og:image" content="https://argorobots.com/resources/images/og/og-home.png">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="twitter:image" content="https://argorobots.com/resources/images/og/og-home.png">

    <!-- Additional SEO Meta Tags -->
    <meta name="geo.region" content="CA-SK">
    <meta name="geo.placename" content="Canada">
    <meta name="geo.position" content="52.1579;-106.6702">
    <meta name="ICBM" content="52.1579, -106.6702">

    <!-- Canonical URL -->
    <link rel="canonical" href="https://argorobots.com/whats-new/">

    <link rel="shortcut icon" type="image/x-icon" href="../resources/images/argo-logo/argo-icon.ico">
    <title>What's New - Argo Books | Latest Features & Updates</title>

    <script src="../resources/scripts/main.js"></script>

    <script src="main.js"></script>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="../resources/styles/custom-colors.css">
    <link rel="stylesheet" href="../resources/styles/button.css">
    <link rel="stylesheet" href="../resources/styles/link.css">
    <link rel="stylesheet" href="../resources/header/style.css">
    <link rel="stylesheet" href="../resources/footer/style.css">
    <!-- Brand typefaces (Fraunces display + IBM Plex Sans body), matched to the rest of the site -->
    <?= argo_font_links('default', '    ') ?>
    <link rel="stylesheet" href="../resources/styles/typography.css">
</head>

<body>
    <header>
        <?php include __DIR__ . '/../resources/header/header.php'; ?>
    </header>
    <main>

    <section class="hero">
        <div class="hero-content">
            <h1>What's New in Argo Books</h1>
            <p>Discover the latest improvements and features we've added to make managing your business even easier</p>
            <div class="hero-buttons">
                <a href="../downloads" class="btn btn-primary">
                    <?= svg_icon('download', 18) ?>
                    Download Latest
                </a>
                <a href="../older-versions/" class="btn btn-secondary">
                    Older Versions
                </a>
            </div>
        </div>
    </section>

    <div class="container">
        <div class="version-grid">

            <!-- Version 2.0.28 -->
            <div class="version-card">
                <div class="version-header">
                    <div class="version-info">
                        <span class="version-tag">Version 2.0.28</span>
                        <span class="date-tag">December 18 2026</span>
                    </div>
                    <?= svg_icon('chevron-down', 24, 'dropdown-arrow', null, 'stroke-linecap="round" stroke-linejoin="round"') ?>
                </div>

                <div class="version-content">
                    <div class="changelog">
                        <div class="changelog-section">
                            <h4 class="section-label feature">New Features</h4>
                            <ul class="changelog-list">
                                <li><strong>US payroll in every state:</strong> Pay your employees in all 50 states and Washington, DC. Federal, state and local taxes are worked out for you, and new rates arrive without an app update.</li>
                                <li><strong>Premium with payroll:</strong> Everything in Premium, plus payroll for Canada, the US, India, Ireland, Singapore and South Africa with no per-employee fees, for $30 CAD a month or $300 CAD a year. Choose it under Upgrade in Argo Books.</li>
                                <li><strong>US year-end and quarterly forms:</strong> Print W-2s, create the file for the Social Security Administration, and copy your Form 941, Form 940 and state return figures from ready-made worksheets.</li>
                                <li><strong>Tips in US payroll:</strong> Enter each employee's cash and card tips on a pay run, and the taxes on them are worked out for you.</li>
                                <li><strong>Deductions before tax and paid sick leave:</strong> Take 401(k), SIMPLE IRA, HSA and Section 125 deductions before tax, and see paid sick leave hours on every pay stub.</li>
                                <li><strong>Start payroll partway through the year:</strong> Enter what each employee was already paid this year, and it counts toward their yearly limits and their T4s or W-2s.</li>
                                <li><strong>Made for businesses in India:</strong> Create GST invoices and e-way bills, prepare GSTR-1, GSTR-3B and GSTR-9 from your books, match your purchases to GSTR-2B, and keep track of TDS and TCS. Payroll for India covers PF, ESI, Professional Tax, Labour Welfare Fund, bonus and gratuity.</li>
                                <li><strong>South African payroll:</strong> Run weekly, fortnightly or monthly pay with PAYE, UIF, SDL and the Employment Tax Incentive worked out for you. Get payslips, your EMP201 figures and the UIF declaration file, and at year end your IRP5s and the e@syFile file.</li>
                                <li><strong>Singapore payroll:</strong> Pay your staff with CPF, SDL and the community funds worked out for you, create each month's CPF payment file, and prepare IR8A and Appendix 8A forms at year end.</li>
                                <li><strong>Irish payroll:</strong> Pay your staff weekly, fortnightly, four-weekly or monthly with PAYE, USC, PRSI and MyFutureFund worked out from each employee's RPN. Get payslips, the payroll submission file to upload in ROS on or before each pay date, and the MyFutureFund contribution file.</li>
                                <li><strong>E-invoices for Germany, Italy and Romania:</strong> Send XRechnung and ZUGFeRD invoices in Germany, and turn the e-invoices you receive into draft expenses. In Italy and Romania, create the FatturaPA or e-Factura file for each invoice, ready to upload.</li>
                                <li><strong>Made for businesses in Czechia:</strong> Create Czech invoices with a QR Platba code and send them as ISDOC e-invoices. Import statements from Czech banks with payments matched by variable symbol, export your books to POHODA, and keep track of your monthly flat tax.</li>
                                <li><strong>CFDI invoices you receive in Mexico:</strong> Turn the CFDI files your suppliers send into draft expenses, and keep SAT product and unit codes, your tax regime and your customers' CFDI details in your books.</li>
                                <li><strong>Made for accountants:</strong> Verified accountants get Argo Books Premium free. Send your books to your accountant as a copy, then look over the changes they send back and accept them when you're happy.</li>
                                <li><strong>Files for your accountant:</strong> Create a GIFI file for your Canadian corporation's tax return, or a DATEV export for your tax adviser in Germany, under Reports, For your accountant.</li>
                                <li><strong>Switch from Xero, MYOB, QuickBooks Desktop, Reckon or Tally:</strong> Bring your customers, suppliers and accounts across under File, Import, along with your invoices and bills where the program exports them.</li>
                                <li><strong>Refer a friend:</strong> Share your link from the button at the top of Argo Books. Your friend's first month of Premium is free, and you get a free month for each friend who pays.</li>
                                <li><strong>Prices in your currency:</strong> The Upgrade window shows Premium in your own currency in about 70 countries, with any sales tax your country adds.</li>
                                <li><strong>Right to left for Arabic, Hebrew, Persian and Urdu:</strong> The whole app lays out from the right in these languages, with amounts and codes kept in their usual order.</li>
                                <li><strong>Bring your Shopify store into your books:</strong> Install Argo Books from the Shopify App Store to bring in your orders, refunds, fees and payouts, with the sales tax split by agency. A paid plan in Shopify also unlocks Premium.</li>
                                <li><strong>Sales tax for over 60 countries:</strong> Argo Books knows each country's sales tax rules and picks the right tax for every line, whether that's GST and QST, VAT or a US state's sales tax.</li>
                                <li><strong>A Sales Tax page for each registration:</strong> See what you collected, can claim back and owe for each tax agency, with its due date.</li>
                                <li><strong>Four more currencies:</strong> Keep your books in the Trinidad and Tobago dollar, Jamaican dollar, Botswana pula or Zimbabwe gold.</li>
                                <li><strong>Zoom:</strong> Make everything in Argo Books larger or smaller under Settings, Appearance, or with Ctrl+Plus and Ctrl+Minus.</li>
                                <li><strong>Set aside for taxes:</strong> Sole proprietors in Canada and the US see how much income tax to put aside on the profit so far this year, right on the dashboard.</li>
                                <li><strong>Invoices that follow local rules:</strong> Invoices show your customer's tax number, the tax rate on each line, and the title and wording your country asks for.</li>
                                <li><strong>Share invoices on WhatsApp:</strong> Open a WhatsApp chat with your customer and a ready message about their invoice, in any country. Set your own wording in Settings.</li>
                                <li><strong>Full BAS for Australia:</strong> Businesses that report in full get the whole BAS worksheet, and Australian and New Zealand GST returns include your adjustments.</li>
                                <li><strong>Your financial year and mileage rates:</strong> Choose the month your financial year starts, and log trips at the official mileage rates for the UK, Australia, New Zealand and more.</li>
                                <li><strong>Reports in one list:</strong> Find every report grouped by topic, search them, and star the ones you use most.</li>
                            </ul>
                        </div>

                        <div class="changelog-section">
                            <h4 class="section-label enhancement">Enhancements</h4>
                            <ul class="changelog-list">
                                <li>More Excel workbooks import, including ones saved by other programs.</li>
                                <li>Bank statements from Capitec, FNB, Standard Bank, Absa and Nedbank import straight in, and QIF and OFC statement files from any bank can be imported too.</li>
                                <li>Product spreadsheets include selling and cost prices, so you can update prices in bulk by exporting, editing and importing them again.</li>
                                <li>Turn usage data off at any time under Settings, General.</li>
                                <li>Importing from QuickBooks or a spreadsheet recognises the customers, suppliers and employees already in your books, so they aren't added twice.</li>
                                <li>The version history shows the old and new value of each field you change, for every kind of record.</li>
                                <li>Your employees, past pay runs, slips and filings always stay open, with or without the payroll plan.</li>
                                <li>A receipt you attach to an expense or revenue is read as soon as you pick it.</li>
                                <li>If Windows Security holds back a file Argo Books is saving, such as an invoice PDF, Argo Books shows you how to allow it.</li>
                                <li>Send to Accountant can include your company file.</li>
                                <li>More accurate payroll and sales tax figures across US states and other countries.</li>
                                <li>Clearer translations of buttons and labels in every language.</li>
                                <li>Reports and their PDFs show Arabic, Hebrew, Hindi, Bengali, Japanese, Chinese and Thai text properly.</li>
                                <li>Small text is a little larger and easier to read.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Version 2.0.27 -->
            <div class="version-card">
                <div class="version-header">
                    <div class="version-info">
                        <span class="version-tag">Version 2.0.27</span>
                        <span class="date-tag">December 17 2026</span>
                    </div>
                    <?= svg_icon('chevron-down', 24, 'dropdown-arrow', null, 'stroke-linecap="round" stroke-linejoin="round"') ?>
                </div>

                <div class="version-content">
                    <div class="changelog">
                        <div class="changelog-section">
                            <h4 class="section-label feature">New Features</h4>
                            <ul class="changelog-list">
                                <li><strong>Customer tags:</strong> Give customers colour-coded tags, then filter and search by them on the Customers page. Picking a customer with a red tag on an invoice or sale shows a reminder.</li>
                                <li><strong>Owner money:</strong> Record money you put into or take out of the business. It shows on your Balance Sheet, Cash Flow and other reports, and a bank line can be marked as owner money in one click.</li>
                                <li><strong>Loans:</strong> Track loans and lines of credit, with their repayments and interest. Interest is recorded as an expense, and what you still owe shows on your Balance Sheet.</li>
                                <li><strong>Write off unpaid invoices:</strong> When a customer won't pay, write the invoice off in one click. It stops counting as owed, its sales tax comes off your next return, and your reports show it as a bad debt.</li>
                                <li><strong>Filed sales tax periods stay as filed:</strong> Once you file a sales tax return, the sales, purchases and refunds in that period are locked, so your books keep matching what you filed. You can unlock a period on the Sales Tax page to make a correction.</li>
                                <li><strong>Contractor slips:</strong> Mark a supplier as a contractor, and at year end Argo Books totals what you paid them and makes their T4A slips and the file for CRA. In the US, it makes their 1099-NEC copies.</li>
                                <li><strong>Tax return summary:</strong> See your business income and expenses for the year on the lines of form T2125, or Schedule C in the US, ready to copy into your tax software. Open it from the Reports page and download it as a PDF for your accountant.</li>
                                <li><strong>Mileage log:</strong> Log your business trips on the new Mileage page. Keep several cars, and pay staff back for driving their own car, either on their paycheque or with one click. Enter your odometer readings and Argo Books works out how much of your driving is for business, uses it in your tax return summary, and prints the log as a PDF. In the US, you can claim the standard mileage rate instead of your car costs.</li>
                                <li><strong>One payment for several invoices:</strong> When a customer pays several invoices at once, record it as one payment. Argo Books lists their other unpaid invoices and splits the money across them, oldest first, and the bank deposit matches the whole payment.</li>
                            </ul>
                        </div>
                          <div class="changelog-section">
                            <h4 class="section-label enhancement">Enhancements</h4>
                            <ul class="changelog-list">
                                <li>Analytics and the Dashboard open faster, and charts draw in more quickly.</li>
                                <li>Receipts and other documents stay sharp when you zoom in on them.</li>
                                <li>Pay runs show the date your employees' pay is due.</li>
                                <li>On the free plan, your invoice count sits beside the Invoices title, leaving more room for your invoices.</li>
                            </ul>
                          </div>
                        <div class="changelog-section">
                            <h4 class="section-label fix">Fixes</h4>
                            <ul class="changelog-list">
                                <li>The Record of Employment window lists exactly what's still needed before you can export it.</li>
                                <li>The Tax Summary lists every tax under its usual rate, such as 13%, including on sales imported from a spreadsheet.</li>
                                <li>Changes to your sales tax filing frequency and tax year can be undone.</li>
                                <li>You can record payments on invoices in the sample company.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Version 2.0.26 -->
            <div class="version-card">
                <div class="version-header">
                    <div class="version-info">
                        <span class="version-tag">Version 2.0.26</span>
                        <span class="date-tag">December 8 2026</span>
                    </div>
                    <?= svg_icon('chevron-down', 24, 'dropdown-arrow', null, 'stroke-linecap="round" stroke-linejoin="round"') ?>
                </div>

                <div class="version-content">
                    <div class="changelog">
                        <div class="changelog-section">
                            <h4 class="section-label feature">New Features</h4>
                            <ul class="changelog-list">
                                <li><strong>Try Premium free for 14 days:</strong> Insights, payroll, fingerprint and face sign-in, and the Argo Books API are yours to try for 14 days, whether you're new to Argo Books or updating. No card or sign up needed.</li>
                            </ul>
                        </div>
                          <div class="changelog-section">
                            <h4 class="section-label enhancement">Enhancements</h4>
                            <ul class="changelog-list">
                                <li>New companies start in the language you use Argo Books in.</li>
                                <li>When a card statement lists purchases as positive amounts, Argo Books offers to record them as money out.</li>
                                <li>Vacation pay that's paid out instead of taken can be marked that way, so it's taxed correctly.</li>
                                <li>The Dashboard and Analytics remember your custom date range.</li>
                                <li>Adding a password to a company also protects its existing backups.</li>
                                <li>Backups follow a company when you rename it.</li>
                            </ul>
                          </div>
                        <div class="changelog-section">
                            <h4 class="section-label fix">Fixes</h4>
                            <ul class="changelog-list">
                                <li>An invoice with payments on it can't be deleted.</li>
                                <li>Undo keeps invoices you've already sent.</li>
                                <li>When you change the ID of an expense, customer or product, the quotes, returns and other records that use it are updated too.</li>
                                <li>Pay that's exempt from CPP no longer counts toward the CPP2 year-to-date total.</li>
                                <li>Insights forecasts are more accurate at the start of a month.</li>
                                <li>Walk-in sales no longer show up as a top or inactive customer in Insights.</li>
                                <li>Returns to suppliers no longer count toward your customer return rate.</li>
                                <li>Reports switch to your new currency or language as soon as you change it.</li>
                                <li>CSV exports keep all decimal places.</li>
                                <li>Amounts you type are read correctly whatever number format your computer uses.</li>
                                <li>Editing a sale imported from Stripe or Square keeps its payment method instead of changing it to Cash.</li>
                                <li>You can undo saving a draft invoice.</li>
                                <li>Stock adjustment details show the units, and times in your own time zone.</li>
                                <li>The sales tax summary shows the full tax rate, like 9.975%.</li>
                                <li>Refunds from Stripe come off your revenue and sales tax.</li>
                                <li>Unpaid sales without an invoice count as money owed to you on the balance sheet.</li>
                                <li>Deleting your latest purchase of a product puts back its earlier cost.</li>
                                <li>Records of employment list every pay period.</li>
                                <li>Recurring invoices repeat the invoice with all the changes you made to it.</li>
                                <li>Assets use the exchange rate from the day you bought or sold them.</li>
                                <li>Returned rental items are free to rent again on the day they come back.</li>
                                <li>Invoices for returned rentals bill only the part of the deposit you kept.</li>
                                <li>Items with only a weekly or monthly rate can be rented.</li>
                                <li>Date filters include the whole last day.</li>
                                <li>A duplicated bill starts unpaid and due from today.</li>
                                <li>If another company doesn't open, for example after a wrong password, the one you had open stays open.</li>
                                <li>Recording the bill for a purchase order doesn't add its stock a second time.</li>
                                <li>Deleting a purchase order takes back the stock it received.</li>
                                <li>Stock below zero shows as out of stock.</li>
                                <li>Quarterly and yearly recurring invoices keep their schedule when you move their date earlier.</li>
                                <li>Customer history shows amounts in your display currency.</li>
                                <li>Insights says when there isn't enough history yet instead of forecasting zero.</li>
                                <li>Opening your own company after the sample company no longer shows the sample company notice.</li>
                                <li>And more.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Version 2.0.25 -->
            <div class="version-card">
                <div class="version-header">
                    <div class="version-info">
                        <span class="version-tag">Version 2.0.25</span>
                        <span class="date-tag">December 3 2026</span>
                    </div>
                    <?= svg_icon('chevron-down', 24, 'dropdown-arrow', null, 'stroke-linecap="round" stroke-linejoin="round"') ?>
                </div>

                <div class="version-content">
                    <div class="changelog">
                        <div class="changelog-section">
                            <h4 class="section-label feature">New Features</h4>
                            <ul class="changelog-list">
                                <li><strong>Reminders to import your bank statements:</strong> If your imported bank statements are more than five weeks behind, Argo Books reminds you when you open your company, and one click takes you to the import. The Bank Matching page also shows the date your statements are imported up to.</li>
                                <li><strong>Try it with sample files:</strong> In the sample company, you can try Bank Matching, bank statement imports and spreadsheet imports with sample files, and scan a sample receipt, so you can see how they work before you use your own.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label enhancement">Enhancements</h4>
                            <ul class="changelog-list">
                                <li><strong>Clearer prices for products sold by weight or measure:</strong> When a product is counted in grams, kilograms or another unit, its price says so, like "Default cost per g", the price on each sale or purchase line shows "per g", and every stock count shows "g", on screen and in reports.</li>
                                <li><strong>Clearer messages:</strong> When a full drive, a file open in another program, a folder Argo Books can't use or a dropped internet connection gets in the way, Argo Books says so in plain words and tells you what to do. If your drive fills up while saving, your work stays open.</li>
                                <li><strong>Notifications take you straight there:</strong> Clicking a notification about new sales from Stripe or new data from your connected apps opens the import, ready to review. You can now click the pop-up notification too, not just the one in your notifications list.</li>
                                <li><strong>Built on .NET 11:</strong> Argo Books now runs on .NET 11, which brings its latest speed and memory improvements.</li>
                                <li><strong>Faster sample company:</strong> The sample company opens faster the first time you explore it.</li>
                                <li><strong>A fuller sample company:</strong> The sample company now has a logo, receipts on its purchases, monthly rent and other recurring expenses, and its past sales tax returns filed.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label fix">Fixes</h4>
                            <ul class="changelog-list">
                                <li>Smoother without an internet connection: Argo Books waits for your connection to come back instead of looking up exchange rates again and again, so the sample company opens quickly offline.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Version 2.0.24 -->
            <div class="version-card">
                <div class="version-header">
                    <div class="version-info">
                        <span class="version-tag">Version 2.0.24</span>
                        <span class="date-tag">November 20 2026</span>
                    </div>
                    <?= svg_icon('chevron-down', 24, 'dropdown-arrow', null, 'stroke-linecap="round" stroke-linejoin="round"') ?>
                </div>

                <div class="version-content">
                    <div class="changelog">
                        <div class="changelog-section">
                            <h4 class="section-label feature">New Features</h4>
                            <ul class="changelog-list">
                                <li><strong>Fix statements that show purchases as money in:</strong> Some bank statements list purchases as positive amounts, so they import as money coming in. One button on the import review swaps every line, so purchases become money out and payments become money in, then picks the right product, supplier or customer for each line again.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label enhancement">Enhancements</h4>
                            <ul class="changelog-list">
                                <li><strong>Instant spreadsheet imports:</strong> A spreadsheet exported from Argo Books imports straight away and doesn't count toward your monthly AI imports.</li>
                                <li><strong>Faster bank matching:</strong> Large bank statements match much more quickly.</li>
                                <li><strong>Know when connected apps send data:</strong> Data sent by a connected app is announced as soon as you open your company instead of when you visit the Revenue or Expenses page.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label fix">Fixes</h4>
                            <ul class="changelog-list">
                                <li>Installs and updates on Windows now add Microsoft WebView2, so invoices and PDF previews show on PCs that didn't have it.</li>
                                <li>Better compatibility with antivirus software: if it scans your company's files while the company is opening, your saves still work afterwards.</li>
                                <li>On Mac, if the app can't update where it's kept, it now asks you to move it to Applications.</li>
                                <li>Opening an old copy of Argo Books on Windows now opens your up-to-date copy instead.</li>
                                <li>Large imports with many dates fetch their exchange rates more smoothly.</li>
                                <li>CSV imports add new customers and exchange rates just like spreadsheet imports.</li>
                                <li>Bank statement imports skip total and balance rows, and read more file types.</li>
                                <li>Spreadsheet imports bring in every row and column.</li>
                                <li>Company names ending in a dot, like "Acme Inc.", give tidy file names.</li>
                                <li>Stripe and Argo Books API settings are saved as soon as you change them.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Version 2.0.23 -->
            <div class="version-card">
                <div class="version-header">
                    <div class="version-info">
                        <span class="version-tag">Version 2.0.23</span>
                        <span class="date-tag">November 4 2026</span>
                    </div>
                    <?= svg_icon('chevron-down', 24, 'dropdown-arrow', null, 'stroke-linecap="round" stroke-linejoin="round"') ?>
                </div>

                <div class="version-content">
                    <div class="changelog">
                        <div class="changelog-section">
                            <h4 class="section-label feature">New Features</h4>
                            <ul class="changelog-list">
                                <li><strong>File your sales tax on time:</strong> The new Sales Tax page lists each monthly, quarterly or yearly period with what you owe and when its return is due in your country. Mark a period as filed to record the payment, and the dashboard reminds you when a return is due.</li>
                                <li><strong>Track bills you'll pay later:</strong> Untick Paid on an expense to make it a bill with a due date. Bills show as Unpaid or Overdue until you pay them, and the new AP Aging report lists what you owe each supplier.</li>
                                <li><strong>Return part of an order:</strong> Choose how much of each item came back and whether it goes back into stock. The rest can be returned later.</li>
                                <li><strong>Credit notes:</strong> A return on a sale that hasn't been paid yet comes off what the customer owes first, and only the rest is refunded.</li>
                                <li><strong>Five new accounting reports:</strong> Trial Balance, Inventory Valuation, Open Invoices, Unpaid Bills and Sales Tax Liability.</li>
                                <li><strong>Compare your Income Statement:</strong> Show this period next to last year, or a column for each month.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label enhancement">Enhancements</h4>
                            <ul class="changelog-list">
                                <li><strong>Returns on purchases work like returns on sales:</strong> A return is marked on the purchase itself, and a return on an unpaid bill comes off what you owe the supplier.</li>
                                <li><strong>Pick a report period faster:</strong> Choose a year, or a month of it, instead of typing both dates.</li>
                                <li><strong>Smoother move from QuickBooks:</strong> Imported QuickBooks reports match your QuickBooks totals to the cent, with open invoices linked to their customers.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label fix">Fixes</h4>
                            <ul class="changelog-list">
                                <li>Returning a sale on a partly paid invoice clears what the customer still owed for the returned goods.</li>
                                <li>Deleting a sale or expense removes its returns, refunds and stock changes too, and Undo brings them all back.</li>
                                <li>Deleting an expense that bought an asset removes the asset too, and Undo brings both back.</li>
                                <li>A refund from a supplier shows as money back on the Expenses page.</li>
                                <li>Large amounts in accounting reports shrink to fit their column.</li>
                                <li>A logo you pick for your company is kept even if you move the original file before saving.</li>
                                <li>Spreadsheets that are open in Excel import just as neatly as closed ones.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Version 2.0.22 -->
            <div class="version-card">
                <div class="version-header">
                    <div class="version-info">
                        <span class="version-tag">Version 2.0.22</span>
                        <span class="date-tag">October 23 2026</span>
                    </div>
                    <?= svg_icon('chevron-down', 24, 'dropdown-arrow', null, 'stroke-linecap="round" stroke-linejoin="round"') ?>
                </div>

                <div class="version-content">
                    <div class="changelog">
                        <div class="changelog-section">
                            <h4 class="section-label feature">New Features</h4>
                            <ul class="changelog-list">
                                <li><strong>Track assets:</strong> Record vehicles, equipment, furniture, buildings and land as fixed assets, straight from an expense or on the new Assets page. Argo Books works out their depreciation for you, and your Income Statement, Balance Sheet and Cash Flow Statement show it, along with a new Asset Register report. When you sell an asset, the gain or loss is worked out too.</li>
                                <li><strong>Five new report templates:</strong> Sales by Customer, Expenses by Supplier, Payroll Summary, Rentals and Customer Statement. A customer statement shows what a customer owes today, or their account's activity between two dates. Sales by Customer can also show all of one customer's sales.</li>
                                <li><strong>Edit many at once:</strong> Select rows, a range with Shift, or everything a filter shows, then set the product, supplier or customer of expenses and sales, move products to another category, or delete them.</li>
                                <li><strong>Add and remove report pages where you want them:</strong> Right-click a page in the report designer to add a new page right after it, or delete it.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label enhancement">Enhancements</h4>
                            <ul class="changelog-list">
                                <li><strong>Clearer report charts:</strong> Easier-to-read numbers, dates and names, a legend when a chart shows two datasets, and three tax charts ready to add to any report.</li>
                                <li><strong>A smoother report designer:</strong> A click no longer nudges what you clicked, adding a page takes you straight to it, and Argo Books reminds you to save a report design before you close or switch company.</li>
                                <li><strong>Easier dashboard layout:</strong> Widgets move between rows smoother, and a new widget fills the empty spot in its row.</li>
                                <li><strong>Search that tells you when nothing matches:</strong> A table search with no results says so, with a button to clear it.</li>
                                <li><strong>More disk space:</strong> Update files from earlier versions are cleaned up automatically.</li>
                                <li><strong>A tidier Mac menu bar:</strong> The menu bar shows the app's name, and the File menu sits in it with Open Company and Close Company.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label fix">Fixes</h4>
                            <ul class="changelog-list">
                                <li>Charts in a report, for a business with only expenses display columns properly.</li>
                                <li>Bank statements with an extra long block of account details at the top, import all their transactions.</li>
                                <li>Fit to Window in the report designer fits the page without a horizontal scroll bar appearing.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Version 2.0.21 -->
            <div class="version-card">
                <div class="version-header">
                    <div class="version-info">
                        <span class="version-tag">Version 2.0.21</span>
                        <span class="date-tag">October 18 2026</span>
                    </div>
                    <?= svg_icon('chevron-down', 24, 'dropdown-arrow', null, 'stroke-linecap="round" stroke-linejoin="round"') ?>
                </div>

                <div class="version-content">
                    <div class="changelog">
                        <div class="changelog-section">
                            <h4 class="section-label feature">New Features</h4>
                            <ul class="changelog-list">
                                <li><strong>Work without reaching for the mouse:</strong> Tab and Shift+Tab take you through everything on a page, the arrow keys move through menus and lists, Enter chooses, and Escape closes.</li>
                                <li><strong>Import your bank's download file:</strong> The OFX, QFX and QBO files most banks offer for Quicken and QuickBooks now import as bank statements.</li>
                                <li><strong>Photograph a paper bank statement:</strong> Import a photo or scan of a paper bank statement, in JPG, PNG, WebP, HEIC or TIFF, and Argo Books reads its transactions just as it does a PDF statement.</li>
                                <li><strong>Scan receipts straight from your office scanner:</strong> Receipts saved as TIFF files are accepted, and a scan of several pages stays together as one receipt.</li>
                                <li><strong>More spreadsheets welcome:</strong> Import LibreOffice and Google Sheets files (.ods), Excel files with macros (.xlsm), tab-separated text files, and the .xls files many banks make with "Export to Excel".</li>
                                <li><strong>Start your Balance Sheet from your real bank balance:</strong> Enter what's in your business bank account when you create a company, or any time in Edit Company, and the Balance Sheet's cash starts from it instead of from zero.</li>
                                <li><strong>Skip the import tips you already know:</strong> The tips shown before an import's file picker have a "Don't show again" box, remembered for every company.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label enhancement">Enhancements</h4>
                            <ul class="changelog-list">
                                <li><strong>Updates in one click:</strong> From the next update after this one, click Update and Argo Books downloads the new version, restarts and reopens right where you were. On Windows, those updates no longer ask for administrator permission.</li>
                                <li><strong>A simpler bank statement import:</strong> Each line is sorted into an expense or revenue from the sign of its amount, money out shows in red and money in shows in green, and a Category column sits beside Product.</li>
                                <li><strong>Accents come through:</strong> CSV files saved in an older Windows format keep their accented letters, curly quotes and euro signs.</li>
                                <li><strong>Statements with a header block:</strong> A CSV statement with your account details above the column names is read correctly, whatever separator it uses.</li>
                                <li><strong>WebP images in reports:</strong> The report designer accepts WebP pictures.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label fix">Fixes</h4>
                            <ul class="changelog-list">
                                <li>Charts on the Dashboard and Analytics pages draw every time on slower computers.</li>
                                <li>Saving a company file kept on your desktop leaves its icon where you put it.</li>
                                <li>The dismiss and mark-as-read buttons on a notification are always visible in the dark theme.</li>
                                <li>Messages on the dashboard have space between them.</li>
                                <li>The history window's filters start on "All Actions" and "All Types".</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Version 2.0.20 -->
            <div class="version-card">
                <div class="version-header">
                    <div class="version-info">
                        <span class="version-tag">Version 2.0.20</span>
                        <span class="date-tag">October 12 2026</span>
                    </div>
                    <?= svg_icon('chevron-down', 24, 'dropdown-arrow', null, 'stroke-linecap="round" stroke-linejoin="round"') ?>
                </div>

                <div class="version-content">
                    <div class="changelog">
                        <div class="changelog-section">
                            <h4 class="section-label feature">New Features</h4>
                            <ul class="changelog-list">
                                <li><strong>See where your customers are, down to the city:</strong> The charts that group customers and suppliers by place can now group by state or province and by city, not just by country. The choice is on the Analytics page, in a dashboard chart's settings and beside a chart in the report builder, and each one remembers what you picked.</li>
                                <li><strong>Search the charts you can add:</strong> The Charts tab of the 'Add widget' window has a search box.</li>
                                <li><strong>Save any invoice as a PDF:</strong> There is a Download PDF button while you are writing an invoice and on every invoice you have already sent, so you can keep a copy or send it yourself.</li>
                                <li><strong>Say what you sell it by:</strong> An invoice prints the product's unit beside the quantity, so a line reads 2.5 kg rather than a bare number. Any product can state a unit now, not only the ones you count stock for, and hours and days have been added to the list.</li>
                                <li><strong>Attach several documents at once:</strong> An expense or revenue record can hold more than one receipt or document.</li>
                                <li><strong>Use your own reference numbers:</strong> An expense or revenue record can carry the number your business already uses for it. Change it on the record and everything linked to it comes along, including its payments, receipt, returns and any matched bank line.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label enhancement">Enhancements</h4>
                            <ul class="changelog-list">
                                <li><strong>Your dashboard arrangement stays during theme changes:</strong> Changes you are making to the layout are kept when the computers theme switches, and Argo Books asks whether to save them before anything else opens over the page.</li>
                                <li><strong>Tidier dashboard editing:</strong> A widget you are arranging shows one clear outline, every entry in the Add widget window has an icon, and pie chart legends have more room for longer names.</li>
                                <li><strong>Everything you enter counts as a change:</strong> Attaching a receipt, typing a new supplier or customer, changing an invoice's template, and more, all mean the form asks if you want to save before it closes.</li>
                                <li><strong>Bank statements import more smoothly:</strong> Exchange rates are collected up front, behind the same progress bar the spreadsheet import shows, so every row comes in right away. A supplier or customer typed on one line is then offered on all the others.</li>
                                <li><strong>Easier on the eye:</strong> The smallest text in Argo Books is larger. Hints and notes are a more comfortable size.</li>
                                <li><strong>More of Argo Books in your language:</strong> more text now translates, in all 54 languages.</li>
                                <li><strong>A duplicate tells you what it came from:</strong> Duplicating an expense, a revenue record or an invoice opens with a title naming the record it was copied from.</li>
                                <li><strong>A quicker save:</strong> Saving an expense or revenue record no longer briefly shows a waiting screen in most cases.</li>
                                <li><strong>Write invoices without setting up card payments:</strong> Taking payment online is optional, so Create Invoice is ready straight away. Write one, save it as a draft and download it, and connect Stripe or Square later if you ever want customers to pay by card.</li>
                                <li><strong>Search finds what is in your notes:</strong> A reference or tracking number written in the notes on an expense or revenue record now comes up in the search.</li>
                                <li><strong>Invoices are easier to read:</strong> The text on every invoice template is darker, which shows on a dim screen and on paper.</li>
                                <li><strong>A clearer invoice form:</strong> Saving a draft says when a customer or product name is not one of yours, rather than leaving the box empty. When an invoice would go out with no address, phone or email on it, Argo Books points that out with a link to fill them in.</li>
                                <li><strong>Undo a draft invoice:</strong> Creating a draft invoice and deleting an invoice can both be undone. Undoing a delete brings the invoice back along with the income entry it made and any rentals booked against it.</li>
                                <li><strong>Hide the company details reminder:</strong> If you would rather leave your address, phone or email off your invoices, the reminder can be dismissed and stays dismissed for that company.</li>
                                <li><strong>Discounts are checked as you type:</strong> If a discount comes to more than the items on an expense or revenue record, Argo Books tells you while you are entering it, and a total below zero shows in red.</li>
                                <li><strong>A smaller download:</strong> Argo Books is about 10 MB smaller, so it downloads and updates a little faster.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label fix">Fixes</h4>
                            <ul class="changelog-list">
                                <li>An amount sitting exactly halfway between two cents always rounds up now. For example, 13% tax on $48.50 comes to $6.305, which reads as $6.31 instead of $6.30.</li>
                                <li>A quantity ending in a zero on the invoice keeps it, so one entered as 2.50 prints as 2.50 rather than 2.5.</li>
                                <li>The title of a widget's settings panel renders in the light theme.</li>
                                <li>Switching a bank statement row between expense and revenue keeps the right supplier or customer with it.</li>
                                <li>The window opens at a size your screen can give it, whatever screen you last used.</li>
                                <li>Taking back a return or a write-off keeps the reason and note you gave in the version history.</li>
                                <li>The "Back Online" notice appears only when the connection actually dropped.</li>
                                <li>A stock transfer is recorded as completed, since the stock has already moved by the time you enter it.</li>
                                <li>A line item's amount and its remove button stay lined up with the boxes beside them when a message appears on that line.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Version 2.0.19 -->
            <div class="version-card">
                <div class="version-header">
                    <div class="version-info">
                        <span class="version-tag">Version 2.0.19</span>
                        <span class="date-tag">October 4 2026</span>
                    </div>
                    <?= svg_icon('chevron-down', 24, 'dropdown-arrow', null, 'stroke-linecap="round" stroke-linejoin="round"') ?>
                </div>

                <div class="version-content">
                    <div class="changelog">
                        <div class="changelog-section">
                            <h4 class="section-label feature">New Features</h4>
                            <ul class="changelog-list">
                                <li><strong>Automatic backups:</strong> Argo Books can keep dated copies of your company, after every save, once a day or once a week, and before an import. Choose how many to keep and where they go.</li>
                                <li><strong>Bring your books over from QuickBooks:</strong> A new screen tells you exactly which reports to export from QuickBooks Online or Desktop, then takes them all at once, including the zip file QuickBooks gives you. Drop them onto the screen or browse for them.</li>
                                <li><strong>Know which file you need first:</strong> Imports now tell you what to download and where to find it before opening the file picker, so you aren't guessing at a file browser.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label enhancement">Enhancements</h4>
                            <ul class="changelog-list">
                                <li><strong>Dates read the way your computer writes them:</strong> A spreadsheet full of dates like 03/04 is read in your own country's order.</li>
                                <li><strong>More dependable saving:</strong> Cleanup tools like CCleaner can empty the temporary folder Argo Books works in while your company is still open. Argo Books now rebuilds what it needs as it saves.</li>
                                <li><strong>Payroll says who it's for:</strong> The Employees and Pay Runs screens now clearly state that payroll is for Canadian businesses only, so you know who it's for.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label fix">Fixes</h4>
                            <ul class="changelog-list">
                                <li>Refunds cover more cases: a full refund goes through, tax can be refunded on its own, and a part refund on a revenue record returns the tax on just those items.</li>
                                <li>Stock stays right when you edit a revenue record made through an invoice.</li>
                                <li>Invoices brought in unpaid record their revenue, and each repeat of a recurring invoice records its own.</li>
                                <li>Undoing a quote conversion keeps an invoice you've already sent.</li>
                                <li>Undoing a bank match gives the other lines their suggestions back, and Stripe payouts are left out of matching.</li>
                                <li>Exporting a PDF receipt saves the file you attached, rather than a picture of its first page.</li>
                                <li>Importing a PDF bank statement works on the free plan, and a statement the reader can't make sense of says so plainly.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Version 2.0.18 -->
            <div class="version-card">
                <div class="version-header">
                    <div class="version-info">
                        <span class="version-tag">Version 2.0.18</span>
                        <span class="date-tag">September 27 2026</span>
                    </div>
                    <?= svg_icon('chevron-down', 24, 'dropdown-arrow', null, 'stroke-linecap="round" stroke-linejoin="round"') ?>
                </div>

                <div class="version-content">
                    <div class="changelog">
                        <div class="changelog-section">
                            <h4 class="section-label feature">New Features</h4>
                            <ul class="changelog-list">
                                <li><strong>See when a list is filtered:</strong> While a filter is on, the Filter button shows how many are applied, with a button to clear them. If the filters hide every row, the list tells you.</li>
                                <li><strong>Bank statements in any layout:</strong> Bank statements saved as a CSV or Excel file now import even when the column headings aren't in English.</li>
                                <li><strong>Duplicate in one click:</strong> Copy an expense, a revenue record or an invoice. A new one opens already filled in and dated today, so you only change what's different.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label enhancement">Enhancements</h4>
                            <ul class="changelog-list">
                                <li><strong>Opens faster:</strong> Argo Books gets to its main window noticeably sooner after you open it, and Premium users no longer see a brief pause once it appears.</li>
                                <li><strong>Keep working while it saves:</strong> Saving happens in the background, so Argo Books no longer pauses while your company saves.</li>
                                <li><strong>Fits smaller windows:</strong> Argo Books adjusts better when you make the window smaller. Tables scroll sideways instead of squeezing their columns, the sidebar tucks itself away, and windows, charts and labels resize to fit better.</li>
                                <li><strong>Your language from the first screen:</strong> If you use Argo Books in another language, it shows in that language immediately.</li>
                                <li><strong>Remembers your window:</strong> Argo Books reopens at the size and position you left it.</li>
                                <li><strong>Your stock valued the same everywhere:</strong> Inventory value and cost of goods now agree on the dashboard, the Locations page and your reports.</li>
                                <li><strong>Clearer tax figures:</strong> Tax counts only the revenue you've been paid for and takes refunded tax off, so it matches your Tax Summary and Balance Sheet. Tax by category and by product is shared across every line of a revenue record.</li>
                                <li><strong>Top Customers follows your date range:</strong> The dashboard widget shows the period you've picked, like every other widget.</li>
                                <li><strong>Import previews in your currency:</strong> Before bringing in payments from Stripe or the Argo Books API, the total is shown in your company's currency.</li>
                                <li><strong>Security deposits:</strong> A deposit reads "Refund pending" until the card refund clears. When there's no online payment to refund, Argo Books tells you to return the deposit by hand.</li>
                                <li><strong>Payroll filing says what it needs:</strong> Filing your T4s or producing a Record of Employment now marks the fields still to be filled in, rather than leaving the button greyed out while you work out which one it meant.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label fix">Fixes</h4>
                            <ul class="changelog-list">
                                <li>Importing a spreadsheet keeps unpaid revenue records unpaid.</li>
                                <li>Only invoices that are past due with money still owed count as overdue. Drafts and cancelled invoices never do.</li>
                                <li>A rental billed through an invoice shows as paid once that invoice is paid, and returning a rental that was already paid keeps it paid.</li>
                                <li>Returning a rental can't be undone, because a deposit sent back through Stripe or Square can't be taken back.</li>
                                <li>Online refunds can include the invoice's shipping.</li>
                                <li>Marking an expense or revenue record as returned stores what was actually paid for the items.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Version 2.0.17 -->
            <div class="version-card">
                <div class="version-header">
                    <div class="version-info">
                        <span class="version-tag">Version 2.0.17</span>
                        <span class="date-tag">September 23 2026</span>
                    </div>
                    <?= svg_icon('chevron-down', 24, 'dropdown-arrow', null, 'stroke-linecap="round" stroke-linejoin="round"') ?>
                </div>

                <div class="version-content">
                    <div class="changelog">
                        <div class="changelog-section">
                            <h4 class="section-label feature">New Features</h4>
                            <ul class="changelog-list">
                                <li><strong>Quotes:</strong> Price up work before you invoice it. Quotes have their own page and use the same templates as your invoices. Email one and your customer gets a link where they can accept or decline it, with room for a note. Their answer comes back into the app, and an accepted quote becomes a draft invoice in one click.</li>
                                <li><strong>Send your accountant the year in one go:</strong> The main financial statements as PDFs, every transaction as a spreadsheet, and the receipts. Save it all as a zip or email it straight to them. It's in the File menu and on the Reports page.</li>
                                <li><strong>55 currencies instead of 29:</strong> Sri Lanka, Singapore, the UAE, Mexico, Nigeria, New Zealand, South Africa and more.</li>
                                <li><strong>Update easier:</strong> Opening a company saved by a newer version now offers an 'Update Now' button, and reopens that file once the update is done.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label enhancement">Enhancements</h4>
                            <ul class="changelog-list">
                                <li><strong>Your company logo looks the same everywhere:</strong> The welcome screen, the sidebar, the File menu and the switcher all show the same tile, and a company without a logo gets two initials the way customers and suppliers already do.</li>
                                <li><strong>A clearer 'Switch Company' panel:</strong> Better organised and easier to find your way around.</li>
                                <li><strong>More keyboard shortcuts:</strong> Ctrl+Z and Ctrl+Y for undo and redo, Ctrl+F to jump into the page's search box, and Ctrl+N to add a new item on whichever page you are on.</li>
                                <li><strong>Sorting on more pages:</strong> Receipts, Returns and Lost &amp; Damaged sort by any column, the same as every other list.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label fix">Fixes</h4>
                            <ul class="changelog-list">
                                <li>Changing your logo leaves sent documents alone: A new logo applies to new and unsent invoices and quotes. Anything you have already sent keeps the logo your customer received.</li>
                                <li>A product made with "create one" button in the Add Item form on the Stock Levels page is stock-tracked straight away, so it appears in the list and gets selected.</li>
                                <li>Closing an invoice you have not edited no longer asks whether to discard changes.</li>
                                <li>Closing the app while the app is already closing is ignored.</li>
                                <li>The File menu always shows its labels.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Version 2.0.16 -->
            <div class="version-card">
                <div class="version-header">
                    <div class="version-info">
                        <span class="version-tag">Version 2.0.16</span>
                        <span class="date-tag">September 16 2026</span>
                    </div>
                    <?= svg_icon('chevron-down', 24, 'dropdown-arrow', null, 'stroke-linecap="round" stroke-linejoin="round"') ?>
                </div>

                <div class="version-content">
                    <div class="changelog">
                        <div class="changelog-section">
                            <h4 class="section-label feature">New Features</h4>
                            <ul class="changelog-list">
                                <li><strong>Your stock counts as stock, not spending:</strong> Buying stock for a product you track adds to your inventory, and its cost comes off your profit on the day it sells. A month where you restocked heavily no longer looks like a loss, and your Income Statement now shows Cost of Goods Sold and Gross Profit.</li>
                                <li><strong>Book rentals ahead:</strong> A rental that starts later is saved as a reservation and leaves the units on your shelf until you check it out. The same units can't be promised twice for dates that overlap, and you can cancel a reservation in one click.</li>
                                <li><strong>Give back as much of a deposit as you choose:</strong> When a rental comes back, enter how much of the security deposit to return. Whatever you keep is recorded as revenue. If the customer paid the rental invoice online, the refund opens with that amount already filled in, ready to send back through Stripe or Square.</li>
                                <li><strong>Charge for late returns and damage:</strong> Add an extra charge on the return, with a note saying what it is for, and it is added to what the rental comes to.</li>
                                <li><strong>Stock in more than one place:</strong> Move stock between a shop and a storage unit right from Stock Levels page, and choose the location on an expense or revenue record when a product is stocked in more than one.</li>
                                <li><strong>Stock by weight and volume:</strong> Choose the unit a product is stocked in, such as kilograms, litres or boxes, and keep part units like 2.5 kg.</li>
                                <li><strong>Add a category, customer or supplier as you type:</strong> Type a name that isn't on the list yet and Argo Books creates it when you save, so you don't have to stop and set it up first.</li>
                                <li><strong>Provinces, states and counties from a list:</strong> Thirteen countries now pick their region from a list, each with its flag, and the label matches the country.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label enhancement">Enhancements</h4>
                            <ul class="changelog-list">
                                <li><strong>Search by ID:</strong> Typing 20 finds PRD-020, on the products, customers and suppliers pages.</li>
                                <li><strong>Know about the payment portal up front:</strong> Creating an invoice from the rentals page tells you right away when the payment portal isn't set up yet, instead of at the moment you try to send.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label fix">Fixes</h4>
                            <ul class="changelog-list">
                                <li>Editing or deleting an expense or revenue record returns exactly the stock it moved.</li>
                                <li>Revenue and expenses brought in from Stripe or the Argo Books API now move stock too.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Version 2.0.15 -->
            <div class="version-card">
                <div class="version-header">
                    <div class="version-info">
                        <span class="version-tag">Version 2.0.15</span>
                        <span class="date-tag">September 12 2026</span>
                    </div>
                    <?= svg_icon('chevron-down', 24, 'dropdown-arrow', null, 'stroke-linecap="round" stroke-linejoin="round"') ?>
                </div>

                <div class="version-content">
                    <div class="changelog">
                        <div class="changelog-section">
                            <h4 class="section-label feature">New Features</h4>
                            <ul class="changelog-list">
                                <li><strong>Argo Books for Mac:</strong> Download Argo Books on any Mac, Apple silicon or Intel. With Premium, you can open your company file with Touch ID.</li>
                                <li><strong>Add items as you go:</strong> When you record an expense or revenue, type a new item or category right on the line and Argo Books creates it when you save. No more stopping to set up products first.</li>
                                <li><strong>Export a Record of Employment:</strong> Create the ROE file itself, ready to upload to Service Canada.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label enhancement">Enhancements</h4>
                            <ul class="changelog-list">
                                <li><strong>An easier start:</strong> For new users, the first screen now puts Create New Company up front, with the sample company right below it.</li>
                                <li><strong>Choose the currency on scanned receipts:</strong> When you review a scanned receipt, you can see the currency and change it before saving.</li>
                                <li><strong>Last name is optional:</strong> You can now add a customer with only a first name.</li>
                                <li><strong>Categories to start with:</strong> A new company starts with categories for its industry.</li>
                                <li><strong>A helping hand in Analytics:</strong> An empty Analytics page points you to adding your first expense.</li>
                                <li><strong>Argo Books speaks your language from the start:</strong> A new install opens in your computer's language when we have that translation.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label fix">Fixes</h4>
                            <ul class="changelog-list">
                                <li>A yearly schedule that starts on February 29 now stays on the 29th in leap years.</li>
                                <li>Exporting a PDF receipt saves the original PDF, with every page.</li>
                                <li>Two scanned receipts with the same file name each show their own preview.</li>
                                <li>Changing the return date on a rental updates what it costs.</li>
                                <li>A purchase order that arrived in part can now be received the rest of the way.</li>
                                <li>Undoing a bank match puts the suggestions on the other lines straight back.</li>
                                <li>Editing a recurring schedule's start date moves its next date to match.</li>
                                <li>Resuming a paused recurring schedule picks up from today.</li>
                                <li>Extending a finished recurring schedule starts it again.</li>
                                <li>A refunded invoice no longer shows as overdue.</li>
                                <li>Spreadsheets with day-first dates, like UK dates, import correctly.</li>
                                <li>The archive button on the employee list is no longer cut off.</li>
                                <li>Archiving now has its own icon.</li>
                                <li>The update window shows the Argo Books logo.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Version 2.0.14 -->
            <div class="version-card">
                <div class="version-header">
                    <div class="version-info">
                        <span class="version-tag">Version 2.0.14</span>
                        <span class="date-tag">September 5 2026</span>
                    </div>
                    <?= svg_icon('chevron-down', 24, 'dropdown-arrow', null, 'stroke-linecap="round" stroke-linejoin="round"') ?>
                </div>

                <div class="version-content">
                    <div class="changelog">
                        <div class="changelog-section">
                            <h4 class="section-label feature">New Features</h4>
                            <ul class="changelog-list">
                                <li><strong>Recurring expenses and revenue</strong> Set up rent, subscriptions, insurance or a monthly retainer once and Argo Books enters it for you every time it comes round. You stay in charge: each entry arrives marked for review, and you can skip a single month, pause a schedule, or stop it altogether.</li>
                                <li><strong>Photos straight from your iPhone:</strong> Receipt photos taken on an iPhone (HEIC format) now work exactly like any other picture, with no converting or exporting first.</li>
                                <li><strong>Open a company by double-clicking it:</strong> Double-click an Argo Books file and it opens in the app, the way you would expect.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label enhancement">Enhancements</h4>
                            <ul class="changelog-list">
                                <li><strong>A smaller download:</strong> The installer is about 20 MB smaller, and takes up 100 MB less on your computer. It also makes setting up Argo Books quicker.</li>
                                <li><strong>Switching currency is much faster:</strong> Changing the currency you work in is faster, even on a slower connection.</li>
                                <li><strong>Move a receipt to the other side of the books:</strong> Filed a receipt as an expense when it was really revenue? Switch it without starting again.</li>
                                <li><strong>Pay stubs and receipts open without a connection:</strong> Opening a PDF inside Argo Books no longer needs the internet.</li>
                                <li><strong>A smoother payment portal email:</strong> Setting and changing the email address for your payment portal is quicker and smoother. And if you used an email for a payment portal in another company, you can use it in a new one: confirm it once and it moves across.</li>
                                <li><strong>"Email me when a customer pays" has moved:</strong> It now sits on the Payment Portal tab in Settings, beside the other emails sent on your behalf, rather than under Notifications.</li>
                                <li><strong>Easier menus:</strong> Click anywhere on a section heading in the sidebar to open or close it, instead of aiming for the small arrow.</li>
                                <li><strong>Finding your way out of the sample company:</strong> The demo company now makes it clear you are looking at example figures, and suggests creating your own company.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Version 2.0.13 -->
            <div class="version-card">
                <div class="version-header">
                    <div class="version-info">
                        <span class="version-tag">Version 2.0.13</span>
                        <span class="date-tag">August 25 2026</span>
                    </div>
                    <?= svg_icon('chevron-down', 24, 'dropdown-arrow', null, 'stroke-linecap="round" stroke-linejoin="round"') ?>
                </div>

                <div class="version-content">
                    <div class="changelog">
                        <div class="changelog-section">
                            <h4 class="section-label feature">New Features</h4>
                            <ul class="changelog-list">
                                <li><strong>Connect other apps to your books:</strong> Other software can now send customers, suppliers, invoices and expenses straight into Argo Books. Nothing reaches your books until you have seen it: everything arrives as a list of suggestions you look over and accept, and a single undo reverses a whole import if you change your mind. Argo Books matches customers and suppliers you already have, so the same person does not turn up twice. Switch it on under Settings, Integrations, where you can give each app its own key and take it back whenever you like.</li>
                                <li><strong>Full screen with F11:</strong> Press F11 to fill the whole screen with Argo Books and put everything else out of sight. F11 or Escape brings the window back.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label enhancement">Enhancements</h4>
                            <ul class="changelog-list">
                                <li><strong>See what a sync is doing:</strong> A sync now tells you what it's working on while it runs, instead of leaving you watching a spinner.</li>
                                <li><strong>Charts open the way most people want them:</strong> Charts now start in the area style rather than the bar style.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Version 2.0.12 -->
            <div class="version-card">
                <div class="version-header">
                    <div class="version-info">
                        <span class="version-tag">Version 2.0.12</span>
                        <span class="date-tag">August 18 2026</span>
                    </div>
                    <?= svg_icon('chevron-down', 24, 'dropdown-arrow', null, 'stroke-linecap="round" stroke-linejoin="round"') ?>
                </div>

                <div class="version-content">
                    <div class="changelog">
                        <div class="changelog-section">
                            <h4 class="section-label feature">New Features</h4>
                            <ul class="changelog-list">
                                <li><strong>Payroll for Canadian businesses:</strong> Pay your staff without a separate payroll service. Argo Books works out CPP, EI and income tax using the CRA's own figures, for every province and territory, then produces pay stubs for your employees. At year end it prepares your T4 slips and the file the CRA needs, plus RL-1 slips if you have Quebec staff. When someone leaves, it gathers the figures for their Record of Employment.</li>
                                <li><strong>Automatic payment reminders:</strong> Argo Books can now chase overdue invoices for you, emailing the customer a payment link 3, 7 and 14 days after the due date and stopping as soon as they pay. The reminders are sent by our servers, so they keep going even when Argo Books is closed. Turn it on in the Payment Portal settings; only invoices that fall due after you switch it on are chased.</li>
                                <li><strong>Know the moment you get paid:</strong> Choose to be emailed whenever a customer pays an invoice online, so you find out without having the app open.</li>
                                <li><strong>Send an invoice again:</strong> Resend any invoice straight from the invoice list, for the customer who says it never arrived.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label enhancement">Enhancements</h4>
                            <ul class="changelog-list">
                                <li><strong>Payments live on the invoice:</strong> Record a cash or cheque payment on the invoice it belongs to, and edit or remove it from the same place. No more hopping to a separate page and picking the invoice back out of a list.</li>
                                <li><strong>A menu that follows the money:</strong> The sidebar is now split into Expenses and Revenue, so suppliers sit alongside what you buy and customers alongside what you sell.</li>
                                <li><strong>Spreadsheet exports carry more:</strong> Every row now names the supplier or customer name instead of only showing an ID. Invoices bring their line items with them, amounts carry their quantity and currency, and there are new sheets for your employees and your pay runs.</li>
                                <li><strong>Loading screen for exports</strong> A loading screen now appears while a spreadsheet is being exported, instead of freezing.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label fix">Fixes</h4>
                            <ul class="changelog-list">
                                <li><strong>Timestamps show the local time</strong> Some timestamps were showing UTC instead of the local time.</li>
                                <li><strong>Invoices show partial payments</strong> If an invoice was published on the payment portal, then marked as partially payed, the invoice now updates and shows the new amount.</li>
                                <li><strong>Rendering issue</strong> Fixed a rendering issue that could sometimes appear when opening a search box during the tutorial.</li>
                                <li>The usual round of polish and performance work across the app.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Version 2.0.11 -->
            <div class="version-card">
                <div class="version-header">
                    <div class="version-info">
                        <span class="version-tag">Version 2.0.11</span>
                        <span class="date-tag">July 27 2026</span>
                    </div>
                    <?= svg_icon('chevron-down', 24, 'dropdown-arrow', null, 'stroke-linecap="round" stroke-linejoin="round"') ?>
                </div>

                <div class="version-content">
                    <div class="changelog">
                        <div class="changelog-section">
                            <h4 class="section-label feature">New Features</h4>
                            <ul class="changelog-list">
                                <li><strong>Password recovery:</strong> If you forget the password to a company file, our support team can now unlock it for you. Until now a forgotten password meant the file stayed closed for good. Your password itself is still private and cannot be read by anyone, including us.</li>
                                <li><strong>Stripe integration:</strong> Connect your Stripe account and bring your payments straight into Argo Books. Sales, tax, discounts, processing fees, and refunds all come across. Argo Books also remembers your Stripe payouts, so when you later import your bank statement it skips the matching deposit instead of counting that income twice.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label enhancement">Enhancements</h4>
                            <ul class="changelog-list">
                                <li><strong>Much faster startup:</strong> Argo Books opens around 40% faster on Windows, and a loading screen now appears right away so you can see it starting.</li>
                                <li><strong>Setup starts with a receipt scan:</strong> The getting-started guide now begins by scanning a sample receipt, so you can see what Argo Books does within seconds of opening it for the first time.</li>
                                <li><strong>Better with long receipts:</strong> Receipt scanning now handles longer, more detailed receipts with many line items.</li>
                                <li><strong>Clearer settings layout:</strong> Settings tabs have moved to the side, so all the sections are visible at once.</li>
                                <li><strong>Text in dark theme</strong> The text in dark theme is now white instead of gray, improving contrast and making it easier to read.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label fix">Fixes</h4>
                            <ul class="changelog-list">
                                <li><strong>Multiple company workflows:</strong> Working in several company files side by side in different instances of the app is smoother.</li>
                                <li>The usual round of polish and performance work across the app.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Version 2.0.10 -->
            <div class="version-card">
                <div class="version-header">
                    <div class="version-info">
                        <span class="version-tag">Version 2.0.10</span>
                        <span class="date-tag">July 6 2026</span>
                    </div>
                    <?= svg_icon('chevron-down', 24, 'dropdown-arrow', null, 'stroke-linecap="round" stroke-linejoin="round"') ?>
                </div>

                <div class="version-content">
                    <div class="changelog">
                        <div class="changelog-section">
                            <h4 class="section-label feature">New Features</h4>
                            <ul class="changelog-list">
                                <li><strong>Redesigned invoice editor:</strong> Build invoices right on the invoice itself, so what you see on screen is exactly what your customer receives. Click any part of the invoice to edit line items, dates, or notes, and pick products and services from a dropdown as you type. No more filling out a separate form and hoping the layout looks right.</li>
                                <li><strong>Recurring invoices:</strong> Set any invoice to repeat on a schedule you choose. Perfect for subscriptions, rent, and any regular income.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label enhancement">Enhancements</h4>
                            <ul class="changelog-list">
                                <li><strong>Multi-currency precision:</strong> Amounts stay accurate to the cent across every currency, so your totals, charts, and summary cards always agree.</li>
                                <li><strong>Smoother data imports:</strong> Importing from spreadsheets, bank statements, and receipts is more reliable, including unusual date and currency formats.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label fix">Fixes &amp; Improvements</h4>
                            <p class="changelog-intro">This release also brings a large round of fixes, performance gains, and general refinements throughout the app. Plenty of small polish to keep everything running smoothly and reliably.</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Version 2.0.9 -->
            <div class="version-card">
                <div class="version-header">
                    <div class="version-info">
                        <span class="version-tag">Version 2.0.9</span>
                        <span class="date-tag">June 29 2026</span>
                    </div>
                    <?= svg_icon('chevron-down', 24, 'dropdown-arrow', null, 'stroke-linecap="round" stroke-linejoin="round"') ?>
                </div>

                <div class="version-content">
                    <div class="changelog">
                        <div class="changelog-section">
                            <h4 class="section-label feature">New Features</h4>
                            <ul class="changelog-list">
                                <li><strong>Bank statement import:</strong> Import a bank statement and Argo Books turns each line into a categorized expense or revenue, filling in the product, category, and supplier or customer for you. A quick way to catch up on your books or stay on top of them each month, with no bank login or connection required.</li>
                                <li><strong>Sales by Product analytics:</strong> A new Sales by Product tab and report on the Analytics page shows exactly which products bring in the most revenue.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label enhancement">Enhancements</h4>
                            <ul class="changelog-list">
                                <li><strong>Smarter spreadsheet imports:</strong> The spreadsheet importer is now better at reading unusual spreadsheet layouts and matching entries to your existing data.</li>
                                <li><strong>Quick "Create one":</strong> Add a new category, supplier, customer, or product right from the dropdown you're filling in, without leaving the form.</li>
                                <li><strong>Multi-currency spreadsheet import:</strong> Spreadsheet import now support spreadsheets that use multiple difference currencies.</li>
                                <li><strong>Smoother performance:</strong> The interface stays responsive in more situations. Opening companies is now around 5 times faster.</li>
                                <li><strong>Clearer offline messages:</strong> When a feature needs the internet, you'll see one consistent message across the app.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label fix">Fixes</h4>
                            <ul class="changelog-list">
                                <li><strong>More reliable receipt scanning:</strong> Longer, more detailed receipts now scan more reliably.</li>
                                <li><strong>Readable tooltips in light mode:</strong> Tooltip text now displays clearly against light backgrounds.</li>
                                <li><strong>Clearer save messages:</strong> If your save location isn't available, Argo Books now shows a helpful message explaining what to do.</li>
                                <li>Various stability improvements, and additional fixes.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Version 2.0.8 -->
            <div class="version-card">
                <div class="version-header">
                    <div class="version-info">
                        <span class="version-tag">Version 2.0.8</span>
                        <span class="date-tag">June 4 2026</span>
                    </div>
                    <?= svg_icon('chevron-down', 24, 'dropdown-arrow', null, 'stroke-linecap="round" stroke-linejoin="round"') ?>
                </div>

                <div class="version-content">
                    <div class="changelog">
                        <div class="changelog-section">
                            <h4 class="section-label feature">New Features</h4>
                            <ul class="changelog-list">
                                <li><strong>Bank statement matching:</strong> Import a bank statement and Argo Books automatically matches each line against your recorded expenses and revenue, so you can spot anything missing or doubled up in minutes instead of checking line by line. Includes a month calendar view of your matched activity.</li>
                                <li><strong>Email purchase orders to suppliers:</strong> Send a purchase order straight to your supplier as a PDF without leaving Argo Books, and save their email for next time.</li>
                                <li><strong>Inventory on the Balance Sheet:</strong> Your inventory value now appears as a current asset, giving a more complete picture of what your business owns.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label enhancement">Enhancements</h4>
                            <ul class="changelog-list">
                                <li><strong>Better receipt scanning:</strong> WebP images are now supported, and drag-and-drop is smoother.</li>
                                <li><strong>Smoother first-time setup:</strong> The setup checklist now highlights each step as you go, and the app tour is shorter and clearer.</li>
                                <li><strong>Currency check:</strong> When creating a company, Argo Books gives you a heads-up if the selected currency doesn't match your country.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label fix">Fixes</h4>
                            <ul class="changelog-list">
                                <li><strong>Accurate unsaved-changes indicator:</strong> Undoing back to your last save now clears the unsaved-changes marker in the title bar.</li>
                                <li><strong>Steadier receipt viewer:</strong> The receipt panel keeps its size in fullscreen mode.</li>
                                <li>Various bug fixes and stability improvements.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Version 2.0.7 -->
            <div class="version-card">
                <div class="version-header">
                    <div class="version-info">
                        <span class="version-tag">Version 2.0.7</span>
                        <span class="date-tag">May 22 2026</span>
                    </div>
                    <?= svg_icon('chevron-down', 24, 'dropdown-arrow', null, 'stroke-linecap="round" stroke-linejoin="round"') ?>
                </div>

                <div class="version-content">
                    <div class="changelog">
                        <div class="changelog-section">
                            <h4 class="section-label feature">New Features</h4>
                            <ul class="changelog-list">
                                <li><strong>Invoice refunds:</strong> Refund a portal payment without leaving Argo Books. Pick which line items or amount to refund and click send.</li>
                                <li><strong>Send invoices in any currency:</strong> Bill customers in the currency that works for them, no matter where they're based.</li>
                                <li><strong>Refund analytics:</strong> A new Refunds tab in the analytics page shows your refund rate, top reasons, and trends over time.</li>
                                <li><strong>Customer &amp; supplier avatars:</strong> Add a profile picture to any customer or supplier.</li>
                                <li><strong>Rental availability calendar:</strong> Each rental item now has a calendar view of free and booked counts, plus a quick "next available" answer for any quantity you need.</li>
                                <li><strong>Forecast scenarios:</strong> Forecasts now show Conservative, Baseline, and Optimistic ranges instead of a single line, so you can see the uncertainty around future projections.</li>
                                <li><strong>Change payment portal email:</strong> Change the email on your account with secure two-step verification. Completed changes can be reverted from a link in your email for 30 days if something goes wrong.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label enhancement">Enhancements</h4>
                            <ul class="changelog-list">
                                <li><strong>Faster startup:</strong> Company data and settings now load in parallel, so the app opens noticeably faster.</li>
                                <li><strong>Processing fee explainer:</strong> Processing fee details are now tucked into an info popup, keeping the invoice screen cleaner.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label fix">Fixes</h4>
                            <ul class="changelog-list">
                                <li><strong>Receipt list updates instantly:</strong> Newly scanned receipts now appear on the receipts page right away.</li>
                                <li><strong>Local time on timestamps:</strong> Some timestamps were showing in UTC instead of your local time; they now display correctly.</li>
                                <li>Various bug fixes and stability improvements.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Version 2.0.6 -->
            <div class="version-card">
                <div class="version-header">
                    <div class="version-info">
                        <span class="version-tag">Version 2.0.6</span>
                        <span class="date-tag">April 15 2026</span>
                    </div>
                    <?= svg_icon('chevron-down', 24, 'dropdown-arrow', null, 'stroke-linecap="round" stroke-linejoin="round"') ?>
                </div>

                <div class="version-content">
                    <div class="changelog">
                        <div class="changelog-section">
                            <h4 class="section-label feature">New Features</h4>
                            <ul class="changelog-list">
                                <li><strong>Customizable dashboard:</strong> The dashboard now has an Edit button that lets you fully customize the layout. Add, remove, resize, and rearrange widgets to highlight what matters most to your business. Everything works the same by default; customization is there when you want it.</li>
                                <li><strong>Bulk receipt scanning:</strong> Scan multiple receipts at once. Drop or select a batch of files, watch them process in real time, then review and approve them all in a carousel view.</li>
                                <li><strong>PDF receipt scanning:</strong> You can now scan PDF receipts in addition to images.</li>
                                <li><strong>Password strength meter:</strong> A strength indicator now appears when setting or changing your password.</li>
                                <li><strong>Duplicate customer warning:</strong> You'll now see a warning when creating a customer that already exists.</li>
                                <li><strong>Deletion protection:</strong> Records that are referenced by other data (like a customer linked to invoices) can no longer be deleted.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label enhancement">Enhancements</h4>
                            <ul class="changelog-list">
                                <li><strong>Improved search:</strong> The header search bar now searches across all your data, not just quick actions.</li>
                                <li><strong>Faster performance:</strong> Numerous speed and memory optimizations throughout the app, especially on pages with large datasets. Invoices and PDFs also render much faster.</li>
                                <li><strong>Automatic inventory adjustments:</strong> Inventory now adjusts automatically when you record expenses or revenue, so stock levels stay in sync without manual updates.</li>
                                <li><strong>Quick entity creation:</strong> Creating new items like customers or products now opens on top of your current page instead of navigating away.</li>
                                <li><strong>Phone number validation:</strong> Phone numbers are now validated before saving to help catch typos.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label fix">Fixes</h4>
                            <ul class="changelog-list">
                                <li>Various bug fixes and stability improvements.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Version 2.0.5 -->
            <div class="version-card">
                <div class="version-header">
                    <div class="version-info">
                        <span class="version-tag">Version 2.0.5</span>
                        <span class="date-tag">April 2 2026</span>
                    </div>
                    <?= svg_icon('chevron-down', 24, 'dropdown-arrow', null, 'stroke-linecap="round" stroke-linejoin="round"') ?>
                </div>

                <div class="version-content">
                    <div class="changelog">
                        <div class="changelog-section">
                            <h4 class="section-label feature">New Features</h4>
                            <ul class="changelog-list">
                                <li><strong>AI receipt scanning for everyone:</strong> AI-powered receipt scanning is now available in the free plan with a <?= (int) $pricing['free_receipt_scan_monthly_limit'] ?> receipt per month usage limit.</li>
                                <li><strong>Company name in payment portal:</strong> Directly control which business name your customers see in the payment portal. There is now a dedicated control for this in the settings.</li>
                                <li><strong>Export world map to Excel:</strong> The world map on the Analytics page can now be exported to Excel.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label enhancement">Enhancements</h4>
                            <ul class="changelog-list">
                                <li><strong>More accurate receipt scanning:</strong> The AI receipt scanner is now significantly better at reading receipts, especially ones with complex layouts.</li>
                                <li><strong>Receipt total mismatch warning:</strong> You'll now see a warning if the scanned line items don't add up to the receipt total, so you can catch errors before saving.</li>
                                <li><strong>Fullscreen receipt viewer:</strong> Toggle fullscreen when reviewing scanned receipts for a better view of the details.</li>
                                <li><strong>Faster currency switching:</strong> Exchange rates are now preloaded in bulk, so changing your default currency is noticeably faster.</li>
                                <li><strong>Faster charts:</strong> The charts now load significantly faster and are more responsive.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label fix">Fixes</h4>
                            <ul class="changelog-list">
                                <li>Fixed world map saving as a blank image when using "Save as Image".</li>
                                <li>Fixed invoice line item totals not rounding correctly in some cases.</li>
                                <li>Fixed small visual inconsistencies throughout the app</li>
                                <li>Various bug fixes and stability improvements.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Version 2.0.4 -->
            <div class="version-card">
                <div class="version-header">
                    <div class="version-info">
                        <span class="version-tag">Version 2.0.4</span>
                        <span class="date-tag">March 26 2026</span>
                    </div>
                    <?= svg_icon('chevron-down', 24, 'dropdown-arrow', null, 'stroke-linecap="round" stroke-linejoin="round"') ?>
                </div>

                <div class="version-content">
                    <div class="changelog">
                        <div class="changelog-section">
                            <h4 class="section-label feature">New Features</h4>
                            <ul class="changelog-list">
                                <li><strong>Invoice template management:</strong> Browse and manage your invoice templates in a new view with thumbnail previews.</li>
                                <li><strong>Multi-currency accounting reports:</strong> Accounting reports now support multiple currencies.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label enhancement">Enhancements</h4>
                            <ul class="changelog-list">
                                <li><strong>Undo/redo for invoice templates:</strong> Undo and redo changes when editing invoice templates.</li>
                                <li><strong>Localized tax labels:</strong> Tax labels now automatically match your company's country.</li>
                                <li><strong>Improved offline experience:</strong> Better detection and messaging when working offline, with a pending transaction queue so nothing is lost.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label fix">Fixes</h4>
                            <ul class="changelog-list">
                                <li>Fixed pagination arrows not updating correctly.</li>
                                <li>Various bug fixes and stability improvements.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Version 2.0.3 -->
            <div class="version-card">
                <div class="version-header">
                    <div class="version-info">
                        <span class="version-tag">Version 2.0.3</span>
                        <span class="date-tag">March 15 2026</span>
                    </div>
                    <?= svg_icon('chevron-down', 24, 'dropdown-arrow', null, 'stroke-linecap="round" stroke-linejoin="round"') ?>
                </div>

                <div class="version-content">
                    <div class="changelog">
                        <div class="changelog-section">
                            <h4 class="section-label enhancement">Enhancements</h4>
                            <ul class="changelog-list">
                                <li><strong>Security improvements:</strong> Strengthened security across the application, including password protection for the payment portal settings.</li>
                                <li><strong>Smarter receipt scanning:</strong> AI category suggestions are now more accurate and specific.</li>
                                <li><strong>Google Sheets export:</strong> Added a cancel button during export.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label fix">Fixes</h4>
                            <ul class="changelog-list">
                                <li>Fixed an issue with API services not working.</li>
                                <li>Fixed receipt scanner layout and input issues.</li>
                                <li>Various bug fixes and stability improvements.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Version 2.0.2 -->
            <div class="version-card">
                <div class="version-header">
                    <div class="version-info">
                        <span class="version-tag">Version 2.0.2</span>
                        <span class="date-tag">March 10 2026</span>
                    </div>
                    <?= svg_icon('chevron-down', 24, 'dropdown-arrow', null, 'stroke-linecap="round" stroke-linejoin="round"') ?>
                </div>

                <div class="version-content">
                    <div class="changelog">
                        <div class="changelog-section">
                            <h4 class="section-label feature">New Features</h4>
                            <ul class="changelog-list">
                                <li><strong>AI spreadsheet import:</strong> Import spreadsheets in any format and let AI automatically detect the data type and map your columns, so you can bring in your data without reformatting.</li>
                                <li><strong>Accounting reports:</strong> Generate professional accounting reports including Income Statement, Balance Sheet, Cash Flow Statement, General Ledger, AR Aging, and Tax Summary, all with localized tax terminology for your country.</li>
                                <li><strong>Multi-page reports:</strong> Create reports that span multiple pages. All pages display on the canvas at once, and tables that overflow automatically continue onto the next page.</li>
                                <li><strong>Company details on reports:</strong> Reports can now display your company logo, name, address, phone, and email in a header. Enabled by default on accounting templates.</li>
                                <li><strong>Auto-create revenue from invoices:</strong> Sending an invoice now automatically creates a matching revenue entry, so your dashboard and reports stay in sync without manual data entry.</li>
                                <li><strong>Tax analytics:</strong> A new Taxes tab on the Analytics page with charts for tax collected vs. paid, net tax liability, tax rate distribution, and breakdowns by category and product.</li>
                                <li><strong>Fullscreen charts:</strong> A new button in the top-right corner of charts lets you open them in fullscreen for easier viewing and detailed analysis.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label enhancement">Enhancements</h4>
                            <ul class="changelog-list">
                                <li><strong>Faster tables:</strong> Tables now use virtualization so only visible rows are rendered, resulting in noticeably faster page loads and lower memory usage.</li>
                                <li><strong>Date range label:</strong> The Dashboard and Analytics pages now display the active date span, and "All Time" starts from your earliest transaction instead of a fixed date.</li>
                                <li><strong>Sidebar remembers state:</strong> Sidebar sections stay expanded or collapsed between sessions.</li>
                                <li><strong>Improved version history:</strong> History entries are now nested and show exactly which fields changed.</li>
                                <li><strong>Interactive column resizing:</strong> Adjust column widths directly in the report designer by dragging column edges.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label fix">Fixes</h4>
                            <ul class="changelog-list">
                                <li>Several bug fixes for improved stability.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Version 2.0.1 -->
            <div class="version-card">
                <div class="version-header">
                    <div class="version-info">
                        <span class="version-tag">Version 2.0.1</span>
                        <span class="date-tag">February 2026</span>
                    </div>
                    <?= svg_icon('chevron-down', 24, 'dropdown-arrow', null, 'stroke-linecap="round" stroke-linejoin="round"') ?>
                </div>

                <div class="version-content">
                    <div class="changelog">
                        <div class="changelog-section">
                            <h4 class="section-label feature">New Features</h4>
                            <ul class="changelog-list">
                                <li><strong>Backup &amp; restore:</strong> Create <code>.argobk</code> backup files of your company data, and restore from them at any time.</li>
                                <li><strong>Version history &amp; audit trail:</strong> Every change to your data is now recorded with timestamps and details. Browse, search, and undo/redo past changes from the new version history panel.</li>
                                <li><strong>New invoice template:</strong> A new modern invoice featuring decorative wave accents.</li>
                                <li><strong>Multi-item rentals:</strong> Rent multiple items in a single transaction, each with its own rate, quantity, and security deposit.</li>
                                <li><strong>Generate invoices from rentals:</strong> Create invoices directly from rental records with all fields auto-populated.</li>
                                <li><strong>Online invoice payments:</strong> Connect your Stripe, PayPal, or Square account and let your customers view and pay invoices online through a payment portal.</li>
                                <li><strong>Receipt grid/table toggle:</strong> Switch between grid and table views on the Receipts page for flexible data browsing.</li>
                                <li><strong>Default product price:</strong> Set a default price for products so new entries start with a pre-filled amount.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label enhancement">Enhancements</h4>
                            <ul class="changelog-list">
                                <li><strong>Rental payment tracking:</strong> Track paid status and view linked invoices directly from the rentals table.</li>
                                <li><strong>Improved responsiveness:</strong> The interface now adapts more smoothly across different screen sizes.</li>
                                <li><strong>Invoice template color controls:</strong> Added per-template color settings.</li>
                                <li><strong>Improved undo/redo:</strong> Rapid property changes are combined into single entries.</li>
                                <li><strong>Receipt scanner zoom &amp; pan:</strong> Added zoom and pan controls to the receipt scanner preview for easier reviewing.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label fix">Fixes</h4>
                            <ul class="changelog-list">
                                <li>Several bug fixes for improved stability.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Version 2.0.0 -->
            <div class="version-card">
                <div class="version-header">
                    <div class="version-info">
                        <span class="version-tag">Version 2.0.0</span>
                        <span class="date-tag">January 2026</span>
                    </div>
                    <?= svg_icon('chevron-down', 24, 'dropdown-arrow', null, 'stroke-linecap="round" stroke-linejoin="round"') ?>
                </div>

                <div class="version-content">
                    <div class="release-post">
                        <p class="intro">
                            We're excited to announce Argo Books 2.0: a complete rebuild from the ground up. This isn't just an update; it's an entirely new application built with modern technology to give you more power, more flexibility, and a dramatically better experience.
                        </p>

                        <h3>A New Foundation: Cross-Platform and Modern</h3>
                        <p>
                            We've rebuilt Argo Books using Avalonia UI and .NET 10, replacing the old Windows-only WinForms architecture. This means you can now run Argo Books natively on <strong>Windows, macOS, and Linux</strong>. The interface has been completely redesigned with a fresh, modern look that's more intuitive and responsive than ever before.
                        </p>

                        <h3>AI-Powered Receipt Scanning</h3>
                        <p>
                            Say goodbye to manual data entry. Take a photo of any receipt with your phone or upload an image from your computer, and our AI automatically extracts the vendor, date, amount, and individual line items with 99.9% accuracy. It's the fastest way to log expenses and keep your books up to date.
                        </p>

                        <h3>Predictive Analytics</h3>
                        <p>
                            Argo Books now examines your historical business data to forecast future revenue patterns and identify seasonal trends. See where your business is heading, not just where it's been. This helps you make smarter decisions about inventory, staffing, and cash flow planning.
                        </p>

                        <h3>Inventory Management</h3>
                        <p>
                            Track your stock levels in real time with the new inventory management system. Set reorder points to get alerts when stock runs low, monitor product movement, and maintain complete visibility over your entire inventory. No more spreadsheets or guesswork.
                        </p>

                        <h3>Rental Management</h3>
                        <p>
                            For businesses that rent equipment or products, we've added a dedicated rental management module. Track availability, manage bookings, and handle the logistics of your rental operations all in one place.
                        </p>

                        <h3>Customer Management</h3>
                        <p>
                            Build stronger relationships with your customers by keeping track of their purchase history, preferences, and contact information. Use this data to provide better service and identify your most valuable customers.
                        </p>

                        <h3>Professional Invoicing</h3>
                        <p>
                            Create professional invoices with customizable templates that match your brand. Set payment terms, track invoice status, and keep all your billing organized in one place.
                        </p>
                    </div>
                </div>
            </div>

            <!-- Version 1.0.7 -->
            <div class="version-card">
                <div class="version-header">
                    <div class="version-info">
                        <span class="version-tag">Version 1.0.7</span>
                        <span class="date-tag">August 29 2025</span>
                    </div>
                    <?= svg_icon('chevron-down', 24, 'dropdown-arrow', null, 'stroke-linecap="round" stroke-linejoin="round"') ?>
                </div>

                <div class="version-content">
                    <div class="changelog">
                        <div class="changelog-section">
                            <h4 class="section-label enhancement">Enhancements</h4>
                            <ul class="changelog-list">
                                <li><strong>Security improvements:</strong> Strengthened security across the application.</li>
                                <li><strong>Faster startup:</strong> Optimized the startup sequence so the app opens quicker.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label fix">Fixes</h4>
                            <ul class="changelog-list">
                                <li><strong>Label alignment after language switch:</strong> Some labels weren't aligning correctly after changing the app language.</li>
                                <li><strong>SearchBox positioning:</strong> The SearchBox size and position weren't updating correctly when renaming companies on the Get Started Form.</li>
                                <li><strong>Font scaling in Recent Companies panel:</strong> Font sizes now scale properly across different display settings.</li>
                                <li><strong>Date range panel translation:</strong> The date range panel wasn't translating in some cases.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Version 1.0.6 -->
            <div class="version-card">
                <div class="version-header">
                    <div class="version-info">
                        <span class="version-tag">Version 1.0.6</span>
                        <span class="date-tag">August 17 2025</span>
                    </div>
                    <?= svg_icon('chevron-down', 24, 'dropdown-arrow', null, 'stroke-linecap="round" stroke-linejoin="round"') ?>
                </div>

                <div class="version-content">
                    <div class="changelog">
                        <div class="changelog-section">
                            <h4 class="section-label enhancement">Enhancements</h4>
                            <ul class="changelog-list">
                                <li><strong>More languages:</strong> Added support for additional languages.</li>
                                <li><strong>Bulk import controls:</strong> Added "Yes to all" and "No to all" buttons in import dialogs so you don't have to respond to each duplicate prompt individually.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label fix">Fixes</h4>
                            <ul class="changelog-list">
                                <li><strong>Application scaling:</strong> Fixed scaling issues on high-DPI displays and different screen resolutions.</li>
                                <li>Various bug fixes and stability improvements.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Version 1.0.5 -->
            <div class="version-card">
                <div class="version-header">
                    <div class="version-info">
                        <span class="version-tag">Version 1.0.5</span>
                        <span class="date-tag">August 7 2025</span>
                    </div>
                    <?= svg_icon('chevron-down', 24, 'dropdown-arrow', null, 'stroke-linecap="round" stroke-linejoin="round"') ?>
                </div>

                <div class="version-content">
                    <div class="changelog">
                        <div class="changelog-section">
                            <h4 class="section-label feature">New Features</h4>
                            <ul class="changelog-list">
                                <li><strong>Automatic updates:</strong> The app now checks for new versions on startup and prompts you to install them. You may need to download this version manually to enable auto-updates going forward.</li>
                                <li><strong>Company logo:</strong> You can now set a custom company logo that appears in the main interface. Click it or right-click to change it.</li>
                                <li><strong>Version compatibility check:</strong> The app now warns you if you try to open a file saved with a newer version.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label enhancement">Enhancements</h4>
                            <ul class="changelog-list">
                                <li><strong>Accountant selection:</strong> Your accountant choice is now remembered when opening companies, so you don't have to pick one every time.</li>
                                <li><strong>Return tracking:</strong> Returned products now show which accountant processed the return.</li>
                                <li><strong>Translated logs:</strong> Application logs can now be viewed in other languages.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label fix">Fixes</h4>
                            <ul class="changelog-list">
                                <li>Several bug fixes for improved stability.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Version 1.0.4 -->
            <div class="version-card">
                <div class="version-header">
                    <div class="version-info">
                        <span class="version-tag">Version 1.0.4</span>
                        <span class="date-tag">July 20 2025</span>
                    </div>
                    <?= svg_icon('chevron-down', 24, 'dropdown-arrow', null, 'stroke-linecap="round" stroke-linejoin="round"') ?>
                </div>

                <div class="version-content">
                    <div class="changelog">
                        <div class="changelog-section">
                            <h4 class="section-label feature">New Features</h4>
                            <ul class="changelog-list">
                                <li><strong>Product returns:</strong> Right-click any transaction to process a return. New analytics charts track return patterns and refund amounts.</li>
                                <li><strong>Geographic analytics map:</strong> A world map view showing your business data broken down by country.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label enhancement">Enhancements</h4>
                            <ul class="changelog-list">
                                <li><strong>Faster charts:</strong> Rebuilt the chart system for much better performance. Charts now load instantly and have smooth animations (which you can turn off in settings).</li>
                                <li><strong>Organized analytics:</strong> Charts are now grouped into tabs for easier navigation.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label fix">Fixes</h4>
                            <ul class="changelog-list">
                                <li><strong>Translation gaps:</strong> Some UI controls weren't being translated in non-English languages.</li>
                                <li>General bug fixes.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Version 1.0.3 -->
            <div class="version-card">
                <div class="version-header">
                    <div class="version-info">
                        <span class="version-tag">Version 1.0.3</span>
                        <span class="date-tag">June 28 2025</span>
                    </div>
                    <?= svg_icon('chevron-down', 24, 'dropdown-arrow', null, 'stroke-linecap="round" stroke-linejoin="round"') ?>
                </div>

                <div class="version-content">
                    <div class="changelog">
                        <div class="changelog-section">
                            <h4 class="section-label feature">New Features</h4>
                            <ul class="changelog-list">
                                <li><strong>Receipt import/export:</strong> Receipts are now included when importing or exporting spreadsheet data.</li>
                                <li><strong>Export currency selection:</strong> Choose which currency to use when exporting spreadsheets.</li>
                                <li><strong>Currency detection:</strong> Imported spreadsheets are automatically detected for their currency and converted to your default. You can also set it manually if needed.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label enhancement">Enhancements</h4>
                            <ul class="changelog-list">
                                <li><strong>Better import error handling:</strong> When importing a spreadsheet with bad data, you can now skip the row, retry it, or cancel the whole import.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label fix">Fixes</h4>
                            <ul class="changelog-list">
                                <li>Bug fixes and performance optimizations.</li>
                            </ul>
                        </div>
                    </div>

                    <div class="documentation-link">
                        <p>
                            <strong>For more information about spreadsheet import/export,
                                <a class="link-no-underline" href="../documentation/#spreadsheet-import">visit our
                                    documentation</a></strong>
                        </p>
                    </div>
                </div>
            </div>

            <!-- Version 1.0.2 -->
            <div class="version-card">
                <div class="version-header">
                    <div class="version-info">
                        <span class="version-tag">Version 1.0.2</span>
                        <span class="date-tag">June 14 2025</span>
                    </div>
                    <?= svg_icon('chevron-down', 24, 'dropdown-arrow', null, 'stroke-linecap="round" stroke-linejoin="round"') ?>
                </div>

                <div class="version-content">
                    <div class="changelog">
                        <div class="changelog-section">
                            <h4 class="section-label feature">New Features</h4>
                            <ul class="changelog-list">
                                <li><strong>Currency change loading indicator:</strong> Changing your default currency now shows a loading panel, and the currency symbol updates everywhere automatically.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label enhancement">Enhancements</h4>
                            <ul class="changelog-list">
                                <li><strong>Live language switching:</strong> Changing languages now updates all open forms instantly, with no need to close and reopen them.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label fix">Fixes</h4>
                            <ul class="changelog-list">
                                <li><strong>Network check:</strong> Fixed the internet connection check failing on some public/restricted networks.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Version 1.0.1 -->
            <div class="version-card">
                <div class="version-header">
                    <div class="version-info">
                        <span class="version-tag">Version 1.0.1</span>
                        <span class="date-tag">May 10 2025</span>
                    </div>
                    <?= svg_icon('chevron-down', 24, 'dropdown-arrow', null, 'stroke-linecap="round" stroke-linejoin="round"') ?>
                </div>

                <div class="version-content">
                    <div class="changelog">
                        <div class="changelog-section">
                            <h4 class="section-label feature">New Features</h4>
                            <ul class="changelog-list">
                                <li><strong>Chart zoom reset:</strong> You can now reset the zoom level on charts, plus improved zooming in general.</li>
                                <li><strong>Offline detection:</strong> The app now shows a clear message when you lose internet instead of confusing error dialogs.</li>
                                <li><strong>Cancel button on loading screens:</strong> You can now cancel out of long-running operations.</li>
                            </ul>
                        </div>
                        <div class="changelog-section">
                            <h4 class="section-label enhancement">Enhancements</h4>
                            <ul class="changelog-list">
                                <li><strong>.NET 9 upgrade:</strong> Migrated to .NET 9, which brings roughly 15&ndash;25% faster performance and 20&ndash;30% lower memory usage across the board.</li>
                                <li><strong>Chart performance:</strong> Separated chart instances for expenses and revenue so they don't refresh unnecessarily when switching screens.</li>
                                <li><strong>Faster language switching:</strong> Translations are now downloaded in a single batch instead of multiple API calls.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Version 1.0.0 -->
            <div class="version-card">
                <div class="version-header">
                    <div class="version-info">
                        <span class="version-tag">Version 1.0.0</span>
                        <span class="date-tag">May 1 2025</span>
                    </div>
                    <?= svg_icon('chevron-down', 24, 'dropdown-arrow', null, 'stroke-linecap="round" stroke-linejoin="round"') ?>
                </div>

                <div class="version-content">
                    <div class="changelog">
                        <p class="changelog-intro">First stable release of Argo Books.</p>
                        <ul class="changelog-list">
                            <li>Core revenue tracking and product management</li>
                            <li>Analytics dashboard with interactive charts for revenue, expenses, and transaction data</li>
                            <li>Receipt manager with date range filtering and bulk selection</li>
                            <li>Spreadsheet import and export (.xlsx), compatible with Excel, Google Sheets, and LibreOffice</li>
                            <li>Multi-language support</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>

    </main>

    <footer class="footer">
        <?php include __DIR__ . '/../resources/footer/footer.php'; ?>
    </footer>
</body>

</html>