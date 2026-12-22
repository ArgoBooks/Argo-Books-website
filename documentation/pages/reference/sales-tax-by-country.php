<?php
require_once __DIR__ . '/../../../resources/icons.php';
$pageTitle = 'Sales Tax by Country';
$pageDescription = 'See which countries Argo Books has checked the sales tax rules for, with each country\'s rates, schemes, reverse charge and filing frequencies.';
$currentPage = 'sales-tax-by-country';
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

$generatedOn = null;
if (is_array($salesTaxIndex) && !empty($salesTaxIndex['generatedOn'])) {
    $generatedTime = strtotime((string) $salesTaxIndex['generatedOn']);
    $generatedOn = $generatedTime ? date('j F Y', $generatedTime) : null;
}

include __DIR__ . '/../../docs-header.php';
?>

        <div class="docs-content">
            <p>Argo Books knows the sales tax rules of the countries listed below: their rates, which purchases are only partly claimable, the simplified schemes, the reverse charge and when each return is due. For these countries the right tax code is filled in for you, every period shows its due date, and the dashboard reminds you before a return is due.</p>

            <p>Argo Books downloads updated rules on its own, so a rate change reaches you without installing an update.</p>

            <div class="info-box">
                <strong>Every other country:</strong> you can use Argo Books anywhere. In a country not on this list, add the rates you charge as your own tax codes, and confirm the amounts on the Sales Tax page before you file. See <a class="link" href="../features/tax-codes.php">Tax Codes</a>.
            </div>

            <h2>Checked Countries</h2>
            <?php if ($salesTaxCountries): ?>
            <p><?php echo count($salesTaxCountries); ?> countries<?php echo $generatedOn ? ', last updated ' . htmlspecialchars($generatedOn) : ''; ?>. Rates are the ones in force when the list was last updated. Where a country has more than one rate, each is listed.</p>
            <div class="comparison-table-wrapper">
                <table class="comparison-table">
                    <thead>
                        <tr>
                            <th>Country</th>
                            <th>Taxes and rates</th>
                            <th>Partly claimable</th>
                            <th>Simplified schemes</th>
                            <th>Reverse charge</th>
                            <th>How often you can file</th>
                            <th>One Stop Shop</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($salesTaxCountries as $country): ?>
                        <?php
                            $countryFrequencies = (array) ($country['frequencies'] ?? []);
                            $frequencies = array_merge(
                                array_values(array_intersect_key($frequencyNames, array_flip($countryFrequencies))),
                                array_diff($countryFrequencies, array_keys($frequencyNames))
                            );
                        ?>
                        <tr>
                            <td><?php echo htmlspecialchars($country['name']); ?></td>
                            <td><?php echo sales_tax_list((array) ($country['parts'] ?? [])); ?></td>
                            <td><?php echo sales_tax_list((array) ($country['partlyClaimable'] ?? [])); ?></td>
                            <td><?php echo sales_tax_list((array) ($country['schemes'] ?? [])); ?></td>
                            <td><?php echo !empty($country['reverseCharge']) ? 'Yes' : 'No'; ?></td>
                            <td><?php echo sales_tax_list($frequencies); ?></td>
                            <td><?php echo !empty($country['oss']) ? 'Yes' : 'No'; ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($salesTaxBlocs): ?>
            <p>Also checked: the One Stop Shop rules of the <?php echo sales_tax_list(array_column($salesTaxBlocs, 'name')); ?>, for selling to customers in other member countries.</p>
            <?php endif; ?>
            <?php else: ?>
            <p>The list of checked countries will be shown here shortly.</p>
            <?php endif; ?>

            <h2>What Each Column Means</h2>
            <ul>
                <li><strong>Taxes and rates:</strong> each tax the country charges, such as GST 5% or VAT 20%. Argo Books uses the rate in force on each sale's own date.</li>
                <li><strong>Partly claimable:</strong> the tax codes for purchases where only part of the tax can be claimed back, such as meals. See <a class="link" href="../features/reverse-charge-and-partly-claimable.php">Reverse Charge and Partly Claimable Purchases</a>.</li>
                <li><strong>Simplified schemes:</strong> the filing methods that set what you owe from your sales, and Cash basis where tax can be counted when money is paid. See <a class="link" href="../features/simplified-tax-schemes.php">Simplified Tax Schemes</a>.</li>
                <li><strong>Reverse charge:</strong> whether some purchases or sales have the customer account for the tax rather than the seller.</li>
                <li><strong>How often you can file:</strong> the frequencies you can choose for a registration in that country. Each one comes with its due date.</li>
                <li><strong>One Stop Shop:</strong> whether a business there can report sales to customers in other member countries on one return. See <a class="link" href="../features/tax-registrations.php">Tax Registrations</a>.</li>
            </ul>

            <h2>Payroll Countries</h2>
            <p>Payroll is available for businesses in Canada and the United States. Sales tax, invoicing and the rest of Argo Books work in every country. See <a class="link" href="../features/payroll.php">Payroll</a>.</p>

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
