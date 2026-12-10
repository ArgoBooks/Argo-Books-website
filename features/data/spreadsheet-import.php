<?php
// features/data/spreadsheet-import.php
//
// Content for /features/spreadsheet-import/. Layout lives in
// features/feature-page.php.
//
// The plan limits below read from $pricing. A PHP tag inside a quoted string never evaluates, so write the value, not the tag.

if (!defined('ARGO_TEMPLATE_RENDER')) {
    http_response_code(404);
    exit;
}

return [
    'breadcrumb' => 'Spreadsheet Import',
    'title' => 'Spreadsheet Importer for Excel and CSV | Argo Books',
    'meta_description' => 'Spreadsheet importer for accounting: bring Excel, CSV or Google Sheets files into Argo Books, with accounts receivable (customers, invoices, payments).',
    'meta_keywords' => 'spreadsheet importer, spreadsheet import, Excel import, CSV import, Google Sheets import, accounts receivable import, AR CSV import, import invoices from CSV, import customers from Excel, automatic column mapping, spreadsheet to accounting software',
    'og_title' => 'Spreadsheet Importer for Excel and CSV | Argo Books',
    'og_description' => 'Import Excel, CSV or Google Sheets files into Argo Books. Columns are matched for you, and open invoices arrive with what each customer still owes.',
    'feature_list' => 'Spreadsheet importer, Excel and CSV import, Google Sheets and LibreOffice files, AI column mapping, Accounts receivable import, Data validation',

    'h1' => 'A spreadsheet importer<br>for Excel, CSV and Google Sheets.',
    'hero_sub' => 'Argo Books is accounting software that imports the spreadsheet you already keep. Drop in an Excel, CSV or Google Sheets file and it works out which column is which, checks the data, and shows you the customers, invoices, payments and expenses it will create before anything is saved.',
    'hero_facts' => 'Free plan, no credit card, and your records are saved on your own computer.',
    'demo' => 'sheet-import',

    'steps_h2' => 'Three steps, whatever your columns are called',
    'steps_lede' => 'Most import tools make you describe your own spreadsheet to them first. This one reads it.',
    'steps' => [
        ['h3' => 'Drop the file in', 'p' => 'Excel (.xlsx or .xls), CSV, or a file downloaded from Google Sheets or LibreOffice, however you have laid it out. There is no template to match first.'],
        ['h3' => 'It maps the columns', 'p' => 'AI works out which column holds the date, the amount, the customer and the rest, whatever you happened to call them.'],
        ['h3' => 'Check and import', 'p' => 'You see what will be created, with anything questionable flagged, and nothing is saved until you say so.'],
    ],

    'splits_before_cta' => [
        [
            'banner' => 'PRODUCT BLOCK',
            'bg' => true,
            'eyebrow' => 'Real files, not tidy ones',
            'h2' => 'It copes with how spreadsheets actually look',
            'lede' => 'Merged cells, a title row above the headings, inconsistent date formats, blank rows in the middle. The files people really keep are messy, and the import is built for those rather than for a clean example.',
            'list' => [
                'Merged cells and stray header rows handled',
                'Mixed date and number formats normalised',
                'Everything validated and previewed before import',
            ],
            'img' => '../../resources/images/features/ai-import-validation.svg',
            'img_alt' => 'Argo Books validating imported spreadsheet rows and flagging the ones that need attention',
            'img_w' => 600, 'img_h' => 500,
        ],
        [
            'banner' => 'PRODUCT BLOCK: accounts receivable',
            'flip' => true,
            'eyebrow' => 'Accounts receivable',
            'h2' => 'Import accounts receivable from a CSV',
            'lede' => 'What your customers still owe you is the part of a switch that has to come across exactly. Export your customer list and open invoices from your spreadsheet or old system as CSV or Excel, and each invoice arrives with its customer, number, dates, total, what has been paid and the balance still owing, ready for reminders and payments.',
            'list' => [
                'Customers named on an invoice but not in Argo Books yet are created for you',
                'An open invoices report that lists only what is owed imports as invoices waiting to be paid',
                'Payment history comes in as its own list, linked to each invoice by its number',
            ],
            'img' => '../../resources/images/features/invoice-dashboard.svg',
            'img_alt' => 'The Argo Books invoice dashboard showing outstanding, paid and overdue totals with a list of recent invoices',
            'img_w' => 600, 'img_h' => 500,
        ],
    ],

    'midcta_h2' => 'Move your records across in minutes',
    'midcta_p' => 'No account, no credit card, and no template to fill in first.',

    'benefits_h2' => 'What changes when switching is easy',
    'benefits' => [
        ['icon' => 'clock', 'h3' => 'Years of history in one go', 'p' => 'The reason people stay on a spreadsheet is the cost of moving off it. That cost is a file drop.'],
        ['icon' => 'check', 'stroke' => 2.4, 'h3' => 'Nothing saves until you approve it', 'p' => 'The preview shows exactly what will be created, so a bad import is caught before it becomes a cleanup job.'],
        ['icon' => 'search', 'h3' => 'Bad rows get flagged, not swallowed', 'p' => 'Missing amounts and impossible dates are surfaced for you to fix rather than imported quietly.'],
        ['icon' => 'bolt', 'h3' => 'No mapping screen to fight', 'p' => 'The columns are worked out from the file itself, which is the step that usually makes people give up.'],
    ],

    'splits_after_benefits' => [
        [
            'banner' => 'PRIVACY',
            'bg' => true,
            'flip' => true,
            'eyebrow' => 'Privacy',
            'h2' => 'Your books stay on your computer',
            'lede' => 'Argo Books is a desktop application, not a cloud service holding your finances on someone else\'s server. Your records are written to your own machine, and you can back them up or move them like any other file.',
            'list' => [
                'Records and documents stored locally',
                'No third-party cloud storage of your financial data',
                'Your data moves and backs up like any other file',
            ],
            'img' => '../../resources/images/privacy-local-storage.svg',
            'img_alt' => 'The Argo Books folder open on a local disk, showing receipts, invoices and the database file stored on this computer',
            'img_w' => 600, 'img_h' => 500,
        ],
    ],

    'who_h2' => 'Built for the way you actually work',
    'who' => [
        ['icon' => 'document', 'h3' => 'Anyone switching over', 'p' => 'Move off a spreadsheet without retyping the last three years.'],
        ['icon' => 'users', 'h3' => 'Freelancers', 'p' => 'One file, and your whole history is in the app.'],
        ['icon' => 'package', 'h3' => 'Retail and e-commerce', 'p' => 'Product lists and sales exports brought in as they are.'],
        ['icon' => 'wrench', 'h3' => 'Businesses leaving another tool', 'p' => 'Export from the old system, import here, and keep the history and what customers still owe.'],
    ],

    'related_eyebrow' => 'Works with',
    'related_h2' => 'Other ways to get data in',
    'related' => [
        ['href' => '../bank-statement-import/', 'icon' => 'bank', 'h3' => 'Bank statement import', 'p' => 'A month of banking in one file, matched against what you already have.'],
        ['href' => '../receipt-scanning/', 'icon' => 'receipt-scan', 'h3' => 'AI receipt scanning', 'p' => 'Photograph a receipt and the expense record writes itself.'],
        ['href' => '../expense-revenue-tracking/', 'icon' => 'dollar', 'h3' => 'Expense & revenue tracking', 'p' => 'Where your imported records land.'],
        ['href' => '../inventory-management/', 'icon' => 'package', 'h3' => 'Inventory management', 'p' => 'Import a product list and start tracking stock from it.'],
    ],

    // Drives both the visible accordion and the FAQPage JSON-LD.
    'faqs' => [
    [
        'q' => 'What files can the spreadsheet importer read?',
        'a' => 'Excel workbooks (.xlsx, .xlsm and the older .xls), CSV and tab-separated text files, and OpenDocument spreadsheets (.ods) from LibreOffice. For Google Sheets, choose File, then Download, pick Microsoft Excel, OpenDocument or CSV, and import that file. A workbook can hold several lists on separate sheets, and each sheet is read on its own.',
    ],
    [
        'q' => 'What can I import from a spreadsheet?',
        'a' => 'Customers, suppliers, products and categories, invoices (with their line items on a second sheet if you have them), payments, revenue, expenses and unpaid bills, recurring invoices, purchase orders, inventory and stock adjustments, employees, assets, locations, rentals and returns. Pay run history is the one thing that cannot be imported. Moving from QuickBooks? Its exported reports go through the same importer, with steps on screen for QuickBooks Online and Desktop.',
    ],
    [
        'q' => 'Can I import accounts receivable from a CSV?',
        'a' => 'Yes. Export your customers and open invoices as CSV or Excel and import them. Each invoice comes in with its customer, invoice number, dates, total, amount paid and balance, and any customer an invoice names who is not in Argo Books yet is created for you. If your old system only gives you an open invoices report with the amount still owed, that works too: each row becomes an invoice waiting to be paid. Payment history can come in as a separate list, linked to its invoice by the invoice number.',
    ],
    [
        'q' => 'Do I need to map columns myself?',
        'a' => 'Usually not. Argo Books reads your column headings and a sample of rows and matches each column to the right field, with a confidence score for each match. Before importing you can change any match, change what kind of list a sheet holds, or leave a sheet out. Nothing is saved until you confirm, and the import can be undone straight afterwards.',
    ],
    [
        'q' => 'Is my spreadsheet sent anywhere?',
        'a' => 'To work out the columns, the headings and a small sample of rows go through a secure API call to the AI that reads them, so that step needs an internet connection. Rows that already fit their fields are then copied on your own computer. Rows that need reworking, such as a whole address in one cell, are sent to be rewritten. The records the import creates are saved on your computer.',
    ],
    [
        'q' => 'How many spreadsheets can I import per month?',
        'a' => 'The Free plan includes ' . $pricing['ai_import_monthly_limit'] . ' spreadsheet imports a month and Premium includes ' . $pricing['premium_ai_import_monthly_limit'] . '. Each file counts as one import, however many rows or sheets it holds. A spreadsheet exported from Argo Books imports straight away and does not count toward the limit.',
    ],
    ],

    'outro_h2' => 'Bring your history with you',
    'outro_p' => 'Download Argo Books and import your spreadsheet today. Free plan, no credit card, and your data stays on your own machine.',
];
