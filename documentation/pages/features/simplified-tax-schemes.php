<?php
require_once __DIR__ . '/../../../resources/icons.php';
$pageTitle = 'Simplified Tax Schemes';
$pageDescription = 'How Argo Books works out your return under Canada\'s Quick Method, the UK Flat Rate Scheme, cash basis and Japan\'s simplified tax, with worked examples and what each means for your profit.';
$currentPage = 'simplified-tax-schemes';
$pageCategory = 'features';

include __DIR__ . '/../../docs-header.php';
?>

        <div class="docs-content">
            <p>Some countries let smaller businesses work out their sales tax a simpler way. Under a simplified scheme, what you owe is set by the scheme from your sales, rather than the tax you charged less the tax you paid. Argo Books works the scheme out sale by sale, shows it on the <a class="link" href="sales-tax.php">Sales Tax</a> page, and counts the tax you keep as income.</p>

            <h2>Choosing a Scheme</h2>
            <p>Open <strong>Edit Company</strong>, edit your registration under <strong>Sales Tax</strong>, and choose the scheme in <strong>Filing method</strong>. Then choose your <strong>Scheme rate</strong>, which is the kind of business you run. See <a class="link" href="tax-registrations.php">Tax Registrations</a>.</p>
            <p>Under most schemes, your customers are still charged the normal tax on every sale, and only what you send to the government changes. Small business schemes, where no tax is charged at all, work differently. See <a class="link" href="#small-business">Small Business Schemes</a> below.</p>

            <h2>What Changes Under a Scheme</h2>
            <ul>
                <li><strong>What you owe:</strong> the scheme's rate applied to your sales, less any credit the scheme gives.</li>
                <li><strong>Tax you keep:</strong> the tax you charged less what the scheme says you owe is yours. It counts as income: the Income Statement shows it on its own line, such as "Sales tax kept under Quick Method", and Net Profit includes it. The Dashboard counts it once the sale is paid.</li>
                <li><strong>Tax on purchases:</strong> it is not claimed back, so it counts as part of what each purchase cost you. Equipment you record as a fixed asset is the exception under schemes that allow it, shown below.</li>
                <li><strong>On the Sales Tax page:</strong> each period shows a line named after the scheme with what your sales owe, and the filing form shows <strong>Owed on sales under the</strong> scheme's name.</li>
            </ul>

            <h2>Canada: The Quick Method</h2>
            <p>Choose <strong>Quick Method</strong> and the scheme rate that fits, such as <strong>Services (Ontario)</strong> or <strong>Goods for resale (Ontario)</strong>. Argo Books uses the right percentage for each sale's tax, and takes off the 1% credit on the first CA$30,000 of sales in each tax year, a credit of at most CA$300 a year.</p>
            <p>An Ontario services business sells CA$10,000.00 of services plus CA$1,300.00 HST in a quarter:</p>
            <div class="comparison-table-wrapper">
                <table class="comparison-table">
                    <tbody>
                        <tr><td>Sales with HST</td><td>CA$11,300.00</td></tr>
                        <tr><td>8.8% of CA$11,300.00</td><td>CA$994.40</td></tr>
                        <tr><td>Less the 1% credit</td><td>&minus;CA$113.00</td></tr>
                        <tr><td>Owed on sales under the Quick Method</td><td>CA$881.40</td></tr>
                        <tr><td>HST kept, counted as income</td><td>CA$418.60</td></tr>
                    </tbody>
                </table>
            </div>
            <p>If the business also buys equipment for CA$2,000.00 plus CA$260.00 HST that quarter and records it as a fixed asset, the CA$260.00 is still claimed back, and the quarter's return is CA$621.40.</p>
            <p>The <a class="link" href="tax-return-summary.php">Tax Return Summary</a> reports the kept tax the way the T2125 asks: CA$305.60 is part of your gross sales on line 8000, and the CA$113.00 credit is other income on line 8230.</p>

            <h2>United Kingdom: The Flat Rate Scheme</h2>
            <p>Choose <strong>Flat Rate Scheme</strong>, the scheme rate for your trade, and the <strong>Date you registered for VAT</strong>. Until the day before the first anniversary of your VAT registration, the rate is one percentage point lower, and Argo Books applies that for you.</p>
            <p>A business whose trade is <strong>Any other activity not listed elsewhere</strong>, at 12%, sells £1,000.00 plus £200.00 VAT:</p>
            <div class="comparison-table-wrapper">
                <table class="comparison-table">
                    <thead>
                        <tr><th></th><th>After the first year</th><th>In the first year</th></tr>
                    </thead>
                    <tbody>
                        <tr><td>Sale with VAT</td><td>£1,200.00</td><td>£1,200.00</td></tr>
                        <tr><td>Flat rate</td><td>12%</td><td>11%</td></tr>
                        <tr><td>Owed to HMRC</td><td>£144.00</td><td>£132.00</td></tr>
                        <tr><td>VAT kept, counted as income</td><td>£56.00</td><td>£68.00</td></tr>
                    </tbody>
                </table>
            </div>
            <p>VAT on equipment you record as a fixed asset is still claimed back when the purchase comes to £2,000 or more including VAT. VAT you account for under the reverse charge is claimed back too.</p>

            <h2>Cash Basis</h2>
            <p>Where the filing method allows it, tick <strong>Count tax when it is paid (cash basis)</strong> on the registration. Tax on an invoice then counts in the period each payment arrives, in proportion to what was paid, and tax on a purchase counts in the period you paid it. A bill you have not paid yet waits until you pay it.</p>
            <p>A UK business on cash basis, whose tax year starts in January, invoices £1,000.00 plus £200.00 VAT in January. The customer pays £600.00 in February and £600.00 in April. The January to March quarter collects £100.00 of VAT, and the April to June quarter collects the other £100.00.</p>
            <p>Cash basis changes only which period the tax goes on your return, not your profit, since the tax you collect is never profit. Under a scheme, the tax you keep counts on the dates the payments arrive.</p>
            <p>Cash basis works with the regular method and with schemes that allow it, such as the Flat Rate Scheme. <a class="link" href="../reference/supported-countries.php">Supported Countries</a> shows where it is offered.</p>

            <h2>Japan: Simplified Tax</h2>
            <p>Choose <strong>Simplified tax (base-period taxable sales up to JPY 50,000,000)</strong> and your business type, from <strong>Type 1: wholesale</strong> to <strong>Type 6: real estate</strong>. Each type sets the share of your sales tax treated as already paid on purchases, and you owe the rest.</p>
            <p>A services business, <strong>Type 5</strong>, where half the tax counts as paid on purchases, sells for ¥110,000 including ¥10,000 consumption tax at 10%:</p>
            <div class="comparison-table-wrapper">
                <table class="comparison-table">
                    <tbody>
                        <tr><td>Consumption tax on the sale</td><td>¥10,000</td></tr>
                        <tr><td>Owed: 50% of the tax</td><td>¥5,000</td></tr>
                        <tr><td>Tax kept, counted as income</td><td>¥5,000</td></tr>
                    </tbody>
                </table>
            </div>
            <p>A business that registered to issue qualified invoices can choose the <strong>Special rule for businesses that registered for invoices (owe 20% or 30% of sales tax)</strong> instead. A sole proprietor on it owes 30% of the tax on sales in 2027 and 2028, so the same sale owes ¥3,000 and keeps ¥7,000.</p>
            <p>Consumption tax you account for under the reverse charge is still claimed back under both.</p>

            <h2 id="small-business">Small Business Schemes</h2>
            <p>In several countries a small business can choose not to charge sales tax at all, such as Germany's <strong>Small business (Kleinunternehmer, &sect; 19 UStG, no VAT charged or claimed)</strong> or the Netherlands' <strong>Small business scheme (KOR, no BTW charged or claimed)</strong>. On one of these, every sale starts with a code that charges no tax, such as <strong>Small business, no VAT</strong>, and your invoices print the wording your country asks for, such as "Steuerbefreiung f&uuml;r Kleinunternehmer (&sect; 19 UStG)". Tax on your purchases is not claimed back, so it counts as part of what each purchase cost you.</p>

            <h2>Schemes in Other Countries</h2>
            <p>Argo Books knows the schemes of many more countries, such as Switzerland's net tax rate method, India's composition levy, Kenya's Turnover Tax and the Philippines' percentage tax. Each one works as this page describes: choose it in <strong>Filing method</strong>, then its <strong>Scheme rate</strong> where it has one. <a class="link" href="../reference/supported-countries.php">Supported Countries</a> lists the schemes for each country.</p>

            <div class="page-navigation">
                <a href="tax-registrations.php" class="nav-button prev">
                    <span class="nav-label">Previous</span>
                    <span class="nav-title">&larr; Tax Registrations</span>
                </a>
                <a href="reverse-charge-and-partly-claimable.php" class="nav-button next">
                    <span class="nav-label">Next</span>
                    <span class="nav-title">Reverse Charge &amp; Partly Claimable &rarr;</span>
                </a>
            </div>
        </div>

<?php include __DIR__ . '/../../docs-footer.php'; ?>
