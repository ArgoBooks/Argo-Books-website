# API costs

Every outside service Argo Books pays for, and what uses it.

## Google Gemini

The main running cost. All AI calls are made by the website with `GEMINI_API_KEY`; the desktop and phone apps send them through `/api/ai/completions.php`. Calls with an image or PDF use `GEMINI_MODEL_EXTRACTION` (Gemini 3.5 Flash) and text-only calls use `GEMINI_MODEL` (Gemini 3.1 Flash-Lite). Prices per million tokens are in `api/ai/_models.php`.

### Receipt scanner (desktop and phone)

Reads a photo or PDF of a receipt into an expense.

- **Read the receipt:** sends the image and gets back the supplier, date, totals, taxes and every line item. Counts against the monthly scan limit.
- **Check for missed items:** sends the image again with the items found so far, only when the first read looks unsure or doesn't add up. Not counted against the limit.
- **Suggest supplier and category:** text only, matches the receipt to an existing supplier and expense category. Desktop only, not counted against the limit.

### Spreadsheet import

Turns a spreadsheet of any layout into the company's records. One import can make many calls but counts as one import against the monthly limit.

- **Find the tables:** one call per messy sheet, to find where the headers and data rows are. Clean sheets skip it.
- **Map the columns:** one call per batch of sheets, to work out what each sheet holds and what each column means.
- **Process rows:** one call per 100 rows, only for sheets too irregular to import by column mapping.
- **Categorize products:** one call per import for products left without a category.
- **Rescue:** when nothing could be imported, one call per sheet to decide whether it can be read, one per mixed profit and loss sheet to outline it, then row processing.

### Bank statement import

Reads bank statements and suggests what each line is.

- **Read a PDF or photo:** sends the statement to `/api/bank/extract.php` and gets back its transactions and the opening and closing balances it prints. Counts as one bank import.
- **Read it again:** sends the statement again with the transactions found so far, only when they don't add up to the closing balance and the app will still be waiting. Not counted against the limit.
- **Map unknown columns:** for a CSV or Excel file whose headers aren't recognized, the same column mapping call as the spreadsheet import.
- **Categorize lines:** one call per 40 lines, suggesting a product, category and supplier or customer for each.

PDF and photo reads without a Premium license, trials included, are capped at 50 a day per IP and 300 a day site-wide, since the free monthly allowance is checked by the app and not by `/api/bank/extract.php`. Reads with a Premium license have only the per-license limit of 30 every 15 minutes.

### Free receipt scanner (website)

Reads a receipt for a website visitor at `/free-receipt-scanner/`, one call per scan, capped per visitor, per IP and site-wide per day.

### Profit Analyzer (website)

Reads a visitor's spreadsheet at `/profit-analyzer/`, with the same find tables, map columns, process rows and categorize calls as the spreadsheet import. Limited to 5 a day per IP.

### Catch-up bookkeeping (website)

Builds a visitor's books from their statements, receipts and spreadsheets at `/catch-up-bookkeeping/`. Everything is read for the free preview, so the cost falls before anyone pays. All calls use `GEMINI_MODEL_EXTRACTION`.

- **Read a PDF or photo:** one call per file, which also decides whether it is a statement, a receipt or neither. A PDF over 10 pages is read six pages per call.
- **Read it again:** one more call for a statement whose transactions don't add up to its closing balance.
- **Map unknown columns:** one call for a CSV or Excel file whose columns can't be recognised. The usual bank exports need none.
- **Sort the lines:** one call per 50 distinct wordings, so a year of 500 transactions is usually three or four calls.

A typical year (24 statements and a handful of receipts) is estimated at about \$1 USD, worked out from token prices and not yet measured on real files. Capped at 4 jobs and 80 files a day per IP and 600 files a day site-wide. See `read-me/Catch-up-bookkeeping.md`.

### Outreach

Writes cold emails to small businesses, from the daily `cron/outreach_pipeline.php` and the admin outreach page.

- **Size and newness checks:** up to two calls per found lead, to skip businesses that are too big or too new.
- **Summarize the business:** one call per lead that has no summary yet.
- **Draft the email:** one call per first email, capped by `OUTREACH_DAILY_SEND_LIMIT`.
- **Draft follow-ups:** one call per follow-up email.
- **Read a lead's website:** one call to fill in a lead's name, category and city from its site.

### Marketing agent research

Searches the web for the marketing agent through `/api/agent/?action=research`, using Google Search grounding, which is billed per request on top of tokens. Limited to 40 a day.

### Pixel Twin photo check

Calls Gemini once for every photo a player submits at `/api/pixeltwin/check.php`, and for a photo sent again with `draw`. It sends the photo and gets back a short structured answer (real animal, which of the 23 kinds, person visible, number of pets, clear enough, and a description). The model comes from `PIXELTWIN_VISION_MODEL` and defaults to `gemini-3.5-flash`, at low thinking. About \$0.01 CAD a check. Rejected photos cost the same as passed ones, so the check is limited per Steam ID, per IP and site-wide each day.

### Slow Sunday follow-up writer

Writes follow-up emails to creators at `/admin/slowsunday-outreach/`, one call per draft and a second when the first breaks a rule. The model comes from `SLOWSUNDAY_FOLLOWUP_MODEL` and defaults to `gemini-3.6-flash`, at low thinking.

## Anthropic (Claude)

- **Marketing agent:** runs on a schedule in Anthropic's cloud, not from the website. Billed on the Anthropic account.

## PixelLab

Draws and animates the Pixel Twin pets, with `PIXELLAB_TOKEN`, from `cron/pixeltwin.php` and the order polling endpoint. It is one shared account across production and dev, and `PIXELTWIN_MAX_PIXELLAB_JOBS` caps how many jobs run at once.

- **Drawing:** about \$0.22 of PixelLab credit per photo pet, and about \$0.45 if the player uses all three tries.
- **Animations:** only made for the pet the player keeps, so redraws never pay for clips. A turtle's two shell clips add about \$0.03 CAD, and turtles made before those clips existed get them once, at the same cost.

A photo pet sells for \$2.99 CAD, or three for \$6.99 CAD in the website copy. See `read-me/Pixel-twin.md`.

## Azure Trusted Signing

Signs the Windows build for each release, $9.99 a month on the Basic plan.

## Payment processors

Stripe and Square charge per transaction, not per API call. Premium subscriptions and renewals go through Stripe Managed Payments, which takes the standard Stripe rate plus 3.5% from each sale and in return collects and files the sales tax. Invoice payments through the portal are charged to the business's own Stripe or Square account.

## Square and Qonto feeds

Free to call. The Square sales sync and the Qonto bank feed read each business's own account with that business's consent, and neither Square nor Qonto charges for API calls. Square does not publish its rate limits; Qonto allows each organization 15 requests a second on average. See [Bank and sales feeds](Bank-and-sales-feeds.md).

## Free plans

These cost nothing while usage stays within each service's free plan.

### Resend

Sends every email the website sends.

- **Invoices:** from the desktop app, 25 a month on Argo Books' free plan.
- **Purchase orders, accountant packs and quotes:** from the desktop app, rate limited per hour.
- **Payment portal:** receipts, reminders and refund codes.
- **Website:** contact form, tool results, Profit Analyzer results, account and license key emails.
- **Crons:** outreach, marketing broadcasts, invoice reminders and rate reminders.
- **Slow Sunday Games:** store receipts, restore codes, the creator outreach first email and follow-ups (sent only when the owner clicks Send), affiliate approval and turn-down emails, and creator dashboard sign-in codes.

### Open Exchange Rates

Fills in exchange rates the free sources don't have, within 1,000 requests a month, capped at 900 by `OER_MONTHLY_BUDGET`, which counts every request, answered or not. Each date is fetched once and kept, and a date it could not price is not asked for again for a day. See [Exchange rates](Exchange-rates.md).

### ipinfo

Looks up the country of a visitor's IP for website statistics, referrals, app telemetry and the currency Premium prices are shown in, on the website and through `api/pricing/plans.php` for the app. Each website visitor's IP is looked up once and kept. The plans API keeps nothing, so every time the app opens its upgrade window it costs one ipinfo lookup, of a public address only. That is free with `IPINFO_TOKEN` set, since IPinfo Lite has no lookup limit; without the token the keyless address refuses many lookups and the app falls back to CAD. The desktop app also calls ipinfo.io, ipapi.co and ip-api.com directly, without keys.

### YouTube Data API

Reads YouTube for the marketing agent and for the Slow Sunday creator finder, with `YOUTUBE_API_KEY`. Google gives the key 10,000 units a day, shared by both. See step 6 of [Marketing agent](Marketing-agent.md) for the key.

- **Marketing agent:** a search costs 100 units and reading a video's comments 1, limited to 40 searches and reads a day.
- **Creator finder:** one Find under Find more creators at `/admin/slowsunday-outreach/` runs six searches at 100 units each (four for gaming channels and two for Roman history channels), plus a few 1 unit reads of channels and videos and one 1 unit read of each channel's recent uploads, about 700 units in all.
- **Follow-up writer:** each draft reads the creator's channel and recent uploads, about 2 units, from the same 10,000 daily units.

### Azure Translator

Translates the app's text into each language when the translation tool runs, within 2 million characters a month.
