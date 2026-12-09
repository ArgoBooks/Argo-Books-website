<?php
// guides/data/how-to-invoice-clients.php
// See guides/data/_template.php for schema.

return [

  'slug' => 'how-to-invoice-clients',

  'h1' => 'How to invoice clients: a step-by-step guide',

  'meta_title' => 'How to Invoice Someone: Billing Clients Step by Step',

  'meta_description' => 'How to invoice someone in six steps: what goes on a client invoice, payment terms, sending it, and billing clients for expenses and vendor costs.',

  'schema_type' => 'HowTo',

  // Guides hub: category + ordering (lower hub_weight lists first).
  'category' => 'invoicing',
  'hub_weight' => 10,

  'published' => '2026-05-30',

  'updated' => '2026-12-08',

  'reading_time_min' => 20,

  'total_time_iso8601' => null,

  'intro_html' => <<<'HTML'
<p>Sending an invoice should take five minutes, not an afternoon. If it does take an afternoon, the problem is almost always one of two things: the price was never settled in writing, or the invoice itself is missing a detail the client needs before they can pay. Both are fixable, and both happen before you ever open a template.</p>
<p>This guide starts with the short answer, six steps in the order you actually do them, then walks through each one in detail. After the steps it covers the question that trips up a lot of people: how to bill a client for expenses and costs you paid to other vendors on their behalf, with or without a markup, including a worked example. No accounting background needed.</p>
HTML,

  'sections' => [

    [
      'h2' => 'How do I invoice someone? The short answer',
      'anchor' => 'quick-answer',
      'html' => <<<'HTML'
<p>To invoice someone, agree the price, put your details and theirs on an invoice with a unique number, list what you did with the amounts and any tax, set a due date, email it as a PDF, and follow up if it isn't paid on time. In order:</p>
<ol>
<li><strong><a href="#decide-what-to-charge">Agree what you're charging.</a></strong> Settle the price, the billing model (hourly, fixed fee or milestones) and any deposit in writing before the work starts.</li>
<li><strong><a href="#gather-details">Gather the details.</a></strong> Your business name and contact details, the client's legal name and address, an invoice number, the invoice date, the due date, and the client's purchase order number if they gave you one.</li>
<li><strong><a href="#fill-out-invoice">Fill out the invoice.</a></strong> One line per thing you're billing, each with a description, quantity and rate. Add any expenses you're passing on, then sales tax if you're registered, and check the total.</li>
<li><strong><a href="#payment-terms">Pick your payment terms.</a></strong> Due on receipt, Net 15 or Net 30, plus how the client can pay and any late fee.</li>
<li><strong><a href="#send-invoice">Send it.</a></strong> Email a PDF with the invoice number in the subject line and a three-sentence message.</li>
<li><strong><a href="#track-and-follow-up">Track it and follow up.</a></strong> Mark it paid when the money lands, and send a polite reminder the day after the due date if it hasn't.</li>
</ol>
<p>Billing a client and invoicing a client mean the same thing. "Bill" is the everyday word and "invoice" is the name of the document, so when someone asks how to bill a client, the answer is these same six steps. If you want to try it now, the <a href="/free-invoice-generator/">free invoice generator</a> walks you through the fields and gives you a PDF to send.</p>
HTML,
    ],

    [
      'h2' => 'Step 1: Decide what to charge for',
      'anchor' => 'decide-what-to-charge',
      'step_name' => 'Decide what to charge for',
      'step_text' => 'Agree the price and the billing model with the client in writing before any work starts. Hourly, fixed-fee, and milestone billing each work, but the number has to be locked in.',
      'html' => <<<'HTML'
<p>The single biggest reason invoices get paid late isn't the invoice. It's the conversation that never happened before the work started. If the client and you have different numbers in your heads, the invoice is going to feel like a surprise, and a surprise invoice gets parked on someone's desk.</p>
<p>Pick one of three billing models and write it down somewhere both sides can see, even if that's just a paragraph in an email reply:</p>
<ul>
<li><strong>Hourly.</strong> Best when the scope is genuinely unclear, for example IT support, ongoing consulting, or quick patch jobs. Agree to the hourly rate, the rounding rule (most people round to the nearest 15 minutes), and a not-to-exceed ceiling so the client isn't staring down an open invoice.</li>
<li><strong>Fixed-fee.</strong> Best when both sides understand the deliverable, for example a logo design, a one-page website, or a kitchen tile job. Write down exactly what's included, and what counts as a change order. Two revision rounds is a common ceiling. Anything past that is billed at your hourly rate.</li>
<li><strong>Milestone or progress billing.</strong> Best for projects over a few thousand dollars or longer than a couple of weeks. A common split is 50% up front, 25% at the midpoint, and 25% on completion. For construction and renovation work, a 30/30/30/10 split is also normal, with the final 10% held until final inspection is signed off.</li>
</ul>
<p>Three numbers go in the agreement: the price, the billing model, and any deposit. If you'll be buying materials or paying other vendors for the job, add a fourth line saying how those costs are billed: at cost, or with a markup. The <a href="#invoice-expenses">expenses section</a> below covers that in detail. A plumber finishing a Saturday job for a homeowner will usually have all of this settled before the van gets unloaded. A consultant taking on a six-month engagement will have it in a one-page scope document. The format doesn't matter, but the writing-it-down does. If the only place the price exists is a verbal call, the invoice is going to feel like a quote, and quotes get negotiated. For help setting the number itself, see <a href="/how-to-price-your-services/">how to price your services</a>.</p>
HTML,
    ],

    [
      'h2' => 'Step 2: Gather your details',
      'anchor' => 'gather-details',
      'step_name' => 'Gather your details',
      'step_text' => 'Pull together your business name and address, the client details, an invoice number, the date, and a due date. Have them ready before you open the invoice form.',
      'html' => <<<'HTML'
<p>Every invoice needs the same six pieces of information. Get them on the screen before you start filling in line items, and the rest of the process takes about three minutes.</p>
<ul>
<li><strong>Your business name and address.</strong> The legal name if you have a registered business, or your own name if you're a sole trader operating under your name. Include a phone number and an email. If you have a tax ID (ABN in Australia, EIN in the United States, GST/HST number in Canada, VAT number in the UK and EU), that goes here too.</li>
<li><strong>Client name and address.</strong> Use the legal name of the business you're billing, not a trading name or a contact person. If the client is an individual, include their full name and address. The address is what gets your invoice through accounts payable on the other side. Without it, an AP clerk will sometimes bounce the invoice back.</li>
<li><strong>Invoice number.</strong> A unique number that doesn't repeat. The simplest scheme is sequential: 0001, 0002, 0003. Many businesses prefix the year (2026-0001) so the books reset cleanly each year. Whatever scheme you pick, never reuse a number. See <a href="/invoice-numbering-best-practices/">invoice numbering best practices</a> for different options.</li>
<li><strong>Invoice date.</strong> The day you're sending it, not the day the work happened. The due date is calculated from this.</li>
<li><strong>Due date.</strong> Calculated from the invoice date plus your payment terms. For example, 30 days from the invoice date.</li>
<li><strong>Purchase order or job reference.</strong> If the client gave you a PO number, put it on the invoice. Larger clients won't pay without it. Small clients usually don't have one, and that's fine.</li>
</ul>
{{illustration:checklist}}
<h3>Invoicing against a client's purchase order</h3>
<p>When a client sends you a purchase order, it's their internal approval to spend a set amount on set items. Their accounts payable team will match your invoice to it line by line, so copy the PO number exactly, describe the items the way the PO does, and keep your prices the same as the PO. If the job grew, get the client to update the PO or issue a new one before you invoice for the extra. An invoice that's higher than its PO usually gets held until someone approves the difference, which can add weeks.</p>
<p>Spending two minutes on this list before you open the invoice form is the difference between a finished invoice and three rounds of email back and forth asking for a missing address. For the full list of required and optional fields, see <a href="/what-to-include-on-an-invoice/">what to include on an invoice</a>.</p>
HTML,
    ],

    [
      'h2' => 'Step 3: Fill out the invoice',
      'anchor' => 'fill-out-invoice',
      'step_name' => 'Fill out the invoice',
      'step_text' => 'Open an invoice generator or template, drop in your line items and any expenses you are passing on, set the tax rate, and check the totals match what was agreed.',
      'html' => <<<'HTML'
<p>This is the quick part. Open whatever tool you're using, paste in the details from Step 2, and add the line items.</p>
<p>A line item has three fields: a description, a quantity, and a rate. Two examples:</p>
<ul>
<li>Description: "Website redesign, fixed fee". Quantity: 1. Rate: 4500. Line total: 4500.</li>
<li>Description: "Consulting (per hour)". Quantity: 12. Rate: 150. Line total: 1800.</li>
</ul>
<p>Use one line per distinct thing you're billing for, not one line per task. Three lines of "Email", "Phone call", and "Notes" reads as nickel-and-diming. One line of "Project setup and discovery, 4 hours" reads as a professional billing for their time. Expenses you're passing on to the client, such as materials, travel or a subcontractor, go on their own lines below your fees, so the client can see what was your work and what was a cost you covered.</p>
<p>Set the <a href="/tax-on-invoices-country-guide/">tax rate</a> next. The rate depends on where you are and what you sell. For example:</p>
<ul>
<li>Sales tax in the United States: varies by state and sometimes by city. Most states tax goods but not most services. Some states tax labour on new construction but not on repair. Check your state revenue site.</li>
<li>GST in Australia: a flat 10% if you're registered. You must register once turnover passes $75,000 AUD.</li>
<li>GST/HST in Canada: 5 to 15% depending on province. Registration is mandatory once you pass $30,000 CAD in revenue over four quarters.</li>
<li>VAT in the UK: standard rate is 20%, with a registration threshold of GBP 90,000 over a rolling 12 months.</li>
</ul>
<p>If you're below the registration threshold for your country, you usually don't add tax. If you're above it, you do. Rules vary, so check with an accountant for your situation before making a final call.</p>
<p>Check the totals at the bottom one more time. The subtotal is the sum of the line items. Tax is calculated on the subtotal (or on each taxable line, if you have a mix). The total is what the client owes. If you've already taken a deposit, enter it in the amount paid field so the balance due reflects what's actually outstanding. The guide on <a href="/how-to-take-a-deposit-on-an-invoice/">taking a deposit on an invoice</a> shows how that looks on the page.</p>
HTML,
    ],

    [
      'h2' => 'Step 4: Pick your payment terms',
      'anchor' => 'payment-terms',
      'step_name' => 'Pick your payment terms',
      'step_text' => 'Choose Net 30, Net 15, or Due on Receipt, write the terms on the invoice, and note any late fee.',
      'html' => <<<'HTML'
<p>Payment terms are the rule that turns the invoice date into a due date. Three common choices, in order of how fast they get you paid:</p>
<ul>
<li><strong>Due on Receipt.</strong> Payment is expected as soon as the client gets the invoice. Best for one-off jobs with new clients, small consumer work (a plumber finishing a Saturday job, a photographer delivering wedding photos), and any situation where you don't want to extend credit.</li>
<li><strong>Net 15.</strong> Payment due 15 days after the invoice date. Common for established small-business clients and most freelance and contracting work with homeowners.</li>
<li><strong>Net 30.</strong> Payment due 30 days after the invoice date. The standard for commercial clients, agencies, and anyone running a formal accounts-payable cycle. If you're billing a corporate client, expect Net 30 by default and Net 45 or Net 60 in some industries.</li>
</ul>
<p>Shorter terms get paid faster on average than longer ones, and clients tend to push toward the back of any window you give them. A Net 30 invoice typically lands in the bank around five to six weeks after it goes out. A Due on Receipt invoice tends to clear in one to two weeks. The trade-off is whether the speed-up is worth the relationship cost on bigger clients who run on monthly cycles.</p>
<p>Say how the client can pay, too: e-transfer, bank transfer, card through a payment link, or cheque. Every extra step between "I should pay this" and "paid" costs you days, so a card link or bank details printed right on the invoice help.</p>
<p>Write a <a href="/late-fees-when-and-how-to-charge/">late fee</a> into the Terms section so it isn't a surprise later. The standard is 1.5% per month on overdue balances, which works out to 18% per year. Some states cap late fees, so check your local rules. The <a href="/late-fee-calculator/">late fee calculator</a> works out the amount on any overdue balance.</p>
<p>For the full breakdown of when to use each, see <a href="/net-30-vs-due-on-receipt/">Net 30 vs Due on Receipt</a>.</p>
HTML,
    ],

    [
      'h2' => 'Step 5: Send the invoice',
      'anchor' => 'send-invoice',
      'step_name' => 'Send the invoice',
      'step_text' => 'Email a PDF of the invoice to the client. Use a clear subject line that includes the invoice number, and keep the body short.',
      'html' => <<<'HTML'
<p>Send it by email, as a PDF attachment. PDF over Word for the formal send: the layout is locked, the file opens on any device, and accounts payable systems are built to handle PDFs. A Word file can shift when the client opens it in a different version, and it looks like a draft rather than a final document.</p>
{{illustration:invoice-doc}}
<p>The subject line decides whether the email gets opened today or sits in the inbox. Include your business name, the word "invoice", and the invoice number. A subject like this works well:</p>
<p><strong>Subject: Invoice 2026-0042 from [Your Business Name], due June 29</strong></p>
<p>The body of the email should be three sentences. Long emails don't get read, and they don't need to be. Here's a copy-and-paste template:</p>
<p><em>Hi [Client first name],</em></p>
<p><em>Please find attached invoice 2026-0042 for [project or work description], totaling $[amount]. Payment is due by [due date], and you can pay by [payment method]. Let me know if you need anything else from me to get this processed.</em></p>
<p><em>Thanks,<br>[Your name]</em></p>
<p>That's it. Attach the PDF and send. Two extra notes:</p>
<ul>
<li>CC accounts payable if the client has given you their contact email. At larger companies, the person who hired you is rarely the person who pays you, and sending only to the hiring contact adds days to the cycle.</li>
<li>Keep your sent folder. The email is the timestamp on when the invoice was delivered, and it's what you reach for if the client later claims they never got it.</li>
</ul>
<p>If you don't have invoicing software yet, the guide on <a href="/how-to-send-an-invoice-for-free/">how to send an invoice for free</a> covers the no-cost ways to do it.</p>
HTML,
    ],

    [
      'h2' => 'Step 6: Track it and follow up',
      'anchor' => 'track-and-follow-up',
      'step_name' => 'Track it and follow up',
      'step_text' => 'Record the invoice in a spreadsheet or accounting app, mark it paid when the money lands, and follow up the day after it is due if it has not.',
      'html' => <<<'HTML'
<p>Sending the invoice isn't the finish line. Tracking it is. Until the money is in your account, the invoice is an open task.</p>
<p>For one or two invoices a month, a spreadsheet is fine. Five columns: invoice number, client, amount, due date, status. Mark the row paid as soon as the money lands. Sort by due date so the next thing to chase is always at the top.</p>
<p>Once you're sending five or more invoices a month, a spreadsheet starts dropping things. Switch to an accounting app like Argo Books. The app tracks the sent date, the due date, the paid date, and partial payments automatically, and it shows you what's outstanding without you having to type it in. The cost of a missed invoice is more than the cost of the app.</p>
<p>On the day after the due date, check the inbox and the bank. If the payment hasn't arrived, send a short reminder that same day. Waiting a week to send the first nudge teaches the client that your deadline is soft. The reminder should be friendly: "Hi [name], just a quick heads-up that invoice 2026-0042 was due yesterday and I haven't seen the payment land yet. Let me know if there's anything blocking it from your end."</p>
<p>Most late payments come unstuck after one polite reminder. The rest usually need a second nudge a week later, and only a small fraction require any formal escalation beyond that. For the full sequence, including what to say in the second and third reminders, see <a href="/how-to-follow-up-on-unpaid-invoices/">how to follow up on unpaid invoices</a>.</p>
HTML,
    ],

    [
      'h2' => 'How to invoice clients for expenses and vendor costs',
      'anchor' => 'invoice-expenses',
      'html' => <<<'HTML'
<p>To bill a client for an expense, add it to the invoice as its own line, at cost or with the markup you agreed, and keep the receipt to back it up. That works the same whether it's a small out-of-pocket cost or a big bill from another vendor that you're passing through.</p>
<h3>Reimbursable expenses and pass-through vendor costs</h3>
<p>There are two kinds of cost you might bill back to a client:</p>
<ul>
<li><strong>Out-of-pocket expenses.</strong> Small costs you pay while doing the work: travel, parking, mileage, courier fees, a permit, a stock photo licence. These are often called reimbursable expenses.</li>
<li><strong>Vendor costs.</strong> Bigger costs from another business that you arrange and pay for the client: a subcontractor, a print run, materials from a supplier, software or hosting bought for their project. These are often called pass-through costs, because the money passes through you on its way from the client to the vendor.</li>
</ul>
<p>Both go on the invoice the same way. The only real decisions are whether to add a markup and how sales tax applies.</p>
<h3>Should you mark up expenses?</h3>
<p>There's no standard markup on expenses. Some businesses bill everything at cost, some add a handling fee, and the right choice depends on your trade and your clients. A markup is fair when the cost takes real work: finding the vendor, managing them, paying their bill up front and waiting weeks for your client to pay you back, and carrying the risk if the client never does. Billing at cost makes sense for small, quick expenses like parking, where a markup feels petty.</p>
<p>Whichever you choose, say it in the agreement before the work starts, for example "Materials and subcontractors are billed at cost plus 15%" or "Travel is billed at cost with receipts." Some larger clients and most government buyers insist on expenses at cost, so check their terms first. A markup the client didn't know about is the fastest way to turn a routine invoice into an argument. The <a href="/markup-margin-calculator/">markup and margin calculator</a> shows what a given markup earns you.</p>
<h3>Worked example: billing a client for vendor costs</h3>
<p>A designer in Ontario, registered for HST, builds a brochure for a client. The agreement says design is a fixed $2,000, stock photos are billed at cost, and printing is billed at cost plus 15%. She paid $120 for the photo licences and $400 to the print shop, both before tax. Here's the invoice:</p>
<table>
<thead>
<tr><th>Line</th><th>Cost to her</th><th>Markup</th><th>Billed to client</th></tr>
</thead>
<tbody>
<tr><td>Brochure design, fixed fee</td><td>n/a</td><td>n/a</td><td>$2,000.00</td></tr>
<tr><td>Stock photo licences (at cost, receipt attached)</td><td>$120.00</td><td>None</td><td>$120.00</td></tr>
<tr><td>Printing, 500 brochures (cost plus 15%)</td><td>$400.00</td><td>$60.00</td><td>$460.00</td></tr>
<tr><td><strong>Subtotal</strong></td><td></td><td></td><td><strong>$2,580.00</strong></td></tr>
<tr><td>HST at 13%</td><td></td><td></td><td>$335.40</td></tr>
<tr><td><strong>Total due</strong></td><td></td><td></td><td><strong>$2,915.40</strong></td></tr>
</tbody>
</table>
<p>Billed at cost with no markup, the printing line would be $400, the subtotal $2,520, the HST $327.60 and the total $2,847.60. The markup earns her $60 for managing the print job and paying the printer before the client paid her.</p>
<p>Notice she billed the printing from its pre-tax price. The print shop charged her HST on top of the $400, but as a registered business she claims that HST back as an input tax credit, so passing it on as well would charge the client twice. HST is then added once, on the whole invoice.</p>
<h3>Do you charge sales tax on expenses you bill back?</h3>
<p>In Canada, usually yes. The CRA treats an expense you bill back as part of the price of your service, so if you're registered, you charge GST/HST on it, leaving out any GST/HST you paid that you can claim back as an input tax credit. The exception is a cost you pay purely as the client's agent, such as a government filing fee in the client's own name; that kind of payment, often called a disbursement, is passed on without GST/HST. The CRA explains the difference in its info sheet on out-of-pocket expenses. In the United States it depends on the state and on whether your service is taxable there, so check your state revenue site or ask an accountant. The <a href="/tax-on-invoices-country-guide/">tax on invoices country guide</a> covers the basics for each country.</p>
<h3>How to show expenses on the invoice</h3>
<ul>
<li><strong>Give each expense its own line,</strong> below your fees, with a plain description: "Courier to client office, May 12" beats "Misc."</li>
<li><strong>Group small ones</strong> if there are many: "Travel expenses, May (8 receipts attached)" with the receipts in the same PDF or email.</li>
<li><strong>Attach the receipts</strong> for anything billed at cost. If the agreement says at cost, the line must match the receipt.</li>
<li><strong>Bill expenses on the same schedule as your fees,</strong> not months later. Expenses invoiced long after the job are the ones clients question.</li>
</ul>
<h3>Keep track of what's billable</h3>
<p>Mark each cost as billable to a client the moment you pay it, or it slips through and you end up paying for the client's printing yourself. In a spreadsheet, a "billable to" column next to each expense is enough. Most accounting apps have a billable expense setting: in Canada, QuickBooks Online offers billable expenses with an automatic markup on its Plus and Advanced plans, and FreshBooks lets you add an expense to an invoice with a markup and the receipt attached. On your own books, the cost is still recorded as a business expense and the amount the client pays back is income, so the markup is what's left as profit. The guide on <a href="/what-counts-as-a-business-expense/">what counts as a business expense</a> covers how to record them.</p>
HTML,
    ],

    [
      'h2' => 'What should you use to make a client invoice?',
      'anchor' => 'invoice-tools',
      'html' => <<<'HTML'
<p>For a handful of invoices a year, a free generator or template is enough; once you're sending several a month, use invoicing software that tracks what's been paid. Here are the common options, with regular monthly prices in Canadian dollars at the time of writing.</p>
<table>
<thead>
<tr><th>Option</th><th>Cost (CAD/mo)</th><th>Good for</th></tr>
</thead>
<tbody>
<tr><td><strong>Free invoice generator</strong></td><td>Free</td><td>A one-off invoice as a PDF, with nothing to sign up for. Nothing is saved, so you track payments yourself.</td></tr>
<tr><td><strong>Word, Excel or Google Sheets template</strong></td><td>Free</td><td>A few invoices a month if you're happy to number and track them by hand.</td></tr>
<tr><td><strong>Wave</strong></td><td>Free, ${wave_pro} Pro</td><td>Unlimited invoices with free bookkeeping attached, in the browser.</td></tr>
<tr><td><strong>Square Invoices</strong></td><td>Free, ${square-invoices_plus} Plus</td><td>Unlimited invoices, with recurring invoices on the free plan.</td></tr>
<tr><td><strong>Zoho Invoice</strong></td><td>Free</td><td>Up to 500 invoices a year, with no paid plan to grow into.</td></tr>
<tr><td><strong>FreshBooks</strong></td><td>${freshbooks_lite} Lite, ${freshbooks_plus} Plus</td><td>Freelancers who bill by time and rebill expenses with a markup. Lite is limited to 5 clients.</td></tr>
<tr><td><strong>QuickBooks Online</strong></td><td>${quickbooks_lite} Lite, ${quickbooks_plus} Plus</td><td>Full accounting. Billable expenses with markup start on Plus.</td></tr>
<tr><td><strong>Argo Books</strong></td><td>Free, ${argo_premium_monthly} Premium</td><td>{argo_free_invoice_limit} invoices a month free, unlimited on Premium, with your books on your own computer and no internet needed.</td></tr>
</tbody>
</table>
<p>You can start with the <a href="/free-invoice-generator/">free invoice generator</a> or a ready-made <a href="/invoice-template/">invoice template</a>, and if you'd rather build your own, see <a href="/how-to-make-an-invoice-in-excel/">how to make an invoice in Excel</a>. For a fuller side-by-side with card fees and limits, see <a href="/best-invoicing-software-for-small-business/">the best invoicing software for small business</a>.</p>
HTML,
    ],

  ],

  'callout_after_section_index' => 3,

  'tool_callout_text' => 'You can fill in your details right now in the free invoice generator and download the result.',
  'tool_callout_cta' => 'Open the invoice generator',

  'faqs' => [
    [
      'q' => 'How do I invoice someone for the first time?',
      'a' => 'Agree the price in writing, then make an invoice with your business name and contact details, the client\'s legal name and address, an invoice number (0001 is fine for your first), the date, a due date, and a line for each thing you did with its amount. Add sales tax only if you\'re registered for it. Save it as a PDF and email it with the invoice number in the subject line. A free invoice generator does the layout for you, so the first one takes about ten minutes and the next ones take five.',
    ],
    [
      'q' => 'How do I bill a client for expenses?',
      'a' => 'Put each expense on its own line below your fees, describe it plainly, and attach the receipt. Bill it at cost or with the markup you agreed in advance. If you\'re registered for GST/HST in Canada, bill the expense from its pre-tax price, since you claim the tax you paid back as an input tax credit, and then charge GST/HST on the whole invoice. A cost you paid purely as the client\'s agent, such as a filing fee in their name, is passed on without GST/HST.',
    ],
    [
      'q' => 'Can I add a markup to expenses I bill a client?',
      'a' => 'Yes, as long as the client agreed to it before the work started. There is no standard rate: some businesses bill everything at cost and others add a percentage to cover the time spent arranging the purchase and the wait to be paid back. Write the rule into your agreement, such as cost plus 15% on materials, and keep receipts so the client can see the cost behind each line. Some larger clients and government buyers only accept expenses at cost.',
    ],
    [
      'q' => 'Do I need a tax ID on every invoice?',
      'a' => 'It depends on where you are and whether you\'re registered for the relevant tax. In Australia, your ABN has to appear on every invoice, and without it the buyer is required to withhold PAYG at 47%. In Canada, if you\'re registered for GST/HST you have to show the registration number on invoices of $100 or more (tax-inclusive), and add the buyer\'s name once an invoice reaches $500 or more. In the United States, an EIN isn\'t required on most invoices, though larger clients often ask for a W-9. In the UK and EU, VAT-registered businesses must show the VAT number. If you\'re not registered for any tax and you\'re below the threshold for your country, you usually don\'t need a tax ID on the invoice at all.',
    ],
    [
      'q' => 'How soon should I send the invoice after finishing work?',
      'a' => 'Same day if you can, and within 48 hours at the outside. The faster the invoice goes out, the faster it gets paid, and the more recent the work is in the client\'s head. Invoices that arrive two weeks after the job feel disconnected from what was delivered, and they end up at the back of the AP queue. For ongoing work, set a regular cadence: weekly for hourly work, monthly for retainers, or per milestone for project work. Pick the cadence in advance and stick to it, so the client knows when to expect the next bill.',
    ],
    [
      'q' => 'Can I invoice without a registered business?',
      'a' => 'Yes, in most countries. As a sole trader you can invoice under your own name with your own address and your personal tax identifier if you have one. In the United States, that means using your Social Security Number on the W-9 if you don\'t have an EIN. In Australia, you can apply for an ABN as a sole trader at no cost. In the UK, you can operate as a sole trader without registering a limited company. Once your income grows past a certain threshold, registering as a formal business often becomes useful for tax and liability reasons. Check with an accountant for your situation.',
    ],
    [
      'q' => 'Should I send a PDF or a Word file?',
      'a' => 'PDF for the formal send. The layout is locked, the file looks the same on any device, and accounts payable systems are built around PDFs. A Word file can shift when the client opens it in a different version of Word, and it reads as editable rather than final, which sometimes invites the client to "tweak" the numbers. Save the Word file in your records as a backup in case you need to edit and resend, but the version that goes to the client should be PDF. Most invoice generators, including the free one on this site, give you both formats with one click.',
    ],
    [
      'q' => 'Do I need to send an invoice if I already got paid?',
      'a' => 'Yes, in most cases. The client still needs the invoice for their records, especially if they\'re running their own books, claiming a tax deduction, or processing the payment through accounts payable. Mark the invoice as paid, show the amount paid and the zero balance due, and send it as a receipt. For very small cash jobs with a homeowner, a simple receipt may be all that\'s needed, but for any business client an invoice is the standard. Always keep a copy in your own records as well, for your own tax filing and as proof of income.',
    ],
  ],

  'related_niche_slugs' => [
    'freelance',
    'contractor',
    'consultant',
  ],

  'related_article_slugs' => [
    'what-to-include-on-an-invoice',
    'net-30-vs-due-on-receipt',
    'invoice-numbering-best-practices',
    'how-to-follow-up-on-unpaid-invoices',
  ],
];
