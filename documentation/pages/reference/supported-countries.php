<?php
require_once __DIR__ . '/../../../resources/icons.php';
require_once __DIR__ . '/../../../shared/currencies.php';
$pageTitle = 'Supported Countries';
$pageDescription = 'Argo Books works in every country. See which countries have their sales tax rules, payroll and official mileage rates built in, with each country\'s rates, schemes and filing frequencies.';
$currentPage = 'supported-countries';
$pageCategory = 'reference';

// The list is written by the same build that publishes the rules files, so this page and the app always name the same countries.
$salesTaxIndexPath = __DIR__ . '/../../../resources/downloads/sales-tax/index.json';
$salesTaxIndex = is_file($salesTaxIndexPath) ? json_decode((string) file_get_contents($salesTaxIndexPath), true) : null;
$salesTaxCountries = [];
$salesTaxBlocs = [];
if (is_array($salesTaxIndex) && isset($salesTaxIndex['countries']) && is_array($salesTaxIndex['countries'])) {
    foreach ($salesTaxIndex['countries'] as $entry) {
        if (!is_array($entry) || !is_string($entry['name'] ?? null) || $entry['name'] === '') {
            continue;
        }
        // A list holding anything other than plain values is read as holding only its plain values, so one bad entry can't break the table.
        foreach (['parts', 'partlyClaimable', 'schemes', 'frequencies'] as $field) {
            $entry[$field] = array_values(array_map('strval', array_filter((array) ($entry[$field] ?? []), 'is_scalar')));
        }
        // A bloc's file, such as the European Union's, holds the One Stop Shop rules and no rates or agencies of its own.
        if (empty($entry['parts']) && empty($entry['frequencies'])) {
            $salesTaxBlocs[] = $entry;
        } else {
            $salesTaxCountries[] = $entry;
        }
    }
    usort($salesTaxCountries, fn($a, $b) => strcmp($a['name'], $b['name']));
}

// The mileage file is the one the app downloads, so the ticks follow the rates it actually has.
$mileageCountries = ['CA' => true, 'US' => true];
$mileagePath = __DIR__ . '/../../../resources/downloads/mileage/mileage.json';
$mileage = is_file($mileagePath) ? json_decode((string) file_get_contents($mileagePath), true) : null;
if (is_array($mileage)) {
    $mileageLists = array_filter([$mileage['countries'] ?? null, $mileage['bandedCountries'] ?? null], 'is_array');
    foreach (array_merge(...array_values($mileageLists)) as $entry) {
        if (is_array($entry) && is_string($entry['country'] ?? null)) {
            $mileageCountries[strtoupper($entry['country'])] = true;
        }
    }
}
$payrollCountries = ['CA' => true, 'IE' => true, 'IN' => true, 'SG' => true, 'US' => true, 'ZA' => true];

$countryNotes = [
    'DE' => [
        'title' => 'E-invoices in Germany',
        'paragraphs' => [
            'Argo Books sends your invoices as XRechnung or ZUGFeRD e-invoices, the formats German businesses and public bodies accept. With Premium, the e-invoices you receive become draft expenses for you to check.',
        ],
    ],
    'GB' => [
        'title' => 'Sending returns to HMRC',
        'paragraphs' => [
            'Argo Books works out the figures for each VAT return, but it can\'t send them to HMRC. VAT returns must be sent from software HMRC recognises, so your return goes through your accountant or a product on HMRC\'s list.',
            'Sole traders and landlords with income from self-employment and property over &pound;50,000 must also send HMRC quarterly updates from Making Tax Digital software, and from April 2027 the limit is &pound;30,000. HMRC isn\'t taking on new software for these updates at the moment and expects to share its plans in early 2027, so Argo Books can\'t send them yet. Below the limit, you file your Self Assessment return as before, and the <a class="link" href="../features/tax-return-summary.php">Tax Return Summary</a> lays out your self-employment pages for it.',
        ],
    ],
    'IE' => [
        'title' => 'Payroll in Ireland',
        'paragraphs' => [
            'Payroll runs weekly, fortnightly, four-weekly or monthly pay with income tax (PAYE) and USC from each employee\'s Revenue Payroll Notification, PRSI and MyFutureFund auto-enrolment, plus benefits in kind, pensions, Local Property Tax and statutory sick pay. Argo Books makes the RPN request files and reads the RPN file ROS gives back, makes the payroll submission file you upload in ROS on or before each pay date, and makes the MyFutureFund contribution file for the employer portal and the Enhanced Reporting file. It gives you payslips and the monthly totals for checking Revenue\'s statement.',
            'Not included: sending submissions to ROS or MyFutureFund straight from the app; twice-monthly, quarterly or irregular pay; PRSI Classes B, C, D, H, K and P; redundancy and ex gratia lump sums; share-based pay; paying Revenue, MyFutureFund or employees from the app; more than one employer registration number per company; and pay dates before 2027.',
        ],
    ],
    'IN' => [
        'title' => 'GST, TDS and payroll in India',
        'paragraphs' => [
            'Argo Books makes GST invoices with HSN codes and the total in words, bills of supply, credit and debit notes, self-invoices for reverse charge purchases and the e-way bill upload file. It works out GSTR-1, IFF, GSTR-1A, GSTR-3B, CMP-08 and GSTR-4, matches your purchases against GSTR-2B, and lays out the GSTR-9 annual return. Each return comes as the portal\'s own upload file or a worksheet with steps, which you or your CA upload on the GST portal.',
            'TDS on supplier bills is worked out with the yearly thresholds, with the Form 140 quarterly file. Payroll covers PF, ESI, Professional Tax, Labour Welfare Fund and TDS on salaries from the 2026-27 tax year, with Form V payslips, the EPFO ECR file, the ESIC file, the Form 138 file, bonus, gratuity and full and final settlement. The Tax Return Summary gives the figures for ITR-3 or ITR-4 and the advance tax instalments.',
            'Not included: e-invoices (IRN), which are needed above &#8377;5 crore of turnover; the GSTR-9C reconciliation statement, which your CA prepares; receipt and refund vouchers for advances, delivery challans and revised invoices; weekly or fortnightly pay, employees who aren\'t resident in India, payments to non-residents and minimum wage tables.',
        ],
    ],
    'IT' => [
        'title' => 'E-invoices in Italy',
        'paragraphs' => [
            'Argo Books creates the FatturaPA file for each invoice, ready to upload to the tax office.',
        ],
    ],
    'RO' => [
        'title' => 'E-invoices in Romania',
        'paragraphs' => [
            'Argo Books creates the e-Factura file for each invoice, ready to upload to the tax office.',
        ],
    ],
    'SG' => [
        'title' => 'Payroll in Singapore',
        'paragraphs' => [
            'Payroll works out CPF for citizens and permanent residents, including the lower rates in the first two years of permanent residence, the Skills Development Levy and the CDAC, ECF, MBMF and SINDA funds. Each month it makes the CPF payment file for EZPay. At year end it makes the IR8A file for IRAS and Appendix 8A for benefits in kind, and it tells you when an employee who is leaving needs IR21 tax clearance.',
            'Not included: the Foreign Worker Levy, which MOM bills you for directly; Appendix 8B; sending the IR8A or IR21 to IRAS from the app; pensionable and voluntary CPF; weekly or fortnightly pay; and more than one CPF Submission Number per company.',
        ],
    ],
    'ZA' => [
        'title' => 'Payroll in South Africa',
        'paragraphs' => [
            'Payroll runs weekly, fortnightly or monthly pay with PAYE, UIF, SDL and the Employment Tax Incentive, plus travel and other allowances, company cars, staff loans, retirement funds and medical aid. It gives you payslips, the EMP201 figures to type into eFiling, the UIF declaration file, and at year end the EMP501 check, the e@syFile import file and printed IRP5 and IT3(a) certificates. For someone leaving it works out the final pay and prints the UI-19 and a certificate of service, and it gives the COIDA Return of Earnings figures.',
            'Not included: sending returns straight to SARS or the Department of Employment and Labour; online COIDA filing; applying for tax directives, so severance and retirement lump sum tax is typed in from the directive; defined benefit pension funds; donations through payroll; long service awards; share schemes and employer-provided accommodation; the Employment Tax Incentive in special economic zones; the foreign employment exemption; more than one PAYE reference per company; and sick leave and family responsibility leave balances.',
        ],
    ],
];

$frequencyNames = [
    'Monthly' => 'Monthly',
    'TwoMonthly' => 'Every two months',
    'Quarterly' => 'Quarterly',
    'FourMonthly' => 'Every four months',
    'HalfYearly' => 'Every six months',
    'Yearly' => 'Yearly',
];

function sales_tax_list(array $items): string
{
    $items = array_values(array_unique(array_filter(array_map('strval', $items), 'strlen')));
    return $items ? htmlspecialchars(implode(', ', $items)) : 'None';
}

function country_tick(bool $has): string
{
    return $has
        ? '<span class="country-tick" role="img" aria-label="Yes">' . svg_icon('check', 16) . '</span>'
        : '<span class="country-none" role="img" aria-label="No">&ndash;</span>';
}

$generatedOn = null;
if (is_array($salesTaxIndex) && !empty($salesTaxIndex['generatedOn'])) {
    $generatedTime = strtotime((string) $salesTaxIndex['generatedOn']);
    $generatedOn = $generatedTime ? date('j F Y', $generatedTime) : null;
}

include __DIR__ . '/../../docs-header.php';
?>

        <div class="docs-content">
            <p>Argo Books works in every country. Invoicing, expenses, receipt scanning, reports and the rest of the app work the same wherever your business is.</p>

            <p>For the countries below, Argo Books also knows the country's own rules. A tick under <strong>Sales tax</strong> means the right tax code is filled in for you, every period shows its due date, and the dashboard reminds you before a return is due. Open a country to see its rates, schemes and how often you can file. Argo Books downloads updated rules on its own, so a rate change reaches you without installing an update.</p>

            <div class="info-box">
                <strong>Every other country:</strong> add the rates you charge as your own tax codes, and confirm the amounts on the Sales Tax page before you file. See <a class="link" href="../features/tax-codes.php">Tax Codes</a>. Any currency and language can be used in any country: see <a class="link" href="supported-currencies.php">Supported Currencies</a> and <a class="link" href="supported-languages.php">Supported Languages</a>.
            </div>

            <h2>Countries</h2>
            <?php if ($salesTaxCountries): ?>
            <p><?php echo count($salesTaxCountries); ?> countries<?php echo $generatedOn ? ', last updated ' . htmlspecialchars($generatedOn) : ''; ?>. Rates are the ones in force when the list was last updated.</p>
            <div class="country-list">
                <div class="country-list-head" aria-hidden="true">
                    <span>Country</span>
                    <span>Currency</span>
                    <span>Sales tax</span>
                    <span>Payroll</span>
                    <span>Mileage rates</span>
                </div>
                <?php foreach ($salesTaxCountries as $country): ?>
                <?php
                    $code = strtoupper((string) ($country['code'] ?? ''));
                    $currencyCode = argo_country_currency($code);
                    $currencyName = $currencyCode ? (argo_currencies_all()[$currencyCode]['name'] ?? null) : null;
                    $countryFrequencies = (array) ($country['frequencies'] ?? []);
                    $frequencies = array_merge(
                        array_values(array_intersect_key($frequencyNames, array_flip($countryFrequencies))),
                        array_diff($countryFrequencies, array_keys($frequencyNames))
                    );
                ?>
                <details class="country-row">
                    <summary>
                        <span class="country-name"><?php echo svg_icon('chevron-right', 16, 'country-chevron'); ?><?php echo htmlspecialchars($country['name']); ?><?php if (isset($countryNotes[$code])): ?><span class="country-note-icon" role="img" aria-label="Has a note" title="<?php echo htmlspecialchars($countryNotes[$code]['title']); ?>"><?php echo svg_icon('info', 15); ?></span><?php endif; ?></span>
                        <span class="country-cell" data-label="Currency"><?php echo $currencyCode ? '<abbr title="' . htmlspecialchars((string) $currencyName) . '">' . htmlspecialchars($currencyCode) . '</abbr>' : '&ndash;'; ?></span>
                        <span class="country-cell" data-label="Sales tax"><?php echo country_tick(true); ?></span>
                        <span class="country-cell" data-label="Payroll"><?php echo country_tick(isset($payrollCountries[$code])); ?></span>
                        <span class="country-cell" data-label="Mileage rates"><?php echo country_tick(isset($mileageCountries[$code])); ?></span>
                    </summary>
                    <dl class="country-details">
                        <?php if ($currencyName): ?>
                        <dt>Currency</dt>
                        <dd><?php echo htmlspecialchars($currencyName . ' (' . $currencyCode . ')'); ?></dd>
                        <?php endif; ?>
                        <dt>Taxes and rates</dt>
                        <dd><?php echo sales_tax_list((array) ($country['parts'] ?? [])); ?></dd>
                        <dt>Partly claimable</dt>
                        <dd><?php echo sales_tax_list((array) ($country['partlyClaimable'] ?? [])); ?></dd>
                        <dt>Simplified schemes</dt>
                        <dd><?php echo sales_tax_list((array) ($country['schemes'] ?? [])); ?></dd>
                        <dt>Reverse charge</dt>
                        <dd><?php echo !empty($country['reverseCharge']) ? 'Yes' : 'No'; ?></dd>
                        <dt>How often you can file</dt>
                        <dd><?php echo sales_tax_list($frequencies); ?></dd>
                        <?php if (!empty($country['oss'])): ?>
                        <dt>One Stop Shop</dt>
                        <dd>Yes</dd>
                        <?php endif; ?>
                    </dl>
                    <?php if (isset($countryNotes[$code])): ?>
                    <div class="info-box country-note">
                        <strong><?php echo htmlspecialchars($countryNotes[$code]['title']); ?></strong>
                        <?php foreach ($countryNotes[$code]['paragraphs'] as $paragraph): ?>
                        <p><?php echo $paragraph; ?></p>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </details>
                <?php endforeach; ?>
            </div>
            <?php if ($salesTaxBlocs): ?>
            <p>Also checked: the One Stop Shop rules of the <?php echo sales_tax_list(array_column($salesTaxBlocs, 'name')); ?>, for selling to customers in other member countries.</p>
            <?php endif; ?>
            <?php else: ?>
            <p>The list of countries will be shown here shortly.</p>
            <?php endif; ?>

            <h2>What Each Column Means</h2>
            <ul>
                <li><strong>Currency:</strong> the currency the country uses. A company can keep its books in any currency, and Argo Books checks with you if it doesn't match the company's country.</li>
                <li><strong>Sales tax:</strong> Argo Books knows the country's sales tax rules and files each period with its due date. See <a class="link" href="../features/sales-tax.php">Sales Tax</a>.</li>
                <li><strong>Payroll:</strong> pay runs with the country's tax deductions, pay stubs and year-end forms. Payroll is available in Canada, India, Ireland, Singapore, South Africa and the United States. See <a class="link" href="../features/payroll.php">Payroll</a>.</li>
                <li><strong>Mileage rates:</strong> trips are logged at the country's official rate per mile or kilometre. See <a class="link" href="../features/mileage-log.php">Mileage Log</a>.</li>
            </ul>

            <h2>What the Sales Tax Details Mean</h2>
            <ul>
                <li><strong>Taxes and rates:</strong> each tax the country charges, such as GST 5% or VAT 20%. Argo Books uses the rate in force on each sale's own date.</li>
                <li><strong>Partly claimable:</strong> the tax codes for purchases where only part of the tax can be claimed back, such as meals. See <a class="link" href="../features/reverse-charge-and-partly-claimable.php">Reverse Charge and Partly Claimable Purchases</a>.</li>
                <li><strong>Simplified schemes:</strong> the filing methods that set what you owe from your sales, and Cash basis where tax can be counted when money is paid. See <a class="link" href="../features/simplified-tax-schemes.php">Simplified Tax Schemes</a>.</li>
                <li><strong>Reverse charge:</strong> on some sales between businesses, often across borders, the customer works out and pays the tax instead of the seller. Where a country has this, Argo Books puts those amounts on the right lines of the return.</li>
                <li><strong>How often you can file:</strong> the frequencies you can choose for a registration in that country. Each one comes with its due date.</li>
                <li><strong>One Stop Shop:</strong> shown for European Union countries. A business there that sells to consumers in other EU countries can report the tax on all those sales on one return at home, instead of registering in each country. See <a class="link" href="../features/tax-registrations.php">Tax Registrations</a>.</li>
            </ul>

            <div class="page-navigation">
                <a href="supported-currencies.php" class="nav-button prev">
                    <span class="nav-label">Previous</span>
                    <span class="nav-title">&larr; Supported Currencies</span>
                </a>
                <a href="supported-languages.php" class="nav-button next">
                    <span class="nav-label">Next</span>
                    <span class="nav-title">Supported Languages &rarr;</span>
                </a>
            </div>
        </div>

<?php include __DIR__ . '/../../docs-footer.php'; ?>
