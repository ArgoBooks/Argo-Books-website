<?php
// The files a paid job hands over: the books as a workbook, as a CSV, and as a workbook the Argo Books app imports without questions.

require_once __DIR__ . '/books.php';
require_once __DIR__ . '/../../profit-analyzer/lib/xlsx.php';

/** One transaction as a row of the Transactions and Needs a look sheets. $currency is the books', which names a line printed in another. */
function cu_export_row(array $line, array $files, string $currency = ''): array
{
    $labels = cu_type_labels();
    $note = [];
    if ($currency !== '' && cu_is_foreign($line, $currency)) {
        $note[] = 'In ' . $line['cur'] . ', not added to the totals';
    }
    if (isset($line['receipt'])) {
        $note[] = $line['kind'] !== 'receipt' ? 'Receipt attached' : (in_array('not_cash', $line['flags'], true)
            ? 'From a receipt with no matching bank line, so not counted. It may have been paid from an account that was not uploaded'
            : 'From a receipt, no matching bank line');
    }
    if (in_array('paired', $line['flags'], true)) {
        $note[] = 'Matched with the other side of the transfer';
    }
    if (in_array('maybe_transfer', $line['flags'], true)) {
        $note[] = 'The same amount moved in another of your accounts within a few days, so this may be a transfer';
    }
    if ($line['type'] !== 'review' && !$line['sure']) {
        $note[] = 'Best guess, worth a check';
    }
    return [
        $line['date'],
        $line['desc'],
        $line['payee'],
        $line['account'],
        $labels[$line['type']] ?? $line['type'],
        $line['category'],
        $line['amount'] > 0 ? $line['amount'] : '',
        $line['amount'] < 0 ? -$line['amount'] : '',
        isset($line['receipt']) && $line['receipt']['tax'] > 0 ? $line['receipt']['tax'] : '',
        implode('. ', $note),
        $files[$line['file']]['name'] ?? '',
    ];
}

/** The books as sheets for pa_write_xlsx(): a summary first, then every transaction, then what a person should look at. */
function cu_books_workbook(array $books): array
{
    $summary = cu_summary($books);
    $currency = $summary['currency'];
    $period = $summary['period'] === null ? '' : $summary['period']['start'] . ' to ' . $summary['period']['end'];
    $counts = $summary['counts'];

    $overview = [
        ['Period', $period],
        ['Currency', $currency],
        ['', ''],
        ['Money in (income)', $summary['income']],
        ['Money out (expenses)', $summary['expenses']],
        ['Profit', $summary['profit']],
        ['', ''],
        ['Left out of profit', ''],
        ['Moved between your own accounts', $summary['other']['transfer']],
        ['Owner money in and out', $summary['other']['owner']],
        ['Tax payments', $summary['other']['tax']],
        ['Loans', $summary['other']['loan']],
        ['Needs a look', $summary['other']['review']],
        ['', ''],
        ['Checks', ''],
        ['Transactions', (string) $counts['lines']],
        ['Files read', (string) ($counts['files'] - $counts['failed_files'])],
        ['Statements that add up to their printed balances', $counts['balanced'] . ' of ' . $counts['statements']],
        ['Receipts matched to a bank line', (string) $counts['receipts_matched']],
        ['Receipts with no bank line, left to check', (string) $counts['receipts_review']],
        ['Repeated lines removed', (string) $counts['duplicates']],
        ['Lines that need a look', (string) ($counts['review'] + $counts['unsure'])],
        ['Lines in another currency, not added to the totals', (string) $counts['foreign']],
        ['', ''],
        ['Prepared by Argo Books from the files you uploaded. Have your accountant check it before you file.', ''],
    ];

    $months = [];
    foreach ($summary['months'] as $month) {
        $months[] = [$month['month'], $month['income'], $month['expenses'], round($month['income'] - $month['expenses'], 2)];
    }
    $months[] = ['Total', $summary['income'], $summary['expenses'], $summary['profit']];

    $categories = [];
    foreach ($summary['categories'] as $category) {
        $categories[] = [$category['name'], $category['total'], (string) $category['count'], round($category['share'] * 100, 1) . '%'];
    }

    $all = [];
    $look = [];
    foreach ($books['lines'] as $line) {
        $row = cu_export_row($line, $books['files'], $currency);
        $all[] = $row;
        if ($line['type'] === 'review' || !$line['sure'] || cu_is_foreign($line, $currency)) {
            $look[] = $row;
        }
    }
    $columns = ['Date', 'Description', 'Paid to or from', 'Account', 'Type', 'Category', 'Money in', 'Money out', 'Tax on receipt', 'Note', 'File'];

    $files = [];
    foreach ($books['files'] as $file) {
        $check = match (true) {
            $file['status'] !== 'done' => 'Not read',
            $file['kind'] !== 'statement' => '',
            $file['check'] === 'balanced' => 'Adds up',
            $file['check'] === 'off' => 'Off by ' . number_format(abs((float) $file['gap']), 2),
            default => 'No balances to check against',
        };
        $files[] = [$file['name'], ucfirst($file['kind']), $file['account'], (string) $file['lines'], $check, $file['message']];
    }

    return [
        'Summary' => ['headers' => ['Your books', $currency], 'rows' => $overview],
        'By month' => ['headers' => ['Month', 'Income', 'Expenses', 'Profit'], 'rows' => $months],
        'By category' => ['headers' => ['Expense category', 'Total', 'Transactions', 'Share of spending'], 'rows' => $categories],
        'Transactions' => ['headers' => $columns, 'rows' => $all],
        'Needs a look' => ['headers' => $columns, 'rows' => $look],
        'Files' => ['headers' => ['File', 'What it is', 'Account', 'Transactions', 'Check', 'Note'], 'rows' => $files],
    ];
}

function cu_books_xlsx(array $books): string
{
    return pa_write_xlsx(cu_books_workbook($books), '#,##0.00');
}

function cu_books_csv(array $books): string
{
    $out = fopen('php://temp', 'w+');
    fputcsv($out, ['Date', 'Description', 'Paid to or from', 'Account', 'Type', 'Category', 'Amount', 'Tax on receipt', 'Note', 'File'], ',', '"', '');
    foreach ($books['lines'] as $line) {
        $row = cu_export_row($line, $books['files'], (string) $books['currency']);
        // A spreadsheet runs a cell that starts with one of these as a formula, so such text is written with a quote in front.
        foreach ([1, 2, 3, 10] as $c) {
            if (is_string($row[$c]) && preg_match('/^[=+\-@\t\r]/', $row[$c])) {
                $row[$c] = "'" . $row[$c];
            }
        }
        fputcsv($out, [$row[0], $row[1], $row[2], $row[3], $row[4], $row[5], number_format($line['amount'], 2, '.', ''), $row[8], $row[9], $row[10]], ',', '"', '');
    }
    rewind($out);
    return "\xEF\xBB\xBF" . stream_get_contents($out);
}

/** The app's name for how a line was paid. */
function cu_argo_payment_method(array $line): string
{
    if ($line['kind'] === 'receipt') {
        return match ($line['receipt']['method'] ?? '') {
            'Credit Card' => 'CreditCard',
            'Debit Card' => 'DebitCard',
            'Check' => 'Check',
            default => 'Cash',
        };
    }
    if ($line['kind'] === 'sheet') {
        return 'Other';
    }
    return $line['card'] ? 'CreditCard' : 'BankTransfer';
}

/**
 * The income and expenses as the sheets the Argo Books app exports, which it imports without asking how the columns map.
 * Each category becomes a product, because the app takes an expense's category from its product.
 */
function cu_argo_workbook(array $books): array
{
    $currency = $books['currency'];
    $suppliers = [];
    $customers = [];
    $products = [];
    $expenses = [];
    $revenue = [];
    $partyId = function (array &$list, string $name, string $prefix): string {
        $key = mb_strtolower($name);
        $list[$key] ??= ['id' => sprintf('%s-%03d', $prefix, count($list) + 1), 'name' => $name];
        return $list[$key]['id'];
    };

    foreach ($books['lines'] as $line) {
        if ($line['type'] !== 'income' && $line['type'] !== 'expense') {
            continue;
        }
        // A refund runs against its type, so it is entered on the other side to keep every amount positive and the profit the same.
        $asExpense = $line['amount'] < 0;
        $refund = $asExpense !== ($line['type'] === 'expense');
        $product = $refund ? ($asExpense ? 'Refunds given' : 'Refunds received') : $line['category'];
        $products[($asExpense ? 'Expenses' : 'Revenue') . '|' . $product] = [$product, $asExpense ? 'Expenses' : 'Revenue', $refund ? ($asExpense ? 'Other' : 'Other income') : $line['category']];

        $total = round(abs($line['amount']), 2);
        $tax = isset($line['receipt']) && $asExpense ? min($total, (float) $line['receipt']['tax']) : 0.0;
        // Whoever sent a refund is not a customer, and whoever was refunded is not a supplier, so a refund names nobody.
        $payee = $refund ? '' : trim($line['payee']);
        $reference = mb_substr($line['desc'], 0, 120);
        $lineCurrency = cu_is_foreign($line, $currency) ? $line['cur'] : $currency;
        if ($asExpense) {
            $supplierId = $payee === '' ? '' : $partyId($suppliers, $payee, 'SUP');
            $expenses[] = ['', $line['date'], $supplierId, $payee, $product, '', 1, round($total - $tax, 2), $tax, $total, $reference,
                cu_argo_payment_method($line), 0, '', '', '', $lineCurrency];
        } else {
            $customerId = $payee === '' ? '' : $partyId($customers, $payee, 'CUS');
            $revenue[] = ['', $line['date'], $customerId, $payee, '', $product, '', 1, $total, 0, $total, $reference, 'Paid', 0, 0, $lineCurrency];
        }
    }

    $productRows = [];
    foreach ($products as [$name, $type, $category]) {
        $productRows[] = ['', $name, $type, 'Service', '', '', '', $category, '', '', '', ''];
    }
    $sheets = [
        'Suppliers' => [
            'headers' => ['ID', 'Name', 'Email', 'Phone', 'Website', 'Street', 'City', 'Country', 'Notes'],
            'rows' => array_map(fn($s) => [$s['id'], $s['name'], '', '', '', '', '', '', ''], array_values($suppliers)),
        ],
        'Customers' => [
            'headers' => ['ID', 'Name', 'Company', 'Email', 'Phone', 'Street', 'City', 'Country', 'Notes', 'Status', 'Total Purchases'],
            'rows' => array_map(fn($c) => [$c['id'], $c['name'], '', '', '', '', '', '', '', 'Active', ''], array_values($customers)),
        ],
        'Products' => [
            'headers' => ['ID', 'Name', 'Type', 'Item Type', 'SKU', 'Description', 'Category ID', 'Category Name', 'Supplier ID', 'Supplier Name', 'Reorder Point', 'Overstock Threshold'],
            'rows' => $productRows,
        ],
        'Expenses' => [
            'headers' => ['ID', 'Date', 'Supplier ID', 'Supplier Name', 'Product', 'Description', 'Quantity', 'Unit Price', 'Tax', 'Total', 'Reference',
                'Payment Method', 'Shipping', 'Due Date', 'Paid Date', 'Purchase Order ID', 'Currency'],
            'rows' => $expenses,
        ],
        'Revenue' => [
            'headers' => ['ID', 'Date', 'Customer ID', 'Customer Name', 'Invoice ID', 'Product', 'Description', 'Quantity', 'Unit Price', 'Tax', 'Total', 'Reference',
                'Payment Status', 'Shipping', 'Kept Deposit', 'Currency'],
            'rows' => $revenue,
        ],
    ];
    // A sheet with no rows has nothing to import, so it is left out of the file.
    return array_filter($sheets, fn($sheet) => $sheet['rows'] !== []);
}

function cu_argo_xlsx(array $books): string
{
    return pa_write_xlsx(cu_argo_workbook($books), '0.00');
}

/** A file name from the period the books cover, such as "books-2025-01-to-2025-12". */
function cu_export_name(array $books, string $prefix): string
{
    $lines = $books['lines'];
    if ($lines === []) {
        return $prefix;
    }
    $start = substr($lines[0]['date'], 0, 7);
    $end = substr($lines[count($lines) - 1]['date'], 0, 7);
    return $prefix . '-' . ($start === $end ? $start : $start . '-to-' . $end);
}
