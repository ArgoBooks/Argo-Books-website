<?php
// guides/data/free-expense-tracker-template.php
// See guides/data/_template.php for schema.

return [

  'slug' => 'free-expense-tracker-template',

  'h1' => 'Free expense tracker template (Excel and Google Sheets)',

  'meta_title' => 'Free Expense Tracker Template for Small Business | Argo Books',

  'meta_description' => 'Download a free expense tracker template for Excel or Google Sheets: one row per expense, categories that match your taxes, and a monthly summary that fills itself in.',

  'schema_type' => 'Article',

  'category' => 'spreadsheets',
  'hub_weight' => 34,

  'published' => '2026-12-16',

  'updated' => '2026-12-16',

  'reading_time_min' => 10,

  'total_time_iso8601' => null,

  'intro_html' => <<<'HTML'
<p>Most small business bookkeeping problems are really one problem: spending that never got written down. The receipt stayed in the van, the card got tapped, the month ended, and at tax time there's a pile of statements and no memory of what half the charges were. An expense tracker fixes that with the least possible machinery: one row per expense, written down close to when it happened.</p>
<p>The template below is free, with no signup. You type each expense on its own row, pick a category from a dropdown, and a monthly summary sheet adds everything up by itself: each category, each month, the whole year. Download it first, then read on for how to run it in a few minutes a week, and the handful of habits that decide whether a tracker like this survives past February.</p>
<div class="article-download">
<a class="article-download-btn" href="/resources/templates/expense-tracker-template.xlsx" download>Download the free expense tracker template (.xlsx)</a>
<span class="article-download-note">Two sheets: the expense log with category dropdowns, and a monthly summary that calculates itself. Opens in Excel, uploads straight into Google Sheets. No signup.</span>
</div>
HTML,

  'sections' => [

    [
      'h2' => 'What\'s inside the template',
      'anchor' => 'whats-inside',
      'html' => <<<'HTML'
<p>Two sheets, with a clear split between them: one is where you type, the other is where you look.</p>
<p><strong>The "Expenses" sheet</strong> is the log. Six columns per expense:</p>
<ul>
<li><strong>Date</strong>: when you paid it.</li>
<li><strong>Supplier</strong>: who got the money.</li>
<li><strong>Category</strong>: picked from a dropdown list, so "Advertising" never gets typed five different ways.</li>
<li><strong>What it was for</strong>: a few words you'll understand in April.</li>
<li><strong>Paid with</strong>: bank account, credit card or cash, also a dropdown. This column is what makes checking against statements painless later.</li>
<li><strong>Amount</strong>: what it cost.</li>
</ul>
<p>A running total sits at the top, and the header row stays frozen while you scroll. There's room for five hundred expenses, which covers a year for most small businesses.</p>
<p><strong>The "Monthly summary" sheet</strong> is the payoff, and you never type in it. It reads the log and fills in a grid on its own: categories down the side, January through December across the top, a year total for each category and a total row at the bottom. Type the year once at the top and every column follows it. Record a fuel stop on the Expenses sheet and it lands in the right month and the right row by itself.</p>
<p>The file opens directly in Excel. For Google Sheets, upload it to Google Drive and open it; the dropdowns and the summary formulas carry across. LibreOffice works too.</p>
HTML,
    ],

    [
      'h2' => 'How to run it in a few minutes a week',
      'anchor' => 'the-routine',
      'html' => <<<'HTML'
<p>Trackers don't die from being hard. They die from being postponed. The routine that survives is short, scheduled and boring:</p>
<p><strong>Pick one slot a week.</strong> Friday afternoon, Sunday evening, whenever the week is actually over for you. Ten minutes in the calendar beats "when I get a chance", because "when I get a chance" is how a week becomes a quarter.</p>
<p><strong>Work from the money, not from memory.</strong> Open your bank and card activity for the week and enter each business charge as a row. Memory-based bookkeeping always flatters you; the statement remembers the second coffee meeting and the app subscription you forgot you had.</p>
<p><strong>Add the cash and the paper.</strong> Anything paid in cash never appears on a statement, so the receipts in your wallet or van are the one thing only you can supply. Enter them, mark them "Cash" in the Paid with column, and keep the receipt itself: the spreadsheet records the spending, but the receipt is the proof, and tax authorities expect you to keep that proof for years. The two-minute version of this habit is photographing the receipt the moment you get it.</p>
<p><strong>Write descriptions for your future self.</strong> "Parts" tells April-you nothing. "Replacement pump, Hendersons job" settles in five seconds whether it was a business cost and which job it belonged to. You will never regret the extra four words.</p>
<p>Done weekly, the whole thing is genuinely ten minutes, and it never gets a chance to become the shoebox afternoon that makes people hate their books.</p>
HTML,
      'step_name' => 'Set a weekly routine',
      'step_text' => 'Enter the week\'s expenses from your bank and card activity, add cash receipts by hand, and write descriptions you\'ll still understand at tax time.',
    ],

    [
      'h2' => 'The categories, and why they\'re these ones',
      'anchor' => 'categories',
      'html' => <<<'HTML'
<p>The dropdown has twelve categories: rent, materials and stock, software and subscriptions, advertising, insurance, office and shop supplies, phone and internet, travel and vehicle, meals, professional fees, bank and payment fees, and other. They're the groupings small business tax forms ask for, so a year of tracking rolls up into more or less the totals your return or your accountant needs, instead of needing a second sorting pass in April.</p>
<p>Two of them earn a note:</p>
<p><strong>Meals</strong> gets its own category instead of hiding in travel because most tax systems treat it differently: commonly only part of a business meal is deductible. Keeping it separate costs you nothing now and saves an untangling job later.</p>
<p><strong>Other</strong> is a parking spot, not a destination. If it grows past a handful of rows, look at what's piling up in it; there's usually a real category hiding in there. To add one, type the new name into the dropdown list on the Expenses sheet and add a matching row on the Monthly summary (copy an existing row so the formulas come with it).</p>
<p>What doesn't belong in any of them: personal spending. The groceries bought on the business card don't get a category, they get noticed, and the fix is <a href="/how-to-separate-business-and-personal-finances/">separating business and personal finances</a> so the question stops coming up. And if you're unsure whether something counts as a business cost at all, <a href="/what-counts-as-a-business-expense/">what counts as a business expense</a> walks through the test.</p>
HTML,
    ],

    [
      'h2' => 'Reading the monthly summary',
      'anchor' => 'read-the-summary',
      'html' => <<<'HTML'
<p>After a couple of months, the summary sheet starts repaying the typing. Read across the rows, not down the columns:</p>
<ul>
<li><strong>Software and subscriptions only ever grows.</strong> This is the most reliable finding in small business spending. Trials that became paid plans, tools nobody opened since summer. The row makes the total visible, and the total is usually double the guess. One cancellation pass a year typically pays for the time spent on this entire spreadsheet.</li>
<li><strong>A row that jumps</strong> is a question worth asking while the answer is still fresh. Insurance renewed at a higher price, a supplier quietly raising prices, fuel creeping up. You can't negotiate a cost you haven't noticed.</li>
<li><strong>The total row shows your real monthly cost of being in business.</strong> That number is what a slow month has to cover, which makes it the honest input for pricing decisions and for the <a href="/free-cash-flow-forecast-template/">cash flow forecast</a>.</li>
<li><strong>Repeating heavy months</strong> (insurance in March, stock-up before the season) stop being surprises once they're visible, and start being planned for.</li>
</ul>
<p>Spending is also only half the picture. The tracker feeds straight into a <a href="/free-profit-and-loss-template/">profit and loss statement</a>: your summary's monthly totals are the expense side, and once income is beside them you know whether the business actually made money, which no amount of expense tracking can tell you on its own.</p>
HTML,
    ],

    [
      'h2' => 'When the spreadsheet stops being enough',
      'anchor' => 'outgrow-it',
      'html' => <<<'HTML'
<p>An honest closing note, same as on our other templates: this tracker has a natural lifespan, and you'll feel where it ends. Every row is typed by hand from a receipt or a statement line that already has the date, the supplier and the amount printed on it. At ten expenses a week that's a pleasant routine. At forty, it's an evening, and skipped evenings is how trackers die.</p>
{{illustration:spreadsheet-to-books}}
<p>The step up is making the typing itself disappear. In Argo Books, you photograph the receipt and the scanner reads the supplier, date, amount and category into a record for you, with the photo attached as the proof. Bank statements import instead of being retyped, and the app checks what's in your books against what the bank says, which is the step that catches the expense you never recorded anywhere. The same categories you've been using here carry over, and the reports build themselves from the records. It's free to start and runs as a desktop app on your own computer, so your books stay local.</p>
<p>Until then, this sheet plus a weekly ten minutes is a perfectly respectable system, and a year of it will teach you more about where your money goes than any report ever has. Start typing.</p>
<div class="article-download">
<a class="article-download-btn" href="/resources/templates/expense-tracker-template.xlsx" download>Download the free expense tracker template (.xlsx)</a>
<span class="article-download-note">Expense log with dropdowns plus a self-calculating monthly summary. No signup.</span>
</div>
HTML,
    ],

  ],

  'callout_after_section_index' => 4,

  'tool_callout_text' => 'When the typing gets old, Argo Books reads receipts for you: photograph one and the expense records itself, photo attached.',
  'tool_callout_cta' => 'See receipt scanning',
  'tool_callout_url' => '/features/receipt-scanning/',

  'faqs' => [
    [
      'q' => 'Does this template work in Google Sheets?',
      'a' => 'Yes. The file is a standard .xlsx: it opens directly in Excel, and uploading it to Google Drive and opening it in Google Sheets keeps the dropdowns and the monthly summary formulas working. LibreOffice Calc opens it too. If you track expenses from your phone, Google Sheets is the practical choice, since a row entered in the parking lot beats a receipt carried home.',
    ],
    [
      'q' => 'Does the tracker handle income too?',
      'a' => 'No, and that\'s deliberate. Mixing money in and money out on one sheet is how totals quietly go wrong, and income usually has its own paper trail through invoices anyway. Track spending here, and when you want the full picture, put your income beside these totals in a profit and loss statement. Our free P&L template is built to receive exactly the monthly totals this tracker produces.',
    ],
    [
      'q' => 'Can I add or rename categories?',
      'a' => 'Yes. Edit the dropdown\'s list on the Expenses sheet to add or rename a category, then add a matching row on the Monthly summary sheet by copying an existing row, so the formulas come along. Keep the list short enough to choose from without thinking. A dozen categories that match your tax form beat forty precise ones you\'ll never file under consistently.',
    ],
    [
      'q' => 'Do I still need to keep receipts if everything is in the spreadsheet?',
      'a' => 'Yes. The spreadsheet is your record; the receipt is your evidence. If your return is ever questioned, the tax authority wants the proof behind the numbers, and bank statements alone often aren\'t enough because they don\'t show what was bought. Keep receipts for as long as your country\'s rules require, which is measured in years. Photos count in most places, and thermal paper fades, so photographing receipts when you get them is the safest habit.',
    ],
    [
      'q' => 'What about expenses I paid for personally before the business had its own account?',
      'a' => 'Record them. A legitimate business cost doesn\'t stop being one because it landed on the wrong card; mark it in the description ("paid personally") so the money you\'re owed back stays visible. But treat it as a bridge, not a system: a business account that all business spending flows through makes every week of this tracker shorter and every tax season calmer.',
    ],
  ],

  'related_niche_slugs' => [
    'generic',
    'cleaning',
    'contractor',
  ],

  'related_article_slugs' => [
    'free-profit-and-loss-template',
    'business-expense-categories',
    'how-to-track-business-expenses-without-spreadsheets',
    'how-long-to-keep-business-receipts',
  ],
];
