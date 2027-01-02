<?php
// guides/data/moving-off-xero.php
// See guides/data/_template.php for schema.

return [

  'slug' => 'moving-off-xero',

  'h1' => 'Moving off Xero in Australia and New Zealand',

  'meta_title' => 'Moving Off Xero in Australia and New Zealand | Argo Books',

  'meta_description' => 'Xero changed its plans in Australia and New Zealand. What each plan costs now, who is better off staying, and how to move your books to Argo Books.',

  'schema_type' => 'Article',

  'category' => 'choosing-software',
  'hub_weight' => 51,

  'published' => '2026-12-30',

  'updated' => '2026-12-30',

  'reading_time_min' => 10,

  'total_time_iso8601' => null,

  'intro_html' => <<<'HTML'
<p>Xero replaced its small business plans in Australia on 1 July 2024 and in New Zealand on 12 September 2024. Starter, Standard and Premium are no longer sold, add-ons such as payroll can no longer be bought on their own, and Xero said it intended to move every existing customer onto one of the new plans by March 2025. The new plans are Ignite, Grow, Comprehensive and Ultimate.</p>
<p>For plenty of businesses the new plan is a good fit. For others it costs more than they need, or the change is the moment they decide to keep their books on their own computer. This guide covers what Xero changed, what each plan costs now, who is better off staying, and how to move your books into Argo Books if you decide to leave. Every fact about Xero here comes from Xero's own announcements and pricing pages, checked on 30 December 2026.</p>
HTML,

  'sections' => [

    [
      'h2' => 'What Xero changed in Australia and New Zealand',
      'anchor' => 'what-changed',
      'html' => <<<'HTML'
<p>Xero announced the change on its blog in each country. The new plans are the same in both, but the dates and the plans that went are not.</p>
<table>
<thead>
<tr><th></th><th>Australia</th><th>New Zealand</th></tr>
</thead>
<tbody>
<tr><td><strong>New plans available from</strong></td><td>1 July 2024</td><td>12 September 2024</td></tr>
<tr><td><strong>New plans</strong></td><td colspan="2">Ignite, Grow, Comprehensive, and an enhanced Ultimate</td></tr>
<tr><td><strong>No longer sold</strong></td><td>Starter, Standard, Premium and Payroll Only</td><td>Starter, Standard and Premium</td></tr>
<tr><td><strong>Add-ons</strong></td><td>No longer bought separately</td><td>Payroll, projects and Analytics Plus no longer bought separately</td></tr>
<tr><td><strong>Existing customers</strong></td><td colspan="2">Moved to a new plan in stages, all by March 2025, with at least 60 days' notice</td></tr>
</tbody>
</table>
<p>Sources: Xero's announcements for <a href="https://blog.xero.com/au/news-events/new-changes-xero-plans-australia/" target="_blank" rel="noopener nofollow">Australia</a> and <a href="https://blog.xero.com/news-events/changes-xero-plans-aotearoa-new-zealand/" target="_blank" rel="noopener nofollow">New Zealand</a>.</p>
<h3>Can I go back to my old Xero plan?</h3>
<p>No. Xero says that once you move to a new plan, your previous plan is no longer available. Upgrading, downgrading, adding or removing an add-on, or transferring a subscription all mean choosing one of the new plans. In Australia, customers on a Premium plan for 10 to 100 people were moved to the enhanced Ultimate plan at the matching payroll tier.</p>
<h3>Does this affect accountants and bookkeepers?</h3>
<p>Yes, in a smaller way. Xero cut its partner plans down to two, Ledger and Cashbook, which only accountants and bookkeepers can buy for their clients. If your accountant set up your Xero file on one of those plans, ask them what it costs you before you decide anything.</p>
HTML,
    ],

    [
      'h2' => 'What Xero costs now',
      'anchor' => 'xero-prices',
      'html' => <<<'HTML'
<p>Here is each plan's regular monthly price as Xero publishes it, with the same price in Canadian dollars. Xero's Australian prices include GST and its New Zealand prices don't, so the two columns aren't a like-for-like comparison.</p>
<table>
<thead>
<tr><th>Plan</th><th>Australia (AUD, incl. GST)</th><th>New Zealand (NZD, excl. GST)</th><th>Payroll included</th></tr>
</thead>
<tbody>
<tr><td><strong>Ignite</strong></td><td>A$37, about ${xero-au_ignite} CAD</td><td>NZ$37, about ${xero-nz_ignite} CAD</td><td>1 person in Australia, optional in New Zealand</td></tr>
<tr><td><strong>Grow</strong></td><td>A$78, about ${xero-au_grow} CAD</td><td>NZ$89, about ${xero-nz_grow} CAD</td><td>2 people in Australia, 1 in New Zealand</td></tr>
<tr><td><strong>Comprehensive</strong></td><td>A$107, about ${xero-au_comprehensive} CAD</td><td>NZ$117, about ${xero-nz_comprehensive} CAD</td><td>5 people</td></tr>
<tr><td><strong>Ultimate</strong></td><td>A$143 for Ultimate 10, about ${xero-au_ultimate} CAD</td><td>NZ$135, about ${xero-nz_ultimate} CAD</td><td>10 people</td></tr>
</tbody>
</table>
<p>The Canadian dollar figures use the Bank of Canada rate for 30 December 2026, when one Australian dollar was 0.9341 Canadian dollars and one New Zealand dollar was 0.7724, rounded to the nearest dollar. Australia also has larger Ultimate tiers for 20, 50 and 100 people, and an Ultra plan above them. Sources: Xero's pricing pages for <a href="https://www.xero.com/au/pricing-plans/" target="_blank" rel="noopener nofollow">Australia</a> and <a href="https://www.xero.com/nz/pricing-plans/" target="_blank" rel="noopener nofollow">New Zealand</a>.</p>
<p>Three details on those pages are worth knowing before you choose:</p>
<ul>
<li><strong>Ignite has limits.</strong> It lets you approve 20 invoices and enter 5 bills, and Xero notes that invoices created by connected apps can count toward the limit. If you send more than a handful of invoices, you are looking at Grow.</li>
<li><strong>Payroll is part of the plan.</strong> With the add-ons gone, the number of people included goes up with the plan, and Xero says paying more people than your plan includes can cost extra.</li>
<li><strong>Plans renew monthly.</strong> Xero says its subscriptions renew every month until you cancel them.</li>
</ul>
<p>What you get for the price is real. Xero describes itself as software that connects you to your bank, your accountant and hundreds of other business apps, and every plan includes tracking GST and lodging your BAS in Australia, or filing GST returns in New Zealand, from inside Xero.</p>
HTML,
    ],

    [
      'h2' => 'Who is better off staying on Xero',
      'anchor' => 'should-you-stay',
      'html' => <<<'HTML'
{{illustration:compare-scale}}
<p>Moving your books takes time, so it's worth being honest about who shouldn't bother. Stay on Xero if any of these describe you:</p>
<ul>
<li><strong>You pay staff through Xero.</strong> Argo Books doesn't run Australian or New Zealand payroll, so you would need a separate payroll service, and that can cost more than the plan you are leaving.</li>
<li><strong>You rely on live bank feeds.</strong> Xero brings your bank transactions in for you. Argo Books imports bank statements that you download from your bank, which is a step you take yourself, usually once a month.</li>
<li><strong>You lodge your BAS or file your GST return from inside Xero.</strong> Argo Books fills in the figures from your books, but you type them into the ATO's or Inland Revenue's online services yourself.</li>
<li><strong>Your accountant or bookkeeper works in your Xero file,</strong> or several people need to be in the books at the same time. Argo Books is built for one person doing the books, and you send your accountant reports instead of a login.</li>
</ul>
<p>Moving makes more sense if you run a small business or work for yourself, your week is invoices, expenses, receipts and GST, you have no staff, and Ignite's limits are too tight while Grow costs more than the books are worth to you. It also makes sense if you would simply rather your financial records lived on your own computer than on someone else's servers.</p>
HTML,
    ],

    [
      'h2' => 'What Argo Books does for Australian and New Zealand businesses',
      'anchor' => 'argo-books-au-nz',
      'html' => <<<'HTML'
<p>Argo Books is a desktop accounting app for Windows, macOS and Linux. Your books are a file on your own computer, and everyday work carries on with no internet connection. Since you are reading this on its site, weigh the mention with that in mind.</p>
<ul>
<li><strong>GST on every sale and purchase.</strong> Add your registration with the ATO or Inland Revenue, and Argo Books puts the right tax code on each line: GST, GST-free and input taxed in Australia, or GST, zero-rated and exempt in New Zealand, along with exports and business entertainment.</li>
<li><strong>Your BAS, filled in.</strong> For each period, <strong>See the form</strong> shows G1, 1A and 1B in whole dollars for Simpler BAS. If you use full reporting, it adds G2, G3, G10 and G11, with the ATO's calculation worksheet behind them.</li>
<li><strong>Your New Zealand GST return, filled in.</strong> Boxes 5 to 15 of the return, with refunds on earlier sales, entertainment and unpaid invoices written off in the boxes Inland Revenue asks for.</li>
<li><strong>Year-end figures.</strong> The tax return summary lays out your year on the business and professional items schedule in Australia or the IR3B in New Zealand. In Australia, Argo Books also makes the taxable payments annual report for the contractors you pay, if your business has to lodge one.</li>
<li><strong>The everyday books.</strong> Invoices and quotes, expenses, receipt scanning, inventory and reports, plus Send to Accountant, which hands your accountant the year's statements, transactions and receipts in one go.</li>
</ul>
<p>Be clear about the limits, because they matter here. Argo Books doesn't lodge anything for you: it tells you which number goes in which box, and you lodge with the ATO or file with Inland Revenue yourself. It has no Australian or New Zealand payroll. It imports bank statements rather than keeping a live bank feed. And because your data is on your computer, backing it up is your job.</p>
<p>The free tier has no time limit and covers {argo_free_invoice_limit} invoices and {argo_free_receipt_scan_limit} receipt scans a month. Premium is ${argo_premium_monthly} CAD a month or ${argo_premium_yearly} a year and adds unlimited invoices. If you stop paying for Premium, you go back to the free tier and your records stay on your computer.</p>
HTML,
    ],

    [
      'h2' => 'Step 1: save your records from Xero',
      'anchor' => 'save-records',
      'html' => <<<'HTML'
<p>Before you change anything, save a copy of the reports you would want if you never logged in to Xero again. Your new software holds your books from the day you start, but the years before stay in Xero, and you still need records of them.</p>
<ul>
<li>A profit and loss and a balance sheet for each financial year you have used Xero</li>
<li>Your GST reports for each BAS or GST return you have lodged or filed</li>
<li>A list of unpaid invoices and unpaid bills on the day you switch</li>
<li>Your customer and supplier contacts</li>
<li>Payroll reports and payslips, if you paid staff through Xero</li>
</ul>
<p>Save them as PDF or spreadsheet files in a folder you back up, and do it while your subscription is still active, so every report is there when you go looking.</p>
HTML,
    ],

    [
      'h2' => 'Step 2: pick your start date',
      'anchor' => 'start-date',
      'html' => <<<'HTML'
<p>The cleanest day to switch is the first day of a GST period, and the cleanest of those is the start of a financial year: 1 July in Australia, or 1 April for most New Zealand businesses. Starting on a period boundary means each BAS or GST return comes from one program, never half from each.</p>
<p>If you would rather not wait for a new year, start at the beginning of your next GST period. Bring across your unpaid invoices and bills as they stand on that day, and leave the finished periods in Xero, where your saved reports already cover them.</p>
HTML,
    ],

    [
      'h2' => 'Step 3: import into Argo Books',
      'anchor' => 'import',
      'html' => <<<'HTML'
{{illustration:spreadsheet-to-books}}
<p>Argo Books imports from Xero. Download Argo Books, create your company with Australia or New Zealand as its country, and add your GST registration. Then open the File menu, choose Import, then Xero, and follow the steps it shows.</p>
<p>Anything you keep outside Xero comes across too. A price list or a stock count in a spreadsheet goes in through the <a href="/documentation/pages/features/spreadsheet-import.php">spreadsheet import</a>, and your bank transactions from the start date go in through the <a href="/features/bank-statement-import/">bank statement import</a>, from a CSV, Excel or PDF statement.</p>
<p>When the import finishes, open your customer and supplier lists and your unpaid invoices, and compare them with the reports you saved in step 1. It takes ten minutes and saves you finding a gap at the end of the quarter.</p>
HTML,
    ],

    [
      'h2' => 'Step 4: check one period, then cancel',
      'anchor' => 'check-and-cancel',
      'html' => <<<'HTML'
<p>Keep both for one GST period. At the end of it, open <strong>See the form</strong> in Argo Books and compare each figure with what Xero shows for the same period. When they differ, it's almost always one transaction with a different tax code, and it's easy to find while both are open side by side.</p>
<p>Once a period matches, cancel Xero. Its subscriptions renew every month until you cancel, so cancel before your next renewal date if you don't want another month. Keep the reports you saved for as long as the ATO or Inland Revenue asks you to keep business records.</p>
HTML,
    ],

  ],

  'callout_after_section_index' => 3,

  'tool_callout_text' => 'Argo Books is free to try, keeps your books on your own computer, and fills in your BAS or GST return figures from your books.',
  'tool_callout_cta' => 'Try Argo Books for free',
  'tool_callout_url' => '/downloads/',

  'faqs' => [
    [
      'q' => 'Is Xero Starter still available in Australia or New Zealand?',
      'a' => 'No. Xero stopped selling Starter, Standard and Premium on 1 July 2024 in Australia and on 12 September 2024 in New Zealand, and said it intended to move existing customers to the new plans by March 2025. The entry plan now is Ignite, at A$37 a month including GST in Australia or NZ$37 a month excluding GST in New Zealand. Ignite lets you approve 20 invoices and enter 5 bills.',
    ],
    [
      'q' => 'How much does Xero cost in Australia and New Zealand?',
      'a' => 'In Australia, Ignite is A$37, Grow A$78, Comprehensive A$107 and Ultimate 10 A$143 a month, including GST. In New Zealand, Ignite is NZ$37, Grow NZ$89, Comprehensive NZ$117 and Ultimate NZ$135 a month, excluding GST. In Canadian dollars, at the Bank of Canada rate for 30 December 2026, the Australian plans are about ${xero-au_ignite}, ${xero-au_grow}, ${xero-au_comprehensive} and ${xero-au_ultimate}, and the New Zealand plans about ${xero-nz_ignite}, ${xero-nz_grow}, ${xero-nz_comprehensive} and ${xero-nz_ultimate}.',
    ],
    [
      'q' => 'Can Argo Books lodge my BAS or file my GST return?',
      'a' => 'No. Argo Books fills in the figures from your books and shows you which number goes in which box: G1, 1A and 1B for Simpler BAS, the full G labels if you use full reporting, or boxes 5 to 15 of the New Zealand GST return. You copy them into the ATO\'s online services or Inland Revenue\'s myIR and lodge or file there yourself. Each line has a copy button, and you can save the form as a PDF for your records.',
    ],
    [
      'q' => 'Does Argo Books do payroll in Australia or New Zealand?',
      'a' => 'No. Argo Books\' payroll does not cover Australia or New Zealand. If you pay staff through Xero today, you would need a separate payroll service after moving, so for most businesses with employees, staying on Xero is the simpler choice.',
    ],
    [
      'q' => 'Can I import my Xero data into Argo Books?',
      'a' => 'Yes. In Argo Books, open the File menu, choose Import, then Xero, and follow the steps it shows. Save your yearly reports and GST reports from Xero before you cancel, because the years before your start date stay in Xero, and compare your imported customers, suppliers and unpaid invoices against those reports when the import finishes.',
    ],
    [
      'q' => 'Does Argo Books connect to my bank like Xero does?',
      'a' => 'No. Argo Books imports bank statements instead of keeping a live bank feed. You download a CSV, Excel or PDF statement from your bank and bring it in, usually once a month. If automatic bank feeds are something you can\'t do without, Xero will suit you better.',
    ],
  ],

  'related_niche_slugs' => [
    'australia',
    'freelance',
    'contractor',
  ],

  'related_article_slugs' => [
    'xero-alternatives',
    'myob-accountright-offline',
    'offline-accounting-software',
    'one-time-purchase-vs-subscription-accounting-software',
  ],
];
