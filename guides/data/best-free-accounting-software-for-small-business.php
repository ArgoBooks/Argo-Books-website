<?php
// guides/data/best-free-accounting-software-for-small-business.php
// See guides/data/_template.php for schema.

return [

  'slug' => 'best-free-accounting-software-for-small-business',

  'h1' => 'Best free accounting software for small business',

  'meta_title' => 'Best Free Accounting Software for Small Business (December 2026)',

  'meta_description' => 'Nine free accounting tools compared in December 2026: Wave, Zoho Books, Argo Books, GnuCash, Manager.io, ZipBooks, Akaunting, Odoo and Invoice Ninja. Real limits, prices in CAD.',

  'schema_type' => 'Article',

  // Guides hub: category + ordering (lower hub_weight lists first).
  'category' => 'choosing-software',
  'hub_weight' => 5,

  'published' => '2026-06-01',

  'updated' => '2026-12-26',

  'reading_time_min' => 18,

  'total_time_iso8601' => null,

  // Feeds the ItemList structured data. Each anchor is the id of that product's heading in the "one by one" section.
  'item_list' => [
    ['name' => 'Wave', 'anchor' => 'wave'],
    ['name' => 'Zoho Books', 'anchor' => 'zoho-books'],
    ['name' => 'Argo Books', 'anchor' => 'argo-books'],
    ['name' => 'Manager.io', 'anchor' => 'manager-io'],
    ['name' => 'GnuCash', 'anchor' => 'gnucash'],
    ['name' => 'ZipBooks', 'anchor' => 'zipbooks'],
    ['name' => 'Akaunting', 'anchor' => 'akaunting'],
    ['name' => 'Odoo', 'anchor' => 'odoo'],
    ['name' => 'Invoice Ninja', 'anchor' => 'invoice-ninja'],
  ],

  'intro_html' => <<<'HTML'
<p><strong>Updated December 2026.</strong> Nine accounting tools still have a plan a small business can use for free with no time limit: Wave, Zoho Books, Argo Books, Manager.io, GnuCash, ZipBooks, Akaunting, Odoo and Invoice Ninja. QuickBooks Online, Xero and FreshBooks are not on the list, because none of them has a free plan, only a trial.</p>
<p>The free plans fail in different places. Some cap invoices, some cap revenue, some leave out bank feeds or receipt scanning, and some only run in a browser. Every limit below was checked against the vendor's own pricing or help pages in December 2026, and the sources are listed at the end. Prices are in Canadian dollars. Where a vendor publishes in US dollars, the price has been converted and the US figure is given too.</p>
HTML,

  'sections' => [

    [
      'h2' => 'The short answer',
      'anchor' => 'short-answer',
      'html' => <<<'HTML'
<ul>
<li><strong>Best free plan in the cloud, if you invoice a lot:</strong> Wave. No cap on invoices. Since June 2026 the free Starter plan has no automatic bank import and no extra users, so you enter transactions yourself or pay for Pro.</li>
<li><strong>Most features free, if your revenue is small:</strong> Zoho Books. Recurring invoices and 50 receipt scans a month, as long as revenue stays under C$50,000 a year.</li>
<li><strong>Best free desktop app in plain language:</strong> Argo Books. Runs on Windows, Mac and Linux, works offline, and includes receipt scanning and inventory. The free plan stops at {argo_free_invoice_limit} invoices a month.</li>
<li><strong>Best free option if you know double-entry bookkeeping:</strong> Manager.io desktop edition, with no time or usage limits, or GnuCash, which is open source and has no paid version at all.</li>
<li><strong>Best free option for a team that needs many users:</strong> Odoo's One App Free plan, which allows unlimited users on one app.</li>
<li><strong>Best for invoicing only, not full books:</strong> Invoice Ninja, free for up to 5 clients.</li>
<li><strong>Best if you want to host it yourself:</strong> Akaunting, free to install on your own server.</li>
</ul>
HTML,
    ],

    [
      'h2' => 'Free accounting software compared',
      'anchor' => 'at-a-glance',
      'html' => <<<'HTML'
<p>The first table shows what each free plan gives you and where it stops. The second shows where each tool runs and where your books are kept. "First paid plan" is the regular monthly price in Canadian dollars, without introductory discounts.</p>
<h3>What the free plan includes</h3>
<table>
<thead>
<tr><th>Tool</th><th>Invoices on the free plan</th><th>Other free plan limits</th><th>Bank transactions</th><th>Receipt scanning</th><th>Payroll</th><th>First paid plan (CAD/mo)</th></tr>
</thead>
<tbody>
<tr><td><strong>Wave</strong></td><td>Unlimited</td><td>One user. Card payments cost 2.9% + $0.60 each</td><td>Entered by hand or uploaded. Automatic import is Pro only</td><td>Add-on, ${wave_receipt_addon} a month</td><td>Paid add-on</td><td>${wave_pro} Pro</td></tr>
<tr><td><strong>Zoho Books</strong></td><td>1,000 a year</td><td>Revenue under C$50,000 a year. 1 user plus your accountant</td><td>No bank feeds on the free plan</td><td>50 a month</td><td>Separate paid product</td><td>${zoho-books_standard} Standard, billed yearly</td></tr>
<tr><td><strong>Argo Books</strong></td><td>{argo_free_invoice_limit} a month</td><td>No limit on products, customers or sales. No time limit</td><td>Imports bank statements. No live feed</td><td>{argo_free_receipt_scan_limit} a month</td><td>Canada, the US, India, Ireland, Singapore and South Africa, on Premium with payroll</td><td>${argo_premium_monthly} Premium</td></tr>
<tr><td><strong>Manager.io</strong> (desktop)</td><td>Unlimited</td><td>One user</td><td>Imports bank statement files</td><td>No</td><td>Payslips included. You set up the deductions</td><td>${manager_cloud} for the cloud edition</td></tr>
<tr><td><strong>GnuCash</strong></td><td>Unlimited</td><td>None. Open source, no paid version</td><td>Imports QIF, OFX and CSV files</td><td>No</td><td>No</td><td>No paid plan</td></tr>
<tr><td><strong>ZipBooks</strong></td><td>Unlimited</td><td>No team members. Card payments through Square or PayPal</td><td>1 bank account connected</td><td>No</td><td>Through Gusto (US only)</td><td>${zipbooks_smarter} Smarter</td></tr>
<tr><td><strong>Akaunting</strong> (self-hosted)</td><td>1,000</td><td>1 company, 1 user plus your accountant. Every add-on app is paid</td><td>Imports bank transactions. Bank feeds are a paid app</td><td>Paid app</td><td>Paid app</td><td>About ${akaunting_onprem_premium_yearly} a year (US$72)</td></tr>
<tr><td><strong>Odoo</strong> (One App Free)</td><td>Unlimited</td><td>One app only, unlimited users. Your accountant counts as a paid user</td><td>Imports bank statements. Live bank sync depends on your country and bank</td><td>Uses prepaid credits</td><td>Separate app, paid plan</td><td>${odoo_standard} per user, Standard</td></tr>
<tr><td><strong>Invoice Ninja</strong></td><td>Unlimited</td><td>5 clients. Invoice Ninja branding stays on</td><td>Bank sync on Enterprise only</td><td>No</td><td>No</td><td>${invoice-ninja_pro} Pro</td></tr>
</tbody>
</table>
<h3>Where it runs and where your data lives</h3>
<table>
<thead>
<tr><th>Tool</th><th>Runs on</th><th>Works offline</th><th>Where your data is stored</th><th>Best for</th></tr>
</thead>
<tbody>
<tr><td><strong>Wave</strong></td><td>Browser, iPhone and Android apps</td><td>No</td><td>Wave's servers</td><td>Sole operators who invoice a lot and don't mind typing in transactions</td></tr>
<tr><td><strong>Zoho Books</strong></td><td>Browser, phone apps, desktop app</td><td>No</td><td>Zoho's servers</td><td>Small businesses under C$50,000 in revenue, especially ones already using Zoho</td></tr>
<tr><td><strong>Argo Books</strong></td><td>Windows, Mac, Linux</td><td>Yes</td><td>Your own computer</td><td>Owners who want plain language, receipt scanning and inventory, with the books on their own machine</td></tr>
<tr><td><strong>Manager.io</strong> (desktop)</td><td>Windows, Mac, Linux</td><td>Yes</td><td>Your own computer</td><td>One person who knows double-entry and wants no limits</td></tr>
<tr><td><strong>GnuCash</strong></td><td>Windows, Mac, Linux</td><td>Yes</td><td>Your own computer</td><td>People comfortable with accounting terms who never want to pay</td></tr>
<tr><td><strong>ZipBooks</strong></td><td>Browser, phone app</td><td>No</td><td>ZipBooks' servers</td><td>A small US service business that needs one bank feed for free</td></tr>
<tr><td><strong>Akaunting</strong> (self-hosted)</td><td>Browser, on a server you run</td><td>Only if the server is on your own network</td><td>Your own server</td><td>Someone technical who wants to host their own books</td></tr>
<tr><td><strong>Odoo</strong> (One App Free)</td><td>Browser, phone apps</td><td>No</td><td>Odoo's servers</td><td>A team that needs many logins and may add more Odoo apps later</td></tr>
<tr><td><strong>Invoice Ninja</strong></td><td>Browser, Windows, Mac, Linux, iPhone and Android apps</td><td>No</td><td>Invoice Ninja's servers, or yours if you host it</td><td>Freelancers with a few clients who only need invoices and payments</td></tr>
</tbody>
</table>
<p>For context, the cheapest paid plans from the big names are ${quickbooks_lite} a month for QuickBooks Online Lite, ${xero_starter} for Xero Starter (20 invoices and 5 bills a month) and ${freshbooks_lite} for FreshBooks Lite (5 clients). If you're in Canada, our guide to <a href="/free-accounting-software-canada/">free accounting software in Canada</a> looks at the same question from a Canadian point of view.</p>
HTML,
    ],

    [
      'h2' => 'The free options, one by one',
      'anchor' => 'the-options',
      'html' => <<<'HTML'
<p>The tables give the hard limits. This is what each one is like to live with, who it suits, and when to pick something else. The order follows how broad each tool's appeal is.</p>

<h3 id="wave">1. Wave</h3>
<p><strong>Best for:</strong> sole operators and small service businesses that send a lot of invoices and are happy to enter bank transactions themselves.</p>
<ul>
<li><strong>Free plan:</strong> Starter has unlimited invoices, estimates, bills and bookkeeping records, with no time limit.</li>
<li><strong>What changed in 2026:</strong> on June 1, 2026, Wave moved its older free accounts (Canadian businesses created before January 29, 2024 and US businesses created before February 5, 2024) onto the Starter plan. On Starter, automatic bank imports and extra users, such as your accountant, need Pro. Receipt capture is a paid add-on at ${wave_receipt_addon} a month or ${wave_receipt_addon_yearly} a year.</li>
<li><strong>Paid plan:</strong> Pro is ${wave_pro} a month (US$19) and adds automatic bank imports, late payment reminders and more users.</li>
<li><strong>Payroll:</strong> a paid add-on. In Canada it is ${wave-payroll_payroll} a month plus $6 per employee paid, and it is not available in Quebec.</li>
<li><strong>Pick something else if:</strong> you want your bank feed or your accountant on the books for free, or you need to work without internet.</li>
</ul>

<h3 id="zoho-books">2. Zoho Books</h3>
<p><strong>Best for:</strong> small businesses with revenue under C$50,000 a year that want the most complete free cloud plan, especially if they already use other Zoho apps.</p>
<ul>
<li><strong>Free plan:</strong> 1,000 invoices a year, recurring invoices, online payments, 50 receipt scans a month, one user plus your accountant.</li>
<li><strong>The limit that matters:</strong> the plan is only free while your revenue for the financial year stays under C$50,000. Bank feeds start on Standard.</li>
<li><strong>Paid plan:</strong> Standard is ${zoho-books_standard} a month billed yearly, or C$20 billed monthly.</li>
<li><strong>Payroll:</strong> sold separately as Zoho Payroll, which launched in Canada in December 2025.</li>
<li><strong>Pick something else if:</strong> you are close to the revenue cap, or you want your books stored on your own computer.</li>
</ul>

<h3 id="argo-books">3. Argo Books</h3>
<p><strong>Best for:</strong> small business owners who want plain language instead of accounting terms, receipt scanning and inventory included, and their books on their own computer.</p>
<ul>
<li><strong>Free plan:</strong> {argo_free_invoice_limit} invoices and {argo_free_receipt_scan_limit} AI receipt scans a month, card payments on invoices, and no limit on products, customers or sales. No time limit and no card needed.</li>
<li><strong>Where it runs:</strong> a desktop app for Windows, macOS and Linux. Your data stays on your computer and the app works without internet.</li>
<li><strong>Paid plan:</strong> Premium is ${argo_premium_monthly} CAD a month or ${argo_premium_yearly} CAD a year. It adds unlimited invoices, {argo_receipt_scan_limit} receipt scans a month, and revenue forecasts. Premium with payroll, at ${argo_premium_payroll_monthly} CAD a month, adds payroll for Canada, the US, India, Ireland, Singapore and South Africa. You can try Premium free for 14 days without a card.</li>
<li><strong>Payroll:</strong> Canada (CPP, EI and T4s), the US (tax withholding and W-2s), India (PF, ESI and TDS), Ireland (PAYE, USC and PRSI), Singapore (CPF) and South Africa (PAYE and UIF), on Premium with payroll.</li>
<li><strong>Pick something else if:</strong> you need a live bank feed, a phone app, or payroll outside Canada, the US, India, Ireland, Singapore and South Africa. Bank data comes in by importing a statement.</li>
</ul>
<p>Argo Books is our product, so weigh this entry with that in mind. The <a href="/compare/argo-books-vs-wave/">Argo Books vs Wave</a> comparison goes into more detail.</p>

<h3 id="manager-io">4. Manager.io</h3>
<p><strong>Best for:</strong> one person who understands double-entry bookkeeping and wants a full accounting package with no limits for free.</p>
<ul>
<li><strong>Free plan:</strong> the desktop edition is free with no time limits, no usage limits and no ads. It runs on Windows, Mac and Linux and saves your books in a file on your computer.</li>
<li><strong>Paid plan:</strong> the cloud edition is ${manager_cloud} a month (US$59) and adds unlimited users and browser access from a phone.</li>
<li><strong>Payroll:</strong> payslips are included, but you set up the earnings and deductions yourself.</li>
<li><strong>Pick something else if:</strong> you don't know what a journal entry is, or more than one person needs to work on the books.</li>
</ul>

<h3 id="gnucash">5. GnuCash</h3>
<p><strong>Best for:</strong> people comfortable with software and accounting terms who never want to pay for anything.</p>
<ul>
<li><strong>Free plan:</strong> everything. GnuCash is open source under the GPL licence with no paid version. It does full double-entry accounting, invoices and bills, and it is still updated several times a year (version 5.17 came out in September 2026).</li>
<li><strong>Where it runs:</strong> Windows, macOS and Linux, offline, with your data on your computer.</li>
<li><strong>Payroll:</strong> none built in.</li>
<li><strong>Pick something else if:</strong> you want receipt scanning, a modern interface, or a support line. Help comes from documentation and community mailing lists.</li>
</ul>

<h3 id="zipbooks">6. ZipBooks</h3>
<p><strong>Best for:</strong> a small US service business that wants simple invoicing with one bank account connected for free.</p>
<ul>
<li><strong>Free plan:</strong> Starter has unlimited invoices, customers and vendors, card payments through Square or PayPal, basic reports and one connected bank account.</li>
<li><strong>Paid plan:</strong> Smarter is ${zipbooks_smarter} a month (US$15) and adds recurring invoices, reminders, more bank accounts, time tracking and 5 team members.</li>
<li><strong>Payroll:</strong> through a Gusto connection, which is a US service.</li>
<li><strong>Pick something else if:</strong> you're outside the US, or more than one person needs access.</li>
</ul>

<h3 id="akaunting">7. Akaunting</h3>
<p><strong>Best for:</strong> someone technical who wants to run accounting on their own server.</p>
<ul>
<li><strong>Free plan:</strong> the self-hosted Standard plan is free for 1 company, 1 user plus your accountant and 1,000 invoices, with community support. You need a server with PHP and a database to install it.</li>
<li><strong>What costs extra:</strong> no apps are included on any plan. Double-entry, bank feeds, payroll, inventory and receipt scanning are all apps you buy separately. There is no free cloud plan; cloud Standard is ${akaunting_cloud_standard} a month (US$12).</li>
<li><strong>Paid plan:</strong> self-hosted Premium is about ${akaunting_onprem_premium_yearly} a year (US$72) for 10 companies and 10 users.</li>
<li><strong>Pick something else if:</strong> you don't want to run a server, or you need features that are paid apps here but free elsewhere.</li>
</ul>

<h3 id="odoo">8. Odoo</h3>
<p><strong>Best for:</strong> a growing team that needs many logins and may later add more of Odoo's business apps.</p>
<ul>
<li><strong>Free plan:</strong> One App Free gives you one app, such as Invoicing or Accounting, for unlimited users on Odoo's hosting, free for as long as you use only that one app.</li>
<li><strong>What costs extra:</strong> installing a second app moves you to Standard at ${odoo_standard} per user a month. Bill and receipt scanning uses prepaid credits. A third-party accountant who logs in counts as a paying user.</li>
<li><strong>Payroll:</strong> a separate app, so it needs a paid plan.</li>
<li><strong>Pick something else if:</strong> you want something simple to learn, or you need payroll without paying per user.</li>
</ul>

<h3 id="invoice-ninja">9. Invoice Ninja</h3>
<p><strong>Best for:</strong> freelancers with a handful of clients who need invoices, payments and expense tracking but not full books.</p>
<ul>
<li><strong>Free plan:</strong> unlimited invoices for up to 5 clients, with Invoice Ninja branding on your invoices. Apps for Windows, Mac, Linux, iPhone and Android.</li>
<li><strong>Paid plan:</strong> Pro is ${invoice-ninja_pro} a month (US$14) or ${invoice-ninja_pro_yearly} a year, and removes the client limit and the branding. You can also host the code on your own server.</li>
<li><strong>Payroll:</strong> none.</li>
<li><strong>Pick something else if:</strong> you need a balance sheet, sales tax reports or anything beyond invoicing.</li>
</ul>

<h3>A spreadsheet</h3>
<p>Worth naming. For the smallest business, a separate bank account and a simple spreadsheet cost nothing and are a complete system. The trade-off is all the typing, which stops working once the volume climbs. A <a href="/free-bookkeeping-spreadsheet-templates/">free bookkeeping spreadsheet template</a> is a fair place to start.</p>
HTML,
    ],

    [
      'h2' => 'What "free" actually means in accounting software',
      'anchor' => 'what-free-means',
      'html' => <<<'HTML'
<p>Before you commit your books to anything, know which kind of free you're signing up for, because moving accounting data between tools later is real work.</p>
<ul>
<li><strong>Free plan, no time limit.</strong> A product the company keeps free and makes money on elsewhere: card payments, payroll, add-ons or a paid upgrade. Wave, Zoho Books, Argo Books, ZipBooks, Odoo and Invoice Ninja work this way. There are limits, but no clock.</li>
<li><strong>Free trial.</strong> Full access for 14 or 30 days, then it stops and you pay. QuickBooks Online, Xero and FreshBooks only offer this. A "free" tool that asks for a card up front is usually a trial.</li>
<li><strong>Open source or self-hosted.</strong> Free because the code is published and you run it yourself. GnuCash and Akaunting work this way, and Manager.io's desktop edition is free in a similar spirit. You handle installation, updates and backups, and help comes from documentation and forums rather than a support line.</li>
</ul>
<p>When you read "free" on a sales page, find out which of these it is before you load a year of transactions into it.</p>
HTML,
    ],

    [
      'h2' => 'Who free accounting software works for',
      'anchor' => 'who-free-works-for',
      'html' => <<<'HTML'
<p>Free isn't a starter trap you're meant to grow out of quickly. For a large share of small businesses it's the right permanent answer. The clearest signs you can run on free for years:</p>
<ul>
<li><strong>You're a sole operator or a very small team.</strong> One to a few people, where nobody's full-time job is the books.</li>
<li><strong>You don't run payroll, or you run it separately.</strong> Payroll is the feature that most often forces a paid plan, because it depends on your region and is rarely free.</li>
<li><strong>Your invoicing and expenses are simple.</strong> You send invoices, track costs, and want clean records at tax time, without several companies or currencies.</li>
<li><strong>You're early and watching every dollar.</strong> Starting free and upgrading later, if you ever need to, costs you nothing.</li>
</ul>
{{illustration:coins}}
<p>If that's you, free isn't second best. It's the correct choice, and the question is which free tool, not whether to pay.</p>
HTML,
    ],

    [
      'h2' => 'The catch, safety and other common questions',
      'anchor' => 'common-questions',
      'html' => <<<'HTML'
<h3>What's the catch with free accounting software?</h3>
<p>The company makes its money somewhere else, and that's where you pay. Usually it's card processing fees on invoices your clients pay online, paid add-ons such as Wave's receipt capture or payroll, or a cap that moves you to the first paid plan once your business grows, such as Zoho's revenue limit or Argo Books' monthly invoice limit. Free plans also change: Wave's free plan lost automatic bank imports and extra users in June 2026. With open-source tools like GnuCash the catch is your time, because the software assumes you know how accounts and journal entries work.</p>
<h3>Is free accounting software safe?</h3>
<p>From a known company, yes. A free cloud plan usually runs on the same servers and security as the paid plans from the same vendor. The two real risks are different. First, the vendor can change what the free plan includes, so pick a tool that lets you export your data. Second, with a desktop tool your books live on your own computer, so their safety depends on you keeping a backup somewhere else. Download any desktop app from the developer's own site, never from a mirror.</p>
<h3>Is there free bookkeeping software, or only accounting software?</h3>
<p>They're the same tools. Bookkeeping is recording what came in and what went out; accounting software does that and turns it into reports. Every tool above handles day-to-day bookkeeping on its free plan, except Invoice Ninja, which stops at invoices and expenses.</p>
<h3>What other free software does a small business need?</h3>
<p>Less than you'd think. Most of the tools above also send invoices, so you rarely need a separate invoicing app. Our guide to the <a href="/best-invoicing-software-for-small-business/">best invoicing software for small business</a> covers invoice-only tools if you want one, and the <a href="/best-free-ai-receipt-scanner/">best free AI receipt scanners</a> guide covers receipts. Beyond that, a separate business bank account and a spreadsheet for planning cover most of what a sole operator needs in year one.</p>
HTML,
    ],

    [
      'h2' => 'What to check before you commit',
      'anchor' => 'what-to-check',
      'html' => <<<'HTML'
<p>Free tools differ most in the places that bite later. Before you build your books on one, check:</p>
<ul>
<li><strong>The real limits.</strong> Invoices per month or per year, number of clients, users, or a revenue cap. That number, for your business, decides whether the tool is actually free for you.</li>
<li><strong>Export.</strong> Can you get your data out, and in what format? A tool you can leave is a tool you can safely join.</li>
<li><strong>Bank transactions.</strong> Whether they arrive by themselves, by importing a statement, or by typing them in makes the biggest difference to how long your books take each month.</li>
<li><strong>Payroll.</strong> If you pay staff, check whether payroll exists for your country and what it costs.</li>
<li><strong>Your accountant.</strong> Ask which tools they're happy to work with before you pick, and whether they need their own login. On Wave's free plan they can't have one, and on Odoo they count as a paid user.</li>
<li><strong>Where the data lives.</strong> Cloud, your own computer, or your own server. A personal call, but you should know the answer for something holding your financial records.</li>
</ul>
HTML,
    ],

    [
      'h2' => 'When free stops being enough',
      'anchor' => 'when-to-pay',
      'html' => <<<'HTML'
<p>Free is the right answer until it isn't, and the signs are specific. Paid software starts paying for itself when:</p>
<ul>
<li><strong>You need payroll</strong> for staff, in your region, inside the books.</li>
<li><strong>You've hit the free plan's caps</strong> on invoices, clients, users or revenue, and you're working around them.</li>
<li><strong>You want automation</strong> like recurring billing, automatic payment reminders, or bank feeds that the free plan doesn't include.</li>
<li><strong>Your tax situation got complex</strong>, with several currencies, several companies, or reports a free tool can't produce.</li>
</ul>
{{illustration:compare-scale}}
<p>If one or two of those describe you, compare paid options, starting with the guide to the <a href="/best-quickbooks-alternatives/">best QuickBooks alternatives</a>. If none of them describe you, stay free and put the money to work elsewhere.</p>
HTML,
    ],

    [
      'h2' => 'Sources',
      'anchor' => 'sources',
      'html' => <<<'HTML'
<p>Each vendor's own page, checked in December 2026. Prices published in US dollars were converted at 1 USD = 1.42 CAD and rounded.</p>
<ul>
<li>Wave: <a href="https://www.waveapps.com/pricing" rel="noopener" target="_blank">waveapps.com/pricing</a>, <a href="https://support.waveapps.com/hc/en-us/articles/26449863006612-FAQ-Plans-for-legacy-businesses" rel="noopener" target="_blank">Wave Help Center, FAQ: Plans for legacy businesses</a>, and <a href="https://support.waveapps.com/hc/en-us/articles/36228345826068" rel="noopener" target="_blank">Wave Help Center, payroll pricing</a></li>
<li>Zoho Books: <a href="https://www.zoho.com/ca/books/pricing/" rel="noopener" target="_blank">zoho.com/ca/books/pricing</a>, and <a href="https://blog.zoho.com/index.php/payroll/payroll-software-for-canada.html" rel="noopener" target="_blank">Zoho Payroll is now available in Canada</a></li>
<li>Argo Books: <a href="/pricing/">argorobots.com/pricing</a></li>
<li>Manager.io: <a href="https://www.manager.io/" rel="noopener" target="_blank">manager.io</a></li>
<li>GnuCash: <a href="https://www.gnucash.org/" rel="noopener" target="_blank">gnucash.org</a></li>
<li>ZipBooks: <a href="https://zipbooks.com/pricing/" rel="noopener" target="_blank">zipbooks.com/pricing</a></li>
<li>Akaunting: <a href="https://akaunting.com/plans-on-premise" rel="noopener" target="_blank">akaunting.com/plans-on-premise</a> and <a href="https://akaunting.com/pricing" rel="noopener" target="_blank">akaunting.com/pricing</a></li>
<li>Odoo: <a href="https://www.odoo.com/pricing" rel="noopener" target="_blank">odoo.com/pricing</a> and <a href="https://www.odoo.com/documentation/18.0/applications/finance/accounting/vendor_bills/invoice_digitization.html" rel="noopener" target="_blank">Odoo documentation, document digitization</a></li>
<li>Invoice Ninja: <a href="https://invoiceninja.com/pricing-plans/" rel="noopener" target="_blank">invoiceninja.com/pricing-plans</a></li>
</ul>
<p>Free plans change. Check the vendor's own pricing page before you move a year of books into one, and if something here is out of date, <a href="/contact-us/">tell us</a> and we'll fix it.</p>
HTML,
    ],

  ],

  'callout_after_section_index' => 2,

  'tool_callout_text' => 'Argo Books is free to download, with a free plan that has no time limit and includes receipt scanning and inventory. Try it before you decide.',
  'tool_callout_cta' => 'Try Argo Books for free',
  'tool_callout_url' => '/downloads/',

  'faqs' => [
    [
      'q' => 'What is the best free accounting software for a small business in 2026?',
      'a' => 'It depends on where the free plan stops for you. Wave has no invoice cap but no automatic bank import on its free plan. Zoho Books has the most features free as long as revenue stays under C$50,000 a year. Argo Books is the plain-language desktop option, with receipt scanning and inventory and {argo_free_invoice_limit} invoices a month free. Manager.io and GnuCash have no limits at all if you know double-entry bookkeeping.',
    ],
    [
      'q' => 'Is Wave still free in 2026?',
      'a' => 'Yes. Wave Starter is still free, with unlimited invoices, estimates and bills. Since June 1, 2026, Starter accounts need the Pro plan, at {wave_pro} CAD a month, for automatic bank imports and for adding other users such as an accountant. Receipt capture is a paid add-on on Starter at {wave_receipt_addon} CAD a month.',
    ],
    [
      'q' => 'Which free accounting software works offline?',
      'a' => 'Argo Books, Manager.io desktop edition and GnuCash all run on Windows, Mac and Linux and keep your books on your own computer, so they work without internet. Wave, Zoho Books, ZipBooks, Odoo and Invoice Ninja run on their own servers and need a connection.',
    ],
    [
      'q' => 'Which free accounting software includes payroll?',
      'a' => 'None of the free plans includes full payroll with tax deductions worked out for you. Manager.io includes payslips for free, but you set up the deductions yourself. Wave sells payroll as an add-on, Zoho sells Zoho Payroll separately, Odoo and Akaunting sell it as an app, and Argo Books includes payroll for Canada, the US, India, Ireland, Singapore and South Africa on Premium with payroll at {argo_premium_payroll_monthly} CAD a month.',
    ],
    [
      'q' => 'Is there free accounting software with receipt scanning?',
      'a' => 'Yes, two. Zoho Books includes 50 receipt scans a month on its free plan, and Argo Books includes {argo_free_receipt_scan_limit} AI receipt scans a month on its free plan. Wave sells receipt capture as an add-on, Odoo charges prepaid credits per scan, and Akaunting sells it as an app.',
    ],
    [
      'q' => 'Does QuickBooks have a free plan?',
      'a' => 'No. QuickBooks Online has a free trial but no free plan. Its cheapest Canadian plan, Lite, is {quickbooks_lite} CAD a month at the regular price. Xero and FreshBooks also have no free plan.',
    ],
    [
      'q' => 'Can I run a real business on free accounting software?',
      'a' => 'Yes, many do for years. The limit is not the size of the business so much as its shape. A sole operator or small team that sends invoices, tracks expenses, and does not run payroll can stay on a free plan. Free stops being enough when you need payroll, hit the plan caps, want automation like recurring billing and bank feeds, or your tax situation gets complex with several currencies or companies.',
    ],
    [
      'q' => 'Is this article biased toward Argo Books?',
      'a' => 'Partly, and you should read it that way. It is on the Argo Books site, and Argo Books is one of the options listed. We tried to keep it fair: Argo Books is not listed first, the tables show its limits next to everyone else\'s, every competitor is described with real strengths and a clear "best for", every fact is linked to the vendor\'s own page, and a spreadsheet is named as a fair free option too. If your answer turns out to be Wave, GnuCash or a spreadsheet, that is a real answer.',
    ],
  ],

  'related_niche_slugs' => [
    'freelance',
    'consultant',
    'contractor',
  ],

  'related_article_slugs' => [
    'free-accounting-software-canada',
    'best-quickbooks-alternatives',
    'best-free-ai-receipt-scanner',
  ],
];
