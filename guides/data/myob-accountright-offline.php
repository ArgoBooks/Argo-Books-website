<?php
// guides/data/myob-accountright-offline.php
// See guides/data/_template.php for schema.

return [

  'slug' => 'myob-accountright-offline',

  'h1' => 'Keep your books offline after MYOB AccountRight',

  'meta_title' => 'MYOB AccountRight Offline Has Ended: Your Options | Argo Books',

  'meta_description' => 'Working offline in MYOB AccountRight ended on 17 June 2026. What changed, what Server Edition offers, and how to keep your books on your own computer.',

  'schema_type' => 'Article',

  'category' => 'choosing-software',
  'hub_weight' => 16,

  'published' => '2026-12-30',

  'updated' => '2026-12-30',

  'reading_time_min' => 10,

  'total_time_iso8601' => null,

  'intro_html' => <<<'HTML'
<p>Working offline in MYOB AccountRight ended on 17 June 2026. The current AccountRight PC Edition shows only online company files, which are kept by MYOB and need an AccountRight Plus or Premier subscription. If your company file is still on your own computer, MYOB asks you to move it online to keep working.</p>
<p>For many businesses that's fine, and MYOB makes a good case for it. But if you chose AccountRight because your books stayed on your own PC, you have a decision to make. This guide covers exactly what MYOB changed, what AccountRight Server Edition does and doesn't offer, what happens to your old offline files and backups, and how to keep your books on your own computer with different software. Every fact about MYOB here comes from MYOB's own support pages for Australia and New Zealand, checked on 30 December 2026.</p>
HTML,

  'sections' => [

    [
      'h2' => 'What MYOB changed',
      'anchor' => 'what-changed',
      'html' => <<<'HTML'
<p>MYOB's support pages set out the change in a few plain points, and the Australian and New Zealand pages say the same thing.</p>
<ul>
<li><strong>The current AccountRight works with online files only.</strong> From 17 June 2026, AccountRight PC Edition shows only online files, and the current version can't open an offline company file.</li>
<li><strong>Online files need a subscription.</strong> To move an offline file online you need an AccountRight Plus or Premier subscription, an activated file with a serial number that matches the subscription, and file owner or online administrator access.</li>
<li><strong>Standard and Basics users change product.</strong> MYOB says you can upgrade to Plus or Premier while you upload the file, or move to a subscription that runs in the browser, such as MYOB Business Pro or Lite.</li>
<li><strong>Each subscription covers a set number of files.</strong> Plus includes one online company file and Premier includes two. More files mean contacting MYOB.</li>
</ul>
<p>MYOB gives its reason too: offline mode relies on older technology that no longer meets current performance standards. Sources: MYOB's pages on <a href="https://www.myob.com/au/support/myob-business/product-account/working-online" target="_blank" rel="noopener nofollow">working offline being phased out</a> and <a href="https://www.myob.com/au/support/myob-business/product-account/working-online/put-your-company-file-online" target="_blank" rel="noopener nofollow">moving your company file online</a>, with the same pages for <a href="https://www.myob.com/nz/support/myob-business/product-account/working-online" target="_blank" rel="noopener nofollow">New Zealand</a>.</p>
<h3>What working online gives you</h3>
<p>MYOB's case for moving online is a fair one. You can open the file from any PC with AccountRight installed or in a web browser on any device, invite your staff, bookkeeper or accountant to work in it at the same time, and choose which parts each person can see. MYOB stores and protects the file, so a broken computer doesn't take your books with it. If several people share your books, those are real advantages.</p>
HTML,
    ],

    [
      'h2' => 'What about AccountRight Server Edition?',
      'anchor' => 'server-edition',
      'html' => <<<'HTML'
<p>MYOB still offers AccountRight Server Edition for people who aren't ready to move online. It opens offline files only, and MYOB calls it a temporary solution that may support working offline in the short term. MYOB is open about its limits:</p>
<ul>
<li>MYOB does not recommend it.</li>
<li>MYOB says Server Edition will stop working in the near future.</li>
<li>It gets no fixes, security updates or new features.</li>
<li>MYOB can't guarantee it will be able to support it in future.</li>
</ul>
<p>So Server Edition can buy you time to finish a financial year or to get your records out, but it isn't somewhere to keep running a business. If you install it, you can keep PC Edition on the same computer for any files you have already moved online.</p>
HTML,
    ],

    [
      'h2' => 'Your old offline files and backups',
      'anchor' => 'old-files',
      'html' => <<<'HTML'
<p>Your offline company file doesn't disappear. It's still on your computer as a .myox file, usually in the MYOB\My AccountRight Files folder inside Documents. What changes is which program can open it.</p>
<table>
<thead>
<tr><th>Program</th><th>What it does with offline files</th></tr>
</thead>
<tbody>
<tr><td><strong>Current AccountRight PC Edition</strong></td><td>Can't open an offline file. It can upload one to make it an online file, or restore an offline backup over an existing online file, which replaces that online file.</td></tr>
<tr><td><strong>AccountRight Server Edition</strong></td><td>Opens offline files, for as long as Server Edition keeps working.</td></tr>
<tr><td><strong>The previous AccountRight version</strong></td><td>What MYOB says you need to restore an offline backup and view it.</td></tr>
</tbody>
</table>
<p>If you move online and later cancel, MYOB says online company files can still be opened read-only for 60 days after the subscription is cancelled.</p>
<p>Whichever way you go, save your records while you still have a version that opens your file: a profit and loss and a balance sheet for each financial year, your GST reports for each BAS or GST return, payroll reports, and lists of your customers, suppliers, items and unpaid invoices. Save them as PDF or spreadsheet files in a folder you back up, and keep them for as long as the ATO or Inland Revenue asks you to keep business records.</p>
HTML,
    ],

    [
      'h2' => 'Your three real options',
      'anchor' => 'your-options',
      'html' => <<<'HTML'
{{illustration:compare-scale}}
<p>There is no single right answer. There are three honest paths, and the best one depends on how you use AccountRight today.</p>
<h3>Option 1: move online with MYOB</h3>
<p>This is the path MYOB recommends, and it's the right one if you run payroll in AccountRight, your accountant works in your file, or more than one person keeps the books. You keep the program you know, and AccountRight walks you through the upload. The cost is an ongoing subscription to AccountRight Plus or Premier, or a move to MYOB Business, and your books then live with MYOB rather than on your computer.</p>
<h3>Option 2: Server Edition, for now</h3>
<p>If you need a few more months, for example to finish the financial year in the file you have, Server Edition lets you keep working offline. Treat it as a bridge with an end date you don't control, and use the time to choose between the other two options.</p>
<h3>Option 3: switch to desktop software that keeps your books on your computer</h3>
<p>If keeping your books on your own machine is the reason you chose AccountRight, other desktop programs still work that way. Our guide to <a href="/offline-accounting-software/">offline accounting software</a> compares them. The next section covers the one built by the makers of this site.</p>
HTML,
    ],

    [
      'h2' => 'Keeping your books on your own computer with Argo Books',
      'anchor' => 'stay-local',
      'html' => <<<'HTML'
<p>Argo Books is a desktop accounting app for Windows, macOS and Linux. Your books are a file on your own computer, and your everyday work, entering sales and expenses, managing inventory, creating invoices and running reports, carries on with no internet connection. Since you are reading this on its site, weigh the mention with that in mind.</p>
<p>For Australian and New Zealand businesses it covers the tax side most small businesses need:</p>
<ul>
<li><strong>GST tax codes</strong> for each country: GST, GST-free and input taxed in Australia, or GST, zero-rated and exempt in New Zealand, along with exports and business entertainment.</li>
<li><strong>The BAS, filled in from your books.</strong> G1, 1A and 1B in whole dollars for Simpler BAS, or G2, G3, G10 and G11 and the ATO's calculation worksheet if you use full reporting.</li>
<li><strong>The New Zealand GST return,</strong> boxes 5 to 15, filled in from your books.</li>
<li><strong>Year-end figures</strong> on the business and professional items schedule in Australia or the IR3B in New Zealand, and the taxable payments annual report for Australian businesses that pay contractors.</li>
</ul>
<p>It doesn't lodge anything for you: it tells you which number goes in which box, and you lodge with the ATO or file with Inland Revenue yourself.</p>
<p>Now the limits, because they matter for AccountRight users in particular. Argo Books has no Australian or New Zealand payroll, so if you pay staff in AccountRight you will need a separate payroll service. It imports bank statements instead of keeping a live bank feed. It's built for one person doing the books, not several people working in the same file at once. And because your data is on your computer, backing it up is your job, just as it was with an offline AccountRight file.</p>
<p>The free tier has no time limit and covers {argo_free_invoice_limit} invoices and {argo_free_receipt_scan_limit} receipt scans a month. Premium is ${argo_premium_monthly} CAD a month or ${argo_premium_yearly} a year and adds unlimited invoices. If you stop paying for Premium, you go back to the free tier and your records stay on your computer.</p>
HTML,
    ],

    [
      'h2' => 'How to move from AccountRight to Argo Books',
      'anchor' => 'move-your-data',
      'html' => <<<'HTML'
{{illustration:spreadsheet-to-books}}
<p>Argo Books imports from MYOB AccountRight. Download Argo Books, create your company with Australia or New Zealand as its country, and add your GST registration. Then open the File menu, choose Import, then MYOB AccountRight, and follow the steps it shows.</p>
<p>Do the move while you still have a version of AccountRight that opens your company file: Server Edition or the previous version for an offline file, or PC Edition or a web browser for an online one. That way you can check the result against AccountRight and save any report you forgot.</p>
<ol>
<li><strong>Pick a start date.</strong> The first day of a GST period is cleanest, and the start of a financial year is cleanest of all: 1 July in Australia, or 1 April for most New Zealand businesses. Each BAS or GST return then comes from one program.</li>
<li><strong>Import.</strong> Bring across your records, then your bank transactions from the start date through the <a href="/features/bank-statement-import/">bank statement import</a>, from a CSV, Excel or PDF statement.</li>
<li><strong>Check.</strong> Compare your customers, suppliers and unpaid invoices with the reports you saved from AccountRight.</li>
<li><strong>Run one period.</strong> At the end of your first GST period, open <strong>See the form</strong> in Argo Books and compare it with what you would have lodged from AccountRight.</li>
</ol>
<p>Keep your saved reports and your old .myox file with your records once you are done. They are the history of the years before your start date.</p>
HTML,
    ],

    [
      'h2' => 'Is this the right move for you?',
      'anchor' => 'is-it-right',
      'html' => <<<'HTML'
<p>To keep this honest, here is who each path actually suits.</p>
<ul>
<li><strong>Move online with MYOB</strong> if you pay staff through AccountRight, your accountant or bookkeeper works in your file, or several people keep the books. The subscription buys real things in that case.</li>
<li><strong>Use Server Edition</strong> only to buy time, for example to close off a financial year, and plan your next step while it still works.</li>
<li><strong>Move to a desktop tool like Argo Books</strong> if you do the books yourself, your week is invoices, expenses, receipts and GST, you have no staff, and you would rather your records stayed on your own computer than moved to someone else's servers.</li>
</ul>
<p>The end of offline AccountRight is a nuisance if you liked your file where it was. It's also a good moment to ask what you actually use. If the answer is the everyday books and your GST, you may find that something simpler and cheaper does the job, with your records still in your own hands.</p>
HTML,
    ],

  ],

  'callout_after_section_index' => 4,

  'tool_callout_text' => 'Argo Books is free to try, keeps your books on your own computer, and imports from MYOB AccountRight.',
  'tool_callout_cta' => 'Try Argo Books for free',
  'tool_callout_url' => '/downloads/',

  'faqs' => [
    [
      'q' => 'Can I still use MYOB AccountRight offline?',
      'a' => 'Not in the current version. MYOB says working offline in AccountRight desktop ended on 17 June 2026, and AccountRight PC Edition now shows only online files. AccountRight Server Edition can still open offline files for the short term, but MYOB does not recommend it, says it will stop working in the near future, and gives it no security updates or new features.',
    ],
    [
      'q' => 'What is AccountRight Server Edition?',
      'a' => 'It is a separate edition of AccountRight that opens offline company files only. MYOB offers it as a temporary solution for people who are not ready to move online. You can install it alongside PC Edition on the same computer. MYOB says it will stop working in the near future and that it cannot guarantee support for it, so it is best used to buy time rather than to keep running your business.',
    ],
    [
      'q' => 'Do I need an MYOB subscription to keep using AccountRight?',
      'a' => 'To work online, yes. MYOB says you need the latest AccountRight and an MYOB subscription, and that moving an offline file online needs an AccountRight Plus or Premier subscription. Standard and Basics users can upgrade to Plus or Premier during the upload, or move to MYOB Business Pro or Lite. Plus includes one online company file and Premier includes two.',
    ],
    [
      'q' => 'Can I still open an old offline AccountRight backup?',
      'a' => 'Yes, with the right version. MYOB says the current AccountRight cannot open offline company files, so to restore an offline backup just to view it, you need the previous AccountRight version. The current version can restore an offline backup over an existing online file, which replaces that online file with the backed up one.',
    ],
    [
      'q' => 'Can I import my MYOB AccountRight data into Argo Books?',
      'a' => 'Yes. In Argo Books, open the File menu, choose Import, then MYOB AccountRight, and follow the steps it shows. Do it while you still have a version of AccountRight that opens your file, so you can check the result and save the yearly reports you want to keep. The start of a GST period or financial year is the easiest time to switch.',
    ],
    [
      'q' => 'Does Argo Books do Australian or New Zealand payroll?',
      'a' => 'No. Argo Books\' payroll does not cover Australia or New Zealand. If you pay staff through AccountRight, you would need a separate payroll service after moving, so for most businesses with employees, moving online with MYOB is the simpler choice.',
    ],
  ],

  'related_niche_slugs' => [
    'australia',
    'freelance',
    'contractor',
  ],

  'related_article_slugs' => [
    'moving-off-xero',
    'offline-accounting-software',
    'accounting-software-for-windows',
    'one-time-purchase-vs-subscription-accounting-software',
  ],
];
