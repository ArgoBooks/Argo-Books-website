<?php
// guides/data/bookkeeping-for-auto-detailing.php
// See guides/data/_template.php for schema.

return [

  'slug' => 'bookkeeping-for-auto-detailing',

  'h1' => 'Bookkeeping for auto detailing businesses',

  'meta_title' => 'Bookkeeping for Auto Detailing: Expenses, Mileage and Tips',

  'meta_description' => 'What a detailer should track: chemicals, equipment, mileage, memberships, deposits and tips, with an expense category table and a weekly routine.',

  'schema_type' => 'Article',

  // Guides hub: category + ordering (lower hub_weight lists first).
  'category' => 'bookkeeping',
  'hub_weight' => 52,

  'published' => '2026-07-21',

  'updated' => '2026-12-09',

  'reading_time_min' => 20,

  'total_time_iso8601' => null,

  'intro_html' => <<<'HTML'
<p>Detailing looks like a simple business from the outside. A car comes in dirty, it leaves clean, and someone hands you cash or taps a card. But the money side has a quiet trap in it: the soaps, waxes, pads, and coatings you use disappear a little at a time on every job, and most detailers never add up what a single wash or full correction actually costs them in product. That's how a shop can stay busy all summer and still wonder where the money went.</p>
<p>This guide walks through the bookkeeping that actually matters for a detailing business, whether you're mobile with a van and a water tank or working out of a bay. It starts with exactly what to track and an expense category table, then covers product cost per job, pricing your packages for real margin, cash, card and tips at the vehicle, mileage and vehicle costs, deposits, memberships and prepaid packages, sales tax, and a short weekly and monthly routine that keeps it all straight.</p>
HTML,

  'sections' => [

    [
      'h2' => 'Auto detailing bookkeeping: what to track',
      'anchor' => 'what-to-track',
      'html' => <<<'HTML'
<p>Auto detailing bookkeeping comes down to eight records. Keep these current and everything else, from your tax return to knowing which packages are worth selling, comes out of them.</p>
<ul>
<li><strong>Every job.</strong> The date, the customer, the package and add-ons, the price, and how it was paid.</li>
<li><strong>Every payment in, by method.</strong> Cash, card, e-transfer or a paid invoice, each matched to its job, so the total is every dollar and not just what reached the bank.</li>
<li><strong>Tips,</strong> kept on their own line, separate from the price of the job.</li>
<li><strong>Money for work you haven't done yet.</strong> Booking deposits, membership payments, prepaid wash packages and gift cards, with a note of what each one still owes the customer.</li>
<li><strong>Every business expense, with its receipt.</strong> Chemicals, coatings, towels, fuel and the rest, each under one of the categories below.</li>
<li><strong>Equipment you buy,</strong> kept apart from supplies, because larger items are claimed differently.</li>
<li><strong>A mileage log,</strong> if you're mobile. Date, where you drove, why, and the distance.</li>
<li><strong>Sales tax collected and paid,</strong> if you're registered for it (GST/HST in Canada).</li>
</ul>
<h3>Auto detailing expense categories</h3>
<p>Use the same short list of categories every time, so your year-end totals line up with what your accountant and your tax return need. These cover almost every cost a detailing business has:</p>
<table>
<thead>
<tr><th>Category</th><th>What goes in it</th><th>Worth knowing</th></tr>
</thead>
<tbody>
<tr><td><strong>Chemicals and supplies</strong></td><td>Shampoo, degreaser, all-purpose cleaner, tire dressing, glass cleaner, clay, compound, polish, wax and sealant</td><td>Usually the biggest running cost; work out what each package uses</td></tr>
<tr><td><strong>Coatings</strong></td><td>Ceramic coating kits, prep sprays, applicators</td><td>Expensive per bottle, so note how many cars each bottle covers</td></tr>
<tr><td><strong>Towels, pads and small tools</strong></td><td>Microfibre towels, foam and wool pads, brushes, buckets</td><td>They wear out fast; record them when you buy them</td></tr>
<tr><td><strong>Equipment</strong></td><td>Polishers, pressure washer, extractor, vacuum, steamer, generator, water tank</td><td>Bigger items are usually claimed over several years (capital cost allowance in Canada), so record them separately</td></tr>
<tr><td><strong>Vehicle</strong></td><td>Fuel, insurance, repairs, licence and registration, loan interest or lease payments</td><td>Only the business share counts, and only with a logbook</td></tr>
<tr><td><strong>Water and power</strong></td><td>Water for the tank, generator fuel, utility bills for a bay</td><td>Keep generator fuel apart from the van's fuel so each lands in the right place</td></tr>
<tr><td><strong>Rent</strong></td><td>Bay or shop rent</td><td>A home garage only counts under your tax authority's home-office rules</td></tr>
<tr><td><strong>Insurance</strong></td><td>Liability insurance and cover for customers' cars in your care</td><td>Fleet and dealership customers may ask for proof before you start</td></tr>
<tr><td><strong>Card and app fees</strong></td><td>Card reader, payment app and online payment fees</td><td>Taken before the money reaches you, so easy to miss</td></tr>
<tr><td><strong>Advertising</strong></td><td>Online ads, van lettering, flyers, booking site listings</td><td>Include printing and design</td></tr>
<tr><td><strong>Phone and software</strong></td><td>Business share of your phone, booking app, accounting software</td><td>Small each month, real across a year</td></tr>
<tr><td><strong>Licences and training</strong></td><td>Business licence, coating installer training</td><td>Training that keeps your existing skills current is generally a business cost</td></tr>
<tr><td><strong>Wages</strong></td><td>Pay for employees, plus your share of payroll deductions</td><td>Only for employees; tips you pass on are part of their pay</td></tr>
</tbody>
</table>
<p>For more on what counts and what doesn't, see <a href="/business-expense-categories/">business expense categories</a> and <a href="/small-business-tax-deductions/">small business tax deductions</a>.</p>
HTML,
    ],

    [
      'h2' => 'Track your supplies and product usage as real costs',
      'anchor' => 'supplies-and-product-usage',
      'html' => <<<'HTML'
<p>Every job burns through product. A wash uses shampoo, a bit of tire dressing, some glass cleaner, and a couple of towels through the laundry. A paint correction eats compound, polish, and a stack of pads. A ceramic coating uses a bottle that might cost you $60 to $120 and treats only a handful of cars. None of that shows up on a receipt when the customer pays, so it's the easiest cost in the whole business to forget, and forgetting it is how you end up pricing below what the job really costs.</p>
<p>You don't need to weigh every drop. What you need is a rough cost of product per job for each type of service you sell. Work it out once: a basic wash might use $4 of product, a full interior and exterior detail maybe $18, a ceramic coating $70 or more once you count the coating, prep, and pads. For concentrates, divide the price of the jug by the number of washes it makes at your dilution. Write those numbers down and update them when your supplier prices jump. That single habit turns "I think I made good money today" into a number you can actually trust.</p>
{{illustration:coins}}
<p>The other half is buying. When you make a supply run for soaps, waxes, coatings, microfiber towels, and buffing pads, log it as a business expense and keep the receipt. Argo Books can scan a receipt into an expense in a few seconds, so a trip to the detailing supplier doesn't turn into a glovebox full of crumpled paper. If you carry a lot of retail-style product, like coating bottles or bulk chemicals you resell or use in packages, Argo's inventory feature can track what you hold and what it cost, which feeds straight into knowing your margin.</p>
HTML,
    ],

    [
      'h2' => 'Price your packages so you know the margin on each one',
      'anchor' => 'package-margins',
      'html' => <<<'HTML'
<p>Most detailers sell packages: a maintenance wash, a full detail, a paint correction, a ceramic coating, maybe add-ons like pet hair removal or engine bay cleaning. Each one has a price on your menu, but the price only tells half the story. The number that matters is what's left after the product, the labor time, and the card fees come out.</p>
<p>Run the math on each package the same way. Take the price, subtract your product cost for that job, subtract the value of the hours it takes (yours or an employee's), and subtract the card processing fee if they paid by card. What's left is your real margin. Here's what that looks like with made-up numbers, valuing time at $30 an hour and card fees at 3%:</p>
<table>
<thead>
<tr><th>Package</th><th>Price</th><th>Product</th><th>Time</th><th>Card fee</th><th>Left over</th><th>Per hour</th></tr>
</thead>
<tbody>
<tr><td>Maintenance wash</td><td>$60</td><td>$4</td><td>1 hour, $30</td><td>$1.80</td><td>$24.20</td><td>$24.20</td></tr>
<tr><td>Full detail</td><td>$250</td><td>$18</td><td>5 hours, $150</td><td>$7.50</td><td>$74.50</td><td>$14.90</td></tr>
<tr><td>Correction and ceramic coating</td><td>$900</td><td>$90</td><td>12 hours, $360</td><td>$27</td><td>$423</td><td>$35.25</td></tr>
</tbody>
</table>
<p>In this example the full detail, which looks like the bread-and-butter job, earns the least for each hour it takes. Your own numbers might put the coating or the wash at the bottom instead, and a cheap add-on might turn out to be nearly pure profit. You can't see any of that from the menu price alone.</p>
<p>This is also where honest books change how you sell. If you find that full corrections tie up a whole day for a thin margin, you can raise the price, tighten the package, or push the services that actually pay. You're not guessing anymore. Our guide on <a href="/how-to-price-your-services/">how to price your services</a> covers setting the rate itself, and <a href="/bookkeeping-for-cleaning-companies/">bookkeeping for cleaning companies</a> covers the same idea for recurring service work, since the pricing trap is nearly identical.</p>
HTML,
    ],

    [
      'h2' => 'Cash, card and tips at the vehicle',
      'anchor' => 'cash-and-card',
      'html' => <<<'HTML'
<p>Detailing gets paid at the car, and that means a messy mix of payment types landing in different places. Someone taps a card on your phone reader, someone hands you cash, someone sends an e-transfer or a payment-app transfer while you're rinsing the wheels. Each one has to end up in your books, and cash is the one that quietly slips away.</p>
<ul>
<li><strong>Cash.</strong> It's the easiest income to lose track of and it's still taxable. Record every cash job the same day, before the notes get spent on gas or lunch and vanish from memory. A market wash that felt like a good afternoon isn't in your books until you write it down.</li>
<li><strong>Card and app payments.</strong> Card readers and payment apps take a small cut of every transaction. That fee is a real, deductible business cost, so record the full price the customer paid as income and the processing fee as its own expense. Skip that and both your income and your deductions come out wrong.</li>
<li><strong>Invoices for bigger jobs.</strong> For corrections, coatings, fleet work, or dealership accounts, send a proper invoice instead of scribbling a total. It gives the customer a record, makes card or bank payment easy, and drops a clean line straight into your books. Argo Books can create and send the invoice and track whether it's been paid.</li>
</ul>
<p>The goal is simple: whether the money came as cash, card, or transfer, it all lands in one set of books so your income total is the whole picture, not just the part that happened to hit your bank account.</p>
<h3>Recording tips</h3>
<p>Record tips as income, on their own line, separate from the price of the job. A tip you receive as the owner is part of your business income, whether it arrives as cash, on the card reader or by e-transfer. Keeping it apart from the job price means your package margins still show what the work itself earns, and the card fee on a tipped payment is still a cost you can deduct.</p>
<p>If you have staff and pass tips on to them, those tips are part of their pay. In Canada, the CRA sorts them by who controls them. Tips you collect and share out under your own rules, such as a tip pool, are controlled tips, and CPP and EI have to be deducted from them through payroll. Tips a customer gives straight to the employee, including card tips you hand back in full at the end of the shift, are direct tips that the employee reports themselves. Rules elsewhere differ, so check with your accountant before you set up a tip pool.</p>
HTML,
    ],

    [
      'h2' => 'Mobile detailing: mileage and vehicle expenses',
      'anchor' => 'mobile-and-vehicle',
      'html' => <<<'HTML'
<p>If you detail on the road, your van or truck is part of the business, and so is a real list of costs that shop-based detailers don't carry. These are legitimate expenses, and tracking them is what keeps your true profit honest instead of flattering.</p>
<ul>
<li><strong>Fuel and travel</strong> to and from each job.</li>
<li><strong>Vehicle upkeep,</strong> oil changes, tires, repairs, and insurance on your work vehicle.</li>
<li><strong>Water and power</strong> if you run a tank, a generator, or a pressure washer.</li>
<li><strong>Equipment,</strong> the polishers, extractors, vacuums, and hoses that wear out and get replaced.</li>
</ul>
<p>Log each of these as a business expense and keep the receipts. Argo Books tracks these as expenses, which covers the fuel, upkeep, equipment, and supply side well. One honest note, though: Argo does not track your mileage, so you'll need a separate log of the distance you drive, whether that's a small mileage app or a notebook in the glovebox. Don't skip it, because for a busy mobile detailer the driving adds up to one of the biggest deductions in the business.</p>
{{illustration:receipt-scan}}
<h3>Keep a mileage log</h3>
<p>Your driving is only deductible with a log, because the tax authority wants proof of which kilometres were for business. For each business trip, write down the date, where you went, why, and the distance, and note the odometer reading at the start and end of the year. In Canada, that's the CRA's full logbook. Once you have one full year logged, the CRA lets you keep a three-month sample log in later years instead, as long as your business use stays within 10% of the full year.</p>
<h3>How the log turns into a deduction</h3>
<p>It depends on where you are. In Canada, a self-employed detailer claims the business share of the vehicle's actual costs: fuel, insurance, repairs, licence and registration, loan interest or lease payments, and capital cost allowance on the vehicle itself, split by business kilometres over total kilometres. If 18,000 of your 24,000 kilometres were for work, 75% of those costs count. The CRA's per-kilometre rates are for allowances an employer pays staff, not for your own claim. In the US, a self-employed detailer can usually choose between the IRS standard mileage rate and actual costs. If you pay an employee for driving their own car, or you're claiming the US rate, the <a href="/mileage-deduction-calculator/">mileage deduction calculator</a> works out the amount.</p>
<p>Shop-based detailers have their own version of this list: rent on the bay, utilities, and the water bill can be a bigger line than people expect once you're running wands and extractors all day. Either way, the rule holds. If a cost exists because the business exists, it belongs in your books.</p>
HTML,
    ],

    [
      'h2' => 'Deposits and seasonality',
      'anchor' => 'deposits-and-seasonality',
      'html' => <<<'HTML'
<p>Two things about a detailing calendar make the money bumpier than it looks: deposits on booked work, and the way demand rises and falls through the year.</p>
<p><strong>Booking deposits.</strong> For bigger jobs, corrections and coatings especially, plenty of detailers take a deposit to hold the slot. A deposit is money in your pocket, but it isn't fully earned income until you've done the work. If a customer cancels and you refund it, it was never yours. The clean way to handle it is to record the deposit against the job's invoice when it comes in and the balance when the job is finished, so the invoice always shows what's still owed. If a no-show forfeits a non-refundable deposit, it becomes income the day you keep it. More on the mechanics is in <a href="/how-to-take-a-deposit-on-an-invoice/">how to take a deposit on an invoice</a>. Keep it simple, but keep it honest, because a stack of deposits can make a slow month look busier than it really was.</p>
<p><strong>Seasonality.</strong> Detailing swings hard with the weather in most places. Spring cleanups and summer shine jobs pile in, then winter or a rainy stretch can go quiet. If you spend at July's pace in a January lull, you'll feel it. The fix is boring and it works: watch your monthly income and expenses across the whole year, not week to week, and set aside a cushion from the busy months to carry the slow ones. Books that show the pattern let you plan for the dip instead of being surprised by it every single year. See <a href="/how-to-spot-seasonal-trends-in-your-business/">how to spot seasonal trends</a> for a simple way to read it.</p>
HTML,
    ],

    [
      'h2' => 'Memberships, prepaid packages and gift cards',
      'anchor' => 'memberships',
      'html' => <<<'HTML'
<p>Memberships and prepaid packages are the steadiest money in detailing, and the bookkeeping rule is to match each payment to the visits it covers. A monthly membership is the simplest: bill it on the same day every month and record each payment as that month's income. Argo Books' recurring invoices handle this: set the customer, the package and the frequency once, and a draft invoice is ready every cycle for you to check and send. <a href="/recurring-invoices-when-to-use-them/">When to use recurring invoices</a> covers the setup in more detail.</p>
<p>Prepaid packages are different, because the customer pays now for washes you'll do later. Say someone buys five maintenance washes for $250 up front. Record the $250 when it comes in, and keep a simple list of how many washes each customer has left. Until those washes are done, you owe the customer the work, so a drawer full of prepaid packages isn't all money you've earned yet.</p>
<ul>
<li><strong>Keep a list of what's owed.</strong> Customer, what they bought, what's been used, and what's left. A spreadsheet tab is enough. Tick off each wash the day you do it.</li>
<li><strong>Treat gift cards the same way.</strong> The money arrives before the job, so track each card's balance like a prepaid package.</li>
<li><strong>Ask your accountant about year-end.</strong> Packages and gift cards sold in December for work done in January raise a timing question for both income tax and sales tax, and your accountant will want your list of what's still owed.</li>
</ul>
<p>Fleet and dealership accounts sit in between: you usually do the work first and bill monthly on an invoice with payment terms, so track what each account owes and follow up on it like any other invoice.</p>
HTML,
    ],

    [
      'h2' => 'Keep personal and business money apart, and mind sales tax',
      'anchor' => 'separate-money-and-tax',
      'html' => <<<'HTML'
<p>Two habits save detailers the most pain at tax time, and both are about keeping things separate.</p>
<p><strong>Separate your personal and business money.</strong> When you're a one-person operation it's tempting to run everything through one account and sort it out later. Later never comes, and you end up guessing which fuel fill-up was a job and which was groceries. Open a dedicated business account and a business card, run every job and every supply run through them, and pay yourself by transferring money out. It costs nothing and it turns tax time from a shoebox archaeology dig into a quick export. Our guide on <a href="/how-to-separate-business-and-personal-finances/">how to separate business and personal finances</a> walks through the setup, and <a href="/small-business-bookkeeping-basics/">small business bookkeeping basics</a> covers the other foundations.</p>
<p><strong>Sales tax.</strong> In Canada, detailing is a taxable service, so once you're registered for GST/HST you charge it on every job. You have to register once your taxable sales pass $30,000 in a single calendar quarter or over the last four calendar quarters together. Under that line you're a small supplier and registering is optional. Registering early lets you claim back the GST/HST you pay on chemicals, equipment and fuel, but you then charge it on every job, so talk it over with your accountant. In provinces with PST, or QST in Quebec, check whether it applies to detailing too, because the rules differ by province. In the US, whether detailing is taxed depends on the state.</p>
<p>Wherever you work, the key bookkeeping habit is to record the tax you collect separately from your actual sales. Tax you collect is money you're holding to pass on, not income, and treating it as income is a classic way to accidentally spend money you owe. Argo Books tracks tax collected against tax paid and gives you a tax summary to work from, but to be clear, it does not file or remit the tax for you. That part is still on you or your accountant. <a href="/how-to-track-gst-hst-for-small-business/">How to track GST/HST</a> has the step-by-step for Canada.</p>
HTML,
    ],

    [
      'h2' => 'A weekly and monthly bookkeeping routine for detailers',
      'anchor' => 'monthly-routine',
      'html' => <<<'HTML'
<p>Detailing throws off a steady trickle of small transactions: cash jobs, card taps, tips, supply runs, fuel stops. The difference between clean books and a year-end scramble is two short routines done regularly.</p>
<p><strong>Every week, about fifteen minutes:</strong></p>
<ul>
<li>Enter every job from the week, with the package, add-ons, tip and how it was paid. Cash jobs first, before you forget them.</li>
<li>Match card reader and payment app payouts to the jobs, and record the fees as their own expense.</li>
<li>Photograph and categorize this week's supply, chemical and fuel receipts.</li>
<li>Add up the week's business kilometres from your log.</li>
<li>Note new deposits, membership payments and prepaid packages, and tick off any prepaid washes you did.</li>
<li>Send invoices for fleet, dealership and coating work, and follow up on anything overdue.</li>
</ul>
<p><strong>Every month, about an hour:</strong></p>
<ol>
<li><strong>Check your records against the bank.</strong> Go through the month's business transactions and make sure every one is recorded and categorized. Catching a missing supply run in the month it happened takes seconds; catching it ten months later takes an afternoon.</li>
<li><strong>Log the bigger costs.</strong> Enter equipment, bay rent, utilities, insurance and anything else that didn't come up in the weekly pass, and keep the receipts. Argo Books can scan a supply receipt straight into an expense.</li>
<li><strong>Update your product cost per job.</strong> If supplier prices moved, adjust your cost estimates for each package so your margins stay accurate.</li>
<li><strong>Review what you still owe customers.</strong> Open deposits, prepaid washes and gift card balances, so you know how much of the money in the bank is already promised.</li>
<li><strong>Set aside tax.</strong> Move any sales tax you collected and a slice for income tax out of your spending money, so it's there when it's due. See <a href="/how-much-to-set-aside-for-taxes-self-employed/">how much to set aside for taxes</a>.</li>
</ol>
{{illustration:checklist}}
<p>Written out it looks like a lot, but once the habit sticks it's about two hours a month, less if you scan receipts as you go. The payoff is real. You know the margin on every package, you claim every deduction you're owed, you can see the seasonal pattern coming, and when tax time arrives you export a tax-ready report instead of rebuilding the year from memory. That's the difference between a detailing hustle that just feels busy and a business you can actually steer.</p>
HTML,
    ],

    [
      'h2' => 'Bookkeeping software for detailers',
      'anchor' => 'software',
      'html' => <<<'HTML'
<p>A spreadsheet, a separate bank account and a folder of receipt photos are enough for a detailer doing a few cars a week. Software earns its place once you have memberships to bill every month, a steady flow of supply receipts, and card payments landing from more than one place. Many detailers end up with two tools: a booking app for the calendar and customer reminders, and accounting software for the books.</p>
<p>Argo Books, which makes this site, covers the books side: invoices with the base package and each add-on on its own line, quotes customers accept online for coatings and corrections, recurring invoices for memberships and fleet accounts, card payments through your own Stripe or Square account, deposits and partial payments on one invoice, receipt scanning for supply runs, and a sales report that shows which packages bring in the money. It works offline, so you can build an invoice in a driveway with no signal. It doesn't track mileage, run a booking calendar, or keep a running count of prepaid washes for each customer, so you'd keep a mileage log and a prepaid list alongside it. More on how it fits detailing work is on the <a href="/for-auto-detailing/">Argo Books for auto detailing</a> page.</p>
HTML,
    ],

  ],

  'callout_after_section_index' => 3,

  'tool_callout_text' => 'Argo Books lets you invoice bigger jobs, take deposits and card payments, and track whether each one is paid, so corrections and coatings don\'t slip through the cracks.',
  'tool_callout_cta' => 'See invoicing in Argo Books',
  'tool_callout_url' => '/features/invoicing/',

  'faqs' => [
    [
      'q' => 'What expenses can an auto detailer deduct?',
      'a' => 'Anything you spend to run the business: chemicals and supplies, coatings, towels and pads, equipment, the business share of your vehicle, water and generator fuel, bay rent and utilities, insurance, card and payment app fees, advertising, the business share of your phone, software, and training. Larger equipment such as a pressure washer or extractor is usually claimed over several years rather than all at once. Keep the receipt for every one, and for the vehicle keep a logbook, because only the business share of a mixed-use vehicle or phone counts.',
    ],
    [
      'q' => 'How do I figure out what a detailing job actually costs me in product?',
      'a' => 'Work it out once for each type of service you sell. Add up the rough cost of the soaps, dressings, glass cleaner, towels, and any wax or coating that a single job uses. For concentrates, divide the price of the jug by the number of washes it makes at your dilution. A basic wash might run a few dollars of product, a full detail closer to twenty, and a ceramic coating much more once you count the bottle, the prep materials, and the pads. Revisit the figures when your supplier prices change, because that per-job cost is what tells you the real margin on each package.',
    ],
    [
      'q' => 'Does Argo Books track my mileage for mobile detailing?',
      'a' => 'No, Argo does not track mileage. It logs your fuel, vehicle upkeep, equipment, and supply costs as expenses, which covers most of what a mobile detailer spends, but you need a separate log of the distance you drive, either a mileage app or a notebook in your vehicle. In Canada, that log sets the business share of your actual vehicle costs, such as 75% if 18,000 of your 24,000 kilometres were for work. In the US, a self-employed detailer can usually claim the IRS standard mileage rate instead. Either way, the log is what makes the deduction stand up.',
    ],
    [
      'q' => 'How do I record tips in my detailing business?',
      'a' => 'Record each tip as income on its own line, separate from the price of the job, whether it came as cash, on the card reader or by e-transfer. A tip you receive as the owner is part of your business income. Keeping it separate means your package margins stay accurate. If you pass tips on to employees, they are part of their pay. In Canada, tips you collect and share out under your own rules are controlled tips, and CPP and EI have to be deducted through payroll, while tips that go straight to the employee are theirs to report.',
    ],
    [
      'q' => 'How should I handle cash payments at the car?',
      'a' => 'Treat every cash job as taxable income and record it the same day, before the notes get spent and forgotten. Cash is the easiest income to lose track of, and unrecorded cash is both inaccurate books and a tax problem waiting to happen. Log the job right after you finish it, or at the end of the day at the latest. If you also take card and app payments, get all of it into one set of books so your income total reflects every job, not just the ones that landed in your bank. A business account separate from your personal money makes this much easier.',
    ],
    [
      'q' => 'Do I need to charge sales tax on detailing services?',
      'a' => 'In Canada, detailing is a taxable service, so you charge GST/HST once you are registered. Registration is required once your taxable sales pass $30,000 in a single calendar quarter or over the last four calendar quarters together, and it is optional below that. Check whether PST or QST also applies in your province. In the US, it depends on the state. Wherever you are, record the tax you collect separately from your sales, because it is money you are holding to pass on, not income. Argo Books tracks tax collected against tax paid and gives you a summary, but it does not file or remit the tax for you.',
    ],
    [
      'q' => 'How do I record a booking deposit for a coating or correction?',
      'a' => 'Record the deposit against the job\'s invoice when it comes in, and the remaining balance when you finish the work. A deposit holds the slot, but it is not truly earned until you have detailed the car, and if the customer cancels and you refund it, it was never income at all. If a customer no-shows and forfeits a non-refundable deposit, it becomes income when you keep it. Recording deposits this way means a run of bookings can\'t make a slow month look busier than it really was.',
    ],
  ],

  'related_niche_slugs' => [
    'contractor',
    'cleaning',
    'generic',
  ],

  'related_article_slugs' => [
    'bookkeeping-for-cleaning-companies',
    'bookkeeping-for-repair-shops',
    'small-business-tax-deductions',
    'how-to-take-a-deposit-on-an-invoice',
  ],
];
