<?php
require_once __DIR__ . '/../../../resources/icons.php';
$pageTitle = 'Tax Registrations';
$pageDescription = 'Tell Argo Books which sales tax agencies you are registered with, how often you file with each, and how you work out your return, including registrations in other provinces, states and countries.';
$currentPage = 'tax-registrations';
$pageCategory = 'features';

include __DIR__ . '/../../docs-header.php';
?>

        <div class="docs-content">
            <p>A registration is an agency you collect sales tax for, such as the Canada Revenue Agency or HM Revenue and Customs. Each registration has its own filing periods, due dates and returns on the <a class="link" href="sales-tax.php">Sales Tax</a> page, and decides which tax codes your sales get. See <a class="link" href="tax-codes.php">Tax Codes</a>.</p>

            <h2>Your First Registrations</h2>
            <p>When you create a company, the first step lists the agencies businesses in your country and province usually register with, under <strong>Sales tax registrations</strong>. They are all ticked. Untick any you are not registered with, and the rest are saved with the company.</p>
            <p>If you later change your company's country or province, Edit Company suggests the registrations your new place usually needs, ticked. The ticked ones are added when you save.</p>

            <h2>Adding a Registration</h2>
            <ol class="steps-list">
                <li>Click your company's name at the top of the sidebar, then the edit button beside it, to open <strong>Edit Company</strong>.</li>
                <li>Under <strong>Sales Tax</strong>, click <strong>Add Registration</strong>.</li>
                <li>Choose the <strong>Country</strong> and the <strong>Agency</strong>.</li>
                <li>Choose <strong>How often you file</strong>. The list holds the frequencies that agency allows.</li>
                <li>Choose the month your <strong>Tax year starts in</strong>. Quarters and years count from it.</li>
                <li>Choose your <strong>Filing method</strong>. Most businesses use the regular method. For a simplified scheme, also choose its <strong>Scheme rate</strong>, and for the UK Flat Rate Scheme the <strong>Date you registered for VAT</strong>. See <a class="link" href="simplified-tax-schemes.php">Simplified Tax Schemes</a>.</li>
                <li>Tick <strong>Count tax when it is paid (cash basis)</strong> if you account for tax when money is paid rather than when you invoice. It is offered only where the filing method allows it.</li>
                <li>Optionally enter your <strong>Registration number</strong>. It prints under your address on invoices, quotes and purchase orders, as the agency's name and the number. If it doesn't look like the agency's usual format, Argo Books tells you so you can check it.</li>
                <li>Click <strong>Save</strong>, then click <strong>Save Changes</strong> in Edit Company.</li>
            </ol>

            <h3>Settings Some Agencies Add</h3>
            <p>A few agencies have rules of their own, and the form shows a setting for them only when you choose that agency:</p>
            <ul>
                <li><strong>Surcharge rate:</strong> where the agency adds surcharges on top of the tax, such as China's urban maintenance and construction tax, choose the rate for where your business is. A tick box below asks about anything that lowers them, such as being a small low-profit enterprise.</li>
                <li><strong>A longer time to file:</strong> where the agency can give you extra time, such as Germany's one-month extension, tick it when you have it. Each return is then due a month later.</li>
                <li><strong>Advance payments:</strong> where you pay part of the year's tax ahead, such as Germany's special prepayment, Spain's payments on account or Italy's advance payment, enter the amount for the year. The year's last return takes it off what you owe.</li>
            </ul>
            <p>Each registration is listed with its country, frequency, tax year start, filing method and number. Click <strong>Edit</strong> to change one or <strong>Remove</strong> to take it off.</p>

            <div class="info-box">
                <strong>Registrations with filed returns:</strong> a registration you have filed returns for stays on the list, so those returns stay on the Sales Tax page. Its country and agency stay as they are, and everything else can still be edited.
            </div>

            <h2>A Business in British Columbia</h2>
            <p>A BC business files GST with the Canada Revenue Agency and PST with the British Columbia Ministry of Finance, so it has two registrations. A CA$100.00 sale in BC carries CA$5.00 GST on the CRA return and CA$7.00 PST on the BC return. Filing the CRA quarter leaves the BC quarter open until you file that one too.</p>

            <h2>A Business in Quebec</h2>
            <p>A Quebec business files both the GST and the QST with Revenu Québec, so it has one registration with two parts. Each return shows the GST and the QST on their own lines, with what was collected, refunded and claimed back for each, so you can copy them straight onto your return.</p>

            <h2>A US Business Selling in Several States</h2>
            <p>Add one registration for each state you are registered in, choosing <strong>United States</strong> and then the state's agency, such as the <strong>Texas Comptroller of Public Accounts</strong>. Each state has its own frequency, due dates and group on the Sales Tax page.</p>
            <p>Each state starts with its own state rate, such as Texas 6.25%. Where you also charge a city or county rate, add a code for each place with the combined rate. See <a class="link" href="tax-codes.php">Tax Codes</a>.</p>

            <h2>Registering in Another Country</h2>
            <p>If you are registered for sales tax in another country, add a registration there: choose that country, then its agency. Sales owed in that country then get its tax codes, and the registration files in that agency's currency, with its own group on the Sales Tax page.</p>

            <h3>The EU One Stop Shop</h3>
            <p>A business in a European Union country can report sales to consumers in other member countries on one quarterly return, rather than registering in each country. To use it, add a registration in your own country and choose <strong>One Stop Shop</strong> as the agency.</p>
            <ul>
                <li><strong>With a One Stop Shop registration:</strong> each sale of goods or digital services to a consumer in another member country gets that country's VAT from the first sale, and is reported on your One Stop Shop return.</li>
                <li><strong>Without one:</strong> your own country's VAT applies until your sales to consumers in other member countries pass €10,000, this calendar year or last. From then on the customer's country's VAT is owed, so add a One Stop Shop registration. Until you do, those sales are listed under Sales owed to countries you aren't registered in.</li>
            </ul>

            <h2 id="unregistered">Sales Owed to Countries You Aren't Registered In</h2>
            <p>On the Sales Tax page, below the filing periods, Argo Books lists each place you sold to this calendar year where you hold no registration. Each place shows your sales there before tax, less refunds, beside the amount at which that place asks you to register. For example:</p>
            <ul>
                <li><strong>Texas:</strong> remote sellers register once sales into Texas pass $500,000.00 in the preceding twelve calendar months.</li>
                <li><strong>British Columbia:</strong> a seller elsewhere in Canada registers for BC PST once sales to BC customers pass CA$10,000 in the last 12 months.</li>
                <li><strong>Quebec:</strong> a seller outside Quebec registers for the QST once its taxable sales to consumers in Quebec pass CA$30,000 over 12 months.</li>
                <li><strong>Other EU countries:</strong> your sales to consumers in all other member countries count together against €10,000, from this calendar year or last, whichever is larger. Two sales of €6,000.00 to another member country show €12,000.00 against €10,000.</li>
            </ul>
            <p>Places are listed by country, or by country and province or state where each one sets its own amount. When a place passes its amount, register there and add the registration in Edit Company. The list is hidden when there is nothing in it.</p>

            <div class="page-navigation">
                <a href="tax-codes.php" class="nav-button prev">
                    <span class="nav-label">Previous</span>
                    <span class="nav-title">&larr; Tax Codes</span>
                </a>
                <a href="simplified-tax-schemes.php" class="nav-button next">
                    <span class="nav-label">Next</span>
                    <span class="nav-title">Simplified Tax Schemes &rarr;</span>
                </a>
            </div>
        </div>

<?php include __DIR__ . '/../../docs-footer.php'; ?>
