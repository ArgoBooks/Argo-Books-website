<?php
// guides/data/bookkeeping-for-photographers.php
// See guides/data/_template.php for schema.

return [

  'slug' => 'bookkeeping-for-photographers',

  'h1' => 'Bookkeeping for photographers: what to track and a simple routine',

  'meta_title' => 'Bookkeeping for Photographers (2026): What to Track and When',

  'meta_description' => 'Bookkeeping for photographers: what to track, an expense category table, a weekly and monthly routine, gear depreciation and what a bookkeeper costs.',

  'schema_type' => 'Article',

  // Guides hub: category + ordering (lower hub_weight lists first).
  'category' => 'bookkeeping',
  'hub_weight' => 35,

  'published' => '2026-06-15',

  'updated' => '2026-12-08',

  'reading_time_min' => 13,

  'total_time_iso8601' => null,

  'intro_html' => <<<'HTML'
<p>Photography is a lovely business to run and an awkward one to keep books for. The money doesn't arrive in tidy monthly chunks. A wedding pays a deposit in spring and the balance in autumn, a corporate shoot pays net-30, and three weeks go by with nothing coming in at all. Meanwhile you've bought a new lens, paid an editing subscription, driven two hours to a venue, and handed a second shooter some cash on the day.</p>
<p>None of that needs an accountant's brain to handle. It needs a few habits that keep the numbers straight while you remember them, so tax time is calm and so you actually know whether your prices cover your costs. This guide is the how-to, in plain language: what to track, an expense category table you can copy, a weekly and monthly routine, how deposits and gear work, and what a bookkeeper costs compared with doing it yourself. There's a short section for cinematographers and videographers at the end. If you're choosing a tool rather than learning the habits, our comparison of the <a href="/best-accounting-software-for-photographers/">best accounting software for photographers</a> covers that.</p>
HTML,

  'sections' => [

    [
      'h2' => 'What to track in a photography business',
      'anchor' => 'what-to-track',
      'html' => <<<'HTML'
<p>Bookkeeping for a photography business comes down to recording eight kinds of money as they happen. Each has its own quirk, so here they are one at a time.</p>
<ul>
<li><strong>Session and shoot fees.</strong> Your main income: weddings, portraits, events, commercial day rates and image licensing. Record each one against the client and the shoot date, so you can see what each kind of work earns.</li>
<li><strong>Retainers and deposits.</strong> Money paid to hold a date. It's in your account but not fully earned until the shoot, so record it with the booking it belongs to and the balance still owed. There's more on this <a href="#deposits">below</a>.</li>
<li><strong>Print and album sales.</strong> Record the sale as income and the lab or album maker's bill as the cost of that sale, so you know what each product really makes after printing and shipping.</li>
<li><strong>Second shooters and assistants.</strong> Each payment, who it went to and which shoot it was for. Collect their name, address and business number before the shoot, not the following spring.</li>
<li><strong>Gear, and its depreciation.</strong> Every camera, lens, light and computer, with the date and what it cost. Big items are usually claimed over several years rather than all at once, which <a href="#gear">the gear section</a> explains.</li>
<li><strong>Mileage.</strong> A log of business trips: the date, where you went, why, and how far. Write it down as you go, because nobody can rebuild a year of driving in April.</li>
<li><strong>Software subscriptions.</strong> Editing software, gallery hosting, cloud backup, your website, booking and contract tools. They're small and leave the account quietly each month, which is exactly why they get missed.</li>
<li><strong>Sales tax.</strong> The tax you charge clients, kept apart from your income, and the tax you pay on business purchases. In Canada you must register for GST/HST once your taxable sales pass $30,000 over four consecutive calendar quarters, and once registered you can usually claim back the GST/HST you pay on business purchases. Other countries and US states set their own rules, so check yours.</li>
</ul>
<p>If those eight are recorded as they happen, the rest of bookkeeping is sorting and checking.</p>
HTML,
    ],

    [
      'h2' => 'Photography expense categories',
      'anchor' => 'expense-categories',
      'html' => <<<'HTML'
<p>Set these up as your expense categories, in your software or as columns in a spreadsheet, and every receipt has an obvious home. The names don't have to match a tax form exactly, because your accountant maps them at year end. What matters is putting the same kind of cost in the same category all year.</p>
<table>
<thead>
<tr><th>Category</th><th>What goes in it</th><th>Good to know</th></tr>
</thead>
<tbody>
<tr><td><strong>Camera gear and equipment</strong></td><td>Bodies, lenses, lighting, drones, your editing computer</td><td>Usually claimed over several years as depreciation. Record each item on its own line.</td></tr>
<tr><td><strong>Small equipment and supplies</strong></td><td>Memory cards, batteries, filters, backdrops, cables, bags</td><td>Usually deducted in the year you buy them</td></tr>
<tr><td><strong>Prints, albums and products</strong></td><td>Lab orders, albums, frames, USB drives and packaging for clients</td><td>The cost of what you sell. Match it to the sale.</td></tr>
<tr><td><strong>Second shooters and assistants</strong></td><td>Day rates paid to other photographers, assistants and outside editors</td><td>Keep an invoice or record of every payment</td></tr>
<tr><td><strong>Software and subscriptions</strong></td><td>Editing software, gallery and proofing service, cloud storage, website, booking and contract tools</td><td>Only the business share, if you also use it personally</td></tr>
<tr><td><strong>Vehicle and mileage</strong></td><td>Fuel, insurance, repairs and parking, backed by a mileage log</td><td>Only the business share counts, and the log is what proves it</td></tr>
<tr><td><strong>Travel</strong></td><td>Flights, hotels and meals for destination shoots</td><td>Meals are often only partly deductible (half, in Canada)</td></tr>
<tr><td><strong>Insurance</strong></td><td>Equipment insurance and liability insurance</td><td>Keep the policy documents with the receipts</td></tr>
<tr><td><strong>Marketing</strong></td><td>Ads, bridal shows, styled shoots, sample albums, business cards</td><td>Sample albums you keep for showing clients go here, not under products</td></tr>
<tr><td><strong>Studio or home office</strong></td><td>Studio rent, or the business share of home costs if you edit at home</td><td>Home office rules are strict, so ask your accountant</td></tr>
<tr><td><strong>Phone and internet</strong></td><td>Plans used for bookings, client calls and uploads</td><td>Business share only</td></tr>
<tr><td><strong>Payment and bank fees</strong></td><td>Card processing fees, gallery store commissions, business bank fees</td><td>Record them as expenses rather than taking them off the sale</td></tr>
<tr><td><strong>Professional fees and training</strong></td><td>Accountant, bookkeeper, a lawyer for your contracts, workshops and courses</td><td>Rules for training vary, so check before claiming it</td></tr>
</tbody>
</table>
<p>For more examples across other kinds of business, see our guide to <a href="/business-expense-categories/">business expense categories</a>.</p>
HTML,
    ],

    [
      'h2' => 'A weekly and monthly bookkeeping routine for photographers',
      'anchor' => 'routine',
      'html' => <<<'HTML'
<p>Bookkeeping is easiest in small, regular sittings. Here's a routine that keeps a photography business current without eating your evenings.</p>
<h3>Every week</h3>
<ul>
<li>Capture every receipt from the week and file it under its category and its shoot.</li>
<li>Record payments that came in, and mark which booking each deposit or balance belongs to.</li>
<li>Add the week's business trips to your mileage log.</li>
<li>Send invoices for balances coming due, and a polite reminder for anything late.</li>
<li>Note anything you paid second shooters or assistants.</li>
</ul>
<h3>Every month</h3>
<ul>
<li>Go through your business bank and card statements and check every line is recorded and in the right category.</li>
<li>Review the list of unpaid balances and the deposits you're holding for shoots that haven't happened yet.</li>
<li>Move a share of the month's income into a separate tax savings account.</li>
<li>Look at what each shoot from the month actually earned, as described in <a href="#per-shoot">tracking money per shoot</a>.</li>
<li>Read down your subscriptions and cancel anything you didn't use.</li>
</ul>
<h3>Every quarter and at year end</h3>
<ul>
<li>If you're registered for sales tax, file and pay on the schedule your tax authority gives you, and pay any income tax instalments due.</li>
<li>Update your gear list with anything you bought or sold.</li>
<li>At year end, hand your accountant income by type, costs by category, the gear list with dates and costs, the mileage log and what you paid contractors.</li>
</ul>
<p>Catching a missing receipt or a wrong category in the week it happened takes seconds. Catching it ten months later takes an afternoon.</p>
HTML,
    ],

    [
      'h2' => 'Separate business and personal money first',
      'anchor' => 'separate-money',
      'html' => <<<'HTML'
<p>This is the highest-value thing on the list and it costs nothing. Open a separate bank account, and ideally a separate card, for the photography business. Run every client payment in and every gear purchase, subscription, and travel cost out through them. Keep personal spending on personal accounts.</p>
<p>Why it matters so much: when business and personal money share one account, every tax season turns into going through hundreds of transactions deciding which were work, the lens or the lunch. Mixed accounts also hide whether you're actually making money, because the camera payment sits in the same list as the grocery run. And if a tax authority ever looks closely, clean separation is the difference between a quick check and a deep one.</p>
<p>You don't need a fancy business account with monthly fees. A second basic account in the business name is enough. The discipline is the point: business money in the business account, personal money out of it. Do this one thing and half the year-end mess never starts.</p>
HTML,
    ],

    [
      'h2' => 'Deposits, retainers, and when money counts',
      'anchor' => 'deposits',
      'html' => <<<'HTML'
<p>This is the part most photographers get wrong, and it's worth a few minutes to get right. A deposit or retainer is money a client pays up front to hold a date. It's in your account, but you haven't done the work yet, so in accounting terms it isn't fully earned income until the shoot happens.</p>
<p>Two practical points come out of that. First, don't spend a deposit as if it's profit. If a couple cancels, or the shoot moves, that money may have to go back, and a deposit you've already spent on a new lens is a problem. Treat retainers as money you're holding until you've earned it.</p>
{{illustration:invoice-doc}}
<p>Second, the timing affects which tax year the income lands in, and that depends on your accounting method and your country's rules. On a simple cash basis, you often count the money when it arrives; on an accrual basis, you count it when you've earned it. This is exactly the kind of thing worth one short question to an accountant, because getting it right keeps a January deposit from landing in the wrong year's return. Whatever the answer, the habit is the same: record every deposit, note which shoot it's for and which part is still owed, so the full picture of a booking, deposit plus balance, is always clear.</p>
HTML,
    ],

    [
      'h2' => 'Track money per shoot, not just per month',
      'anchor' => 'per-shoot',
      'html' => <<<'HTML'
<p>This is the habit that turns bookkeeping from a chore into a tool that tells you whether your prices work. For each shoot, track what came in and what went out: the deposit and balance on the income side, and the direct costs on the other, travel to the venue, a second shooter, prints or album costs, props, parking, any gear rented for the day. The gap is what that shoot actually earned.</p>
<p>Do that for a few months and patterns appear fast. You might find weddings pay well but eat a whole weekend once editing is counted, while smaller portrait sessions earn more per hour than you thought. That's the information that lets you price properly and choose the work that's actually worth it, instead of guessing.</p>
<p>It doesn't need special software to start. Give every shoot a short name, the client and date, and tag every cost and payment with it. Receipts are where this usually falls apart, because a pile of untagged receipts at month-end can't be split back to shoots from memory. The fix is to capture each receipt when you get it and note the shoot then. A phone photo, or a <a href="/best-free-ai-receipt-scanner/">receipt-scanning app</a> that lets you tag the job, both work. Doing it on the spot matters more than which tool you use.</p>
HTML,
    ],

    [
      'h2' => 'Gear: deduction now or depreciation over years',
      'anchor' => 'gear',
      'html' => <<<'HTML'
<p>Gear is the biggest expense most photographers have, and how you record it makes a real difference to your tax. The key idea: a small purchase is usually a straight deduction in the year you buy it, while a large one often has to be claimed gradually over several years. That gradual claim is called depreciation, or capital cost allowance in Canada, and the threshold for where it kicks in depends on your country's rules.</p>
<ul>
<li><strong>Smaller kit, claimed now.</strong> Memory cards, filters, a cheap reflector, cables, bags. These are usually a simple business cost in the year you buy them. Keep the receipt and record it.</li>
<li><strong>Big-ticket gear, often spread out.</strong> Camera bodies, pro lenses, lighting rigs, a high-end editing computer. These can be large enough that the tax system makes you claim them over their useful life instead of all at once. You still get the full deduction, just spread across years.</li>
<li><strong>Keep the detail for each item.</strong> Note what it was, what it cost, and when you bought it. That record is what lets you, or your accountant, decide correctly between an immediate write-off and a multi-year claim, and what proves the deduction if you're ever asked.</li>
</ul>
<p>The exact thresholds and rules vary a lot by country and change over time, so this is a good place to check your local guidance or ask an accountant. But the bookkeeping habit is universal: keep a clean record of every gear purchase with its date and cost, and the tax treatment can be sorted out from there.</p>
HTML,
    ],

    [
      'h2' => 'Mileage, second shooters, and mixed-use costs',
      'anchor' => 'other-costs',
      'html' => <<<'HTML'
<p>Beyond gear, these are the costs photographers most often under-claim, which means paying more tax than you owe. Each needs a record kept as you go.</p>
<ul>
<li><strong>Travel and mileage.</strong> Driving to shoots, scouting locations, and trips to suppliers are deductible, but only the business share. Most tax systems let you either log business kilometres and claim a per-kilometre rate, or track all vehicle costs and claim the business percentage. Either way you need a record kept through the year, because nobody remembers a year of driving in April.</li>
<li><strong>Second shooters and assistants.</strong> When you pay another photographer or an assistant for a day, that's a business cost. Pay traceably where you can and keep a record or invoice for each payment. Many countries also want you to report what you paid contractors over the year, so collect their business name and details up front rather than chasing them the following spring.</li>
<li><strong>Mixed personal and business use.</strong> The laptop, the phone, the car, sometimes a camera you also use for personal photos. Only the business percentage is deductible, so estimate a fair split and keep a note of how you worked it out.</li>
</ul>
<p>The theme across all of these is the same as gear: the deduction is only as good as the record. Capture it when it happens and the claim is solid. Try to rebuild it at tax time and you'll undercount, which is just paying extra tax for nothing.</p>
HTML,
    ],

    [
      'h2' => 'Set tax money aside as you get paid',
      'anchor' => 'tax-time',
      'html' => <<<'HTML'
<p>Because photography income arrives in lumps and the tax on it is owed later, the bill can be a shock if you've spent everything as it came in. The fix is a habit, not a calculation: move a slice of every payment into a separate tax savings account as it lands, and don't touch it. Your accountant can suggest a sensible percentage for your income and region, but the act of setting it aside as you get paid is what keeps the bill from hurting. If you collect sales tax, that money goes in the same account, because it was never yours to spend.</p>
{{illustration:checklist}}
<p>Then hand your accountant clean totals at year end, with receipts available if asked. Accountants bill by the hour, so the cleaner your numbers, the smaller the bill. The photographers who dread tax season are almost always the ones who left it all to the end. The ones who keep the weekly routine barely notice it, and they get the bonus prize: real numbers that tell them which work is actually worth booking.</p>
HTML,
    ],

    [
      'h2' => 'How much does a bookkeeper cost for a photographer?',
      'anchor' => 'bookkeeper-cost',
      'html' => <<<'HTML'
<p>There's no single price, and we'd rather not quote a figure we can't back up, because rates vary a lot by city, by experience and by the state of your records. What you can control is what drives the bill:</p>
<ul>
<li><strong>How they charge.</strong> Some bookkeepers bill by the hour. Many offer a monthly package priced by how many transactions and accounts you have.</li>
<li><strong>How many transactions you have.</strong> A photographer with a few shoots a month and one bank account is a small job. Dozens of shoots, several cards and a pile of gear receipts is a bigger one.</li>
<li><strong>How tidy the records are.</strong> Catching up a year of unsorted receipts costs far more than keeping current books ticking over.</li>
<li><strong>Bookkeeper or accountant.</strong> A bookkeeper keeps the records through the year. Your tax return, and advice on things like depreciation, usually come from an accountant and are billed separately, whether or not you hire a bookkeeper.</li>
</ul>
<h3>Doing it yourself versus hiring someone</h3>
<p>Doing your own books costs your time plus software, and the software can be free. Argo Books, for example, is free with no time limit for up to {argo_free_invoice_limit} invoices and {argo_free_receipt_scan_limit} receipt scans a month, and Premium is ${argo_premium_monthly} a month in Canadian dollars. Hiring a bookkeeper costs money but gives you the hours back. The fair test is your own time: get a quote, then compare it with what those hours would earn you shooting or editing. If the books take a short weekly sitting, doing them yourself usually wins. If they eat whole evenings you could bill for, or you keep falling behind, a bookkeeper pays for themselves. Many photographers split the job: they capture receipts and log payments themselves, and pay an accountant once a year to check the work and file. To pick software for the do-it-yourself route, see our comparison of the <a href="/best-accounting-software-for-photographers/">best accounting software for photographers</a>.</p>
HTML,
    ],

    [
      'h2' => 'Bookkeeping for cinematographers and videographers',
      'anchor' => 'cinematographers',
      'html' => <<<'HTML'
<p>Everything above applies to video work, with a few differences worth setting up for from the start:</p>
<ul>
<li><strong>Day rates and kit fees.</strong> Freelance shooters often bill a day rate for their time and a separate kit fee for the camera package they bring. Record them as separate income lines so you can see what your gear earns on its own.</li>
<li><strong>Bigger gear that changes often.</strong> Cinema cameras, gimbals, lenses and audio kit cost more and get replaced more often, so the gear list matters even more. Record sales of old kit too, because selling an item you've been depreciating can change your tax.</li>
<li><strong>Crew.</strong> Sound recordists, gaffers, assistants and editors are usually paid per day or per project. Track each payment against the production and collect their details up front.</li>
<li><strong>Costs per production.</strong> Tag every cost, including rentals, location fees, music licences and storage drives, to the production it belongs to, the same way photographers track per shoot.</li>
<li><strong>Usage and licensing fees.</strong> If clients pay extra for usage rights or footage licensing, record that as its own income type, so you can see how much of your income comes from licensing.</li>
</ul>
HTML,
    ],

  ],

  'callout_after_section_index' => 5,

  'tool_callout_text' => 'Argo Books can scan receipts, track costs against each shoot, and keep your photography books current as you go.',
  'tool_callout_cta' => 'Try Argo Books for free',
  'tool_callout_url' => '/downloads/',

  'faqs' => [
    [
      'q' => 'How should I record a deposit for a shoot months away?',
      'a' => 'Record the money the moment it lands, note which shoot it\'s for, and note how much of the booking is still owed, so the full picture of deposit plus balance is always clear. The trickier question is when it counts as income for tax, which depends on your accounting method and your country. On a simple cash basis you often count it when it arrives; on an accrual basis you count it when the shoot happens and you have earned it. This is worth one short question to an accountant, because it decides which tax year a January deposit belongs in. Whatever the answer, don\'t spend a deposit as profit until the work is done, since cancellations and date changes can mean handing it back.',
    ],
    [
      'q' => 'Can I deduct a new camera all at once, or do I spread it out?',
      'a' => 'It depends on the cost and your country\'s rules. Smaller gear like cards, filters, and cables is usually a straight deduction in the year you buy it. A big purchase like a pro camera body, a set of lenses, or a high-end editing computer is often large enough that the tax system makes you claim it gradually over several years, which is called depreciation. You still get the full deduction, just spread out. The thresholds change by country and over time, so check your local guidance or ask an accountant. The bookkeeping habit is the same either way: keep a record of each gear purchase with its date and exact cost, and the tax treatment can be worked out from there.',
    ],
    [
      'q' => 'How do I handle gear I use for both work and personal photos?',
      'a' => 'Only the business share of a mixed-use item is deductible, so the job is to set a fair split and keep a note of how you reached it. For a camera that shoots paid jobs and family holidays, estimate roughly what percentage of its use is business and apply that to the cost. The same logic covers a laptop that edits client work and streams films, a phone used for bookings and personal calls, and a car driven to shoots and to the shops. Tax authorities accept a reasonable, honest estimate far more readily than a guess made up at year-end, so jot down your reasoning when you buy the item, while the split is fresh.',
    ],
    [
      'q' => 'Do I need accounting software, or is a spreadsheet enough?',
      'a' => 'A spreadsheet is genuinely enough to start, especially if you shoot a small number of jobs and keep it current. Plenty of photographers run for years on a separate bank account, a spreadsheet tracking income and costs per shoot, and a folder of receipt photos. Software earns its place as volume grows: lots of shoots, lots of gear and subscription receipts, second shooters to track, and travel to log are where typing it all in becomes the bottleneck, and a tool that scans receipts and tags them to shoots saves real time. Start with whatever you will actually keep up with. A simple system used every week beats a powerful one you ignore.',
    ],
    [
      'q' => 'Is this article just trying to sell me Argo Books?',
      'a' => 'Argo Books appears in a callout you can ignore and once as an example of free software, and yes, this is the Argo Books site, so read it with that in mind. But the advice here does not depend on our tool. Separating your accounts, handling deposits properly, tracking costs per shoot, recording gear with its date and cost, and setting tax money aside are habits that work with a spreadsheet, a notebook, or any accounting app. If you take only the habits and never look at Argo Books, the guide did its job. We would rather you price your work properly and claim every deduction you are owed than buy software you don\'t need.',
    ],
  ],

  'related_niche_slugs' => [
    'photographer',
    'freelance',
    'designer',
  ],

  'related_article_slugs' => [
    'best-accounting-software-for-photographers',
    'bookkeeping-for-freelancers',
    'small-business-tax-deductions',
    'how-to-track-business-expenses-without-spreadsheets',
  ],
];
