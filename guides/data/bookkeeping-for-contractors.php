<?php
// guides/data/bookkeeping-for-contractors.php
// See guides/data/_template.php for schema.

return [

  'slug' => 'bookkeeping-for-contractors',

  'h1' => 'Bookkeeping for contractors and subcontractors: a simple guide',

  'meta_title' => 'Bookkeeping for Contractors and Subcontractors (2026)',

  'meta_description' => 'Bookkeeping for contractors: what to track, job costing, progress billing, holdbacks, paying and reporting subcontractors, and a weekly routine.',

  'schema_type' => 'Article',

  // Guides hub: category + ordering (lower hub_weight lists first).
  'category' => 'bookkeeping',
  'hub_weight' => 10,

  'published' => '2026-05-31',

  'updated' => '2026-12-08',

  'reading_time_min' => 19,

  'total_time_iso8601' => null,

  'intro_html' => <<<'HTML'
<p>Bookkeeping for a contracting business is harder than for most small businesses, and not because contractors are bad at paperwork. It's because the work itself is messy to track: materials bought at three different stores for two different jobs, a truck used for work and the school run, subcontractors to pay and report, money held back until the job is signed off, and payments that arrive in big lumps with long gaps in between.</p>
<p>You don't need an accounting degree to handle it. You need a few habits that keep the numbers straight as you go, so tax time is a quiet afternoon instead of a two-week panic, and so you actually know which jobs make money. This guide starts with exactly what to track and the expense categories a contractor uses, then covers job costing, progress billing, holdbacks, paying and reporting subcontractors, and a short weekly routine. It works whether you're a general contractor hiring trades or a subcontractor working for one.</p>
HTML,

  'sections' => [

    [
      'h2' => 'Contractor bookkeeping: what to track',
      'anchor' => 'what-to-track',
      'html' => <<<'HTML'
<p>Contractor bookkeeping comes down to seven records. Keep these current and everything else, from your tax return to knowing which jobs are worth bidding on again, comes out of them.</p>
<ul>
<li><strong>Every quote, invoice and progress bill, and whether it's been paid.</strong> Each with its own number and the job it belongs to, so you can see at a glance who owes you and how much of each contract is still to bill.</li>
<li><strong>Every payment you receive.</strong> Deposits, progress payments and final payments, each matched to the invoice it pays.</li>
<li><strong>Every business expense, with its receipt and its job.</strong> Tagged to a category from the table below and to the job it was for, at the moment you buy it.</li>
<li><strong>Holdbacks owed to you, and holdbacks you owe.</strong> Money a customer is keeping back until the job is done is still your money, and money you're keeping back from a subcontractor is still theirs.</li>
<li><strong>What you pay subcontractors and crew.</strong> Each subcontractor's invoices, business details and yearly total, and payroll records for any employees.</li>
<li><strong>A mileage or vehicle log.</strong> Date, where you drove, the kilometres, and which job or supplier it was for.</li>
<li><strong>Sales tax collected and paid,</strong> if you're registered for it (GST/HST in Canada). The tax on your invoices is money you hold for the government, and the tax on your materials can usually be claimed back.</li>
</ul>
<h3>Contractor expense categories</h3>
<p>Use the same short list of categories every time, so your year-end totals line up with what your accountant and your tax return need. These cover almost every cost a contracting business has:</p>
<table>
<thead>
<tr><th>Category</th><th>What goes in it</th><th>Worth knowing</th></tr>
</thead>
<tbody>
<tr><td><strong>Materials and supplies</strong></td><td>Lumber, drywall, wire, pipe, fittings, fasteners, paint, consumables</td><td>Tag each receipt to a job; materials are where job costs most often go missing</td></tr>
<tr><td><strong>Subcontractors</strong></td><td>Payments to other trades for work on your jobs</td><td>Keep each one's invoice and business details; you may have to report the yearly total</td></tr>
<tr><td><strong>Wages and payroll costs</strong></td><td>Pay for employees, plus your share of payroll deductions</td><td>Only for real employees; subcontractors go in the line above</td></tr>
<tr><td><strong>Equipment rental</strong></td><td>Scaffolding, lifts, excavators, dumpsters, specialty tools</td><td>Usually a job cost, so tag the job</td></tr>
<tr><td><strong>Tools and equipment</strong></td><td>Power tools, ladders, trailers, larger machines</td><td>Bigger items are usually claimed over several years (capital cost allowance in Canada), so record them separately</td></tr>
<tr><td><strong>Vehicle and fuel</strong></td><td>Fuel, insurance, repairs, parking, or the per-kilometre rate</td><td>Only the business share counts, and only with a log</td></tr>
<tr><td><strong>Permits and inspections</strong></td><td>Building permits, inspection fees, engineering stamps</td><td>A job cost; often passed through to the customer</td></tr>
<tr><td><strong>Disposal</strong></td><td>Dump fees, bin rentals, recycling charges</td><td>Easy to forget because they're paid in cash at the gate</td></tr>
<tr><td><strong>Insurance and workers' compensation</strong></td><td>Liability insurance, bonding, WSIB, WorkSafeBC or your province's board</td><td>Many customers and general contractors ask for proof of both before you start</td></tr>
<tr><td><strong>Licences and dues</strong></td><td>Trade licences, contractor registration, association dues</td><td>Renewal dates are worth a calendar reminder</td></tr>
<tr><td><strong>Phone, software and office</strong></td><td>Business share of your phone, accounting and estimating apps</td><td>Small each month, real across a year</td></tr>
<tr><td><strong>Advertising</strong></td><td>Truck lettering, signs, website, directory listings</td><td>Include printing and installation</td></tr>
<tr><td><strong>Bank and payment fees</strong></td><td>Card processing, account fees, transfer fees</td><td>Taken automatically, so easy to miss</td></tr>
</tbody>
</table>
<h3>Job costs versus overhead</h3>
<p>The first six rows are mostly job costs: money spent because of a particular job. The rest is overhead: what it costs to keep the business running whether you have a job this week or not. Keeping the two apart is what makes job costing work, because a job's profit is its income minus its own costs, and your overhead is what all that job profit has to cover. Many accountants show job costs as cost of sales on your profit and loss, so you can see your gross margin. If you're unsure which layout to use, ask your accountant which they prefer and stick to it.</p>
HTML,
    ],

    [
      'h2' => 'Why contractor books are different',
      'anchor' => 'why-different',
      'html' => <<<'HTML'
<p>A shop sells the same things to walk-in customers all day. A contractor runs separate jobs, each with its own materials, labour, and timeline, and the money flows in a lumpy, unpredictable way. That creates a few problems a normal small business doesn't have:</p>
<ul>
<li><strong>Costs are spread across jobs.</strong> The lumber, the fittings, the rental on a tool, all of it belongs to a specific job. If you only track totals by month, you never learn which jobs actually made money and which quietly lost it.</li>
<li><strong>You get paid in stages.</strong> A deposit, a few progress payments, a final bill, and often a holdback that arrives weeks after you've left the site. Your books have to show how much of each contract is billed, paid and still owed.</li>
<li><strong>Cash flow is uneven.</strong> You spend on materials up front and get paid later. A profitable business can still run out of cash mid-job if the timing isn't tracked.</li>
<li><strong>The truck and tools are mixed-use.</strong> Vehicles, phones, and tools get used for both work and life, and only the business share is deductible. That split has to be tracked or you lose the deduction.</li>
<li><strong>Subcontractors add paperwork.</strong> Paying other trades means collecting their details, keeping their insurance current, and reporting what you paid them at year-end.</li>
</ul>
<p>The fixes for all of these are simple habits, not complicated accounting. The rest of this guide is those habits.</p>
HTML,
    ],

    [
      'h2' => 'Separate business and personal money first',
      'anchor' => 'separate-money',
      'html' => <<<'HTML'
<p>This is the single highest-value thing on the list, and it costs nothing. Open a separate bank account and, ideally, a separate card for the business. Run every job payment in and every material purchase out through them. Keep personal spending on personal accounts.</p>
<p>Why it matters so much: when business and personal money share one account, every tax season becomes a forensic exercise of going through hundreds of transactions deciding which were work. Mixed accounts also make it far harder to see whether the business is actually making money, because the truck payment and the grocery run sit in the same list. And if a tax authority ever looks closely, clean separation is the difference between a quick check and a deep one.</p>
<p>You don't need a fancy business account with monthly fees. A second basic account in the business name is enough. Do this one thing and half the year-end mess disappears before it starts. For the step-by-step, see <a href="/how-to-separate-business-and-personal-finances/">how to separate business and personal finances</a>.</p>
HTML,
    ],

    [
      'h2' => 'Job costing: track money by job, not just by month',
      'anchor' => 'track-by-job',
      'html' => <<<'HTML'
<p>Job costing means recording every dollar in and out against the job it belongs to, so you can see what each job actually earned. It's the habit that turns bookkeeping from a tax chore into a tool that makes you money. On the income side you have the deposit, progress payments and final payment. On the cost side you have materials, subcontractors, equipment rental, permits, disposal and the labour that went into it. The gap between the two is that job's gross profit.</p>
<p>It doesn't need special software to start. Give every job a short name or number, and tag every expense and payment with it. At the end of the job, total the income and the costs and look at the difference. A simple sheet looks like this:</p>
<table>
<thead>
<tr><th>Job</th><th>Contract price</th><th>Materials</th><th>Subs</th><th>Labour</th><th>Other job costs</th><th>Gross profit</th></tr>
</thead>
<tbody>
<tr><td>24-031 Deck, Smith</td><td>$12,000</td><td>$4,100</td><td>$0</td><td>$3,200</td><td>$350</td><td>$4,350 (36%)</td></tr>
<tr><td>24-032 Basement, Lee</td><td>$38,000</td><td>$9,800</td><td>$11,500</td><td>$8,600</td><td>$1,400</td><td>$6,700 (18%)</td></tr>
<tr><td>24-033 Bathroom, Patel</td><td>$16,500</td><td>$6,900</td><td>$2,800</td><td>$4,900</td><td>$600</td><td>$1,300 (8%)</td></tr>
</tbody>
</table>
<p>Do that for a few months and patterns appear fast. You'll find some kinds of work earn well and others barely break even once materials and time are counted, and you can quote and choose work accordingly. Two things make the numbers honest:</p>
<ul>
<li><strong>Count your own hours.</strong> If you work on the tools yourself, put a fair hourly rate against the job, even though you don't pay yourself a wage. A job that only looks profitable because your time was free isn't profitable.</li>
<li><strong>Compare against the estimate.</strong> Keep the quote next to the actual costs. A job where materials ran 40% over the estimate tells you exactly what to change in the next quote.</li>
</ul>
<p>The receipts are where job costing usually breaks down, because a pile of untagged receipts at month-end can't be split back to jobs from memory. The fix is to capture each receipt at the moment you get it and note the job then, while you still remember. A phone photo with the job name, or a <a href="/best-free-ai-receipt-scanner/">receipt-scanning app</a> that lets you note the job, both work. The tool matters less than doing it on the spot.</p>
HTML,
    ],

    [
      'h2' => 'Progress billing and deposits: keeping the balance right',
      'anchor' => 'progress-billing',
      'html' => <<<'HTML'
<p>Progress billing means invoicing a job in stages as the work gets done, and the bookkeeping rule is simple: every stage invoice points back to the same contract, so you always know how much has been billed, paid and still owed. On a $40,000 renovation, a common schedule looks like this:</p>
<table>
<thead>
<tr><th>Stage</th><th>Share</th><th>Billed</th><th>Billed to date</th><th>Left to bill</th></tr>
</thead>
<tbody>
<tr><td>Deposit on signing</td><td>30%</td><td>$12,000</td><td>$12,000</td><td>$28,000</td></tr>
<tr><td>Rough-in complete</td><td>30%</td><td>$12,000</td><td>$24,000</td><td>$16,000</td></tr>
<tr><td>Finishes complete</td><td>30%</td><td>$12,000</td><td>$36,000</td><td>$4,000</td></tr>
<tr><td>Final walk-through</td><td>10%</td><td>$4,000</td><td>$40,000</td><td>$0</td></tr>
</tbody>
</table>
<p>A few habits keep progress billing clean in the books:</p>
<ul>
<li><strong>Agree the schedule in the contract.</strong> The stages and their amounts should be written down before work starts, so each invoice is a matter of fact, not a negotiation.</li>
<li><strong>Bill change orders on their own lines.</strong> Extra work the customer asked for goes on the next progress invoice as a separate line, or on its own invoice, so the original contract total stays recognizable.</li>
<li><strong>Treat a deposit as part of the contract, not extra income.</strong> The final invoice should show the full job, what's already been paid, and the balance due. If you quote $8,000 and take $2,400 up front, the final bill shows $5,600 owing, not $8,000. The details are in <a href="/how-to-take-a-deposit-on-an-invoice/">how to take a deposit on an invoice</a>.</li>
<li><strong>Charge sales tax on each stage.</strong> In Canada, GST/HST generally applies to each progress payment as it's billed, deposits included once they're applied to the job.</li>
</ul>
<p>Most accounting tools can record several payments against one invoice. Fewer can split one estimate into several progress invoices and keep the running total for you. If that matters, the <a href="/best-accounting-software-for-contractors/">best accounting software for contractors</a> guide compares which tools do it.</p>
{{illustration:invoice-doc}}
HTML,
    ],

    [
      'h2' => 'Holdbacks and retainage',
      'anchor' => 'holdbacks',
      'html' => <<<'HTML'
<p>A holdback (called retainage or retention in the US) is a share of each payment the customer keeps until the job is finished, and in your books it's money owed to you, not money lost. In Canada, most provinces' construction or lien laws require the owner to hold back 10% of the value of the work until the lien period has passed. In the US, retainage is set by the contract and is commonly 5% to 10%.</p>
<p>Say you send a $20,000 progress invoice on a job with a 10% holdback. The customer pays $18,000 now and keeps $2,000. Record the full $20,000 invoice, the $18,000 payment, and the $2,000 as a holdback still owed to you. When the job is signed off and the holdback period ends, send a holdback release invoice or chase the release, and record the $2,000 when it lands.</p>
<ul>
<li><strong>Keep a running holdback list.</strong> Job, amount held, and the date it should be released. Holdbacks are paid weeks or months after you've left the site, and an unchased holdback is the easiest money in contracting to lose.</li>
<li><strong>Sales tax on the holdback can wait.</strong> In Canada, the GST/HST on a statutory holdback is generally payable when the holdback is paid or becomes due, not when the progress invoice goes out.</li>
<li><strong>Ask your accountant about income tax timing.</strong> The rules for when a holdback counts as income are different from a normal invoice, so check how they want it treated.</li>
<li><strong>Holdbacks you keep are owed to someone else.</strong> If you hold back 10% from your subcontractors, that money isn't yours. Record it as owed to them and release it on time.</li>
</ul>
HTML,
    ],

    [
      'h2' => 'Materials, mileage, and tools',
      'anchor' => 'deductions',
      'html' => <<<'HTML'
<p>These are the deductions contractors most often leave on the table, which means paying more tax than you owe. Each one needs a record kept as you go, because none of them can be rebuilt accurately at year-end.</p>
<ul>
<li><strong>Materials.</strong> Every purchase for a job is a business cost: lumber, wire, fittings, fasteners, consumables. Keep the receipt and tag it to the job. The small runs add up: a year of fasteners and incidental supplies is a real number, and untracked it's a deduction you simply lose. If you keep stock in the truck or shop for use across jobs, record it when you buy it and ask your accountant whether to count what's left at year-end.</li>
<li><strong>Mileage or vehicle costs.</strong> Driving between jobs, to suppliers, and to quotes is deductible, but only the business share. Most tax systems let you either log business kilometres and claim a per-kilometre rate, or track all vehicle costs and claim the business percentage. Either way you need a record kept through the year, because nobody remembers a year of driving in April.</li>
<li><strong>Tools and equipment.</strong> Tools bought for work are deductible, though larger purchases may have to be claimed over several years rather than all at once depending on your country's rules. Keep the receipts and note what each item was, so the split between an immediate write-off and a longer claim can be made correctly.</li>
<li><strong>Phone, software, and insurance.</strong> The business share of your phone, any software subscriptions, and trade or liability insurance are all costs. The business-use percentage applies to mixed-use items like the phone.</li>
</ul>
<p>The theme across all of these is the same: the deduction is only as good as the record. For more on what qualifies, see <a href="/small-business-tax-deductions/">small business tax deductions</a>.</p>
HTML,
    ],

    [
      'h2' => 'Subcontractor bookkeeping: paying and reporting subs',
      'anchor' => 'subcontractors',
      'html' => <<<'HTML'
<p>When you hire subcontractors, record every payment against the job and the subcontractor, collect their details before the first payment, and report the yearly total to the tax authority where the rules require it. Here's what that looks like in practice:</p>
<ul>
<li><strong>Collect their details up front.</strong> Business name, address, and tax number (their business number and GST/HST number in Canada, or a W-9 form in the US) with the first invoice, not chased down the following spring.</li>
<li><strong>Check insurance and workers' compensation.</strong> Ask for proof of liability insurance and a workers' compensation clearance before they start. In many provinces, a contractor who hires a sub without a valid clearance can be held responsible for that sub's unpaid premiums.</li>
<li><strong>Pay traceably and keep the invoice.</strong> Pay by transfer, cheque, or card rather than untracked cash, and keep an invoice for every payment. A cash payment with no paperwork is a lost deduction for you and a problem if anyone ever asks.</li>
<li><strong>Keep a running total per subcontractor.</strong> That total is what you'll report at year-end, so it should never need to be rebuilt from bank statements.</li>
</ul>
<h3>T5018 slips in Canada</h3>
<p>If construction makes up more than half of your business income, you report what you paid each subcontractor for construction services on a T5018 slip. The CRA's rule is that you report subcontractors you paid more than $500 in the year, not counting GST/HST, and you leave out payments for goods only. The slips and summary are due six months after the end of the period you report on, so June 30 for a calendar year. Construction subcontractors are reported on the T5018, not on the T4A slip used for other kinds of service fees.</p>
<h3>1099 forms in the US</h3>
<p>US contractors generally file Form 1099-NEC for each non-corporate subcontractor paid $2,000 or more in the year for payments made from 2026 onward; the threshold was $600 for earlier years. The 1099-NEC goes to the IRS and to the subcontractor by January 31. Collect a W-9 from every sub before you pay them, because it holds the tax number and tells you whether they're a corporation.</p>
<h3>Bookkeeping when you're the subcontractor</h3>
<p>Subcontractor bookkeeping is the same set of habits seen from the other side. You invoice the general contractor on their schedule, often monthly, and they usually hold back a share of every payment. Keep your own list of holdbacks owed to you and chase each release when the job is signed off. Keep a record of every invoice and payment by general contractor, because at year-end you may receive a T5018 or 1099 from each of them, and it should match your own figures. If it doesn't, ask them to correct it before you file. And track your own tools, vehicle and materials exactly as a general contractor would, because the deductions are just as real.</p>
HTML,
    ],

    [
      'h2' => 'A weekly and monthly contractor bookkeeping routine',
      'anchor' => 'tax-time',
      'html' => <<<'HTML'
<p>If you've separated your accounts, tracked costs by job, and kept your receipts and mileage through the year, tax time is mostly assembly, not detective work. Two short routines keep it that way.</p>
<p><strong>Every week, about fifteen minutes:</strong></p>
<ul>
<li>Send any progress invoices due this week, with change orders on their own lines.</li>
<li>Record the payments that came in and mark those invoices paid or part-paid.</li>
<li>Photograph and categorize this week's material receipts, each tagged to its job.</li>
<li>Record what you paid subcontractors and crew, against the job.</li>
<li>Add up the week's business kilometres.</li>
</ul>
<p><strong>Every month, about an hour:</strong></p>
<ol>
<li><strong>Check your records against the bank.</strong> Go through the month's business transactions and make sure every one is recorded and tagged. Catching a missing or miscategorized item in the month it happened takes seconds; catching it ten months later takes an afternoon.</li>
<li><strong>Update your job costing sheet.</strong> For every open job, compare costs to date against the estimate and what you've billed. A job going over budget is fixable in month two, not after the final invoice.</li>
<li><strong>Review holdbacks and overdue invoices.</strong> Chase any holdback past its release date and any invoice past due while it's fresh.</li>
<li><strong>Set tax money aside as you get paid.</strong> Contractor income arrives in lumps and the tax on it is owed later. Moving a percentage of each payment into a separate account as it lands means the bill isn't a shock. See <a href="/how-much-to-set-aside-for-taxes-self-employed/">how much to set aside for taxes</a>.</li>
<li><strong>Hand your accountant clean totals at year-end.</strong> Income, costs by category, profit by job, subcontractor totals, holdbacks outstanding, and mileage, with the receipts available if asked. Accountants bill by the hour, so the cleaner your numbers, the smaller the bill.</li>
</ol>
{{illustration:checklist}}
<p>None of this is complicated. It's a handful of habits done consistently. The contractors who dread tax season are almost always the ones who left it all for the end.</p>
HTML,
    ],

    [
      'h2' => 'Bookkeeping for electrical contractors, plumbers and other trades',
      'anchor' => 'by-trade',
      'html' => <<<'HTML'
<p>The habits above work for every trade, but each one has its own wrinkle:</p>
<ul>
<li><strong>Electrical contractors</strong> mix short service calls with longer installs, carry stock in the van, and often bill materials and labour separately. <a href="/bookkeeping-for-electricians/">Bookkeeping for electricians</a> covers van stock, separating materials from labour, and job costing for that mix.</li>
<li><strong>Plumbers</strong> deal with emergency call-outs, after-hours rates and parts used across many small jobs. See <a href="/bookkeeping-for-plumbers/">bookkeeping for plumbers</a>.</li>
<li><strong>Landscapers</strong> have a seasonal swing, heavy equipment and recurring maintenance contracts. See <a href="/bookkeeping-for-landscapers/">bookkeeping for landscapers</a>.</li>
</ul>
<p>General contractors and renovators get the most out of the job costing, progress billing and holdback sections above, because their jobs are bigger and run longer.</p>
HTML,
    ],

    [
      'h2' => 'Contractor bookkeeping software',
      'anchor' => 'software',
      'html' => <<<'HTML'
<p>A spreadsheet, a separate bank account and a folder of receipt photos are enough for a contractor with a few jobs on the go. Software earns its place when you're juggling several jobs, progress bills and subcontractors at once, because that's where a spreadsheet starts dropping things. If you need proper job costing reports or one estimate split into several progress invoices automatically, look at the tools compared in <a href="/best-accounting-software-for-contractors/">the best accounting software for contractors</a>, where prices are listed side by side in Canadian dollars.</p>
<p>Argo Books, which makes this site, covers the everyday side: quotes that turn into invoices, deposits and several partial payments on one invoice, receipt scanning, subcontractors kept as suppliers so each one's payment history is in one place, and payroll for Canada, the US, India, Ireland, Singapore and South Africa on Premium with payroll. An invoice paid except for the holdback keeps the holdback as its balance due, so it shows as still owed. It doesn't do per-job costing reports, link several progress invoices to one contract, or prepare T5018 or 1099 slips, so you'd keep a job sheet alongside it and hand your subcontractor totals to your accountant. More on how it fits trades work is on the <a href="/for-contractors/">Argo Books for contractors</a> page.</p>
HTML,
    ],

  ],

  'callout_after_section_index' => 3,

  'tool_callout_text' => 'Argo Books can scan receipts, track deposits and partial payments on each invoice, and keep your contractor books current as you go.',
  'tool_callout_cta' => 'See Argo Books for contractors',
  'tool_callout_url' => '/for-contractors/',

  'faqs' => [
    [
      'q' => 'Do I need accounting software, or is a spreadsheet enough?',
      'a' => 'A spreadsheet is genuinely enough to start, especially if you have a small number of jobs and keep it current. Many contractors run for years on a separate bank account, a spreadsheet for income and costs by job, and a folder of receipts. Software earns its place as the volume grows: lots of jobs, progress bills, holdbacks, subcontractors to track, and receipts to log are where typing it all into a spreadsheet becomes the bottleneck. Start with whatever you will actually keep up with. A simple system used every week beats a powerful one you ignore.',
    ],
    [
      'q' => 'How do I record a holdback in my books?',
      'a' => 'Record the full progress invoice, the payment you actually received, and the difference as a holdback still owed to you. On a $20,000 invoice with a 10% holdback, that is $18,000 received and $2,000 owed. Keep a list of every holdback with the job and the date it should be released, and chase it when the job is signed off. In Canada, the GST/HST on a statutory holdback is generally payable when the holdback is paid or becomes due. Ask your accountant how they want holdbacks treated for income tax.',
    ],
    [
      'q' => 'Do I have to send T5018 slips to my subcontractors?',
      'a' => 'You do if construction makes up more than half of your business income and you paid a subcontractor more than $500 for construction services in the year, not counting GST/HST. Payments for goods only are left out. The slips and summary are due six months after the end of the period you report on. If construction is a smaller part of your business, the T5018 does not apply, so check with your accountant which slips, if any, you need to file.',
    ],
    [
      'q' => 'How do I handle a job that spans two tax years?',
      'a' => 'This is common in trades and the details depend on your country and your accounting method, so it is worth a quick question to your accountant. In general, the costs and income land in the periods they actually occur, so a job that starts in one tax year and finishes in the next has some of its costs in each. The job costing habit makes this manageable: if every cost and payment is already tagged to the job and dated, splitting it across two years is straightforward. If it is all in one undated pile, it is a mess.',
    ],
    [
      'q' => 'What is the most common bookkeeping mistake contractors make?',
      'a' => 'Mixing business and personal money in one account. It is the root of most year-end pain: it hides whether the business is profitable, turns tax prep into sorting hundreds of transactions by hand, and makes any tax-authority question harder to answer. The fix costs nothing but a second bank account. The next most common mistakes are letting receipts pile up without a job tag, so job costing falls apart, and forgetting to chase holdbacks once the crew has moved on. All three are habits, not knowledge, which means they are fixable starting today.',
    ],
    [
      'q' => 'Is this guide trying to sell me Argo Books?',
      'a' => 'Argo Books is mentioned, and yes, this is the Argo Books site, so read it knowing that. But the advice in this guide does not depend on the tool. Separating your accounts, tracking costs by job, keeping a holdback list, recording subcontractor payments, and setting tax money aside all work with a spreadsheet, a notebook, or any accounting app. If you take nothing but the habits and never look at Argo Books, the guide did its job.',
    ],
  ],

  'related_niche_slugs' => [
    'contractor',
    'electrician',
    'plumber',
  ],

  'related_article_slugs' => [
    'best-accounting-software-for-contractors',
    'bookkeeping-for-electricians',
    'bookkeeping-for-plumbers',
    'bookkeeping-for-landscapers',
    'how-to-take-a-deposit-on-an-invoice',
  ],
];
