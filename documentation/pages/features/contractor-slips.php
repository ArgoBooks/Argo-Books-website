<?php
require_once __DIR__ . '/../../../resources/icons.php';
$pageTitle = 'Contractor Slips';
$pageDescription = 'Make T4A slips in Canada and 1099-NEC forms in the US for the contractors you pay, or the taxable payments annual report in Australia, with the files and figures you need to file them yourself.';
$currentPage = 'contractor-slips';
$pageCategory = 'features';

include __DIR__ . '/../../docs-header.php';
?>

        <div class="docs-content">
            <p>If you pay contractors, freelancers or other businesses for their work, you may have to give them a slip at
            the end of the year and file a copy with the government. Argo Books adds up what you paid each contractor and
            makes the slips for you. It is available for companies in Canada and the US, on the free plan too. In Australia, it
            makes the taxable payments annual report instead. See <a class="link" href="#australia">Australia: Taxable Payments Annual Report</a>.</p>

            <div class="info-box">
                <p><strong>Note:</strong> Argo Books does not file on your behalf. It makes the slips and the filing files. You give the slips to your contractors and file with CRA or the IRS yourself. In Australia, you or your agent lodge the report with the ATO.</p>
            </div>

            <h2>Who Needs Slips</h2>
            <ul>
                <li><strong>Canada:</strong> A T4A slip (box 048, fees for services) for each contractor you paid more than $500 in a calendar year. Slips are due the last day of February, which is March 1, 2027 for 2026 slips.</li>
                <li><strong>US:</strong> A 1099-NEC for each contractor you paid $2,000 or more in a calendar year, or $2,100 or more from 2027. Forms are due January 31, which is February 1, 2027 for 2026. Corporations are generally left out.</li>
            </ul>

            <h2>Marking a Contractor</h2>
            <p>Tell Argo Books who your contractors are on the supplier form:</p>
            <ol class="steps-list">
                <li>Open the supplier and find the box under the address: "Contractor (gets a T4A slip)" in Canada, "Contractor (gets a 1099-NEC)" in the US or "Contractor (goes on the taxable payments annual report)" in Australia</li>
                <li>Tick it and choose "A person", "A business" or "A corporation". Someone self-employed is "A person", even if they use a business name</li>
                <li>For a person, enter their first and last name. For a business or corporation, enter the legal name. If you leave it blank, the supplier name is used</li>
                <li>Enter their tax number</li>
            </ol>
            <p>The tax number depends on your country:</p>
            <ul>
                <li><strong>Canada:</strong> A SIN for a person, or a business number for a business. The business number is all 15 characters, such as 123456789RT0001</li>
                <li><strong>US:</strong> An SSN for a person, or an EIN for a business</li>
                <li><strong>Australia:</strong> Their ABN, the 11 digits such as 51 824 753 556. In Australia you choose "A person" or "A business", since a company is reported like any other business</li>
            </ul>
            <p>In the US, a corporation shows "Corporations don't get a 1099-NEC", since they generally do not need one.</p>

            <div class="info-box">
                <p><strong>Tip:</strong> Missing a number? In Canada, CRA accepts the slip without a SIN or business number, but can charge $100 if you did not make a reasonable effort to get it. In the US, ask the contractor for a Form W-9, which gives you their SSN or EIN.</p>
            </div>

            <h2>The Contractor Slips Window</h2>
            <ol class="steps-list">
                <li>Go to "Suppliers" and click the "Contractor Slips" button beside the table's other buttons</li>
                <li>Pick the "Tax year"</li>
                <li>Review the list: each contractor has a row showing what you paid them that year</li>
                <li>Clear anything listed under "Fix these before filing". Warnings are listed separately and do not stop you</li>
                <li>Fill in "Filing details"</li>
                <li>Click "Download slips"</li>
            </ol>

            <p>Each row shows the slip amount. Rows that need a slip start ticked: more than $500 in Canada, $2,000 or more in the US. Contractors under the threshold show "under $500" or "under $2,000" and start unticked. You can tick or untick any row.</p>

            <h3>Changing an Amount</h3>
            <p>The slip amount can be edited if what you paid differs from what is recorded, for example a payment made outside Argo Books. An edited amount shows "changed". To go back to the worked-out total, click the "Use" link next to the changed amount.</p>

            <h3>Filing Details</h3>
            <ul>
                <li><strong>Canada:</strong> Your payroll account number (the one ending in RP), plus a contact name, phone and email. The contact details are shared with <a class="link" href="payroll-year-end.php">Payroll Year-End</a></li>
                <li><strong>US:</strong> Your company EIN and a contact phone</li>
            </ul>

            <h2>What Counts in a Total</h2>
            <ul>
                <li>Paid expenses from that supplier with a payment date in the calendar year, January to December, whatever your company's fiscal year is</li>
                <li>A bill counts in the year you paid it, not the year it was dated</li>
                <li>Amounts are before sales tax (GST/HST, PST or QST in Canada)</li>
                <li>Refunds from the supplier are taken off</li>
                <li>Payroll is left out</li>
                <li>In the US, payments by credit card, debit card, PayPal, Stripe or Square are left out, because the payment company reports them on a 1099-K</li>
                <li>A payment still waiting for an exchange rate is not counted yet, and the row tells you so</li>
            </ul>

            <h2>Canada: T4A Slips</h2>
            <p>"Download slips" saves PDFs into a folder you choose: one T4A for each ticked contractor, plus the T4A Summary. You can download the slips before entering your account number, but the file for CRA needs it.</p>
            <p>To file, click "Export for filing" to save the XML file, then upload it through CRA's Internet file transfer. If you have more than 5 slips, CRA requires you to file electronically.</p>

            <h3>Original, Amendment and Cancellation</h3>
            <ul>
                <li><strong>Original:</strong> The first filing for the year</li>
                <li><strong>Amendment:</strong> A correction to slips you already filed. Add a short note saying what changed.</li>
                <li><strong>Cancellation:</strong> Slips that should not have been filed at all</li>
            </ul>
            <p>Tick only the contractors whose slips changed.</p>

            <div class="info-box">
                <p><strong>Important:</strong> Send an amended return on its own. CRA rejects a return that mixes amended and original slips.</p>
            </div>

            <h2>US: 1099-NEC</h2>
            <p>"Download slips" saves a folder of PDFs: Copy B (the contractor's copy) for each ticked contractor, plus a sheet with the figures to type into IRIS, the IRS online filing system.</p>
            <p>If you have 10 or more forms, you must file them electronically through IRIS. If you file on paper instead, Argo Books does not make Copy A (the copy filed with the IRS). It must be the official red-ink form from the IRS.</p>

            <h2 id="australia">Australia: Taxable Payments Annual Report</h2>
            <p>Australia has no contractor slips. Instead, some businesses send the ATO a yearly report of what they paid their contractors, called the taxable payments annual report. Argo Books adds up those payments and lays out the report for you.</p>

            <h3>Who Lodges It</h3>
            <ul>
                <li>Businesses that pay contractors for building and construction, cleaning, courier and road freight, IT, or security, investigation and surveillance services</li>
                <li>For cleaning, courier and road freight, IT and security, you only need to lodge if that service makes up 10% or more of your GST turnover</li>
                <li>Only payments for those services count. Payments for materials alone do not</li>
                <li>The report covers 1 July to 30 June and is due by 28 August</li>
            </ul>

            <h3>Making the Report</h3>
            <ol class="steps-list">
                <li>Mark each contractor on the supplier form and enter their ABN, address and phone</li>
                <li>Go to "Suppliers" and click the "Taxable Payments" button beside the table's other buttons</li>
                <li>Pick the "Financial year", such as 2025-26</li>
                <li>Check the list: each contractor has a row with their ABN, what you paid them, the GST in those payments and any tax withheld</li>
                <li>Fix anything listed under "Worth checking before you lodge", such as a missing ABN or address, on that supplier's form</li>
                <li>Enter your own ABN and who the ATO should contact under "Filing details"</li>
                <li>Click "Download PDF" or "Download CSV"</li>
            </ol>

            <h3>What Counts in a Total</h3>
            <ul>
                <li>Paid expenses from that supplier with a payment date from 1 July to 30 June, whatever financial year you set for your books</li>
                <li>A bill counts in the year you paid it, not the year it was dated. Bills still unpaid on 30 June are left out</li>
                <li>The gross amount includes GST, and the GST is also shown on its own</li>
                <li>Amounts are in whole Australian dollars, with the cents dropped, as the form asks</li>
                <li>Argo Books does not record tax withheld from contractors who did not quote an ABN, so that column shows $0</li>
                <li>Payroll is left out</li>
                <li>A payment in another currency uses the exchange rate for the day it was paid. One still waiting for a rate is not counted yet, and the row tells you so</li>
            </ul>

            <h3>Lodging</h3>
            <p>"Download PDF" saves a summary laid out like the report: your details at the top, one row per contractor and the totals. Type the figures into Online services for business, or give the PDF to your tax or BAS agent. "Download CSV" saves the same rows as a spreadsheet for your agent.</p>

            <div class="page-navigation">
                <a href="payroll-year-end.php" class="nav-button prev">
                    <span class="nav-label">Previous</span>
                    <span class="nav-title">&larr; Payroll Year-End</span>
                </a>
                <a href="tax-return-summary.php" class="nav-button next">
                    <span class="nav-label">Next</span>
                    <span class="nav-title">Tax Return Summary &rarr;</span>
                </a>
            </div>
        </div>

<?php include __DIR__ . '/../../docs-footer.php'; ?>
