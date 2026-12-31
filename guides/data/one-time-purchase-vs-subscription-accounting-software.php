<?php
// guides/data/one-time-purchase-vs-subscription-accounting-software.php
// See guides/data/_template.php for schema.

// The guides hub and the sitemap load this file without config/pricing.php, so the five-year totals are only worked out on the article page.
$five_year = [];
if (function_exists('competitor_price')) {
    $total = static fn($perYear) => number_format((float) $perYear * 5);
    $five_year = [
        '{five_year:argo_premium}'         => $total(get_pricing_config()['premium_yearly_price']),
        '{five_year:zoho_books_standard}'  => $total(competitor_price('zoho-books', 'standard') * 12),
        '{five_year:xero_starter}'         => $total(competitor_price('xero', 'starter') * 12),
        '{five_year:accountedge_pro}'      => $total(competitor_price('accountedge', 'pro') * 12),
        '{five_year:quickbooks_easystart}' => $total(competitor_price('quickbooks', 'easystart') * 12),
        '{five_year:sage_pro}'             => $total(competitor_price('sage', 'pro', 'yearly')),
        '{five_year:sage_premium}'         => $total(competitor_price('sage', 'premium', 'yearly')),
    ];
}

return [

  'slug' => 'one-time-purchase-vs-subscription-accounting-software',

  'h1' => 'One-time purchase accounting software vs subscription',

  'meta_title' => 'One-Time Purchase Accounting Software vs Subscription (2026)',

  'meta_description' => 'Which accounting software can you still buy outright? One-time and free desktop options in CAD, plus 5-year costs against subscriptions.',

  'schema_type' => 'Article',

  // Guides hub: category + ordering (lower hub_weight lists first).
  'category' => 'choosing-software',
  'hub_weight' => 30,

  'published' => '2026-06-15',

  'updated' => '2026-12-08',

  'reading_time_min' => 14,

  'total_time_iso8601' => null,

  'intro_html' => <<<'HTML'
<p>A lot of people shopping for accounting software are really looking for one thing: software they can buy once and own, instead of a subscription that bills them forever. It's a reasonable wish. Paying every month for software you use a few times feels wrong, and the old way, buy the box, own the program, was simpler to understand.</p>
<p>The honest reality is that the market has moved. In Canada, QuickBooks Desktop is no longer sold to new customers, and Sage 50 and AccountEdge, which still install on your computer, are now subscriptions. This guide starts with what you can still buy outright, with prices in Canadian dollars, then adds up five years of costs for one-time, free and subscription options side by side. After that it covers the real trade-offs, updates, support, lock-in and who controls your data, and the middle ground many people miss: a free tier with no time limit.</p>
HTML,

  'sections' => [

    [
      'h2' => 'Which accounting software can you still buy outright?',
      'anchor' => 'buy-outright',
      'html' => <<<'HTML'
<p>Very little business accounting software is still sold as a one-time purchase. The well-known desktop programs have moved to subscriptions or stopped selling to new customers, so the desktop options you can own without a recurring bill are mostly free programs, plus a few small vendors that still sell a paid licence. Here's where the main names stand, with prices in Canadian dollars at the time of writing.</p>
<table>
<thead>
<tr><th>Software</th><th>How you pay</th><th>Price (CAD)</th><th>Runs on</th><th>The catch</th></tr>
</thead>
<tbody>
<tr><td><strong>GnuCash</strong></td><td>Free, nothing to buy</td><td>Free</td><td>Windows, Mac, Linux</td><td>Expects you to know double-entry bookkeeping</td></tr>
<tr><td><strong>Manager.io</strong> desktop edition</td><td>Free, nothing to buy</td><td>Free (cloud edition ${manager_cloud}/month)</td><td>Windows, Mac, Linux</td><td>Built for people comfortable with accounting terms</td></tr>
<tr><td><strong>Express Accounts</strong> by NCH</td><td>Free edition, plus paid editions</td><td>Free for businesses with fewer than five employees</td><td>Windows, Mac</td><td>Paid editions and prices change often, so check NCH's site</td></tr>
<tr><td><strong>Argo Books</strong></td><td>Free tier, or Premium subscription</td><td>Free, or ${argo_premium_monthly}/month or ${argo_premium_yearly}/year</td><td>Windows, Mac, Linux</td><td>Premium is a subscription, not a one-time purchase</td></tr>
<tr><td><strong>Sage 50</strong> (Canadian edition)</td><td>Yearly subscription</td><td>${sage_pro_yearly}/year Pro, ${sage_premium_yearly}/year Premium</td><td>Windows only</td><td>Read-only access to your data if you stop paying</td></tr>
<tr><td><strong>AccountEdge Pro</strong></td><td>Monthly subscription</td><td>About ${accountedge_pro}/month (billed US$20)</td><td>Windows, Mac</td><td>No one-time licence on offer</td></tr>
<tr><td><strong>QuickBooks Desktop</strong> Pro and Premier</td><td>Was a subscription</td><td>Not sold to new Canadian customers since April 2025</td><td>Windows</td><td>Only an option if you already have it</td></tr>
</tbody>
</table>
<h3>Desktop accounting software you can buy once</h3>
<p>If "buy once" means "never pay again," the free desktop programs are the most reliable answer: GnuCash and the Manager.io desktop edition cost nothing, run on Windows, Mac and Linux, and keep your books in a file on your own computer. Among paid programs, Express Accounts from NCH is one of the few that still offers paid editions outside a subscription, and Moneyspire sells a one-time licence, though Moneyspire is built for household finances and needs a separate licence for each computer used for business. If you are on Windows, our guide to <a href="/accounting-software-for-windows/">accounting software for Windows</a> compares the desktop options in more detail.</p>
<h3>What about QuickBooks Desktop and Sage 50?</h3>
<p>Neither is a one-time purchase in Canada anymore. Intuit stopped selling QuickBooks Desktop Pro and Premier to new Canadian subscribers in April 2025, and existing subscribers are on versions with published support end dates; our guide on <a href="/quickbooks-desktop-discontinued/">QuickBooks Desktop being discontinued</a> has the details. Sage 50 still installs on your PC, but Sage sells the Canadian edition as a yearly subscription and describes it as a lease of the licence: you can use the program only while you're on a plan, and if you stop paying you keep read-only access to your data.</p>
<p>Be wary of sellers offering cheap "lifetime" copies of programs the vendor itself only sells by subscription. If the vendor doesn't sell it that way, you can't be sure the licence is genuine or that it will keep activating.</p>
HTML,
    ],

    [
      'h2' => 'Five-year cost: one-time vs subscription',
      'anchor' => 'five-year-cost',
      'html' => strtr(<<<'HTML'
<p>Over five years, the free desktop programs cost nothing, a low-cost subscription costs a few hundred dollars, and the classic desktop subscriptions cost several thousand. Here is the arithmetic, using each vendor's regular price in Canadian dollars before tax and assuming the price never rises, which is generous to the subscriptions.</p>
<table>
<thead>
<tr><th>Software</th><th>Price today (CAD)</th><th>Five-year total (CAD)</th></tr>
</thead>
<tbody>
<tr><td><strong>GnuCash</strong></td><td>Free</td><td>$0</td></tr>
<tr><td><strong>Manager.io</strong> desktop edition</td><td>Free</td><td>$0</td></tr>
<tr><td><strong>Argo Books</strong> free tier</td><td>Free</td><td>$0</td></tr>
<tr><td><strong>Argo Books</strong> Premium, billed yearly</td><td>${argo_premium_yearly}/year</td><td>${five_year:argo_premium}</td></tr>
<tr><td><strong>Zoho Books</strong> Standard, billed yearly</td><td>${zoho-books_standard}/month</td><td>${five_year:zoho_books_standard}</td></tr>
<tr><td><strong>Xero</strong> Starter</td><td>${xero_starter}/month</td><td>${five_year:xero_starter}</td></tr>
<tr><td><strong>AccountEdge Pro</strong></td><td>About ${accountedge_pro}/month</td><td>About ${five_year:accountedge_pro}</td></tr>
<tr><td><strong>QuickBooks Online</strong> EasyStart</td><td>${quickbooks_easystart}/month</td><td>${five_year:quickbooks_easystart}</td></tr>
<tr><td><strong>Sage 50</strong> Pro</td><td>${sage_pro_yearly}/year</td><td>${five_year:sage_pro}</td></tr>
<tr><td><strong>Sage 50</strong> Premium (2 users)</td><td>${sage_premium_yearly}/year</td><td>${five_year:sage_premium}</td></tr>
</tbody>
</table>
<p>Two things the table can't show. First, subscription prices rarely stay put: QuickBooks Online, for example, has <a href="/quickbooks-price-increases/">raised its Canadian prices</a> by more than half over five years, so the real five-year bill for most subscriptions will be higher than this. Second, the free options aren't free of effort. GnuCash and Manager.io ask you to learn bookkeeping, and every desktop program leaves backups to you.</p>
<h3>Is one-time pricing better than monthly fees?</h3>
<p>One-time pricing is better when your needs are simple and stable and you'll use the same software for years, because you stop paying while the program keeps working. Monthly fees are better when you want tax-table updates, live bank connections and support to keep arriving without you managing them, or when you can't spare a large payment up front. The catch for anyone hoping to save with a one-time licence in Canada is that the paid desktop programs most people know aren't sold that way anymore, so in practice the choice is usually between a free program and a subscription.</p>
<h3>Which option is better for ongoing vs one-time expenses?</h3>
<p>A subscription is an ongoing expense: a regular cost you pay and deduct as a business expense each year you use it. A one-time purchase is a single larger cost up front, which for tax purposes is usually treated as a capital purchase and claimed through capital cost allowance rather than as an ordinary expense, so the timing of the deduction can differ. Ask your accountant which applies to you. For budgeting, a subscription spreads the cost into small predictable amounts, while a one-time purchase front-loads it and then stops, as long as you don't pay for upgrades later.</p>
<h3>Is a subscription or a one-time application more efficient?</h3>
<p>The payment model doesn't make the software faster or slower; what matters is whether it keeps being updated. A subscription usually means steady updates, so tax tables, bank formats and Windows or macOS changes are handled for you. A one-time version stays as it was on the day you bought it, which is efficient right up until a tax rule or an operating-system update leaves it behind. If you buy once, check how the vendor handles updates and what the next version will cost.</p>
HTML, $five_year),
    ],

    [
      'h2' => 'Why almost everything is subscription now',
      'anchor' => 'why-subscription',
      'html' => <<<'HTML'
<p>If it feels like one-time-purchase accounting software has nearly vanished, that's because it almost has. The shift to subscription happened for reasons that aren't only about squeezing customers, even if it can feel that way.</p>
<ul>
<li><strong>Software needs ongoing maintenance.</strong> Tax rules change every year. Bank connections break and need re-coding. Operating systems update and old programs stop running. A one-time purchase that never gets updated slowly stops working with the world around it. Subscriptions fund the constant upkeep accounting software in particular needs.</li>
<li><strong>The cloud changed the model.</strong> Most modern tools run in a web browser, with your data on the vendor's servers. That requires servers, security and staff running constantly, which is an ongoing cost the vendor covers with an ongoing fee.</li>
<li><strong>Predictable revenue funds development.</strong> Steady subscription income lets a company keep a team building, fixing and supporting the product. One-time sales are lumpy and dry up, which is part of why so many old buy-once tools stopped being developed.</li>
</ul>
<p>So the disappearance of one-time accounting software isn't a conspiracy, it's the economics of a product that has to keep changing to keep working. That doesn't mean subscriptions are always the better deal for you, just that they're now the norm and worth understanding clearly.</p>
HTML,
    ],

    [
      'h2' => 'The case for a one-time purchase',
      'anchor' => 'case-for-one-time',
      'html' => <<<'HTML'
<p>The appeal of buying once is real, and where a true one-time option still exists, these are its genuine advantages.</p>
<ul>
<li><strong>You pay once and you're done.</strong> No recurring charge eating into your budget every month for as long as you use it. For a simple, stable business, the total cost over several years can be far lower than years of subscription fees, as the five-year table shows.</li>
<li><strong>It can't be taken away by a price hike.</strong> A subscription's price can rise every year, and you either pay or lose access. Software you own keeps working at the price you already paid.</li>
<li><strong>It often runs on your own machine.</strong> Many one-time tools are desktop programs, so your data sits on your computer rather than a vendor's cloud. That appeals to people who want control of their own records.</li>
<li><strong>No internet dependency.</strong> A desktop program works whether or not you have a connection, and doesn't stop if the vendor's servers go down. Our guide to <a href="/offline-accounting-software/">offline accounting software</a> covers who really needs this.</li>
</ul>
<p>The catch is what you give up, which the next section covers. But for a very simple business with stable needs and a tolerance for software that won't change much, buying once, where you can still find it, can be the cheaper and calmer choice.</p>
HTML,
    ],

    [
      'h2' => 'The case for a subscription',
      'anchor' => 'case-for-subscription',
      'html' => <<<'HTML'
<p>Subscriptions get a bad reputation, but for accounting software specifically they solve real problems that one-time purchases struggle with.</p>
<ul>
<li><strong>You stay current automatically.</strong> Tax-rule changes, new features and fixes arrive as part of the fee. You're never running a tool that quietly fell out of date, which matters more for accounting than for almost any other kind of software.</li>
<li><strong>Support is part of the deal.</strong> Ongoing payment usually buys ongoing help. With a one-time purchase, support often ends or costs extra once the sale is done.</li>
<li><strong>Lower upfront cost.</strong> A few dollars a month is easier to start with than a large one-time payment, which matters when cash is tight, as it often is early on.</li>
<li><strong>Access anywhere, with cloud tools.</strong> Web-based subscriptions let you work from any device and share access with an accountant easily. That convenience is part of what you're paying for.</li>
</ul>
{{illustration:price-trend}}
<p>The downside is the one everyone feels: you pay for as long as you use it, the price can rise, and if you stop paying you can lose access to the tool, or, as with Sage 50, be left with read-only access to your own records. Whether that's worth it depends on how much the updates, support and convenience are actually worth to your business.</p>
HTML,
    ],

    [
      'h2' => 'The trade-offs that actually matter',
      'anchor' => 'trade-offs',
      'html' => <<<'HTML'
<p>Strip away the marketing and the real decision comes down to a few specific things. These are what to weigh.</p>
<ul>
<li><strong>Total cost over time.</strong> <a href="/how-much-does-accounting-software-cost/">Add up several years of subscription fees</a> and compare to the one-time price plus any paid upgrades you'd buy along the way. For a stable, simple business the one-time route can win on pure dollars. For a business that values staying current, the subscription's bundled updates may be worth the recurring cost.</li>
<li><strong>Staying current.</strong> Accounting software has to keep up with changing tax rules and bank connections. A subscription handles this for you. A one-time purchase puts the burden of staying current on you, and old versions can stop working with newer systems.</li>
<li><strong>Lock-in and your data.</strong> This is the one people underweight. With a cloud subscription, your data lives on the vendor's servers, and if you stop paying, getting it out cleanly can be awkward. With a desktop tool, one-time or subscription, your data is usually on your own machine, which you control. Whatever you choose, confirm you can export your data in a standard format before you commit.</li>
<li><strong>Support and risk.</strong> Subscriptions tend to include help and active maintenance. A one-time tool from a small or fading vendor can leave you stranded if the company stops developing it.</li>
</ul>
{{illustration:compare-scale}}
<p>Notice that "your data on your own machine" and "subscription versus one-time" are separate questions. A desktop subscription can keep your data on your computer; a cloud one-time tool, if it existed, would not. Don't assume buying once is the only way to control your own records.</p>
HTML,
    ],

    [
      'h2' => 'The middle ground people miss: a free tier',
      'anchor' => 'free-tier-middle-ground',
      'html' => <<<'HTML'
<p>Here's the option that often gets lost in the one-time-versus-subscription argument: a genuinely free tier with no time limit. If your real goal is "I don't want to pay forever," a free tier gets you there without buying anything, and without the downsides of an aging one-time tool.</p>
<p>Several modern tools have <a href="/best-free-accounting-software-for-small-business/">free tiers that aren't trials</a>. Wave has free invoicing and accounting. Zoho Books is free for businesses under $50K in revenue a year. GnuCash and the Manager.io desktop edition are free outright. Argo Books has a free tier you can run a simple business on indefinitely. You're not paying monthly, you're not paying once, you're not paying at all, and the tool still gets maintained because the vendor earns from the customers who do upgrade.</p>
<h3>Free vs paid accounting software: what do you give up?</h3>
<p>Mostly volume and convenience, not the basics. Free plans usually cap how much you can do each month, such as invoices sent or receipts scanned, leave out extras like payroll, live bank feeds or several users, and offer thinner support than a paid plan. Free open-source programs have no caps but expect you to know bookkeeping and look after your own backups. For a sole proprietor whose needs are simple, a free tier can be the practical answer to the whole question. You only step up to a paid plan if and when you outgrow it, and even then you're paying for active development and support, not just access.</p>
<p>A quick note on where Argo Books sits, since it's mentioned: Argo Books Premium is a subscription, not a one-time purchase, at ${argo_premium_monthly} a month or ${argo_premium_yearly} a year in Canadian dollars. The free tier has no time limit and covers {argo_free_invoice_limit} invoices and {argo_free_receipt_scan_limit} receipt scans a month; Premium adds unlimited invoices, {argo_receipt_scan_limit} receipt scans a month and more. Premium with payroll, at ${argo_premium_payroll_monthly} a month, adds payroll for Canada, the US, India, Ireland, Singapore and South Africa. What it offers that's relevant here is a desktop app for Windows, Mac and Linux, so your data lives on your own machine, which is the data-control benefit people often associate with buying once. We say that plainly so there's no confusion: if a paid buy-once-forever licence is specifically what you want, Argo Books Premium isn't sold that way.</p>
HTML,
    ],

    [
      'h2' => 'How to decide what fits you',
      'anchor' => 'how-to-decide',
      'html' => <<<'HTML'
<p>Put it together with a few honest questions about your own business:</p>
<ul>
<li><strong>Is your goal really "don't pay forever," or "pay as little as possible"?</strong> If it's the latter, a free tier or a free desktop program likely beats both buying once and subscribing. Start there.</li>
<li><strong>Are your needs simple and stable, or growing and changing?</strong> Simple and stable leans toward a one-time tool or a free tier. Growing and changing leans toward a subscription whose updates and support keep pace.</li>
<li><strong>How much do you value staying current?</strong> If keeping up with tax rules and bank connections matters and you don't want to manage it yourself, a subscription earns its fee. If you're fine running stable software for years, a one-time tool can work.</li>
<li><strong>Where do you want your data?</strong> If control of your own records matters, look for a desktop tool, and remember that's a separate choice from one-time versus subscription.</li>
<li><strong>Can you get your data out?</strong> Whatever you pick, confirm you can export in a standard format. That's your protection against lock-in and price hikes either way.</li>
</ul>
<p>For most simple, cost-driven businesses, the honest recommendation is to start with a free tier or a free desktop program, keep your data exportable, and only move to a paid subscription when you outgrow free. True one-time accounting software still exists in corners, but it's a shrinking niche, and for many people a free option delivers the "stop paying forever" feeling they were really after. If you'd like to try a desktop app with a free tier, you can <a href="/downloads/">download Argo Books</a> for Windows, Mac or Linux.</p>
HTML,
    ],

  ],

  'callout_after_section_index' => 1,

  'tool_callout_text' => 'Argo Books is a desktop app with a free tier that has no time limit, and your data stays on your own machine. Premium is optional.',
  'tool_callout_cta' => 'Try the free tier',
  'tool_callout_url' => '/downloads/',

  'faqs' => [
    [
      'q' => 'Which accounting software can I still buy as a one-time purchase?',
      'a' => 'Very little. In Canada, QuickBooks Desktop is no longer sold to new customers, and Sage 50 and AccountEdge, which still install on your computer, are sold as subscriptions. The desktop options you can own without a recurring bill are mostly free: GnuCash and the Manager.io desktop edition cost nothing and run on Windows, Mac and Linux. A few small vendors still sell paid editions outside a subscription, such as NCH with Express Accounts. Before you buy any one-time licence, check that it is still updated for current tax rules, that it runs on your version of Windows or macOS, and that you can export your data.',
    ],
    [
      'q' => 'Is Sage 50 a one-time purchase in Canada?',
      'a' => 'No. Sage sells the Canadian edition of Sage 50 as a yearly subscription, with Pro at ${sage_pro_yearly} a year and Premium, which includes two users, at ${sage_premium_yearly} a year. Sage describes it as a lease of the software licence, so you can use the program only while you are on a plan. If you stop paying, you keep read-only access to your data, which lets you look things up but not keep working in the books.',
    ],
    [
      'q' => 'Can I still buy QuickBooks Desktop outright?',
      'a' => 'Not from Intuit in Canada. Intuit stopped selling QuickBooks Desktop Pro and Premier to new Canadian subscribers in April 2025, and existing subscribers are on versions with published support end dates. Intuit points new customers to QuickBooks Online, which is a monthly subscription starting at ${quickbooks_lite} for Lite or ${quickbooks_easystart} for EasyStart. Be wary of third-party sellers offering cheap lifetime copies, because you cannot be sure the licence is genuine or that it will keep activating.',
    ],
    [
      'q' => 'Is a subscription or a one-time purchase cheaper overall?',
      'a' => 'Over several years, owning is usually cheaper if you can find software sold that way and your needs stay simple. Sage 50 Pro at ${sage_pro_yearly} a year adds up to several thousand dollars over five years, and even an entry-level monthly plan such as QuickBooks Online EasyStart at ${quickbooks_easystart} a month adds up to well over a thousand dollars in five years, before any price increases. The cheapest route of all is free: GnuCash, the Manager.io desktop edition and free tiers such as Argo Books cost nothing. A subscription earns its cost only if you value the updates, bank connections and support it bundles.',
    ],
    [
      'q' => 'What happens to my data if I stop paying for a subscription?',
      'a' => 'This is the most important question to ask before you subscribe, and the answer varies. With a cloud tool, your data lives on the vendor\'s servers, and if you stop paying you typically lose access to the software, though most reputable vendors let you export your data first. With a desktop subscription, your data file sits on your own machine, but the program may stop letting you work in it: Sage 50, for example, drops to read-only access. Whatever you choose, confirm before you commit that you can export your records in a standard format like CSV. That export ability is your protection against both lock-in and price increases.',
    ],
    [
      'q' => 'Is software where my data is on my own computer always a one-time purchase?',
      'a' => 'No, and this is a common mix-up. Where your data lives and how you pay are two separate questions. Sage 50 and AccountEdge keep your data on your own machine but charge a subscription, while GnuCash and the Manager.io desktop edition keep it there for free. If your real concern is controlling your own records, look for a desktop tool regardless of its payment model. Argo Books, for example, runs as a desktop app with a free tier, so the data stays on your machine, while its Premium plan is a subscription.',
    ],
  ],

  'related_niche_slugs' => [
    'freelance',
    'consultant',
    'generic',
  ],

  'related_article_slugs' => [
    'how-much-does-accounting-software-cost',
    'accounting-software-for-windows',
    'quickbooks-desktop-discontinued',
    'best-free-accounting-software-for-small-business',
    'offline-accounting-software',
  ],
];
