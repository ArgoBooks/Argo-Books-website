<?php
// guides/data/how-to-convert-excel-spreadsheet-to-accounting-software.php
// See guides/data/_template.php for schema.

return [

  'slug' => 'how-to-convert-excel-spreadsheet-to-accounting-software',

  'h1' => 'How to convert an Excel spreadsheet to accounting software',

  'meta_title' => 'Convert Excel to Accounting Software: When and How (2026)',

  'meta_description' => 'When to switch from Excel to accounting software, and how to move your data: clean up, pick a start date, set opening balances, map columns, check totals.',

  'schema_type' => 'HowTo',

  'category' => 'spreadsheets',
  'hub_weight' => 10,

  'published' => '2026-06-15',

  'updated' => '2026-12-09',

  'reading_time_min' => 14,

  'total_time_iso8601' => 'PT2H',

  'intro_html' => <<<'HTML'
<p>You've kept the books in Excel for a while, and it has done the job. But the sheet has grown into a tangle of tabs, a formula or two no longer adds up the way it should, and you've decided it's time to move into proper accounting software. The part that stops most people is the dread of re-typing it all: months of customers, invoices, and expenses, keyed in by hand, one row at a time.</p>
<p>You almost never have to retype anything. Accounting software imports a spreadsheet directly and slots each column into the right field. This guide starts with the short answer and a quick check on whether it's time to switch, then walks through the move in eight steps: sorting out your tabs, cleaning up the sheet, choosing a start date, working out your opening balances, saving the files, mapping your columns (with a worked example), reviewing the import, and checking the totals before you trust it.</p>
HTML,

  'sections' => [

    [
      'h2' => 'How to convert Excel to accounting software: the short answer',
      'anchor' => 'quick-answer',
      'html' => <<<'HTML'
<p>To convert an Excel spreadsheet to accounting software, split it into one clean list per tab, choose the date your new books start, work out what you had and owed on that date, save each list as .xlsx or CSV, import the lists one at a time while matching your columns to the software's fields, and check the totals against the spreadsheet before you stop using it. In order:</p>
<ol>
<li><strong><a href="#understand-your-sheet">Sort out what each tab holds.</a></strong> Customers, suppliers, products, invoices, expenses: each becomes its own list.</li>
<li><strong><a href="#tidy-the-sheet">Clean up the sheet.</a></strong> One header row per list, no blank rows, and no total or subtotal rows.</li>
<li><strong><a href="#choose-start-date">Choose a start date.</a></strong> The first day the software is your official record.</li>
<li><strong><a href="#opening-balances">Work out your opening balances.</a></strong> Bank balance, unpaid invoices and unpaid bills on that date.</li>
<li><strong><a href="#export-the-file">Save each list as .xlsx or CSV.</a></strong> From Excel or Google Sheets.</li>
<li><strong><a href="#import-and-map">Import and map your columns.</a></strong> Customers first, then products, invoices, payments and expenses.</li>
<li><strong><a href="#review-the-mapping">Review the mapping before you commit.</a></strong> Test a few rows, then bring in the rest.</li>
<li><strong><a href="#verify-and-backup">Check the totals and keep the old sheet.</a></strong> Counts, revenue, expenses, what's owed, and the bank balance.</li>
</ol>
<p>The steps are the same whether you're moving to cloud accounting software or a desktop app. A cloud tool takes the file through an upload page in your browser and a desktop app through its import menu, but the clean-up, the start date and the checks don't change. For a small business with a year of records, expect a couple of hours, most of it spent on the clean-up and the checks rather than the import itself.</p>
HTML,
    ],

    [
      'h2' => 'When should you switch from Excel to accounting software?',
      'anchor' => 'when-to-switch',
      'html' => <<<'HTML'
<p>Switch when keeping the spreadsheet up to date costs you more time than the business can spare, which usually means two or more of these are true: data entry takes hours a month instead of minutes, you charge sales tax, more than one person edits the file, you track who has paid in a column and chase them by memory, or the totals no longer match your bank. If only one is true, a better habit usually fixes it and Excel can carry on for a while.</p>
<p>When you do switch, the start of a financial year is the cleanest moment, but any month works with the steps below. If you're still deciding, these cover it in more depth: <a href="/is-it-ok-to-do-bookkeeping-in-excel/">is it OK to do bookkeeping in Excel</a>, <a href="/why-your-bookkeeping-spreadsheet-stops-working/">why your bookkeeping spreadsheet stops working</a>, <a href="/excel-vs-accounting-software-for-small-business/">Excel vs accounting software</a>, <a href="/excel-bookkeeping-template-vs-accounting-software/">Excel bookkeeping templates</a>, and <a href="/how-to-move-from-spreadsheets-to-bookkeeping-software/">how to move from spreadsheets to bookkeeping software</a> for the whole switch, including running both side by side for a few weeks.</p>
HTML,
    ],

    [
      'h2' => 'Step 1: sort out what each tab holds',
      'anchor' => 'understand-your-sheet',
      'html' => <<<'HTML'
<p>Before you move anything, open the sheet and look at it with fresh eyes. Most home-grown bookkeeping spreadsheets are really several different lists living in one file: a tab of customers, a tab of invoices, a running list of expenses, maybe a products list, and a summary tab with totals. Each of those is a separate list in accounting software, so it helps to know which is which before you start:</p>
<ul>
<li><strong>People you bill</strong> become customers.</li>
<li><strong>People and businesses you buy from</strong> become suppliers.</li>
<li><strong>Things you sell</strong> become products or services.</li>
<li><strong>Invoices you've sent</strong> become invoices, paid or still owed.</li>
<li><strong>Other money coming in,</strong> such as cash sales, becomes revenue.</li>
<li><strong>Money going out</strong> becomes expenses, or bills if you haven't paid them yet.</li>
</ul>
<p>Summary tabs, monthly totals and charts don't get imported. The software works those out from the lists, which is half the reason for switching. If you can't tell what a tab is for, it will import into a mess, so this five-minute read-through saves time later.</p>
HTML,
      'step_name' => 'Sort out what each tab holds',
      'step_text' => 'Identify what each tab is: customers, suppliers, products or services, invoices, revenue, and expenses or bills. Summary tabs and totals are not imported, because the software works them out.',
    ],

    [
      'h2' => 'Step 2: clean up the sheet',
      'anchor' => 'tidy-the-sheet',
      'html' => <<<'HTML'
<p>You don't need to reformat the whole thing. A good importer copes with odd column names and columns in any order. But a few quick fixes make the import cleaner, and they take minutes:</p>
<ul>
<li><strong>Give every column a header.</strong> The import reads your headers to work out what each column is, so a column with no title in its top row is one it has to guess at. "Customer", "Amount" or "Date" is enough.</li>
<li><strong>Keep each list in a single block.</strong> One header row, then rows of data, with no blank rows breaking it up and no notes floating off to the side.</li>
<li><strong>Take out total and subtotal rows.</strong> A "Total" row under a list, or a subtotal after each month, will be read as one more transaction and inflate your figures. Delete them; the software adds things up itself.</li>
<li><strong>Split lists onto their own tabs.</strong> If customers and expenses share a tab, separate them, so each one is its own clean table.</li>
<li><strong>Make dates and amounts consistent.</strong> One date format all the way down, plain numbers for amounts, and refunds as negative numbers rather than notes like "refund, see email".</li>
</ul>
<p>What you don't need to do is rename your columns to match the software, reorder them, or delete the extra columns you won't use. Tidy the structure, not the wording.</p>
HTML,
      'step_name' => 'Clean up the sheet',
      'step_text' => 'Give every column a header, keep each list in one block on its own tab, delete total and subtotal rows, and make dates and amounts consistent. You do not need to rename or reorder columns.',
    ],

    [
      'h2' => 'Step 3: choose a start date for your new books',
      'anchor' => 'choose-start-date',
      'html' => <<<'HTML'
<p>Your start date is the first day the accounting software becomes the official record. Everything from that day on goes into the software; everything before it stays in the spreadsheet, apart from what you bring across on purpose. Choose it before you export anything, because it decides which rows you import.</p>
<table>
<thead>
<tr><th>Start date</th><th>What you import</th><th>Best for</th></tr>
</thead>
<tbody>
<tr><td><strong>First day of this financial year</strong></td><td>Your lists, every transaction since that date, and anything still unpaid from before it</td><td>Most businesses. The whole year's reports come from one place at tax time.</td></tr>
<tr><td><strong>First day of this quarter or month</strong></td><td>Your lists, transactions since that date, and anything still unpaid from before it</td><td>A mid-year switch when you file sales tax by quarter or month, so each return comes from one system</td></tr>
<tr><td><strong>Today, with open items only</strong></td><td>Your lists, unpaid invoices, unpaid bills and opening balances</td><td>A spreadsheet too messy to import, or history you're happy to leave in the old file</td></tr>
</tbody>
</table>
<p>Whichever you choose, write the date down. You'll use it for the opening balances in the next step, to cut each transaction list down before you save it, and for the checks at the end. The wider question of when in the year to move, and why a quiet week beats a busy one, is covered in <a href="/how-to-move-from-spreadsheets-to-bookkeeping-software/">how to move from spreadsheets to bookkeeping software</a>.</p>
HTML,
      'step_name' => 'Choose a start date',
      'step_text' => 'Pick the first day the software becomes your official record: the start of the financial year, the start of a quarter or month, or today with only open items. Import transactions from that date, plus anything still unpaid from before it.',
    ],

    [
      'h2' => 'Step 4: work out your opening balances',
      'anchor' => 'opening-balances',
      'html' => <<<'HTML'
<p>Opening balances are what your business had and owed when your start date began: the money in the bank, what customers owe you, and what you owe others. Without them, the software assumes you started with an empty bank account and nothing owed either way, and your balance sheet is wrong from the first day.</p>
<table>
<thead>
<tr><th>Balance</th><th>Where to find it</th><th>How it goes in</th></tr>
</thead>
<tbody>
<tr><td><strong>Bank and cash</strong></td><td>Your bank statement at the end of the day before your start date</td><td>An opening balance on each bank account</td></tr>
<tr><td><strong>What customers owe you</strong> (accounts receivable)</td><td>Your list of unpaid invoices</td><td>Import each unpaid invoice with what's still owed on it</td></tr>
<tr><td><strong>What you owe suppliers</strong> (accounts payable)</td><td>Your unpaid bills</td><td>Import or enter each unpaid bill</td></tr>
<tr><td><strong>Credit cards and loans</strong></td><td>The statements closest to your start date</td><td>An opening balance on each account</td></tr>
<tr><td><strong>Sales tax owing</strong></td><td>Your last return, plus the tax collected and paid since</td><td>An opening balance, or an entry your accountant gives you</td></tr>
<tr><td><strong>Equipment, vehicles and owner's equity</strong></td><td>Last year's balance sheet from your accountant</td><td>Ask your accountant; they often send these as one journal entry</td></tr>
</tbody>
</table>
<p>Bring unpaid invoices across one by one rather than as a single "owed to me" figure, so you can still send reminders and record each payment against the right invoice. And if your start date is the first day of a financial year, your accountant's year-end balance sheet already lists almost every figure here.</p>
<p>Not every tool asks for all of these. Argo Books doesn't use a chart of accounts, so there's no list of account balances to fill in. You enter your business bank balance when you create the company, or later under Edit Company. It's dated the day you enter it and already includes everything before that day, so the history you import from earlier dates isn't counted twice. What customers owe you comes in as unpaid invoices, and what you owe as unpaid bills.</p>
HTML,
      'step_name' => 'Work out your opening balances',
      'step_text' => 'Find what the business had and owed on the start date: bank and cash, unpaid invoices, unpaid bills, card and loan balances, and sales tax owing. Bring unpaid invoices across one by one, and ask your accountant for the rest.',
    ],

    [
      'h2' => 'Step 5: save each list as .xlsx or CSV',
      'anchor' => 'export-the-file',
      'html' => <<<'HTML'
<p>Accounting tools import spreadsheet files, which in practice means an Excel workbook (.xlsx) or a CSV. Before you save, cut each transaction list down to the rows on or after your start date, and put the unpaid invoices and unpaid bills from before it into their own lists.</p>
<ul>
<li><strong>From Excel:</strong> choose File, then Save As, and pick "CSV UTF-8 (Comma delimited)", which keeps accented letters in names intact. Excel saves only the tab you're looking at, so repeat it for each list. If your software takes .xlsx, you can import the workbook as it is instead.</li>
<li><strong>From Google Sheets:</strong> choose File, then Download, then Microsoft Excel (.xlsx) for the whole file, or Comma Separated Values (.csv) for the tab you're on.</li>
</ul>
<p>Name the files plainly: customers.csv, invoices.csv, unpaid-invoices.csv, expenses.csv. A CSV keeps the values and drops your formulas and formatting, which is exactly what an import wants, since the software only reads the data.</p>
HTML,
      'step_name' => 'Save each list as .xlsx or CSV',
      'step_text' => 'Cut transaction lists down to the start date, then save each list as CSV UTF-8 from Excel, or download it as .xlsx or .csv from Google Sheets. Name the files clearly.',
    ],

    [
      'h2' => 'Step 6: import and map your columns',
      'anchor' => 'import-and-map',
      'html' => <<<'HTML'
<p>Import one list at a time, in this order: customers and suppliers, then products or services, then invoices, then payments, bills and expenses. Each list then finds the records it refers to already in place, so an invoice attaches to an existing customer instead of creating a duplicate.</p>
<p>As each file comes in, the software asks which of its fields each of your columns belongs to. Better importers read your headers and suggest the match; simpler ones ask you to pick from a drop-down for every column. Either way, you end up with a mapping like this one for a typical invoices tab:</p>
<table>
<thead>
<tr><th>Your column</th><th>Example value</th><th>Software field</th><th>Watch for</th></tr>
</thead>
<tbody>
<tr><td>Client</td><td>Harbour Dental</td><td>Customer</td><td>Spell each name the way it appears in your customer list</td></tr>
<tr><td>Inv #</td><td>1042</td><td>Invoice number</td><td>Every number used only once</td></tr>
<tr><td>Date</td><td>03/02/2026</td><td>Issue date</td><td>Is that 3 February or 2 March? Check one invoice you remember</td></tr>
<tr><td>Due</td><td>05/03/2026</td><td>Due date</td><td>Not matched to the issue date by mistake</td></tr>
<tr><td>Amount ex GST</td><td>1,200.00</td><td>Subtotal</td><td>The amount before tax</td></tr>
<tr><td>GST</td><td>60.00</td><td>Tax</td><td>Tax as an amount, not a rate</td></tr>
<tr><td>Total</td><td>1,260.00</td><td>Total</td><td>Subtotal plus tax</td></tr>
<tr><td>Paid</td><td>500.00</td><td>Amount paid</td><td>Leaves 760.00 still owed on this invoice</td></tr>
<tr><td>Notes to self</td><td>chased twice</td><td>Not imported</td><td>Internal notes can stay behind</td></tr>
</tbody>
</table>
<p>Columns the software has no field for, like a colour code or private notes, can simply be left out. If you haven't settled on a tool yet, this is the step to test before you commit: import a few rows of your real file and look for automatic matching, a preview before anything is saved, and a way to undo the import. The guide to the <a href="/best-free-accounting-software-for-small-business/">best free accounting software for small business</a> compares the options.</p>
<p>In Argo Books, the spreadsheet importer reads Excel (.xlsx and .xls), CSV and OpenDocument (.ods) files, including downloads from Google Sheets. It reads each sheet's headers and a sample of its rows, works out whether the sheet holds customers, invoices, payments, expenses or something else, and proposes a match for every column, with a confidence score, which you can change. A workbook can hold several lists on separate sheets, and invoice line items on a sheet of their own are linked to their invoices. The Free plan includes {argo_ai_import_limit} spreadsheet imports a month, and each file counts as one, however many rows it holds.</p>
{{illustration:spreadsheet-to-books}}
HTML,
      'step_name' => 'Import and map your columns',
      'step_text' => 'Import customers and suppliers first, then products, invoices, payments, bills and expenses. Match each column to the right field, check the date order, and leave out columns you do not need.',
    ],

    [
      'h2' => 'Step 7: review the mapping before you commit',
      'anchor' => 'review-the-mapping',
      'html' => <<<'HTML'
<p>Automatic matching is good, but it isn't telepathic, so look before you import. A solid importer shows the proposed mapping and a preview of how the data will land, and lets you adjust it before anything is saved. Check three things:</p>
<ul>
<li><strong>Did each column go to the right field?</strong> With two date columns, make sure the invoice date and the due date each went to their own field rather than both landing on one.</li>
<li><strong>Are amounts coming in as amounts?</strong> Check a tax or total column wasn't read as text, and that refunds kept their minus sign.</li>
<li><strong>Is anything you wanted left out being skipped?</strong> Notes and colour codes should be unmapped so they don't clutter your records.</li>
</ul>
<p>If your tool allows it, import a handful of rows first, confirm they look right, then bring in the rest. Fixing the mapping before the import takes a click; fixing hundreds of misfiled records afterwards takes an evening.</p>
<p>Argo Books flags rows it can't read, such as a date in a format it doesn't recognize, and creates any customer, supplier or category your rows mention that doesn't exist yet. Nothing is saved until you confirm, and if the result still isn't what you wanted, the whole import can be undone straight afterwards.</p>
HTML,
      'step_name' => 'Review the mapping before you commit',
      'step_text' => 'Check each column went to the right field, amounts came in as numbers with refunds still negative, and unwanted columns are skipped. Import a few rows first if you can, then the rest.',
    ],

    [
      'h2' => 'Step 8: check the totals and keep the old sheet',
      'anchor' => 'verify-and-backup',
      'html' => <<<'HTML'
<p>The last step is the one that lets you trust the move. Compare a few figures from the spreadsheet with the same figures in the software, for the same dates:</p>
<table>
<thead>
<tr><th>Check</th><th>In the spreadsheet</th><th>In the software</th></tr>
</thead>
<tbody>
<tr><td><strong>Customers and invoices</strong></td><td>Rows in each tab</td><td>The count in each list</td></tr>
<tr><td><strong>Revenue since the start date</strong></td><td>The total of your sales column</td><td>The profit and loss (income statement) for the same dates</td></tr>
<tr><td><strong>Expenses since the start date</strong></td><td>The total of your expenses column</td><td>The same report</td></tr>
<tr><td><strong>What customers owe you</strong></td><td>The total of your unpaid invoices</td><td>The open invoices or accounts receivable aging report</td></tr>
<tr><td><strong>What you owe</strong></td><td>The total of your unpaid bills</td><td>The unpaid bills or accounts payable report</td></tr>
<tr><td><strong>Bank balance</strong></td><td>Your latest bank statement</td><td>The cash on the balance sheet</td></tr>
</tbody>
</table>
<p>If the figures agree, the import is sound. If one is off, the gap tells you where to look: a tab you forgot, a few rows that didn't map cleanly, or a column read the wrong way. A figure that's roughly double almost always means a total or subtotal row came in as a transaction.</p>
<p>Once the totals agree, don't delete the spreadsheet. Save a final copy, label it with the dates it covers, and stop editing it. It's your reference if you ever need to see something the way it was, and your safety net if you spot a gap months later. Do your new work in the software from here on, and tell your accountant the date you switched.</p>
HTML,
      'step_name' => 'Check the totals and keep the old sheet',
      'step_text' => 'Compare counts, revenue, expenses, unpaid invoices, unpaid bills and the bank balance between the spreadsheet and the software. Once they agree, archive a dated copy of the sheet and stop editing it.',
    ],

  ],

  'callout_after_section_index' => 5,

  'tool_callout_text' => 'Argo Books imports Excel, CSV and Google Sheets files, matches your columns for you, and brings unpaid invoices across with what is still owed on each. Every import can be undone.',
  'tool_callout_cta' => 'See the spreadsheet importer',
  'tool_callout_url' => '/features/spreadsheet-import/',

  'faqs' => [
    [
      'q' => 'When should I switch from Excel to accounting software?',
      'a' => 'When two or more of these are true: data entry takes hours a month, you charge sales tax, more than one person edits the file, you chase unpaid invoices from a column in the sheet, or the totals no longer match your bank. If only one is true, a better habit usually fixes it. The cleanest time to switch is the first day of a financial year, but the first day of any quarter or month works if you bring across anything still unpaid from before it.',
    ],
    [
      'q' => 'Do I have to retype my whole spreadsheet to move to accounting software?',
      'a' => 'No. Accounting software imports a spreadsheet directly: you save each list as an Excel or CSV file, import it, and match your columns to the software\'s fields. The manual work is a short clean-up beforehand, such as deleting total rows and giving every column a header, and a review of the mapping before you commit. For a small business with a year of records, that is usually a couple of hours rather than the days that retyping would take.',
    ],
    [
      'q' => 'What are opening balances, and do I need them?',
      'a' => 'Opening balances are what the business had and owed on your start date: the bank balance, the invoices customers have not paid yet, the bills you have not paid yet, and any card, loan or sales tax balances. You need them so the software\'s balance sheet starts from reality instead of from zero. Take the bank figure from your statement and the unpaid invoices and bills from your spreadsheet, and ask your accountant for the rest. If you switch at the start of a financial year, their year-end balance sheet already has most of these figures.',
    ],
    [
      'q' => 'Can I import a Google Sheets file into accounting software?',
      'a' => 'Yes. In Google Sheets, choose File, then Download, and pick Microsoft Excel (.xlsx) to get every tab in one file, or Comma Separated Values (.csv) to get the tab you are on. Then import that file the same way as one saved from Excel. The steps are identical whether the accounting software runs in the cloud or on your computer.',
    ],
    [
      'q' => 'What if the import puts something in the wrong place?',
      'a' => 'That is what the review step and the undo are for. Before anything is saved, a good importer shows the proposed mapping and a preview, so you can move a column to the right field first. Importing a handful of rows as a test catches most problems early. If you only spot a problem afterwards, undo the import, fix the mapping or the sheet, and run it again rather than deleting rows by hand.',
    ],
    [
      'q' => 'Is this guide trying to sell me Argo Books?',
      'a' => 'This is the Argo Books site, so read it with that in mind, and yes, the importer mentioned is one of our features. But the steps work with any accounting tool that imports a spreadsheet. Sorting out your tabs, cleaning the sheet, choosing a start date, working out opening balances, mapping columns, reviewing the import and checking the totals are the same everywhere. If you take the process to another tool, or decide your spreadsheet is fine for now, the guide did its job.',
    ],
  ],

  'related_niche_slugs' => [
    'freelance',
    'consultant',
    'contractor',
  ],

  'related_article_slugs' => [
    'how-to-move-from-spreadsheets-to-bookkeeping-software',
    'is-it-ok-to-do-bookkeeping-in-excel',
    'import-bank-transactions-from-csv-into-accounting-software',
  ],
];
