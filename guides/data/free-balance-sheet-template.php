<?php
// guides/data/free-balance-sheet-template.php
// See guides/data/_template.php for schema.

return [

  'slug' => 'free-balance-sheet-template',

  'h1' => 'Free balance sheet template (Excel and Google Sheets)',

  'meta_title' => 'Free Balance Sheet Template for Small Business | Argo Books',

  'meta_description' => 'Download a free balance sheet template for Excel or Google Sheets, then learn what goes in each row, the numbers people get wrong, and how to read your net worth.',

  'schema_type' => 'Article',

  'category' => 'spreadsheets',
  'hub_weight' => 32,

  'published' => '2026-12-16',

  'updated' => '2026-12-16',

  'reading_time_min' => 10,

  'total_time_iso8601' => null,

  'intro_html' => <<<'HTML'
<p>A balance sheet answers a different question than your profit and loss statement. The P&amp;L tells you whether the business made money over a period. The balance sheet tells you what the business is worth on one particular day: everything it owns, minus everything it owes. Banks ask for it when you want a loan, accountants ask for it at year end, and buyers ask for it the day you think about selling. It's also the report most small business owners have never actually made.</p>
<p>The template below fixes that in about twenty minutes. It's free, there's no signup, and the totals calculate themselves. Download it first, then read on: this guide walks through what belongs in each row, the two numbers almost everyone fills in wrong, and what your finished balance sheet is telling you.</p>
<div class="article-download">
<a class="article-download-btn" href="/resources/templates/balance-sheet-template.xlsx" download>Download the free balance sheet template (.xlsx)</a>
<span class="article-download-note">One sheet, two dates side by side, with a change column. Totals calculate automatically. Opens in Excel, uploads straight into Google Sheets. No signup.</span>
</div>
HTML,

  'sections' => [

    [
      'h2' => 'What\'s inside the template',
      'anchor' => 'whats-inside',
      'html' => <<<'HTML'
<p>The template is one sheet with three columns, and the layout is the same one an accountant would hand you.</p>
<p><strong>What the business owns (assets)</strong> comes first:</p>
<ul>
<li><strong>Cash and bank accounts</strong>: every business account balance added together.</li>
<li><strong>Money customers owe you</strong>: invoices you've sent that haven't been paid yet.</li>
<li><strong>Inventory</strong>: stock on hand, valued at what it cost you.</li>
<li><strong>Equipment, tools and vehicles</strong>: what you paid, minus the wear you've already claimed.</li>
<li><strong>Other assets</strong>: deposits you've paid, prepaid insurance, anything else of value.</li>
</ul>
<p><strong>What the business owes (liabilities)</strong> comes second: credit card balances, unpaid supplier bills, sales tax you've collected but not yet sent in, and loans still outstanding.</p>
<p><strong>Net worth</strong> sits at the bottom, calculated for you: total assets minus total liabilities. Accountants call this equity. It's the number the whole report exists to produce.</p>
<p>There are two value columns, <strong>Start of year</strong> and <strong>Today</strong>, plus a <strong>Change</strong> column that fills itself in. That third column is the part most free templates skip, and it's where the useful reading lives: not what your business is worth, but which direction that number is moving.</p>
<p>The file opens directly in Excel. For Google Sheets, upload it to Google Drive and open it; the formulas carry across. It works in LibreOffice too.</p>
HTML,
    ],

    [
      'h2' => 'How to fill it in, row by row',
      'anchor' => 'fill-it-in',
      'html' => <<<'HTML'
<p>Pick a date first. A balance sheet is a photograph, not a film, so every number must be true on the same day. The last day of last month is the usual choice, because your bank statement gives you clean closing balances for it.</p>
<p>Then work down the rows:</p>
<ul>
<li><strong>Cash and bank accounts</strong>: take the closing balance from each business bank statement on your chosen date and add them up. Don't use today's app balance for a last-month date; the two won't match.</li>
<li><strong>Money customers owe you</strong>: go through your sent invoices and total the ones unpaid on that date. If an invoice has gone quiet for months and you doubt it will ever be paid, leave it out. A balance sheet padded with money you'll never see is just a nicer-looking lie.</li>
<li><strong>Inventory</strong>: count what you actually have and multiply by what it cost you to buy or make. Not the price tag you sell it at.</li>
<li><strong>Equipment, tools and vehicles</strong>: what you paid for each item that's still in use, minus the wear and tear you've claimed on past tax returns. For a rough first pass, a sensible secondhand value is close enough; just be consistent about it.</li>
<li><strong>Credit cards and supplier bills</strong>: the statement balance on your date, plus any invoices from suppliers you hadn't paid yet.</li>
<li><strong>Sales tax collected but not yet sent in</strong>: if you charge GST, HST, VAT or state sales tax, the amount you've collected and still hold belongs here. It was never your money.</li>
<li><strong>Loans still outstanding</strong>: the remaining balance on each loan, which the lender's statement shows. Only the amount still owed counts, not the original loan.</li>
</ul>
<p>Fill in the Start of year column once, from last January's statements, and you'll never have to touch it again all year. From then on, each update is just the Today column.</p>
HTML,
      ],

    [
      'h2' => 'How to read the result',
      'anchor' => 'read-it',
      'html' => <<<'HTML'
<p>Three readings, in order of importance:</p>
<p><strong>Is net worth positive?</strong> If the business owns more than it owes, you have a cushion. If the number is negative, the business currently depends on money arriving on time, and one slow month can turn into a scramble. Plenty of young businesses sit negative for a while because of a startup loan; the question is whether the number is heading toward zero or away from it.</p>
<p><strong>Which way is the Change column pointing?</strong> This is the film hiding inside the photograph. Net worth creeping upward month after month means the business is genuinely building something, even when the bank account feels tight. Net worth sliding while sales feel fine usually means debt is growing quietly in the background, and it's far cheaper to notice that in month two than in month ten.</p>
<p><strong>Could you cover the next few months?</strong> Compare cash plus money customers owe you against credit cards plus supplier bills plus the sales tax row. If the short-term money coming in doesn't cover the short-term money going out, you have a timing problem even if net worth looks healthy, and a <a href="/free-cash-flow-forecast-template/">cash flow forecast</a> becomes the next spreadsheet worth your time.</p>
<p>One habit makes all three readings sharper: update the sheet on the same day each month, straight after your <a href="/free-profit-and-loss-template/">profit and loss statement</a>. The two reports answer different questions, and reading them together is when the picture gets honest. A profitable business whose net worth keeps falling is telling you the profit is going somewhere it shouldn't.</p>
HTML,
    ],

    [
      'h2' => 'The two numbers almost everyone gets wrong',
      'anchor' => 'common-mistakes',
      'html' => <<<'HTML'
<p>Homemade balance sheets usually fail in the same two rows, and both failures flatter the business.</p>
<p><strong>Inventory at selling price.</strong> If you bought stock for $2,000 and plan to sell it for $5,000, the balance sheet says $2,000. The other $3,000 doesn't exist until a customer pays it, and some of it never will: things get damaged, go out of season, or sit on the shelf forever. Valuing stock at the price you hope to get inflates your net worth with profit you haven't earned yet, which makes every decision based on the sheet slightly too confident.</p>
<p><strong>Equipment at what it cost, forever.</strong> The van you bought four years ago is not worth what you paid for it, and a balance sheet that still carries the full price is quietly overstating your assets by thousands. The clean way to handle this is the one tax authorities use: knock the value down by a set share every year. The rough way, a realistic secondhand price, is fine for your own use. The wrong way is never writing it down at all.</p>
<p>There's a third, smaller trap worth naming: mixing yourself into the business. Your personal car, your home, your savings account don't belong on this sheet unless the business owns them. If the line between the two is blurry, the balance sheet is usually the report that first makes that blur visible, and <a href="/how-to-separate-business-and-personal-finances/">separating business and personal finances</a> is the fix.</p>
HTML,
    ],

    [
      'h2' => 'When the spreadsheet stops being enough',
      'anchor' => 'outgrow-it',
      'html' => <<<'HTML'
<p>A fair warning to end on: the balance sheet is the spreadsheet with the most hand-collecting in it. Every update sends you to bank statements for balances, your invoice list for what's owed to you, your bill pile for what you owe, and loan statements for what's left. None of it is hard. All of it is re-typing numbers that already exist somewhere else, and each re-typed number is a chance to copy one wrong.</p>
{{illustration:spreadsheet-to-books}}
<p>The step up is keeping your records in one place, so the report assembles itself. That's how Argo Books does it: you record your income and expenses (or import them from a bank statement), give it your opening bank balance, list your equipment once, and the Balance Sheet report builds itself from those records, with equipment written down properly year by year. For Canadian businesses, each asset type even comes with the CRA's capital cost allowance class and rate already filled in. It's free, and it runs as a desktop app on your own computer, so your books stay local.</p>
<p>But the same advice applies here as with the P&amp;L template: do it by hand first. Two or three months of filling in this sheet teaches you what the numbers mean in a way no generated report ever will, because you'll know exactly where every figure came from. Move up when the collecting starts costing you more than it teaches.</p>
<div class="article-download">
<a class="article-download-btn" href="/resources/templates/balance-sheet-template.xlsx" download>Download the free balance sheet template (.xlsx)</a>
<span class="article-download-note">Two dates side by side with a change column. Totals calculate automatically. No signup.</span>
</div>
HTML,
    ],

  ],

  'callout_after_section_index' => 3,

  'tool_callout_text' => 'When the monthly collecting gets old, Argo Books builds your balance sheet automatically from the records you\'ve already entered.',
  'tool_callout_cta' => 'See the report builder',
  'tool_callout_url' => '/features/report-builder/',

  'faqs' => [
    [
      'q' => 'Does this template work in Google Sheets?',
      'a' => 'Yes. The file is a standard .xlsx, so it opens directly in Excel, and you can upload it to Google Drive and open it in Google Sheets, where the formulas keep calculating. It also opens in LibreOffice Calc. The template only adds and subtracts, so nothing breaks moving between programs. Use whichever you\'ll actually open once a month.',
    ],
    [
      'q' => 'How often should I update a balance sheet?',
      'a' => 'Monthly if you can manage it, quarterly at a minimum. The single most useful part of the template is the change column, and it only works when the sheet gets updated on a rhythm. A balance sheet made once a year for the accountant is a formality; the same sheet updated monthly is an early-warning system, because debt creeping up or net worth sliding shows within weeks instead of at year end.',
    ],
    [
      'q' => 'Why doesn\'t my net worth match the money in my bank account?',
      'a' => 'Because the bank account is only one row of the picture. Your net worth includes invoices customers haven\'t paid yet, stock sitting on shelves, and equipment you use every day, and it subtracts the credit card balance and the loan that the bank balance happily ignores. A business can have a fat bank account and negative net worth the day after taking a loan, or a thin account and strong net worth when customers owe it plenty. That gap between the two numbers is exactly why the balance sheet is worth making.',
    ],
    [
      'q' => 'What\'s the difference between a balance sheet and a profit and loss statement?',
      'a' => 'Time. A profit and loss statement covers a stretch of it: income minus costs over a month, a quarter or a year. A balance sheet is one day: what you own and owe at that moment. They answer different questions, "did I make money?" versus "what is the business worth?", and they catch each other\'s blind spots. Profit that never shows up as growing net worth is leaking somewhere, and the balance sheet is how you notice.',
    ],
    [
      'q' => 'Do I need a balance sheet if I\'m a freelancer with no inventory or equipment?',
      'a' => 'It\'s the least urgent report for you, and it may genuinely be three numbers: bank balance, unpaid invoices, credit card. But that five-minute version is still worth filling in a few times a year, because the sales tax row and the unpaid-invoice row are the two places freelancers most often discover money they forgot was spoken for. If a bank or landlord ever asks for a balance sheet, you\'ll also be glad the habit exists.',
    ],
  ],

  'related_niche_slugs' => [
    'generic',
    'freelance',
    'contractor',
  ],

  'related_article_slugs' => [
    'what-is-a-balance-sheet',
    'free-profit-and-loss-template',
    'free-cash-flow-forecast-template',
    'free-bookkeeping-spreadsheet-templates',
  ],
];
