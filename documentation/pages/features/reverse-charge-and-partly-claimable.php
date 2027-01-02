<?php
require_once __DIR__ . '/../../../resources/icons.php';
$pageTitle = 'Reverse Charge and Partly Claimable Purchases';
$pageDescription = 'How Argo Books handles purchases where only part of the tax can be claimed back, such as meals, and purchases and sales under the reverse charge, such as services bought from another EU country.';
$currentPage = 'reverse-charge-and-partly-claimable';
$pageCategory = 'features';

include __DIR__ . '/../../docs-header.php';
?>

        <div class="docs-content">
            <p>Most of the sales tax you pay on business purchases can be claimed back on your return. Some purchases are different: only part of their tax can be claimed, or the tax is never on the supplier's invoice and you account for it yourself. Argo Books picks the right tax code for these purchases and counts them correctly on the <a class="link" href="sales-tax.php">Sales Tax</a> page and in your profit.</p>

            <h2>Partly Claimable Purchases</h2>
            <p>A partly claimable code claims back only its share of the tax. The rest is part of what the purchase cost you, so it counts against your profit like the purchase itself.</p>

            <h3>Example: meals at 50%</h3>
            <p>An Ontario business buys a CA$100.00 business meal from an Ontario restaurant, plus CA$13.00 HST, and records it in its "Meals" category. The purchase gets <strong>HST 13% (ON, meals, 50% claimable)</strong>:</p>
            <div class="comparison-table-wrapper">
                <table class="comparison-table">
                    <tbody>
                        <tr><td>Paid to the restaurant</td><td>CA$113.00</td></tr>
                        <tr><td>Claimed back on the HST return</td><td>CA$6.50</td></tr>
                        <tr><td>What the meal cost the business</td><td>CA$106.50</td></tr>
                    </tbody>
                </table>
            </div>
            <p>A category's <strong>Tax treatment</strong> decides this. A category named "Meals" or "Entertainment" is treated that way on its own, and you can choose the treatment for any expense category in its window. See <a class="link" href="tax-codes.php">Tax Codes</a>.</p>

            <h3>Other partly claimable purchases</h3>
            <ul>
                <li><strong>Canada:</strong> meals and entertainment claim back half of the GST, HST and QST. PST in British Columbia and Saskatchewan and RST in Manitoba are never claimed back, so a BC purchase of CA$100.00 with CA$5.00 GST and CA$7.00 PST claims back the CA$5.00 GST.</li>
                <li><strong>United Kingdom:</strong> VAT on business entertainment and on buying a car is not claimable, and VAT on leasing a car is 50% claimable.</li>
                <li><strong>Germany:</strong> VAT on gifts above €50 is not claimable.</li>
                <li><strong>Japan:</strong> consumption tax charged by a supplier that is not invoice-registered is 70% claimable on purchases up to 30 September 2028, and less after that.</li>
            </ul>
            <p><a class="link" href="../reference/supported-countries.php">Supported Countries</a> lists the partly claimable codes for each country.</p>

            <h3>Tax you can't claim at all</h3>
            <ul>
                <li><strong>Tax owed to an agency you aren't registered with:</strong> an Ontario business that buys a meal in Montreal pays Quebec's QST, and since it isn't registered with Revenu Québec, the QST is part of the meal's cost.</li>
                <li><strong>Under a simplified scheme:</strong> purchase tax is part of each purchase's cost, apart from the exceptions on <a class="link" href="simplified-tax-schemes.php">Simplified Tax Schemes</a>.</li>
            </ul>
            <p>To set a different share on a code of your own, enter it in <strong>Claimable %</strong> when you add the code.</p>

            <h2>The Reverse Charge</h2>
            <p>Under the reverse charge, the buyer accounts for the tax instead of the seller. The supplier's invoice shows no tax, and you record the tax on your own return: once as tax you owe, and once as tax you claim back. For a fully claimable purchase the two cancel out, so you pay nothing extra.</p>

            <h3>Example: a service bought from another EU country</h3>
            <p>A German business registered with its Finanzamt buys €1,000.00 of consulting from a business in France. The French invoice has no VAT. Because the supplier is in another country and the purchase is a service, Argo Books gives it <strong>Reverse charge 19% (you owe the VAT)</strong>:</p>
            <div class="comparison-table-wrapper">
                <table class="comparison-table">
                    <tbody>
                        <tr><td>Paid to the supplier</td><td>€1,000.00</td></tr>
                        <tr><td>Reverse charge VAT you account for</td><td>€190.00</td></tr>
                        <tr><td>VAT claimed back</td><td>€190.00</td></tr>
                        <tr><td>Extra VAT to pay</td><td>€0.00</td></tr>
                    </tbody>
                </table>
            </div>
            <p>The purchase total stays at €1,000.00, since the VAT was never paid to the supplier. On the Sales Tax page the €190.00 shows in the <strong>Reverse charge</strong> column and again in <strong>Claimable</strong>, and the filing form lists it as <strong>Plus tax you account for under the reverse charge</strong>.</p>
            <p>If only part of a reverse charge can be claimed back, the part you can't claim adds to what the purchase cost you.</p>

            <h3>Selling under the reverse charge</h3>
            <p>When you sell a service to a business in another country, the customer often accounts for the tax. Add the customer's <strong>Tax number (VAT, GST or similar)</strong> so Argo Books knows they are a business. The sale then gets your country's reverse charge code, such as <strong>Reverse charge (customer owes the VAT)</strong> in Germany, and no tax is charged.</p>
            <p>The invoice prints the note your country's rules ask for under the items. Where a code has no note of its own, it prints "Reverse charge: the customer accounts for the tax."</p>
            <p>In the United Kingdom, construction services sold under the domestic reverse charge use <strong>Domestic reverse charge (construction)</strong>, and the invoice says "Reverse charge: Customer to pay the VAT to HMRC".</p>

            <div class="page-navigation">
                <a href="simplified-tax-schemes.php" class="nav-button prev">
                    <span class="nav-label">Previous</span>
                    <span class="nav-title">&larr; Simplified Tax Schemes</span>
                </a>
                <a href="prices-include-tax.php" class="nav-button next">
                    <span class="nav-label">Next</span>
                    <span class="nav-title">Prices That Include Tax &rarr;</span>
                </a>
            </div>
        </div>

<?php include __DIR__ . '/../../docs-footer.php'; ?>
